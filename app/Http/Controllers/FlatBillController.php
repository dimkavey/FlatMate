<?php

namespace App\Http\Controllers;

use App\Models\FlatBill;
use App\Models\FlatBillPayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FlatBillController extends Controller
{
    private const TITLES = [
        'rent' => 'Czynsz',
        'electricity' => 'Prąd',
        'gas' => 'Gaz',
    ];

    /**
     * Udziały w rachunku dla mieszkańców obecnych w chwili jego dodania (BŁ-08).
     * Administrator opłaca rachunek, więc jego udział jest od razu opłacony (BŁ-07).
     */
    private function createPaymentsForBill(FlatBill $bill): void
    {
        $members = User::where('flat_id', $bill->flat_id)->orderBy('id')->get(['id', 'is_admin']);
        $share = round($bill->amount / max($members->count(), 1), 2);

        foreach ($members as $member) {
            FlatBillPayment::firstOrCreate(
                ['flat_bill_id' => $bill->id, 'user_id' => $member->id],
                [
                    'amount' => $share,
                    'status' => $member->is_admin ? FlatBillPayment::STATUS_PAID : FlatBillPayment::STATUS_PENDING,
                    'approved_at' => $member->is_admin ? now() : null,
                ]
            );
        }

        $this->refreshBillPaidStatus($bill);
    }

    /** Po zmianie kwoty dzieli ją na nowo między tych samych uczestników. */
    private function recalculateShares(FlatBill $bill): void
    {
        $count = $bill->payments()->count();

        if ($count === 0) {
            $this->createPaymentsForBill($bill);
            return;
        }

        $bill->payments()->update(['amount' => round($bill->amount / $count, 2)]);
        $this->refreshBillPaidStatus($bill);
    }

    /** Termin płatności: 10. dzień miesiąca po miesiącu rozliczeniowym. Format „!Y-m” zeruje dzień (BŁ-03). */
    private function dueDateFor(string $billingMonth): string
    {
        return Carbon::createFromFormat('!Y-m', $billingMonth)
            ->addMonthNoOverflow()
            ->day(10)
            ->toDateString();
    }

    private function refreshBillPaidStatus(FlatBill $bill): void
    {
        $payments = $bill->payments()->get();

        if ($payments->isEmpty()) {
            $bill->update(['is_paid' => false]);
            return;
        }

        $allPaid = $payments->every(fn ($payment) => $payment->status === FlatBillPayment::STATUS_PAID);
        $bill->update(['is_paid' => $allPaid]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        if (!$user || !$user->flat_id) {
            return redirect()->route('flats.setup');
        }

        if (!$user->is_admin) {
            abort(403, 'Tylko administrator mieszkania może dodawać lub zmieniać stałe opłaty i rachunki.');
        }

        $validated = $request->validate([
            'type' => 'required|in:rent,electricity,gas',
            'amount' => 'required|numeric|min:0.01',
            'billing_month' => 'required|date_format:Y-m',
        ]);

        $exists = FlatBill::where('flat_id', $user->flat_id)
            ->where('type', $validated['type'])
            ->where('billing_month', $validated['billing_month'])
            ->exists();

        if ($exists) {
            // BŁ-10: nie nadpisujemy po cichu istniejącego rachunku
            return redirect()->back()->withInput()->withErrors([
                'billing_month' => 'Rachunek „' . self::TITLES[$validated['type']] . '” za ' . $validated['billing_month']
                    . ' już istnieje. Aby zmienić kwotę, edytuj go na liście rachunków.',
            ]);
        }

        $dueDate = $this->dueDateFor($validated['billing_month']);

        $bill = FlatBill::create([
            'flat_id' => $user->flat_id,
            'type' => $validated['type'],
            'billing_month' => $validated['billing_month'],
            'title' => self::TITLES[$validated['type']],
            'amount' => $validated['amount'],
            'due_date' => $dueDate,
        ]);

        $this->createPaymentsForBill($bill);

        return redirect()->back()->with('success', 'Zapisano opłatę mieszkaniową (termin: ' . Carbon::parse($dueDate)->format('d.m.Y') . ').');
    }

    public function update(Request $request, FlatBill $bill)
    {
        $user = $request->user();

        if (!$user || !$user->flat_id || $bill->flat_id !== $user->flat_id) {
            abort(403);
        }

        if (!$user->is_admin) {
            abort(403, 'Tylko administrator mieszkania może edytować stałe opłaty i rachunki.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'billing_month' => [
                'required',
                'date_format:Y-m',
                // BŁ-11: zajęty miesiąc → komunikat zamiast błędu bazy danych (HTTP 500)
                Rule::unique('flat_bills', 'billing_month')
                    ->where('flat_id', $bill->flat_id)
                    ->where('type', $bill->type)
                    ->ignore($bill->id),
            ],
        ], [
            'billing_month.unique' => 'Rachunek tego typu za wybrany miesiąc już istnieje.',
        ]);

        $dueDate = $this->dueDateFor($validated['billing_month']);

        $bill->update([
            'amount' => $validated['amount'],
            'billing_month' => $validated['billing_month'],
            'due_date' => $dueDate,
        ]);

        $this->recalculateShares($bill);

        return redirect()->back()->with('success', 'Zaktualizowano kwotę i termin rachunku (' . Carbon::parse($dueDate)->format('d.m.Y') . ').');
    }

    public function destroy(Request $request, FlatBill $bill)
    {
        $user = $request->user();

        if (!$user || !$user->flat_id || $bill->flat_id !== $user->flat_id) {
            abort(403);
        }

        if (!$user->is_admin) {
            abort(403, 'Tylko administrator mieszkania może usuwać opłaty i rachunki.');
        }

        $bill->delete();

        return redirect()->back()->with('success', 'Usunięto rachunek.');
    }

    // Mieszkaniec zgłasza wpłatę -> status "do sprawdzenia przez administratora"
    public function submitPayment(Request $request, FlatBill $bill)
    {
        $user = $request->user();

        if (!$user || !$user->flat_id || $bill->flat_id !== $user->flat_id) {
            abort(403);
        }

        $payment = FlatBillPayment::where('flat_bill_id', $bill->id)->where('user_id', $user->id)->first();

        if (!$payment) {
            return redirect()->back()->with('error', 'Nie uczestniczysz w rozliczeniu tego rachunku.');
        }

        if ($payment->status !== FlatBillPayment::STATUS_PAID) {
            $payment->update([
                'status' => FlatBillPayment::STATUS_PENDING_APPROVAL,
                'submitted_at' => now(),
            ]);
        }

        $this->refreshBillPaidStatus($bill);

        return redirect()->back()->with('success', 'Zgłoszono wpłatę — oczekuje na sprawdzenie przez administratora.');
    }

    // Administrator akceptuje wpłatę mieszkańca -> status "opłacone"
    public function approvePayment(Request $request, FlatBillPayment $payment)
    {
        $user = $request->user();
        $bill = $payment->bill;

        if (!$user || !$user->flat_id || !$bill || $bill->flat_id !== $user->flat_id || !$user->is_admin) {
            abort(403);
        }

        $payment->update([
            'status' => FlatBillPayment::STATUS_PAID,
            'approved_at' => now(),
        ]);

        $this->refreshBillPaidStatus($bill);

        return redirect()->back()->with('success', 'Zatwierdzono wpłatę jako opłaconą.');
    }

    // Administrator cofa status do "do zapłaty" (np. gdy przelewu jeszcze nie ma na koncie)
    public function resetPayment(Request $request, FlatBillPayment $payment)
    {
        $user = $request->user();
        $bill = $payment->bill;

        if (!$user || !$user->flat_id || !$bill || $bill->flat_id !== $user->flat_id || !$user->is_admin) {
            abort(403);
        }

        $payment->update([
            'status' => FlatBillPayment::STATUS_PENDING,
            'submitted_at' => null,
            'approved_at' => null,
        ]);

        $this->refreshBillPaidStatus($bill);

        return redirect()->back()->with('success', 'Przywrócono status: do zapłaty.');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * BŁ-06 / BŁ-07 / BŁ-08: udział każdej osoby zapisywany jest w chwili utworzenia wydatku lub rachunku,
     * zamiast liczyć go przy każdym wyświetleniu z bieżącej liczby mieszkańców.
     */
    public function up(): void
    {
        Schema::table('expense_payments', function (Blueprint $table) {
            $table->decimal('amount', 10, 2)->nullable()->after('user_id');
        });
        Schema::table('flat_bill_payments', function (Blueprint $table) {
            $table->decimal('amount', 10, 2)->nullable()->after('user_id');
        });

        // Uzupełnienie istniejących danych: udział = kwota / liczba uczestników rozliczenia
        foreach (DB::table('expenses')->get(['id', 'amount']) as $expense) {
            $count = DB::table('expense_payments')->where('expense_id', $expense->id)->count();
            if ($count > 0) {
                DB::table('expense_payments')->where('expense_id', $expense->id)
                    ->update(['amount' => round($expense->amount / $count, 2)]);
            }
        }

        foreach (DB::table('flat_bills')->get(['id', 'flat_id', 'amount']) as $bill) {
            $count = DB::table('flat_bill_payments')->where('flat_bill_id', $bill->id)->count();
            if ($count > 0) {
                DB::table('flat_bill_payments')->where('flat_bill_id', $bill->id)
                    ->update(['amount' => round($bill->amount / $count, 2)]);
            }

            // BŁ-07: administrator opłaca rachunek, więc jego udział jest opłacony
            $adminIds = DB::table('users')->where('flat_id', $bill->flat_id)->where('is_admin', true)->pluck('id');
            DB::table('flat_bill_payments')->where('flat_bill_id', $bill->id)->whereIn('user_id', $adminIds)
                ->where('status', '!=', 'paid')
                ->update(['status' => 'paid', 'approved_at' => now()]);

            $allPaid = DB::table('flat_bill_payments')->where('flat_bill_id', $bill->id)->where('status', '!=', 'paid')->doesntExist()
                && $count > 0;
            DB::table('flat_bills')->where('id', $bill->id)->update(['is_paid' => $allPaid]);
        }
    }

    public function down(): void
    {
        Schema::table('expense_payments', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
        Schema::table('flat_bill_payments', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
    }
};

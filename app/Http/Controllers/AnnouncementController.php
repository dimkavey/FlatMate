<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithFlat;
use App\Models\Announcement;
use App\Models\Flat;
use Illuminate\Http\Request;

/**
 * WF-11 Ogłoszenia mieszkania. Każdy mieszkaniec może dodać ogłoszenie;
 * edytuje je tylko autor, usuwa autor lub administrator, przypina administrator.
 */
class AnnouncementController extends Controller
{
    use InteractsWithFlat;

    public function index(Request $request)
    {
        $user = $this->flatMember($request);

        $announcements = Announcement::with('user')
            ->where('flat_id', $user->flat_id)
            ->orderByDesc('is_pinned')
            ->latest()
            ->paginate(10);

        return view('announcements.index', [
            'flat' => Flat::find($user->flat_id),
            'announcements' => $announcements,
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->flatMember($request);
        $validated = $this->validateAnnouncement($request);

        Announcement::create($validated + [
            'flat_id' => $user->flat_id,
            'user_id' => $user->id,
            // Przypiąć przy tworzeniu może tylko administrator
            'is_pinned' => $user->is_admin && $request->boolean('is_pinned'),
        ]);

        return redirect()->route('announcements.index')->with('success', 'Opublikowano ogłoszenie.');
    }

    public function update(Request $request, Announcement $announcement)
    {
        $user = $this->flatMember($request);
        $this->ensureSameFlat($user, $announcement->flat_id);

        if ((int) $announcement->user_id !== (int) $user->id) {
            abort(403, 'Tylko autor może edytować to ogłoszenie.');
        }

        $announcement->update($this->validateAnnouncement($request));

        return redirect()->back()->with('success', 'Zaktualizowano ogłoszenie.');
    }

    public function destroy(Request $request, Announcement $announcement)
    {
        $user = $this->flatMember($request);
        $this->ensureSameFlat($user, $announcement->flat_id);

        if (!$this->isAuthorOrAdmin($user, $announcement->user_id)) {
            abort(403, 'Ogłoszenie może usunąć tylko autor lub administrator mieszkania.');
        }

        $announcement->delete();

        return redirect()->back()->with('success', 'Usunięto ogłoszenie.');
    }

    public function togglePin(Request $request, Announcement $announcement)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może przypinać ogłoszenia.');
        $this->ensureSameFlat($user, $announcement->flat_id);

        $announcement->update(['is_pinned' => !$announcement->is_pinned]);

        return redirect()->back()->with(
            'success',
            $announcement->is_pinned ? 'Przypięto ogłoszenie na górze listy.' : 'Odpięto ogłoszenie.'
        );
    }

    private function validateAnnouncement(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:5000',
        ]);
    }
}

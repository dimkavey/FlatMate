<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Wspólne sprawdzenia dla modułów mieszkania: zalogowany użytkownik musi należeć do mieszkania,
 * a niektóre operacje wymagają uprawnień administratora.
 */
trait InteractsWithFlat
{
    protected function flatMember(Request $request): User
    {
        $user = $request->user();

        if (!$user || !$user->flat_id) {
            throw new HttpResponseException(redirect()->route('flats.setup'));
        }

        return $user;
    }

    protected function flatAdmin(Request $request, string $message = 'Tylko administrator mieszkania może wykonać tę operację.'): User
    {
        $user = $this->flatMember($request);

        if (!$user->is_admin) {
            abort(403, $message);
        }

        return $user;
    }

    /** Rekord musi należeć do mieszkania zalogowanego użytkownika. */
    protected function ensureSameFlat(User $user, int|string|null $flatId): void
    {
        if ((int) $flatId !== (int) $user->flat_id) {
            abort(403);
        }
    }

    protected function isAuthorOrAdmin(User $user, int|string|null $authorId): bool
    {
        return (bool) $user->is_admin || (int) $authorId === (int) $user->id;
    }
}

<?php

namespace App\Services;

use App\Models\User;
use App\Visibility;
use Illuminate\Validation\ValidationException;

class ContentVisibility
{
    public static function lockOwner(int $id): User
    {
        return User::active()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public static function validate(?User $owner, string $visibility, string $field = 'visibility'): void
    {
        $known = Visibility::tryFrom($visibility) !== null;
        $allowed = $known && ($owner === null
            ? in_array($visibility, ['public', 'private'], true)
            : ! ($owner->visibility === 'private' && $visibility === 'public') && ! ($owner->visibility === 'public' && $visibility === 'followers'));
        if (! $allowed) {
            throw ValidationException::withMessages([$field => 'This audience is not allowed for the owner profile.']);
        }
    }
}

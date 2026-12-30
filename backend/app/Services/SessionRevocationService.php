<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class SessionRevocationService
{
    public function revokeAll(User $user, ?string $exceptSessionId = null, ?int $exceptTokenId = null): void
    {
        $user->tokens()
            ->when($exceptTokenId, fn ($query) => $query->where('id', '!=', $exceptTokenId))
            ->delete();

        DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }

    public function revokeCurrentToken(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}

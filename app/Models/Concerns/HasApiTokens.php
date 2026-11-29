<?php

namespace App\Models\Concerns;

use App\Models\ApiToken;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

trait HasApiTokens
{
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /**
     * Create a personal API token for the user.
     *
     * @param  array<int, string>  $abilities
     */
    public function createApiToken(string $name = 'mobile', array $abilities = ['*'], ?int $expiresInDays = null): string
    {
        $plainTextToken = Str::random(80);

        $this->apiTokens()->create([
            'name' => $name,
            'token_hash' => hash('sha256', $plainTextToken),
            'abilities' => implode(',', $abilities),
            'expires_at' => $expiresInDays ? now()->addDays($expiresInDays) : null,
        ]);

        return $plainTextToken;
    }

    public function revokeAllApiTokens(): void
    {
        $this->apiTokens()->delete();
    }
}

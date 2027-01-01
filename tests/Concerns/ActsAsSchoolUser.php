<?php

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Models\User;

/**
 * HTTP helpers for tenant routes (/s/{slug}/...). Use with BuildsFeeSetup.
 */
trait ActsAsSchoolUser
{
    protected function url(string $path = ''): string
    {
        return '/s/'.$this->school->slug.($path !== '' ? '/'.ltrim($path, '/') : '');
    }

    protected function userWithRole(UserRole $role = UserRole::Clerk, array $attributes = []): User
    {
        return User::factory()->role($role)->create(['school_id' => $this->school->id, ...$attributes]);
    }

    protected function actingAsRole(UserRole $role = UserRole::Clerk): static
    {
        return $this->actingAs($this->userWithRole($role));
    }
}

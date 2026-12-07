<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('account pages expose only the authenticated users role for panel selection', function (UserRole $role, string $route) {
    $user = User::factory()->create(['role' => $role]);
    $other = User::factory()->admin()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route($route, ['role' => 'admin', 'user_id' => $other->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.id', $user->id)
        ->where('auth.user.role', $role->value)
        ->missing('auth.user.password')
        ->missing('auth.user.two_factor_secret')
        );
})->with(UserRole::cases())->with(['profile.edit', 'appearance.edit', 'security.edit', 'memberships.index', 'orders.index']);

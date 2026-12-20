<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\GuestAccount;
use Illuminate\Support\Facades\Auth;

it('creates a passwordless applicant for a new email', function () {
    $user = app(GuestAccount::class)->forEmail('  New@Example.com ', 'Ann Lee');

    expect($user->email)->toBe('new@example.com')
        ->and($user->name)->toBe('Ann Lee')
        ->and($user->password)->toBeNull()
        ->and($user->isGuest())->toBeTrue()
        ->and($user->role)->toBe(Role::Applicant)
        ->and($user->is_active)->toBeTrue();
});

it('reuses the same guest regardless of email case', function () {
    $first = app(GuestAccount::class)->forEmail('guest@example.com', 'A');

    expect(app(GuestAccount::class)->forEmail('Guest@Example.COM', 'B')->id)->toBe($first->id)
        ->and(User::count())->toBe(1);
});

it('refuses emails that belong to a password account, staff or an inactive user', function (Closure $make) {
    $make();

    expect(app(GuestAccount::class)->forEmail('Taken@example.com', 'X'))->toBeNull()
        ->and(User::count())->toBe(1);
})->with([
    'password account' => fn () => User::factory()->create(['email' => 'taken@example.com']),
    'staff' => fn () => User::factory()->processor()->create(['email' => 'taken@example.com']),
    'inactive guest' => fn () => User::factory()->create(['email' => 'taken@example.com', 'password' => null, 'is_active' => false]),
]);

it('treats only passwordless applicants as guests', function () {
    expect(User::factory()->create()->isGuest())->toBeFalse()
        ->and(User::factory()->create(['password' => null])->isGuest())->toBeTrue();
});

it('cannot sign in to a guest account', function () {
    User::factory()->create(['email' => 'g@example.com', 'password' => null]);

    expect(Auth::attempt(['email' => 'g@example.com', 'password' => '']))->toBeFalse()
        ->and(Auth::attempt(['email' => 'g@example.com', 'password' => 'anything']))->toBeFalse();
});

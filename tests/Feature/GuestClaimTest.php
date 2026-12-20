<?php

use App\Models\Applicant;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Volt\Volt;

it('tells a former guest to use Forgot password when registering', function () {
    User::factory()->create(['email' => 'g@example.com', 'password' => null]);

    Volt::test('auth.register')
        ->set('name', 'G')->set('email', 'g@example.com')
        ->set('password', 'Secret-12345')->set('password_confirmation', 'Secret-12345')
        ->call('register')
        ->assertHasErrors(['email'])
        ->assertSee("You applied before without an account. Use 'Forgot password?' on the sign-in page to set a password for this email.");

    expect(User::count())->toBe(1)->and(User::sole()->isGuest())->toBeTrue();
});

it('sends a former guest a reset link from Forgot password', function () {
    Notification::fake();
    $guest = User::factory()->create(['email' => 'g@example.com', 'password' => null]);

    Volt::test('auth.forgot-password')->set('email', 'g@example.com')->call('sendPasswordResetLink');

    Notification::assertSentTo($guest, ResetPassword::class);
});

it('lets a guest set a password via reset, marks the email verified and shows their applications', function () {
    $guest = User::factory()->unverified()->create(['email' => 'g@example.com', 'password' => null]);
    $applicant = Applicant::factory()->for($guest)->create();
    $token = Password::createToken($guest);

    Volt::test('auth.reset-password', ['token' => $token])
        ->set('email', 'g@example.com')
        ->set('password', 'Secret-12345')->set('password_confirmation', 'Secret-12345')
        ->call('resetPassword')
        ->assertHasNoErrors();

    $guest->refresh();
    expect($guest->isGuest())->toBeFalse()->and($guest->email_verified_at)->not->toBeNull();
    $this->actingAs($guest)->get(route('dashboard'))->assertOk()->assertSee($applicant->full_name);
});

it('keeps the original verification date when a normal account resets its password', function () {
    $user = User::factory()->create(['email' => 'u@example.com', 'email_verified_at' => '2026-01-01 10:00:00']);

    Volt::test('auth.reset-password', ['token' => Password::createToken($user)])
        ->set('email', 'u@example.com')
        ->set('password', 'Secret-12345')->set('password_confirmation', 'Secret-12345')
        ->call('resetPassword');

    expect($user->fresh()->email_verified_at->toDateTimeString())->toBe('2026-01-01 10:00:00');
});

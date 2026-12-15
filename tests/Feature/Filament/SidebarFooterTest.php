<?php

use App\Filament\Auth\StaffProfile;
use App\Models\User;
use Filament\Enums\UserMenuPosition;
use Filament\Facades\Filament;
use Filament\Widgets\AccountWidget;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('shows the user menu (Profile, Sign out) at the bottom of the sidebar', function () {
    $panel = Filament::getPanel('admin');

    expect($panel->getUserMenuPosition())->toBe(UserMenuPosition::Sidebar)
        ->and($panel->hasProfile())->toBeTrue()
        ->and($panel->getProfilePage())->toBe(StaffProfile::class);
});

it('no longer shows the Welcome / Sign out card on the dashboard', function () {
    expect(Filament::getPanel('admin')->getWidgets())->not->toContain(AccountWidget::class);
});

it('shows the staff member their name and email', function () {
    $this->actingAs(User::factory()->processor()->create(['name' => 'Pat Processor', 'email' => 'pat@boc.test']));

    Livewire::test(StaffProfile::class)
        ->assertSchemaStateSet(['name' => 'Pat Processor', 'email' => 'pat@boc.test'], 'form');
});

it('lets staff change their password with their current password', function () {
    $user = User::factory()->processor()->create(['password' => 'Old-Password-123']);
    $this->actingAs($user);

    Livewire::test(StaffProfile::class)
        ->fillForm(['password' => 'New-Password-456', 'passwordConfirmation' => 'New-Password-456', 'currentPassword' => 'Old-Password-123'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('New-Password-456', $user->fresh()->password))->toBeTrue();
});

it('refuses a password change with the wrong current password', function () {
    $user = User::factory()->processor()->create(['password' => 'Old-Password-123']);
    $this->actingAs($user);

    Livewire::test(StaffProfile::class)
        ->fillForm(['password' => 'New-Password-456', 'passwordConfirmation' => 'New-Password-456', 'currentPassword' => 'wrong'])
        ->call('save')
        ->assertHasFormErrors(['currentPassword']);

    expect(Hash::check('Old-Password-123', $user->fresh()->password))->toBeTrue();
});

it('does not let staff change their own name or email', function () {
    $user = User::factory()->processor()->create(['name' => 'Pat Processor', 'email' => 'pat@boc.test']);
    $this->actingAs($user);

    Livewire::test(StaffProfile::class)
        ->set('data.name', 'Someone Else')
        ->set('data.email', 'other@boc.test')
        ->call('save');

    expect($user->fresh())->name->toBe('Pat Processor')->email->toBe('pat@boc.test');
});

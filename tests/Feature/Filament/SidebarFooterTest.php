<?php

use App\Models\User;
use Filament\Facades\Filament;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Support\Facades\FilamentView;

it('puts the signed-in user and a Sign out button in the sidebar footer', function () {
    $this->actingAs(User::factory()->processor()->create(['name' => 'Pat Processor', 'email' => 'pat@boc.test']));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::bootCurrentPanel(); // registers the panel's render hooks, as a real /admin request does

    $html = (string) FilamentView::renderHook(PanelsRenderHook::SIDEBAR_FOOTER);

    expect($html)->toContain('Pat Processor')
        ->toContain('fi-dropdown-header')        // same name row as the topbar user menu
        ->toContain('fi-dropdown-list-item')     // same Sign out row as the topbar user menu
        ->toContain('Sign out')
        ->toContain('method="post"')
        ->toContain('action="'.filament()->getLogoutUrl().'"')
        ->toContain('name="_token"');
});

it('no longer shows the Welcome / Sign out card on the dashboard', function () {
    expect(Filament::getPanel('admin')->getWidgets())->not->toContain(AccountWidget::class);
});

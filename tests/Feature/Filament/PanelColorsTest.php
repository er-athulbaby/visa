<?php

use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ButtonComponent;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::bootCurrentPanel();
});

it('uses BOC red as the primary 600 shade, readable under white text', function () {
    $primary = FilamentColor::getColor('primary');

    expect($primary[600])->toBe(Color::convertToOklch('#C8102E'))
        ->and($primary[700])->toBe(Color::convertToOklch('#B0102A'))
        ->and(Color::isTextContrastRatioAccessible($primary[600], '#ffffff'))->toBeTrue();
});

it('renders primary buttons solid BOC red with white text, including on hover', function () {
    $classes = FilamentColor::getComponentClasses(ButtonComponent::class, 'primary');

    expect($classes)->toContain('fi-bg-color-600')
        ->toContain('hover:fi-bg-color-500') // Filament lightens on hover, only to a shade that keeps white text readable
        ->toContain('fi-text-color-0')
        ->toContain('hover:fi-text-color-0')
        ->not->toContain('fi-bg-color-400');
});

it('shows the BOC logo large enough to read in the staff panel', function () {
    expect(\Filament\Facades\Filament::getPanel('admin')->getBrandLogoHeight())->toBe('4.5rem');
});

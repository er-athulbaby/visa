<?php

it('offers a show/hide password button on the login page', function () {
    $html = $this->get('/login')->assertOk()->getContent();

    expect(substr_count($html, 'aria-label="Show password"'))->toBe(1)
        ->and($html)->toContain('aria-controls="password"');
});

it('offers a show/hide password button for both fields on the create-account page', function () {
    $html = $this->get('/register')->assertOk()->getContent();

    expect(substr_count($html, 'aria-label="Show password"'))->toBe(2)
        ->and($html)->toContain('aria-controls="password"')
        ->toContain('aria-controls="password_confirmation"');
});

it('does not add the button to non-password fields', function () {
    $html = $this->get('/forgot-password')->assertOk()->getContent();

    expect($html)->not->toContain('Show password');
});

<?php

use App\Http\Middleware\HandleAppearance;

/*
 * The Blade shell renders the colour theme and light/dark mode from the
 * visitor's cookies, so the first paint is already correct (no light flash
 * for dark-mode users, no theme flicker). Cookie values are allow-listed.
 */

it('renders the default theme and resolves system mode before paint', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('data-theme="firouzeh"')
        ->and($html)->toContain("matchMedia('(prefers-color-scheme: dark)')")
        ->and($html)->not->toMatch('/<html[^>]*class="[^"]*\bdark\b/');
});

it('renders the chosen theme and dark mode from plain cookies', function () {
    $html = $this->withUnencryptedCookie(HandleAppearance::THEME_COOKIE, 'anar')
        ->withUnencryptedCookie(HandleAppearance::APPEARANCE_COOKIE, 'dark')
        ->get('/')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-theme="anar"')
        ->and($html)->toMatch('/<html[^>]*class="[^"]*\bdark\b/')
        ->and($html)->toContain('content="#ae243b"')
        // An explicit choice needs no client-side resolution script.
        ->and($html)->not->toContain("matchMedia('(prefers-color-scheme: dark)')");
});

it('ignores values outside the allow-list', function () {
    $html = $this->withUnencryptedCookie(HandleAppearance::THEME_COOKIE, '"><script>alert(1)</script>')
        ->withUnencryptedCookie(HandleAppearance::APPEARANCE_COOKIE, 'neon')
        ->get('/')
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-theme="firouzeh"')
        ->and($html)->not->toContain('alert(1)');
});

it('keeps the inline mode script under the CSP nonce', function () {
    $response = $this->get('/')->assertOk();
    preg_match("/'nonce-([a-f0-9]+)'/", (string) $response->headers->get('Content-Security-Policy'), $nonce);

    expect($nonce[1] ?? null)->not->toBeNull()
        ->and($response->getContent())->toContain('<script nonce="'.$nonce[1].'">');
});

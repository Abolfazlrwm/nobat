<?php

use App\Support\ContactLink;
use Inertia\Testing\AssertableInertia;

it('passes a valid contact link to the landing page', function (string $link) {
    config(['nobat.contact_url' => $link]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('public/Directory')
            ->where('contactUrl', $link));
})->with([
    'web page' => 'https://t.me/nobat_example',
    'email' => 'mailto:hello@example.com',
    'email with a subject' => 'mailto:hello@example.com?subject=Nobat',
    'phone' => 'tel:+982100000000',
]);

it('shares the link with every page, so the footer can use it too', function () {
    config(['nobat.contact_url' => 'mailto:hello@example.com']);

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('contactUrl', 'mailto:hello@example.com'));
});

it('leaves the contact section out when no link is configured', function () {
    config(['nobat.contact_url' => null]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('contactUrl', null));
});

it('never hands an unsafe or malformed link to the landing page', function (string $link) {
    config(['nobat.contact_url' => $link]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('contactUrl', null));
})->with([
    'javascript' => 'javascript:alert(1)',
    'javascript in mixed case' => 'JavaScript:alert(document.cookie)',
    'data url' => 'data:text/html;base64,PHNjcmlwdD4=',
    'plain http' => 'http://example.com',
    'protocol-relative' => '//example.com',
    'no scheme' => 'example.com',
    'https without a host' => 'https://',
    'space inside' => 'https://exa mple.com',
    'line break inside' => "https://example.com\njavascript:alert(1)",
    'control character inside' => "https://exa\x01mple.com",
    'malformed email' => 'mailto:not-an-address',
    'malformed phone' => 'tel:call-me',
    'blank' => '   ',
    'too long' => 'https://example.com/'.str_repeat('a', 2048),
]);

it('trims the whitespace around a valid link', function () {
    expect(ContactLink::normalize("  https://example.com/contact \n"))->toBe('https://example.com/contact');
});

it('shares a public email with or without a primary link', function (?string $url) {
    config(['nobat.contact_url' => $url, 'nobat.contact_email' => '  demo+owner@example.com  ']);

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('contactUrl', $url)
            ->where('contactEmail', 'demo+owner@example.com'));
})->with([null, 'https://t.me/nobat_example']);

it('ignores invalid mailboxes without disabling the primary link', function (?string $email) {
    config(['nobat.contact_url' => 'https://example.com', 'nobat.contact_email' => $email]);

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('contactUrl', 'https://example.com')
            ->where('contactEmail', null));
})->with([
    null,
    '',
    'not-an-address',
    'mailto:hello@example.com',
    'user?bcc=other@example.com',
    'user%0D%0A@example.com',
    "user@example.com\r\nBcc:other@example.com",
]);

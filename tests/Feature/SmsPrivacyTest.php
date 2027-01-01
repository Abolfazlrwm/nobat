<?php

use App\Services\Sms\GatewayError;
use App\Services\Sms\KavenegarSmsDriver;
use App\Services\Sms\SmsManager;
use App\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

// A customer's number never reaches a log in full, and no gateway key,
// number or message text leaks through an exception: the queue stores
// exceptions in failed_jobs and the handler writes them to the log.

beforeEach(function () {
    config([
        'services.kavenegar.key' => 'kavenegar-secret-key',
        'services.twilio' => [
            'sid' => 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
            'token' => 'twilio-secret-token',
            'from' => '+15005550006',
        ],
    ]);

    // The drivers retry twice with a pause; the pauses are not the subject here.
    Sleep::fake();
});

afterEach(function () {
    Sleep::fake(false);
});

it('masks a number down to its first four and last three characters', function (string $phone, string $masked) {
    expect(Phone::mask($phone))->toBe($masked);
})->with([
    'a domestic mobile' => ['09121234567', '0912****567'],
    'an E.164 number' => ['+989121234567', '+989****567'],
    'a number too short to keep a head and a tail' => ['1234567', '****'],
]);

it('cleans urls, secrets and numbers out of gateway errors', function () {
    $raw = 'cURL error 28: timed out for https://api.kavenegar.com/v1/kavenegar-secret-key/sms/send.json?receptor=09121234567 (key kavenegar-secret-key, to 09121234567)';

    expect(GatewayError::clean($raw, ['kavenegar-secret-key'], ['09121234567']))
        ->toBe('cURL error 28: timed out for [url] (key [redacted], to 0912****567)');
});

it('logs a kavenegar send with the number masked', function () {
    Http::fake(['api.kavenegar.com/*' => Http::response(['return' => ['status' => 200], 'entries' => [['messageid' => 42]]])]);
    Log::spy();

    (new KavenegarSmsDriver)->send('09121234567', 'کد ورود شما: 482913');

    Log::shouldHaveReceived('info')
        ->withArgs(fn (string $message, array $context) => $message === 'SMS dispatched via Kavenegar'
            && $context === ['to' => '0912****567', 'message_id' => 42]);
});

it('sends the kavenegar recipient and text in the POST body, never in the URL', function () {
    Http::fake(['api.kavenegar.com/*' => Http::response(['return' => ['status' => 200]])]);

    (new KavenegarSmsDriver)->send('09121234567', 'کد ورود شما: 482913');

    Http::assertSent(fn (ClientRequest $request) => $request->method() === 'POST'
        && ! str_contains(urldecode($request->url()), '09121234567')
        && ! str_contains(urldecode($request->url()), '482913')
        && $request['receptor'] === '09121234567'
        && $request['message'] === 'کد ورود شما: 482913');
});

it('keeps the key, the number and the text out of a kavenegar transport error', function () {
    Http::fake(fn () => throw new ConnectionException(
        'cURL error 28: Operation timed out after 10001 milliseconds for https://api.kavenegar.com/v1/kavenegar-secret-key/sms/send.json?receptor=09121234567&message=482913'
    ));

    $error = null;

    try {
        (new KavenegarSmsDriver)->send('09121234567', 'کد ورود شما: 482913');
    } catch (RuntimeException $exception) {
        $error = $exception;
    }

    expect($error)->toBeInstanceOf(RuntimeException::class)
        ->and($error->getMessage())->toContain('cURL error 28')
        ->and($error->getMessage())->not->toContain('kavenegar-secret-key')
        ->and($error->getMessage())->not->toContain('09121234567')
        ->and($error->getMessage())->not->toContain('482913')
        ->and($error->getPrevious())->toBeNull();
});

it('keeps the full number out of a kavenegar rejection', function () {
    Http::fake(['api.kavenegar.com/*' => Http::response(['return' => ['status' => 411, 'message' => 'receptor 09121234567 is invalid']], 411)]);

    expect(fn () => (new KavenegarSmsDriver)->send('09121234567', 'hello'))
        ->toThrow(RuntimeException::class, 'Kavenegar rejected the message (status 411): receptor 0912****567 is invalid');
});

it('masks the number in twilio logs and errors, even where twilio repeats it', function () {
    Http::fake(['api.twilio.com/*' => Http::response(['code' => 21211, 'message' => "The 'To' number +989121234567 is not a valid phone number."], 400)]);
    Log::spy();

    expect(fn () => app(SmsManager::class)->driver('twilio')->send('09121234567', 'hi'))
        ->toThrow(RuntimeException::class, "The 'To' number +989****567 is not a valid phone number.");

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context) => $context['to'] === '+989****567'
            && ! str_contains((string) json_encode($context), '9121234567'));
});

it('keeps the number out of a twilio transport error', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 7: connection refused while sending to +989121234567 via https://api.twilio.com/2010-04-01/Accounts/AC1/Messages.json'));
    Log::spy();

    expect(fn () => app(SmsManager::class)->driver('twilio')->send('09121234567', 'hi'))
        ->toThrow(RuntimeException::class, 'Twilio send failed: cURL error 7: connection refused while sending to +989****567 via [url]');

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context) => $message === 'Twilio sms transport failed' && $context['to'] === '+989****567');
});

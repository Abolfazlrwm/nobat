<?php

namespace App\Support;

class ContactLink
{
    private const MAX_LENGTH = 2048;

    /**
     * The operator's contact link (NOBAT_CONTACT_URL), or null when it is
     * unset or not a link the landing page may render.
     */
    public static function fromConfig(): ?string
    {
        $value = config('nobat.contact_url');

        return is_string($value) ? self::normalize($value) : null;
    }

    /** A single public mailbox, never a mailto URI with headers. */
    public static function emailFromConfig(): ?string
    {
        $value = config('nobat.contact_email');
        $email = is_string($value) ? trim($value) : '';

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strpbrk($email, '%?#"') !== false) {
            return null;
        }

        return $email;
    }

    /**
     * Accepts an https:// page, a mailto: address or a tel: number and
     * returns it trimmed. The value ends up in an href on a public page,
     * so anything else (javascript:, data:, plain http:, whitespace inside
     * the link) is dropped instead of rendered.
     */
    public static function normalize(string $value): ?string
    {
        $value = trim($value);

        if ($value === '' || strlen($value) > self::MAX_LENGTH || preg_match('/[\s\x00-\x1F\x7F]/u', $value) !== 0) {
            return null;
        }

        $scheme = strtolower((string) strstr($value, ':', true));
        $target = substr($value, strlen($scheme) + 1);

        $valid = match ($scheme) {
            'https' => filter_var($value, FILTER_VALIDATE_URL) !== false,
            'mailto' => filter_var(explode('?', $target, 2)[0], FILTER_VALIDATE_EMAIL) !== false,
            'tel' => preg_match('/^\+?[0-9][0-9().-]{2,30}$/', $target) === 1,
            default => false,
        };

        return $valid ? $value : null;
    }
}

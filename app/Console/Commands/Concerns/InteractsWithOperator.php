<?php

namespace App\Console\Commands\Concerns;

use Closure;
use Illuminate\Support\Str;

use function Laravel\Prompts\text;

/**
 * Shared by the operator's account commands: values come from options first
 * and are asked for on an interactive console, one-time passwords look the
 * same everywhere, and prompts and validation messages stay in English
 * whatever the application locale is.
 */
trait InteractsWithOperator
{
    /**
     * @param  Closure(): int  $callback
     */
    protected function inEnglish(Closure $callback): int
    {
        $locale = app()->getLocale();
        app()->setLocale('en');

        try {
            return $callback();
        } finally {
            app()->setLocale($locale);
        }
    }

    /**
     * The trimmed value of an option, or null when it was not given.
     */
    protected function filled(string $option): ?string
    {
        $value = $this->option($option);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * The given value, or an answer when the console is interactive; an
     * empty string otherwise, so validation can name what is missing.
     */
    protected function orAsk(?string $value, string $label, string $default = '', string $hint = ''): string
    {
        if ($value !== null || ! $this->input->isInteractive()) {
            return $value ?? '';
        }

        return trim(text(label: $label, default: $default, required: true, hint: $hint));
    }

    /**
     * Sixteen letters and digits: easy to paste or read out, shown once.
     */
    protected function oneTimePassword(): string
    {
        return Str::password(16, symbols: false);
    }
}

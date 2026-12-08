<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the visitor's colour theme and light/dark preference with the Blade
 * shell, so the first paint already has the right palette and mode — no
 * flash of the light theme before the JavaScript bundle runs.
 *
 * Both values come from plain (unencrypted) cookies written by the client
 * and are accepted only from a fixed allow-list.
 */
class HandleAppearance
{
    public const THEME_COOKIE = 'nobat_theme';

    public const APPEARANCE_COOKIE = 'appearance';

    public const THEMES = ['firouzeh', 'zafaran', 'anar', 'lajvard', 'khonsa'];

    public const DEFAULT_THEME = 'firouzeh';

    public const APPEARANCES = ['light', 'dark', 'system'];

    /** Browser chrome colour per theme (light, dark) for <meta name="theme-color">. */
    public const THEME_COLORS = [
        'firouzeh' => ['#137673', '#0a0a0a'],
        'zafaran' => ['#ad510b', '#0a0a0a'],
        'anar' => ['#ae243b', '#0a0a0a'],
        'lajvard' => ['#2948ae', '#0a0a0a'],
        'khonsa' => ['#171717', '#0a0a0a'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $theme = $request->cookie(self::THEME_COOKIE);
        $theme = is_string($theme) && in_array($theme, self::THEMES, true) ? $theme : self::DEFAULT_THEME;

        $appearance = $request->cookie(self::APPEARANCE_COOKIE);
        $appearance = is_string($appearance) && in_array($appearance, self::APPEARANCES, true) ? $appearance : 'system';

        View::share('theme', $theme);
        View::share('appearance', $appearance);
        View::share('themeColors', self::THEME_COLORS[$theme]);

        return $next($request);
    }
}

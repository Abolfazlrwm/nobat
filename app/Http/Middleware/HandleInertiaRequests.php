<?php

namespace App\Http\Middleware;

use App\Support\ContactLink;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'version' => config('app.version'),
            'demo' => (bool) config('nobat.demo'),
            'contactUrl' => fn () => ContactLink::fromConfig(),
            'contactEmail' => fn () => ContactLink::emailFromConfig(),
            'locale' => fn () => app()->getLocale(),
            'auth' => [
                'user' => $request->user() ? array_merge($request->user()->only('id', 'name', 'email'), [
                    'roles' => $request->user()->getRoleNames(),
                    'is_super_admin' => $request->user()->isSuperAdmin(),
                ]) : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],
        ]);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Hosted;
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
        $user = $request->user();
        $abilities = [...array_keys(User::PERMISSIONS), 'view_games', 'manage_channels'];

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'can' => collect($abilities)
                    ->mapWithKeys(fn (string $ability) => [$ability => $user?->can($ability) ?? false])
                    ->all(),
            ],
            // Where the panel's "public page" link goes: the user's channel, or the main site.
            // Not "channel": pages about a channel send their own prop by that name.
            'userChannel' => fn () => $user?->channel?->toSummary(),
            'hosted' => fn () => ['domain' => Hosted::domain(), 'active' => Hosted::is($request)],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}

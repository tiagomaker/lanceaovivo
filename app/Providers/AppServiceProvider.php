<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePermissions();

        // `composer dev` also runs the scheduler, which drives the automatic match feeds.
        if ($this->app->runningInConsole()) {
            DevCommands::artisan('schedule:work', 'scheduler');
        }
    }

    /**
     * One gate per user permission. The master passes every check.
     */
    protected function configurePermissions(): void
    {
        // A master passes every check of its own panel (main site or channel);
        // overseeing channels belongs to the main site's master alone.
        Gate::before(fn (User $user, string $ability): ?bool => $user->is_master && $ability !== 'manage_channels' ? true : null);
        Gate::define('manage_channels', fn (User $user): bool => $user->is_master && $user->channel_id === null);

        foreach (array_keys(User::PERMISSIONS) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }

        // The games list is the starting point for narrators and schedulers alike.
        Gate::define('view_games', fn (User $user): bool => $user->hasPermission('narrate') || $user->hasPermission('manage_games'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

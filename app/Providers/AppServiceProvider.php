<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\DevCommands;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use PDO;
use Pdo\Sqlite;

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
        $this->configureAccountEmails();
        $this->configureSearch();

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
        Gate::define('manage_channels', fn (User $user): bool => $user->isSiteMaster());

        foreach (array_keys(User::PERMISSIONS) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }

        // The games list is the starting point for narrators and schedulers alike.
        Gate::define('view_games', fn (User $user): bool => $user->hasPermission('narrate') || $user->hasPermission('manage_games'));
    }

    /**
     * The account e-mails (confirm the address, reset the password) in the
     * site's voice: the person's name, their channel when they have one, and
     * how long the link lasts. The look comes from resources/views/vendor/mail.
     */
    protected function configureAccountEmails(): void
    {
        $firstName = fn (User $user): string => trim(strtok(trim($user->name), ' ') ?: '');
        $greeting = fn (User $user): string => $firstName($user) !== '' ? "Olá, {$firstName($user)}!" : 'Olá!';

        VerifyEmail::toMailUsing(function (User $user, string $url) use ($greeting): MailMessage {
            $channel = $user->channel?->name;

            return (new MailMessage)
                ->subject('Confirme seu e-mail no Lance ao Vivo')
                ->greeting($greeting($user))
                ->line($channel
                    ? "Falta só um passo para o canal **{$channel}** entrar em campo: confirme que este e-mail é seu."
                    : 'Falta só um passo: confirme que este e-mail é seu.')
                ->action('Confirmar e-mail', $url)
                ->line('O link vale por '.config('auth.verification.expire', 60).' minutos. Depois disso, entre na sua conta e peça um novo.')
                ->line('Se você não criou uma conta no Lance ao Vivo, pode ignorar esta mensagem.');
        });

        ResetPassword::toMailUsing(function (User $user, string $token) use ($greeting): MailMessage {
            // Same address as Laravel's own, on the domain the request came from
            // (channel accounts sign in on the hosted domain).
            $url = url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
            $channel = $user->channel?->name;

            return (new MailMessage)
                ->subject('Redefina sua senha do Lance ao Vivo')
                ->greeting($greeting($user))
                ->line($channel
                    ? "Pediram uma nova senha para a sua conta do canal **{$channel}** no Lance ao Vivo."
                    : 'Pediram uma nova senha para a sua conta no Lance ao Vivo.')
                ->action('Criar nova senha', $url)
                ->line('O link vale por '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60).' minutos.')
                ->line('Se não foi você que pediu, ignore esta mensagem: sua senha continua a mesma.');
        });
    }

    /**
     * fold(text) in SQLite: lower case without accents, so the panel's search
     * finds "Grêmio" when someone types "gremio" (App\Support\Listing).
     */
    protected function configureSearch(): void
    {
        Event::listen(function (ConnectionEstablished $event) {
            $pdo = $event->connection->getPdo();
            $fold = fn (mixed $value): ?string => $value === null ? null : Str::lower(Str::ascii((string) $value));

            if ($pdo instanceof Sqlite) {
                $pdo->createFunction('fold', $fold, 1, PDO::SQLITE_DETERMINISTIC);
            }
        });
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

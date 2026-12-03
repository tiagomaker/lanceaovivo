<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Channel;
use App\Models\User;
use App\Support\Hosted;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Errors reach people as plain Portuguese, in the site's look: never as
 * Laravel's page in a pop-up, a database message or English.
 */
class FriendlyErrorsTest extends TestCase
{
    use RefreshDatabase;

    private const SQL = 'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: game_lineups.game_id';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.debug' => false]);

        Route::middleware('web')->group(function () {
            Route::match(['get', 'put'], '/_test/broken', fn () => throw new QueryException('sqlite', 'insert into game_lineups', [], new RuntimeException(self::SQL)));
            Route::put('/_test/refused', fn () => abort(403, 'Só o próprio master pode alterar a conta master.'));
            Route::get('/_test/page', fn () => 'ok');
        });
    }

    /** @return array<string, string> */
    private function inertia(array $extra = []): array
    {
        $version = (string) app(HandleInertiaRequests::class)->version(request());

        return ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Requested-With' => 'XMLHttpRequest', ...$extra];
    }

    public function test_a_form_that_breaks_goes_back_with_a_plain_message(): void
    {
        $this->from('/_test/page')
            ->put('/_test/broken', [], $this->inertia())
            ->assertStatus(303)
            ->assertRedirect('/_test/page');

        $toast = $this->flashedToast();
        $this->assertSame('error', $toast['type'] ?? null);
        $this->assertStringContainsString('Algo deu errado do nosso lado', $toast['message']);
        $this->assertStringNotContainsString('SQLSTATE', $toast['message']);
    }

    public function test_a_refusal_keeps_the_reason_written_for_people(): void
    {
        $this->from('/_test/page')->put('/_test/refused', [], $this->inertia())->assertStatus(303);

        $this->assertSame('Só o próprio master pode alterar a conta master.', $this->flashedToast()['message']);
    }

    public function test_a_page_that_cant_be_shown_loads_as_the_sites_error_page(): void
    {
        $this->get('/nao-existe-esta-pagina', $this->inertia())
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/nao-existe-esta-pagina'));

        $this->get('/nao-existe-esta-pagina')
            ->assertNotFound()
            ->assertSee('Página não encontrada')
            ->assertSee('Ir para os jogos')
            ->assertDontSee('Not Found');
    }

    public function test_a_background_refresh_that_fails_is_left_alone(): void
    {
        $this->get('/_test/broken', $this->inertia(['X-Inertia-Partial-Data' => 'game', 'X-Inertia-Partial-Component' => 'games/Show']))
            ->assertStatus(500);
    }

    public function test_server_errors_never_show_the_database_message(): void
    {
        $this->get('/_test/broken')
            ->assertStatus(500)
            ->assertSee('Algo deu errado')
            ->assertSee('Lance ao Vivo')
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('game_lineups');

        $this->getJson('/_test/broken')
            ->assertStatus(500)
            ->assertJsonMissingPath('exception')
            ->assertDontSee('SQLSTATE');
    }

    public function test_the_error_pages_stand_alone(): void
    {
        // No Vite, no app shell: they must show even when the app is broken.
        $html = $this->get('/nao-existe-esta-pagina')->getContent();

        $this->assertStringNotContainsString('/build/', (string) $html);
        $this->assertStringContainsString('lang="pt-BR"', (string) $html);
    }

    public function test_the_confirmation_email_speaks_for_the_site_and_the_channel(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Ana Souza', 'channel_id' => Channel::factory()->create(['name' => 'Várzea do Bairro'])->id]);

        $mail = (new VerifyEmail)->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Confirme seu e-mail no Lance ao Vivo', $mail->subject);
        $this->assertSame('Olá, Ana!', $mail->greeting);
        $this->assertStringContainsString('Várzea do Bairro', $html);
        $this->assertStringContainsString('Confirmar e-mail', $html);
        $this->assertStringContainsString('icon-192.png', $html);
        $this->assertStringContainsString('#f2b33d', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringNotContainsString('Laravel', $html);
    }

    public function test_the_password_email_links_to_the_domain_the_account_signs_in_on(): void
    {
        Notification::fake();
        $user = User::factory()->create(['name' => 'Bruno', 'channel_id' => Channel::factory()->create()->id]);

        $this->post('http://'.Hosted::domain().'/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $mail = $notification->toMail($user);

            return $mail->subject === 'Redefina sua senha do Lance ao Vivo'
                && $mail->actionText === 'Criar nova senha'
                && str_starts_with((string) $mail->actionUrl, 'http://'.Hosted::domain().'/reset-password/');
        });
    }

    /** @return array{type: string, message: string} */
    private function flashedToast(): array
    {
        return session('inertia.flash_data')['toast'] ?? [];
    }
}

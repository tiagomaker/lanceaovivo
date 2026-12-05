<?php

namespace Tests\Feature;

use App\Notifications\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['lanceaovivo.contact_email' => 'dono@site.test']);
    }

    public function test_a_message_is_mailed_to_the_site_owner(): void
    {
        $this->from('/')
            ->post('/contato', [
                'name' => 'Ana Torcedora',
                'email' => 'ana@exemplo.com',
                'message' => "Achei um erro no placar.\n\nO gol foi aos 45+2 [link](http://x.test).",
            ])
            ->assertRedirect('/')
            ->assertSessionHasNoErrors();

        Notification::assertSentOnDemand(ContactMessage::class, function (ContactMessage $n, array $channels, AnonymousNotifiable $to) {
            $mail = $n->toMail($to);

            return $to->routes['mail'] === 'dono@site.test'
                && $mail->replyTo === [['ana@exemplo.com', 'Ana Torcedora']]
                && str_contains($mail->subject, 'Ana Torcedora')
                && in_array('O gol foi aos 45+2 \[link\](http://x.test).', $mail->introLines, true);
        });
    }

    public function test_the_fields_are_checked(): void
    {
        $this->from('/')
            ->post('/contato', ['name' => '', 'email' => 'não-é-email', 'message' => 'curta'])
            ->assertSessionHasErrors(['name', 'email', 'message']);

        Notification::assertNothingSent();
    }

    public function test_bots_that_fill_the_hidden_field_are_refused(): void
    {
        $this->from('/')
            ->post('/contato', [
                'name' => 'Bot',
                'email' => 'bot@spam.test',
                'message' => 'Compre seguidores baratos agora mesmo',
                'website' => 'https://spam.test',
            ])
            ->assertSessionHasErrors('website');

        Notification::assertNothingSent();
    }

    public function test_the_form_is_rate_limited(): void
    {
        $data = ['name' => 'Ana', 'email' => 'ana@exemplo.com', 'message' => 'Uma mensagem qualquer aqui'];

        for ($i = 0; $i < 5; $i++) {
            $this->from('/')->post('/contato', $data)->assertRedirect('/');
        }

        $this->from('/')->post('/contato', $data)->assertStatus(429);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanonicalHostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.url' => 'https://lanceaovivo.com.br', 'lanceaovivo.hosted_domain' => 'meu.lanceaovivo.com.br']);
        $this->app->detectEnvironment(fn () => 'production');
    }

    public function test_old_addresses_and_www_move_to_the_main_address(): void
    {
        $this->get('https://lanceaovivo.consultor.dev.br/5/gremio-x-mirassol?aba=tabela')
            ->assertRedirect('https://lanceaovivo.com.br/5/gremio-x-mirassol?aba=tabela')
            ->assertStatus(301);
        $this->get('http://www.lanceaovivo.com.br/')->assertRedirect('https://lanceaovivo.com.br/')->assertStatus(301);

        // A form keeps its method.
        $this->post('https://lanceaovivo.consultor.dev.br/login')->assertStatus(308);
    }

    public function test_plain_http_moves_to_https_on_the_same_host(): void
    {
        $this->get('http://lanceaovivo.com.br/login')->assertRedirect('https://lanceaovivo.com.br/login');
        $this->get('http://meu.lanceaovivo.com.br/cadastro')->assertRedirect('https://meu.lanceaovivo.com.br/cadastro');
    }

    public function test_the_real_addresses_are_served(): void
    {
        $this->get('https://lanceaovivo.com.br/')->assertOk();
        $this->get('https://meu.lanceaovivo.com.br/')->assertOk();
    }

    public function test_nothing_moves_outside_production(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('http://127.0.0.1/')->assertOk();
    }
}

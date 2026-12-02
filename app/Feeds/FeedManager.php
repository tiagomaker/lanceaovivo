<?php

namespace App\Feeds;

use App\Feeds\Data\FeedReference;
use App\Feeds\Providers\EspnProvider;
use App\Feeds\Providers\GeProvider;
use App\Feeds\Providers\TerraProvider;
use App\Feeds\Providers\UolProvider;
use Illuminate\Contracts\Container\Container;

/** Knows every online source and which one a pasted link belongs to. */
class FeedManager
{
    /** @var array<string, class-string<FeedProvider>> */
    private const PROVIDERS = [
        'espn' => EspnProvider::class,
        'ge' => GeProvider::class,
        'uol' => UolProvider::class,
        'terra' => TerraProvider::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function provider(string $key): FeedProvider
    {
        $class = self::PROVIDERS[$key] ?? throw new FeedException("Fonte desconhecida: {$key}.");

        return $this->container->make($class);
    }

    /** @throws FeedException when no source understands the link */
    public function resolve(string $url): FeedReference
    {
        foreach (array_keys(self::PROVIDERS) as $key) {
            if ($reference = $this->provider($key)->resolveUrl($url)) {
                return $reference;
            }
        }

        throw new FeedException(
            'Esse link não é de uma fonte suportada. Funcionam links da página do jogo na ESPN '
            .'(espn.com.br/futebol/partida/...), no ge (ge.globo.com/.../jogo/...), no UOL (placar.uol.com.br/...-x-....htm) '
            .'e no Terra (terra.com.br/esportes/.../ao-vivo/.../12345/).'
        );
    }
}

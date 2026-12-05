<?php

namespace App\Models;

use App\Support\Hosted;
use Carbon\CarbonImmutable;
use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Someone's own broadcast space on the hosted domain: their teams, games and
 * team of narrators, at meu.lanceaovivo.com.br/slug. Its master user (the
 * person who signed up) has every permission inside it, and nothing outside.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property CarbonImmutable|null $suspended_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Channel extends Model
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory;

    /** Lowercase letters, digits and single dashes, starting with a letter. */
    public const SLUG_PATTERN = '[a-z][a-z0-9]*(?:-[a-z0-9]+)*';

    /**
     * Addresses a channel cannot take: paths of the app itself and names that
     * would pass for the site's own pages.
     */
    private const RESERVED = [
        'admin', 'api', 'app', 'ajuda', 'broadcasting', 'build', 'cadastro', 'canal', 'canais', 'conta',
        'contato', 'dashboard', 'email', 'entrar', 'favicon', 'forgot-password', 'grenal', 'jogo', 'jogos', 'lance',
        'lanceaovivo', 'login', 'logout', 'master', 'meu', 'noticias', 'painel', 'privacidade', 'register', 'reset-password',
        'robots', 'sair', 'settings', 'sobre', 'storage', 'suporte', 'sw', 'termos', 'two-factor-challenge',
        'up', 'user', 'usuarios', 'www',
    ];

    protected $fillable = ['name', 'slug'];

    /**
     * The {channel} route parameter: a slug that is not a reserved word.
     * Domain routes are matched before the rest, so without this the hosted
     * domain's /login or /dashboard would be taken for a channel's page.
     */
    public static function routePattern(): string
    {
        $reserved = implode('|', array_map(fn (string $word) => preg_quote($word, '#'), self::RESERVED));

        return "(?!(?:{$reserved})(?![a-z0-9-]))".self::SLUG_PATTERN.'';
    }

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasOne<User, $this> */
    public function owner(): HasOne
    {
        return $this->hasOne(User::class)->where('is_master', true);
    }

    /** @return HasMany<Team, $this> */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** @return HasMany<Game, $this> */
    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** The channel's public page: https://meu.lanceaovivo.com.br/slug */
    public function url(bool $absolute = true): string
    {
        return route('channels.show', ['channel' => $this->slug], $absolute);
    }

    /** @return array{id: int, name: string, slug: string, url: string, address: string} */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'url' => $this->url(),
            'address' => Hosted::domain().'/'.$this->slug,
        ];
    }

    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
        ];
    }
}

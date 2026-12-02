<?php

namespace App\Models;

use App\Models\Concerns\BelongsToChannel;
use App\Models\Concerns\InChannel;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property int|null $channel_id
 * @property-read Channel|null $channel
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property bool $is_master
 * @property list<string>|null $permissions
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'permissions'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements BelongsToChannel, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InChannel, Notifiable, TwoFactorAuthenticatable;

    /**
     * What a panel user can be allowed to do. The master account always has
     * every permission and cannot be deleted. A channel's master (whoever
     * signed it up) is master only inside that channel.
     */
    public const PERMISSIONS = [
        'narrate' => [
            'label' => 'Narrar jogos',
            'description' => 'Abre a tela ao vivo: lances, placar, escalação e estatísticas.',
        ],
        'manage_games' => [
            'label' => 'Gerenciar jogos',
            'description' => 'Cria, edita e exclui jogos da agenda.',
        ],
        'manage_teams' => [
            'label' => 'Gerenciar times',
            'description' => 'Cadastra times, escudos e elencos.',
        ],
        'manage_users' => [
            'label' => 'Gerenciar usuários',
            'description' => 'Convida pessoas para o painel e define o que cada uma pode fazer.',
        ],
    ];

    /**
     * @return list<array{key: string, label: string, description: string}>
     */
    public static function permissionOptions(): array
    {
        $options = [];
        foreach (self::PERMISSIONS as $key => $permission) {
            $options[] = ['key' => $key, ...$permission];
        }

        return $options;
    }

    /**
     * The main site's master: oversees every channel and can change or delete
     * anything in them, besides running the main site.
     */
    public function isSiteMaster(): bool
    {
        return $this->is_master && $this->channel_id === null;
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_master || in_array($permission, $this->permissions ?? [], true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_master' => 'boolean',
            'permissions' => 'array',
        ];
    }
}

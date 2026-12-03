<?php

namespace App\Http\Controllers\Hosted;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\User;
use App\Support\Hosted;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public sign-up: creates a channel and its master account. The panel opens
 * once the e-mail address is confirmed.
 */
class RegisterController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('hosted/Register', [
            'domain' => Hosted::domain(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $slug = $request->input('channel_slug');
        $request->merge(['channel_slug' => is_string($slug) ? strtolower(trim($slug)) : $slug]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // "bail": a field that isn't text stops at the first message, before the checks that need text.
            'email' => ['bail', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['bail', 'required', 'string', Password::defaults(), 'confirmed'],
            'channel_name' => ['required', 'string', 'max:80'],
            'channel_slug' => [
                'bail', 'required', 'string', 'min:3', 'max:30', 'regex:/^'.Channel::SLUG_PATTERN.'$/',
                Rule::unique(Channel::class, 'slug'),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (Channel::isReserved((string) $value)) {
                        $fail('Esse endereço é reservado. Escolha outro.');
                    }
                },
            ],
        ], [
            'email.unique' => 'Já existe uma conta com esse e-mail. Entre com ela ou use outro.',
            'channel_slug.regex' => 'Use letras minúsculas, números e hífens, começando por uma letra.',
            'channel_slug.unique' => 'Esse endereço já é de outro canal.',
        ], [
            'name' => 'seu nome',
            'channel_name' => 'nome do canal',
            'channel_slug' => 'endereço do canal',
        ]);

        $user = DB::transaction(function () use ($data) {
            $channel = Channel::create(['name' => $data['channel_name'], 'slug' => $data['channel_slug']]);

            $user = new User;
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'permissions' => array_keys(User::PERMISSIONS),
            ]);
            $user->forceFill(['channel_id' => $channel->id, 'is_master' => true])->save();

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('verification.notice');
    }
}

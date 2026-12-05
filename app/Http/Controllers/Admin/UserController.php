<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ChannelLimits;
use App\Support\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = Listing::search($request);
        $query = Listing::filter(User::query()->inChannel($request->user()->channel_id), $search, ['name', 'email'])
            ->orderByDesc('is_master')
            ->orderBy('name');
        $page = Listing::page($query, $request, 25, fn (User $user) => $this->summary($user));

        return Inertia::render('admin/users/Index', [
            'users' => $page['items'],
            'pagination' => $page['pagination'],
            'search' => $search,
            'permissions' => User::permissionOptions(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/users/Form', [
            'user' => null,
            'permissions' => User::permissionOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($limit = ChannelLimits::reached($request->user(), 'members')) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $limit]);

            return back();
        }

        $data = $this->validated($request);

        $user = new User;
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'permissions' => $data['permissions'],
        ]);
        $user->email_verified_at = now();
        // Joins the channel of whoever invited them (or the main site).
        $user->channel_id = $request->user()->channel_id;
        $user->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} já pode entrar no painel."]);

        return to_route('admin.users.index');
    }

    public function edit(Request $request, User $user): Response
    {
        $this->guardMaster($request, $user);

        return Inertia::render('admin/users/Form', [
            'user' => $this->summary($user),
            'permissions' => User::permissionOptions(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guardMaster($request, $user);

        $data = $this->validated($request, $user);

        if (! $user->is_master
            && $user->is($request->user())
            && ! in_array('manage_users', $data['permissions'], true)) {
            throw ValidationException::withMessages([
                'permissions' => 'Você não pode tirar de si mesmo a permissão de gerenciar usuários.',
            ]);
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            // The master always holds every permission.
            'permissions' => $user->is_master ? array_keys(User::PERMISSIONS) : $data['permissions'],
        ]);

        if ($data['password'] !== null) {
            $user->password = $data['password'];
        }

        $user->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuário atualizado.']);

        // The site master editing a channel's account goes back to that channel.
        return $user->channel_id !== $request->user()->channel_id
            ? to_route('admin.channels.show', $user->channel_id)
            : to_route('admin.users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $message = match (true) {
            $user->is_master && $user->channel_id !== null => 'Essa conta é de quem criou o canal. Para removê-la, exclua o canal.',
            $user->is_master => 'O usuário master não pode ser excluído.',
            $user->is($request->user()) => 'Você não pode excluir a própria conta por aqui.',
            default => null,
        };

        if ($message !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return back();
        }

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} não tem mais acesso ao painel."]);

        return $user->channel_id !== $request->user()->channel_id ? back() : to_route('admin.users.index');
    }

    /**
     * Only the master edits the master account; the site master may also
     * edit a channel's master.
     */
    private function guardMaster(Request $request, User $user): void
    {
        $allowed = ! $user->is_master
            || $user->is($request->user())
            || ($user->channel_id !== null && $request->user()->isSiteMaster());

        abort_unless($allowed, 403, 'Só o próprio master pode alterar a conta master.');
    }

    /**
     * @return array{name: string, email: string, password: string|null, permissions: list<string>}
     */
    private function validated(Request $request, ?User $user = null): array
    {
        /** @var array{name: string, email: string, password?: string|null, permissions?: list<string>|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique(User::class)->ignore($user?->id),
            ],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::defaults(), 'confirmed'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys(User::PERMISSIONS))],
        ]);

        return [
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'] ?? null,
            'permissions' => $data['permissions'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_master' => $user->is_master,
            'permissions' => $user->is_master ? array_keys(User::PERMISSIONS) : ($user->permissions ?? []),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}

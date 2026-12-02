<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\PushSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** "Avisar gols": a browser follows or stops following one match. */
class PushSubscriptionController extends Controller
{
    public function store(Request $request, Game $game): Response
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', Rule::in(['aes128gcm', 'aesgcm'])],
        ]);

        $subscription = PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
            ],
        );
        $subscription->games()->syncWithoutDetaching([$game->id]);

        return response()->noContent();
    }

    public function destroy(Request $request, Game $game): Response
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);

        $subscription = PushSubscription::query()->where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))->first();
        if ($subscription) {
            $subscription->games()->detach($game->id);
            if (! $subscription->games()->exists()) {
                $subscription->delete();
            }
        }

        return response()->noContent();
    }
}

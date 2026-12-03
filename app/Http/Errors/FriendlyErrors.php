<?php

namespace App\Http\Errors;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * What a person sees when something goes wrong inside the app's own
 * screens (Inertia visits): never Laravel's error page in a pop-up.
 *
 * - A form that fails goes back to its page with a plain message.
 * - A page that can't be shown loads in full, as the site's error page.
 * - A background refresh (a poll) is left alone: the page just waits for the next one.
 *
 * With APP_DEBUG on, developers keep Laravel's own error screens.
 */
class FriendlyErrors
{
    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! $request->hasHeader('X-Inertia') || $status < 400 || in_array($status, [409, 422], true)
            || (config('app.debug') && $status >= 500)) {
            return $response;
        }

        if ($request->isMethod('GET')) {
            $background = $request->hasHeader('X-Inertia-Partial-Data') || $request->hasHeader('X-Inertia-Partial-Except')
                || $request->header('Purpose') === 'prefetch';

            return $background
                ? $response
                : Inertia::location($request->fullUrl());
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => self::message($status, $e)]);

        return back(303);
    }

    /** A message for a person, never the exception's technical text. */
    public static function message(int $status, ?Throwable $e = null): string
    {
        // Messages written for people on purpose: abort(403, 'Só o próprio master...').
        $own = $e?->getMessage();
        if ($status === 403 && $own && $own !== 'This action is unauthorized.') {
            return __($own);
        }

        return match (true) {
            $status === 401 => 'Sua sessão terminou. Entre de novo para continuar.',
            $status === 403 => 'Você não tem permissão para fazer isso.',
            $status === 404 => 'Não encontramos o que você procurava. Talvez tenha sido apagado: recarregue a página.',
            $status === 413 => 'O arquivo enviado é grande demais. Tente um menor.',
            $status === 419 => 'A página ficou aberta muito tempo sem uso. Tente de novo.',
            $status === 429 => 'Muitas tentativas seguidas. Espere um minuto e tente de novo.',
            $status === 503 => 'O site está em uma manutenção rápida. Tente de novo em instantes.',
            $status >= 500 => 'Algo deu errado do nosso lado e o erro já foi registrado. Tente de novo em instantes.',
            default => 'Não deu certo agora. Tente de novo.',
        };
    }
}

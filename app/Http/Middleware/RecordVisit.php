<?php

namespace App\Http\Middleware;

use App\Analytics\Recorder;
use App\Analytics\Visit;
use App\Support\Visitor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts visits to the public pages for the site master's analytics. The
 * visitor cookie is set while handling the request; the writes happen after
 * the response has gone out, and a failure there never reaches the visitor.
 */
class RecordVisit
{
    public function __construct(private readonly Recorder $recorder) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('lanceaovivo.analytics', true) || ! Visit::counts($request)) {
            return $next($request);
        }

        $visitor = Visitor::id($request);
        $response = $next($request);

        if ($response->getStatusCode() === 200) {
            // Kept on the request: terminate() may run on a fresh middleware instance.
            $request->attributes->set('analytics.visit', Visit::from($request, $visitor));
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $visit = $request->attributes->get('analytics.visit');

        if ($visit instanceof Visit) {
            rescue(fn () => $this->recorder->record($visit), report: false);
        }
    }
}

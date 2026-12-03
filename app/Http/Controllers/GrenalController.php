<?php

namespace App\Http\Controllers;

use App\Grenal\GrenalMedia;
use App\Grenal\GrenalPage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** /grenal: the special page about the last round of Grêmio and Inter, from the Grêmio side. */
class GrenalController extends Controller
{
    public function __invoke(GrenalPage $page, GrenalMedia $media): Response
    {
        $timezone = config('lanceaovivo.timezone');
        $today = CarbonImmutable::now($timezone);

        return Inertia::render('Grenal', [
            ...Cache::remember('grenal:page', 60, fn () => $page->data()),
            'media' => $media->get(),
            'programs' => $this->programsFor($today),
            'radios' => config('grenal.radios'),
            'relegated_at' => config('grenal.relegated_at'),
            'today' => $today->format('Y-m-d'),
        ])->withViewData(['meta' => [
            'document_title' => 'Grenal: o Grêmio fica, o Inter cai',
            'title' => 'Grenal especial: o Grêmio fica na Série A, o Inter cai para a B',
            'description' => 'Tudo da dupla depois da última rodada do Brasileirão: jogos, tabela, notícias, vídeos, rádios e a grade de programas de hoje. Do lado azul.',
            'url' => route('grenal'),
            'image' => url('og-grenal.png'),
            'image_alt' => 'Grenal especial do Lance ao Vivo',
            'type' => 'article',
        ]]);
    }

    /**
     * Today's shows, soonest first. Each show repeats on weekdays (1 = Monday ... 7 = Sunday).
     *
     * @return array<int, array<string, mixed>>
     */
    private function programsFor(CarbonImmutable $day): array
    {
        $programs = array_values(array_filter(
            config('grenal.programs', []),
            fn (array $p) => in_array($day->dayOfWeekIso, $p['days'], true)
                && (! isset($p['date']) || $p['date'] === $day->format('Y-m-d')),
        ));
        usort($programs, fn (array $a, array $b) => [$a['start'], $a['name']] <=> [$b['start'], $b['name']]);

        return array_map(fn (array $p) => array_diff_key($p, ['days' => true]), $programs);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Feeds\AutoImporter;
use App\Http\Controllers\Controller;
use App\Models\AutoImport;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Importação automática": which competitions the main site imports by itself. */
class AutoImportController extends Controller
{
    public function index(): Response
    {
        $competitions = AutoImporter::competitions();
        $labels = config('feeds.leagues');

        return Inertia::render('admin/AutoImport', [
            'settings' => AutoImporter::settings(),
            'groups' => collect(config()->array('feeds.auto_import.groups'))->map(fn (array $keys, string $title) => [
                'title' => $title,
                'competitions' => array_map(fn (string $key) => ['value' => $key, 'label' => $competitions[$key]], $keys),
            ])->values(),
            'days' => collect(config()->array('feeds.auto_import.days'))->map(fn (string $label, int $value) => compact('value', 'label'))->values(),
            'every_minutes' => (int) config('feeds.auto_import.every_minutes'),
            'last_run' => Settings::get(AutoImporter::LAST_RUN),
            'recent' => AutoImport::query()
                ->with('game:id,status')
                ->orderByDesc('kickoff_at')->orderByDesc('id')
                ->limit(40)
                ->get()
                ->map(fn (AutoImport $r) => [
                    'id' => $r->id,
                    'match' => "{$r->home} x {$r->away}",
                    'competition' => $competitions[$r->league] ?? $labels[$r->league] ?? $r->league,
                    'kickoff_at' => $r->kickoff_at?->toIso8601String(),
                    'status' => $r->status === AutoImport::IMPORTED ? ($r->game ? 'imported' : 'deleted') : 'failed',
                    'game_id' => $r->game?->id,
                    'error' => $r->error,
                    'attempts' => $r->attempts,
                    'updated_at' => $r->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'leagues' => ['array'],
            'leagues.*' => ['string', Rule::in(array_keys(AutoImporter::competitions()))],
            'days' => ['required', 'integer', Rule::in(array_keys(config('feeds.auto_import.days')))],
        ], [], ['leagues' => 'campeonatos', 'days' => 'dias']);

        $enabled = $request->boolean('enabled');
        $leagues = array_values(array_unique($data['leagues'] ?? []));

        if ($enabled && ! $leagues) {
            return back()->withErrors(['leagues' => 'Marque pelo menos um campeonato para importar.']);
        }

        AutoImporter::save(['enabled' => $enabled, 'leagues' => $leagues, 'days' => (int) $data['days']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled
            ? 'Importação automática ligada. Os jogos começam a chegar nos próximos minutos.'
            : 'Importação automática desligada. Os jogos já importados continuam como estão.']);

        return back();
    }

    /** "Buscar agora": one search right away, with a few imports; the rest follow by themselves. */
    public function run(AutoImporter $importer): RedirectResponse
    {
        if (! AutoImporter::settings()['enabled']) {
            return back()->withErrors(['run' => 'Ligue a importação automática e salve antes de buscar.']);
        }

        @set_time_limit(120);
        $result = $importer->run(5, 45);

        $toast = match (true) {
            $result === null => ['type' => 'success', 'message' => 'Uma busca já está em andamento. Atualize a página em alguns segundos.'],
            $result['found'] === 0 && ! $result['errors'] => ['type' => 'success', 'message' => 'Nenhum jogo a disputar nesses dias nos campeonatos marcados.'],
            default => [
                'type' => $result['failed'] || $result['errors'] ? 'error' : 'success',
                'message' => trim(sprintf(
                    '%d %s, %d %s agora%s.%s',
                    $result['found'], $result['found'] === 1 ? 'jogo encontrado' : 'jogos encontrados',
                    $result['imported'], $result['imported'] === 1 ? 'importado' : 'importados',
                    $result['failed'] ? ", {$result['failed']} com erro" : '',
                    $result['pending'] ? " Os outros {$result['pending']} entram sozinhos nos próximos minutos." : '',
                )),
            ],
        };

        if ($result !== null && $result['errors']) {
            $count = count($result['errors']);
            $toast['message'] .= $count === 1
                ? ' 1 item com falha na consulta à fonte.'
                : " {$count} itens com falha na consulta à fonte.";
        }

        Inertia::flash('toast', $toast);

        return back();
    }
}

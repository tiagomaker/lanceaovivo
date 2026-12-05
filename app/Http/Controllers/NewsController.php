<?php

namespace App\Http\Controllers;

use App\News\FootballNews;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/** /noticias: football headlines, filtered by Série A club, a page at a time. */
class NewsController extends Controller
{
    public function __invoke(Request $request, FootballNews $news): Response
    {
        $clubs = $news->clubs();
        $slug = $request->query('clube');
        $club = is_string($slug) ? collect($clubs)->firstWhere('slug', $slug) : null;

        $items = $news->items($club['slug'] ?? null);
        $perPage = (int) config('news.per_page', 18);
        $page = max(1, (int) $request->query('pagina', 1));
        $last = max(1, (int) ceil(count($items) / $perPage));
        $page = min($page, $last);

        $paginator = new LengthAwarePaginator(
            array_slice($items, ($page - 1) * $perPage, $perPage),
            count($items),
            $perPage,
            $page,
            ['path' => route('news', [], false), 'pageName' => 'pagina'],
        );
        if ($club) {
            $paginator->appends('clube', $club['slug']);
        }

        $title = $club ? "Notícias do {$club['name']}" : 'Notícias do futebol';

        return Inertia::render('News', [
            'news' => $paginator->items(),
            'pagination' => [
                'current' => $paginator->currentPage(),
                'last' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
                'pages' => collect(range(1, $paginator->lastPage()))
                    ->mapWithKeys(fn (int $p) => [$p => $paginator->url($p)])
                    ->all(),
            ],
            'clubs' => $clubs,
            'club' => $club['slug'] ?? null,
        ])->withViewData(['meta' => [
            'document_title' => $title,
            'title' => $title.' | '.config('app.name'),
            'description' => $club
                ? "As últimas manchetes sobre o {$club['name']}, reunidas dos principais sites de futebol."
                : 'As últimas manchetes do futebol, reunidas dos principais sites. Filtre pelo seu time da Série A.',
            'url' => $club ? route('news', ['clube' => $club['slug']]) : route('news'),
            'image' => url('og-image.png'),
            'image_alt' => config('app.name').': notícias do futebol',
            'type' => 'website',
        ]]);
    }
}

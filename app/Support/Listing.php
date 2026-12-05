<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A panel list a page at a time, with an optional search: `?busca=` and
 * `?pagina=`. A page past the end shows the last one.
 */
final class Listing
{
    public const SEARCH = 'busca';

    public const PAGE = 'pagina';

    /** What was typed in the search box, trimmed; empty when nothing. */
    public static function search(Request $request): string
    {
        $value = $request->query(self::SEARCH);

        return is_string($value) ? Str::limit(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 80, '') : '';
    }

    /**
     * Keeps the rows where any of the columns, or of a relation's columns,
     * contains the search, ignoring case and accents.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<literal-string>  $columns
     * @param  array<string, list<literal-string>>  $relations  relation name => its columns
     * @return Builder<TModel>
     */
    public static function filter(Builder $query, string $search, array $columns, array $relations = []): Builder
    {
        if ($search === '') {
            return $query;
        }

        // fold() (AppServiceProvider) drops case and accents on both sides.
        $like = '%'.Str::lower(Str::ascii($search)).'%';

        return $query->where(function (Builder $q) use ($columns, $relations, $like) {
            self::anyContains($q, $columns, $like);
            foreach ($relations as $relation => $fields) {
                $q->orWhereHas($relation, fn (Builder $r) => $r->where(fn (Builder $w) => self::anyContains($w, $fields, $like)));
            }
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<literal-string>  $columns
     */
    private static function anyContains(Builder $query, array $columns, string $like): void
    {
        foreach ($columns as $column) {
            $query->orWhere(new Expression('fold('.$column.')'), 'like', $like);
        }
    }

    /**
     * One page of the query, each row through $map, with what the page's
     * navigation needs.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  Closure(TModel): array<string, mixed>  $map
     * @return array{items: list<array<string, mixed>>, pagination: array{current: int, last: int, total: int, from: int|null, to: int|null, per_page: int}}
     */
    public static function page(Builder $query, Request $request, int $perPage, Closure $map, string $pageName = self::PAGE): array
    {
        $requested = max(1, (int) $request->query($pageName, '1'));
        $total = (clone $query)->toBase()->getCountForPagination();
        $last = max(1, (int) ceil($total / $perPage));

        $paginator = $query->paginate($perPage, ['*'], $pageName, min($requested, $last));

        return [
            'items' => array_values(array_map($map, $paginator->items())),
            'pagination' => [
                'current' => $paginator->currentPage(),
                'last' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'per_page' => $paginator->perPage(),
            ],
        ];
    }
}

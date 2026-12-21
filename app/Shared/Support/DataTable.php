<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Ayudante para tablas con búsqueda, ordenamiento y paginación en el servidor.
 * Solo permite ordenar por columnas de una lista blanca y limita el tamaño
 * de página, de modo que la entrada del usuario nunca llega cruda a SQL.
 */
final class DataTable
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $searchable  Columnas donde buscar con LIKE.
     * @param  list<string>  $sortable  Columnas permitidas para ordenar.
     * @param  array{sort: string, direction: 'asc'|'desc'}  $defaultSort
     */
    public static function paginate(
        Request $request,
        Builder $query,
        array $searchable = [],
        array $sortable = [],
        array $defaultSort = ['sort' => 'id', 'direction' => 'desc'],
    ): LengthAwarePaginator {
        $search = trim((string) $request->query('search', ''));

        if ($search !== '' && $searchable !== []) {
            // Escapa los comodines para que "%" y "_" se busquen literalmente.
            $term = '%'.addcslashes($search, '\\%_').'%';

            $query->where(function (Builder $q) use ($searchable, $term): void {
                foreach ($searchable as $column) {
                    $q->orWhere($column, 'like', $term);
                }
            });
        }

        $sort = (string) $request->query('sort', $defaultSort['sort']);
        $direction = strtolower((string) $request->query('direction', $defaultSort['direction']));

        if (! in_array($sort, $sortable, true)) {
            $sort = $defaultSort['sort'];
        }

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $direction = $defaultSort['direction'];
        }

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        $perPage = max(5, min($perPage, self::MAX_PER_PAGE));

        return $query
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Filtros activos (para devolverlos a la vista y conservar el estado).
     *
     * @return array{search: string, sort: string|null, direction: string|null, per_page: int}
     */
    public static function state(Request $request, string $defaultSort = 'id', string $defaultDirection = 'desc'): array
    {
        return [
            'search' => trim((string) $request->query('search', '')),
            'sort' => (string) $request->query('sort', $defaultSort),
            'direction' => (string) $request->query('direction', $defaultDirection),
            'per_page' => max(5, min((int) $request->query('per_page', self::DEFAULT_PER_PAGE), self::MAX_PER_PAGE)),
        ];
    }
}

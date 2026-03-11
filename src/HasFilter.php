<?php
namespace Hamoood\EloquentFilter;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Scope;

trait HasFilter
{
    protected $filterFetch = ['id'];

    // must not be changed to new scope way
    public function ScopeSortCols($model, array $cols = []): void
    {
        $this->sortCols = array_merge($this->sortCols ?? [], $cols);
    }

    #[Scope]
    protected function filter($model = null, $key = null): void
    {
        $key = $key ?? config('eloquent-filter.request_key', 'filter');

        $filters = request($key, []);

        if (empty($filters)) {
            return;
        }

        $table = $this->getTable();

        foreach ($filters as $filterType => $value) {
            match ($filterType) {
                'sort'   => $this->applySorting($model, $value),
                'limit'  => $this->applyLimit($value),
                'search' => $this->applySearch($model, $value, $table),
                'column' => $this->applyColumnFilters($model, $value, $table),
                'fetch'  => $this->applyFetchFilters($model, $value, $table),
                'range'  => is_array($value) && $this->applyRangeFilters($model, $value, $table),
                default  => null,
            };
        }
    }

    private function applySorting($model, $value): void
    {
        $key  = $value['key'] ?? null;
        $type = strtolower($value['type'] ?? config('eloquent-filter.default_sort_direction', 'asc'));

        if ($key && in_array($key, $this->sortCols ?? [])) {
            $model->orderBy($key, in_array($type, ['asc', 'desc']) ? $type : 'asc');
        }
    }

    private function applyLimit($limit): void
    {
        $maxLimit = $this->filterLimit ?? config('eloquent-filter.default_limit', 1000);

        if (is_numeric($limit) && $maxLimit) {
            $this->perPage = min($limit, $maxLimit);
        }
    }

    private function applySearch($model, $search, string $table): void
    {
        if (empty($search) || empty($this->filterSearchCols)) {
            return;
        }

        $model->where(function ($query) use ($search, $table) {
            if (is_array($search)) {
                foreach ($search as $field => $term) {
                    $column = $this->findKeyOrValue($field, $this->filterSearchCols);
                    if ($column) {
                        $query->orWhereRaw("`{$table}`.`{$column}` LIKE ?", ["%{$term}%"]);
                    }
                }
            } else {
                $query->whereAny($this->filterSearchCols, 'like', "%{$search}%");
            }
        });
    }

    private function applyColumnFilters($model, $filters, string $table): void
    {
        foreach ($filters as $column => $value) {
            if (! empty($this->filterColsChilds) && is_array($value) && isset($this->filterColsChilds[$column])) {
                $model->whereHas($column, function ($query) use ($value, $column) {
                    foreach ($value as $childColumn => $childValue) {
                        $key = $this->findKeyOrValue($childColumn, $this->filterColsChilds[$column]);
                        if ($key) {
                            $query->whereIn($key, explode(',', $childValue));
                        }
                    }
                });
            } elseif (! empty($this->filterCols)) {
                $key = $this->findKeyOrValue($column, $this->filterCols);
                if ($key) {
                    $model->when($value,
                        fn($q) => $q->whereIn("{$table}.{$key}", explode(',', $value)),
                        fn($q) => $q->whereNull("{$table}.{$key}")
                    );
                }
            }
        }
    }

    private function applyFetchFilters($model, $filters, string $table): void
    {
        foreach ($filters as $column => $value) {
            $key = $this->findKeyOrValue($column, $this->filterFetch);
            if ($key) {
                $model->whereIn("{$table}.{$key}", explode(',', $value));
            }
        }
        $model->limit(null);
    }

    private function applyRangeFilters($model, array $ranges, string $table): void
    {
        if (! empty($ranges['column'])) {
            $this->applyRangeColumnFilters($model, $ranges['column'], $table);
        }
        if (! empty($ranges['time'])) {
            $this->applyRangeTimeFilters($model, $ranges['time'], $table);
        }
        if (! empty($ranges['date'])) {
            $this->applyRangeDateFilters($model, $ranges['date'], $table);
        }
    }

    private function applyRangeColumnFilters($model, $columnFilters, string $table): void
    {
        if (empty($this->filterRangeColumn) || empty($columnFilters)) {
            return;
        }

        foreach ($columnFilters as $column => $range) {
            $key = $this->findKeyOrValue($column, $this->filterRangeColumn);
            if (! $key) {
                continue;
            }

            $columnExpr = "`{$table}`.`{$key}`";

            if (isset($range['from'], $range['to'])) {
                $model->whereRaw("{$columnExpr} BETWEEN ? AND ?", [$range['from'], $range['to']]);
            } elseif (isset($range['from'])) {
                $model->whereRaw("{$columnExpr} >= ?", [$range['from']]);
            } elseif (isset($range['to'])) {
                $model->whereRaw("{$columnExpr} <= ?", [$range['to']]);
            }
        }
    }

    private function applyRangeTimeFilters($model, $timeFilters, string $table): void
    {
        if (empty($this->filterRangeTime) || empty($timeFilters)) {
            return;
        }

        foreach ($timeFilters as $column => $range) {
            $key = $this->findKeyOrValue($column, $this->filterRangeTime);
            if (! $key || ! isset($range['from'], $range['to'])) {
                continue;
            }

            [$from, $to] = [$range['from'], $range['to']];

            if (strtotime($from) > strtotime($to)) {
                $model->whereRaw(
                    "(TIME(`{$table}`.`{$key}`) BETWEEN ? AND '23:59:59' OR TIME(`{$table}`.`{$key}`) BETWEEN '00:00:00' AND ?)",
                    [$from, $to]
                );
            } else {
                $model->whereRaw(
                    "TIME(`{$table}`.`{$key}`) BETWEEN ? AND ?",
                    [$from, $to]
                );
            }
        }
    }

    private function applyRangeDateFilters($model, $dateFilters, string $table): void
    {
        if (empty($this->filterRangeDate) || empty($dateFilters)) {
            return;
        }

        foreach ($dateFilters as $column => $range) {
            $key = $this->findKeyOrValue($column, $this->filterRangeDate);
            if (! $key || ! isset($range['from'], $range['to'])) {
                continue;
            }

            $columnExpr = "`{$table}`.`{$key}`";

            $model->whereRaw("{$columnExpr} BETWEEN ? AND ?", [$range['from'], Carbon::createFromDate($range['to'])->endOfDay()]);
        }
    }

    private function findKeyOrValue($needle, array $array): ?string
    {
        return $array[$needle] ?? (in_array($needle, $array, true) ? $needle : null);
    }
}

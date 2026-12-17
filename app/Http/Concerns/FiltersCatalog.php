<?php

namespace App\Http\Concerns;

use Illuminate\Http\Request;

/**
 * Query string filters of the catalog lists, sanitized (invalid values are ignored).
 */
trait FiltersCatalog
{
    /**
     * @return array{q: string, status: string|null}
     */
    protected function baseFilters(Request $request): array
    {
        $q = $request->query('q');
        $status = $request->query('status');

        return [
            'q' => is_string($q) ? mb_substr(trim($q), 0, 100) : '',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : null,
        ];
    }

    protected function intFilter(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_string($value) && ctype_digit($value) && $value !== '' ? (int) $value : null;
    }
}

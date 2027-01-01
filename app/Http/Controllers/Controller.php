<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class Controller
{
    /**
     * @param  Builder<*>  $query
     * @param  list<string>  $sortable
     * @param  array<string, string|callable(Builder<*>, mixed, Request): void>  $filterable
     */
    protected function paginated(
        Builder $query,
        Request $request,
        array $sortable = [],
        ?string $resource = null,
        array $filterable = [],
    ): JsonResponse {
        $this->applyFilters($query, $request, $filterable);

        foreach ((array) $request->input('order', []) as $field => $dir) {
            if (in_array($field, $sortable, true) && in_array($dir, ['asc', 'desc'], true)) {
                $query->orderBy($field, $dir);
            }
        }

        if ($request->has('pagination') && ! $request->boolean('pagination')) {
            $items = $query->get();

            return response()->json([
                'data' => $resource
                    ? $resource::collection($items)->resolve($request)
                    : $items,
            ]);
        }

        $paginator = $query
            ->paginate($request->integer('per_page', 10))
            ->appends($request->query());

        if ($resource) {
            $paginator->through(fn ($item) => (new $resource($item))->resolve($request));
        }

        return response()->json($paginator);
    }

    /**
     * Apply only whitelisted filters from the request.
     *
     * @param  Builder<*>  $query
     * @param  array<string, string|callable(Builder<*>, mixed, Request): void>  $filterable
     */
    protected function applyFilters(Builder $query, Request $request, array $filterable): Builder
    {
        foreach ($filterable as $param => $filter) {
            if (! $request->filled($param)) {
                continue;
            }

            $value = $request->input($param);

            if (is_callable($filter)) {
                $filter($query, $value, $request);

                continue;
            }

            $query->where($filter, $value);
        }

        return $query;
    }

    protected function created(mixed $data, array $headers = [], ?string $message = null): JsonResponse
    {
        $response = $this->jsonResponse($data, 201, $headers);

        if ($message !== null) {
            $response->header('X-Message', $message);
        }

        return $response;
    }

    protected function success(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return $this->jsonResponse($data, $status, $headers);
    }

    private function jsonResponse(mixed $data, int $status, array $headers): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        } elseif ($data instanceof Arrayable) {
            $data = $data->toArray();
        }

        return response()->json($data, $status, $headers);
    }
}

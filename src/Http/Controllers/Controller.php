<?php

namespace ThreeLeaf\Biblioteca\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Str;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Find the record that an ID in the URL names.
     *
     * An ID that is not a UUID names no record; see {@link requireUuid()}.
     *
     * @param Builder $query The query for the records, with the relations to load.
     * @param mixed   $id    The ID from the URL.
     *
     * @return Model The record.
     * @throws ModelNotFoundException If the ID is not a UUID, or if no record has it. Laravel answers 404.
     */
    protected function findByUrlId(Builder $query, mixed $id): Model
    {
        $this->requireUuid($query->getModel()::class, $id);

        return $query->findOrFail($id);
    }

    /**
     * Refuse an ID in the URL that is not a UUID in the standard form with hyphens.
     *
     * Such an ID must not reach a query, because a database with a native UUID type fails on it, and the API would
     * answer 500 instead of 404. The check is here and not on the package routes, so that routes of the host
     * application have it too.
     *
     * @param class-string<Model> $model The model of the record.
     * @param mixed               $id    The ID from the URL.
     *
     * @return void
     * @throws ModelNotFoundException If the ID is not a UUID. Laravel answers 404.
     */
    protected function requireUuid(string $model, mixed $id): void
    {
        if (!is_string($id) || !Str::isUuid($id)) {
            throw (new ModelNotFoundException())->setModel($model, is_scalar($id) ? [$id] : []);
        }
    }
}

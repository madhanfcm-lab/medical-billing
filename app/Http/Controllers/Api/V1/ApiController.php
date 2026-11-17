<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;

/** Shared by the /api/v1 controllers. They stay thin: authorize, validate in a Form Request, query through the scoped models, return a Resource. */
abstract class ApiController extends Controller
{
    /**
     * Find a record by id inside the signed-in person's clinic and branch (the models' global scopes are already
     * set by the api.auth and api.branch middleware), or 404. Another clinic's or branch's record simply does not exist here.
     *
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @param  list<string>  $with
     * @return T
     */
    protected function find(string $model, string|int $id, array $with = []): Model
    {
        return $model::query()->with($with)->findOrFail((int) $id);
    }
}

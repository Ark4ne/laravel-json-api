<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Loading;

use Ark4ne\JsonApi\Context\JsonApiContext;

/**
 * A resource whose members may declare closures in their eager-loads: the constraints of its relationships
 * (`withLoad(['comments' => fn($query) => …])`) and of its values, or a value given the models
 * (`->withLoad(fn(Collection $posts) => …)`). What the `LoadPlanner` asks for the closures the definition leaves out
 * (docs/architecture.md §7).
 *
 * The closures are read from the hooks run for the response, with its request: a closure reading the request of the
 * hook (`fn($query) => $query->where('user_id', $request->user()->id)`) sees the one of the response, never the
 * neutral request of the probe the definition is compiled on. The hooks run on an instance whose model is a probe:
 * at an included level, the resources do not exist before their models are loaded.
 */
interface DeclaresLoads
{
    /**
     * The closures of the eager-loads of the resources of this class rendered in `$context`, by name at the revision
     * of the context.
     */
    public static function loadsIn(JsonApiContext $context): ResponseLoads;
}

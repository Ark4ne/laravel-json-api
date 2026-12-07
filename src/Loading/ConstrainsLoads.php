<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Loading;

use Ark4ne\JsonApi\Context\JsonApiContext;
use Closure;

/**
 * A resource whose relationships may constrain their eager-loads (`withLoad(['comments' => fn($query) => …])`): what
 * the `LoadPlanner` asks for the closures the definition leaves out (docs/architecture.md §7).
 *
 * The closures are read from the hooks run for the response, with its request: a constraint reading the request of
 * the hook (`fn($query) => $query->where('user_id', $request->user()->id)`) sees the one of the response, never the
 * neutral request of the probe the definition is compiled on. The hooks run on an instance whose model is a probe:
 * at an included level, the resources do not exist before their models are loaded.
 */
interface ConstrainsLoads
{
    /**
     * The constraint closures of the eager-loads of the resources of this class rendered in `$context`, by
     * relationship name (that of the revision of the context) then by relation path; a relationship without
     * constraint is left out.
     *
     * @return array<string, array<string, Closure>>
     */
    public static function loadConstraintsIn(JsonApiContext $context): array;
}

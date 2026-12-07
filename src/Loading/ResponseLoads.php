<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Loading;

use Closure;

/**
 * The closures of the eager-loads of the resources of a class in one response (`DeclaresLoads`): what their
 * definition leaves out. A member without closure is left out.
 */
final readonly class ResponseLoads
{
    /**
     * @param array<string, array<string, Closure>> $relationships The constraints of the loads of the relationships, by
     *                                                             name then by relation path
     * @param array<string, array<string, Closure>|Closure> $attributes The loads of the attributes, by name: their
     *                                                                  constraints by relation path, or the closure
     *                                                                  given the models
     * @param array<string, array<string, Closure>|Closure> $meta The loads of the meta of the resource object, by name
     */
    public function __construct(
        public array $relationships = [],
        public array $attributes = [],
        public array $meta = [],
    ) {}
}

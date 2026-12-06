<?php

declare(strict_types=1);

namespace Test\Unit\Loading\Fixtures;

use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Http\Request;

/**
 * Counts how many times its relationships are described: its parent is loaded with a constraint.
 *
 * @extends JsonApiResource<mixed>
 */
final class CountedConstraintsResource extends JsonApiResource
{
    private static int $runs = 0;

    /**
     * The runs of `toRelationships()` since the last call.
     */
    public static function runs(): int
    {
        $runs = self::$runs;
        self::$runs = 0;

        return $runs;
    }

    protected function toType(Request $request): string
    {
        return 'counted';
    }

    /**
     * @return iterable<string, \Ark4ne\JsonApi\Descriptors\Relations\Relation<mixed>>
     */
    protected function toRelationships(Request $request): iterable
    {
        self::$runs++;

        return [
            'parent' => $this->one(self::class)->withLoad(['parent' => static fn(mixed $query): mixed => $query]),
        ];
    }
}

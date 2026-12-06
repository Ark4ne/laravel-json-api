<?php

declare(strict_types=1);

namespace Test\Feature\Loading\Fixtures;

use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Http\Request;

/**
 * A comment whose user constrains its posts by the request (`RequestConstrainedUserResource`).
 *
 * @extends JsonApiResource<\Test\app\Models\Comment>
 */
final class RequestConstrainedCommentResource extends JsonApiResource
{
    protected function toType(Request $request): string
    {
        return 'comment';
    }

    /**
     * @return iterable<string, \Ark4ne\JsonApi\Descriptors\Schemas\RelationshipSchema<\Test\app\Models\Comment>>
     */
    protected function toRelationships(Request $request): iterable
    {
        return [
            'user' => $this->one(RequestConstrainedUserResource::class),
        ];
    }
}

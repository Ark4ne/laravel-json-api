<?php

declare(strict_types=1);

namespace Test\Feature\Loading\Fixtures;

use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Http\Request;

/**
 * A comment reaching the posts of its user two levels down (`include=user.posts`).
 *
 * @extends JsonApiResource<\Test\app\Models\Comment>
 */
final class LikedCommentResource extends JsonApiResource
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
            'user' => $this->one(LikedUserResource::class),
        ];
    }
}

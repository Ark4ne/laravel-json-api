<?php

declare(strict_types=1);

namespace Test\Feature\Loading\Fixtures;

use Ark4ne\ApiRevisions\Schema\Schema;
use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Http\Request;

/**
 * A user whose posts load their values (`LikedPostResource`).
 *
 * @extends JsonApiResource<\Test\app\Models\User>
 */
final class LikedUserResource extends JsonApiResource
{
    protected function toType(Request $request): string
    {
        return 'user';
    }

    public function toAttributes(Request $request): iterable
    {
        return [
            'name' => Schema::string(),
        ];
    }

    /**
     * @return iterable<string, \Ark4ne\JsonApi\Descriptors\Schemas\RelationshipSchema<\Test\app\Models\User>>
     */
    protected function toRelationships(Request $request): iterable
    {
        return [
            'posts' => $this->many(LikedPostResource::class),
        ];
    }
}

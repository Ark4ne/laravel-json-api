<?php

declare(strict_types=1);

namespace Test\Feature\Loading\Fixtures;

use Ark4ne\ApiRevisions\Schema\Schema;
use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/**
 * A user whose posts are constrained by the request of the hook: only those after the id `?after=` gives.
 *
 * @extends JsonApiResource<\Test\app\Models\User>
 */
final class RequestConstrainedUserResource extends JsonApiResource
{
    protected function toType(Request $request): string
    {
        return 'user';
    }

    public function toAttributes(Request $request): iterable
    {
        return [
            'name' => Schema::string()->nullable(),
        ];
    }

    /**
     * @return iterable<string, \Ark4ne\JsonApi\Descriptors\Schemas\RelationshipSchema<\Test\app\Models\User>>
     */
    protected function toRelationships(Request $request): iterable
    {
        return [
            'posts' => $this->many(LinkagePostResource::class)
                ->withLoad(['posts' => static fn(HasMany $query) => $query->getQuery()->getQuery()->where('posts.id', '>', $request->integer('after'))]),
        ];
    }
}

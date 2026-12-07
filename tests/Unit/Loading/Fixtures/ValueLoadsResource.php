<?php

declare(strict_types=1);

namespace Test\Unit\Loading\Fixtures;

use Ark4ne\JsonApi\Resources\Attributes\JsonApiModel;
use Ark4ne\JsonApi\Resources\Attributes\JsonApiType;
use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Test\app\Models\Post;
use Test\app\Revisions\ApiRevision;

/**
 * A post whose values declare every form of load (`->withLoad()`): a path, a closure given the models, a constrained
 * path, paths on a value rendered only when the fieldset names it, and a closure on a meta. Its closures return what
 * they read of the request of the hook.
 *
 * @extends JsonApiResource<Post>
 */
#[JsonApiType('value-loads')]
#[JsonApiModel(Post::class)]
final class ValueLoadsResource extends JsonApiResource
{
    public function toAttributes(Request $request): iterable
    {
        return [
            'title' => $this->string()->withLoad('user')->was(ApiRevision::Initial, name: 'heading'),
            'liked' => $this->bool()
                ->withLoad(static fn(Collection $posts): mixed => $request->query('viewer'))
                ->since(ApiRevision::Labels),
            'score' => $this->integer()->withLoad(['comments' => static fn($query): mixed => $request->query('min')]),
            'secret' => $this->string()->whenInFields()->withLoad(['user' => ['posts']]),
            'content' => $this->string(),
        ];
    }

    protected function toResourceMeta(Request $request): iterable
    {
        return [
            'likes' => $this->integer()->withLoad(static fn(Collection $posts): mixed => "meta:{$request->query('viewer')}"),
        ];
    }
}

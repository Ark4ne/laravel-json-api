<?php

declare(strict_types=1);

namespace Test\Feature\Loading\Fixtures;

use Ark4ne\ApiRevisions\Schema\Schema;
use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Test\app\Models\Like;
use Test\app\Models\Post;

/**
 * A post whose values need what its model does not hold, loaded in batch (`->withLoad()`): whether the viewer of the
 * request (`?viewer=`) liked it, the name of its author, and the number of its comments in its meta.
 *
 * @extends JsonApiResource<Post>
 */
final class LikedPostResource extends JsonApiResource
{
    protected function toType(Request $request): string
    {
        return 'post';
    }

    public function toAttributes(Request $request): iterable
    {
        return [
            'title' => Schema::string(),
            'is_liked' => Schema::bool()
                ->withLoad(static function (Collection $posts) use ($request): void {
                    $liked = Like::query()->getQuery()
                        ->where('user_id', $request->integer('viewer'))
                        ->where('likeable_type', (new Post())->getMorphClass())
                        ->whereIn('likeable_id', $posts->modelKeys())
                        ->pluck('likeable_id');

                    foreach ($posts as $post) {
                        $post->setAttribute('is_liked', $liked->contains($post->getKey()));
                    }
                })
                ->whenHas(),
            'author' => Schema::string(static fn(mixed $value, Post $post): string => $post->user->name)->withLoad('user'),
        ];
    }

    protected function toResourceMeta(Request $request): iterable
    {
        return [
            'comments' => Schema::int('comments_count')
                ->withLoad(static fn(Collection $posts) => $posts->loadCount('comments'))
                ->whenHas(),
        ];
    }
}

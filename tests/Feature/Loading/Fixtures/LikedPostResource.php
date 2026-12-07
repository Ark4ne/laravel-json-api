<?php

declare(strict_types=1);

namespace Test\Feature\Loading\Fixtures;

use Ark4ne\ApiRevisions\Schema\Schema;
use Ark4ne\JsonApi\Resources\JsonApiResource;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Test\app\Models\Post;
use Test\app\Models\User;

/**
 * A post whose values need what its model does not hold, loaded in batch (`->withLoad()`): whether the viewer of the
 * request liked it, the name of its author, and the number of its comments in its meta.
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
                ->withLoad(static fn(Collection $posts): Collection => $posts->loadExists([
                    // Eloquent gives an aggregate the Builder of the related model, an eager load the Relation: the
                    // contract both implement accepts either.
                    // Larastan reflects the methods of the Eloquent Builder as static: whereBelongsTo() is not.
                    'likes as is_liked' => static fn(Builder $likes): Builder => $likes // @phpstan-ignore staticMethod.dynamicCall
                        ->whereBelongsTo($request->user() ?? new User()),
                ]))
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

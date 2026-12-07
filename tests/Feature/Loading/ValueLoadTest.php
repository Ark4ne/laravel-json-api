<?php

declare(strict_types=1);

namespace Test\Feature\Loading;

use Illuminate\Testing\TestResponse;
use Test\app\Models\Comment;
use Test\app\Models\Like;
use Test\app\Models\Post;
use Test\app\Models\User;
use Test\Feature\FeatureTestCase;
use Test\Feature\Loading\Fixtures\LikedCommentResource;
use Test\Feature\Loading\Fixtures\LikedPostResource;

/**
 * A value loads what it needs in batch (`->withLoad()`), whatever the path bringing its resource into the document,
 * once per class and level, and only when it is rendered (docs/architecture.md §7).
 */
class ValueLoadTest extends FeatureTestCase
{
    public function test_the_values_of_a_primary_collection_load_once_each(): void
    {
        $posts = Post::all()->sortBy('id')->values();
        $viewer = self::viewerLiking($posts->firstOrFail());

        [$response, $queries] = $this->render(LikedPostResource::collection($posts), "viewer={$viewer->id}");

        // Whether the viewer liked them, their authors, the count of their comments: one query each.
        self::assertSame(3, $queries);
        self::assertSame([true, ...array_fill(0, $posts->count() - 1, false)], $response->json('data.*.attributes.is_liked'));
        self::assertSame(
            $posts->map(static fn(Post $post): string => $post->user->name)->all(),
            $response->json('data.*.attributes.author'),
        );
        self::assertSame(
            $posts->map(static fn(Post $post): int => $post->comments->count())->all(),
            $response->json('data.*.meta.comments'),
        );
    }

    public function test_each_response_of_a_process_reads_its_own_request(): void
    {
        $post = Post::query()->firstOrFail();
        $viewer = self::viewerLiking($post);
        $other = User::factory()->createOne();

        // No flush between them: two requests served by the same worker.
        [$liked] = $this->render(LikedPostResource::make($post->withoutRelations()), "viewer={$viewer->id}");
        [$notLiked] = $this->render(LikedPostResource::make($post->fresh()), "viewer={$other->id}");

        self::assertTrue($liked->json('data.attributes.is_liked'));
        self::assertFalse($notLiked->json('data.attributes.is_liked'));
    }

    public function test_the_values_of_a_level_included_two_levels_down_load_once_each(): void
    {
        $post = Post::query()->has('user.comments')->firstOrFail();
        $viewer = self::viewerLiking($post);

        [$response, $queries] = $this->render(
            LikedCommentResource::collection(Comment::query()->get()),
            "include=user.posts&viewer={$viewer->id}",
        );

        // The users of the comments, their posts, then the three loads of the values of the posts.
        self::assertSame(5, $queries);
        $posts = $this->included($response, 'post');
        self::assertNotSame([], $posts);
        self::assertArrayHasKey((string) $post->id, $posts);
        foreach ($posts as $id => $resource) {
            self::assertIsArray($resource['attributes'] ?? null);
            self::assertIsArray($resource['meta'] ?? null);
            self::assertSame((string) $id === (string) $post->id, $resource['attributes']['is_liked'] ?? null);
            self::assertIsString($resource['attributes']['author'] ?? null);
            self::assertIsInt($resource['meta']['comments'] ?? null);
        }
    }

    public function test_a_value_left_out_by_the_sparse_fieldset_loads_nothing(): void
    {
        $posts = Post::query()->get();
        $viewer = self::viewerLiking($posts->firstOrFail());

        [$response, $queries] = $this->render(LikedPostResource::collection($posts), "fields[post]=title&viewer={$viewer->id}");

        // Only the count of the comments: the meta are not restricted by the fieldset.
        self::assertSame(1, $queries);
        foreach ($posts->keys() as $index) {
            self::assertSame(['title'], array_keys((array) $response->json("data.{$index}.attributes")));
        }
    }

    public function test_a_value_whose_load_cannot_run_is_left_out_by_its_condition(): void
    {
        // Not an Eloquent model: nothing is loaded on it, `whenHas()` leaves the value out instead of reading it lazily.
        [$response, $queries] = $this->render(
            LikedPostResource::make((object) ['id' => 1, 'title' => 'Draft']),
            'fields[post]=title,is_liked&viewer=1',
        );

        self::assertSame(0, $queries);
        self::assertSame(['title' => 'Draft'], $response->json('data.attributes'));
        self::assertNull($response->json('data.meta'));
    }

    /**
     * A new user liking the post, and no other.
     */
    private static function viewerLiking(Post $post): User
    {
        $viewer = User::factory()->createOne();
        Like::query()->create(['user_id' => $viewer->id, 'likeable_type' => $post->getMorphClass(), 'likeable_id' => $post->id]);

        return $viewer;
    }

    /**
     * The included resources of a type, by id.
     *
     * @param TestResponse<\Symfony\Component\HttpFoundation\Response> $response
     *
     * @return array<array-key, array<array-key, mixed>>
     */
    private function included(TestResponse $response, string $type): array
    {
        $included = $response->json('included');
        self::assertIsArray($included);

        $found = [];
        foreach ($included as $resource) {
            self::assertIsArray($resource);
            if (($resource['type'] ?? null) === $type) {
                self::assertIsString($resource['id'] ?? null);
                $found[$resource['id']] = $resource;
            }
        }

        return $found;
    }
}

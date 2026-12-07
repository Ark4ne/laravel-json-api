<?php

declare(strict_types=1);

namespace Test\Feature\Loading;

use Illuminate\Testing\TestResponse;
use Test\app\Models\Comment;
use Test\app\Models\Post;
use Test\app\Models\User;
use Test\Feature\FeatureTestCase;
use Test\Feature\Loading\Fixtures\RequestConstrainedCommentResource;
use Test\Feature\Loading\Fixtures\RequestConstrainedUserResource;

/**
 * The constraint of an eager-load reads the request of the response it is loaded for, never the neutral request the
 * definition is compiled with (docs/architecture.md §7).
 */
class RequestConstraintTest extends FeatureTestCase
{
    public function test_a_load_constraint_reads_the_request_of_the_response(): void
    {
        $user = User::query()->has('posts', '>=', 2)->firstOrFail();
        $ids = self::postIds($user);

        [$response, $queries] = $this->render(RequestConstrainedUserResource::make($user->withoutRelations()), "after={$ids[0]}");

        self::assertSame(1, $queries);
        self::assertSame(array_slice($ids, 1), $this->ids($response, 'data.relationships.posts.data'));
    }

    public function test_each_response_of_a_process_reads_its_own_request(): void
    {
        $user = User::query()->has('posts', '>=', 2)->firstOrFail();
        $ids = self::postIds($user);

        // No flush between them: two requests served by the same worker.
        [$all] = $this->render(RequestConstrainedUserResource::make($user->withoutRelations()), 'after=0');
        [$after] = $this->render(RequestConstrainedUserResource::make($user->withoutRelations()), "after={$ids[0]}");

        self::assertSame($ids, $this->ids($all, 'data.relationships.posts.data'));
        self::assertSame(array_slice($ids, 1), $this->ids($after, 'data.relationships.posts.data'));
    }

    public function test_an_included_level_reads_the_request_of_the_response(): void
    {
        $after = max([0, ...self::postIds(User::query()->has('posts')->firstOrFail())]);

        [$response, $queries] = $this->render(
            RequestConstrainedCommentResource::collection(Comment::query()->get()),
            "include=user&after={$after}",
        );

        // The users of the comments, then the posts of the users.
        self::assertSame(2, $queries);
        $users = $this->includedTypes($response);
        self::assertNotSame([], $users);
        foreach (array_keys($users) as $index) {
            foreach ($this->ids($response, "included.{$index}.relationships.posts.data") as $id) {
                self::assertGreaterThan($after, $id);
            }
        }
    }

    /**
     * The ids of the posts of the user, in order.
     *
     * @return list<int>
     */
    private static function postIds(User $user): array
    {
        $ids = array_map(static fn(Post $post): int => $post->id, $user->posts->all());
        sort($ids);

        return $ids;
    }

    /**
     * @param TestResponse<\Symfony\Component\HttpFoundation\Response> $response
     *
     * @return list<int>
     */
    private function ids(TestResponse $response, string $path): array
    {
        $data = $response->json($path);
        self::assertIsArray($data);

        $ids = [];
        foreach ($data as $identifier) {
            self::assertIsArray($identifier);
            self::assertIsString($identifier['id'] ?? null);
            $ids[] = (int) $identifier['id'];
        }

        return $ids;
    }
}

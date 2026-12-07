<?php

declare(strict_types=1);

namespace Test\Unit\Loading;

use Ark4ne\JsonApi\Compilation\Definitions;
use Ark4ne\JsonApi\Configuration\Configuration;
use Ark4ne\JsonApi\Loading\LoadPlan;
use Ark4ne\JsonApi\Loading\LoadPlanner;
use Ark4ne\JsonApi\Resources\JsonApiResource;
use Ark4ne\JsonApi\Support\Diagnostic;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Test\app\Http\Resources\Revisions\PostResource;
use Test\app\Http\Resources\Revisions\UserResource as RevisedUserResource;
use Test\app\Revisions\ApiRevision;
use Test\TestCase;
use Test\Unit\Compilation\Fixtures\CountedHooksResource;
use Test\Unit\Http\Rules\Fixtures\LifetimeHolderResource;
use Test\Unit\Loading\Fixtures\DeltaResource;
use Test\Unit\Loading\Fixtures\ValueLoadsResource;
use Test\Unit\Rendering\Fixtures\Contexts;
use Test\Unit\Resources\Fixtures\AlphaResource;

class LoadPlannerTest extends TestCase
{
    public function test_a_relationship_not_included_loads_the_roots_of_its_load_for_its_linkage(): void
    {
        $plan = (new LoadPlanner())->plan(AlphaResource::class, Contexts::of());

        self::assertEquals(new LoadPlan(['b' => null, 'g' => null]), $plan);
    }

    public function test_an_included_relationship_loads_every_path_and_plans_its_related_resources(): void
    {
        $plan = (new LoadPlanner())->plan(AlphaResource::class, Contexts::of('include=beta.gamma'));

        // beta.gamma is included: `g` and `g.a`; gamma renders the linkage of `alpha` (`a`), `lazy` loads nothing.
        $gamma = new LoadPlan(['a' => null]);
        $beta = new LoadPlan(['g' => null, 'g.a' => null], nested: ['g' => [$gamma]]);

        self::assertEquals(new LoadPlan(['b' => null, 'g' => null], nested: ['b' => [$beta]]), $plan);
    }

    public function test_an_included_relationship_is_planned_in_the_context_of_its_path(): void
    {
        $plan = (new LoadPlanner())->plan(AlphaResource::class, Contexts::of('include=gammas.alpha'));

        $alpha = new LoadPlan(['b' => null, 'g' => null]);
        $gamma = new LoadPlan(['a' => null], nested: ['a' => [$alpha]]);

        self::assertEquals(new LoadPlan(['b' => null, 'g' => null], nested: ['g' => [$gamma]]), $plan);
    }

    public function test_an_include_through_a_cycle_plans_each_level_in_the_context_of_its_path(): void
    {
        $plan = (new LoadPlanner())->plan(AlphaResource::class, Contexts::of('include=gammas.alpha.beta'));

        $beta = new LoadPlan(['g' => null]);
        $alpha = new LoadPlan(['b' => null, 'g' => null], nested: ['b' => [$beta]]);
        $gamma = new LoadPlan(['a' => null], nested: ['a' => [$alpha]]);

        self::assertEquals(new LoadPlan(['b' => null, 'g' => null], nested: ['g' => [$gamma]]), $plan);
    }

    public function test_two_relationships_loading_a_path_with_different_constraints_keep_the_first_with_a_diagnostic(): void
    {
        $resource = new class (null) extends JsonApiResource {
            protected function toRelationships(Request $request): iterable
            {
                return [
                    'comments' => $this->many(DeltaResource::class),
                    'recent' => $this->many(DeltaResource::class, 'comments')
                        ->withLoad(['comments' => static fn($query) => $query]),
                ];
            }
        };
        $context = Contexts::of();

        $plan = (new LoadPlanner())->plan($resource::class, $context);

        self::assertSame(['comments' => null], $plan->relations);
        self::assertSame([LoadPlanner::LOAD_CONFLICT], array_map(
            static fn(Diagnostic $diagnostic) => $diagnostic->code,
            $context->diagnostics->all(),
        ));
    }

    public function test_a_load_constraint_reads_the_request_of_the_response(): void
    {
        $resource = new class (null) extends JsonApiResource {
            protected function toRelationships(Request $request): iterable
            {
                return [
                    'comments' => $this->many(DeltaResource::class)
                        ->withLoad(['comments' => static fn($query) => $request->query('after')]),
                ];
            }
        };

        $plan = (new LoadPlanner())->plan($resource::class, Contexts::of('after=3'));

        self::assertInstanceOf(Closure::class, $plan->relations['comments']);
        self::assertSame('3', ($plan->relations['comments'])(null));
    }

    public function test_the_constraints_of_a_class_are_read_once_per_response(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));
        Definitions::for(CountedHooksResource::class);
        CountedHooksResource::runs();

        $context = Contexts::of('include=parent.parent');
        (new LoadPlanner())->plan(CountedHooksResource::class, $context);
        (new LoadPlanner())->plan(CountedHooksResource::class, $context);

        self::assertSame([1, 1], CountedHooksResource::runs());

        (new LoadPlanner())->plan(CountedHooksResource::class, Contexts::of());

        self::assertSame([1, 1], CountedHooksResource::runs());
    }

    public function test_the_hooks_of_a_class_without_constrained_load_do_not_run_to_plan(): void
    {
        $resource = new class (null) extends JsonApiResource {
            public static int $runs = 0;

            protected function toRelationships(Request $request): iterable
            {
                self::$runs++;

                return [
                    'comments' => $this->many(DeltaResource::class)->withLoad(['comments', 'comments.author']),
                ];
            }
        };
        Definitions::for($resource::class);
        $runs = $resource::$runs;

        (new LoadPlanner())->plan($resource::class, Contexts::of('include=comments'));

        self::assertSame($runs, $resource::$runs);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('withoutLinkage')]
    public function test_nothing_is_loaded_for_a_linkage_that_is_not_rendered(string $query, array $config): void
    {
        self::assertTrue((new LoadPlanner())->plan(AlphaResource::class, Contexts::of($query, $config))->isEmpty());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function withoutLinkage(): iterable
    {
        yield 'linkage only when loaded' => ['', ['relationship' => ['linkage' => 'loaded']]];
        yield 'linkage only when included' => ['', ['relationship' => ['linkage' => 'included']]];
        yield 'relationships left out by the fieldset' => ['fields[alpha]=title', []];
    }

    public function test_relationships_left_out_by_the_fieldset_are_loaded_when_the_fieldset_keeps_them(): void
    {
        $plan = (new LoadPlanner())->plan(
            AlphaResource::class,
            Contexts::of('fields[alpha]=title', ['fields' => ['relationships' => 'keep']]),
        );

        self::assertEquals(new LoadPlan(['b' => null, 'g' => null]), $plan);
    }

    public function test_the_linkage_of_a_relationship_wins_over_the_configured_one(): void
    {
        $always = (new LoadPlanner())->plan(DeltaResource::class, Contexts::of());
        $included = (new LoadPlanner())->plan(
            DeltaResource::class,
            Contexts::of('', ['relationship' => ['linkage' => 'included']]),
        );

        // `always` renders its linkage whatever the configuration, `loaded` and `never` load nothing.
        self::assertEquals(new LoadPlan(['always' => null], ['always']), $always);
        self::assertEquals(new LoadPlan(['always' => null], ['always']), $included);
    }

    public function test_an_included_relationship_is_loaded_whatever_its_linkage(): void
    {
        $plan = (new LoadPlanner())->plan(DeltaResource::class, Contexts::of('include=loaded,never'));

        // The related resources are deltas too: they render the linkage of `always`.
        $related = new LoadPlan(['always' => null], ['always']);

        self::assertEquals(
            new LoadPlan(
                ['always' => null, 'loaded' => null, 'never' => null],
                ['always', 'loaded', 'never'],
                ['loaded' => [$related], 'never' => [$related]],
            ),
            $plan,
        );
    }

    public function test_an_old_include_loads_its_relations_in_batch(): void
    {
        $head = (new LoadPlanner())->plan(PostResource::class, Contexts::at(null, 'include=comments.user'));
        $labels = (new LoadPlanner())->plan(PostResource::class, Contexts::at(ApiRevision::Labels, 'include=comments.commenter'));

        $comments = new LoadPlan(['user' => null], ['user']);
        $expected = new LoadPlan(['user' => null, 'comments' => null], ['user', 'comments'], ['comments' => [$comments]]);
        self::assertEquals($expected, $head);
        self::assertEquals($expected, $labels);
    }

    public function test_a_was_relation_loads_its_own_constraint(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        $resource = new class (null) extends JsonApiResource {
            protected function toRelationships(Request $request): iterable
            {
                return [
                    'author' => $this->one(RevisedUserResource::class)->whenIncluded()->was(
                        ApiRevision::Initial,
                        name: 'writer',
                        schema: $this->one(RevisedUserResource::class, 'post')
                            ->whenIncluded()
                            ->withLoad(['post' => static fn($query) => $query]),
                    ),
                ];
            }
        };

        $head = (new LoadPlanner())->plan($resource::class, Contexts::at(null, 'include=author'));
        $initial = (new LoadPlanner())->plan($resource::class, Contexts::at(ApiRevision::Initial, 'include=writer'));

        self::assertSame(['author' => null], $head->relations);
        self::assertSame(['post'], array_keys($initial->relations));
        self::assertInstanceOf(Closure::class, $initial->relations['post']);
    }

    public function test_a_polymorphic_relationship_plans_only_the_resources_existing_at_the_revision(): void
    {
        $initial = (new LoadPlanner())->plan(LifetimeHolderResource::class, Contexts::at(ApiRevision::Initial, 'include=people'));
        $head = (new LoadPlanner())->plan(LifetimeHolderResource::class, Contexts::at(null, 'include=people'));

        self::assertSame([], $initial->relations);
        self::assertSame([], $head->relations);
    }

    public function test_the_values_rendered_load_their_paths_and_give_their_closures(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        $plan = (new LoadPlanner())->plan(ValueLoadsResource::class, Contexts::of('viewer=7&min=2'));

        // `secret` is rendered only when the fieldset names it.
        self::assertSame(['user', 'comments'], array_keys($plan->relations));
        self::assertNull($plan->relations['user']);
        self::assertInstanceOf(Closure::class, $plan->relations['comments']);
        self::assertSame('2', ($plan->relations['comments'])(null));
        // The attributes first, then the meta: each closure reads the request of the response.
        self::assertSame(['7', 'meta:7'], array_map(static fn(Closure $callback): mixed => $callback(new Collection()), $plan->callbacks));
    }

    public function test_a_value_left_out_by_the_sparse_fieldset_loads_nothing(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        $plan = (new LoadPlanner())->plan(ValueLoadsResource::class, Contexts::of('fields[value-loads]=title&viewer=7'));

        self::assertEquals(['user' => null], $plan->relations);
        // The meta are not restricted by the fieldset.
        self::assertSame(['meta:7'], array_map(static fn(Closure $callback): mixed => $callback(new Collection()), $plan->callbacks));
    }

    public function test_a_value_rendered_only_when_the_fieldset_names_it_loads_when_named(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        $plan = (new LoadPlanner())->plan(ValueLoadsResource::class, Contexts::of('fields[value-loads]=secret'));

        self::assertEquals(['user' => null, 'user.posts' => null], $plan->relations);
    }

    public function test_a_value_absent_from_the_revision_loads_nothing(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        $plan = (new LoadPlanner())->plan(ValueLoadsResource::class, Contexts::at(ApiRevision::Initial, 'fields[value-loads]=heading,liked&viewer=7'));

        // `liked` does not exist at the revision: only `heading` (`title`) and the meta load.
        self::assertEquals(['user' => null], $plan->relations);
        self::assertSame(['meta:7'], array_map(static fn(Closure $callback): mixed => $callback(new Collection()), $plan->callbacks));
    }

    public function test_the_values_of_an_included_level_are_planned_under_it(): void
    {
        $resource = new class (null) extends JsonApiResource {
            protected function toRelationships(Request $request): iterable
            {
                return ['posts' => $this->many(ValueLoadsResource::class)];
            }
        };
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        $plan = (new LoadPlanner())->plan($resource::class, Contexts::of('include=posts&fields[value-loads]=title&viewer=7'));

        self::assertSame([], $plan->callbacks);
        $posts = $plan->nested['posts'][0] ?? null;
        self::assertInstanceOf(LoadPlan::class, $posts);
        self::assertEquals(['user' => null], $posts->relations);
        self::assertCount(1, $posts->callbacks);
    }

    public function test_a_value_loading_a_path_a_relationship_loads_with_another_constraint_keeps_the_first_with_a_diagnostic(): void
    {
        $resource = new class (null) extends JsonApiResource {
            public function toAttributes(Request $request): iterable
            {
                return ['commented' => $this->bool()->withLoad('comments')];
            }

            protected function toRelationships(Request $request): iterable
            {
                return ['comments' => $this->many(DeltaResource::class)->withLoad(['comments' => static fn($query) => $query])];
            }
        };
        $context = Contexts::of();

        $plan = (new LoadPlanner())->plan($resource::class, $context);

        self::assertInstanceOf(Closure::class, $plan->relations['comments']);
        self::assertSame([LoadPlanner::LOAD_CONFLICT], array_map(
            static fn(Diagnostic $diagnostic) => $diagnostic->code,
            $context->diagnostics->all(),
        ));
        // Named as by `jsonapi:check`: an attribute and a relationship may have the same name.
        self::assertSame('attributes.commented', $context->diagnostics->all()[0]->subject);
    }

    public function test_a_closure_given_by_the_response_is_run_in_place_of_the_paths_of_the_definition(): void
    {
        $resource = new class (null) extends JsonApiResource {
            public function toAttributes(Request $request): iterable
            {
                return [
                    // The definition, compiled with a neutral request, records the path.
                    'liked' => $this->bool()->withLoad(
                        $request->query('viewer') === null ? 'likes' : static fn(Collection $posts): mixed => 'liked',
                    ),
                    'score' => $this->integer()->withLoad(static fn(Collection $posts): mixed => 'score'),
                ];
            }
        };

        $plan = (new LoadPlanner())->plan($resource::class, Contexts::of('viewer=7'));

        self::assertSame([], $plan->relations);
        self::assertSame(['liked', 'score'], array_map(static fn(Closure $callback): mixed => $callback(new Collection()), $plan->callbacks));
    }

    public function test_the_hooks_of_a_class_whose_values_load_only_paths_do_not_run_to_plan(): void
    {
        $resource = new class (null) extends JsonApiResource {
            public static int $runs = 0;

            public function toAttributes(Request $request): iterable
            {
                self::$runs++;

                return ['title' => $this->string()->withLoad(['comments', 'comments.author'])];
            }
        };
        Definitions::for($resource::class);
        $runs = $resource::$runs;

        $plan = (new LoadPlanner())->plan($resource::class, Contexts::of());

        self::assertSame($runs, $resource::$runs);
        self::assertEquals(['comments' => null, 'comments.author' => null], $plan->relations);
    }
}

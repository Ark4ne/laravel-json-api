<?php

declare(strict_types=1);

namespace Test\Unit\Definition;

use Ark4ne\JsonApi\Definition\LoadDefinition;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

final class LoadDefinitionTest extends TestCase
{
    public function test_the_roots_are_the_paths_without_parent_among_the_paths(): void
    {
        $load = LoadDefinition::of(['comments.user', 'comments', 'post.author', 'commentsCount']);

        self::assertSame(['comments', 'post.author', 'commentsCount'], $load->roots());
        self::assertSame([], LoadDefinition::none()->roots());
    }

    public function test_none_loads_nothing(): void
    {
        self::assertTrue(LoadDefinition::none()->isEmpty());
        self::assertSame([], LoadDefinition::none()->paths);
    }

    public function test_paths_are_deduplicated_and_only_loaded_paths_are_constrained(): void
    {
        $load = LoadDefinition::of(['a', 'a.b', 'a'], ['a', 'c']);

        self::assertFalse($load->isEmpty());
        self::assertSame(['a', 'a.b'], $load->paths);
        self::assertSame(['a'], $load->constrained);
    }

    public function test_a_value_loads_a_path_or_a_list_of_paths(): void
    {
        self::assertEquals(LoadDefinition::of(['author']), LoadDefinition::fromValue('author'));
        self::assertEquals(LoadDefinition::of(['comments', 'author']), LoadDefinition::fromValue(['comments', 'author']));
    }

    public function test_a_value_loads_constrained_and_nested_paths_as_a_relationship(): void
    {
        $load = LoadDefinition::fromValue(['likes' => static fn($query) => $query, 'comments' => ['user']]);

        self::assertSame(['likes', 'comments', 'comments.user'], $load->paths);
        self::assertSame(['likes'], $load->constrained);
        self::assertFalse($load->callback);
    }

    public function test_a_value_given_the_models_by_a_closure_records_only_that_it_has_one(): void
    {
        $load = LoadDefinition::fromValue(static fn(Collection $models) => $models->loadCount('comments'));

        self::assertEquals(LoadDefinition::callback(), $load);
        self::assertTrue($load->callback);
        self::assertSame([], $load->paths);
        self::assertSame([], $load->roots());
        self::assertFalse($load->isEmpty());
    }

    public function test_a_load_survives_var_export_and_the_export_of_an_older_version(): void
    {
        foreach ([LoadDefinition::of(['a'], ['a']), LoadDefinition::callback()] as $load) {
            self::assertEquals($load, eval('return ' . var_export($load, true) . ';'));
        }

        self::assertEquals(LoadDefinition::of(['a']), LoadDefinition::__set_state(['paths' => ['a'], 'constrained' => []]));
    }
}

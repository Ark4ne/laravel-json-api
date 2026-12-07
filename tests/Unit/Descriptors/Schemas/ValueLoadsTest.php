<?php

declare(strict_types=1);

namespace Test\Unit\Descriptors\Schemas;

use Ark4ne\ApiRevisions\Schema\Descriptor;
use Ark4ne\ApiRevisions\Schema\DescriptorMacros;
use Ark4ne\ApiRevisions\Schema\Schema;
use Ark4ne\JsonApi\Descriptors\Schemas\ValueLoads;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;
use Test\app\Revisions\ApiRevision;

final class ValueLoadsTest extends TestCase
{
    protected function setUp(): void
    {
        DescriptorMacros::flush();
        ValueLoads::register();
    }

    public function test_every_macro_is_registered_under_its_name(): void
    {
        foreach (ValueLoads::MACROS as $name) {
            self::assertTrue(DescriptorMacros::has($name), $name);
        }
    }

    public function test_a_macro_the_application_registered_first_keeps_its_name(): void
    {
        DescriptorMacros::flush();
        DescriptorMacros::register('withLoad', static fn(Descriptor $descriptor): Descriptor => $descriptor->describe('mine'));

        ValueLoads::register();

        self::assertSame('mine', Schema::string()->withLoad('author')->toType()->description);
    }

    public function test_a_descriptor_without_load_has_none(): void
    {
        self::assertNull(ValueLoads::of(Schema::string()));
    }

    public function test_the_load_is_kept_by_the_fluent_methods_declared_after_it(): void
    {
        $load = static fn(Collection $posts) => $posts->loadExists('likes');

        $descriptor = Schema::bool('is_liked')->withLoad($load)->nullable()->describe('Liked.')->since(ApiRevision::Labels);

        self::assertSame($load, ValueLoads::of($descriptor));
        self::assertSame(['comments' => ['user']], ValueLoads::of(Schema::string()->withLoad(['comments' => ['user']])));
    }

    public function test_the_load_changes_neither_the_type_nor_the_conditions_of_the_value(): void
    {
        $descriptor = Schema::string()->nullable();

        $loaded = $descriptor->withLoad('author');

        self::assertEquals($descriptor->toType(), $loaded->toType());
        self::assertFalse($loaded->isConditional());
        self::assertNull(ValueLoads::of($descriptor));
    }

    public function test_a_load_declared_again_replaces_the_first(): void
    {
        self::assertSame('comments', ValueLoads::of(Schema::string()->withLoad('author')->withLoad('comments')));
    }

    public function test_the_members_of_an_object_or_a_list_declaring_a_load_are_found_at_any_depth(): void
    {
        $descriptor = Schema::object([
            'likes' => Schema::int()->withLoad('likes'),
            'tags' => Schema::list(Schema::object(['count' => Schema::int()->withLoad('tags')])),
            'plain' => Schema::string(),
        ])->withLoad('comments');

        // The load of the descriptor itself is not nested.
        self::assertSame(['likes', 'tags.*.count'], ValueLoads::nestedIn($descriptor));
        self::assertSame([], ValueLoads::nestedIn(Schema::string()->withLoad('author')));
    }
}

<?php

declare(strict_types=1);

namespace Test\Unit\Resources;

use Ark4ne\JsonApi\Compilation\Definitions;
use Ark4ne\JsonApi\Configuration\Configuration;
use Ark4ne\JsonApi\Exceptions\DefinitionException;
use Ark4ne\JsonApi\Resources\JsonApiResource;
use Closure;
use Illuminate\Http\Request;
use Test\app\Revisions\ApiRevision;
use Test\app\Revisions\ProfileResource;
use Test\Support\Stub;
use Test\TestCase;
use Test\Unit\Compilation\Fixtures\TypedResource;
use Test\Unit\Loading\Fixtures\ValueLoadsResource;
use Test\Unit\Rendering\Fixtures\Contexts;

class JsonApiResourceTest extends TestCase
{
    public function test_a_resource_without_members_renders_its_type_and_id(): void
    {
        $model = Stub::model(['id' => 1]);
        $resource = new /** @extends JsonApiResource<\Illuminate\Database\Eloquent\Model> */ class ($model) extends JsonApiResource {
            public function toType(Request $request): string
            {
                return 'my-model';
            }
        };

        $request = new Request();

        $data = [
            'type' => 'my-model',
            'id' => '1',
        ];
        self::assertEquals($data, $resource->toArray($request));
        self::assertEquals([], $resource->with($request));
        self::assertEquals(
            ['jsonapi' => ['version' => '1.1'], 'data' => $data],
            $resource->toResponse($request)->getData(true),
        );
    }

    public function test_the_document_meta_is_only_in_the_document_of_the_response(): void
    {
        $model = Stub::model(['id' => 1]);
        $resource = new /** @extends JsonApiResource<\Illuminate\Database\Eloquent\Model> */ class ($model) extends JsonApiResource {
            public function toType(Request $request): string
            {
                return 'my-model';
            }

            public function toResourceMeta(Request $request): iterable
            {
                return ['self' => $this->string(fn(): mixed => $this->resource->getKey())];
            }

            public function toDocumentMeta(Request $request): iterable
            {
                return ['hash' => $this->string(static fn(): string => 'azerty')];
            }
        };

        $request = new Request();

        $data = [
            'type' => 'my-model',
            'id' => '1',
            'meta' => [
                'self' => '1',
            ],
        ];
        self::assertEquals($data, $resource->toArray($request));
        // The document meta is not part of the resource object: only the document of the response has it.
        self::assertEquals([], $resource->with($request));
        self::assertEquals(
            [
                'jsonapi' => ['version' => '1.1'],
                'data' => $data,
                'meta' => ['hash' => 'azerty'],
            ],
            $resource->toResponse($request)->getData(true),
        );
    }

    public function test_collection_collects_the_resource_class(): void
    {
        $resource = new class (null) extends JsonApiResource {
            public function toType(Request $request): string
            {
                return 'my-model';
            }
        };

        $collection = $resource::collection(\collect(Stub::model(['id' => 1])));

        self::assertEquals($resource::class, $collection->collects);
    }

    public function test_iterable_members_render_as_nested_arrays(): void
    {
        $resource = new class (null) extends JsonApiResource {
            public function toIdentifier(Request $request): string
            {
                return '1';
            }

            public function toType(Request $request): string
            {
                return 'my-model';
            }

            public function toAttributes(Request $request): iterable
            {
                $data = [
                    'int' => 123,
                    'str' => 'abc',
                ];

                return \collect([
                    'int' => $this->integer(static fn(): int => 123),
                    'str' => $this->string(static fn(): string => 'abc'),
                    'data' => static fn() => \collect($data)->merge(['data' => \collect($data)]),
                ]);
            }

            public function toLinks(Request $request): iterable
            {
                $data = [
                    'int' => '123',
                    'str' => 'abc',
                ];

                return \collect($data)->merge([
                    'data' => \collect($data)->merge([
                        'data' => \collect($data),
                    ])->all(),
                ]);
            }

            public function toResourceMeta(Request $request): iterable
            {
                $data = [
                    'int' => 123,
                    'str' => 'abc',
                ];

                return \collect([
                    'int' => $this->integer(static fn(): int => 123),
                    'str' => $this->string(static fn(): string => 'abc'),
                    'data' => static fn() => \collect($data)->merge(['data' => \collect($data)]),
                ]);
            }
        };

        $actual = $resource->toArray(new Request());

        $expected = [
            'id' => '1',
            'type' => 'my-model',
            'attributes' => [
                'int' => 123,
                'str' => 'abc',
                'data' => [
                    'int' => 123,
                    'str' => 'abc',
                    'data' => [
                        'int' => 123,
                        'str' => 'abc',
                    ],
                ],
            ],
            'links' => [
                'int' => '123',
                'str' => 'abc',
                'data' => [
                    'int' => '123',
                    'str' => 'abc',
                    'data' => [
                        'int' => '123',
                        'str' => 'abc',
                    ],
                ],
            ],
            'meta' => [
                'int' => 123,
                'str' => 'abc',
                'data' => [
                    'int' => 123,
                    'str' => 'abc',
                    'data' => [
                        'int' => 123,
                        'str' => 'abc',
                    ],
                ],
            ],
        ];

        self::assertEquals($expected, $actual);
    }

    public function test_attributes_without_names_are_refused(): void
    {
        $resource = new class (Stub::model(['id' => 1])) extends JsonApiResource {
            public function toType(Request $request): string
            {
                return 'my-model';
            }

            public function toAttributes(Request $request): iterable
            {
                return ['a', 'b'];
            }
        };

        $this->expectException(DefinitionException::class);
        $this->expectExceptionMessage('[0] of toAttributes()');

        $resource->toArray(new Request());
    }

    public function test_load_constraints_give_the_closures_left_out_of_the_definition(): void
    {
        $constraints = TypedResource::loadsIn(Contexts::of())->relationships;

        self::assertSame(['comments'], array_keys($constraints));
        self::assertInstanceOf(Closure::class, $constraints['comments']['comments'] ?? null);
    }

    public function test_load_constraints_follow_the_name_of_the_relationship_at_the_revision(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        self::assertSame(['remarks'], array_keys(ProfileResource::loadsIn(Contexts::at(null))->relationships));
        self::assertSame(['comments'], array_keys(ProfileResource::loadsIn(Contexts::at(ApiRevision::Initial))->relationships));
        self::assertSame(['remarks'], array_keys(ProfileResource::loadsIn(Contexts::at(ApiRevision::Labels))->relationships));
    }

    public function test_value_loads_give_their_closures_by_name_at_the_revision(): void
    {
        Definitions::configure(Configuration::defaults()->withRevisions(ApiRevision::class));

        $head = ValueLoadsResource::loadsIn(Contexts::at(null, 'viewer=7&min=2'));
        $initial = ValueLoadsResource::loadsIn(Contexts::at(ApiRevision::Initial));

        // The paths without constraint are those of the definition: only the closures are given.
        self::assertSame(['liked', 'score'], array_keys($head->attributes));
        self::assertInstanceOf(Closure::class, $head->attributes['liked']);
        self::assertSame('7', ($head->attributes['liked'])(new \Illuminate\Database\Eloquent\Collection()));
        self::assertIsArray($head->attributes['score']);
        self::assertSame('2', ($head->attributes['score']['comments'])(null));
        self::assertSame(['likes'], array_keys($head->meta));
        self::assertSame(['score'], array_keys($initial->attributes));
    }
}

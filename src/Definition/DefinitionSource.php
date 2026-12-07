<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Definition;

use Ark4ne\ApiRevisions\Compilation\Shape;
use Ark4ne\JsonApi\Support\Probe;
use Illuminate\Http\Request;

/**
 * A class whose definition can be compiled: what `Compilation` knows of a resource (docs/architecture.md §2).
 *
 * `JsonApiResource` implements it through `@internal` bridge methods, so that its user hooks (`toType()`,
 * `toAttributes()`…) stay `protected` and the compilation never depends on the `Resources` layer.
 */
interface DefinitionSource
{
    /**
     * An instance standing for a resource of this class, whose model is the probe; the constructor is not called.
     *
     * @internal
     */
    public static function newDefinitionSource(Probe $probe): static;

    /**
     * The relationships of the resource at the revision of `$relationships` (the `relationships` object of its
     * shape): each one defined under its name there. The constraints of its eager-loads are closures, left out: the
     * `LoadPlanner` reads them from the hooks run for the response (`Loading\DeclaresLoads`).
     *
     * @internal
     *
     * @return list<RelationshipDefinition>
     */
    public static function describeRelationshipsAt(Shape $relationships): array;

    /**
     * The loads of the values of an object of the resource (`attributes`, `meta`, `documentMeta`) at the revision of
     * `$fields` (that object of its shape), by name there: those of its values declaring one (`->withLoad()`). Its
     * closures are left out: the `LoadPlanner` reads them from the hooks run for the response.
     *
     * @internal
     *
     * @param 'attributes'|'meta'|'documentMeta' $object
     *
     * @return array<string, LoadDefinition>
     */
    public static function describeLoadsAt(string $object, Shape $fields): array;

    /**
     * The values declaring a load (`->withLoad()`) on a member of an object or of a list, by their path in the code
     * (`attributes.stats.likes`, `*` for the items of a list): never run, only the values of the resource object
     * itself load.
     *
     * @internal
     *
     * @return list<string>
     */
    public static function nestedLoads(): array;

    /**
     * The attributes rendered only when the sparse fieldset names them (`whenInFields()`), by their name of the code.
     *
     * @internal
     *
     * @return list<string>
     */
    public static function sparseAttributes(): array;

    /**
     * The type the resource declares without `toType()`: that of `#[JsonApiType]`, `null` for none.
     *
     * @internal
     */
    public static function declaredType(): ?string;

    /**
     * The routes the resource declares its links with (`#[JsonApiRoutes]`), `null` for none.
     *
     * @internal
     */
    public static function declaredRoutes(): ?RouteNames;

    /**
     * The model the resource declares (`#[JsonApiModel]`), `null` for none.
     *
     * @return class-string|null
     *
     * @internal
     */
    public static function declaredModel(): ?string;

    /**
     * The resource type (`toType()`, which gives `$declared` by default).
     *
     * @param string $declared The declared type, otherwise that of the naming convention
     *
     * @internal
     */
    public function describeType(Request $request, string $declared): string;

    /**
     * The raw links of the resource object (`toLinks()`).
     *
     * @return iterable<array-key, mixed>
     *
     * @internal
     */
    public function describeLinks(Request $request): iterable;
}

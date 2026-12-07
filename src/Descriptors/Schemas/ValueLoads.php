<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Descriptors\Schemas;

use Ark4ne\ApiRevisions\Schema\Descriptor;
use Ark4ne\ApiRevisions\Schema\DescriptorMacros;
use Ark4ne\ApiRevisions\Schema\ListSchema;
use Ark4ne\ApiRevisions\Schema\ObjectSchema;
use Closure;

/**
 * The load of a value (`->withLoad()` on an attribute or a meta of the resource object): what the `LoadPlanner` loads
 * in batch on the models of its class, at every level reaching them, when the value is rendered (docs/architecture.md
 * §7).
 *
 * Kept on the descriptor as an extension of the base (`withExtension()`), which never reads it: it changes neither the
 * type, the shape nor the conditions of the value. It belongs to the descriptor of the head, its `was()` keep none: the
 * value of an older revision is read from the head, then converted.
 */
final class ValueLoads
{
    /** The key of the load among the extensions of the descriptor. */
    public const EXTENSION = 'jsonapi.load';

    /** The macros registered: each one is the public static method of its name. */
    public const MACROS = ['withLoad'];

    private function __construct() {}

    /**
     * Registers the macros in the registry of the base; a macro an application registered under one of these names
     * keeps its place.
     */
    public static function register(): void
    {
        foreach (self::MACROS as $name) {
            if (!DescriptorMacros::has($name)) {
                DescriptorMacros::register($name, Closure::fromCallable([self::class, $name]));
            }
        }
    }

    /**
     * Loads what the value needs on the models of its class, in batch, before they are rendered:
     *
     * - a relation path or a list of them (`'comments'`, `['comments', 'author']`), given to `loadMissing()`;
     * - constrained paths (`['likes' => fn($query) => …]`), nested arrays giving dotted paths;
     * - a closure given the Eloquent collection of the models of the class at a level
     *   (`fn(Collection $posts) => $posts->loadExists([…])`), for what `loadMissing()` cannot express.
     *
     * Its closures are read from the hooks run for the response: they may read its `$request`, never `$this->resource`
     * (the hooks run on a probe). A value left out by the sparse fieldset or absent from the revision loads nothing.
     *
     * @template TDescriptor of Descriptor<mixed>
     *
     * @param TDescriptor $descriptor
     * @param string|array<array-key, mixed>|Closure $load
     *
     * @return TDescriptor
     */
    public static function withLoad(Descriptor $descriptor, string|array|Closure $load): Descriptor
    {
        return $descriptor->withExtension(self::EXTENSION, $load);
    }

    /**
     * The load of the descriptor (`withLoad()`), `null` for none.
     *
     * @param Descriptor<mixed> $descriptor
     *
     * @return string|array<array-key, mixed>|Closure|null
     */
    public static function of(Descriptor $descriptor): string|array|Closure|null
    {
        $load = $descriptor->extension(self::EXTENSION);

        return is_string($load) || is_array($load) || $load instanceof Closure ? $load : null;
    }

    /**
     * The members of the object or list `$descriptor` declaring a load, at any depth, by their path under it (`likes`,
     * `*.count` for the items of a list): their load is never run, only the values of the resource object load.
     *
     * @param Descriptor<mixed> $descriptor
     *
     * @return list<string>
     */
    public static function nestedIn(Descriptor $descriptor): array
    {
        $members = match (true) {
            $descriptor instanceof ObjectSchema => $descriptor->children(),
            $descriptor instanceof ListSchema => ['*' => $descriptor->items()],
            default => [],
        };

        $paths = [];
        foreach ($members as $key => $member) {
            if (self::of($member) !== null) {
                $paths[] = $key;
            }
            foreach (self::nestedIn($member) as $path) {
                $paths[] = "{$key}.{$path}";
            }
        }

        return $paths;
    }
}

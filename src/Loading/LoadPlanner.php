<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Loading;

use Ark4ne\JsonApi\Compilation\DefinitionCompiler;
use Ark4ne\JsonApi\Compilation\Definitions;
use Ark4ne\JsonApi\Configuration\Linkage;
use Ark4ne\JsonApi\Configuration\SparseRelationships;
use Ark4ne\JsonApi\Context\JsonApiContext;
use Ark4ne\JsonApi\Definition\DefinitionSource;
use Ark4ne\JsonApi\Definition\LoadDefinition;
use Ark4ne\JsonApi\Definition\RelatedResource;
use Ark4ne\JsonApi\Definition\RelationshipDefinition;
use Ark4ne\JsonApi\Definition\ResourceDefinition;
use Ark4ne\JsonApi\Exceptions\RenderingException;
use Closure;

/**
 * Computes from the definitions and the context which Eloquent relations to load before rendering (docs/architecture.md
 * §7), so that no relation is loaded resource by resource.
 */
final readonly class LoadPlanner
{
    /** Two members load the same relation path with different constraints. */
    public const LOAD_CONFLICT = DefinitionCompiler::LOAD_CONFLICT;

    /**
     * The plan of the resources of `$class` rendered in `$context`. For each relationship rendered (sparse fieldsets):
     *
     * - included: every path of its load, then the plan of its related resources, reached through the relation it is
     *   read from or the roots of its load; for a polymorphic relationship, one plan per resource of its map, applied
     *   to the models the map gives it for;
     * - not included and rendering its linkage (`Linkage::Always`): the roots of its load;
     * - otherwise, nothing.
     *
     * Two relationships loading the same path with different constraints share the first one, with a `load-conflict`
     * diagnostic. Planned at the revision of the context: its relationships, its loads, its related resources.
     *
     * @param class-string<DefinitionSource> $class
     *
     * @throws RenderingException when a resource planned does not exist at the revision of the context
     */
    public function plan(string $class, JsonApiContext $context): LoadPlan
    {
        if (!Definitions::exists($class, $context->revision)) {
            throw RenderingException::notInRevision($class, $context->revision);
        }

        // The names, relations and related resources of the revision: the include paths are written in its names.
        $definition = Definitions::for($class, $context->revision);
        $loads = self::loads($class, $definition, $context);
        $constraints = $loads->relationships;
        $filter = $context->configuration->sparseRelationships === SparseRelationships::Filter;

        $relations = [];
        $sources = [];
        $nested = [];

        foreach ($definition->relationships as $name => $relationship) {
            if ($filter && !$context->fields->allows($definition->type, $name)) {
                continue;
            }

            $included = $context->includes($name);
            $linkage = $relationship->linkage ?? $context->configuration->linkage;

            if (!$included && $linkage !== Linkage::Always) {
                continue;
            }

            foreach ($included ? $relationship->load->paths : $relationship->load->roots() as $path) {
                self::add($relations, $path, $constraints[$name][$path] ?? null, $definition->type, $name, $context);

                if ($path === $relationship->source) {
                    $sources[] = $path;
                }
            }

            if (!$included) {
                continue;
            }

            $reach = $relationship->source !== null ? [$relationship->source] : $relationship->load->roots();
            // The related models of a polymorphic relationship are planned by class, with the resource of their class.
            // A resource of its map absent from the revision is not planned: a model of it throws when rendered
            // (`RenderingException::notInRevision()`, reported by `jsonapi:check`), not when planned.
            $plans = [];
            if ($relationship->isPolymorphic()) {
                foreach (array_unique($relationship->morphs) as $related) {
                    $resource = RelatedResource::resolve($related);
                    if (!Definitions::exists($resource, $context->revision)) {
                        continue;
                    }

                    $plan = $this->plan($resource, $context->withPath($name));
                    $plans[] = new LoadPlan($plan->relations, $plan->sources, $plan->nested, $relationship->morphs, $related, $plan->callbacks);
                }
            } elseif (!$relationship->isNative()) {
                // A native resource is a leaf: nothing is planned under it.
                $plans[] = $this->plan(RelatedResource::resolve($relationship->related[0]), $context->withPath($name));
            }

            foreach ($plans as $plan) {
                if ($plan->isEmpty()) {
                    continue;
                }

                foreach ($reach as $path) {
                    $nested[$path][] = $plan;
                }
            }
        }

        // The values rendered: the attributes the fieldset keeps, every meta of the resource object.
        $callbacks = [];
        foreach ($definition->attributeLoads as $name => $load) {
            $rendered = $definition->isSparse($name)
                ? $context->fields->requests($definition->type, $name)
                : $context->fields->allows($definition->type, $name);
            if ($rendered) {
                self::addValue($relations, $callbacks, $load, $loads->attributes[$name] ?? null, $definition->type, "attributes.{$name}", $context);
            }
        }
        foreach ($definition->metaLoads as $name => $load) {
            self::addValue($relations, $callbacks, $load, $loads->meta[$name] ?? null, $definition->type, "meta.{$name}", $context);
        }

        return new LoadPlan($relations, array_values(array_unique($sources)), $nested, callbacks: $callbacks);
    }

    /**
     * Adds the load of a value: its paths, with their constraints, or its closure given the models. A closure the
     * response gives is run in place of the paths of the definition: the form of the load read on the probe.
     *
     * @param array<string, Closure|null> $relations
     * @param list<Closure> $callbacks
     * @param array<string, Closure>|Closure|null $closures Those of the response (`ResponseLoads`)
     */
    private static function addValue(
        array &$relations,
        array &$callbacks,
        LoadDefinition $load,
        array|Closure|null $closures,
        string $type,
        string $member,
        JsonApiContext $context,
    ): void {
        if ($closures instanceof Closure) {
            $callbacks[] = $closures;

            return;
        }

        if ($load->callback) {
            return;
        }

        foreach ($load->paths as $path) {
            self::add($relations, $path, is_array($closures) ? $closures[$path] ?? null : null, $type, $member, $context);
        }
    }

    /**
     * Adds a relation path to load with its constraint; one already added with another constraint keeps the first,
     * with a `load-conflict` diagnostic: a relation is loaded once on a model, every member reading it sees the same
     * models.
     *
     * @param array<string, Closure|null> $relations
     */
    private static function add(array &$relations, string $path, ?Closure $constraint, string $type, string $member, JsonApiContext $context): void
    {
        if (!array_key_exists($path, $relations)) {
            $relations[$path] = $constraint;
        } elseif ($relations[$path] !== $constraint) {
            $context->diagnostics->warning(
                self::LOAD_CONFLICT,
                "{$type}.{$member} loads `{$path}` with another constraint than a member declared before it, whose load "
                . 'is kept: read them from distinct relations.',
                $member,
            );
        }
    }

    /**
     * The closures of the loads of `$class` in the response of `$context` (`DeclaresLoads`): read from its hooks run for
     * the response, with its request, once per class and revision whatever the number of levels reaching it; never when
     * its definition declares no load with a closure.
     *
     * @param class-string<DefinitionSource> $class
     */
    private static function loads(string $class, ResourceDefinition $definition, JsonApiContext $context): ResponseLoads
    {
        if (!is_subclass_of($class, DeclaresLoads::class) || !self::hasClosures($definition)) {
            return new ResponseLoads();
        }

        $revision = ($context->revision ?? Definitions::head())->name;

        return $context->cache->remember("loads:{$class}:{$revision}", static fn(): ResponseLoads => $class::loadsIn($context));
    }

    /**
     * Whether a member of the definition declares a load with a closure: a constraint, or a closure given the models.
     */
    private static function hasClosures(ResourceDefinition $definition): bool
    {
        foreach ([
            ...array_map(static fn(RelationshipDefinition $relationship): LoadDefinition => $relationship->load, array_values($definition->relationships)),
            ...array_values($definition->attributeLoads),
            ...array_values($definition->metaLoads),
        ] as $load) {
            if ($load->callback || $load->constrained !== []) {
                return true;
            }
        }

        return false;
    }
}

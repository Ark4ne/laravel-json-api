<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Resources\Concerns;

use Ark4ne\JsonApi\Compilation\Definitions;
use Ark4ne\JsonApi\Context\JsonApiContext;
use Ark4ne\JsonApi\Definition\ResourceDefinition;
use Ark4ne\JsonApi\Definition\RouteNames;
use Ark4ne\JsonApi\Descriptors\Members;
use Ark4ne\JsonApi\Exceptions\DefinitionException;
use Ark4ne\JsonApi\Resources\Attributes\JsonApiModel;
use Ark4ne\JsonApi\Resources\Attributes\JsonApiRoutes;
use Ark4ne\JsonApi\Resources\Attributes\JsonApiType;
use Ark4ne\JsonApi\Support\Diagnostics;
use Ark4ne\JsonApi\Support\Probe;
use Closure;
use Illuminate\Http\Request;
use ReflectionClass;
use ReflectionProperty;

/**
 * Implements `Definition\DefinitionSource` for `JsonApiResource`: bridges from the compilation to the user hooks, which
 * stay `protected` (docs/architecture.md §2 and §9).
 */
trait Definable
{
    /**
     * The definition of this resource class: type, attributes, relationships, links and meta, compiled once.
     */
    public static function definition(): ResourceDefinition
    {
        return Definitions::for(static::class);
    }

    /**
     * Override to write the definition by hand instead of compiling it from the hooks: the resource is then never
     * run on a probe (docs/architecture.md §4).
     */
    protected static function toDefinition(): ?ResourceDefinition
    {
        return null;
    }

    /**
     * @internal
     */
    public static function newDefinitionSource(Probe $probe): static
    {
        // Kept, it would be ignored silently: its meaning changed with its name.
        if (method_exists(static::class, 'toMeta')) {
            throw DefinitionException::renamedHook(static::class, 'toMeta', 'toDocumentMeta');
        }

        $instance = (new ReflectionClass(static::class))->newInstanceWithoutConstructor();
        // The probe stands for the model of any resource: it is set past the type of `$resource`.
        (new ReflectionProperty($instance, 'resource'))->setValue($instance, $probe);

        return $instance;
    }

    /**
     * @internal
     */
    public static function predefinedDefinition(): ?ResourceDefinition
    {
        return static::toDefinition();
    }

    /**
     * @internal
     */
    public static function declaredType(): ?string
    {
        $attribute = (new ReflectionClass(static::class))->getAttributes(JsonApiType::class)[0] ?? null;

        return $attribute?->newInstance()->type;
    }

    /**
     * @internal
     */
    public static function declaredRoutes(): ?RouteNames
    {
        $attribute = (new ReflectionClass(static::class))->getAttributes(JsonApiRoutes::class)[0] ?? null;

        return $attribute?->newInstance()->routeNames();
    }

    /**
     * @internal
     */
    public static function declaredModel(): ?string
    {
        // Attributes are not inherited: a subclass keeps the model of its parent.
        for ($class = new ReflectionClass(static::class); $class !== false; $class = $class->getParentClass()) {
            $attribute = $class->getAttributes(JsonApiModel::class)[0] ?? null;

            if ($attribute !== null) {
                return $attribute->newInstance()->model;
            }
        }

        return null;
    }

    /**
     * @internal
     */
    public function describeType(Request $request, string $declared): string
    {
        // Read by the default `toType()`: the compiler may have a configuration of its own.
        $this->declaredType = $declared;

        return $this->toType($request);
    }

    /**
     * @return iterable<array-key, mixed>
     *
     * @internal
     */
    public function describeAttributes(Request $request): iterable
    {
        return $this->toAttributes($request);
    }

    /**
     * The constraints of the eager-loads of the resources of this class in `$context`: its hooks run for the response,
     * with its request, on an instance whose model is a probe (docs/architecture.md §7).
     *
     * @internal Read by the `LoadPlanner`.
     *
     * @return array<string, array<string, Closure>>
     */
    public static function loadConstraintsIn(JsonApiContext $context): array
    {
        // A definition written by hand declares no constrained load.
        if (static::predefinedDefinition() !== null) {
            return [];
        }

        $probe = Probe::root();
        $resource = static::newDefinitionSource($probe);
        $resource->renderingContext = $context;
        $members = new Members($context->configuration, new Diagnostics(), $probe);

        $constraints = [];
        foreach ($members->relations($resource->describeRelationships($context->request)) as [$name, $relation]) {
            $loads = $relation->loadConstraints();
            if ($loads !== []) {
                $constraints[$name] = $loads;
            }
        }

        return $constraints;
    }

    /**
     * @return iterable<array-key, mixed>
     *
     * @internal
     */
    public function describeRelationships(Request $request): iterable
    {
        return $this->autoWhenIncluded($this->toRelationships($request));
    }

    /**
     * @return iterable<array-key, mixed>
     *
     * @internal
     */
    public function describeLinks(Request $request): iterable
    {
        return $this->toLinks($request) ?? [];
    }

    /**
     * @return iterable<array-key, mixed>
     *
     * @internal
     */
    public function describeResourceMeta(Request $request): iterable
    {
        return $this->toResourceMeta($request) ?? [];
    }

    /**
     * @return iterable<array-key, mixed>
     *
     * @internal
     */
    public function describeDocumentMeta(Request $request): iterable
    {
        return $this->toDocumentMeta($request) ?? [];
    }
}

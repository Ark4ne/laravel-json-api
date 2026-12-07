<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Definition;

use Closure;

/**
 * The Eloquent relations loaded to render a relationship (`withLoad()`): its roots for the linkage, every path when it is
 * included. Or those loaded to render a value (`->withLoad()` on an attribute or a meta): every path, or a closure given
 * the models (`$callback`).
 *
 * Constraints and callbacks are closures and stay out of the definition, which must remain serializable: only the paths
 * they constrain, and whether there is a callback, are recorded; the `LoadPlanner` reads the closures from the hooks run
 * for the response.
 */
final readonly class LoadDefinition
{
    /**
     * @param list<string> $paths Relation paths relative to the resource (`comments`, `comments.author`)
     * @param list<string> $constrained The paths among `$paths` loaded with a constraint closure
     * @param bool $callback Whether a closure is given the models instead (a value only: `fn(Collection $models) => …`)
     */
    private function __construct(
        public array $paths,
        public array $constrained,
        public bool $callback = false,
    ) {}

    /**
     * The relationship loads nothing (`withLoad(false)`, the default).
     */
    public static function none(): self
    {
        return new self([], []);
    }

    /**
     * @param list<string> $paths
     * @param list<string> $constrained
     */
    public static function of(array $paths, array $constrained = []): self
    {
        return new self(
            array_values(array_unique($paths)),
            array_values(array_intersect(array_unique($constrained), $paths)),
        );
    }

    /**
     * A load given the models by a closure (`withLoad(fn(Collection $models) => …)` on a value).
     */
    public static function callback(): self
    {
        return new self([], [], true);
    }

    public function isEmpty(): bool
    {
        return $this->paths === [] && !$this->callback;
    }

    /**
     * The load declared with `withLoad()` by a value: a relation path or a list of them, constrained paths as for a
     * relationship, or a closure given the models.
     *
     * @param string|array<array-key, mixed>|Closure $load
     *
     * @internal
     */
    public static function fromValue(string|array|Closure $load): self
    {
        if ($load instanceof Closure) {
            return self::callback();
        }

        $paths = [];
        $constraints = [];
        self::collect($load, null, $paths, $constraints);

        return self::of($paths, array_keys($constraints));
    }

    /**
     * The paths no other path is the parent of (`comments` of `comments`, `comments.user`): those reaching the related
     * resources.
     *
     * @return list<string>
     */
    public function roots(): array
    {
        return array_values(array_filter(
            $this->paths,
            fn(string $path) => array_filter($this->paths, static fn(string $other) => str_starts_with($path, "{$other}."))
                === [],
        ));
    }

    /**
     * The load declared with `withLoad()` by a relationship read from `$relation`: `true` loads `$relation`, a string or a
     * list loads relation paths, and a closure under a path constrains it (`['comments' => fn($query) => …]`). Nested
     * arrays give dotted paths (`['comments' => ['user']]` loads `comments.user`).
     *
     * @param bool|string|array<array-key, mixed> $load
     *
     * @internal
     */
    public static function fromDeclaration(bool|string|array $load, string $relation): self
    {
        if ($load === false) {
            return self::none();
        }

        $paths = [];
        $constraints = [];
        self::collect($load === true ? $relation : $load, null, $paths, $constraints);

        return self::of($paths, array_keys($constraints));
    }

    /**
     * The constraint closures of the load declared with `withLoad()`, by relation path: what the definition leaves out
     * because closures are not serializable.
     *
     * @param bool|string|array<array-key, mixed> $load
     *
     * @return array<string, Closure>
     *
     * @internal
     */
    public static function constraintsOf(bool|string|array $load): array
    {
        $paths = [];
        $constraints = [];

        if (is_array($load)) {
            self::collect($load, null, $paths, $constraints);
        }

        return $constraints;
    }

    /**
     * Rebuilds a definition exported with `var_export()` (compiled definitions).
     *
     * @param array{paths: list<string>, constrained: list<string>, callback?: bool} $properties
     */
    public static function __set_state(array $properties): self
    {
        return new self($properties['paths'], $properties['constrained'], $properties['callback'] ?? false);
    }

    /**
     * @param string|array<array-key, mixed> $load
     * @param list<string> $paths
     * @param array<string, Closure> $constraints
     */
    private static function collect(string|array $load, ?string $prefix, array &$paths, array &$constraints): void
    {
        foreach ((array) $load as $key => $value) {
            if (is_string($value)) {
                $paths[] = $prefix === null ? $value : "{$prefix}.{$value}";

                continue;
            }

            if (!is_string($key)) {
                continue;
            }

            $path = $prefix === null ? $key : "{$prefix}.{$key}";

            $paths[] = $path;

            if (is_array($value)) {
                self::collect($value, $path, $paths, $constraints);
            } elseif ($value instanceof Closure) {
                $constraints[$path] = $value;
            }
        }
    }
}

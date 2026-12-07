<?php

declare(strict_types=1);

namespace Ark4ne\JsonApi\Loading;

use Ark4ne\JsonApi\Support\Morphs;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The Eloquent relations to load before rendering resources, built by the `LoadPlanner` (docs/architecture.md §7).
 */
final readonly class LoadPlan
{
    /**
     * @param array<string, Closure|null> $relations Relation paths loaded on the models, with their constraint
     * @param list<string> $sources Paths among `$relations` a relationship is read from: loaded only when they are
     *                              relations of the model, an attribute being read as it is
     * @param array<string, list<LoadPlan>> $nested Plans of the related models, by the relation path reaching them
     * @param array<class-string, string> $morphs The map of the polymorphic relationship reaching the models, empty
     *                                           otherwise
     * @param string|null $resource The resource of the map the plan is for: it applies only to the models the map gives
     *                              it for (`Support\Morphs`), the others being left as they are; `null` for every model
     * @param list<Closure(Collection<int, Model>): mixed> $callbacks Closures given the Eloquent collection of the
     *                                                              models of each class, after their relations are
     *                                                              loaded (`->withLoad(fn(Collection $models) => …)`)
     */
    public function __construct(
        public array $relations = [],
        public array $sources = [],
        public array $nested = [],
        public array $morphs = [],
        public ?string $resource = null,
        public array $callbacks = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->relations === [] && $this->nested === [] && $this->callbacks === [];
    }

    /**
     * Loads the relations missing on the models in batch, one `loadMissing()` per model class, then gives the models of
     * each class to the callbacks, then applies the nested plans on the related models they reach. What is not an
     * Eloquent model is left as it is. A callback is given each model once, whatever the number of plans reaching it
     * (two relationships reading the same relation): like `loadMissing()`, it does not run again on models it was given.
     *
     * @param iterable<mixed> $models
     */
    public function apply(iterable $models): void
    {
        $given = [];
        $this->applyTo($models, $given);
    }

    /**
     * @param iterable<mixed> $models
     * @param array<int, array<int, true>> $given The models each callback was given, by object ids
     */
    private function applyTo(iterable $models, array &$given): void
    {
        $eloquent = [];
        foreach ($models as $model) {
            if ($model instanceof Model && ($this->resource === null || Morphs::of($this->morphs, $model) === $this->resource)) {
                $eloquent[spl_object_id($model)] = $model;
            }
        }

        $byClass = [];
        foreach ($eloquent as $model) {
            $byClass[$model::class][] = $model;
        }

        foreach ($byClass as $group) {
            $loads = $this->loadsOf($group[0]);

            if ($loads === [] && $this->callbacks === []) {
                continue;
            }

            $collection = new Collection($group);
            if ($loads !== []) {
                $collection->loadMissing($loads);
            }

            foreach ($this->callbacks as $callback) {
                $id = spl_object_id($callback);
                $new = $collection->filter(static fn(Model $model): bool => !isset($given[$id][spl_object_id($model)]));
                if ($new->isEmpty()) {
                    continue;
                }

                foreach ($new as $model) {
                    $given[$id][spl_object_id($model)] = true;
                }
                $callback($new->values());
            }
        }

        foreach ($this->nested as $path => $plans) {
            $related = array_values($eloquent);
            foreach (explode('.', $path) as $segment) {
                $related = self::related($related, $segment);
            }

            foreach ($plans as $plan) {
                $plan->applyTo($related, $given);
            }
        }
    }

    /**
     * The models of a loaded relation of the models, each once.
     *
     * @param list<Model> $models
     *
     * @return list<Model>
     *
     * @internal
     */
    public static function related(array $models, string $relation): array
    {
        $related = [];
        foreach ($models as $model) {
            if (!$model->relationLoaded($relation)) {
                continue;
            }

            $value = $model->getRelation($relation);
            foreach (is_iterable($value) ? $value : [$value] as $item) {
                if ($item instanceof Model) {
                    $related[spl_object_id($item)] = $item;
                }
            }
        }

        return array_values($related);
    }

    /**
     * The argument of `loadMissing()` for the models of the class of `$model`.
     *
     * @return array<array-key, string|Closure>
     */
    private function loadsOf(Model $model): array
    {
        $loads = [];
        foreach ($this->relations as $path => $constraint) {
            if (in_array($path, $this->sources, true) && !$model->isRelation(explode('.', $path)[0])) {
                continue;
            }

            if ($constraint === null) {
                $loads[] = $path;
            } else {
                $loads[$path] = $constraint;
            }
        }

        return $loads;
    }
}

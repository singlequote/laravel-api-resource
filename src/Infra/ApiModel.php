<?php

namespace SingleQuote\LaravelApiResource\Infra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

use function collect;

/**
 * Description of Operator
 *
 * @author wim_p
 */
class ApiModel
{
    /**
     * In-process memo for introspection results. Keyed by "class|flag".
     *
     * Fillables/relations are structural: they only change on a code deploy,
     * which restarts Octane workers and clears this static state. Memoizing here
     * avoids repeated cache-store round-trips (file/redis) within a request and,
     * under Octane, across requests in the same worker.
     *
     * @var array<string, array>
     */
    private static array $relationsMemo = [];

    /**
     * @var array<string, Collection>
     */
    private static array $fillableMemo = [];

    /**
     * @param string|Model $modelClass
     * @param bool $withSubRelations
     * @return string
     */
    public static function getRelations(string|Model $modelClass, bool $withSubRelations = true): string
    {
        if ($modelClass instanceof Model) {
            $model = $modelClass;
        } else {
            if (!class_exists($modelClass)) {
                return '';
            }

            $model = (new $modelClass());
        }

        $apiIncluded = self::relations($model, $withSubRelations);

        return collect($apiIncluded)->unique()->implode(',');
    }

    /**
     * @param Model $model
     * @param bool $withSubRelations
     * @return array
     */
    public static function relations(Model $model, bool $withSubRelations = true): array
    {
        $memoKey = $model::class . '|' . ($withSubRelations ? '1' : '0');

        if (isset(self::$relationsMemo[$memoKey])) {
            return self::$relationsMemo[$memoKey];
        }

        $cacheKey = str($model::class)->prepend('relations-')->append('-wr-')->append($withSubRelations ? 'true' : 'false')->slug()->value();

        return self::$relationsMemo[$memoKey] = cache()->remember($cacheKey, config('laravel-api-resource.cache.relations', 3600), function () use ($model, $withSubRelations) {

            $relations = self::definedRelations($model);

            $additionalRelations = $withSubRelations ? ($model->apiRelations ?? []) : [];

            foreach ($relations as $relation) {

                if (!$withSubRelations) {
                    continue;
                }

                $additionalRelations[] = $relation;

                try {
                    $relationModel = $model->$relation()->getModel();
                } catch (Throwable $ex) {
                    continue;
                }


                if (isset($relationModel->apiRelations)) {
                    $additionalRelations = [
                        ... $additionalRelations,
                        ... collect($relationModel->apiRelations)->map(fn ($r) => "$relation.$r")->toArray()
                    ];
                }
            }

            return array_merge($relations, $additionalRelations);
        });
    }

    /**
     * @param string|Model $modelClass
     * @return string
     */
    public static function getFillable(string|Model $modelClass, bool $withRelations = false): string
    {
        if ($modelClass instanceof Model) {
            $model = $modelClass;
        } else {
            $model = (new $modelClass());
        }

        return self::fillable($model, $withRelations)->implode(',');
    }

    /**
     * @param string|Model $modelClass
     * @return string
     */
    public static function fillable(Model $model, bool $withRelations = false): Collection
    {
        $memoKey = $model::class . '|' . ($withRelations ? '1' : '0');

        if (isset(self::$fillableMemo[$memoKey])) {
            return self::$fillableMemo[$memoKey];
        }

        $cacheKey = str($model::class)->prepend('fillables-')->append('-wr-')->append($withRelations ? 'true' : 'false')->slug()->value();

        return self::$fillableMemo[$memoKey] = cache()->remember($cacheKey, config('laravel-api-resource.cache.fillables', 3600), function () use ($model, $withRelations) {
            $timestamps = config('laravel-api-resource.columns.default', [
                'id',
                'created_at',
                'updated_at',
            ]);

            $fillables = [
                ... $timestamps,
                ... method_exists($model, 'bootSoftDeletes') ? ['deleted_at'] : [],
                ... $model->getFillable(),
                ... $withRelations ? self::relations($model, true) : [],
            ];

            $hidden = $model->getHidden();

            return collect($fillables)->filter(function ($fill) use ($hidden) {
                return !in_array($fill, $hidden);
            });
        });
    }

    /**
     * The model at the end of a dotted relation path, or null when a segment is not a relation the API exposes.
     * A column list on a segment (`relation:id,name`) is ignored. Only exposed relation methods are called, so a
     * request can never make the model run another method.
     *
     * @param Model $model
     * @param string $path
     * @return Model|null
     */
    public static function relatedModel(Model $model, string $path): ?Model
    {
        foreach (explode('.', $path) as $segment) {
            $relation = self::relation($model, str($segment)->before(':')->value());

            if (!$relation) {
                return null;
            }

            $model = $relation->getRelated();
        }

        return $model;
    }

    /**
     * Whether a filter may use a column on the far end of a relation path. A morphTo is filtered per type stored in
     * the table (Eloquent's `hasMorph()` with `*`), so there the column must be fillable on each of those types.
     *
     * @param Model $model
     * @param string $path
     * @param string $column
     * @return bool
     */
    public static function isRelatedColumn(Model $model, string $path, string $column): bool
    {
        $parent = str($path)->contains('.') ? self::relatedModel($model, str($path)->beforeLast('.')->value()) : $model;
        $relation = $parent ? self::relation($parent, str($path)->afterLast('.')->value()) : null;

        if (!$relation) {
            return false;
        }

        if (!$relation instanceof MorphTo) {
            return self::fillable($relation->getRelated())->contains($column);
        }

        return $parent->newModelQuery()->distinct()->pluck($relation->getMorphType())->filter()->every(function (string $type) use ($column) {
            $class = Relation::getMorphedModel($type) ?? $type;

            return class_exists($class) && self::fillable(new $class())->contains($column);
        });
    }

    /**
     * An exposed relation of a model, or null when the name is not one.
     *
     * @param Model $model
     * @param string $name
     * @return Relation|null
     */
    private static function relation(Model $model, string $name): ?Relation
    {
        if ($name === '' || !in_array($name, self::relations($model), true)) {
            return null;
        }

        try {
            $relation = Relation::noConstraints(fn () => $model->{$name}());
        } catch (Throwable $ex) {
            return null;
        }

        return $relation instanceof Relation ? $relation : null;
    }

    /**
     * Relation methods of a model, also for models without the HasApi trait.
     *
     * @param Model $model
     * @return array
     */
    private static function definedRelations(Model $model): array
    {
        if (method_exists($model, 'definedRelations')) {
            return $model->definedRelations();
        }

        return collect((new ReflectionClass($model))->getMethods())
            ->filter(fn (ReflectionMethod $method) => str_contains((string) $method->getReturnType(), 'Illuminate\Database\Eloquent\Relations'))
            ->pluck('name')
            ->all();
    }
}

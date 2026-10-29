<?php

namespace SingleQuote\LaravelApiResource\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use SingleQuote\LaravelApiResource\Infra\ReExecute;

/**
 * Description of ScopeWhere
 *
 * @author wim_p
 */
class ScopeWith
{
    /**
     * @param Builder|QueryBuilder $builder
     * @param FormRequest|Request $request
     * @return Builder|QueryBuilder
     * @throws ValidationException
     */
    public static function handle(Builder|QueryBuilder $builder, FormRequest|Request $request): Builder|QueryBuilder
    {
        foreach (self::requested($builder->getModel(), self::getRelations($request)) as $relation => $data) {
            is_array($data) ? self::parseRelationBuilder($builder, $relation, $data) : $builder->with($relation);
        }

        return $builder;
    }

    /**
     * @param Model $model
     * @param FormRequest|Request $request
     * @return Model
     * @throws ValidationException
     */
    public static function handleModel(Model $model, FormRequest|Request $request): Model
    {
        foreach (self::requested($model, self::getRelations($request)) as $relation => $data) {
            is_array($data) ? self::parseRelationBuilderModel($model, $relation, $data) : $model->load($relation);
        }

        return $model;
    }

    /**
     * The relations to load, keyed by name, with their nested request or true. A relation that is
     * null, false or empty is skipped; one the model does not have is a validation error.
     *
     * @param Model $model
     * @param array $relations
     * @return array<string, array|true>
     * @throws ValidationException
     */
    private static function requested(Model $model, array $relations): array
    {
        $requested = [];

        foreach ($relations as $relation => $data) {
            if (is_string($relation) && is_array($data)) {
                $requested[$relation] = $data;
            } elseif (is_string($relation) && (bool) $data === true) {
                $requested[$relation] = true;
            } elseif (is_int($relation) && (is_string($data) || is_array($data))) {
                foreach ((array) $data as $name) {
                    if (is_string($name) && $name !== '') {
                        $requested[$name] = true;
                    }
                }
            }
        }

        foreach (array_keys($requested) as $relation) {
            self::ensureRelation($model, $relation);
        }

        return $requested;
    }

    /**
     * @param Model $model
     * @param string $relation
     * @return void
     * @throws ValidationException
     */
    private static function ensureRelation(Model $model, string $relation): void
    {
        foreach (explode('.', $relation) as $segment) {
            $name = str($segment)->before(':')->value();

            $instance = $model->isRelation($name) ? Relation::noConstraints(fn () => $model->{$name}()) : null;

            if (!$instance instanceof Relation) {
                throw ValidationException::withMessages([
                    'with' => "The relation [{$relation}] does not exist on " . class_basename($model) . '.',
                ]);
            }

            $model = $instance->getRelated();
        }
    }

    /**
     * @param Builder $builder
     * @param string $relation
     * @param array $data
     * @return Builder
     */
    public static function parseRelationBuilder(Builder &$builder, string $relation, array $data): Builder
    {
        return $builder->with([$relation => function (Relation $query) use ($data) {
            return ReExecute::handle($query, $data);
        }]);
    }

    /**
     * @param Model $model
     * @param string $relation
     * @param array $data
     * @return Model
     */
    public static function parseRelationBuilderModel(Model &$model, string $relation, array $data): Model
    {
        return $model->load([$relation => function (Relation $query) use ($data) {
            return ReExecute::handle($query, $data);
        }]);
    }

    /**
     * @param FormRequest|Request $request
     * @return array
     */
    public static function getRelations(FormRequest|Request $request): array
    {
        if ($request instanceof FormRequest) {
            return $request->validated('with', []);
        }

        return $request->get('with', []);
    }
}

<?php

namespace SingleQuote\LaravelApiResource\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use SingleQuote\LaravelApiResource\Infra\Extract;

/**
 * Description of ScopeWhere
 *
 * @author wim_p
 */
class ScopeWhereRelation
{
    /**
     * @param Builder|QueryBuilder $builder
     * @param array $validated
     * @return Builder|QueryBuilder
     */
    public static function handle(Builder|QueryBuilder $builder, array $validated, string $boolean = 'and'): Builder|QueryBuilder
    {
        foreach ($validated ?? [] as $relation => $scope) {
            foreach ($scope as $column => $scopeValue) {
                self::build($builder, $relation, $column, $scopeValue, $boolean);
            }
        }

        return $builder;
    }

    /**
     * @param Builder|QueryBuilder $builder
     * @param string $relation
     * @param string $key
     * @param string|array|null $scopeValue
     * @return Builder|QueryBuilder
     */
    private static function build(Builder|QueryBuilder $builder, string $relation, string $key, string|array|null $scopeValue, string $boolean): Builder|QueryBuilder
    {
        $conditions = Extract::conditions($scopeValue);

        $method = $boolean === 'and' ? 'whereRelation' : 'orWhereRelation';

        $column = "$key";

        // Several operators on one column must match the same related record.
        if (count($conditions) > 1) {
            $builder->{$method}($relation, function ($query) use ($column, $conditions) {
                foreach ($conditions as [$operator, $value]) {
                    match ($operator) {
                        'IN' => $query->whereIn($column, $value),
                        'NOT IN' => $query->whereNotIn($column, $value),
                        default => $query->where($column, $operator, $value),
                    };
                }
            });

            return $builder;
        }

        [$operator, $value] = $conditions[0];

        if (is_array($value)) {
            $builder->{$method}($relation, function ($query) use ($column, $operator, $value) {
                $operator === 'IN' ? $query->whereIn($column, $value) : $query->whereNotIn($column, $value);
            });

            return $builder;
        }

        if ($value === null) {
            $builder->{$method}($relation, $column, $value);
        }

        if ($value !== null) {
            $builder->{$method}($relation, $column, $operator, $value);
        }

        return $builder;
    }
}

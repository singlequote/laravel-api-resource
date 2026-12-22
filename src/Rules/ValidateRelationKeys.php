<?php

namespace SingleQuote\LaravelApiResource\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use SingleQuote\LaravelApiResource\Infra\ApiModel;

use function str;

/**
 * Validates the relations named by `with` or `whereRelation`: every segment of a dotted path must be a relation the
 * API exposes, and for `whereRelation` every column must be fillable on the related model.
 */
class ValidateRelationKeys implements ValidationRule
{
    /**
     * Create a new rule instance.
     *
     * @param string $model
     * @param bool $withColumns Whether each relation holds column conditions (`whereRelation`).
     */
    public function __construct(protected readonly string $model, protected readonly bool $withColumns = false)
    {
        //
    }

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_array($value)) {
            return;
        }

        $model = new $this->model();
        $invalidRelations = [];
        $invalidColumns = [];

        foreach ($value as $key => $data) {
            // List form, e.g. with[0]=roles or with[0][]=roles: the values name the relations.
            if (is_int($key) && !$this->withColumns) {
                foreach ((array) $data as $relation) {
                    if (is_string($relation) && $relation !== '' && !ApiModel::relatedModel($model, $relation)) {
                        $invalidRelations[] = $relation;
                    }
                }

                continue;
            }

            if (!ApiModel::relatedModel($model, (string) $key)) {
                $invalidRelations[] = $key;
                continue;
            }

            if (!$this->withColumns || !is_array($data)) {
                continue;
            }

            foreach (array_keys($data) as $column) {
                if (!ApiModel::isRelatedColumn($model, (string) $key, str($column)->before('->')->value())) {
                    $invalidColumns[] = "$key.$column";
                }
            }
        }

        if (!empty($invalidRelations)) {
            $fail("The :attribute contains invalid relations: [" . implode(', ', $invalidRelations) . "].");
        }

        if (!empty($invalidColumns)) {
            $fail("The :attribute contains invalid columns: [" . implode(', ', $invalidColumns) . "].");
        }
    }
}

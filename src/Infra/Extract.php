<?php

namespace SingleQuote\LaravelApiResource\Infra;

use Illuminate\Validation\ValidationException;

/**
 * Description of Action
 *
 * @author wim_p
 */
class Extract
{
    /**
     * Extract every operator/value pair of a condition, e.g. ['gte' => 1, 'lte' => 5]
     * becomes [['>=', '1'], ['<=', '5']].
     *
     * @param string|array|null $scope
     * @return array<int, array{0: string, 1: string|array}>
     * @throws ValidationException
     */
    public static function conditions(string|array|null $scope): array
    {
        if (!is_array($scope) || array_is_list($scope)) {
            return [self::operatorAndValue($scope)];
        }

        $conditions = [];

        foreach ($scope as $operator => $value) {
            $conditions[] = self::operatorAndValue([$operator => $value]);
        }

        return $conditions;
    }

    /**
     * Extract the first operator/value pair of a condition. A condition without a
     * value is read as the 'null' marker. A list of values becomes an IN / NOT IN
     * condition.
     *
     * @param string|array|null $scope
     * @return array
     * @throws ValidationException
     */
    public static function operatorAndValue(string|array|null $scope): array
    {
        $scope ??= 'null';

        if (is_array($scope) && array_is_list($scope)) {
            return ['IN', self::listValue($scope)];
        }

        $operator = is_array($scope) ? Operator::toSql((string) array_key_first($scope)) : '=';
        $value = is_array($scope) ? $scope[array_key_first($scope)] : $scope;

        if (is_array($value)) {
            return [self::listOperator($operator), self::listValue($value)];
        }

        return [
            str($operator)->replace('%', '')->value(),
            self::parseValue($operator, $value ?? ''),
        ];
    }

    /**
     * @param string $operator
     * @return string
     * @throws ValidationException
     */
    private static function listOperator(string $operator): string
    {
        return match ($operator) {
            '=', 'LIKE' => 'IN',
            '!=', 'NOT LIKE' => 'NOT IN',
            default => throw ValidationException::withMessages([
                'where' => "The operator for a list of values must be one of: eq, neq, in, nin.",
            ]),
        };
    }

    /**
     * @param array $values
     * @return array
     * @throws ValidationException
     */
    private static function listValue(array $values): array
    {
        foreach ($values as $value) {
            if (!is_scalar($value) && $value !== null) {
                throw ValidationException::withMessages([
                    'where' => 'A list of values may only contain strings or numbers.',
                ]);
            }
        }

        return array_values($values);
    }

    /**
     * @param string $operator
     * @param string $value
     * @return string
     */
    private static function parseValue(string $operator, string $value): string
    {
        if (in_array($operator, ["LIKE", "NOT LIKE"])) {
            return "%$value%";
        }

        if ($operator === "LIKE%") {
            return "$value%";
        }

        if ($operator === "%LIKE") {
            return "%$value";
        }

        return $value;
    }
}

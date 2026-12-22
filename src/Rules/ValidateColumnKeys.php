<?php

namespace SingleQuote\LaravelApiResource\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use SingleQuote\LaravelApiResource\Infra\ApiModel;

use function str;

/**
 * Validates that the columns a filter parameter names are fillable, read the same way the matching scope reads them:
 * a JSON path on a fillable column, a column of an exposed relation, a list entry or an $or / $and group.
 */
class ValidateColumnKeys implements ValidationRule
{
    /**
     * `where` / `orWhere` (ScopeWhere): lists, $or / $and groups, `column.path` on a fillable column, else `relation.column`.
     */
    public const WHERE = 'where';

    /**
     * `whereIn` / `whereNotIn` (ScopeWhereIn, ScopeWhereNotIn): a dotted key is always `relation.column`.
     */
    public const WHERE_IN = 'whereIn';

    /**
     * `whereJsonContains` / `whereJsonDoesntContain` (ScopeWhereJsonContains): lists and JSON paths only.
     */
    public const WHERE_JSON = 'whereJson';

    /**
     * Create a new rule instance.
     *
     * @param string $model
     * @param string $scope One of the constants above.
     */
    public function __construct(protected readonly string $model, protected readonly string $scope = self::WHERE)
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

        $invalidKeys = $this->invalidKeys(new $this->model(), $value, $attribute, $fail, false);

        if (!empty($invalidKeys)) {
            $fail("The :attribute contains invalid columns: [" . implode(', ', array_unique($invalidKeys)) . "].");
        }
    }

    /**
     * The keys that do not name a column, walking into lists and groups. Conditions inside a list or group are
     * checked here as well, since the `where.*` rule only reaches the first level.
     *
     * @param Model $model
     * @param array $conditions
     * @param string $attribute
     * @param Closure $fail
     * @param bool $nested
     * @return array
     */
    private function invalidKeys(Model $model, array $conditions, string $attribute, Closure $fail, bool $nested): array
    {
        $invalidKeys = [];

        foreach ($conditions as $key => $condition) {
            if ($this->isGroup($key)) {
                if (!is_array($condition)) {
                    $invalidKeys[] = $key;
                    continue;
                }

                $invalidKeys = [...$invalidKeys, ...$this->invalidKeys($model, $condition, "$attribute.$key", $fail, true)];
                continue;
            }

            if (!$this->isColumn($model, (string) $key)) {
                $invalidKeys[] = $key;
                continue;
            }

            if ($nested && $this->scope === self::WHERE) {
                (new MixedRule())->validate("$attribute.$key", $condition, $fail);
            }
        }

        return $invalidKeys;
    }

    /**
     * @param int|string $key
     * @return bool
     */
    private function isGroup(int|string $key): bool
    {
        return match ($this->scope) {
            self::WHERE => is_int($key) || $key === '$or' || $key === '$and',
            self::WHERE_JSON => is_int($key),
            default => false,
        };
    }

    /**
     * @param Model $model
     * @param string $key
     * @return bool
     */
    private function isColumn(Model $model, string $key): bool
    {
        $fillable = ApiModel::fillable($model);

        if ($this->scope === self::WHERE_JSON) {
            return $fillable->contains(str($key)->replace('.', '->')->before('->')->value());
        }

        if (!str($key)->contains('.')) {
            return $fillable->contains(str($key)->before('->')->value());
        }

        if ($this->scope === self::WHERE && $fillable->contains(str($key)->before('.')->value())) {
            return true;
        }

        return ApiModel::isRelatedColumn($model, str($key)->before('.')->value(), str($key)->after('.')->before('->')->value());
    }
}

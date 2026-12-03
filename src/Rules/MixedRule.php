<?php

namespace SingleQuote\LaravelApiResource\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use SingleQuote\LaravelApiResource\Infra\Operator;

use function str;

class MixedRule implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_array($value) && !is_string($value)) {
            $fail('The :attribute must be either a string or array.');
        }

        if (is_array($value) && !array_is_list($value) && !self::isGroup($attribute) && !in_array(array_key_first($value), Operator::allowed(), true)) {
            $fail('The :attribute operator is invalid.');
        }

        if (is_string($value) && strlen($value) > 191) {
            $fail('The :attribute is invalid.');
        }
    }

    /**
     * A list entry or an $or / $and group holds conditions, not a condition. ValidateColumnKeys checks those.
     *
     * @param string $attribute
     * @return bool
     */
    private static function isGroup(string $attribute): bool
    {
        $key = str($attribute)->afterLast('.')->value();

        return in_array($key, ['$or', '$and'], true) || ctype_digit($key);
    }
}

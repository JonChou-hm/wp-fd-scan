<?php
declare(strict_types=1);

namespace SlopeWidgets\Validation;

use SlopeWidgets\Validation\Rules\ValidationRule;

class Validator
{
    /**
     * An associative array of validation rules. The keys are the names of the fields to be validated, and the values
     * are arrays of validation rules.
     *
     * @ var array{field: string, array{rules: ValidationRule[], default: mixed, message: string}}
     */
    private $rulesByField = [];

    /**
     * An associative array of error messages for each field. The keys are the names of the fields, and the values are
     * the error messages.
     *
     * @var array<string, string>
     */
    private $errorsByField = [];

    /**
     * Adds a validation rule for a specific field.
     *
     * @param string $field The name of the field to validate.
     * @param ValidationRule[] $rules An array of validation rules to apply to the field.
     * @param string $message The error message to display if the field fails validation.
     * @param mixed $defaultValue The default value to use if the field is not present or fails validation.
     *
     * @return $this
     */
    public function addRules(string $field, array $rules, string $message, $defaultValue = null): self
    {
        if (array_key_exists($field, $this->rulesByField)) {
            throw new \InvalidArgumentException(sprintf(
                "Field '%s' already has rules defined.",
                esc_html($field)
            ));
        }

        $this->rulesByField[$field] = [
            'rules' => $rules,
            'default' => $defaultValue,
            'message' => $message,
        ];
        return $this;
    }

    /**
     * @param mixed[] $input The input array to validate.
     *
     * @return mixed[] The output array that is going to be saved in the settings.
     */
    public function validate(array $input): array
    {
        $this->errorsByField = [];
        $validated = [];

        /**
         * @var array{rules: ValidationRule[], default: mixed} $ruleData
         */
        foreach ($this->rulesByField as $field => $fieldRules) {
            $value = array_key_exists($field, $input)
                ? trim($input[$field])
                : null;

            /** @var ValidationRule $validationRule */
            foreach ($fieldRules['rules'] as $validationRule) {
                // If validation fails, set the error message and use the default value
                // NOTE: If We don't set the default in the output array the field will be empty in the settings page
                // and any previously stored value will be removed.
                if (!$validationRule->validate($value)) {
                    $this->errorsByField[$field] = $fieldRules['message'];
                    $value = $fieldRules['default'];
                    break;
                }
            }

            $validated[$field] = $value;
        }

        return $validated;
    }

    public function hasErrors(): bool
    {
        return count($this->errorsByField) !== 0;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errorsByField;
    }
}

<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Native_Signup_Form_Contract
{
    public const SOURCE_FORM_TYPE = 'INLINE';

    /**
     * @var array<string,string[]>
     */
    private const INPUT_CONTROLS_BY_FIELD_TYPE = [
        'TEXT'          => ['TEXT_INPUT'],
        'LONG_TEXT'     => ['TEXTAREA'],
        'EMAIL'         => ['EMAIL_INPUT'],
        'NUMBER'        => ['NUMBER_INPUT'],
        'DATE'          => ['DATE_INPUT'],
        'BOOLEAN'       => ['CHECKBOX'],
        'SINGLE_CHOICE' => ['SELECT', 'RADIO_GROUP'],
        'MULTI_CHOICE'  => ['CHECKBOX_GROUP', 'SELECT_MULTIPLE'],
    ];

    /**
     * @var string[]
     */
    private const CHOICE_FIELD_TYPES = [
        'SINGLE_CHOICE',
        'MULTI_CHOICE',
    ];

    public static function ensure_source_form_type(string $formType): void
    {
        if ($formType !== self::SOURCE_FORM_TYPE) {
            throw new \UnexpectedValueException('Native WordPress signup forms require an INLINE Maildroppa source form.');
        }
    }

    /**
     * @param string[] $optionValues
     */
    public static function ensure_field(
        string $personalizationTagName,
        string $fieldType,
        string $inputControl,
        array $optionValues
    ): void
    {
        if ($personalizationTagName === '') {
            throw new \UnexpectedValueException('Native signup form field personalizationTagName is required.');
        }

        if (! isset(self::INPUT_CONTROLS_BY_FIELD_TYPE[$fieldType])) {
            throw new \UnexpectedValueException('Native signup form field type is unsupported.');
        }

        if (! in_array($inputControl, self::INPUT_CONTROLS_BY_FIELD_TYPE[$fieldType], true)) {
            throw new \UnexpectedValueException('Native signup form input control does not match its field type.');
        }

        if (count(array_unique($optionValues)) !== count($optionValues)) {
            throw new \UnexpectedValueException('Native signup form choice values must be unique.');
        }

        $choiceField = in_array($fieldType, self::CHOICE_FIELD_TYPES, true);

        if ($choiceField && $optionValues === []) {
            throw new \UnexpectedValueException('Native signup form choice fields require option values.');
        }

        if (! $choiceField && $optionValues !== []) {
            throw new \UnexpectedValueException('Native signup form non-choice fields cannot contain option values.');
        }
    }

    /**
     * @param array<string,mixed> $nativeForm
     * @param array<string,mixed> $sourceForm
     */
    public static function requires_review(array $nativeForm, array $sourceForm): bool
    {
        if ($nativeForm['maildroppaFormType'] !== self::SOURCE_FORM_TYPE || $sourceForm['type'] !== self::SOURCE_FORM_TYPE) {
            return true;
        }

        $nativeFields = self::fields_by_personalization_tag_name($nativeForm['fields']);
        $sourceFields = self::fields_by_personalization_tag_name($sourceForm['fields']);

        foreach ($nativeFields as $personalizationTagName => $nativeField) {
            if (! isset($sourceFields[$personalizationTagName])) {
                return true;
            }

            $sourceField = $sourceFields[$personalizationTagName];

            if ($nativeField['fieldType'] !== $sourceField['fieldType']
                || $nativeField['inputControl'] !== $sourceField['inputControl']
                || array_diff($nativeField['optionValues'], $sourceField['optionValues']) !== []
                || $nativeField['isMandatory'] !== self::is_mandatory_source_field($sourceField)) {
                return true;
            }
        }

        foreach ($sourceFields as $personalizationTagName => $sourceField) {
            if (self::must_be_rendered($sourceField) && ! isset($nativeFields[$personalizationTagName])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fields a native form must always offer: required ones, and those Maildroppa clears when a signup omits them
     * (first name, checkboxes and multiple choice). Leaving them out would erase an existing subscriber's values.
     *
     * @param array<string,mixed> $sourceField
     */
    public static function must_be_rendered(array $sourceField): bool
    {
        return self::is_mandatory_source_field($sourceField)
            || $sourceField['personalizationTagName'] === 'first_name'
            || in_array($sourceField['fieldType'], ['BOOLEAN', 'MULTI_CHOICE'], true);
    }

    /**
     * @param array<int,array<string,mixed>> $fields
     * @return array<string,array<string,mixed>>
     */
    private static function fields_by_personalization_tag_name(array $fields): array
    {
        $fieldsByPersonalizationTagName = [];

        foreach ($fields as $field) {
            $personalizationTagName = (string) $field['personalizationTagName'];

            if (isset($fieldsByPersonalizationTagName[$personalizationTagName])) {
                throw new \UnexpectedValueException('Native signup form contains a duplicate personalizationTagName.');
            }

            $fieldsByPersonalizationTagName[$personalizationTagName] = $field;
        }

        return $fieldsByPersonalizationTagName;
    }

    /**
     * @param array<string,mixed> $sourceField
     */
    private static function is_mandatory_source_field(array $sourceField): bool
    {
        return ! empty($sourceField['isRequired'])
            || ($sourceField['personalizationTagName'] === 'email' && $sourceField['fieldType'] === 'EMAIL');
    }
}

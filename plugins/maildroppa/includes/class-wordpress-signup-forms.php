<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class WordPress_Signup_Forms
{
    public const OPTION_KEY = 'maildroppa_wordpress_signup_forms';

    /**
     * Returns every valid stored form. A damaged record is skipped so it cannot take the other forms offline.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        $forms = [];

        foreach ($this->stored_entries() as $entry) {
            $form = $this->valid_form($entry);

            if ($form === null || isset($forms[$form['key']])) {
                continue;
            }

            $forms[$form['key']] = $form;
        }

        uasort($forms, static function (array $left, array $right): int {
            return strcmp((string) $right['updatedAt'], (string) $left['updatedAt']);
        });

        return array_values($forms);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function get(string $key): ?array
    {
        $normalizedKey = sanitize_key($key);

        if ($normalizedKey === '') {
            return null;
        }

        foreach ($this->stored_entries() as $entry) {
            if (sanitize_key((string) ($entry['key'] ?? '')) === $normalizedKey) {
                return $this->valid_form($entry);
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $form
     * @return array<string,mixed>
     */
    public function save(array $form): array
    {
        $normalizedForm = $this->normalize_form($form);

        if ($normalizedForm === null) {
            throw new \InvalidArgumentException('WordPress signup form key is required.');
        }

        $normalizedForm['updatedAt'] = gmdate('c');
        $nextStored = [];
        $replaced = false;

        foreach ($this->stored_entries() as $entry) {
            if (sanitize_key((string) ($entry['key'] ?? '')) === $normalizedForm['key']) {
                if (! $replaced) {
                    $nextStored[] = $normalizedForm;
                    $replaced = true;
                }
                continue;
            }

            $nextStored[] = $entry;
        }

        if (! $replaced) {
            $nextStored[] = $normalizedForm;
        }

        $this->persist(array_values($nextStored));

        return $normalizedForm;
    }

    /** @return array<int,array{key:string,name:string}> */
    public function damaged(): array
    {
        $forms = [];
        foreach ($this->stored_entries() as $entry) {
            if ($this->valid_form($entry) !== null) {
                continue;
            }
            $key = isset($entry['key']) && is_string($entry['key']) ? sanitize_key($entry['key']) : '';
            if ($key === '') {
                continue;
            }
            $forms[] = [
                'key' => $key,
                'name' => isset($entry['name']) && is_string($entry['name']) ? sanitize_text_field($entry['name']) : $key,
            ];
        }
        return $forms;
    }

    public function delete(string $key): bool
    {
        $normalizedKey = sanitize_key($key);

        if ($normalizedKey === '') {
            return false;
        }

        $storedForms = $this->stored_entries();
        $remainingForms = array_values(array_filter($storedForms, static function (array $entry) use ($normalizedKey): bool {
            return sanitize_key((string) ($entry['key'] ?? '')) !== $normalizedKey;
        }));

        if (count($remainingForms) === count($storedForms)) {
            return false;
        }
        $this->persist($remainingForms);
        return true;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function stored_entries(): array
    {
        $stored = get_option(self::OPTION_KEY, []);

        if (! is_array($stored)) {
            return [];
        }

        return array_values(array_filter($stored, 'is_array'));
    }

    /**
     * @param array<string,mixed> $entry
     * @return array<string,mixed>|null
     */
    private function valid_form(array $entry): ?array
    {
        try {
            return $this->normalize_form($entry);
        } catch (\UnexpectedValueException $exception) {
            return null;
        }
    }

    /**
     * @param array<string,mixed> $form
     * @return array<string,mixed>|null
     */
    private function normalize_form(array $form): ?array
    {
        $key = sanitize_key((string) ($form['key'] ?? ''));
        $name = sanitize_text_field(trim((string) ($form['name'] ?? '')));

        if ($key === '') {
            return null;
        }

        $maildroppaFormType = strtoupper(sanitize_text_field((string) ($form['maildroppaFormType'] ?? '')));
        $maildroppaFormId = sanitize_text_field((string) ($form['maildroppaFormId'] ?? ''));

        if ($maildroppaFormId === '') {
            throw new \UnexpectedValueException('Native WordPress signup forms require a Maildroppa source form id.');
        }

        Native_Signup_Form_Contract::ensure_source_form_type($maildroppaFormType);

        return [
            'key'                => $key,
            'name'               => $name,
            'type'               => 'NATIVE_WORDPRESS',
            'maildroppaFormId'   => $maildroppaFormId,
            'maildroppaFormName' => sanitize_text_field((string) ($form['maildroppaFormName'] ?? '')),
            'maildroppaFormType' => $maildroppaFormType,
            'headline'           => sanitize_text_field((string) ($form['headline'] ?? '')),
            'description'        => sanitize_textarea_field((string) ($form['description'] ?? '')),
            'submitLabel'        => sanitize_text_field((string) ($form['submitLabel'] ?? '')),
            'updatedAt'          => sanitize_text_field((string) ($form['updatedAt'] ?? '')),
            'fields'             => $this->normalize_fields(isset($form['fields']) && is_array($form['fields']) ? $form['fields'] : []),
        ];
    }

    /**
     * @param array<int,mixed> $fields
     * @return array<int,array<string,mixed>>
     */
    private function normalize_fields(array $fields): array
    {
        $normalizedFields = [];
        $personalizationTagNames = [];

        foreach ($fields as $field) {
            if (! is_array($field)) {
                throw new \UnexpectedValueException('Native signup form fields must be objects.');
            }

            $personalizationTagName = sanitize_text_field(trim((string) ($field['personalizationTagName'] ?? '')));
            $fieldType = strtoupper(sanitize_text_field((string) ($field['fieldType'] ?? '')));
            $inputControl = strtoupper(sanitize_text_field((string) ($field['inputControl'] ?? '')));
            if (! array_key_exists('optionValues', $field) || ! is_array($field['optionValues'])) {
                throw new \UnexpectedValueException('Native signup form optionValues must be an array.');
            }

            $optionValues = $this->normalize_option_values($field['optionValues']);

            Native_Signup_Form_Contract::ensure_field(
                $personalizationTagName,
                $fieldType,
                $inputControl,
                $optionValues
            );

            if (isset($personalizationTagNames[$personalizationTagName])) {
                throw new \UnexpectedValueException('Native signup form contains a duplicate personalizationTagName.');
            }

            $personalizationTagNames[$personalizationTagName] = true;
            $normalizedFields[] = [
                'personalizationTagName' => $personalizationTagName,
                'fieldType'              => $fieldType,
                'inputControl'           => $inputControl,
                'label'                  => sanitize_text_field((string) ($field['label'] ?? '')),
                'placeholder'            => sanitize_text_field((string) ($field['placeholder'] ?? '')),
                'isRequired'             => ! empty($field['isRequired']),
                'isMandatory'            => ! empty($field['isMandatory']),
                'optionValues'           => $optionValues,
            ];
        }

        return $normalizedFields;
    }

    /**
     * @param array<int,mixed> $optionValues
     * @return string[]
     */
    private function normalize_option_values(array $optionValues): array
    {
        foreach ($optionValues as $optionValue) {
            if (! is_string($optionValue) || trim($optionValue) === '') {
                throw new \UnexpectedValueException('Native signup form option values must be non-empty strings.');
            }
        }

        // Option values are submitted to Maildroppa verbatim; rewriting them would break the submission.
        return array_values($optionValues);
    }

    /**
     * @param array<int,mixed> $forms
     */
    private function persist(array $forms): void
    {
        update_option(self::OPTION_KEY, $forms);

        if (get_option(self::OPTION_KEY, null) !== $forms) {
            throw new \RuntimeException('Native WordPress forms could not be stored.');
        }
    }
}

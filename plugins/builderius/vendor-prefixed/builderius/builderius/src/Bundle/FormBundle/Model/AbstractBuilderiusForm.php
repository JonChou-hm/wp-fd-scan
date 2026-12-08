<?php

namespace Builderius\Bundle\FormBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

abstract class AbstractBuilderiusForm extends ParameterBag implements BuilderiusFormInterface
{
    const NAME_FIELD = 'name';
    const TITLE_FIELD = 'title';
    const FIELDS_FIELD = 'fields';
    const ERRORS_FIELD = 'errors';

    public function getName(): string
    {
        return $this->get(static::NAME_FIELD);
    }
    public function getTitle(): string
    {
        return $this->get(static::TITLE_FIELD);
    }

    public function getFields(): array
    {
        return $this->get(static::FIELDS_FIELD, []);
    }

    public function getErrors(): array
    {
        return $this->get(static::ERRORS_FIELD, []);
    }

    public function addError(string $field, string $message): static
    {
        $errors = $this->getErrors();
        $errors[$field] = $message;
        $this->set(self::ERRORS_FIELD, $errors);

        return $this;
    }

    abstract public function handleSubmit(array $data): bool;

    public function validate(array $data): bool
    {
        foreach ($this->getFields() as $field) {
            if ($field['required'] && empty($data[$field['name']])) {
                $this->addError($field['name'], "{$field['label']} is required.");
            }

            if (isset($field['validation']) && !$this->validateField($data[$field['name']] ?? '', $field['validation'])) {
                $this->addError($field['name'], "{$field['label']} is invalid.");
            }
        }

        return empty($this->getErrors());
    }

    protected function validateField($value, array $rules): bool
    {
        if ($rules['type'] === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if (isset($rules['max']) && strlen($value) > $rules['max']) {
            return false;
        }
        return true;
    }
}

<?php

namespace Builderius\Bundle\FormBundle\Model;

interface BuilderiusFormInterface
{
    public function getName(): string;

    public function getTitle(): string;

    public function getFields(): array;

    public function getErrors(): array;

    public function handleSubmit(array $data): bool;
}
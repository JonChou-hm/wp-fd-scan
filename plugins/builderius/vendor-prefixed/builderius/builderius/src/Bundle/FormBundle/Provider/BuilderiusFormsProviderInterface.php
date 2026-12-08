<?php

namespace Builderius\Bundle\FormBundle\Provider;

use Builderius\Bundle\FormBundle\Model\BuilderiusFormInterface;

interface BuilderiusFormsProviderInterface
{
    /**
     * @return BuilderiusFormInterface[]
     */
    public function getForms(): array;

    public function getForm(string $name): ?BuilderiusFormInterface;

    public function hasForm(string $name): bool;
}
<?php

namespace Builderius\Bundle\FormBundle\Provider;

use Builderius\Bundle\FormBundle\Model\BuilderiusFormInterface;

class BaseBuilderiusFormsProvider implements BuilderiusFormsProviderInterface
{
    /**
     * @var BuilderiusFormInterface[]
     */
    private array $forms = [];

    public function __construct(iterable $forms)
    {
        foreach ($forms as $form) {
            $this->forms[$form->getName()] = $form;
        }
    }

    /**
     * @inheritDoc
     */
    public function getForms(): array
    {
        return $this->forms;
    }

    public function getForm(string $name): ?BuilderiusFormInterface
    {
        return $this->forms[$name] ?? null;
    }

    public function hasForm(string $name): bool
    {
        return isset($this->forms[$name]);
    }
}

<?php

namespace Builderius\Bundle\FormBundle\Provider;

use Builderius\Bundle\FormBundle\Model\BuilderiusFormInterface;

class CompositeBuilderiusFormsProvider implements BuilderiusFormsProviderInterface
{
    /**
     * @var BuilderiusFormInterface[]
     */
    private array $forms = [];

    /**
     * @param BuilderiusFormsProviderInterface[] $providers
     */
    public function __construct(private iterable $providers)
    {}

    /**
     * @inheritDoc
     */
    public function getForms(): array
    {
        if(empty($this->forms)) {
            foreach ($this->providers as $provider) {
                foreach ($provider->getForms() as $form) {
                    $this->forms[$form->getName()] = $form;
                }
            }
        }

        return $this->forms;
    }

    public function getForm(string $name): ?BuilderiusFormInterface
    {
        $forms = $this->getForms();

        return $forms[$name] ?? null;
    }

    public function hasForm(string $name): bool
    {
        $forms = $this->getForms();

        return isset($forms[$name]);
    }
}
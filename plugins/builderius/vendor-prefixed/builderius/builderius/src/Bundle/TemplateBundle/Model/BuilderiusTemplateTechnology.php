<?php

namespace Builderius\Bundle\TemplateBundle\Model;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusTemplateTechnology extends ParameterBag implements BuilderiusTemplateTechnologyInterface
{
    const NAME_FIELD = 'name';
    const LABEL_FIELD = 'label';

    public function setName(string $name): static
    {
        $this->set(self::NAME_FIELD, $name);

        return $this;
    }

    public function getName(): string
    {
        return $this->get(self::NAME_FIELD);
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, $label);

        return $this;
    }

    public function getLabel(): string
    {
        return $this->get(self::LABEL_FIELD);
    }
}
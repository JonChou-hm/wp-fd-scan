<?php

namespace Builderius\Bundle\TemplateBundle\Model;

interface BuilderiusTemplateTechnologyInterface
{
    public function setName(string $name): static;

    public function getName(): string;

    public function setLabel(string $label): static;

    public function getLabel(): string;
}
<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

interface BuilderiusTemplateContentProviderInterface
{
    public function getTechnologies(): array;

    public function setTechnologies(array $technologies): static;

    public function addTechnology(string $technology): static;

    public function getContentType(): string;

    public function getContent(string $technology, array $contentConfig): mixed;
}
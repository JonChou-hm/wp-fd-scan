<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplateType;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateTechnologyInterface;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateTypeInterface;

interface BuilderiusTemplateTypesProviderInterface
{
    /**
     * @return BuilderiusTemplateTypeInterface[]
     */
    public function getTypes(): array;

    public function getType(string $name): ?BuilderiusTemplateTypeInterface;

    public function hasType(string $name): bool;

    /**
     * @return BuilderiusTemplateTypeInterface[]
     */
    public function getTypesWithTechnology(string $technology): array;

    /**
     * @return BuilderiusTemplateTechnologyInterface[]
     */
    public function getTechnologies(): array;
}
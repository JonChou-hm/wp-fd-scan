<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version;

interface BuilderiusTemplateConfigVersionConverterInterface
{
    public function getVersion(): ?string;

    public function convert(array $config, ?string $ownerPostType = null): array;
}
<?php

namespace Builderius\Bundle\ImportExportBundle\Provider;

use Builderius\Bundle\ImportExportBundle\Converter\ImportExportAttachmentConverterInterface;

class ImportExportAttachmentConvertersProvider implements ImportExportAttachmentConvertersProviderInterface
{
    /**
     * @var ImportExportAttachmentConverterInterface[]
     */
    private array $converters = [];

    public function addConverter(ImportExportAttachmentConverterInterface $converter): static
    {
        $this->converters[$converter->getSettingName()] = $converter;

        return $this;
    }

    public function getAttachmentConverter(string $settingName): ?ImportExportAttachmentConverterInterface
    {
        return $this->hasAttachmentConverter($settingName) ? $this->converters[$settingName] : null;
    }

    public function hasAttachmentConverter(string $settingName): bool
    {
        return isset($this->converters[$settingName]);
    }
}
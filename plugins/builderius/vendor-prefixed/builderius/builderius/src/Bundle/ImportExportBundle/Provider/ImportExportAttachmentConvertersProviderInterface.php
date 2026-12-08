<?php

namespace Builderius\Bundle\ImportExportBundle\Provider;

use Builderius\Bundle\ImportExportBundle\Converter\ImportExportAttachmentConverterInterface;

interface ImportExportAttachmentConvertersProviderInterface
{
    public function getAttachmentConverter(string $settingName): ?ImportExportAttachmentConverterInterface;

    public function hasAttachmentConverter(string $settingName): bool;
}
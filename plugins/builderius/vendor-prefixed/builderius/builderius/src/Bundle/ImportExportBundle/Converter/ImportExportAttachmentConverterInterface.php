<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

interface ImportExportAttachmentConverterInterface
{
    public function getSettingName(): string;

    public function convertOnImport(string $tempLocation, array $config): array;

    public function convertOnExport(\ZipArchive $zip, array $config): array;
}
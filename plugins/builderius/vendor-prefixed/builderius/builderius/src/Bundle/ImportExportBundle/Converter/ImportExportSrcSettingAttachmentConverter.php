<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

class ImportExportSrcSettingAttachmentConverter extends AbstractImportExportSettingAttachmentConverter
{
    const SETTING_NAME = 'src';

    public function convertOnImport(string $tempLocation, array $config): array
    {
        if (isset($config['value']['a1']['attachedFile'])) {
            $imgSrc = $this->processImportedImage($tempLocation, $config['value']['a1']);
            $config['value']['a1'] = $imgSrc;
        }

        return $config;
    }

    public function convertOnExport(\ZipArchive $zip, array $config): array
    {
        if (isset($config['value']['a1'])) {
            $baseUrl = wp_get_upload_dir()['baseurl'];
            if (str_contains($config['value']['a1'], $baseUrl)) {
                $imgCfg = $this->processExportedImage($zip, $config['value']['a1']);
                if (null !== $imgCfg) {
                    $config['value']['a1'] = $imgCfg;
                }
            }
        }

        return $config;
    }
}
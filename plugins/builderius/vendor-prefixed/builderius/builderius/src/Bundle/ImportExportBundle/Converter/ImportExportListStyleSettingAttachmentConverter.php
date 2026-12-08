<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

class ImportExportListStyleSettingAttachmentConverter extends AbstractImportExportSettingAttachmentConverter
{
    const SETTING_NAME = 'listStyle';

    public function convertOnImport(string $tempLocation, array $config): array
    {
        foreach ($config['value'] as $n => $brkpConf) {
            foreach ($brkpConf as $l => $psdConf) {
                if (isset($psdConf['c1']['attachedFile'])) {
                    $imgSrc = $this->processImportedImage($tempLocation, $psdConf['c1']);
                    $config['value'][$n][$l]['c1'] = $imgSrc;
                }
            }
        }

        return $config;
    }

    public function convertOnExport(\ZipArchive $zip, array $config): array
    {
        $baseUrl = wp_get_upload_dir()['baseurl'];
        foreach ($config['value'] as $n => $brkpConf) {
            foreach ($brkpConf as $l => $psdConf) {
                if (isset($psdConf['c1']) && str_contains($psdConf['c1'], $baseUrl)) {
                    $imgCfg = $this->processExportedImage($zip, $psdConf['c1']);
                    if (null !== $imgCfg) {
                        $config['value'][$n][$l]['c1'] = $imgCfg;
                    }
                }
            }
        }

        return $config;
    }
}
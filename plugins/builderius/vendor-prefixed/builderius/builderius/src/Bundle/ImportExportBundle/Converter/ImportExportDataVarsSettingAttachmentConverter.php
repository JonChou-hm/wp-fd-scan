<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

class ImportExportDataVarsSettingAttachmentConverter extends AbstractImportExportSettingAttachmentConverter
{
    const SETTING_NAME = 'dataVars';

    public function convertOnImport(string $tempLocation, array $config): array
    {
        if (isset($config['value']['i1']) && is_array($config['value']['i1'])) {
            foreach ($config['value']['i1'] as $i => $settItm) {
                if (isset($settItm['a1']) && in_array($settItm['a1'], ['string', 'expression']) &&
                    isset($settItm['c1']['attachedFile'])) {
                    $imgSrc = $this->processImportedImage($tempLocation, $settItm['c1']);
                    $config['value']['i1'][$i]['c1'] = $imgSrc;
                }
            }
        } elseif (isset($config['value']) && !isset($config['value']['i1']) && is_array($config['value'])) {
            foreach ($config['value'] as $i => $settItm) {
                if (isset($settItm['a1']) && in_array($settItm['a1'], ['string', 'expression']) &&
                    isset($settItm['c1']['attachedFile'])) {
                    $imgSrc = $this->processImportedImage($tempLocation, $settItm['c1']);
                    $config['value'][$i]['c1'] = $imgSrc;
                }
            }
        }

        return $config;
    }

    public function convertOnExport(\ZipArchive $zip, array $config): array
    {
        $baseUrl = wp_get_upload_dir()['baseurl'];
        if (isset($config['value']['i1']) && is_array($config['value']['i1'])) {
            foreach ($config['value']['i1'] as $i => $settItm) {
                if (isset($settItm['a1']) && in_array($settItm['a1'], ['string', 'expression']) &&
                    str_contains($settItm['c1'], $baseUrl)) {
                    $imgCfg = $this->processExportedImage($zip, $settItm['c1']);
                    if (null !== $imgCfg) {
                        $config['value']['i1'][$i]['c1'] = $imgCfg;
                    }
                }
            }
        } elseif (isset($config['value']) && !isset($config['value']['i1']) && is_array($config['value'])) {
            foreach ($config['value'] as $i => $settItm) {
                if (isset($settItm['a1']) && in_array($settItm['a1'], ['string', 'expression']) &&
                    str_contains($settItm['c1'], $baseUrl)) {
                    $imgCfg = $this->processExportedImage($zip, $settItm['c1']);
                    if (null !== $imgCfg) {
                        $config['value'][$i]['c1'] = $imgCfg;
                    }
                }
            }
        }

        return $config;
    }
}
<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

class ImportExportHtmlAttributeSettingAttachmentConverter extends AbstractImportExportSettingAttachmentConverter
{
    const SETTING_NAME = 'htmlAttribute';

    public function convertOnImport(string $tempLocation, array $config): array
    {
        if (isset($config['value']['i1']) && is_array($config['value']['i1'])) {
            foreach ($config['value']['i1'] as $i => $settItm) {
                if (isset($settItm['b1']['attachedFile'])) {
                    $imgSrc = $this->processImportedImage($tempLocation, $settItm['b1']);
                    $config['value']['i1'][$i]['b1'] = $imgSrc;
                }
            }
        } elseif (isset($config['value']) && !isset($config['value']['i1']) && is_array($config['value'])) {
            foreach ($config['value'] as $i => $settItm) {
                if (isset($settItm['value']['attachedFile'])) {
                    $imgSrc = $this->processImportedImage($tempLocation, $settItm['value']);
                    $config['value'][$i]['value'] = $imgSrc;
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
                if (isset($settItm['b1']) && str_contains($settItm['b1'], $baseUrl)) {
                    $imgCfg = $this->processExportedImage($zip, $settItm['b1']);
                    if (null !== $imgCfg) {
                        $config['value']['i1'][$i]['b1'] = $imgCfg;
                    }
                }
            }
        } elseif (isset($config['value']) && !isset($config['value']['i1']) && is_array($config['value'])) {
            foreach ($config['value'] as $i => $settItm) {
                if (isset($settItm['value']) && str_contains($settItm['value'], $baseUrl)) {
                    $imgCfg = $this->processExportedImage($zip, $settItm['value']);
                    if (null !== $imgCfg) {
                        $config['value'][$i]['value'] = $imgCfg;
                    }
                }
            }
        }

        return $config;
    }
}
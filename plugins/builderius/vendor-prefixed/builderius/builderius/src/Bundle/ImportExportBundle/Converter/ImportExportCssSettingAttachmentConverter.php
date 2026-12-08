<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

class ImportExportCssSettingAttachmentConverter extends AbstractImportExportSettingAttachmentConverter
{
    const SETTING_NAME = 'css';

    public function convertOnImport(string $tempLocation, array $config): array
    {
        $pattern = '/url\((["\']?)({.*?"attachedFile".*?})\1\)/';
        $updatedCssCode = preg_replace_callback(
            $pattern,
            function($matches) use ($tempLocation) {
                $json_object = json_decode($matches[2], true);
                $imgSrc = $this->processImportedImage($tempLocation, $json_object);
                return 'url(\'' . $imgSrc . '\')';
            },
            $config['value']
        );
        $config['value'] = $updatedCssCode;

        return $config;
    }

    public function convertOnExport(\ZipArchive $zip, array $config): array
    {
        $baseUrl = wp_get_upload_dir()['baseurl'];
        $escapedBaseUrl = preg_quote($baseUrl, '/');
        $pattern = '/url\((["\']?)('. $escapedBaseUrl .'[^\s)]+)\1\)/';
        $updatedCssCode = preg_replace_callback(
            $pattern,
            function($matches) use ($zip) {
                $imgCfg = $this->processExportedImage($zip, $matches[2]);
                $json_string = json_encode($imgCfg);
                return 'url(\'' . $json_string . '\')';
            },
            $config['value']
        );
        $config['value'] = $updatedCssCode;

        return $config;
    }
}
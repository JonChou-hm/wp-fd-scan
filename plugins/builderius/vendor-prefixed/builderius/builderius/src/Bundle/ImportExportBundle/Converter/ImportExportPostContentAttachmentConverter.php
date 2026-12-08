<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

use ZipArchive;

class ImportExportPostContentAttachmentConverter extends AbstractImportExportSettingAttachmentConverter
{
    const SETTING_NAME = '__post_content';

    /**
     * Replace upload URLs in post_content with portable #BDRS_ATT#base64(json)# placeholders
     * and add the referenced image files to the ZIP archive.
     */
    public function convertContentOnExport(ZipArchive $zip, string $postContent): string
    {
        if (empty($postContent)) {
            return $postContent;
        }

        $baseUrl = wp_get_upload_dir()['baseurl'];
        $escapedBaseUrl = preg_quote($baseUrl, '/');
        $pattern = '/(' . $escapedBaseUrl . '\/[^\s"\'<>\)]+\.(?:jpg|jpeg|png|gif|webp|svg|bmp|ico|avif|tiff?))/i';

        return preg_replace_callback(
            $pattern,
            function ($matches) use ($zip) {
                $imgCfg = $this->processExportedImage($zip, $matches[1]);
                if ($imgCfg === null) {
                    return $matches[1];
                }
                $jsonString = json_encode($imgCfg);
                $encoded = base64_encode($jsonString);

                return '#BDRS_ATT#' . $encoded . '#';
            },
            $postContent
        );
    }

    /**
     * Replace #BDRS_ATT#base64(json)# placeholders in post_content with resolved local URLs.
     */
    public function convertContentOnImport(string $tempLocation, string $postContent): string
    {
        if (empty($postContent)) {
            return $postContent;
        }

        $pattern = '/#BDRS_ATT#([A-Za-z0-9+\/=]+)#/';

        return preg_replace_callback(
            $pattern,
            function ($matches) use ($tempLocation) {
                $jsonString = base64_decode($matches[1]);
                $imgCfg = json_decode($jsonString, true);
                if (!is_array($imgCfg)) {
                    return $matches[0];
                }
                $imgSrc = $this->processImportedImage($tempLocation, $imgCfg);

                return $imgSrc ?? $matches[0];
            },
            $postContent
        );
    }

    /**
     * Not used — this converter is not registered as a setting converter.
     */
    public function convertOnImport(string $tempLocation, array $config): array
    {
        return $config;
    }

    /**
     * Not used — this converter is not registered as a setting converter.
     */
    public function convertOnExport(ZipArchive $zip, array $config): array
    {
        return $config;
    }
}

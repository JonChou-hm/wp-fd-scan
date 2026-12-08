<?php

namespace Builderius\Bundle\ImportExportBundle\Converter;

use ZipArchive;

abstract class AbstractImportExportSettingAttachmentConverter implements ImportExportAttachmentConverterInterface
{
    const SETTING_NAME = null;

    public function getSettingName(): string
    {
        return static::SETTING_NAME;
    }

    protected function processImportedImage(string $tempLocation, array $config): ?string
    {
        global $wpdb;

        $sql = sprintf(
            "SELECT post_id, meta_value FROM %s WHERE meta_key = '_wp_attachment_metadata' AND meta_value LIKE '%%%s%%'",
            $wpdb->postmeta,
            $config['attachedFile']
        );

        $results = $wpdb->get_results($sql);

        if (empty($results)) {
            $sql = sprintf(
                "SELECT post_id, meta_value FROM %s WHERE meta_key = '_wp_attached_file' AND meta_value LIKE '%%%s%%'",
                $wpdb->postmeta,
                $config['attachedFile']
            );

            $results = $wpdb->get_results($sql);
        }
        if (empty($results)) {
            $tempImgPath = $tempLocation . 'files/' . $config['attachedFile'];
            if (!file_exists($tempImgPath)) {
                $tempImgPath = $tempLocation . 'images/' . $config['attachedFile'];
            }
            $fileArray = array(
                'name' => $config['attachedFile'],
                'tmp_name' => $tempImgPath
            );
            add_filter(
                'wp_handle_sideload_overrides',
                function (array $overrides){
                    $overrides['unique_filename_callback'] = function ($dir, $filename) {
                        return $filename;
                    };

                    return $overrides;
                },
                10,
                2
            );
            if (!function_exists('media_handle_sideload')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
            }
            $id = media_handle_sideload($fileArray);
        } else {
            $id = (int)reset($results)->post_id;
        }

        if ($id > 0) {
            $fullFileUrl = wp_get_attachment_url($id);
            if (($config['originalSize'] ?? false) === true) {
                return $fullFileUrl;
            } else {
                $meta = wp_get_attachment_metadata($id);
                // An image setting saved without a chosen size records no `size` at all,
                // and the export writes it out exactly as it found it. Reading it blind
                // aborted the whole import on "Undefined array key", which reached the user
                // as "the release file could not be read... created by a newer version" —
                // pointing at the archive when the archive was fine. No requested size means
                // the original, which is what originalSize === true already returns.
                $configSize = $config['size'] ?? null;
                if (!is_array($configSize) || !isset($configSize['width'], $configSize['height'])) {
                    return $fullFileUrl;
                }
                if (is_array($meta) && !empty($meta['sizes'])) {
                    foreach ($meta['sizes'] as $sizeName => $sizeData) {
                        if ($sizeData['width'] === $configSize['width'] && $sizeData['height'] === $configSize['height']) {
                            return wp_get_attachment_image_url( $id, $sizeName );
                        }
                    }
                }
                $sizeName = sprintf('%sx%s', $configSize['width'], $configSize['height']);
                add_image_size(
                    $sizeName,
                    $configSize['width'],
                    $configSize['height']
                );
                $fullFilePath = get_attached_file($id);
                if ($fullFilePath && file_exists($fullFilePath)) {
                    if (!function_exists('wp_create_image_subsizes')) {
                        require_once ABSPATH . 'wp-admin/includes/image.php';
                    }
                    wp_create_image_subsizes($fullFilePath, $id);
                }

                return wp_get_attachment_image_url( $id, $sizeName );
            }
        }

        return null;
    }

    protected function processExportedImage(ZipArchive $zip, string $url): ?array
    {
        $originalSize = false;
        $arr = explode('/', $url);
        $fileName = end($arr);
        $id = attachment_url_to_postid($url);
        if (0 !== $id) {
            $originalSize = true;
        } else {
            global $wpdb;

            $sql = sprintf(
                "SELECT post_id, meta_value FROM %s WHERE meta_key = '_wp_attachment_metadata' AND meta_value LIKE '%%%s%%'",
                $wpdb->postmeta,
                $fileName
            );

            $results = $wpdb->get_results($sql);
            if ($results) {
                $id = (int)reset($results)->post_id;
            }
        }
        if ($id > 0) {
            $fullFilePath = get_attached_file($id);
            $arr = explode('/', $fullFilePath);
            $oFileName = end($arr);
            if (is_file($fullFilePath)) {
                $imgCfg = [];
                $zip->addFromString('files/' . $oFileName, file_get_contents($fullFilePath));
                $imgCfg['attachedFile'] = $oFileName;
                if ($originalSize) {
                    $imgCfg['originalSize'] = true;
                } else {
                    $imgCfg['originalSize'] = false;
                    $meta = wp_get_attachment_metadata($id);
                    foreach ($meta['sizes'] as $sizeName => $sizeData) {
                        if ($sizeData['file'] === $fileName) {
                            $imgCfg['size'] = [
                                'name' => $sizeName,
                                'width' => $sizeData['width'],
                                'height' => $sizeData['height']
                            ];
                            break;
                        }
                    }
                }

                return $imgCfg;
            }
        }

        return null;
    }
}
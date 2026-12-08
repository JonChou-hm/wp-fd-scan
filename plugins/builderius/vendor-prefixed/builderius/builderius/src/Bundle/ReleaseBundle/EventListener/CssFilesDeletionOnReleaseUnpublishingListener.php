<?php

namespace Builderius\Bundle\ReleaseBundle\EventListener;

class CssFilesDeletionOnReleaseUnpublishingListener
{
    public function onReleaseUnpublish(): void
    {
        $uploadDir = wp_upload_dir();
        $builderiusCssPath = $uploadDir['basedir'] . '/builderius/assets/prod/css';

        if (is_dir($builderiusCssPath)) {
            $this->deleteFilesInDirectory($builderiusCssPath);
        }
    }

    private function deleteFilesInDirectory(string $dir): void
    {
        $files = glob($dir . '/*');

        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

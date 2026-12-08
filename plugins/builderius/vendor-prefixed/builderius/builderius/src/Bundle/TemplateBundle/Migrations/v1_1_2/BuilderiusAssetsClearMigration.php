<?php

namespace Builderius\Bundle\TemplateBundle\Migrations\v1_1_2;

use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;
use Builderius\Symfony\Component\Filesystem\Filesystem;

class BuilderiusAssetsClearMigration implements Migration
{
    const VERSION = '1.1.2';

    public function up(\wpdb $wpdb)
    {
        $uploadDir = wp_upload_dir();
        $builderiusAssetsPath = $uploadDir['basedir'] . '/builderius/assets';
        
        if (is_dir($builderiusAssetsPath)) {
            $filesystem = new Filesystem();
            try {
                $filesystem->remove($builderiusAssetsPath);
                error_log('Builderius Migration v1.1.2: Successfully cleared assets directory: ' . $builderiusAssetsPath);
            } catch (\Exception $e) {
                error_log('Builderius Migration v1.1.2: Failed to clear assets directory: ' . $e->getMessage());
            }
        }
    }
}
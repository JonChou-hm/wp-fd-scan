<?php

namespace Builderius\Bundle\StarterBundle\Migrations;

use Builderius\Bundle\StarterBundle\Registration\BulderiusStarterPostType;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Installation;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\OrderedMigrationInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareTrait;

class StartersInstaller implements Installation, ContainerAwareInterface, OrderedMigrationInterface
{
    use ContainerAwareTrait;

    /**
     * @inheritDoc
     */
    public function getOrder(): int
    {
        return 10;
    }

    /**
     * @inheritDoc
     */
    public function getMigrationVersion(): string
    {
        return 'v1_0_0_beta';
    }

    /**
     * @inheritDoc
     * @throws \Exception
     */
    public function up(\wpdb $wpdb): void
    {
        $zipFiles = glob(__DIR__ . '/starters/*.zip');

        foreach ($zipFiles as $zipFile) {
            $this->createStarterPost($zipFile);
        }
    }

    /**
     * @param $zipFile
     * @return false|int|\WP_Error
     */
    private function createStarterPost($zipFile): \WP_Error|bool|int
    {
        $fileName = basename($zipFile, '.zip');

        $query = new \WP_Query();
        $existingPost = null;
        $existingPosts = $query->query([
            'title' => $fileName,
            'post_type' => BulderiusStarterPostType::POST_TYPE,
            'posts_per_page' => 1,
        ]);
        if (!empty($existingPosts)) {
            $existingPost = $existingPosts[0];
        }
        $postData = [
            'post_title'  => $fileName,
            'post_status' => 'publish',
            'post_type'   => BulderiusStarterPostType::POST_TYPE,
            'post_content' => $zipFile
        ];
        if ($existingPost) {
            $postData['ID'] = $existingPost->ID;
            $postId = wp_update_post($postData);
        } else {
            $postId = wp_insert_post($postData);
        }

        if ($postId && !is_wp_error($postId)) {
            $thumbnailPath = $this->extractThumbnail($zipFile);
            if ($thumbnailPath) {
                $this->setFeaturedImage($thumbnailPath, $postId);
            }
            return $postId;
        }

        return false;
    }

    /**
     * @param $zipFile
     * @return false|string
     */
    public function extractThumbnail($zipFile): bool|string
    {
        $zip = new \ZipArchive;
        if ($zip->open($zipFile) === TRUE) {
            $thumbnailName = false;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $fileName = basename($stat['name']);

                if (preg_match('/^thumbnail\.(jpg|jpeg|png|gif|webp)$/i', $fileName)) {
                    $thumbnailName = $fileName;
                    break;
                }
            }

            if ($thumbnailName) {
                $thumbnailPath = sys_get_temp_dir() . '/' . $thumbnailName;
                copy("zip://{$zipFile}#{$thumbnailName}", $thumbnailPath);
                $zip->close();
                return $thumbnailPath;
            }

            $zip->close();
        }
        return false;
    }

    public function setFeaturedImage(string $thumbnailPath, int $postId): mixed
    {
        if (!function_exists('wp_handle_sideload')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }

        $file = array(
            'name'     => basename($thumbnailPath),
            'type'     => mime_content_type($thumbnailPath),
            'tmp_name' => $thumbnailPath,
            'error'    => UPLOAD_ERR_OK,
            'size'     => filesize($thumbnailPath),
        );
        $uploadedFile = wp_handle_sideload($file, array('test_form' => false));

        if (!isset($uploadedFile['error']) && isset($uploadedFile['file'])) {
            $fileType = wp_check_filetype(basename($uploadedFile['file']));

            $attachment = array(
                'guid'           => $uploadedFile['url'],
                'post_mime_type' => $fileType['type'],
                'post_title'     => sanitize_file_name($file['name']),
                'post_content'   => '',
                'post_status'    => 'inherit'
            );

            $attachId = wp_insert_attachment($attachment, $uploadedFile['file'], $postId);

            require_once(ABSPATH . 'wp-admin/includes/image.php');
            $attachData = wp_generate_attachment_metadata($attachId, $uploadedFile['file']);
            wp_update_attachment_metadata($attachId, $attachData);

            // Set the attachment as the featured image for the post
            set_post_thumbnail($postId, $attachId);

            return $attachId;
        }

        return false;
    }
}
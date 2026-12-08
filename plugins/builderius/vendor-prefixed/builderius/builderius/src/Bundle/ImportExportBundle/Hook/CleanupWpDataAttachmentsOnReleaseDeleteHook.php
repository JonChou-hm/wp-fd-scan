<?php

namespace Builderius\Bundle\ImportExportBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class CleanupWpDataAttachmentsOnReleaseDeleteHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $postId = $args[0];

        $wpDataJson = get_post_meta($postId, 'wp_data', true);
        if (empty($wpDataJson)) {
            return;
        }

        $wpData = json_decode($wpDataJson, true);
        if (!is_array($wpData) || empty($wpData['_file_attachments'])) {
            return;
        }

        foreach ($wpData['_file_attachments'] as $attachmentId) {
            if (is_numeric($attachmentId) && get_post($attachmentId)) {
                wp_delete_attachment((int)$attachmentId, true);
            }
        }
    }
}

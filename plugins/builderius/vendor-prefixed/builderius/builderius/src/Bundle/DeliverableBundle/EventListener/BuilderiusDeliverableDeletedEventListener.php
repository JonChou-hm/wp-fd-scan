<?php

namespace Builderius\Bundle\DeliverableBundle\EventListener;

use Builderius\Bundle\DeliverableBundle\Registration\BulderiusDeliverableSubModulePostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;

class BuilderiusDeliverableDeletedEventListener
{
    public function __construct(
        private \WP_Query $wpQuery
    ) {
    }

    /**
     * @throws \Exception
     */
    public function onDeliverableDeleted(PostContainingEvent $event): void
    {
        $subModulesPosts = $this->wpQuery->query([
            'post_type' => BulderiusDeliverableSubModulePostType::POST_TYPE,
            'post_parent' => $event->getPost()->ID,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'DESC'
        ]);
        /*
         * wp_delete_post() returns WP_Post|false|null and never a WP_Error, so
         * the old `instanceof \WP_Error` guard could never fire: a sub-module
         * that failed to delete was skipped in silence, and the stale row
         * outlived the deliverable that owned it. Orphaned sub-modules are not
         * inert — they are what makes a later publish look like it did nothing.
         *
         * Deliberately NOT throwing. This runs inside the delete cascade, so
         * aborting here would leave the remaining sub-modules undeleted as well
         * — trading one orphan for several. Best effort, and say so.
         */
        $failed = [];
        foreach ($subModulesPosts as $subModulePost) {
            if (!wp_delete_post($subModulePost->ID, true)) {
                $failed[] = $subModulePost->ID;
            }
        }
        if ($failed && defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'Builderius: %d deliverable sub-module(s) survived deletion of post %d: %s',
                count($failed),
                $event->getPost()->ID,
                implode(', ', $failed)
            ));
        }
    }
}
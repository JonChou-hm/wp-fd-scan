<?php

namespace Builderius\Bundle\VCSBundle\Manager;

use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;

/**
 * Collects branches whose entity is gone AND which no commit group still needs.
 *
 * Deleting an entity does not always destroy its VCS graph. When any of its
 * commits belongs to a commit group, DeleteBranchesAndCommitsOnBuilderius*
 * PostDeleteHook DETACHES the entity instead: its identity is stashed on every
 * referencing group and its branches survive orphaned, so checkoutCommitGroup
 * can recreate it. That part works, and those orphans must be left alone.
 *
 * What was missing is the other end. The groups that justified keeping them do
 * get dropped later — wholesale by an extraction (every `save_*` term is
 * deleted, since they describe the replaced site) and selectively by a checkout
 * (groups newer than the restored point) — and at that moment the branches stop
 * being restorable by anything. They become unreachable: no entity points at
 * them, no group references them, and the one thing that prunes commits
 * (OldCommitsDeletionEventListener) only ever runs when a NEW commit is added to
 * a branch, which an orphan never receives.
 *
 * So nothing collected them, and every extraction added another entity set's
 * worth. Measured on a development site: 492 orphaned branches carrying 1,351
 * commits, of which only 12 were still referenced by a group — 480 branches of
 * pure debris.
 *
 * Deliberately conservative. A branch is collected only when its parent row is
 * absent from wp_posts entirely: a TRASHED entity still has its row, so its
 * branches are never touched, and neither are any still carrying a `save_*`
 * tag. Removal goes through wp_delete_post(), so the existing
 * DeleteCommitsOnBuilderiusBranchPostDeleteHook takes each branch's commits
 * with it rather than this class growing a second copy of that logic.
 */
class BuilderiusOrphanedVCSGarbageCollector
{
    /** Branches per pass — keeps each query's result set small. */
    private const CHUNK = 200;

    /** Stops a pathological site from turning one request into an endless loop. */
    private const MAX_PASSES = 200;

    /**
     * @return int how many branches were collected
     */
    public function collect(): int
    {
        global $wpdb;

        $collected = 0;
        // Re-queried each pass rather than paged: every pass removes the rows it
        // just read, so an OFFSET would step over the ones that shuffled up.
        for ($pass = 0; $pass < self::MAX_PASSES; $pass++) {
            $branchIds = $this->findCollectableBranchIds($wpdb);
            if (empty($branchIds)) {
                break;
            }
            foreach ($branchIds as $branchId) {
                // force_delete, so it cannot sit in the trash: nothing can reach
                // an orphaned branch to empty it later.
                if (wp_delete_post($branchId, true)) {
                    $collected++;
                }
            }
        }

        // No cache flush. wp_delete_post() ends in clean_post_cache() for each
        // branch, which drops the post and its meta and bumps the `posts`
        // last_changed that keys WP_Query's result cache - so nothing in this
        // request can still see a collected branch. The wp_cache_flush() that
        // used to be here emptied the whole object cache, which on a site with
        // Redis or Memcached is every other plugin's data too.
        return $collected;
    }

    /**
     * Branches with no surviving owner and no commit still tagged into a group.
     *
     * @return int[]
     */
    private function findCollectableBranchIds(\wpdb $wpdb): array
    {
        $sql = $wpdb->prepare(
            "SELECT b.ID
               FROM {$wpdb->posts} b
              WHERE b.post_type = %s
                AND b.post_parent > 0
                AND NOT EXISTS (
                        SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = b.post_parent
                    )
                AND NOT EXISTS (
                        SELECT 1
                          FROM {$wpdb->posts} c
                          INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = c.ID
                          INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                          INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
                         WHERE c.post_parent = b.ID
                           AND c.post_type = %s
                           AND tt.taxonomy = %s
                           AND t.slug LIKE %s
                    )
              LIMIT %d",
            BuilderiusBranchPostType::POST_TYPE,
            BuilderiusCommitPostType::POST_TYPE,
            BuilderiusVCSTagTaxonomy::NAME,
            $wpdb->esc_like('save_') . '%',
            self::CHUNK
        );

        return array_map('intval', (array)$wpdb->get_col($sql));
    }
}

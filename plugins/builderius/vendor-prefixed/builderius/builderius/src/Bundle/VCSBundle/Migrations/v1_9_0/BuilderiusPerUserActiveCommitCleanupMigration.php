<?php

namespace Builderius\Bundle\VCSBundle\Migrations\v1_9_0;

use Builderius\Bundle\VCSBundle\Model\BuilderiusBranch;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

/**
 * Drops the per-user `active_commit` pointers, which nothing reads any more.
 *
 * Until BLDR-453 a branch resolved to the CURRENT USER'S entry in this meta —
 * `{"<userId>": "<commitName>"}` — and only fell back to the newest commit for a
 * user with no entry at all. A save wrote the saving user's entry and never
 * advanced anyone else's, so on a site with two editors each of them went on
 * resolving to their own older commit. Publishing builds its snapshot from that
 * value, so it replaced the other editor's already-live work with an older
 * commit, silently. Reported from production by a customer running two
 * administrators.
 *
 * The branch head is now the newest commit, for everyone, and BLDR-457 removed
 * the writes. Clearing the rows is therefore not needed for correctness — they
 * are already inert. It is done because data that is written by nothing and read
 * by nothing is a trap rather than clutter: the next person to add a per-user
 * feature would build on values that have been stale since the day they were
 * written, and anyone reading `active_commit` while diagnosing a support case
 * would be misled by it, which is precisely how the original report was traced.
 *
 * One writer survives on purpose: `updateBranch`'s `activeCommitName` input,
 * whose fate is BLDR-456. It is a no-op path that the builder does not call, so
 * a row it recreates affects nothing; this migration is not a guarantee that the
 * meta can never reappear, only that no site carries the old values forward.
 *
 * Deleting rows cannot be undone, so the count is logged the way the v1.4.6
 * orphan collection logs its own.
 *
 * Versioned v1.9.0 because that is the next release: the sites that need this are
 * on 1.8-rc4, which is lower, so it runs for them on upgrade.
 */
class BuilderiusPerUserActiveCommitCleanupMigration implements Migration
{
    public function up(\wpdb $wpdb)
    {
        /*
         * Scoped to branch posts by a join rather than deleting every row with this
         * key. The key is generic enough that another post type could come to use it,
         * and a migration that cannot be re-read later should not be the thing that
         * decides it did not.
         *
         * THE IDS ARE COLLECTED FIRST so the meta cache can be invalidated for each one
         * afterwards. A bulk DELETE goes behind WordPress's back: `get_post_meta()` reads
         * the `post_meta` cache group, which a raw query does not touch, so the deleted
         * pointers go on being served -- for the rest of this request always, and with a
         * persistent object cache (Redis, Memcached) across later requests too, until
         * something else happens to evict them. Found by the integration test rather than
         * by reasoning: the rows were gone and `get_post_meta()` still returned them.
         */
        $branchIds = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT pm.post_id FROM {$wpdb->postmeta} pm"
                . " INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id"
                . " WHERE pm.meta_key = %s AND p.post_type = %s",
                BuilderiusBranch::ACTIVE_COMMIT_NAME_FIELD,
                BuilderiusBranchPostType::POST_TYPE
            )
        );

        if (empty($branchIds)) {
            error_log(
                'Builderius Migration v1.9.0: no per-user active_commit pointers to clear'
            );

            return;
        }

        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE pm FROM {$wpdb->postmeta} pm"
                . " INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id"
                . " WHERE pm.meta_key = %s AND p.post_type = %s",
                BuilderiusBranch::ACTIVE_COMMIT_NAME_FIELD,
                BuilderiusBranchPostType::POST_TYPE
            )
        );

        foreach ($branchIds as $branchId) {
            wp_cache_delete((int)$branchId, 'post_meta');
        }

        error_log(
            sprintf(
                'Builderius Migration v1.9.0: cleared %d per-user active_commit pointer(s);'
                . ' every user now resolves a branch to its newest commit',
                (int)$deleted
            )
        );
    }
}

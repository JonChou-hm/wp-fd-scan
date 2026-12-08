<?php

namespace Builderius\Bundle\VCSBundle\Migrations\v1_3_6;

use Builderius\Bundle\VCSBundle\Manager\BuilderiusFullSnapshotCommitGroupManager;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareInterface;
use Builderius\Swoop\Bundle\KernelBundle\Container\ContainerAwareTrait;
use Builderius\Swoop\Bundle\MigrationBundle\Migration\Migration;

/**
 * Backfills ONE commit group for sites upgrading from before 1.3.6.
 *
 * Commit groups are `save_*` terms written at save time. Sites that last saved
 * under an earlier version therefore have commits but no groups at all, so the
 * Commits panel is empty and there is nothing to preview or restore until the
 * user saves once. This creates a single full-site snapshot referencing the
 * active commit of every live entity — the same shape a real save produces
 * (see BuilderiusRootMutationFieldCreateCommitGroupResolver's sweep), so
 * checkoutCommitGroup works against it.
 *
 * Only a baseline is possible: per-save grouping was never recorded before
 * 1.3.6, so historical saves cannot be reconstructed after the fact.
 */
class BuilderiusInitialCommitGroupMigration implements Migration, ContainerAwareInterface
{
    use ContainerAwareTrait;

    public function up(\wpdb $wpdb)
    {
        // A group only counts as real if it still references at least one commit
        // belonging to a live entity. Merely EXISTING is not enough: an extraction
        // interrupted midway can leave a group referencing entities that were
        // subsequently replaced, and such a group is worse than none — the Commits
        // panel offers it as a restore point that would delete every live entity.
        if ($this->hasUsableGroup($wpdb)) {
            return;
        }

        // Nothing usable, so anything left behind is debris from a previous
        // extraction. Drop it before writing the baseline, otherwise the panel
        // keeps offering the destructive restore alongside the good one.
        $purged = $this->purgeOrphanedGroups($wpdb);

        $timestamp = $this->newestCommitTimestamp($wpdb);
        if ($timestamp === null) {
            // No commits at all (fresh install) — the first save creates the first group.
            return;
        }

        /** @var BuilderiusFullSnapshotCommitGroupManager $groupManager */
        $groupManager = $this->container->get('builderius_vcs.manager.builderius_full_snapshot_commit_group');

        $tag = $groupManager->createGroup(
            __('Initial snapshot', 'builderius'),
            $timestamp
        );

        // Mark it as the BASELINE, exactly as the extraction-created initial group
        // is marked. Without this the resolver's date-window rule reports every
        // entity as "updated" forever, since the group's timestamp sits at or after
        // the commits it references. Nothing was changed *in* a baseline.
        if ($tag !== null) {
            $term = get_term_by('slug', $tag, BuilderiusVCSTagTaxonomy::NAME);
            if ($term && !is_wp_error($term)) {
                update_term_meta($term->term_id, '_builderius_initial_commit_group', '1');
            }
        }

        error_log(
            $tag === null
                ? sprintf(
                    'Builderius Migration v1.3.6: purged %d orphaned commit group(s), no live entity commits found so no initial group created',
                    $purged
                )
                : sprintf(
                    'Builderius Migration v1.3.6: purged %d orphaned commit group(s), created initial commit group %s',
                    $purged,
                    $tag
                )
        );
    }

    /**
     * Whether the site has a commit group that still describes the live site —
     * i.e. one referencing at least one commit whose entity has not been deleted
     * or replaced.
     */
    private function hasUsableGroup(\wpdb $wpdb): bool
    {
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                   FROM {$wpdb->terms} t
                   JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
                   JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
                   JOIN {$wpdb->posts} commit_post ON tr.object_id = commit_post.ID
                   JOIN {$wpdb->posts} branch_post ON commit_post.post_parent = branch_post.ID
                   JOIN {$wpdb->posts} owner_post ON branch_post.post_parent = owner_post.ID
                  WHERE tt.taxonomy = %s
                    AND t.slug LIKE %s
                    AND owner_post.post_status <> 'trash'",
                BuilderiusVCSTagTaxonomy::NAME,
                $wpdb->esc_like('save_') . '%'
            )
        );

        return (int)$count > 0;
    }

    /**
     * Deletes every save_* term (reached only when none of them reference a live
     * entity). Returns how many were removed.
     */
    private function purgeOrphanedGroups(\wpdb $wpdb): int
    {
        $termIds = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT t.term_id
                   FROM {$wpdb->terms} t
                   JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
                  WHERE tt.taxonomy = %s
                    AND t.slug LIKE %s",
                BuilderiusVCSTagTaxonomy::NAME,
                $wpdb->esc_like('save_') . '%'
            )
        );

        $purged = 0;
        foreach ($termIds as $termId) {
            $result = wp_delete_term((int)$termId, BuilderiusVCSTagTaxonomy::NAME);
            if ($result === true) {
                $purged++;
            }
        }

        return $purged;
    }

    /**
     * UTC seconds of the newest commit, so the backfilled group lands where the
     * work actually happened instead of at the upgrade moment. post_date_gmt is
     * the authoritative column here — the resolver reads the tag timestamp back
     * as UTC (gmdate + get_date_from_gmt).
     */
    private function newestCommitTimestamp(\wpdb $wpdb): ?int
    {
        $newest = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT MAX(post_date_gmt) FROM {$wpdb->posts} WHERE post_type = %s",
                BuilderiusCommitPostType::POST_TYPE
            )
        );

        if (empty($newest) || $newest === '0000-00-00 00:00:00') {
            return null;
        }

        $ts = strtotime($newest . ' UTC');

        return $ts !== false ? $ts : null;
    }
}

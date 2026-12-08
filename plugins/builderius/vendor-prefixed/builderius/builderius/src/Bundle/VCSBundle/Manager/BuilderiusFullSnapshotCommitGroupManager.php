<?php

namespace Builderius\Bundle\VCSBundle\Manager;

use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;

/**
 * Creates FULL SITE SNAPSHOT commit groups outside the regular Save flow: a
 * save_* tag term referencing the current commit of EVERY live entity's branch,
 * so the group is a complete restorable state (mirrors the sweep in
 * BuilderiusRootMutationFieldCreateCommitGroupResolver).
 */
class BuilderiusFullSnapshotCommitGroupManager
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusBranchFromPostFactory $branchFactory
    ) {
    }

    /**
     * Creates a group referencing the active commit of every live entity.
     * Returns the group tag, or null when there are no commits to reference.
     *
     * $timestamp overrides the moment the group is stamped with (UTC seconds).
     * The commitGroups resolver reads it straight back out of the tag, so a
     * backfilled group can be placed at the time the work actually happened
     * rather than at the moment the backfill ran. Defaults to now.
     */
    public function createGroup(string $description, ?int $timestamp = null, bool $reuseIdentical = false): ?string
    {
        $commitPostIds = [];
        $branchPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        foreach ($branchPosts as $branchPost) {
            $ownerPost = get_post($branchPost->post_parent);
            if (!$ownerPost || $ownerPost->post_status === 'trash') {
                continue;
            }
            $commitPostId = $this->resolveActiveCommitPostId($branchPost);
            if ($commitPostId) {
                $commitPostIds[] = $commitPostId;
            }
        }
        if (empty($commitPostIds)) {
            return null;
        }

        // Publishing repeatedly with nothing changed would otherwise mint a fresh
        // group each time, all describing the same state — the history fills with
        // entries the user cannot tell apart. Callers that mark a real event
        // ("Created X", "Deleted X") leave this off and always get their own group.
        if ($reuseIdentical) {
            $existing = $this->findGroupWithSameCommits(array_unique($commitPostIds));
            if ($existing !== null) {
                return $existing;
            }
        }

        $groupTag = 'save_' . ($timestamp ?? time()) . '_' . bin2hex(random_bytes(4));
        wp_insert_term($groupTag, BuilderiusVCSTagTaxonomy::NAME, [
            'description' => $description,
        ]);
        foreach (array_unique($commitPostIds) as $commitPostId) {
            wp_set_post_terms($commitPostId, [$groupTag], BuilderiusVCSTagTaxonomy::NAME, true);
        }

        return $groupTag;
    }

    /**
     * References one branch's current commit in an EXISTING group — used when
     * several entities are created within one request (e.g. a first template
     * creation also creating default components) and must share one snapshot.
     */
    public function addBranchCommitToGroup(int $branchPostId, string $groupTag): void
    {
        $branchPost = get_post($branchPostId);
        if (!$branchPost) {
            return;
        }
        $commitPostId = $this->resolveActiveCommitPostId($branchPost);
        if ($commitPostId) {
            wp_set_post_terms($commitPostId, [$groupTag], BuilderiusVCSTagTaxonomy::NAME, true);
        }
    }

    /**
     * The newest group, if it holds exactly this commit set. Mirrors the check in
     * BuilderiusRootMutationFieldCreateCommitGroupResolver so a save from the builder
     * and a publish from an agent converge on the same group instead of two.
     */
    private function findGroupWithSameCommits(array $commitPostIds): ?string
    {
        $terms = get_terms([
            'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
            'hide_empty' => false,
        ]);
        if (is_wp_error($terms) || empty($terms)) {
            return null;
        }
        $newestTag = null;
        $newestAt = -1;
        foreach ($terms as $term) {
            if (preg_match('/^save_(\d+)_/', $term->slug, $m) && (int)$m[1] > $newestAt) {
                $newestAt = (int)$m[1];
                $newestTag = $term->slug;
            }
        }
        if ($newestTag === null) {
            return null;
        }
        $posts = $this->wpQuery->query([
            'post_type' => BuilderiusCommitPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'fields' => 'ids',
            'tax_query' => [
                [
                    'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
                    'field' => 'slug',
                    'terms' => [$newestTag],
                    'operator' => 'IN',
                ]
            ]
        ]);
        $existing = array_map('intval', is_array($posts) ? $posts : []);
        sort($existing);
        $incoming = array_map('intval', $commitPostIds);
        sort($incoming);

        return $existing === $incoming ? $newestTag : null;
    }

    /**
     * Active commit of the branch; freshly created branches may not have the
     * active_commit_name meta yet, so fall back to the newest commit (the same
     * approach the deliverable-extraction initial group uses).
     */
    private function resolveActiveCommitPostId(\WP_Post $branchPost): ?int
    {
        $branch = $this->branchFactory->createBranch($branchPost);
        $activeCommit = $branch ? $branch->getActiveCommit() : null;
        if ($activeCommit && $activeCommit->getId()) {
            return (int)$activeCommit->getId();
        }
        $newestCommits = $this->wpQuery->query([
            'post_type' => BuilderiusCommitPostType::POST_TYPE,
            'post_parent' => $branchPost->ID,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'DESC',
        ]);

        return !empty($newestCommits) ? (int)reset($newestCommits)->ID : null;
    }
}

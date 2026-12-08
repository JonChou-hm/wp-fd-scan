<?php

namespace Builderius\Bundle\VCSBundle\GraphQL\Resolver;

use Builderius\Bundle\GraphQLBundle\Resolver\GraphQLFieldResolverInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranch;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\VCSBundle\Context\BuilderiusCheckoutContext;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusCommitGroupFromTermFactory;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwnerPostFactory;
use Builderius\Bundle\VCSBundle\Manager\BuilderiusOrphanedVCSGarbageCollector;
use Builderius\Bundle\VCSBundle\Model\BuilderiusDeletedOwnersAwareCommitGroupInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerUid;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchHeadCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Exception;
use WP_Query;

class BuilderiusRootMutationFieldCheckoutCommitGroupResolver implements GraphQLFieldResolverInterface
{
    public function __construct(
        private BuilderiusBranchFromPostFactory $branchFactory,
        private BuilderiusCommitFromPostFactory $commitFactory,
        private WP_Query $wpQuery,
        private BuilderiusRuntimeObjectCache $cache,
        private BuilderiusCommitGroupFromTermFactory $commitGroupFromTermFactory,
        private BuilderiusVCSOwnerPostFactory $ownerPostFactory,
        private BuilderiusOrphanedVCSGarbageCollector $orphanCollector,
        private EventDispatcher $eventDispatcher
    ) {
    }

    public function getTypeNames(): array
    {
        return ['BuilderiusRootMutation'];
    }

    public function getSortOrder(): int
    {
        return 10;
    }

    public function getFieldName(): string
    {
        return 'checkoutCommitGroup';
    }

    public function isApplicable(mixed $objectValue, array $args, $context, ResolveInfo $info): bool
    {
        return true;
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): array
    {
        $input = $args['input'];
        $tag = $input['tag'];
        $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;

        // While a checkout runs, entity deletions are FINAL (the timeline after
        // the restored point is discarded) — the delete-cascade hooks consult
        // this and destroy branches/commits unconditionally.
        BuilderiusCheckoutContext::activate();
        try {
            return $this->doResolve($tag, $currUserId);
        } finally {
            BuilderiusCheckoutContext::deactivate();
        }
    }

    /**
     * @throws Exception
     */
    private function doResolve(string $tag, int $currUserId): array
    {
        $commitGroup = $this->commitGroupFromTermFactory->createCommitGroup($tag);

        // Find all commits with this tag
        $commitPosts = $this->wpQuery->query([
            'post_type' => BuilderiusCommitPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'tax_query' => [
                [
                    'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
                    'field' => 'slug',
                    'terms' => [$tag],
                ],
            ],
        ]);

        if (empty($commitPosts)) {
            throw new Exception('No commits found with the provided tag.', 400);
        }

        $branches = [];
        $restoredEntities = [];
        $groupOwnerIds = [];

        foreach ($commitPosts as $commitPost) {
            $branchId = $commitPost->post_parent;
            $branchPost = get_post($branchId);
            if (!$branchPost) {
                continue;
            }

            // Owner entity handling: un-trash it if trashed; RECREATE it if it
            // was permanently deleted and this group stashes its identity.
            $ownerId = $branchPost->post_parent;
            $groupOwnerIds[] = (int)$ownerId;
            $ownerPost = get_post($ownerId);
            if ($ownerPost && $ownerPost->post_status === 'trash') {
                wp_untrash_post($ownerId);
                $ownerPost = get_post($ownerId); // Refresh after un-trash
                $restoredEntities[] = $ownerPost;
            } elseif (
                !$ownerPost
                && $commitGroup instanceof BuilderiusDeletedOwnersAwareCommitGroupInterface
                && ($deletedOwner = $commitGroup->getDeletedOwner((int)$ownerId))
            ) {
                // The stash is keyed by the owner's old POST ID, and an ID says
                // nothing about identity: it is gone the moment the entity is
                // recreated by any route. So "no post at that ID" does not mean
                // "the entity is not here" - it may be here under another ID,
                // and recreating it then produces a second copy of a template
                // that never went away. That is what duplicated templates after
                // a restore were: `posts` and `posts-2`, `404-not-found` and
                // `404-not-found-2`, one pair per shared name.
                $ownerPost = $this->findLivingOwnerPost($deletedOwner);
                if ($ownerPost) {
                    if ($ownerPost->post_status === 'trash') {
                        wp_untrash_post($ownerPost->ID);
                        $ownerPost = get_post($ownerPost->ID);
                        $restoredEntities[] = $ownerPost;
                    }
                    /*
                     * The branch is re-attached only when the entity has no
                     * branch of that name already. An owner with two `master`
                     * branches has no answer to "which commit am I on" -
                     * `active_branch` is a NAME - so a second one would be
                     * worse than the duplicate it was meant to avoid. Where it
                     * cannot be attached there is nothing to do for this commit
                     * at all: the entity's own branch carries its own commit in
                     * this group and is restored by its own pass, and the stray
                     * branch is left detached for the orphan collector below.
                     */
                    $groupOwnerIds[] = (int)$ownerPost->ID;
                    if ($this->hasBranchNamed((int)$ownerPost->ID, $branchPost->post_name)) {
                        continue;
                    }
                    wp_update_post([
                        'ID' => $branchId,
                        'post_parent' => $ownerPost->ID,
                    ]);
                    $branchPost = get_post($branchId);
                } else {
                    $ownerPost = $this->ownerPostFactory->createPost($deletedOwner);
                    // Re-attach the surviving branch (and thus the whole commit
                    // history) to the recreated entity post.
                    wp_update_post([
                        'ID' => $branchId,
                        'post_parent' => $ownerPost->ID,
                    ]);
                    $branchPost = get_post($branchId);
                    $restoredEntities[] = $ownerPost;
                    $groupOwnerIds[] = (int)$ownerPost->ID;
                }
            }

            /*
             * No per-user pointer is written (BLDR-457). The deletion of every newer
             * commit above is what makes the target the branch head, for every user --
             * see BLDR-453. Writing a pointer as well put the rolling-back user on the
             * target and left everyone else wherever they were.
             */

            // Delete user's branch head commit if exists
            $currUserHeadCommitsPosts = $this->wpQuery->query([
                'post_type' => BuilderiusBranchHeadCommitPostType::POST_TYPE,
                'post_parent' => $branchId,
                'name' => sprintf('branch_%d_user_%d', $branchId, $currUserId),
                'author' => $currUserId,
                'post_status' => get_post_stati(),
                'posts_per_page' => -1,
                'no_found_rows' => true,
                'orderby' => 'ID',
                'order' => 'DESC'
            ]);
            if (!empty($currUserHeadCommitsPosts)) {
                $branchHeadCommitPost = reset($currUserHeadCommitsPosts);
                wp_delete_post($branchHeadCommitPost->ID, true);
            }

            // Remove all commits on this branch that are newer than the target. This
            // is unconditional: the branch factory derives `active_commit_name` from
            // the NEWEST commit on the branch, so the target only becomes active once
            // everything after it is gone. Must run before createBranch() below.
            $allBranchCommits = $this->wpQuery->query([
                'post_type' => BuilderiusCommitPostType::POST_TYPE,
                'post_parent' => $branchId,
                'post_status' => get_post_stati(),
                'posts_per_page' => -1,
                'no_found_rows' => true,
                'orderby' => 'ID',
                'order' => 'DESC',
            ]);
            foreach ($allBranchCommits as $branchCommit) {
                // Commits with higher ID are newer
                if ($branchCommit->ID > $commitPost->ID) {
                    wp_delete_post($branchCommit->ID, true);
                }
            }

            // Builderius's own per-branch lists, which nothing else knows to
            // drop. The posts themselves need nothing: wp_delete_post() ran
            // clean_post_cache() for each commit above, which bumps the `posts`
            // last_changed that keys WP_Query's result cache.
            $this->cache->delete(sprintf('builderius_branch_%s_commits_posts', $branchId));
            $this->cache->delete(sprintf('builderius_branch_%s_commits', $branchId));

            $branches[] = $this->branchFactory->createBranch($branchPost);
        }

        // A commit group is a full site snapshot: entities that exist now but have
        // NO commit in the group were created after it — restoring removes them.
        // They are TRASHED (not hard-deleted): restoring a newer group whose
        // commits reference them un-trashes them again, so the operation is
        // symmetric with the "restoring will bring back this item" path. The
        // global settings set is infrastructure and is never removed.
        $deletedEntityIds = [];
        $allBranchPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        foreach ($allBranchPosts as $branchPost) {
            $ownerId = (int)$branchPost->post_parent;
            if (!$ownerId || in_array($ownerId, $groupOwnerIds, true)) {
                continue;
            }
            $ownerPost = get_post($ownerId);
            if (
                !$ownerPost
                || $ownerPost->post_type === BuilderiusGlobalSettingsSetPostType::POST_TYPE
            ) {
                continue;
            }
            // Non-removable global components are referenced by name from every
            // template — never delete them on restore.
            if (
                $ownerPost->post_type === BuilderiusComponentPostType::POST_TYPE
                && in_array(str_replace('-', '_', $ownerPost->post_name), ['site_header', 'site_footer'], true)
            ) {
                continue;
            }
            // FINAL deletion: the checkout context makes the delete-cascade hooks
            // destroy the entity's branches + commits unconditionally.
            wp_delete_post($ownerId, true);
            $deletedEntityIds[] = $ownerId;
        }
        // Restoring to a point in time discards the timeline after it: commit
        // groups NEWER than the restored one no longer describe a reachable state
        // (their new commits were deleted above), so drop their terms.
        $restoredTs = (int)(explode('_', $tag)[1] ?? 0);
        if ($restoredTs > 0) {
            $allTags = get_terms([
                'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
                'hide_empty' => false,
            ]);
            if (!is_wp_error($allTags)) {
                foreach ($allTags as $term) {
                    if (!str_starts_with($term->slug, 'save_')) {
                        continue;
                    }
                    $ts = (int)(explode('_', $term->slug)[1] ?? 0);
                    if ($ts > $restoredTs) {
                        wp_delete_term($term->term_id, BuilderiusVCSTagTaxonomy::NAME);
                    }
                }
            }
        }

        // Dropping those terms can stand entities down for good: one detached by
        // an earlier delete was being kept restorable ONLY by a group that has
        // just been discarded, so its branches are now unreachable. Collected
        // here, after the terms are gone, so the checkout leaves no debris.
        $this->orphanCollector->collect();

        /*
         * Rebuild the dev CSS and JS the front end serves.
         *
         * The generated stylesheets under `uploads/builderius/assets/dev/css`
         * are written by the listeners on `builderius_commit_created`, and a
         * checkout creates no commits — it moves each branch's active_commit
         * pointer and deletes the ones after it. So nothing regenerated them,
         * and the only other path that would is guarded by
         * `if (!file_exists($path))`, which never fires for a file that is
         * present but stale.
         *
         * The result was a restore that looked like it had failed: every
         * branch was correctly back on its old commit, and the site went on
         * serving the stylesheet from before the restore. Renaming a class,
         * saving, then restoring left the front end on the NEW class name with
         * no rule to match it — reported as "classes not renamed back".
         *
         * Both DEV events, because the same listeners answer for both kinds of
         * file and both were left behind: the CSS listeners live here and the
         * JS ones in PRO (`TemplateDevJsAssetsCreationListener`), each hung off
         * `builderius_commit_created` in exactly the same way. Dispatching an
         * event PRO is not installed to hear costs nothing.
         *
         * The PROD pair is deliberately not fired. Those files are built from
         * the published release, which a checkout does not touch — the live
         * site is meant to go on serving the release until someone publishes
         * again, and regenerating them here would quietly put unpublished work
         * in front of visitors.
         *
         * Dispatched after the branch pointers are set, so the listeners read
         * the restored active commit rather than the one being replaced.
         */
        $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_dev_css_assets');
        $this->eventDispatcher->dispatch(new ConfigContainingEvent([]), 'builderius_generate_dev_js_assets');

        $restoredEntityIds = array_map(fn($post) => $post->ID, $restoredEntities);

        return [
            'branches' => $branches,
            'restored_entity_ids' => implode(',', $restoredEntityIds),
            'deleted_entity_ids' => implode(',', $deletedEntityIds),
        ];
    }

    /**
     * The post that IS this stashed entity today, or null if it is really gone.
     *
     * Which question gets asked depends on what the stash recorded, and the two
     * are not a fallback chain:
     *
     *  - A stash with a UID is answered by the uid ALONE. A uid is written once,
     *    never derived from anything a user can edit, and carried into the
     *    stash; if nothing answers to it, the entity is genuinely gone and has
     *    to be recreated. Falling through to the name there would be strictly
     *    worse than the uid it already has.
     *  - A stash written before uids existed has no identity to compare, so the
     *    NAME is all there is. WordPress keeps post_name unique per post type,
     *    so it picks out at most one post, and since the rename fix the slug no
     *    longer follows the title - an entity keeps the one it was created with.
     *
     * The name can still be wrong: another entity may have been created later
     * under the same one. That failure keeps the user's own entity and skips a
     * recreate, which is the milder of the two - nothing is destroyed, and the
     * history the stash belongs to is still on its detached branch. A duplicate
     * is the failure that was actually reported.
     *
     * A candidate's OWN uid is deliberately not consulted on the name path.
     * Uids are assigned lazily, on first read, so a live entity acquires one as
     * soon as anything looks at it - and treating a mismatch there as "a
     * different entity" would mean a legacy stash matched today and stopped
     * matching tomorrow, for no reason the user could see. Measured on
     * release-sync: with that check in place, 10 of the 11 stashed owners
     * resolved and the eleventh asked to be recreated purely because a probe
     * had read its uid first.
     */
    private function findLivingOwnerPost(BuilderiusVCSOwnerInterface $owner): ?\WP_Post
    {
        $postType = $owner instanceof BuilderiusTemplateInterface
            ? BuilderiusTemplatePostType::POST_TYPE
            : BuilderiusComponentPostType::POST_TYPE;

        if ($owner->getUid() !== '') {
            return BuilderiusVCSOwnerUid::findPost($owner->getUid(), $postType);
        }

        $name = $owner->getName();
        if ($name === '') {
            return null;
        }
        $posts = $this->wpQuery->query([
            'post_type' => $postType,
            'name' => $name,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);

        return $posts ? reset($posts) : null;
    }

    private function hasBranchNamed(int $ownerId, string $branchName): bool
    {
        $branchPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchPostType::POST_TYPE,
            'post_parent' => $ownerId,
            'name' => $branchName,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);

        return !empty($branchPosts);
    }
}

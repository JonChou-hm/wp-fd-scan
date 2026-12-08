<?php

namespace Builderius\Bundle\VCSBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusVCSTagTaxonomy;

/**
 * A deliverable extraction (starter install / release apply) REPLACES the site:
 * existing entities are deleted beforehand and a fresh set is created. This
 * listener finalizes the replacement on the VCS level:
 *
 *  1. discards every pre-existing commit group — they describe the replaced
 *     site, keeping them would offer restore points that wipe the new content;
 *  2. creates ONE initial commit group referencing the newest commit of every
 *     freshly created entity, so the panel starts with a single restorable
 *     "initial" snapshot of the extracted site.
 *
 * "Freshly created" is the whole difficulty. This fires BEFORE the quarantine
 * is committed, so the entities being replaced are still rows in wp_posts -
 * parked on a `bldrsq_*` post type by BuilderiusExtractionQuarantine, but
 * present, and `get_post()` answers for them like any other post. Tagging by
 * "the owner post exists" therefore put the REPLACED site's commits into the
 * group as well, and the damage only showed up much later:
 *
 *   the quarantine's commit() then deletes those entities, and the
 *   delete-cascade stashes their identity on the NEWEST commit group - which is
 *   the one just created here. So a single group ended up saying both "these
 *   entities are what the site looks like" and "these entities were deleted",
 *   and restoring it recreated every replaced entity beside the one that had
 *   replaced it: two Posts, two 404s, two Site Headers. Reported as duplicated
 *   templates after a restore.
 *
 * So an owner counts only when it carries a REAL entity post type. That reads
 * as the rule it is - a commit group describes entities, and a parked row is
 * not one - and it needs to know nothing about the quarantine's naming.
 */
class BuilderiusInitialCommitGroupOnDeliverableExtractedListener
{
    /**
     * The post types a commit group may describe. Anything else parented to a
     * branch is not a live entity - today that means a quarantined one.
     */
    private const ENTITY_POST_TYPES = [
        BuilderiusTemplatePostType::POST_TYPE,
        BuilderiusComponentPostType::POST_TYPE,
        BuilderiusGlobalSettingsSetPostType::POST_TYPE,
    ];

    public function __construct(private \WP_Query $wpQuery)
    {
    }

    public function onDeliverableExtracted(PostContainingEvent $event): void
    {
        // 1. Drop all previous commit groups (their deleted-owner stashes die
        // with the terms; orphaned commits become prunable).
        $existingTags = get_terms([
            'taxonomy' => BuilderiusVCSTagTaxonomy::NAME,
            'hide_empty' => false,
        ]);
        if (!is_wp_error($existingTags)) {
            foreach ($existingTags as $term) {
                if (str_starts_with($term->slug, 'save_')) {
                    wp_delete_term($term->term_id, BuilderiusVCSTagTaxonomy::NAME);
                }
            }
        }

        // 2. Tag the newest commit of every live entity into one initial group.
        $groupTag = 'save_' . time() . '_' . bin2hex(random_bytes(4));
        $releasePost = $event->getPost();
        $description = $releasePost && $releasePost->post_title
            ? $releasePost->post_title
            : __('Initial version', 'builderius');

        $commitPostIds = [];
        $branchPosts = $this->wpQuery->query([
            'post_type' => BuilderiusBranchPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
        foreach ($branchPosts as $branchPost) {
            $ownerPost = get_post($branchPost->post_parent);
            if (
                !$ownerPost
                || $ownerPost->post_status === 'trash'
                || !in_array($ownerPost->post_type, self::ENTITY_POST_TYPES, true)
            ) {
                continue;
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
            if (!empty($newestCommits)) {
                $commitPostIds[] = reset($newestCommits)->ID;
            }
        }

        if (!empty($commitPostIds)) {
            $term = wp_insert_term($groupTag, BuilderiusVCSTagTaxonomy::NAME, [
                'description' => $description,
            ]);
            // Mark as the BASELINE group: its commits were created together with
            // it, so the resolver must not classify them as "updated" (nothing
            // was changed in the baseline — it defines the starting state).
            if (!is_wp_error($term) && isset($term['term_id'])) {
                update_term_meta((int)$term['term_id'], '_builderius_initial_commit_group', '1');
            }
            foreach ($commitPostIds as $commitPostId) {
                wp_set_post_terms($commitPostId, [$groupTag], BuilderiusVCSTagTaxonomy::NAME, true);
            }
        }
        // Nothing to flush. wp_insert_term() and wp_set_post_terms() both end in
        // clean_term_cache(), which bumps the `terms` last_changed, and
        // wp_set_object_terms() clears the object's own term cache.
    }
}

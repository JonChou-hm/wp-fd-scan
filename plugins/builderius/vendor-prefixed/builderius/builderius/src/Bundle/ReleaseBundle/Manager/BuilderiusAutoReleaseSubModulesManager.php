<?php

namespace Builderius\Bundle\ReleaseBundle\Manager;

use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModule;
use Builderius\Bundle\DeliverableBundle\Registration\BulderiusDeliverableSubModulePostType;
use Builderius\Bundle\ReleaseBundle\Registration\BuilderiusReleaseTagTaxonomy;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\DeliverableBundle\Event\BuilderiusDSMPostCreationEvent;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommitInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps the rolling "auto" release in step with the entities that actually exist.
 *
 * The auto release is not a snapshot — it is what autopublish maintains, so it is
 * meant to mirror the live entities. Everything else (a tagged 1.0.0, an imported
 * release) IS a snapshot and is never touched here.
 *
 * Two ways a sub-module used to be stranded there, both of which made autopublish
 * look broken, because a stranded copy still satisfies the same apply rule and can
 * therefore outrank the live one (DeliverableRegularTemplateSubModuleProvider sorts
 * by sort_order only, then takes the first):
 *
 *   - the entity was RENAMED. Replacement was keyed on the entity title, so after a
 *     rename nothing matched: the old sub-module survived and a second was added.
 *   - the entity was DELETED. Nothing removed its sub-module at all.
 *
 * Sub-modules now carry their owner's post id, which survives a rename, so both are
 * decidable. Rows written before that field existed are resolved by backfilling the
 * id from the live entities — see backfillOwnerEntityIds().
 */
class BuilderiusAutoReleaseSubModulesManager
{
    const AUTO_TAG = 'auto';

    /**
     * The global settings set is a singleton with no meaningful title (it is usually
     * empty), so it can never be identified the way titled entities can, and it is
     * not in competition with anything. It is never swept.
     */
    const UNSWEEPABLE_ENTITY_TYPES = ['global_settings_set'];

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusRuntimeObjectCache $cache,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function getAutoReleasePost(): ?\WP_Post
    {
        $posts = $this->wpQuery->query([
            'post_type' => BulderiusReleasePostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'tax_query' => [
                [
                    'taxonomy' => BuilderiusReleaseTagTaxonomy::NAME,
                    'field' => 'slug',
                    'terms' => [self::AUTO_TAG],
                    'operator' => 'IN'
                ]
            ]
        ]);

        return empty($posts) ? null : reset($posts);
    }

    /**
     * Drop every sub-module the auto release holds for one entity.
     *
     * Called when the entity is deleted, so the caller still has the post: match on
     * its id, and on the title it is being deleted UNDER for rows that predate the id.
     */
    public function removeSubModulesForOwner(int $ownerId, ?string $ownerTitle = null): int
    {
        $releasePost = $this->getAutoReleasePost();
        if (!$releasePost) {
            return 0;
        }
        $removed = 0;
        foreach ($this->getSubModulePosts($releasePost->ID) as $subModulePost) {
            $subModuleOwnerId = $this->readOwnerEntityId($subModulePost->ID);
            $matches = $subModuleOwnerId
                ? $subModuleOwnerId === $ownerId
                : ($ownerTitle !== null && $ownerTitle !== '' && $subModulePost->post_title === $ownerTitle);
            if ($matches) {
                wp_delete_post($subModulePost->ID, true);
                $removed++;
            }
        }
        if ($removed) {
            $this->forgetCachedSubModules($releasePost->ID);
        }

        return $removed;
    }

    /**
     * Give pre-existing sub-modules the owner id they were written without, by
     * matching them against the live entities the only way those rows can be matched:
     * on the title, exactly as replacement used to. A row that resolves is identified
     * from then on and survives every later rename.
     *
     * Purely additive — nothing is deleted here.
     */
    public function backfillOwnerEntityIds(\WP_Post $releasePost): int
    {
        $entitiesByTitle = null;
        $stamped = 0;
        foreach ($this->getSubModulePosts($releasePost->ID) as $subModulePost) {
            if ($this->readOwnerEntityId($subModulePost->ID)) {
                continue;
            }
            if ($subModulePost->post_title === '') {
                continue;
            }
            $entitiesByTitle = $entitiesByTitle ?? $this->getLiveEntityIdsByTitle();
            // Ambiguous titles identify nothing — leave those alone rather than guess.
            $candidates = $entitiesByTitle[$subModulePost->post_title] ?? [];
            if (count($candidates) !== 1) {
                continue;
            }
            update_post_meta(
                $subModulePost->ID,
                BuilderiusDeliverableSubModule::OWNER_ENTITY_ID_FIELD,
                reset($candidates)
            );
            $stamped++;
        }

        return $stamped;
    }

    /**
     * Drop sub-modules whose entity is gone.
     *
     * Runs on every autopublish so a site that already collected strays heals itself
     * without a migration. Call backfillOwnerEntityIds() first: a row is only removed
     * once it is certain it belongs to no live entity — either its recorded owner post
     * no longer exists, or backfill could not find any entity it could have come from.
     */
    public function removeOrphanedSubModules(\WP_Post $releasePost): int
    {
        $liveTitles = null;
        $removed = 0;
        foreach ($this->getSubModulePosts($releasePost->ID) as $subModulePost) {
            $excerpt = json_decode((string)$subModulePost->post_excerpt, true);
            $entityType = is_array($excerpt)
                ? ($excerpt[BuilderiusDeliverableSubModule::ENTITY_TYPE_FIELD] ?? '')
                : '';
            if (in_array($entityType, self::UNSWEEPABLE_ENTITY_TYPES, true)) {
                continue;
            }
            $ownerId = $this->readOwnerEntityId($subModulePost->ID);
            if ($ownerId) {
                $ownerPost = get_post($ownerId);
                $orphaned = !$ownerPost || $ownerPost->post_status === 'trash';
            } else {
                if ($subModulePost->post_title === '') {
                    continue;
                }
                $liveTitles = $liveTitles ?? $this->getLiveEntityIdsByTitle();
                $orphaned = !isset($liveTitles[$subModulePost->post_title]);
            }
            if ($orphaned) {
                wp_delete_post($subModulePost->ID, true);
                $removed++;
            }
        }
        if ($removed) {
            $this->forgetCachedSubModules($releasePost->ID);
        }

        return $removed;
    }

    /**
     * @return \WP_Post[]
     */
    private function getSubModulePosts(int $releaseId): array
    {
        return $this->wpQuery->query([
            'post_type' => BulderiusDeliverableSubModulePostType::POST_TYPE,
            'post_parent' => $releaseId,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);
    }

    private function readOwnerEntityId(int $subModuleId): ?int
    {
        $ownerId = (int)get_post_meta(
            $subModuleId,
            BuilderiusDeliverableSubModule::OWNER_ENTITY_ID_FIELD,
            true
        );

        return $ownerId ?: null;
    }

    /**
     * @return array<string, int[]> live entity ids grouped by title
     */
    private function getLiveEntityIdsByTitle(): array
    {
        $byTitle = [];
        $postTypes = [
            BuilderiusTemplatePostType::POST_TYPE,
            BuilderiusComponentPostType::POST_TYPE,
            BuilderiusGlobalSettingsSetPostType::POST_TYPE,
        ];
        foreach ($postTypes as $postType) {
            $posts = $this->wpQuery->query([
                'post_type' => $postType,
                'post_status' => array_values(array_diff(get_post_stati(), ['trash'])),
                'posts_per_page' => -1,
                'no_found_rows' => true,
            ]);
            foreach ($posts as $post) {
                if ($post->post_title === '') {
                    continue;
                }
                $byTitle[$post->post_title][] = (int)$post->ID;
            }
        }

        return $byTitle;
    }

    /**
     * The auto release, created empty if the site has none yet.
     *
     * Deliberately does NOT seed itself from an existing release the way the
     * per-commit autopublish path does: the only caller wipes and rewrites every
     * sub-module from a commit group, so anything copied in would be deleted a
     * moment later.
     */
    public function ensureAutoReleasePost(): \WP_Post
    {
        $releasePost = $this->getAutoReleasePost();
        if ($releasePost) {
            return $releasePost;
        }
        $newest = $this->wpQuery->query([
            'post_type' => BulderiusReleasePostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'orderby' => 'ID',
            'order' => 'DESC',
        ]);
        $title = !empty($newest) ? reset($newest)->post_title : '1.0';

        $preparedPost = new \stdClass;
        $preparedPost->post_type = BulderiusReleasePostType::POST_TYPE;
        $preparedPost->post_title = $title;
        $preparedPost->post_excerpt = '';
        $preparedPost->post_status = 'draft';
        $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time('mysql');
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);
        if (is_wp_error($postId)) {
            throw new \Exception($postId->get_error_message(), 500);
        }
        wp_set_object_terms($postId, [self::AUTO_TAG], BuilderiusReleaseTagTaxonomy::NAME);

        return get_post($postId);
    }

    public function deleteAllSubModules(\WP_Post $releasePost): int
    {
        $removed = 0;
        foreach ($this->getSubModulePosts($releasePost->ID) as $subModulePost) {
            wp_delete_post($subModulePost->ID, true);
            $removed++;
        }
        if ($removed) {
            $this->forgetCachedSubModules($releasePost->ID);
        }

        return $removed;
    }

    /**
     * Write one commit into the release as a sub-module.
     *
     * The commit's own post_content is the compiled deliverable; the config is kept
     * alongside it so a release can be extracted back into entities later.
     */
    public function writeSubModuleForCommit(\WP_Post $releasePost, BuilderiusCommitInterface $commit): bool
    {
        $commitOwner = $commit->getBranch()->getOwner();
        if (!$commitOwner) {
            return false;
        }
        $commitPost = get_post($commit->getId());
        if (!$commitPost) {
            return false;
        }
        $event = new BuilderiusDSMPostCreationEvent($commitOwner, 'autogenerated');
        $this->eventDispatcher->dispatch($event, 'builderius_dsm_post_creation');

        $preparedPost = new \stdClass;
        $preparedPost->post_type = BulderiusDeliverableSubModulePostType::POST_TYPE;
        $preparedPost->post_title = $event->getTitle();
        $preparedPost->post_name = $commitOwner->getName();
        $preparedPost->post_excerpt = json_encode([
            BuilderiusDeliverableSubModule::TYPE_FIELD => $event->getType(),
            BuilderiusDeliverableSubModule::TECHNOLOGY_FIELD => $commitOwner->getTechnology(),
            BuilderiusDeliverableSubModule::ENTITY_TYPE_FIELD => $event->getEntityType(),
        ]);
        $preparedPost->post_parent = $releasePost->ID;
        $preparedPost->post_author = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time('mysql');
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);
        if (is_wp_error($postId)) {
            throw new \Exception($postId->get_error_message(), 500);
        }
        $post = get_post($postId);
        $post->post_content = $commitPost->post_content;
        remove_all_filters('content_save_pre');
        wp_update_post($post);

        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::CONTENT_CONFIG_FIELD,
            wp_slash(json_encode($commit->getContentConfig(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
        );
        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::ATTRIBUTES_FIELD,
            wp_slash(json_encode($event->getAttributes(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
        );
        update_post_meta(
            $postId,
            BuilderiusDeliverableSubModule::OWNER_ENTITY_ID_FIELD,
            $commitOwner->getId()
        );

        return true;
    }

    /**
     * Make this the branch's published commit — exactly one per branch carries the
     * flag, so the builder can tell whether the branch has anything left to publish.
     */
    public function markCommitAutopublished(BuilderiusCommitInterface $commit): void
    {
        $commitPost = get_post($commit->getId());
        if (!$commitPost) {
            return;
        }
        $siblings = $this->wpQuery->query([
            'post_type' => BuilderiusCommitPostType::POST_TYPE,
            'post_parent' => $commitPost->post_parent,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'meta_query' => [
                [
                    'key' => BuilderiusCommit::AUTOPUBLISHED_FIELD,
                    'compare' => '=',
                    'value' => '1',
                ]
            ]
        ]);
        foreach ($siblings as $sibling) {
            if ((int)$sibling->ID !== (int)$commit->getId()) {
                update_post_meta($sibling->ID, BuilderiusCommit::AUTOPUBLISHED_FIELD, false);
            }
        }
        update_post_meta($commit->getId(), BuilderiusCommit::AUTOPUBLISHED_FIELD, true);
        // No flush: WordPress hooks wp_cache_set_posts_last_changed() to
        // added_post_meta, updated_post_meta and deleted_post_meta itself, so the
        // meta_query above sees these writes on its next run.
    }

    /**
     * Builderius's own cached sub-module lists for a release.
     *
     * Only those. This used to call wp_cache_flush() first, which empties the
     * entire object cache - on a site with Redis or Memcached, every other
     * plugin's data with it - to invalidate posts and meta that core had already
     * invalidated through clean_post_cache() and the post-meta filters.
     */
    private function forgetCachedSubModules(int $releaseId): void
    {
        $this->cache->delete(sprintf('builderius_release_%s_sub_modules', $releaseId));
        $this->cache->delete(sprintf('builderius_release_%s_sub_modules_posts', $releaseId));
    }
}

<?php

namespace Builderius\Bundle\VCSBundle\Factory;

use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponent;
use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerUid;

/**
 * The mirror of the *FromPost factories: persists a VCS owner model as a fresh
 * entity post (post + taxonomy terms + metas). Used by checkout to recreate
 * permanently deleted entities from a commit group's stash.
 *
 * Deliberately dispatches NO creation events: the owner's branch posts survived
 * the deletion and are re-attached by the caller — the usual branch-creation
 * listeners must not run.
 *
 * @throws \Exception
 */
class BuilderiusVCSOwnerPostFactory
{
    public function createPost(\Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface $owner): \WP_Post
    {
        if ($owner instanceof BuilderiusTemplateInterface) {
            $post = $this->createTemplatePost($owner);
            // The recreated post is a new row, but it is the SAME entity, and it
            // has to answer to the identity the record remembers - otherwise the
            // next restore cannot recognise it either.
            BuilderiusVCSOwnerUid::assign($post->ID, $owner->getUid());

            return $post;
        }
        if ($owner instanceof BuilderiusComponentInterface) {
            $post = $this->createComponentPost($owner);
            BuilderiusVCSOwnerUid::assign($post->ID, $owner->getUid());

            return $post;
        }

        throw new \Exception('Unsupported VCS owner type for post creation.', 400);
    }

    private function createTemplatePost(BuilderiusTemplateInterface $owner): \WP_Post
    {
        $postId = $this->insertPost(BuilderiusTemplatePostType::POST_TYPE, $owner->getName(), $owner->getTitle(), $owner->isEnabled(), $owner->getAuthor()->ID ?? 0);

        if ($owner->getSortOrder()) {
            update_post_meta($postId, BuilderiusTemplate::SORT_ORDER_FIELD, $owner->getSortOrder());
        }
        $applyRulesConfig = $owner->getApplyRulesConfig();
        if (!empty($applyRulesConfig)) {
            update_post_meta(
                $postId,
                BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD,
                wp_slash(json_encode($applyRulesConfig, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE))
            );
        }
        if ($owner->getType() === 'hook') {
            update_post_meta($postId, BuilderiusTemplate::HOOK_FIELD, $owner->getHook());
            update_post_meta($postId, BuilderiusTemplate::HOOK_TYPE_FIELD, $owner->getHookType());
            update_post_meta($postId, BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD, $owner->getHookAcceptedArgs());
            update_post_meta(
                $postId,
                BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD,
                $owner->isClearExistingHooks() ? 'true' : 'false'
            );
        }

        if ($owner->getType()) {
            wp_set_object_terms($postId, [$owner->getType()], BuilderiusTemplateTypeTaxonomy::NAME);
        }
        if ($owner->getTechnology()) {
            wp_set_object_terms($postId, [$owner->getTechnology()], BuilderiusTemplateTechnologyTaxonomy::NAME);
        }

        return get_post($postId);
    }

    private function createComponentPost(BuilderiusComponentInterface $owner): \WP_Post
    {
        $postId = $this->insertPost(BuilderiusComponentPostType::POST_TYPE, $owner->getName(), $owner->getTitle(), true, $owner->getAuthor()->ID ?? 0);

        if ($owner->getTechnology()) {
            wp_set_object_terms($postId, [$owner->getTechnology()], BuilderiusTemplateTechnologyTaxonomy::NAME);
        }
        // its categories and description as they were when it was deleted (none kept: its default)
        if ($owner instanceof BuilderiusComponent) {
            ComponentCategoryHelper::setCategories(
                $postId,
                ComponentCategoryHelper::entries(
                    (array)$owner->get(BuilderiusComponent::CATEGORY_NAMES_FIELD, []),
                    (array)$owner->get(ComponentCategoryHelper::LABELS_ATTRIBUTE, [])
                ),
                $owner->getName()
            );
            $description = $owner->getDescription();
            if ('' !== $description) {
                wp_update_post(['ID' => $postId, 'post_excerpt' => $description]);
            }
        }

        return get_post($postId);
    }

    private function insertPost(string $postType, string $name, string $title, bool $enabled, int $authorId): int
    {
        $preparedPost = new \stdClass();
        $preparedPost->post_type = $postType;
        $preparedPost->post_name = $name;
        $preparedPost->post_title = $title;
        $preparedPost->post_status = $enabled ? 'publish' : 'draft';
        $preparedPost->post_author = $authorId ?: apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
        $preparedPost->post_date = current_time('mysql');
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);
        if (is_wp_error($postId)) {
            throw new \Exception($postId->get_error_message(), 500);
        }

        return $postId;
    }
}

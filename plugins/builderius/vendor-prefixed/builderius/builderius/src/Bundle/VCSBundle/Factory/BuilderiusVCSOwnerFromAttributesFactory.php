<?php

namespace Builderius\Bundle\VCSBundle\Factory;

use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponent;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Converter\BuilderiusVCSOwnerToAttributesConverter;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

/**
 * Rehydrates a VCS owner model from the attributes array stashed on a commit
 * group when the owner's post was permanently deleted. The produced model
 * carries identity only — branches and default config are intentionally empty
 * (the surviving branch posts are re-attached on recreation).
 */
class BuilderiusVCSOwnerFromAttributesFactory
{
    public function createOwner(array $attributes): ?BuilderiusVCSOwnerInterface
    {
        $postType = $attributes[BuilderiusVCSOwnerToAttributesConverter::POST_TYPE_KEY] ?? null;
        $author = get_user_by('ID', (int)($attributes[BuilderiusVCSOwnerToAttributesConverter::AUTHOR_ID_KEY] ?? 0));
        if (!$author) {
            $author = apply_filters('builderius_get_current_user', wp_get_current_user());
        }

        $common = [
            AbstractBuilderiusVCSOwner::ID_FIELD => (int)($attributes[AbstractBuilderiusVCSOwner::ID_FIELD] ?? 0),
            // Absent from stashes written before uids existed, and '' is the
            // right answer there: the entity has no recorded identity, so the
            // caller has to fall back on something else.
            AbstractBuilderiusVCSOwner::UID_FIELD => (string)($attributes[AbstractBuilderiusVCSOwner::UID_FIELD] ?? ''),
            AbstractBuilderiusVCSOwner::NAME_FIELD => $attributes[AbstractBuilderiusVCSOwner::NAME_FIELD] ?? '',
            AbstractBuilderiusVCSOwner::TITLE_FIELD => $attributes[AbstractBuilderiusVCSOwner::TITLE_FIELD] ?? '',
            AbstractBuilderiusVCSOwner::ENTITY_TYPE_FIELD => $attributes[AbstractBuilderiusVCSOwner::ENTITY_TYPE_FIELD] ?? '',
            AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD => $attributes[AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD] ?? '',
            AbstractBuilderiusVCSOwner::CREATED_AT_FIELD => $attributes[AbstractBuilderiusVCSOwner::CREATED_AT_FIELD] ?? current_time('mysql'),
            AbstractBuilderiusVCSOwner::AUTHOR_FIELD => $author,
            AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD => 'master',
            AbstractBuilderiusVCSOwner::BRANCHES_FIELD => [],
            AbstractBuilderiusVCSOwner::DEFAULT_CONTENT_CONFIG_FIELD => [],
        ];

        if ($postType === BuilderiusTemplatePostType::POST_TYPE) {
            return new BuilderiusTemplate($common + [
                BuilderiusTemplate::TYPE_FIELD => $attributes[BuilderiusTemplate::TYPE_FIELD] ?? 'regular',
                BuilderiusTemplate::ENABLED_FIELD => (bool)($attributes[BuilderiusTemplate::ENABLED_FIELD] ?? true),
                BuilderiusTemplate::SORT_ORDER_FIELD => (int)($attributes[BuilderiusTemplate::SORT_ORDER_FIELD] ?? 0),
                BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD => $attributes[BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD] ?? [],
                BuilderiusTemplate::HOOK_FIELD => $attributes[BuilderiusTemplate::HOOK_FIELD] ?? null,
                BuilderiusTemplate::HOOK_TYPE_FIELD => $attributes[BuilderiusTemplate::HOOK_TYPE_FIELD] ?? null,
                BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD => $attributes[BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD] ?? null,
                BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD => (bool)($attributes[BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD] ?? false),
            ]);
        }

        if ($postType === BuilderiusComponentPostType::POST_TYPE) {
            return new BuilderiusComponent($common + [
                BuilderiusComponent::REMOVABLE_FIELD => !in_array(
                    $common[AbstractBuilderiusVCSOwner::NAME_FIELD],
                    ['site_header', 'site_footer'],
                    true
                ),
                BuilderiusComponent::CATEGORY_NAMES_FIELD => (array)($attributes[BuilderiusComponent::CATEGORY_NAMES_FIELD] ?? []),
                \Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper::LABELS_ATTRIBUTE => (array)($attributes[\Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper::LABELS_ATTRIBUTE] ?? []),
                BuilderiusComponent::DESCRIPTION_FIELD => (string)($attributes[BuilderiusComponent::DESCRIPTION_FIELD] ?? ''),
            ]);
        }

        return null;
    }
}

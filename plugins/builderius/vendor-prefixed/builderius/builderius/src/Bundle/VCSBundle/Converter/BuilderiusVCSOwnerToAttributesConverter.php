<?php

namespace Builderius\Bundle\VCSBundle\Converter;

use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponent;
use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

/**
 * Serializes a VCS owner into a plain, storable attributes array — the exact
 * identity needed to recreate the entity post later. Lazy/derived fields
 * (branches, default config, builder link) are deliberately excluded.
 */
class BuilderiusVCSOwnerToAttributesConverter
{
    const POST_TYPE_KEY = 'post_type';
    const AUTHOR_ID_KEY = 'author_id';
    const DELETED_AT_KEY = 'deleted_at';

    public function convert(BuilderiusVCSOwnerInterface $owner): array
    {
        $attributes = [
            AbstractBuilderiusVCSOwner::ID_FIELD => $owner->getId(),
            AbstractBuilderiusVCSOwner::UID_FIELD => $owner->getUid(),
            AbstractBuilderiusVCSOwner::NAME_FIELD => $owner->getName(),
            AbstractBuilderiusVCSOwner::TITLE_FIELD => $owner->getTitle(),
            AbstractBuilderiusVCSOwner::ENTITY_TYPE_FIELD => $owner->getEntityType(),
            AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD => $owner->getTechnology(),
            AbstractBuilderiusVCSOwner::CREATED_AT_FIELD => $owner->getCreatedAt(),
            // an author whose user was deleted reads as false: 0, as createOwner() handles it
            self::AUTHOR_ID_KEY => self::authorId($owner),
            self::DELETED_AT_KEY => current_time('mysql'),
        ];

        if ($owner instanceof BuilderiusTemplateInterface) {
            $attributes[self::POST_TYPE_KEY] = BuilderiusTemplatePostType::POST_TYPE;
            $attributes[BuilderiusTemplate::TYPE_FIELD] = $owner->getType();
            $attributes[BuilderiusTemplate::ENABLED_FIELD] = $owner->isEnabled();
            $attributes[BuilderiusTemplate::SORT_ORDER_FIELD] = (int)$owner->getSortOrder();
            $attributes[BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD] = $owner->getApplyRulesConfig();
            if ($owner->getType() === 'hook') {
                $attributes[BuilderiusTemplate::HOOK_FIELD] = $owner->getHook();
                $attributes[BuilderiusTemplate::HOOK_TYPE_FIELD] = $owner->getHookType();
                $attributes[BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD] = $owner->getHookAcceptedArgs();
                $attributes[BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD] = $owner->isClearExistingHooks();
            }
        } elseif ($owner instanceof BuilderiusComponentInterface) {
            $attributes[self::POST_TYPE_KEY] = BuilderiusComponentPostType::POST_TYPE;
            // its categories and description come back with it when History restores it
            if ($owner->getId()) {
                $attributes[BuilderiusComponent::CATEGORY_NAMES_FIELD] = ComponentCategoryHelper::getCategoryNames((int)$owner->getId());
                $attributes[ComponentCategoryHelper::LABELS_ATTRIBUTE] = ComponentCategoryHelper::getCategoryLabels((int)$owner->getId());
                $attributes[BuilderiusComponent::DESCRIPTION_FIELD] = (string)get_post_field('post_excerpt', (int)$owner->getId());
            }
        }

        return $attributes;
    }

    private static function authorId(BuilderiusVCSOwnerInterface $owner): int
    {
        try {
            $author = $owner->getAuthor();
        } catch (\TypeError $e) {
            return 0;
        }

        return $author instanceof \WP_User ? (int)$author->ID : 0;
    }
}

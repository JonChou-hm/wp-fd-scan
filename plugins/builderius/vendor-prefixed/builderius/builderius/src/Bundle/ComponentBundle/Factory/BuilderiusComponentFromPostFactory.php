<?php

namespace Builderius\Bundle\ComponentBundle\Factory;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponent;
use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerUid;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;

class BuilderiusComponentFromPostFactory
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusBranchFromPostFactory $branchFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function createComponent(\WP_Post $post): ?BuilderiusComponentInterface
    {
        $technologyTerms = get_the_terms($post->ID, BuilderiusTemplateTechnologyTaxonomy::NAME);
        $technologyTerm = !empty($technologyTerms) ? reset($technologyTerms)->slug : null;

        $componentName = ComponentNameHelper::sanitizeComponentName($post->post_name);
        $isRemovable = !in_array($componentName, ['site_header', 'site_footer']);

        return new BuilderiusComponent([
            AbstractBuilderiusVCSOwner::ID_FIELD => $post->ID,
            AbstractBuilderiusVCSOwner::UID_FIELD => BuilderiusVCSOwnerUid::forPost($post->ID),
            AbstractBuilderiusVCSOwner::NAME_FIELD => $componentName,
            AbstractBuilderiusVCSOwner::TITLE_FIELD => $post->post_title,
            AbstractBuilderiusVCSOwner::ENTITY_TYPE_FIELD => 'component',
            AbstractBuilderiusVCSOwner::AUTHOR_FIELD => get_user_by('ID', $post->post_author),
            AbstractBuilderiusVCSOwner::CREATED_AT_FIELD => $post->post_date,
            AbstractBuilderiusVCSOwner::UPDATED_AT_FIELD => $post->post_modified,
            AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD => function () use ($post) {
                $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
                $activeBranchNameString = get_post_meta($post->ID, AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD, true);
                $activeBranchName = 'master';
                $activeBranchNameJson = json_decode($activeBranchNameString, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    if (isset($activeBranchNameJson[$currUserId])) {
                        $activeBranchName = $activeBranchNameJson[$currUserId];
                    }
                } elseif ($activeBranchNameString) {
                    $activeBranchName = $activeBranchNameString;
                }

                return $activeBranchName;
            },
            AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD => $technologyTerm,
            BuilderiusComponent::BUILDER_MODE_LINK_FIELD => self::generateBuilderModeLink($post),
            BuilderiusComponent::REMOVABLE_FIELD => $isRemovable,
            BuilderiusComponent::CATEGORIES_FIELD => fn() => ComponentCategoryHelper::getCategories($post->ID),
            BuilderiusComponent::DESCRIPTION_FIELD => fn() => (string)get_post_field('post_excerpt', $post->ID),
            AbstractBuilderiusVCSOwner::BRANCHES_FIELD => function () use ($post) {
                $branches = $this->cache->get(sprintf('builderius_component_%s_branches', $post->ID));
                if (false === $branches) {
                    $branches = [];
                    $branchesPosts = $this->cache->get(sprintf('builderius_component_%s_branches_posts', $post->ID));
                    if (false === $branchesPosts) {
                        $branchesPosts = $this->wpQuery->query([
                            'post_type' => BuilderiusBranchPostType::POST_TYPE,
                            'post_parent' => $post->ID,
                            'post_status' => get_post_stati(),
                            'posts_per_page' => -1,
                            'no_found_rows' => true,
                            'orderby' => 'ID',
                            'order' => 'DESC'
                        ]);
                        $this->cache->set(sprintf('builderius_components_%s_branches_posts', $post->ID), $branchesPosts);
                    }
                    /** @var BuilderiusBranchInterface[] $branches */
                    foreach ($branchesPosts as $branchPost) {
                        if (false === $this->cache->get(sprintf('builderius_branch_post_%s', $branchPost->ID))) {
                            $this->cache->set(sprintf('builderius_branch_post_%s', $branchPost->ID), $branchPost);
                        }
                        $branch = $this->branchFromPostFactory->createBranch($branchPost);
                        $this->cache->set(sprintf('builderius_branch_%s', $branchPost->ID), $branch);
                        $branches[$branchPost->post_name] = $branch;
                    }
                    $this->cache->set(sprintf('builderius_components_%s_branches', $post->ID), $branches);
                }

                return $branches;
            }
        ]);
    }

    public static function generateBuilderModeLink(\WP_Post $post): string
    {
        $permalink = get_permalink($post->ID);

        return strpos($permalink, '?') !== false ?
            sprintf('%s&builderius', $permalink) :
            sprintf('%s?builderius', $permalink);
    }
}

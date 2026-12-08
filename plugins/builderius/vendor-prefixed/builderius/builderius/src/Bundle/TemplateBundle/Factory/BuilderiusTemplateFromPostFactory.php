<?php

namespace Builderius\Bundle\TemplateBundle\Factory;

use Builderius\Bundle\SettingBundle\Provider\DefaultSettingsValuesProvider;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerUid;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusTemplateFromPostFactory
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusBranchFromPostFactory $branchFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache,
        private DefaultSettingsValuesProvider $defaultSettingsValuesProvider,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function createTemplate(\WP_Post $post): BuilderiusTemplateInterface
    {
        $typeTerms = get_the_terms($post->ID, BuilderiusTemplateTypeTaxonomy::NAME);
        $typeTerm = !empty($typeTerms) ? reset($typeTerms)->slug : null;
        $entityType = 'template';
        $technologyTerms = get_the_terms($post->ID, BuilderiusTemplateTechnologyTaxonomy::NAME);
        $technologyTerm = !empty($technologyTerms) ? reset($technologyTerms)->slug : null;
        $contentRenderHook = get_post_meta($post->ID, BuilderiusTemplate::HOOK_FIELD, true);
        $contentRenderHookType = get_post_meta($post->ID, BuilderiusTemplate::HOOK_TYPE_FIELD, true);
        $contentRenderHookAccArgs = get_post_meta($post->ID, BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD, true);
        $clearExistingHooks = get_post_meta($post->ID, BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD, true);

        return new BuilderiusTemplate([
            AbstractBuilderiusVCSOwner::ID_FIELD => $post->ID,
            AbstractBuilderiusVCSOwner::UID_FIELD => BuilderiusVCSOwnerUid::forPost($post->ID),
            AbstractBuilderiusVCSOwner::NAME_FIELD => $post->post_name,
            AbstractBuilderiusVCSOwner::TITLE_FIELD => $post->post_title,
            BuilderiusTemplate::ENABLED_FIELD => !($post->post_status === 'draft'),
            BuilderiusTemplate::HOOK_FIELD => $contentRenderHook ? : null,
            BuilderiusTemplate::HOOK_TYPE_FIELD => $contentRenderHookType ? : null,
            BuilderiusTemplate::HOOK_ACCEPTED_ARGS_FIELD => $contentRenderHookAccArgs ? : null,
            BuilderiusTemplate::CLEAR_EXISTING_HOOKS_FIELD => $clearExistingHooks === 'true' ,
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
            BuilderiusTemplate::SORT_ORDER_FIELD => get_post_meta($post->ID, BuilderiusTemplate::SORT_ORDER_FIELD, true),
            BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD =>
                json_decode(get_post_meta($post->ID, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD, true), true),
            BuilderiusTemplate::TYPE_FIELD => $typeTerm,
            AbstractBuilderiusVCSOwner::ENTITY_TYPE_FIELD => in_array($typeTerm, ['regular', 'hook']) ? $entityType : $typeTerm,
            AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD => $technologyTerm,
            BuilderiusTemplate::BUILDER_MODE_LINK_FIELD => self::generateBuilderModeLink($post),
            AbstractBuilderiusVCSOwner::DEFAULT_CONTENT_CONFIG_FIELD => function () use ($technologyTerm) {
                $config = [
                    'template' => [
                        'technology' => $technologyTerm,
                        'settings' => $this->defaultSettingsValuesProvider->getDefaultValues(
                            'template',
                            $technologyTerm
                        )
                    ]
                ];
                $event = new ConfigContainingEvent($config);
                $this->eventDispatcher->dispatch($event, 'builderius_template_default_not_committed_config_before_save');

                return $event->getConfig();
            },
            AbstractBuilderiusVCSOwner::BRANCHES_FIELD => function () use ($post) {
                $branches = $this->cache->get(sprintf('builderius_template_%s_branches', $post->ID));
                if (false === $branches || empty($branches)) {
                    $branches = [];
                    $branchesPosts = $this->cache->get(sprintf('builderius_template_%s_branches_posts', $post->ID));
                    if (false === $branchesPosts || empty($branchesPosts)) {
                        $branchesPosts = $this->wpQuery->query([
                            'post_type' => BuilderiusBranchPostType::POST_TYPE,
                            'post_parent' => $post->ID,
                            'post_status' => get_post_stati(),
                            'posts_per_page' => -1,
                            'no_found_rows' => true,
                            'orderby' => 'ID',
                            'order' => 'DESC'
                        ]);
                        $this->cache->set(sprintf('builderius_template_%s_branches_posts', $post->ID), $branchesPosts);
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
                    $this->cache->set(sprintf('builderius_template_%s_branches', $post->ID), $branches);
                }

                return $branches;
            }
        ]);
    }

    public static function generateBuilderModeLink(\WP_Post $post): string
    {
        $permalink = get_permalink($post->ID);

        return str_contains($permalink, '?') ?
            sprintf('%s&builderius', $permalink) :
            sprintf('%s?builderius', $permalink);
    }
}

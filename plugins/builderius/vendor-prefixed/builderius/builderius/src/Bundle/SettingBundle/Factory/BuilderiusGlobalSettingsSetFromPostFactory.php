<?php

namespace Builderius\Bundle\SettingBundle\Factory;

use Builderius\Bundle\SettingBundle\Model\BuilderiusGlobalSettingsSet;
use Builderius\Bundle\SettingBundle\Model\BuilderiusGlobalSettingsSetInterface;
use Builderius\Bundle\SettingBundle\Provider\DefaultSettingsValuesProvider;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\VCSBundle\Factory\BuilderiusBranchFromPostFactory;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\Bundle\VCSBundle\Model\BuilderiusBranchInterface;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class BuilderiusGlobalSettingsSetFromPostFactory
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusBranchFromPostFactory $branchFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache,
        private DefaultSettingsValuesProvider $defaultSettingsValuesProvider,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function createGlobalSettingsSet(\WP_Post $post): ?BuilderiusGlobalSettingsSetInterface
    {
        $typeTechArr = explode('_', $post->post_name);

        return new BuilderiusGlobalSettingsSet([
            AbstractBuilderiusVCSOwner::ID_FIELD => $post->ID,
            AbstractBuilderiusVCSOwner::NAME_FIELD => $post->post_name,
            AbstractBuilderiusVCSOwner::TITLE_FIELD => 'Global Settings',
            AbstractBuilderiusVCSOwner::ENTITY_TYPE_FIELD => 'global_settings_set',
            AbstractBuilderiusVCSOwner::AUTHOR_FIELD => get_user_by('ID', $post->post_author),
            AbstractBuilderiusVCSOwner::CREATED_AT_FIELD => $post->post_date,
            AbstractBuilderiusVCSOwner::UPDATED_AT_FIELD => $post->post_modified,
            AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD => function () use ($post) {
                $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
                $activeBranchNameString = get_post_meta(
                    $post->ID,
                    AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD,
                    true
                );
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
            AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD => isset($typeTechArr[1]) ? $typeTechArr[0] : $post->post_name,
            AbstractBuilderiusVCSOwner::DEFAULT_CONTENT_CONFIG_FIELD => function () use ($post) {
                $config = [
                    'template' => [
                        'technology' => isset($typeTechArr[1]) ? $typeTechArr[0] : $post->post_name,
                        'settings' => $this->defaultSettingsValuesProvider->getDefaultValues(
                            'global',
                            isset($typeTechArr[1]) ? $typeTechArr[0] : $post->post_name
                        )
                    ]
                ];
                $event = new ConfigContainingEvent($config);
                $this->eventDispatcher->dispatch(
                    $event,
                    'builderius_global_settings_set_default_not_committed_config_before_save'
                );

                return $event->getConfig();
            },
            AbstractBuilderiusVCSOwner::BRANCHES_FIELD => function () use ($post) {
                $branches = $this->cache->get(sprintf('builderius_global_settings_set_%s_branches', $post->ID));
                if (false === $branches) {
                    $branches = [];
                    $branchesPosts = $this->cache->get(
                        sprintf('builderius_global_settings_set_%s_branches_posts', $post->ID)
                    );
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
                        $this->cache->set(
                            sprintf('builderius_global_settings_set_%s_branches_posts', $post->ID),
                            $branchesPosts
                        );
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
                    $this->cache->set(sprintf('builderius_global_settings_set_%s_branches', $post->ID), $branches);
                }

                return $branches;
            }
        ]);
    }
}
<?php

namespace Builderius\Bundle\ReleaseBundle\Factory;

use Builderius\Bundle\DeliverableBundle\Factory\BuilderiusDeliverableSubModuleFromPostFactory;
use Builderius\Bundle\DeliverableBundle\Model\AbstractBuilderiusDeliverable;
use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableSubModuleInterface;
use Builderius\Bundle\DeliverableBundle\Registration\BulderiusDeliverableSubModulePostType;
use Builderius\Bundle\ReleaseBundle\Model\BuilderiusRelease;
use Builderius\Bundle\ReleaseBundle\Model\BuilderiusReleaseInterface;
use Builderius\Bundle\ReleaseBundle\Registration\BuilderiusReleaseTagTaxonomy;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class BuilderiusReleaseFromPostFactory
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusDeliverableSubModuleFromPostFactory $dsmFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function createRelease(\WP_Post $post): ?BuilderiusReleaseInterface
    {
        return new BuilderiusRelease([
            AbstractBuilderiusDeliverable::ID_FIELD => $post->ID,
            AbstractBuilderiusDeliverable::VERSION_FIELD => $post->post_title,
            AbstractBuilderiusDeliverable::TAGS_FIELD => array_map(
                function($term) {return $term->name;},
                wp_get_post_terms($post->ID, BuilderiusReleaseTagTaxonomy::NAME)
            ),
            AbstractBuilderiusDeliverable::DESCRIPTION_FIELD => $post->post_excerpt,
            AbstractBuilderiusDeliverable::STATUS_FIELD => $post->post_status === 'future' ? 'publish' : $post->post_status,
            AbstractBuilderiusDeliverable::AUTHOR_FIELD => get_user_by('ID', $post->post_author),
            AbstractBuilderiusDeliverable::CREATED_AT_FIELD => $post->post_date,
            AbstractBuilderiusDeliverable::SUB_MODULES_FIELD => function ($entityType, $type, $technology) use ($post) {
                $subModules = $this->cache->get(sprintf('builderius_release_%s_sub_modules', $post->ID));
                if (false === $subModules) {
                    $subModules = [];
                    $subModulesPosts = $this->cache->get(sprintf('builderius_release_%s_sub_modules_posts', $post->ID));
                    if (false === $subModulesPosts) {
                        $subModulesPosts = $this->wpQuery->query([
                            'post_type' => BulderiusDeliverableSubModulePostType::POST_TYPE,
                            'post_parent' => $post->ID,
                            'post_status' => ['draft'],//get_post_stati(),
                            'posts_per_page' => -1,
                            'no_found_rows' => true,
                            'orderby' => 'ID',
                            'order' => 'DESC'
                        ]);
                        $this->cache->set(sprintf('builderius_release_%s_sub_modules_posts', $post->ID), $subModulesPosts);
                    }
                    /** @var BuilderiusDeliverableSubModuleInterface[] $subModules */
                    foreach ($subModulesPosts as $subModulePost) {
                        if (false === $this->cache->get(sprintf('builderius_dsm_post_%s', $subModulePost->ID))) {
                            $this->cache->set(sprintf('builderius_dsm_post_%s', $subModulePost->ID), $subModulePost);
                        }
                        $subModule = $this->dsmFromPostFactory->createDeliverableSubModule($subModulePost);
                        $this->cache->set(sprintf('builderius_dsm_%s', $subModulePost->ID), $subModule);
                        $subModules[] = $subModule;
                    }
                    $this->cache->set(sprintf('builderius_release_%s_sub_modules', $post->ID), $subModules);
                }
                if ($entityType || $type || $technology) {
                    foreach ($subModules as $k => $subModule) {
                        if ($entityType && $entityType !== $subModule->getEntityType()) {
                            unset($subModules[$k]);
                        }
                        if ($type && $type !== $subModule->getType()) {
                            unset($subModules[$k]);
                        }
                        if ($technology && $technology !== $subModule->getTechnology()) {
                            unset($subModules[$k]);
                        }
                    }
                    sort($subModules);
                }

                return $subModules;
            }
        ]);
    }
}

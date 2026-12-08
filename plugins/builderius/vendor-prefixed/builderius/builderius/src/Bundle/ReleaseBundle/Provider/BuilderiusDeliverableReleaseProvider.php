<?php

namespace Builderius\Bundle\ReleaseBundle\Provider;

use Builderius\Bundle\DeliverableBundle\Model\BuilderiusDeliverableInterface;
use Builderius\Bundle\DeliverableBundle\Provider\BuilderiusDeliverableProviderInterface;
use Builderius\Bundle\ReleaseBundle\Factory\BuilderiusReleaseFromPostFactory;
use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleasePostType;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class BuilderiusDeliverableReleaseProvider implements BuilderiusDeliverableProviderInterface
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusReleaseFromPostFactory $builderiusReleaseFromPostFactory,
        private BuilderiusRuntimeObjectCache $cache
    ) {
    }

    public function getDeliverablePost(): ?\WP_Post
    {
        $releasePost = $this->cache->get('builderius_release_post');
        if (false === $releasePost) {
            $releasePost = null;
            $releasePosts = $this->wpQuery->query([
                'post_type' => BulderiusReleasePostType::POST_TYPE,
                'post_status' => ['publish', 'future'],
                'posts_per_page' => -1,
                'no_found_rows' => true,
            ]);
            if (!empty($releasePosts)) {
                $releasePost = reset($releasePosts);
                $this->cache->set('builderius_release_post', $releasePost);
            } else {
                $this->cache->set('builderius_release_post', null);
            }
        }

        return $releasePost;
    }

    public function getDeliverable(): ?BuilderiusDeliverableInterface
    {
        $release = $this->cache->get('builderius_release');
        if (false === $release) {
            $release = null;
            $releasePost = $this->getDeliverablePost();
            if ($releasePost) {
                $release = $this->builderiusReleaseFromPostFactory->createRelease($releasePost);
                $this->cache->set('builderius_release', $release);
            } else {
                $this->cache->set('builderius_release', null);
            }
        }

        return $release;
    }
}
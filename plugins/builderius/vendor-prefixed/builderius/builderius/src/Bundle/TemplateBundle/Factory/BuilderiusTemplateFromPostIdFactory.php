<?php

namespace Builderius\Bundle\TemplateBundle\Factory;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Version\ConfigVersions;

class BuilderiusTemplateFromPostIdFactory
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusTemplateFromPostFactory $templateFromPostFactory,
        private ConfigVersions $configVersions
    ) {
    }

    public function createTemplate(int $postId): ?BuilderiusTemplateInterface
    {
        $queryParams = [
            'p' => $postId,
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true
        ];
        $templatePosts = $this->wpQuery->query($queryParams);
        foreach ($templatePosts as $templatePost) {
            $applyRulesConfig = json_decode(
                get_post_meta($templatePost->ID, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD, true),
                true
            );
            if ($this->configVersions->isSatisfied($applyRulesConfig['version'] ?? null)) {
                return $this->templateFromPostFactory->createTemplate($templatePost);
            }
        }

        return null;
    }
}
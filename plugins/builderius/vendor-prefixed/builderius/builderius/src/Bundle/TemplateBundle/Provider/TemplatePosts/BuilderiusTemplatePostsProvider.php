<?php

namespace Builderius\Bundle\TemplateBundle\Provider\TemplatePosts;

use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\Bundle\TemplateBundle\Version\ConfigVersions;

class BuilderiusTemplatePostsProvider implements BuilderiusTemplatePostsProviderInterface
{
    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusTemplateTypesProviderInterface $templateTypesProvider,
        private ConfigVersions $configVersions
    ) {
    }
    /**
     * @inheritDoc
     */
    public function getTemplatePosts(?string $type = null, bool $publishedOnly = false): array
    {
        $technologies = [];
        foreach ($this->templateTypesProvider->getTechnologies() as $technology) {
            $technologies[] = $technology->getName();
        }
        $queryParams = [
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_status' => $publishedOnly ? ['publish', 'future'] : get_post_stati(),
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'tax_query' => [
                'relation' => 'AND',
                [
                    'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                    'field' => 'slug',
                    'terms' => $technologies,
                    'operator' => 'IN'
                ]
            ]
        ];
        if (null !== $type) {
            $queryParams['tax_query'][] = [
                'taxonomy' => BuilderiusTemplateTypeTaxonomy::NAME,
                'field' => 'slug',
                'terms' => [$type],
                'operator' => 'IN'
            ];
        }
        $templatePosts = $this->wpQuery->query($queryParams);
        $data = [];
        foreach ($templatePosts as $templatePost) {
            $applyRulesConfig = json_decode(
                get_post_meta($templatePost->ID, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD, true),
                true
            );
            if ($this->configVersions->isSatisfied($applyRulesConfig['version'] ?? null)) {
                $data[] = $templatePost;
            }
        }

        return $data;
    }
}
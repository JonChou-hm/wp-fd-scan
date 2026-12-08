<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Template;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Factory\BuilderiusTemplateFromPostFactory;
use Builderius\Bundle\TemplateBundle\Location\Checker\BuilderiusTemplateApplyRulesChecker;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;

class BuilderiusPageTemplateProvider extends AbstractBuilderiusTemplateProvider
{
    public function __construct(
        BuilderiusTemplateFromPostFactory $builderiusTemplateFromPostFactory,
        BuilderiusRuntimeObjectCache $cache,
        private BuilderiusTemplateApplyRulesChecker $applyRuleChecker,
        private \WP_Query $wpQuery
    ) {
        $this->builderiusTemplateFromPostFactory = $builderiusTemplateFromPostFactory;
        $this->cache = $cache;
    }

    /**
     * @throws \Exception
     */
    public function provideTemplatePost(): ?\WP_Post
    {
        $templatePost = $this->cache->get( 'builderius_template_post' );
        if ( false === $templatePost ) {
            $templatePost = null;
            /** @var \WP_Post $post */
            $post = get_post();
            if ($post instanceof \WP_Post && $post->post_type !== BuilderiusTemplatePostType::POST_TYPE) {
                if (is_home()) {
                    return null;
                }
                $applicableTemplatePosts = [];
                $templatePosts = $this->wpQuery->query([
                    'post_type' => BuilderiusTemplatePostType::POST_TYPE,
                    'post_parent' => $post->ID,
                    'post_status' => get_post_stati(),
                    'posts_per_page' => -1,
                    'no_found_rows' => true,
                ]);
                foreach ($templatePosts as $templPost) {
                    $applyRuleConfig = json_decode(
                        $templPost->__get(BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD),
                        true
                    ) ? : [];
                    if ($this->applyRuleChecker->checkApplyRule($applyRuleConfig)) {
                        $applicableTemplatePosts[] = $templPost;
                    }
                }
                if (count($applicableTemplatePosts) > 1) {
                    usort($applicableTemplatePosts, function (\WP_Post $a, \WP_Post $b) {
                        $aSortOrder = (int)$a->__get(BuilderiusTemplate::SORT_ORDER_FIELD);
                        $bSortOrder = (int)$b->__get(BuilderiusTemplate::SORT_ORDER_FIELD);
                        if ($aSortOrder < $bSortOrder) {
                            return -1;
                        } elseif ($aSortOrder > $bSortOrder) {
                            return 1;
                        } elseif ($a->ID < $b->ID) {
                            return -1;
                        } elseif ($a->ID > $b->ID) {
                            return 1;
                        } else {
                            return 0;
                        }
                    });
                }
                $templatePost = reset($applicableTemplatePosts);
            }
            if ($templatePost) {
                $this->cache->set('builderius_template_post', $templatePost);
                $this->cache->set(sprintf('builderius_template_post_%s', $templatePost->ID), $templatePost);
            }
        }

        return is_bool($templatePost) ? null : $templatePost ;
    }
}

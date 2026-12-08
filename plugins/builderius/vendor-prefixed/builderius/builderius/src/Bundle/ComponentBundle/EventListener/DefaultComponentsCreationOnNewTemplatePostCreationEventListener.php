<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Helper\ComponentCategoryHelper;
use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\ComponentBundle\Registration\BuilderiusComponentPostType;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\VCSBundle\Model\BuilderiusCommit;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusBranchPostType;
use Builderius\Bundle\VCSBundle\Registration\BuilderiusCommitPostType;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;

class DefaultComponentsCreationOnNewTemplatePostCreationEventListener
{
    public function __construct(
        private \WP_Query $wpQuery,
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function onTemplateCreation(PostContainingEvent $event): void
    {
        $templatePost = $event->getPost();
        if ($templatePost->post_type === BuilderiusTemplatePostType::POST_TYPE) {
            $templatePostId = $templatePost->ID;
            $technologyTerms = get_the_terms($templatePostId, BuilderiusTemplateTechnologyTaxonomy::NAME);
            if (!empty($technologyTerms)) {
                $technologyTerm = reset($technologyTerms);
                $technology = $technologyTerm->slug;
                $this->createComponentPost($technology, 'Site Header', $this->getHeaderConfig());
                $this->createComponentPost($technology, 'Site Footer', $this->getFooterConfig());
            }
        }
    }

    private function createComponentPost(string $technology, string $title, array $config): void
    {
        $name = ComponentNameHelper::sanitizeComponentName($title);
        $existingComponentPosts = $this->wpQuery->query([
            'post_type' => BuilderiusComponentPostType::POST_TYPE,
            'post_status' => get_post_stati(),
            'name' => $name,
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'tax_query' => [
                [
                    'taxonomy' => BuilderiusTemplateTechnologyTaxonomy::NAME,
                    'field' => 'slug',
                    'include_children' => false,
                    'terms' => [$technology]
                ]
            ]
        ]);
        if (empty($existingComponentPosts)) {
            $currUserId = apply_filters('builderius_get_current_user', wp_get_current_user())->ID;
            $time = current_time('mysql');
            $componentArguments = [
                'post_name' => $name,
                'post_title' => $title,
                'post_type' => BuilderiusComponentPostType::POST_TYPE,
                'post_author' => $currUserId,
                'post_date' => $time,
                'post_date_gmt' => get_gmt_from_date($time),
            ];
            $componentPostId = wp_insert_post(wp_slash($componentArguments), true);
            if (!is_wp_error($componentPostId)) {
                wp_set_object_terms($componentPostId, $technology, BuilderiusTemplateTechnologyTaxonomy::NAME);
                // the default Site Header / Footer are Built-in components
                ComponentCategoryHelper::setCategories((int)$componentPostId, [ComponentCategoryHelper::BUILT_IN], $name);
                $branchArguments = [
                    'post_name' => 'master',
                    'post_parent' => $componentPostId,
                    'post_type' => BuilderiusBranchPostType::POST_TYPE,
                    'post_author' => $currUserId,
                    'post_date' => $time,
                    'post_date_gmt' => get_gmt_from_date($time),
                ];
                $branchPostId = wp_insert_post(wp_slash($branchArguments), true);
                if (!is_wp_error($branchPostId)) {
                    $commitArguments = [
                        'post_name' => bin2hex(random_bytes(10)),
                        'post_parent' => $branchPostId,
                        'post_type' => BuilderiusCommitPostType::POST_TYPE,
                        'post_author' => $currUserId,
                        'post_date' => $time,
                        'post_date_gmt' => get_gmt_from_date($time),
                        'post_status' => 'draft'
                    ];
                    $commitPostId = wp_insert_post(wp_slash($commitArguments), true);
                    if (!is_wp_error($commitPostId)) {
                        update_post_meta(
                            $commitPostId,
                            BuilderiusCommit::CONTENT_CONFIG_FIELD,
                            wp_slash(json_encode($config))
                        );
                        $this->eventDispatcher->dispatch(
                            new PostContainingEvent(get_post($commitPostId)),
                            'builderius_commit_created'
                        );
                    }
                }
            }
        }
    }

    private function loadConfigFromJson(string $componentName): array
    {
        $path = dirname(__DIR__) . "/Resources/components/{$componentName}.json";
        if (!file_exists($path)) {
            return [];
        }
        $json = file_get_contents($path);
        return json_decode($json, true) ?? [];
    }
    private function getHeaderConfig(): array
    {
        return $this->loadConfigFromJson('site_header');
    }

    private function getFooterConfig(): array
    {
        return $this->loadConfigFromJson('site_footer');
    }
}

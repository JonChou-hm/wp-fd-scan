<?php

namespace Builderius\Bundle\TemplateBundle\GraphQL\Resolver;

use ArrayObject;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Bundle\TemplateBundle\Event\PostContainingEvent;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplate;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplatePostType;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTechnologyTaxonomy;
use Builderius\Bundle\TemplateBundle\Registration\BuilderiusTemplateTypeTaxonomy;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Exception;
use WP_Error;
use WP_Post;

class BuilderiusRootMutationFieldCreatePageTemplateResolver extends AbstractBuilderiusRootMutationFieldCUTemplateResolver
{
    public function getFieldName(): string
    {
        return 'createPageTemplate';
    }

    /**
     * @throws Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): ArrayObject
    {
        $pageId = $args['page_id'];
        $page = get_post($pageId);

        if (!$page) {
            throw new Exception('There is no Page with id ' . $pageId, 400);
        }
        $postsForSameParent = $this->wpQuery->query([
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_parent' => $pageId,
            'post_status' => get_post_stati(),
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);
        if (!empty($postsForSameParent)) {
            throw new Exception(
                sprintf('Page Template for page "%s" already exists.', $page->post_title),
                400
            );
        }
        $preparedPost = $this->getPreparedPost($page->to_array());
        $preparedPost->post_date = current_time( 'mysql' );
        $preparedPost->post_date_gmt = get_gmt_from_date($preparedPost->post_date);

        $postId = wp_insert_post(wp_slash((array)$preparedPost), true);

        if (is_wp_error($postId)) {
            /** @var WP_Error $postId */
            if ('db_insert_error' === $postId->get_error_code()) {
                throw new Exception($postId->get_error_message(), 500);
            } else {
                throw new Exception($postId->get_error_message(), 400);
            }
        }
        if ($preparedPost->{BuilderiusTemplate::SORT_ORDER_FIELD}) {
            update_post_meta(
                $postId,
                BuilderiusTemplate::SORT_ORDER_FIELD,
                $preparedPost->{BuilderiusTemplate::SORT_ORDER_FIELD}
            );
        }
        if (property_exists($preparedPost, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD) &&
            $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD}) {
            update_post_meta(
                $postId,
                BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD,
                $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD}
            );
        }
        if (property_exists($preparedPost, AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD) &&
            $preparedPost->{AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD}) {
            update_post_meta(
                $postId,
                AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD,
                $preparedPost->{AbstractBuilderiusVCSOwner::ACTIVE_BRANCH_NAME_FIELD}
            );
        }

        $post = get_post($postId);

        $typeTermsUpdate = $this->handleTerms(
            $post->ID,
            $preparedPost->{BuilderiusTemplate::TYPE_FIELD},
            BuilderiusTemplateTypeTaxonomy::NAME
        );

        if (is_wp_error($typeTermsUpdate)) {
            throw new Exception($typeTermsUpdate->get_error_message(), 400);
        }
        $technologyTermsUpdate = $this->handleTerms(
            $post->ID,
            $preparedPost->{AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD},
            BuilderiusTemplateTechnologyTaxonomy::NAME
        );

        if (is_wp_error($technologyTermsUpdate)) {
            throw new Exception($technologyTermsUpdate->get_error_message(), 400);
        }

        $this->eventDispatcher->dispatch(new PostContainingEvent($post), 'builderius_template_created');

        $template = $this->templateFactory->createTemplate($post);

        return new ArrayObject(['template' => $template]);
    }
    /**
     * @throws Exception
     */
    protected function getPreparedPost(array $args): WP_Post
    {
        // Create a base object with required fields
        $preparedPost = new WP_Post((object)[
            'post_parent' => $args['ID'],
            'post_title' => $args['post_title'],
            'post_name' => $args['post_name'],
            'post_type' => BuilderiusTemplatePostType::POST_TYPE,
            'post_status' => 'publish',
            'post_author' => apply_filters('builderius_get_current_user', wp_get_current_user())->ID,
        ]);

        // Add custom fields
        $preparedPost->{BuilderiusTemplate::TYPE_FIELD} = $args['post_type'];
        $preparedPost->{AbstractBuilderiusVCSOwner::TECHNOLOGY_FIELD} = 'html';
        $preparedPost->{BuilderiusTemplate::SORT_ORDER_FIELD} = 10;

        // Apply rule config
        if ($args['post_type'] === 'page') {
            $location = 'pages';
        } elseif ($args['post_type'] === 'post') {
            $location = 'blog_posts';
        } else {
            $location = 'custom_posts';
        }

        $andRules = [];

        // CPTs require a post_type condition alongside post_id
        if ($location === 'custom_posts') {
            $andRules[] = [
                'name' => 'post_type',
                'operator' => 'equals',
                'value' => $args['post_type'],
            ];
        }

        $andRules[] = [
            'name' => 'post_id',
            'operator' => 'equals',
            'value' => $args['ID'],
        ];

        $applyRulesConfig = [
            'location' => $location,
            'conditions' => [
                'condition' => 'or',
                'rules' => [
                    [
                        'condition' => 'and',
                        'rules' => $andRules,
                    ],
                ],
            ],
        ];

        // Dispatch event and handle configuration
        $event = new ConfigContainingEvent($applyRulesConfig);
        $this->eventDispatcher->dispatch($event, 'builderius_template_locations_config_before_save');

        $savedConfig = property_exists($preparedPost, BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD)
            ? json_decode($preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD}, true)
            : [];

        if (!isset($savedConfig['version'])) {
            $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD} = json_encode(
                $event->getConfig(),
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE
            );
        } else {
            $newConfig = $event->getConfig();
            unset($newConfig['version'], $savedConfig['version']);

            if ($savedConfig !== $newConfig) {
                $preparedPost->{BuilderiusTemplate::APPLY_RULES_CONFIG_FIELD} = json_encode(
                    $event->getConfig(),
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE
                );
            }
        }

        return $preparedPost;
    }
}
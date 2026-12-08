<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;

class BuilderiusAdminSingularEditTemplateScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'template';

    public function __construct(
        private \WP_Query $wpQuery,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $owner = get_the_ID();
        $postsPage = false;

        if ((int) get_option('page_for_posts') === $owner) {
            $postsPage = true;
        }
        if ($postsPage) {
            return null;
            /*$queries = [
                [
                    'name' => 'templates',
                    'query' => 'query {
                            templates(type: regular) {
                                id
                                apply_rules_config
                                builder_mode_link
                            }
                        }'
                ]
            ];
            $results = $this->graphQLQueriesExecutor->execute($queries);
            $templates = $results['templates']['data']['templates'];
            foreach ($templates as $template) {
                $location = $template['apply_rules_config']['location'];
                if (($postsPage && $location === 'home')) {
                    unset($template['apply_rules_config']);

                    return $template;
                }
            }*/
        } else {
            $templatesPosts = $this->wpQuery->query([
                'post_parent' => $owner,
                'post_type' => BuilderiusTemplatePostType::POST_TYPE,
                'post_status' => get_post_stati()
            ]);
            if (!empty($templatesPosts)) {
                $templatesPost = reset($templatesPosts);
                $queries = [
                    [
                        'name' => 'template',
                        'query' => 'query {
                            template(id: ' . $templatesPost->ID . ') {
                                id
                                builder_mode_link
                            }
                        }'
                    ]
                ];
                $results = $this->graphQLQueriesExecutor->execute($queries);

                return $results[self::PROPERTY_NAME]['data'][self::PROPERTY_NAME];
            }
        }

        return null;
    }
}

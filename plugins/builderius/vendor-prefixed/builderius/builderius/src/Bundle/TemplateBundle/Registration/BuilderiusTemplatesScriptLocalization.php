<?php

namespace Builderius\Bundle\TemplateBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;

class BuilderiusTemplatesScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'templates';

    public function __construct(private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $queries = [
            [
                'name' => 'templates',
                'query' => 'query {
                            templates {
                                id
                                type
                                enabled
                                technology
                                name
                                title
                                sort_order
                                hook
                                hook_type
                                hook_accepted_args
                                apply_rules_config
                                created_at
                                updated_at
                                builder_mode_link
                                clear_existing_hooks
                                author {
                                  display_name
                                }
                            }
                        }'
            ]
        ];
        $results = $this->graphQLQueriesExecutor->execute($queries);
        $final = [];
        foreach ($results[self::PROPERTY_NAME]['data'][self::PROPERTY_NAME] as $item) {
            if (in_array($item['type'], ['regular', 'hook'])) {
                $final[] = $item;
            }
        }
        if (null === $final) {
            $final = [];
        }

        return $final;
    }
}

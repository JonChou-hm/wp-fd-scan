<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;

class BuilderiusTemplatesListScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'templatesList';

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
                                title
                                type
                            }
                        }'
            ]
        ];
        $results = $this->graphQLQueriesExecutor->execute($queries);
        $final = [];
        foreach($results['templates']['data']['templates'] as $template) {
            $type = in_array($template['type'], ['regular', 'hook']) ? 'template' : $template['type'];
            $final[ucfirst($type) . 's'][] = [
                'id' => $template['id'],
                'title' => $template['title'],
                'type' => 'template',
            ];
        }
        ksort($final);

        return $final;
    }
}

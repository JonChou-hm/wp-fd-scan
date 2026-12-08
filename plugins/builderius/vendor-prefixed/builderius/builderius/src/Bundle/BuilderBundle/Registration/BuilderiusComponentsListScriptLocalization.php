<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;

class BuilderiusComponentsListScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'componentsList';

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
                'name' => 'components',
                'query' => 'query {
                            components {
                                id
                                name
                                title
                                removable
                                description
                                categories {
                                    name
                                    label
                                }
                            }
                        }'
            ]
        ];
        $results = $this->graphQLQueriesExecutor->execute($queries);

        $final = $results['components']['data']['components'];
        if (null === $final) {
            $final = [];
        }

        return $final;
    }
}

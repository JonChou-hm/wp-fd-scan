<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Bundle\GraphQLBundle\Executor\BuilderiusEntitiesGraphQLQueriesExecutorInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;

class BuilderiusOuterFrameEntityScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'entity';

    public function __construct(
        private BuilderiusTemplateProviderInterface $builderiusTemplateProvider,
        private BuilderiusEntitiesGraphQLQueriesExecutorInterface $graphQLQueriesExecutor
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $templatePost = $this->builderiusTemplateProvider->getTemplatePost();
        if ($templatePost) {
            $queries = [
                [
                    'name' => 'template',
                    'query' => 'query {
                            template(id: ' . $templatePost->ID . ') {
                                id
                                name
                                current_applicant {
                                    name
                                }
                                applicants {
                                    name
                                    label
                                    url
                                    category
                                    params
                                    sortOrder
                                    notices
                                }
                            }
                        }'
                ]
            ];
            $results = $this->graphQLQueriesExecutor->execute($queries);

            $data = $results['template']['data']['template'];
            $data['type'] = 'template';

            return $data;
        }

        return null;
    }
}

<?php

namespace Builderius\Bundle\GraphQLBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\GraphQLBundle\Provider\Directive\GraphQLDirectivesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Provider\Type\GraphQLTypesProviderInterface;
use Builderius\Bundle\GraphQLBundle\Type\RootTypeInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;
use Builderius\GraphQL\GraphQL;
use Builderius\GraphQL\Type\Definition\Type;
use Builderius\GraphQL\Type\Introspection;
use Builderius\GraphQL\Type\Schema;

class BuilderiusGraphQLSchemaScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'graphQLSchema';

    public function __construct(
        private BuilderiusTemplateProviderInterface $templateProvider,
        private GraphQLTypesProviderInterface $graphqlTypesProvider,
        private GraphQLDirectivesProviderInterface $graphqlDirectivesProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        $result = [];
        $template = $this->templateProvider->getTemplate();
        if ($template) {
            $rootTypes = array_filter(
                $this->graphqlTypesProvider->getTypes(),
                function(Type $type) {
                    if ($type instanceof RootTypeInterface) {
                        return true;
                    }
                    return false;
                }
            );
            /** @var RootTypeInterface[] $rootTypes */
            $rootType = reset($rootTypes);
            $rootType->name = 'Root';
            $schema = new Schema([
                'query' => $rootType,
                'directives' => $this->graphqlDirectivesProvider->getDirectives()
            ]);
            $result = GraphQL::executeQuery(
                $schema,
                Introspection::getIntrospectionQuery()
            );
            $result = $result->data;
            if (isset($result['__schema']['types'])) {
                foreach ($result['__schema']['types'] as &$type) {
                    if (is_array($type['fields'])) {
                        usort($type['fields'], function (array $a, array $b) {
                            $aName = $a['name'];
                            $bName = $b['name'];
                            if ($aName < $bName) {
                                return -1;
                            } elseif ($aName > $bName) {
                                return 1;
                            } else {
                                return 0;
                            }
                        });
                    } elseif (is_array($type['inputFields'])) {
                        usort($type['inputFields'], function (array $a, array $b) {
                            $aName = $a['name'];
                            $bName = $b['name'];
                            if ($aName < $bName) {
                                return -1;
                            } elseif ($aName > $bName) {
                                return 1;
                            } else {
                                return 0;
                            }
                        });
                    }
                }

                return $result;
            }
        }

        return $result;
    }
}

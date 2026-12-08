<?php

namespace Builderius\Bundle\GraphQLBundle\EventListener;

use Builderius\Bundle\GraphQLBundle\Config\GraphQLFieldConfigInterface;
use Builderius\Bundle\GraphQLBundle\Config\GraphQLObjectTypeConfigInterface;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;

class SuperglobalVariableFieldAddingToAllGraphQLObjectTypesListener
{
    public function __construct(
        private GraphQLFieldConfigInterface $superglobalVariableFieldConfig
    ) {
    }

    public function beforeGetGraphqlTypeConfigs(ConfigContainingEvent $event): void
    {
        $configs = $event->getConfig();
        foreach ($configs as $config) {
            if ($config instanceof GraphQLObjectTypeConfigInterface) {
                $config->addField($this->superglobalVariableFieldConfig);
            }
        }
    }
}
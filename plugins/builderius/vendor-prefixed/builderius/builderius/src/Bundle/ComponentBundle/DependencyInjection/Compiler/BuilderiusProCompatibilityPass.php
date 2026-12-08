<?php

namespace Builderius\Bundle\ComponentBundle\DependencyInjection\Compiler;

use Builderius\Bundle\ComponentBundle\GraphQL\Resolver\BuilderiusProComponentCreationResolverDecorator;
use Builderius\Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Compiler pass to handle compatibility with builderius-pro plugin
 * when plugins are updated at different times
 */
class BuilderiusProCompatibilityPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $proResolverServiceId = 'builderiuspro_component.graphql_field_resolver.builderius_root_mutation.create_component';

        if (!$container->hasDefinition($proResolverServiceId)) {
            return;
        }

        // Get the original service definition
        $originalDefinition = $container->getDefinition($proResolverServiceId);
        
        // Replace the class with our extended version that applies sanitization
        $originalDefinition->setClass(BuilderiusProComponentCreationResolverDecorator::class);
    }
}
<?php

namespace Builderius\Bundle\ComponentBundle\GraphQL\Resolver;

use Builderius\Bundle\ComponentBundle\Factory\BuilderiusComponentFromPostFactory;
use Builderius\Bundle\ComponentBundle\Helper\ComponentNameHelper;
use Builderius\Bundle\TemplateBundle\Checker\ContentConfig\BuilderiusTemplateContentConfigCheckerInterface;
use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;
use Builderius\GraphQL\Type\Definition\ResolveInfo;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use BuilderiusPro\Bundle\ComponentBundle\GraphQL\Resolver\BuilderiusRootMutationFieldCreateComponentResolver;

/**
 * Decorator for BuilderiusPro CreateComponent resolver to ensure consistent component name sanitization
 * when builderius plugin is updated but builderius-pro plugin is not yet updated
 */
class BuilderiusProComponentCreationResolverDecorator extends BuilderiusRootMutationFieldCreateComponentResolver
{
    public function __construct(
        EventDispatcherInterface $eventDispatcher,
        BuilderiusComponentFromPostFactory $componentFactory,
        BuilderiusTemplateContentConfigCheckerInterface $configChecker,
        \WP_Query $wpQuery
    ) {
        // Call parent constructor with the same dependencies
        parent::__construct($eventDispatcher, $componentFactory, $configChecker, $wpQuery);
    }
    
    /**
     * @throws \Exception
     */
    public function resolve(mixed $objectValue, array $args, $context, ResolveInfo $info): \ArrayObject
    {
        // Apply consistent component name sanitization
        $args = $this->applySanitizationFix($args);
        
        // Call the parent resolver
        return parent::resolve($objectValue, $args, $context, $info);
    }
    
    private function applySanitizationFix(array $args): array
    {
        if (!isset($args['input'])) {
            return $args;
        }
        
        $input = $args['input'];
        
        // Apply consistent sanitization to prevent mismatches. A name given is kept (a release
        // or a rename re-creates a component under its own name, which can differ from its
        // title); without one, the name comes from the title. It used to always come from the
        // title, overwriting the name it was given.
        if (empty($input[AbstractBuilderiusVCSOwner::NAME_FIELD]) && isset($input[AbstractBuilderiusVCSOwner::TITLE_FIELD])) {
            $input[AbstractBuilderiusVCSOwner::NAME_FIELD] = ComponentNameHelper::sanitizeComponentName($input[AbstractBuilderiusVCSOwner::TITLE_FIELD]);
        }

        if (isset($input[AbstractBuilderiusVCSOwner::NAME_FIELD])) {
            // Also sanitize provided name field
            $input[AbstractBuilderiusVCSOwner::NAME_FIELD] = ComponentNameHelper::sanitizeComponentName($input[AbstractBuilderiusVCSOwner::NAME_FIELD]);
        }
        
        $args['input'] = $input;
        return $args;
    }
}
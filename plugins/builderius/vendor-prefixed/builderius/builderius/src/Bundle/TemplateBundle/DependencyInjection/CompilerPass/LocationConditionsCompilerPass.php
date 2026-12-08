<?php

namespace Builderius\Bundle\TemplateBundle\DependencyInjection\CompilerPass;

use Builderius\Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
use Builderius\Symfony\Component\DependencyInjection\Reference;

class LocationConditionsCompilerPass implements CompilerPassInterface
{
    const LOCATION_CONDITION_TAG = 'builderius_template_location_condition';
    const LOCATION_TAG = 'builderius_template_location';

    /**
     * @var array
     */
    private $locations = [];

    /**
     * {@inheritDoc}
     */
    public function process(ContainerBuilder $container)
    {
        $locations = $container->findTaggedServiceIds(self::LOCATION_TAG);
        if (!$locations) {
            return;
        }
        foreach ($locations as $rule => $attributes) {
            $name = $this->getLocationName($container, $rule);
            if ($name !== null) {
                $this->locations[$name] = $rule;
            }
        }

        $conditions = $container->findTaggedServiceIds(self::LOCATION_CONDITION_TAG);
        if ($conditions === null) {
            return;
        }

        foreach ($conditions as $condition => $attributes) {
            $conditionLocations = null;
            $allLocations = false;
            $definition = $container->getDefinition($condition);
            $argumentsSet = $definition->getArguments();
            foreach ($argumentsSet as $arguments) {
                // Skip Reference arguments (decorated services)
                if ($arguments instanceof Reference) {
                    continue;
                }
                if (isset($arguments['locations'])) {
                    $conditionLocations = $arguments['locations'];
                }
                if (isset($arguments['all_locations'])) {
                    $allLocations = $arguments['all_locations'];
                }
            }
            if ($conditionLocations === null) {
                $methodCallsSet = $definition->getMethodCalls();
                foreach ($methodCallsSet as $methodCall) {
                    if ($methodCall[0] === 'setLocations') {
                        $conditionLocations = $methodCall[1][0];
                        break;
                    }
                }
            }
            if ($allLocations === false) {
                $methodCallsSet = $definition->getMethodCalls();
                foreach ($methodCallsSet as $methodCall) {
                    if ($methodCall[0] === 'setAllLocations') {
                        $allLocations = $methodCall[1][0];
                        break;
                    }
                }
            }
            if (is_array($conditionLocations)) {
                foreach($conditionLocations as $conditionLocation) {
                    if (isset($this->locations[$conditionLocation])) {
                        $locationDefinition = $container->getDefinition($this->locations[$conditionLocation]);
                        $locationDefinition->addMethodCall('addCondition', [new Reference($condition)]);
                    }
                }
            } elseif ($allLocations === true) {
                foreach ($this->locations as $location) {
                    $locationDefinition = $container->getDefinition($location);
                    $locationDefinition->addMethodCall('addCondition', [new Reference($condition)]);
                }
            }
        }
    }

    private function getLocationName(ContainerBuilder $container, string $serviceId): ?string
    {
        $definition = $container->getDefinition($serviceId);
        $argument = $definition->getArgument(0);

        // Direct definition with config array
        if (is_array($argument) && isset($argument['name'])) {
            return $argument['name'];
        }

        // Decorator — argument is a Reference to the inner service
        if ($argument instanceof Reference) {
            $innerDefinition = $container->getDefinition((string) $argument);
            $innerArgument = $innerDefinition->getArgument(0);
            if (is_array($innerArgument) && isset($innerArgument['name'])) {
                return $innerArgument['name'];
            }
        }

        return null;
    }
}

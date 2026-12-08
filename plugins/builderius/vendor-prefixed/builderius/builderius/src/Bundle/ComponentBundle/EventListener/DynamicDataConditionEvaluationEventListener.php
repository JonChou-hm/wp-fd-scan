<?php

namespace Builderius\Bundle\ComponentBundle\EventListener;

use Builderius\Bundle\ComponentBundle\Twig\ComponentExtension;
use Builderius\Bundle\ModuleBundle\Event\DynamicDataConditionEvaluationEvent;

class DynamicDataConditionEvaluationEventListener
{
    public function __construct(
        private ComponentExtension $componentTwigExtension
    ) {
    }

    public function onDynamicDataConditionEvaluation(DynamicDataConditionEvaluationEvent $event): void
    {
        $function = $event->getFunction();
        $arguments = $event->getArguments();
        if ($function === 'builderius_component_data_var') {
            $event->setValue($this->componentTwigExtension->getNonEscapedDataVarValue($arguments[0], $arguments[1], $arguments[2], false));
        } elseif ($function === 'builderius_component_data_var_escaped') {
            $event->setValue($this->componentTwigExtension->getEscapedDataVarValue($arguments[0], $arguments[1], $arguments[2]));
        }
    }
}
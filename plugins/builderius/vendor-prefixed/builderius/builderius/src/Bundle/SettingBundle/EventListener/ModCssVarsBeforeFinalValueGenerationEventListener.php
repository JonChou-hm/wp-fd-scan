<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\SettingBundle\Event\SettingContainingEvent;

class ModCssVarsBeforeFinalValueGenerationEventListener
{
    /**
     * @noinspection PhpUnused
     */
    public function beforeFinalValueGeneration(SettingContainingEvent $event): void
    {
        $setting = $event->getSetting();
        if ($setting->getName() === 'modCssVars') {
            $expression = $setting->getValueExpressions()[0];
            $expression->setFormatExpression("join(items, ';') ~ ';'");
            $setting->setValueExpressions([$expression]);
            $event->setSetting($setting);
        }
    }
}
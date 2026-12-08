<?php

namespace Builderius\Bundle\TemplateBundle\EventListener;

use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;

class CollectionRenderingModeAttributesEventListener
{
    public function beforeRenderHtml(ConfigContainingEvent $event): void
    {
        $fullConfig = $event->getConfig();
        $module = $fullConfig['module'];
        $settings = $fullConfig['settings'];
        $moduleName = $module->getName();

        // Only process Collection and SubCollection modules
        if (!in_array($moduleName, ['Collection', 'SubCollection'])) {
            return;
        }

        // Check if interactiveMode exists and is set to true
        $isInteractive = false;
        if ($module->hasSetting('interactiveMode')) {
            $interactiveModeSettings = array_filter($settings, function ($setting) {
                return isset($setting['name'], $setting['value']) &&
                    $setting['name'] === 'interactiveMode' &&
                    $setting['value'] === true;
            });
            $isInteractive = !empty($interactiveModeSettings);
        }

        // For SubCollection, ALWAYS add has="subcollection" (needed for data-source processing in both SSR and interactive modes)
        if ($moduleName === 'SubCollection') {
            $fullConfig['htmlConfig']['htmlAttribute'][] = [
                'name' => 'has',
                'value' => 'subcollection'
            ];
        }

        // Add data-ssr attribute if NOT interactive (missing interactiveMode OR interactiveMode = false)
        if (!$isInteractive) {
            $fullConfig['htmlConfig']['htmlAttribute'][] = [
                'name' => 'data-ssr',
                'value' => 'true'
            ];
        } else {
            // Add has="collection" attribute if interactive (interactiveMode = true) - only for Collection modules
            if ($moduleName === 'Collection') {
                $fullConfig['htmlConfig']['htmlAttribute'][] = [
                    'name' => 'has',
                    'value' => 'collection'
                ];
            }
        }

        $event->setConfig($fullConfig);
    }
}
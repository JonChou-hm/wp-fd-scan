<?php

namespace Builderius\Bundle\SettingBundle\Registration;

use Builderius\Bundle\BuilderBundle\Registration\AbstractBuilderiusBuilderScriptLocalization;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Provider\Template\BuilderiusTemplateProviderInterface;

class BuilderiusSettingsSchemaScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'settingsSchema';

    public function __construct(
        private BuilderiusSettingsRegistryInterface $settingsRegistry,
        private BuilderiusTemplateProviderInterface $templatesProvider
    ) {
    }

    public function getPropertyData(): array
    {
        $data = [];
        $template = $this->templatesProvider->getTemplate();
        if ($template) {
            foreach ($this->settingsRegistry->getSettings($template->getTechnology()) as $setting) {
                foreach ($setting->getPaths() as $path) {
                    if (
                        $template->getType() === 'hook' &&
                        $path->getForm()->getName() === 'template' &&
                        $path->getTab()->getName() === 'advanced'
                    ) {
                        continue;
                    }
                    $data[$path->getForm()->getName()][] =
                        $setting->getName();
                }
                foreach ($setting->getFacades() as $facade) {
                    foreach ($facade->getPaths() as $path) {
                        $data[$path->getForm()->getName()][] =
                            $facade->getName();
                    }
                }
            }
        }

        return $data;
    }
}

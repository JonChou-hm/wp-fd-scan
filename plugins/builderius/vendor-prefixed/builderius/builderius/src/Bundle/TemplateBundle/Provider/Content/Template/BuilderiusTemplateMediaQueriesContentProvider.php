<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;

class BuilderiusTemplateMediaQueriesContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    const CONTENT_TYPE = 'mediaQueries';

    public function __construct(
        private BuilderiusSettingsRegistryInterface $settingsRegistry
    ) {
    }

    public function getContentType(): string
    {
        return self::CONTENT_TYPE;
    }

    public function getContent(string $technology, array $contentConfig): array
    {
        if (!in_array($technology, $this->technologies)) {
            return [];
        }
        $templateTechnology = $contentConfig['template']['technology'];
        $mediaQueries = [];
        $strategy = 'desktop-first';
        $breakpoints = [];
        if (!empty($contentConfig['template']['settings'])) {
            foreach ($contentConfig['template']['settings'] as $templateSettingConfig) {
                $templateSetting = $this->settingsRegistry->getSetting(
                    $templateTechnology,
                    $templateSettingConfig['name']
                );
                if ($templateSetting && $templateSetting->getContentType() === self::CONTENT_TYPE) {
                    if ($templateSettingConfig['name'] === 'responsiveStrategy') {
                        $strategy = $templateSettingConfig['value'];
                    }
                    if ($templateSettingConfig['name'] === 'breakpoints') {
                        $breakpoints = $templateSettingConfig['value'];
                    }
                }
            }
        }
        if (!empty($breakpoints)) {
            foreach ($breakpoints as $breakpoint) {
                if ($breakpoint['name'] !== '') {
                    if ($strategy === 'mobile-first') {
                        $mediaQuery = sprintf('min-width: %spx', $breakpoint['width']);
                    } else {
                        $mediaQuery = sprintf('max-width: %spx', $breakpoint['width']);
                    }
                    $mediaQueries[$breakpoint['name']] = $mediaQuery;
                }
            }
        }

        return $mediaQueries;
    }
}

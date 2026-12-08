<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Generator\FinalSettingValue\FinalSettingValueGeneratorInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Sanitizer\CssContentSanitizer;
use Builderius\Symfony\Component\Templating\EngineInterface;

class BuilderiusTemplateCssContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    const CONTENT_TYPE = 'css';
    const MAIN_SELECTOR = '.builderiusContent';
    private array $visibilityConditions = [];

	public function __construct(
		private BuilderiusSettingValueFactoryInterface $settingValueFactory,
        private BuilderiusSettingsRegistryInterface $settingsRegistry,
        private BuilderiusModulesProviderInterface $modulesProvider,
        private EngineInterface $templatingEngine,
        private FinalSettingValueGeneratorInterface $finalSettingValueGenerator
	) {
	}

    public function getContentType(): string
    {
        return self::CONTENT_TYPE;
    }

    /**
     * @throws \Exception
     */
    public function getContent(string $technology, array $contentConfig): string
    {
        if (!in_array($technology, $this->technologies)) {
            return '';
        }
        $css = '';
	    $hierarchicalConfig =
			ConfigToHierarchicalConfigConverter::convert($contentConfig);
        if (!empty($contentConfig['template']['settings'])) {
            foreach ($contentConfig['template']['settings'] as $templateSettingConfig) {
                if ($templateSettingConfig['name'] === 'css') {
                    $templateSetting = $this->settingsRegistry->getSetting(
                        $technology,
                        $templateSettingConfig['name']
                    );

                    $css = $templateSettingConfig['value'];
                    $templateSetting->resetValues();
                    break;
                }
            }
        }
        $modulesCss = [];
        foreach ($hierarchicalConfig as $moduleConfig) {
			$modulesCss = $this->formatModuleCss(
                $technology,
                $moduleConfig,
                $modulesCss
            );
		}

		$css .= "\r\n" . $this->templatingEngine->render(
            'BuilderiusTemplateBundle:templateCss.twig',
			[
				'modulesCss' => $modulesCss,
                'visibilityConditions' => []
			]
		);
        preg_match_all('/\[\[\[(.*?)]]]/s', $css, $nonEscapedDataVars);
        $nonEscapedDataVarsNames = array_unique($nonEscapedDataVars[1]);

        foreach ($nonEscapedDataVarsNames as $nonEscapedDataVarName) {
            $countOpen = substr_count($nonEscapedDataVarName,'[');
            $countClose = substr_count($nonEscapedDataVarName,']');
            $diff = $countOpen - $countClose;
            if ($diff > 0) {
                $prefix = ']';
                for ($i = 1; $i < $diff; $i++) {
                    $prefix = $prefix . ']';
                }
                $nonEscapedDataVarName = $nonEscapedDataVarName . $prefix;
            }
            $css = str_replace(
                sprintf("[[[%s]]]", $nonEscapedDataVarName),
                sprintf("[^builderius_data_var('%s')|raw^]", trim($nonEscapedDataVarName)),
                $css
            );
        }
        preg_match_all('/\[\[(.*?)]]/s', $css, $escapedDataVars);
        $escapedDataVarsNames = array_unique($escapedDataVars[1]);

        foreach ($escapedDataVarsNames as $escapedDataVarName) {
            $countOpen = substr_count($escapedDataVarName,'[');
            $countClose = substr_count($escapedDataVarName,']');
            $diff = $countOpen - $countClose;
            if ($diff > 0) {
                $prefix = ']';
                for ($i = 1; $i < $diff; $i++) {
                    $prefix = $prefix . ']';
                }
                $escapedDataVarName = $escapedDataVarName . $prefix;
            }
            $css = str_replace(
                sprintf("[[%s]]", $escapedDataVarName),
                sprintf("[^builderius_data_var_escaped('%s')|raw^]", trim($escapedDataVarName)),
                $css
            );
        }
        preg_match_all('/--(.*?): \[$builderius_data_var\(\'(.*?)\'\)\|raw^];/s', $css, $dynamicCssVars);
        $dynamicCssVars = array_unique($dynamicCssVars[0]);
        foreach ($dynamicCssVars as $dynamicCssVar) {
            $parts = explode(': ', $dynamicCssVar);
            $name = $parts[0];
            $value = str_replace('[^', '', str_replace('|raw^];', '', $parts[1]));
            $css = str_replace(
                $dynamicCssVar,
                sprintf("[^builderius_dynamic_css_var('%s', %s)|raw^]", trim($name), trim($value)),
                $css
            );
        }
        preg_match_all('/--(.*?): \[$builderius_data_var_escaped\(\'(.*?)\'\)\|raw^];/s', $css, $dynamicCssVars);
        $dynamicCssVars = array_unique($dynamicCssVars[0]);
        foreach ($dynamicCssVars as $dynamicCssVar) {
            $parts = explode(': ', $dynamicCssVar);
            $name = $parts[0];
            $value = str_replace('[^', '', str_replace('|raw^];', '', $parts[1]));
            $css = str_replace(
                $dynamicCssVar,
                sprintf("[^builderius_dynamic_css_var('%s', %s)|raw^]", trim($name), trim($value)),
                $css
            );
        }

        return $css;
	}

	/**
	 *@throws \Exception
	 */
	private function formatModuleCss(
        string $templateTechnology,
        array  $moduleConfig,
        array  $modulesCss
    ): array {
		$moduleIdentifier = $this->getModuleId($moduleConfig);
        $moduleClassIdentifier = sprintf('.uni-node-%s', $moduleConfig['id']);
		$module = $this->modulesProvider->getModule($moduleConfig['name'], $templateTechnology);
		if ($module) {
            foreach ($moduleConfig['settings'] as $settingData) {
                $setting = $module->getSetting($settingData['name']);
                if ($setting) {
                    if ($settingData['name'] === 'css') {
                        $moduleCss = $settingData['value'];
                        $minifiedModuleCss = CssContentSanitizer::minify($moduleCss);
                        if (!empty($moduleCss) && $minifiedModuleCss != '%local%{}' && $minifiedModuleCss != '%#local%{}') {
                            $modulesCss[$moduleConfig['id']] = str_replace(
                                    "%local%",
                                    self::MAIN_SELECTOR . ' ' . $moduleClassIdentifier,
                                    str_replace(
                                        "%#local%",
                                        $moduleIdentifier,
                                        $moduleCss
                                    )
                                ) . "\r\n";
                        }
                    }
                    $setting->resetValues();
                }
            }
            if (isset($moduleConfig['children'])) {
                foreach ($moduleConfig['children'] as $childrenModuleConfig) {
                    $modulesCss =
                        $this->formatModuleCss(
                            $templateTechnology,
                            $childrenModuleConfig,
                            $modulesCss
                        );
                }
            }
        }

		return $modulesCss;
	}

    private function getModuleId(array $moduleConfig): string
    {
        $moduleIdentifier = sprintf('#uni-node-%s', $moduleConfig['id']);
        foreach ($moduleConfig['settings'] as $settingData) {
            if ($settingData['name'] === 'tagId') {
                $moduleIdentifier = sprintf('#%s', $settingData['value']);
                break;
            }
        }

        return $moduleIdentifier;
    }
}

<?php

namespace Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0;

use Builderius\Bundle\SettingBundle\Event\SettingContainingEvent;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Generator\FinalSettingValue\FinalSettingValueGeneratorInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusCssSetting;
use Builderius\Bundle\SettingBundle\Model\BuilderiusModuleCssSetting;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssValue;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssValueInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\SettingBundle\Provider\BuilderiusCSSFrameworkProvider;
use Builderius\Bundle\SettingBundle\Registration\BuilderiusGlobalSettingsSetPostType;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistry;
use Builderius\Bundle\SettingBundle\Registry\BuilderiusSettingsRegistryInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\BuilderiusTemplateConfigVersionOrderedConverterInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy\BuilderiusResponsiveStrategiesProvider;
use Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy\BuilderiusResponsiveStrategiesProviderInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy\BuilderiusResponsiveStrategyInterface;
use Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy\DesktopFirstBuilderiusResponsiveStrategy;
use Builderius\Bundle\TemplateBundle\Converter\Version\v0_92_0\ResponsiveStrategy\MobileFirstBuilderiusResponsiveStrategy;
use Builderius\Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class BuilderiusTemplateConfigSettingsConverter implements BuilderiusTemplateConfigVersionConverterInterface,
    BuilderiusTemplateConfigVersionOrderedConverterInterface
{
    private ?BuilderiusSettingsRegistryInterface $settingsRegistry = null;
    private FinalSettingValueGeneratorInterface $finalSettingValueGenerator;
    private EventDispatcherInterface $eventDispatcher;
    private BuilderiusSettingValueFactoryInterface $settingValueFactory;
    private BuilderiusResponsiveStrategiesProviderInterface $responsiveStrategiesProvider;
    private ?BuilderiusResponsiveStrategyInterface $responsiveStrategy = null;

    public function __construct(
        ExpressionLanguage $expressionLanguage,
        EventDispatcherInterface $eventDispatcher,
        BuilderiusSettingValueFactoryInterface $settingValueFactory
    ) {
        $this->finalSettingValueGenerator = new FinalSettingValueGenerator($expressionLanguage);
        $this->eventDispatcher = $eventDispatcher;
        $this->settingValueFactory = $settingValueFactory;
        $this->responsiveStrategiesProvider = new BuilderiusResponsiveStrategiesProvider();
        $this->responsiveStrategiesProvider->addResponsiveStrategy(new DesktopFirstBuilderiusResponsiveStrategy());
        $this->responsiveStrategiesProvider->addResponsiveStrategy(new MobileFirstBuilderiusResponsiveStrategy());
        $this->responsiveStrategy = $this->responsiveStrategiesProvider
            ->getResponsiveStrategy(DesktopFirstBuilderiusResponsiveStrategy::NAME);
    }

    public function getVersion(): ?string
    {
        return '0.92.0';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function convert(array $config, ?string $ownerPostType = null): array
    {
        if (isset($config['template']['type'])) {
            unset($config['template']['type']);
        }
        $googleFontFamilies = [];
        $templateSettingsConfigs = [];
        if (!empty($config['template']['settings'])) {
            foreach ($config['template']['settings'] as $i => $templateSettingConfig) {
                if (isset($templateSettingConfig['value']['a1']) && $templateSettingConfig['name'] === 'responsiveStrategy') {
                    $templateResponsiveStrategy = $this->responsiveStrategiesProvider->getResponsiveStrategy($templateSettingConfig['value']['a1']);
                    if (null !== $templateResponsiveStrategy) {
                        $this->responsiveStrategy = $templateResponsiveStrategy;
                    } else {
                        $this->responsiveStrategy = $this->responsiveStrategiesProvider->getResponsiveStrategy('desktop-first');
                    }
                    if ($ownerPostType !== BuilderiusGlobalSettingsSetPostType::POST_TYPE) {
                        unset($config['template']['settings'][$i]);
                    }
                } else {
                    if ($templateSettingConfig['name'] === 'font' && isset($templateSettingConfig['value']['c1'])) {
                        $value = $templateSettingConfig['value'];
                        if (!isset($googleFontFamilies[$value['c1']])) {
                            $googleFontFamilies[$value['c1']] = [
                                'styles' => ['normal'],
                                'weights' => [400]
                            ];
                        }
                        if (isset($value['a2']) && !in_array($value['a2'], $googleFontFamilies[$value['c1']]['styles'])) {
                            $googleFontFamilies[$value['c1']]['styles'][] = $value['a2'];
                        }
                        if (isset($value['a3']) && !in_array($value['a3'], $googleFontFamilies[$value['c1']]['weights'])) {
                            $googleFontFamilies[$value['c1']]['weights'][] = intval($value['a3']);
                        }
                    }
                    $setting = $this->getSettingsRegistry()->getSetting('html', $templateSettingConfig['name']);
                    if ($setting) {
                        $templateSettingsConfigs[] = $templateSettingConfig;
                        unset($config['template']['settings'][$i]);
                    }
                }
            }
            if (!empty($templateSettingsConfigs)) {
                $config['template']['settings'] = array_values($config['template']['settings']);
                $templateCssPropertiesConfig = $this->formatTemplateCssPropertiesConfig($templateSettingsConfigs);
                if ($ownerPostType === BuilderiusGlobalSettingsSetPostType::POST_TYPE) {
                    $templateCssPropertiesConfig = BuilderiusCSSFrameworkProvider::getCSS() . PHP_EOL . $templateCssPropertiesConfig;
                }
                $config['template']['settings'][] = [
                    'name' => 'css',
                    'value' => $templateCssPropertiesConfig
                ];
            }
            $breakpointsFound = false;
            foreach ($config['template']['settings'] as $i => $templateSettingConfig) {
                if (is_array($templateSettingConfig['value']) && count($templateSettingConfig['value']) === 1) {
                    if (isset($templateSettingConfig['value']['a1'])) {
                        $config['template']['settings'][$i]['value'] = $templateSettingConfig['value']['a1'];
                    } elseif (isset($templateSettingConfig['value']['i1'])) {
                        $config['template']['settings'][$i]['value'] = $templateSettingConfig['value']['i1'];
                    }
                }
                if ($templateSettingConfig['name'] === 'breakpoints') {
                    $breakpointsFound = true;
                }
            }
            if ($ownerPostType === BuilderiusGlobalSettingsSetPostType::POST_TYPE && false === $breakpointsFound) {
                $config['template']['settings'][] = [
                    'name' => 'breakpoints',
                    'value' => [
                        [
                            'label' => 'Desktop',
                            'name' => '--desktop',
                            'width' => 1279,
                            'width_builder' => 1279,
                            'icon' => 'desktop',
                            'deletable' => false
                        ],
                        [
                            'label' => 'Tablet',
                            'name' => '--tablet',
                            'width' => 991,
                            'width_builder' => 991,
                            'icon' => 'tablet',
                            'deletable' => false
                        ],
                        [
                            'label' => 'Mobile',
                            'name' => '--mobile',
                            'width' => 478,
                            'width_builder' => 478,
                            'icon' => 'mobile',
                            'deletable' => false
                        ]
                    ]
                ];
            }
        }
        if (isset($config['modules']) && is_array($config['modules'])) {
            foreach ($config['modules'] as &$moduleConfig) {
                $settingsConfigs = [];
                if (isset($moduleConfig['settings'])) {
                    foreach ($moduleConfig['settings'] as $index => $settingConfig) {
                        if ($settingConfig['name'] === 'font' && isset($settingConfig['value']['c1'])) {
                            $value = $settingConfig['value'];
                            if (!isset($googleFontFamilies[$value['c1']])) {
                                $googleFontFamilies[$value['c1']] = [
                                    'styles' => ['normal'],
                                    'weights' => [400]
                                ];
                            }
                            if (isset($value['a2']) && !in_array($value['a2'], $googleFontFamilies[$value['c1']]['styles'])) {
                                $googleFontFamilies[$value['c1']]['styles'][] = $value['a2'];
                            }
                            if (isset($value['a3']) && !in_array($value['a3'], $googleFontFamilies[$value['c1']]['weights'])) {
                                $googleFontFamilies[$value['c1']]['weights'][] = intval($value['a3']);
                            }
                        }
                        $setting = $this->getSettingsRegistry()->getSetting('html', $settingConfig['name']);
                        if ($setting) {
                            $settingsConfigs[] = $settingConfig;
                            unset($moduleConfig['settings'][$index]);
                        }
                    }
                }
                if (!empty($settingsConfigs)) {
                    $moduleConfig['settings'] = array_values($moduleConfig['settings']);
                    $cssPropertiesConfig = $this->formatModuleCssPropertiesConfig($settingsConfigs);
                    $moduleConfig['settings'][] = [
                        'name' => 'css',
                        'value' => $cssPropertiesConfig
                    ];
                }
                if ($moduleConfig['name'] === 'Heading') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'heading';
                    }
                } elseif ($moduleConfig['name'] === 'Source') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'source';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'source'
                    ];
                } elseif ($moduleConfig['name'] === 'Col') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'col';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'col'
                    ];
                } elseif ($moduleConfig['name'] === 'Colgroup') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'colgroup';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'colgroup'
                    ];
                } elseif ($moduleConfig['name'] === 'Form') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'form';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'form'
                    ];
                } elseif ($moduleConfig['name'] === 'Input') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'input';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'input'
                    ];
                } elseif ($moduleConfig['name'] === 'Table') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'table';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'table'
                    ];
                } elseif ($moduleConfig['name'] === 'TableBody') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'tbody';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'tbody'
                    ];
                } elseif ($moduleConfig['name'] === 'TableCell') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'td';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'td'
                    ];
                } elseif ($moduleConfig['name'] === 'TableFoot') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'tfoot';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'tfoot'
                    ];
                } elseif ($moduleConfig['name'] === 'TableHead') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'thead';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'thead'
                    ];
                } elseif ($moduleConfig['name'] === 'TableHeader') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'th';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'th'
                    ];
                } elseif ($moduleConfig['name'] === 'TableRow') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'tr';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'tr'
                    ];
                } elseif ($moduleConfig['name'] === 'Textarea') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'textarea';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'textarea'
                    ];
                } elseif ($moduleConfig['name'] === 'Button') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'Button';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'button'
                    ];
                } elseif ($moduleConfig['name'] === 'Paragraph') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'Paragraph';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'p'
                    ];
                } elseif ($moduleConfig['name'] === 'Select') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'Select';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'select'
                    ];
                } elseif ($moduleConfig['name'] === 'Image') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (!isset($moduleConfig['label'])) {
                        $moduleConfig['label'] = 'Image';
                    }
                    $moduleConfig['settings'][] = [
                        'name' => 'tag',
                        'value' => 'img'
                    ];
                } elseif ($moduleConfig['name'] === 'GenericTableBlock') {
                    $moduleConfig['name'] = 'HtmlElement';
                    if (isset($moduleConfig['label']) && $moduleConfig['label'] === 'Generic Table Block') {
                        $moduleConfig['label'] = 'Html Element';
                    }
                }
                foreach ($moduleConfig['settings'] as $index => &$settingConfig) {
                    if (is_array($settingConfig['value']) && count($settingConfig['value']) === 1) {
                        if (isset($settingConfig['value']['a1'])) {
                            $settingConfig['value'] = $settingConfig['value']['a1'];
                        } elseif (isset($settingConfig['value']['i1'])) {
                            $settingConfig['value'] = $settingConfig['value']['i1'];
                        }
                    }
                    if (in_array($settingConfig['name'], ['dataHtmlElement', 'dataHtmlCode', 'dataHeading', 'dataButton', 'dataParagraph', 'dataSelect', 'dataTableCell', 'dataTableHeader', 'dataOutput'])) {
                        $settingConfig['name'] = 'content';
                    } elseif (in_array($settingConfig['name'], ['tagHeading', 'htmlTagHeading', 'htmlElementTag', 'htmlTagTableContainer'])) {
                        $settingConfig['name'] = 'tag';
                    } elseif ($settingConfig['name'] === 'dataSvgCode') {
                        $settingConfig['name'] = 'contentSvg';
                    } elseif ($settingConfig['name'] === 'dataTime') {
                        $settingConfig['name'] = 'contentTime';
                    } elseif ($settingConfig['name'] === 'dataShortcode') {
                        $settingConfig['name'] = 'contentShortcode';
                    }  elseif ($settingConfig['name'] === 'dataGutenbergBlock') {
                        $settingConfig['name'] = 'contentGutenbergBlock';
                    } elseif ($settingConfig['name'] === 'htmlAttribute') {
                        $newValue = [];
                        foreach ($settingConfig['value'] as $item) {
                            if (isset($item['a1']) && isset($item['b1'])) {
                                $newValue[] = ['name' => $item['a1'], 'value' => $item['b1']];
                            } elseif (isset($item['a1'])) {
                                $newValue[] = ['name' => $item['a1']];
                            }
                        }
                        $settingConfig['value'] = $newValue;
                    } elseif ($settingConfig['name'] === 'src') {
                        $htmlAttributeIndex = null;
                        foreach ($moduleConfig['settings'] as $i => $htmlAttributeSetting) {
                            if ($htmlAttributeSetting['name'] === 'htmlAttribute') {
                                $htmlAttributeIndex = $i;
                                break;
                            }
                        }
                        if ($htmlAttributeIndex !== null) {
                            $moduleConfig['settings'][$htmlAttributeIndex]['value'][] = [
                                'name' => 'src',
                                'value' => $settingConfig['value']
                            ];
                            unset($moduleConfig['settings'][$index]);
                        } else {
                            $moduleConfig['settings'][$index] = [
                                'name' => 'htmlAttribute',
                                'value' => [
                                    [
                                        'name' => 'src',
                                        'value' => $settingConfig['value']
                                    ]
                                ]
                            ];
                        }
                    }
                }
                $moduleConfig['settings'] = array_values($moduleConfig['settings']);
            }
        }
        if (!empty($googleFontFamilies)) {
            $fonts = [];
            foreach ($googleFontFamilies as $name => $fontFamily) {
                if (count($fontFamily['styles']) === 1 && $fontFamily['styles'][0] === 'normal' && count($fontFamily['weights']) === 1 && $fontFamily['weights'][0] === 400) {
                    $fonts[] = [
                        'type' => 'google_remote',
                        'content' => 'https://fonts.googleapis.com/css?family=' . $name
                    ];
                } else {
                    $variants = [];
                    foreach ($fontFamily['styles'] as $style) {
                        foreach ($fontFamily['weights'] as $weight) {
                            if ($style === 'normal') {
                                $variants[] = $weight;
                            } else {
                                $variants[] = $weight . $style;
                            }
                        }
                    }
                    $fonts[] = [
                        'type' => 'google_remote',
                        'content' => 'https://fonts.googleapis.com/css?family=' . $name . ':' . implode(',', $variants)
                    ];
                }
            }
            if (!isset($config['template']['settings'])) {
                $config['template']['settings'] = [];
            }
            $config['template']['settings'][] = [
                'name' => 'fonts',
                'value' => $fonts
            ];
        }

        return $config;
    }

    /**
     * @throws \Exception
     */
    private function getSettingsRegistry(): BuilderiusSettingsRegistryInterface
    {
        if (!$this->settingsRegistry) {
            $instance = new BuilderiusSettingsRegistry(
                new DummyBuilderiusSettingCheckerChainElement(),
                new BuilderiusRuntimeObjectCache()
            );

            $f = new BuilderiusCssSetting(['name' => 'cssVars', 'schema' => ['i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'a2' => ['type' => 'string'], 'b2' => ['type' => 'string'], 'c2' => ['type' => 'string']]]]]]);

            $g = new BuilderiusSettingValueExpression(['name' => NULL, 'conditionExpression' => '!(items in [null, []])', 'formatExpression' => 'items']);
            $g->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 in ["integer","number","color"] && a2 !== null && b2 !== null', 'formatExpression' => 'a2 ~ \': \' ~ b2']));
            $g->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 in ["percentage","length","angle","time"] && a2 !== null && b2 !== null && c2 !== null', 'formatExpression' => 'a2 ~ \': \' ~ b2 ~ c2']));
            $g->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 === "image" && a2 !== null && b2 !== null', 'formatExpression' => 'a2 ~ \': \' ~ \'url("\' ~ b2 ~ \'")\'']));
            $g->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 in ["any-value"] && a2 !== null && b2 !== null', 'formatExpression' => 'a2 ~ \': \' ~ b2']));

            $f->addValueExpression($g);
            $h = new BuilderiusModuleCssSetting(['name' => 'columnSpan', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $h->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'columnSpan', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $i = new BuilderiusModuleCssSetting(['name' => 'columnFill', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $i->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'columnFill', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $j = new BuilderiusModuleCssSetting(['name' => 'breakInside', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $j->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'breakInside', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $k = new BuilderiusModuleCssSetting(['name' => 'columnRule', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'string'], 'd1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $l = new BuilderiusSettingValueExpression(['name' => 'columnRule', 'conditionExpression' => 'v1 !== null || columnrulefallback !== null', 'formatExpression' => 'css_var(v1, columnrulefallback)']);
            $l->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'columnrulefallback', 'conditionExpression' => 'g1 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g1']));
            $l->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'columnrulefallback', 'conditionExpression' => 'g1 === null && ((a1 !== null && b1 !== null) || (c1 !== null) || (d1 !== null))', 'formatExpression' => '((a1 !== null && b1 !== null) ? (a1 ~ b1 ~ \' \') : \'\') ~ (c1 !== null ? (c1 ~ \' \') : \'\') ~ (d1 !== null ? d1 : \'\')']));

            $k->addValueExpression($l);
            $m = new BuilderiusModuleCssSetting(['name' => 'columnGap', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $n = new BuilderiusSettingValueExpression(['name' => 'columnGap', 'conditionExpression' => 'a1 !== null || b1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $o = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || b1 !== null', 'formatExpression' => '(b1 in [\'auto\',\'unset\',\'revert\',\'revert-layer\',\'initial\',\'inherit\'] ? b1 : a1 ~ b1)']);

            $n->addDependsOnSettingValueExpression($o);

            $m->addValueExpression($n);
            $p = new BuilderiusModuleCssSetting(['name' => 'columns', 'schema' => ['a1' => ['type' => 'scalar'], 'a3' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $q = new BuilderiusSettingValueExpression(['name' => 'columns', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $q->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || a3 !== null', 'formatExpression' => 'a1 !== null ? a1 : a3']));

            $p->addValueExpression($q);
            $r = new BuilderiusModuleCssSetting(['name' => 'justifySelf', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $r->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'justifySelf', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $s = new BuilderiusModuleCssSetting(['name' => 'gridArea', 'schema' => ['a1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $t = new BuilderiusSettingValueExpression(['name' => 'gridArea', 'conditionExpression' => 'a1 !== null || g1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $t->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || g1 !== null', 'formatExpression' => 'a1 !== null ? a1 : g1']));

            $s->addValueExpression($t);
            $u = new BuilderiusModuleCssSetting(['name' => 'gridRow', 'schema' => ['a1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $v = new BuilderiusSettingValueExpression(['name' => 'gridRow', 'conditionExpression' => 'a1 !== null || g1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $v->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || g1 !== null', 'formatExpression' => 'a1 !== null ? a1 : g1']));

            $u->addValueExpression($v);
            $w = new BuilderiusModuleCssSetting(['name' => 'gridColumn', 'schema' => ['a1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $x = new BuilderiusSettingValueExpression(['name' => 'gridColumn', 'conditionExpression' => 'a1 !== null || g1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $x->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || g1 !== null', 'formatExpression' => 'a1 !== null ? a1 : g1']));

            $w->addValueExpression($x);
            $y = new BuilderiusModuleCssSetting(['name' => 'gridAutoFlow', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $y->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'gridAutoFlow', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $z = new BuilderiusModuleCssSetting(['name' => 'gridAutoRows', 'schema' => ['a1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $aa = new BuilderiusSettingValueExpression(['name' => 'gridAutoRows', 'conditionExpression' => 'a1 !== null || g1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $aa->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || g1 !== null', 'formatExpression' => 'a1 !== null ? a1 : g1']));

            $z->addValueExpression($aa);
            $ba = new BuilderiusModuleCssSetting(['name' => 'gridAutoColumns', 'schema' => ['a1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ca = new BuilderiusSettingValueExpression(['name' => 'gridAutoColumns', 'conditionExpression' => 'a1 !== null || g1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ca->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || g1 !== null', 'formatExpression' => 'a1 !== null ? a1 : g1']));

            $ba->addValueExpression($ca);
            $da = new BuilderiusModuleCssSetting(['name' => 'justifyItems', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $da->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'justifyItems', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $ea = new BuilderiusModuleCssSetting(['name' => 'gridTemplateAreas', 'schema' => ['g1' => ['type' => 'string'], 'v1' => ['type' => 'array'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string']]]]]]);

            $fa = new BuilderiusSettingValueExpression(['name' => 'gridTemplateAreas', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $ga = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'true', 'formatExpression' => 'fallbackGlobal !== null ? fallbackGlobal : (!(fallbackItems in [null, []])  ? join(fallbackItems, \' \') : null)']);
            $ga->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackGlobal', 'conditionExpression' => 'g1 !== null && g1 in [\'none\', \'unset\',\'initial\',\'inherit\',\'revert\',\'revert-layer\']', 'formatExpression' => 'g1']));
            $ga->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackItems', 'contextSource' => 'i1', 'conditionExpression' => 'a1 !== null', 'formatExpression' => '\'"\' ~ a1 ~\'"\'']));

            $fa->addDependsOnSettingValueExpression($ga);

            $ea->addValueExpression($fa);
            $ha = new BuilderiusModuleCssSetting(['name' => 'gridTemplateRows', 'schema' => ['a1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ia = new BuilderiusSettingValueExpression(['name' => 'gridTemplateRows', 'conditionExpression' => 'a1 !== null || g1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ia->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || g1 !== null', 'formatExpression' => 'a1 !== null ? a1 : g1']));

            $ha->addValueExpression($ia);
            $ja = new BuilderiusModuleCssSetting(['name' => 'gridTemplateColumns', 'schema' => ['a1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ka = new BuilderiusSettingValueExpression(['name' => 'gridTemplateColumns', 'conditionExpression' => 'a1 !== null || g1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ka->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || g1 !== null', 'formatExpression' => 'a1 !== null ? a1 : g1']));

            $ja->addValueExpression($ka);

            $lb = new BuilderiusModuleCssSetting(['name' => 'font', 'schema' => ['a1' => ['type' => 'string'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'string'], 'a2' => ['type' => 'mixed'], 'a3' => ['type' => 'string'], 'a4' => ['type' => 'string'], 'a5' => ['type' => 'number'], 'b5' => ['type' => 'string'], 'a6' => ['type' => 'number'], 'b6' => ['type' => 'string'], 'v1' => ['type' => 'array'], 'v2' => ['type' => 'array'], 'v3' => ['type' => 'array'], 'v4' => ['type' => 'array'], 'v5' => ['type' => 'array'], 'v6' => ['type' => 'array']]]);
            $lb->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'fontFamily', 'conditionExpression' => 'v1 !== null || b1 !== null || c1 !== null', 'formatExpression' => 'css_var(v1, (c1 === null ? b1 : c1 ~ \', \' ~ b1))']));
            $lb->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'fontStyle', 'conditionExpression' => 'v2 !== null || a2 !== null', 'formatExpression' => 'css_var(v2, a2)']));
            $lb->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'fontWeight', 'conditionExpression' => 'v3 !== null || a3 !== null', 'formatExpression' => 'css_var(v3, a3)']));
            $lb->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'fontSize', 'conditionExpression' => 'v5 !== null || (b5 in [\'smaller\', \'larger\', \'unset\', \'initial\', \'inherit\']) || (a5 !== null && b5 !== null)', 'formatExpression' => 'css_var(v5, (b5 in [\'smaller\', \'larger\', \'unset\', \'initial\', \'inherit\'] ? b5 : a5 ~ b5))']));
            $lb->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'lineHeight', 'conditionExpression' => 'v6 !== null || (b6 in [\'normal\', \'unset\', \'initial\', \'inherit\']) || (a6 !== null && b6 !== null)', 'formatExpression' => 'css_var(v6, (b6 in [\'normal\', \'unset\', \'initial\', \'inherit\'] ? b6 : a6 ~ b6))']));

            $rb = new BuilderiusModuleCssSetting(['name' => 'modCssVars', 'schema' => ['i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'a2' => ['type' => 'string'], 'b2' => ['type' => 'string'], 'c2' => ['type' => 'string']]]]]]);
            $rb->addValueExpression($g);

            $yb = new BuilderiusModuleCssSetting(['name' => 'mixBlendMode', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $yb->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'mixBlendMode', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $zb = new BuilderiusModuleCssSetting(['name' => 'isolation', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $zb->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'isolation', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $ac = new BuilderiusModuleCssSetting(['name' => 'backdropFilter', 'schema' => ['v1' => ['type' => 'array'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'a2' => ['type' => 'scalar']]]], 'g1' => ['type' => 'string']]]);

            $bc = new BuilderiusSettingValueExpression(['name' => 'backdropFilter', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $cc = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'true', 'formatExpression' => 'fallbackGlobal !== null ? fallbackGlobal : (!(fallbackItems in [null, []])  ? join(fallbackItems, \' \') : null)']);
            $cc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackGlobal', 'conditionExpression' => 'g1 !== null && g1 in [\'none\', \'unset\',\'initial\',\'inherit\']', 'formatExpression' => 'g1']));
            $cc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackItems', 'contextSource' => 'i1', 'conditionExpression' => 'a1 !== null && a2 !== null', 'formatExpression' => 'a1 ~ \'(\' ~ a2 ~ \')\'']));

            $bc->addDependsOnSettingValueExpression($cc);

            $ac->addValueExpression($bc);
            $dc = new BuilderiusModuleCssSetting(['name' => 'filter', 'schema' => ['v1' => ['type' => 'array'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'a2' => ['type' => 'scalar']]]], 'g1' => ['type' => 'string']]]);

            $ec = new BuilderiusSettingValueExpression(['name' => 'filter', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $fc = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'true', 'formatExpression' => 'fallbackGlobal !== null ? fallbackGlobal : (!(fallbackItems in [null, []])  ? join(fallbackItems, \' \') : null)']);
            $fc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackGlobal', 'conditionExpression' => 'g1 !== null && g1 in [\'none\', \'unset\',\'initial\',\'inherit\']', 'formatExpression' => 'g1']));
            $fc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackItems', 'contextSource' => 'i1', 'conditionExpression' => 'a1 !== null && a2 !== null', 'formatExpression' => 'a1 ~ \'(\' ~ a2 ~ \')\'']));

            $ec->addDependsOnSettingValueExpression($fc);

            $dc->addValueExpression($ec);
            $gc = new BuilderiusModuleCssSetting(['name' => 'appearance', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $gc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'appearance', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $hc = new BuilderiusModuleCssSetting(['name' => 'pointerEvents', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $hc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'pointerEvents', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $ic = new BuilderiusModuleCssSetting(['name' => 'objectPosition', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'c1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $jc = new BuilderiusSettingValueExpression(['name' => 'objectPosition', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $jc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'c1 !== null || (v1 !== null && c1 === null && a1 === null && b1 === null && a2 === null && b2 === null)', 'formatExpression' => 'css_var(v1, c1)']));
            $jc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 === null && b1 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'] && a2 === null && b2 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'] && c1 === null && (b1 !== null || b2 !== null)', 'formatExpression' => 'css_var(v1, (b1 === b2 ? b1 : (((b1 === \'left\' && b2 === \'right\') || (b1 === \'right\' && b2 === \'left\') || (b1 === \'top\' && b2 === \'bottom\') || (b1 === \'bottom\' && b2 === \'top\')) ? null : ((b1 !== null ? b1 : \'\') ~ (b1 !== null && b2 !== null ? \' \' : \'\') ~ (b2 !== null ? b2 : \'\')))))']));
            $jc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => '((a1 !== null && !(b1 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'])) || (a2 !== null && !(b2 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\']))) && c1 === null', 'formatExpression' => 'css_var(v1, (((a1 !== null && !(b1 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'])) ? a1 ~ b1 : (b1 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] ? b1 : (b2 !== null ? \'50%\' : \'\')))) ~ ((a2 !== null && !(b2 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'])) ? \' \' ~ a2 ~ b2 : (b2 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] ? \' \' ~ b2 : \'\')))']));

            $ic->addValueExpression($jc);
            $kc = new BuilderiusModuleCssSetting(['name' => 'objectFit', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $kc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'objectFit', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $lc = new BuilderiusModuleCssSetting(['name' => 'aspectRatio', 'schema' => ['a1' => ['type' => 'scalar'], 'a3' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $mc = new BuilderiusSettingValueExpression(['name' => 'aspectRatio', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $mc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || a3 !== null', 'formatExpression' => 'a1 !== null ? a1 : a3']));

            $lc->addValueExpression($mc);
            $nc = new BuilderiusModuleCssSetting(['name' => 'content', 'schema' => ['a1' => ['type' => 'scalar'], 'v1' => ['type' => 'array']]]);
            $nc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'content', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $oc = new BuilderiusModuleCssSetting(['name' => 'scrollBehavior', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $oc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'scrollBehavior', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $pc = new BuilderiusModuleCssSetting(['name' => 'cursor', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $pc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'cursor', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $qc = new BuilderiusModuleCssSetting(['name' => 'opacity', 'schema' => ['a1' => ['type' => 'scalar'], 'v1' => ['type' => 'array']]]);
            $qc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'opacity', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $rc = new BuilderiusModuleCssSetting(['name' => 'transition', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'scalar'], 'c1' => ['type' => 'string'], 'c2' => ['type' => 'array'], 'd1' => ['type' => 'scalar'], 'v1' => ['type' => 'array']]]]]]);

            $sc = new BuilderiusSettingValueExpression(['name' => 'transition', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'none\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $sc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'v1 !== null || a1 !== null || b1 !== null || c1 !== null || d1 !== null', 'formatExpression' => 'css_var(v1, ((a1 !== null ? a1 ~ \' \' : \'\') ~ (b1 !== null ? b1 ~ \'s \' : (d1 !== null) ? \'0s \' : \'\') ~ (c1 !== null ? c1 ~ (c2 !== null ? \'(\' ~ join(c2, \',\') ~ \')\' : \'\') ~ \' \' : \'\') ~ (d1 == null ? \'\' : d1 ~ \'s\')))']));

            $rc->addValueExpression($sc);
            $tc = new BuilderiusModuleCssSetting(['name' => 'boxShadow', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'c1' => ['type' => 'boolean'], 'd1' => ['type' => 'scalar'], 'd2' => ['type' => 'string'], 'e1' => ['type' => 'scalar'], 'e2' => ['type' => 'string'], 'f1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $uc = new BuilderiusSettingValueExpression(['name' => 'boxShadow', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'none\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $uc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'v1 !== null || (a1 !== null && a2 !== null) || (b1 !== null && b2 !== null) || (d1 !== null && d2 !== null) || (e1 !== null && e2 !== null) || f1 !== null', 'formatExpression' => 'css_var(v1, ((c1 === true ? \'inset \' : \'\') ~ ((a1 !== null && b1 !== null) ? a1 ~ b1 ~ \' \' : ((a2 !== null || d1 !== null || e1 !== null) ? \'0 \' : \'\')) ~ ((a2 !== null && b2 !== null) ? a2 ~ b2 ~ \' \' : ((d1 !== null || e1 !== null) ? \'0 \' : \'\')) ~ ((d1 !== null && d2 !== null) ? d1 ~ d2 ~ \' \' : (e1 !== null ? \'0 \' : \'\')) ~ ((e1 !== null && e2 !== null) ? e1 ~ e2 ~ \' \' : \'\') ~ (f1 !== null ? f1 : \'\')))']));

            $tc->addValueExpression($uc);
            $vc = new BuilderiusModuleCssSetting(['name' => 'all', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $vc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'all', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $wc = new BuilderiusModuleCssSetting(['name' => 'stroke', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $wc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'stroke', 'conditionExpression' => 'v1 !== null || a1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $xc = new BuilderiusModuleCssSetting(['name' => 'fill', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $xc->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'fill', 'conditionExpression' => 'v1 !== null || a1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $yc = new BuilderiusModuleCssSetting(['name' => 'backgroundAttachment', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $zc = new BuilderiusSettingValueExpression(['name' => 'backgroundAttachment', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $zc->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));

            $yc->addValueExpression($zc);
            $ad = new BuilderiusModuleCssSetting(['name' => 'backgroundSize', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'c1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $bd = new BuilderiusSettingValueExpression(['name' => 'backgroundSize', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $bd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'c1 !== null || (v1 !== null && c1 === null && a1 === null && b1 === null && a2 === null && b2 === null)', 'formatExpression' => 'css_var(v1, c1)']));
            $bd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 === \'auto\' && b2 === \'auto\' && c1 === null', 'formatExpression' => 'css_var(v1, b1)']));
            $bd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => '((a1 !== null && !(b1 in [null, \'auto\'])) || (a2 !== null && !(b2 in [null, \'auto\']))) && c1 === null', 'formatExpression' => 'css_var(v1, (((a1 !== null && !(b1 in [null, \'auto\'])) ? a1 ~ b1 ~ \' \' : ((a2 !== null && !(b2 in [null, \'auto\'])) || b1 === \'auto\' ? \'auto \' : \'\')) ~ ((a2 !== null && !(b2 in [null, \'auto\'])) ? a2 ~ b2 : (b2 === \'auto\' ? \'auto\' : \'\'))))']));

            $ad->addValueExpression($bd);
            $cd = new BuilderiusModuleCssSetting(['name' => 'backgroundRepeat', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $dd = new BuilderiusSettingValueExpression(['name' => 'backgroundRepeat', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $dd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));

            $cd->addValueExpression($dd);
            $ed = new BuilderiusModuleCssSetting(['name' => 'backgroundPosition', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'mixed'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'c1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $fd = new BuilderiusSettingValueExpression(['name' => 'backgroundPosition', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $fd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'c1 !== null || (v1 !== null && c1 === null && a1 === null && b1 === null && a2 === null && b2 === null)', 'formatExpression' => 'css_var(v1, c1)']));
            $fd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 === null && b1 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'] && a2 === null && b2 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'] && c1 === null && (b1 !== null || b2 !== null)', 'formatExpression' => 'css_var(v1, (b1 === b2 ? b1 : (((b1 === \'left\' && b2 === \'right\') || (b1 === \'right\' && b2 === \'left\') || (b1 === \'top\' && b2 === \'bottom\') || (b1 === \'bottom\' && b2 === \'top\')) ? null : ((b1 !== null ? b1 : \'\') ~ (b1 !== null && b2 !== null ? \' \' : \'\') ~ (b2 !== null ? b2 : \'\')))))']));
            $fd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => '((a1 !== null && !(b1 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'])) || (a2 !== null && !(b2 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\']))) && c1 === null', 'formatExpression' => 'css_var(v1, (((a1 !== null && !(b1 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'])) ? a1 ~ b1 : (b1 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] ? b1 : (b2 !== null ? \'50%\' : \'\')))) ~ ((a2 !== null && !(b2 in [null,\'top\',\'bottom\',\'left\',\'right\',\'center\'])) ? \' \' ~ a2 ~ b2 : (b2 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] ? \' \' ~ b2 : \'\')))']));

            $ed->addValueExpression($fd);
            $gd = new BuilderiusModuleCssSetting(['name' => 'backgroundOrigin', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $hd = new BuilderiusSettingValueExpression(['name' => 'backgroundOrigin', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $hd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));

            $gd->addValueExpression($hd);
            $id = new BuilderiusModuleCssSetting(['name' => 'backgroundImage', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'scalar'], 'd1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['id' => ['type' => 'integer'], 'pos' => ['type' => 'integer'], 'code' => ['type' => 'string']]]], 'e1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $jd = new BuilderiusSettingValueExpression(['name' => 'backgroundImage', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $jd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 in [\'none\', null]', 'formatExpression' => 'css_var(v1, b1)']));
            $jd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 === \'image\' && a1 !== null', 'formatExpression' => 'css_var(v1, (\'url("\' ~ a1 ~ \'")\'))']));
            $jd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 in [\'linear-gradient\', \'repeating-linear-gradient\'] && c1 !== null && d1 !== null && !is_empty(d1)', 'formatExpression' => 'css_var(v1, (b1 ~ \'(\' ~ c1 ~ \'deg, \' ~ bg_img_gradient(d1) ~ \')\'))']));
            $jd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 in [\'radial-gradient\', \'repeating-radial-gradient\'] && e1 !== null && d1 !== null && !is_empty(d1)', 'formatExpression' => 'css_var(v1, (b1 ~ \'(\' ~ e1 ~ \', \' ~ bg_img_gradient(d1) ~ \')\'))']));
            $jd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 === \'image\' && a1 === null', 'formatExpression' => 'css_var(v1, null)']));
            $jd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 in [\'linear-gradient\', \'repeating-linear-gradient\'] && (c1 === null || d1 === null || is_empty(d1))', 'formatExpression' => 'css_var(v1, null)']));
            $jd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'b1 in [\'radial-gradient\', \'repeating-radial-gradient\'] && (e1 === null || d1 === null || is_empty(d1))', 'formatExpression' => 'css_var(v1, null)']));

            $id->addValueExpression($jd);
            $kd = new BuilderiusModuleCssSetting(['name' => 'backgroundClip', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]]]]);

            $ld = new BuilderiusSettingValueExpression(['name' => 'backgroundClip', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);

            $md = new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']);

            $ld->addDependsOnSettingValueExpression($md);
            $ld->setName('-webkitBackgroundClip');
            $nd = new BuilderiusSettingValueExpression(['name' => 'backgroundClip', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'unset\', \'revert\', \'revert-layer\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $nd->addDependsOnSettingValueExpression($md);

            $kd->addValueExpression($ld);
            $kd->addValueExpression($nd);
            $od = new BuilderiusModuleCssSetting(['name' => 'backgroundColor', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $od->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'backgroundColor', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $pd = new BuilderiusModuleCssSetting(['name' => 'outline', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'string'], 'd1' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $qd = new BuilderiusSettingValueExpression(['name' => 'outline', 'conditionExpression' => 'v1 !== null || outlinefallback !== null', 'formatExpression' => 'css_var(v1, outlinefallback)']);
            $qd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'outlinefallback', 'conditionExpression' => 'g1 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g1']));
            $qd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'outlinefallback', 'conditionExpression' => 'g1 === null && ((a1 !== null && b1 !== null) || (c1 !== null) || (d1 !== null))', 'formatExpression' => '((a1 !== null && b1 !== null) ? (a1 ~ b1 ~ \' \') : \'\') ~ (c1 !== null ? (c1 ~ \' \') : \'\') ~ (d1 !== null ? d1 : \'\')']));

            $pd->addValueExpression($qd);
            $rd = new BuilderiusModuleCssSetting(['name' => 'borderRadius', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'scalar'], 'd1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'c2' => ['type' => 'scalar'], 'd2' => ['type' => 'string'], 'a3' => ['type' => 'scalar'], 'b3' => ['type' => 'string'], 'c3' => ['type' => 'scalar'], 'd3' => ['type' => 'string'], 'a4' => ['type' => 'scalar'], 'b4' => ['type' => 'string'], 'c4' => ['type' => 'scalar'], 'd4' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'g2' => ['type' => 'string'], 'g3' => ['type' => 'string'], 'g4' => ['type' => 'string'], 'v1' => ['type' => 'array'], 'v2' => ['type' => 'array'], 'v3' => ['type' => 'array'], 'v4' => ['type' => 'array']]]);

            $sd = new BuilderiusSettingValueExpression(['name' => 'borderTopLeftRadius', 'conditionExpression' => 'v1 !== null || topleftradiusfallback !== null', 'formatExpression' => 'css_var(v1, topleftradiusfallback)']);
            $sd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'topleftradiusfallback', 'conditionExpression' => 'g1 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g1']));
            $sd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'topleftradiusfallback', 'conditionExpression' => 'g1 === null && ((a1 !== null && b1 !== null) || (c1 !== null && d1 !== null))', 'formatExpression' => '(a1 === c1 && b1 === d1) ? a1 ~ b1 : (((a1 !== null && b1 !== null) ? a1 ~ b1 ~ \' \' : \'\') ~ ((c1 !== null && d1 !== null) ? c1 ~ d1 ~ \' \' : \'\'))']));
            $td = new BuilderiusSettingValueExpression(['name' => 'borderTopRightRadius', 'conditionExpression' => 'v2 !== null || toprightradiusfallback !== null', 'formatExpression' => 'css_var(v2, toprightradiusfallback)']);
            $td->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'toprightradiusfallback', 'conditionExpression' => 'g2 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g2']));
            $td->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'toprightradiusfallback', 'conditionExpression' => 'g2 === null && ((a2 !== null && b2 !== null) || (c2 !== null && d2 !== null))', 'formatExpression' => '(a2 === c2 && b2 === d2) ? a2 ~ b2 : (((a2 !== null && b2 !== null) ? a2 ~ b2 ~ \' \' : \'\') ~ ((c2 !== null && d2 !== null) ? c2 ~ d2 ~ \' \' : \'\'))']));
            $ud = new BuilderiusSettingValueExpression(['name' => 'borderBottomLeftRadius', 'conditionExpression' => 'v3 !== null || bottomleftradiusfallback !== null', 'formatExpression' => 'css_var(v3, bottomleftradiusfallback)']);
            $ud->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'bottomleftradiusfallback', 'conditionExpression' => 'g3 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g3']));
            $ud->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'bottomleftradiusfallback', 'conditionExpression' => 'g3 === null && ((a3 !== null && b3 !== null) || (c3 !== null && d3 !== null))', 'formatExpression' => '(a3 === c3 && b3 === d3) ? a3 ~ b3 : (((a3 !== null && b3 !== null) ? a3 ~ b3 ~ \' \' : \'\') ~ ((c3 !== null && d3 !== null) ? c3 ~ d3 ~ \' \' : \'\'))']));
            $vd = new BuilderiusSettingValueExpression(['name' => 'borderBottomRightRadius', 'conditionExpression' => 'v4 !== null || bottomrightradiusfallback !== null', 'formatExpression' => 'css_var(v4, bottomrightradiusfallback)']);
            $vd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'bottomrightradiusfallback', 'conditionExpression' => 'g4 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g4']));
            $vd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'bottomrightradiusfallback', 'conditionExpression' => 'g4 === null && ((a4 !== null && b4 !== null) || (c4 !== null && d4 !== null))', 'formatExpression' => '(a4 === c4 && b4 === d4) ? a4 ~ b4 : (((a4 !== null && b4 !== null) ? a4 ~ b4 ~ \' \' : \'\') ~ ((c4 !== null && d4 !== null) ? c4 ~ d4 ~ \' \' : \'\'))']));

            $rd->addValueExpression($sd);
            $rd->addValueExpression($td);
            $rd->addValueExpression($ud);
            $rd->addValueExpression($vd);
            $wd = new BuilderiusModuleCssSetting(['name' => 'border', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'string'], 'd1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'c2' => ['type' => 'string'], 'd2' => ['type' => 'string'], 'a3' => ['type' => 'scalar'], 'b3' => ['type' => 'string'], 'c3' => ['type' => 'string'], 'd3' => ['type' => 'string'], 'a4' => ['type' => 'scalar'], 'b4' => ['type' => 'string'], 'c4' => ['type' => 'string'], 'd4' => ['type' => 'string'], 'v1' => ['type' => 'array'], 'v2' => ['type' => 'array'], 'v3' => ['type' => 'array'], 'v4' => ['type' => 'array'], 'g1' => ['type' => 'string'], 'g2' => ['type' => 'string'], 'g3' => ['type' => 'string'], 'g4' => ['type' => 'string']]]);

            $xd = new BuilderiusSettingValueExpression(['name' => 'borderTop', 'conditionExpression' => 'v1 !== null || bordertopfallback !== null', 'formatExpression' => 'css_var(v1, bordertopfallback)']);
            $xd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'bordertopfallback', 'conditionExpression' => 'g1 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g1']));
            $xd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'bordertopfallback', 'conditionExpression' => 'g1 === null && ((a1 !== null && b1 !== null) || (c1 !== null) || (d1 !== null))', 'formatExpression' => '((a1 !== null && b1 !== null) ? (a1 ~ b1 ~ \' \') : \'\') ~ (c1 !== null ? (c1 ~ \' \') : \'\') ~ (d1 !== null ? d1 : \'\')']));
            $yd = new BuilderiusSettingValueExpression(['name' => 'borderBottom', 'conditionExpression' => 'v2 !== null || borderbottomfallback !== null', 'formatExpression' => 'css_var(v2, borderbottomfallback)']);
            $yd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'borderbottomfallback', 'conditionExpression' => 'g2 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g2']));
            $yd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'borderbottomfallback', 'conditionExpression' => 'g2 === null && ((a2 !== null && b2 !== null) || (c2 !== null) || (d2 !== null))', 'formatExpression' => '((a2 !== null && b2 !== null) ? (a2 ~ b2 ~ \' \') : \'\') ~ (c2 !== null ? (c2 ~ \' \') : \'\') ~ (d2 !== null ? d2 : \'\')']));
            $zd = new BuilderiusSettingValueExpression(['name' => 'borderLeft', 'conditionExpression' => 'v3 !== null || borderleftfallback !== null', 'formatExpression' => 'css_var(v3, borderleftfallback)']);
            $zd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'borderleftfallback', 'conditionExpression' => 'g3 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g3']));
            $zd->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'borderleftfallback', 'conditionExpression' => 'g3 === null && ((a3 !== null && b3 !== null) || (c3 !== null) || (d3 !== null))', 'formatExpression' => '((a3 !== null && b3 !== null) ? (a3 ~ b3 ~ \' \') : \'\') ~ (c3 !== null ? (c3 ~ \' \') : \'\') ~ (d3 !== null ? d3 : \'\')']));
            $ae = new BuilderiusSettingValueExpression(['name' => 'borderRight', 'conditionExpression' => 'v4 !== null || borderrightfallback !== null', 'formatExpression' => 'css_var(v4, borderrightfallback)']);
            $ae->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'borderrightfallback', 'conditionExpression' => 'g4 in [\'unset\', \'inherit\', \'initial\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g4']));
            $ae->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'borderrightfallback', 'conditionExpression' => 'g4 === null && ((a4 !== null && b4 !== null) || (c4 !== null) || (d4 !== null))', 'formatExpression' => '((a4 !== null && b4 !== null) ? (a4 ~ b4 ~ \' \') : \'\') ~ (c4 !== null ? (c4 ~ \' \') : \'\') ~ (d4 !== null ? d4 : \'\')']));

            $wd->addValueExpression($xd);
            $wd->addValueExpression($yd);
            $wd->addValueExpression($zd);
            $wd->addValueExpression($ae);
            $be = new BuilderiusModuleCssSetting(['name' => 'listStyle', 'schema' => ['a1' => ['type' => 'string'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'string', 'validators' => [0 => ['type' => 'image']]], 'v1' => ['type' => 'array']]]);

            $ce = new BuilderiusSettingValueExpression(['name' => 'listStyle', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ce->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || b1 !== null || c1 !== null', 'formatExpression' => '(!(a1 in [null, \'custom\']) ? a1 ~ \' \' : \'\') ~ (b1 !== null ? b1 ~ \' \' : \'\') ~ (c1 !== null ? \'url("\' ~ c1 ~ \'")\' : \'\')']));

            $be->addValueExpression($ce);
            $de = new BuilderiusModuleCssSetting(['name' => 'textShadow', 'schema' => ['g1' => ['type' => 'string'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'd1' => ['type' => 'scalar'], 'd2' => ['type' => 'string'], 'f1' => ['type' => 'string', 'validators' => [0 => ['type' => 'color']]], 'v1' => ['type' => 'array']]]]]]);

            $ee = new BuilderiusSettingValueExpression(['name' => 'textShadow', 'conditionExpression' => 'true', 'formatExpression' => 'g1 in [\'inherit\', \'initial\', \'revert\', \'revert-layer\', \'unset\'] ? g1 : (!(items in [null, []]) ? join(items, \',\') : null)']);
            $ee->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'items', 'contextSource' => 'i1', 'conditionExpression' => 'v1 !== null || (a1 !== null && a2 !== null && b1 !== null && b2 !== null)', 'formatExpression' => 'css_var(v1, (((a1 !== null && b1 !== null && a2 !== null && b2 !== null) ? (a1 ~ b1 ~ \' \' ~ a2 ~ b2 ~ \' \'  ~ ((d1 !== null && d2 !== null) ? d1 ~ d2 ~ \' \' : \'\') ~ (f1 !== null ? f1 : \'\') ) : null)))']));

            $de->addValueExpression($ee);
            $fe = new BuilderiusModuleCssSetting(['name' => 'userSelect', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $fe->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'userSelect', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $ge = new BuilderiusModuleCssSetting(['name' => 'overflowWrap', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $ge->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'overflowWrap', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $he = new BuilderiusModuleCssSetting(['name' => 'wordBreak', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $he->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'wordBreak', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $ie = new BuilderiusModuleCssSetting(['name' => 'wordSpacing', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $je = new BuilderiusSettingValueExpression(['name' => 'wordSpacing', 'conditionExpression' => 'fallback !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $je->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || b1 in [\'normal\', \'inherit\', \'initial\', \'revert\', \'revert-layer\', \'unset\']', 'formatExpression' => '(b1 in [\'normal\', \'inherit\', \'initial\', \'revert\', \'revert-layer\', \'unset\']) ? b1 : a1 ~ b1']));

            $ie->addValueExpression($je);
            $ke = new BuilderiusModuleCssSetting(['name' => 'whiteSpace', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $ke->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'whiteSpace', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $le = new BuilderiusModuleCssSetting(['name' => 'textOverflow', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $le->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'textOverflow', 'conditionExpression' => 'a1 in [\'clip\',\'ellipsis\',\'inherit\',\'initial\', \'revert\', \'revert-layer\',\'unset\'] || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $me = new BuilderiusModuleCssSetting(['name' => 'textIndent', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ne = new BuilderiusSettingValueExpression(['name' => 'textIndent', 'conditionExpression' => 'fallback !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ne->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || b1 in [\'inherit\', \'initial\', \'revert\', \'revert-layer\', \'unset\']', 'formatExpression' => '(b1 in [\'inherit\', \'initial\', \'revert\', \'revert-layer\', \'unset\']) ? b1 : a1 ~ b1']));

            $me->addValueExpression($ne);
            $oe = new BuilderiusModuleCssSetting(['name' => 'letterSpacing', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $pe = new BuilderiusSettingValueExpression(['name' => 'letterSpacing', 'conditionExpression' => 'fallback !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $pe->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || b1 in [\'inherit\', \'initial\', \'revert\', \'revert-layer\', \'unset\']', 'formatExpression' => '(b1 in [\'inherit\', \'initial\', \'revert\', \'revert-layer\', \'unset\']) ? b1 : a1 ~ b1']));

            $oe->addValueExpression($pe);
            $qe = new BuilderiusModuleCssSetting(['name' => 'textTransform', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $qe->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'textTransform', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $re = new BuilderiusModuleCssSetting(['name' => 'textDecoration', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $re->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'textDecoration', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $se = new BuilderiusModuleCssSetting(['name' => 'textAlign', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $se->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'textAlign', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $te = new BuilderiusModuleCssSetting(['name' => 'color', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $te->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'color', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $ue = new BuilderiusModuleCssSetting(['name' => 'clipPath', 'schema' => ['a1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'v1' => ['type' => 'array']]]);

            $ve = new BuilderiusSettingValueExpression(['name' => 'clipPath', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ve->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 in [\'inset\', \'polygon\', \'circle\', \'ellipse\', \'path\', \'url\'] && a2 !== null', 'formatExpression' => 'a1 ~ \'(\' ~ a2 ~ \')\'']));
            $ve->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null && !(a1 in [\'inset\', \'polygon\', \'circle\', \'ellipse\', \'path\', \'url\'])', 'formatExpression' => 'a1']));

            $ue->addValueExpression($ve);
            $we = new BuilderiusModuleCssSetting(['name' => 'perspective', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $xe = new BuilderiusSettingValueExpression(['name' => 'perspective', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $xe->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || b1 in [\'none\',\'inherit\',\'initial\',\'revert\',\'revert-layer\',\'unset\']', 'formatExpression' => 'b1 in [\'none\',\'inherit\',\'initial\',\'revert\',\'revert-layer\',\'unset\'] ? b1 : a1 ~ b1']));

            $we->addValueExpression($xe);
            $ye = new BuilderiusModuleCssSetting(['name' => 'transformOrigin', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ze = new BuilderiusSettingValueExpression(['name' => 'transformOrigin', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ze->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'g1 in [\'top\',\'bottom\',\'left\',\'right\',\'center\', \'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g1']));
            $ze->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null && b1 !== null && a2 !== null && b2 !== null && g1 === null', 'formatExpression' => 'a1 ~ b1 ~ \' \' ~ a2 ~ b2']));
            $ze->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null && b1 !== null && a2 == null && b2 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] && g1 === null', 'formatExpression' => 'a1 ~ b1 ~ \' \' ~ b2']));
            $ze->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 == null && b1 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] && a2 != null && b2 !== null && g1 === null', 'formatExpression' => 'b1 ~ \' \' ~ a2 ~ b2']));
            $ze->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'b1 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] && b2 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] && b1 !== b2 && g1 === null', 'formatExpression' => 'b1 ~ \' \' ~ b2']));
            $ze->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'b1 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] && b2 in [\'top\',\'bottom\',\'left\',\'right\',\'center\'] && b1 == b2 && g1 === null', 'formatExpression' => 'b1']));

            $ye->addValueExpression($ze);
            $af = new BuilderiusModuleCssSetting(['name' => 'transform', 'schema' => ['v1' => ['type' => 'array'], 'i1' => ['type' => 'array', 'of' => ['type' => 'object', 'shape' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'c1' => ['type' => 'string']]]], 'g1' => ['type' => 'string']]]);

            $bf = new BuilderiusSettingValueExpression(['name' => 'transform', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $cf = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'true', 'formatExpression' => 'fallbackGlobal !== null ? fallbackGlobal : (!(fallbackItems in [null, []])  ? join(fallbackItems, \' \') : null)']);
            $cf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackGlobal', 'conditionExpression' => 'g1 !== null && g1 in [\'none\', \'unset\',\'initial\',\'inherit\']', 'formatExpression' => 'g1']));
            $cf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallbackItems', 'contextSource' => 'i1', 'conditionExpression' => '(c1 in [\'translateX\',\'translateY\',\'translateZ\',\'rotate\',\'rotateX\',\'rotateY\',\'rotateZ\',\'skewX\',\'skewY\',\'perspective\'] && a1 !== null && b1 !== null) || (c1 in [\'scaleX\',\'scaleY\',\'scaleZ\'] && a1 !== null)', 'formatExpression' => 'c1 in [\'scaleX\',\'scaleY\',\'scaleZ\'] ? c1 ~ \'(\' ~ a1 ~ \')\' : c1 ~ \'(\' ~ a1 ~ b1 ~ \')\'']));

            $bf->addDependsOnSettingValueExpression($cf);
            $bf->setName('-msTransform');
            $df = new BuilderiusSettingValueExpression(['name' => 'transform', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $df->addDependsOnSettingValueExpression($cf);
            $df->setName('-webkitTransform');
            $ef = new BuilderiusSettingValueExpression(['name' => 'transform', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ef->addDependsOnSettingValueExpression($cf);

            $af->addValueExpression($bf);
            $af->addValueExpression($df);
            $af->addValueExpression($ef);
            $ff = new BuilderiusModuleCssSetting(['name' => 'minHeight', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $gf = new BuilderiusSettingValueExpression(['name' => 'minHeight', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $gf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'none\', \'max-content\', \'min-content\', \'fit-content\', \'fill-available\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b1 in [\'none\', \'max-content\', \'min-content\', \'fit-content\', \'fill-available\', \'unset\', \'initial\', \'inherit\'] ? b1 : a1 ~ b1']));
            $hf = new BuilderiusSettingValueExpression(['name' => 'maxHeight', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $hf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'none\', \'max-content\', \'min-content\', \'fit-content\', \'fill-available\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b1 in [\'none\', \'max-content\', \'min-content\', \'fit-content\', \'fill-available\', \'unset\', \'initial\', \'inherit\'] ? b1 : a1 ~ b1']));

            $ff->addValueExpression($gf);
            $ff->setName('maxHeight');
            $ff->setLabel('Max Height');
            $ff->setSortOrder(8);
            $ff->resetValues();
            $ff->setValueExpressions([0 => $hf]);
            $if = new BuilderiusModuleCssSetting(['name' => 'minHeight', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $if->addValueExpression($gf);
            $jf = new BuilderiusModuleCssSetting(['name' => 'width', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $kf = new BuilderiusSettingValueExpression(['name' => 'width', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $kf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'] ? b1 : a1 ~ b1']));
            $lf = new BuilderiusSettingValueExpression(['name' => 'height', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $lf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'] ? b1 : a1 ~ b1']));

            $jf->addValueExpression($kf);
            $jf->setName('height');
            $jf->setLabel('Height');
            $jf->setSortOrder(6);
            $jf->setValueExpressions([0 => $lf]);
            $mf = new BuilderiusModuleCssSetting(['name' => 'minWidth', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $nf = new BuilderiusSettingValueExpression(['name' => 'minWidth', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $nf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'none\', \'max-content\', \'min-content\', \'fit-content\', \'fill-available\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b1 in [\'none\', \'max-content\', \'min-content\', \'fit-content\', \'fill-available\', \'unset\', \'initial\', \'inherit\'] ? b1 : a1 ~ b1']));
            $of = new BuilderiusSettingValueExpression(['name' => 'maxWidth', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $of->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'] ? b1 : a1 ~ b1']));

            $mf->addValueExpression($nf);
            $mf->setName('maxWidth');
            $mf->setLabel('Max Width');
            $mf->setSortOrder(5);
            $mf->resetValues();
            $mf->setValueExpressions([0 => $of]);
            $pf = new BuilderiusModuleCssSetting(['name' => 'minWidth', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $pf->addValueExpression($nf);
            $qf = new BuilderiusModuleCssSetting(['name' => 'width', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $qf->addValueExpression($kf);
            $rf = new BuilderiusModuleCssSetting(['name' => 'padding', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'a3' => ['type' => 'scalar'], 'b3' => ['type' => 'string'], 'a4' => ['type' => 'scalar'], 'b4' => ['type' => 'string'], 'v1' => ['type' => 'array'], 'v2' => ['type' => 'array'], 'v3' => ['type' => 'array'], 'v4' => ['type' => 'array']]]);

            $sf = new BuilderiusSettingValueExpression(['name' => 'paddingTop', 'conditionExpression' => 'v1 !== null || paddingtopfallback !== null', 'formatExpression' => 'css_var(v1, paddingtopfallback)']);
            $sf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'paddingtopfallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'])', 'formatExpression' => 'b1 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'] ? b1 : a1 ~ b1']));
            $tf = new BuilderiusSettingValueExpression(['name' => 'paddingRight', 'conditionExpression' => 'v2 !== null || paddingrightfallback !== null', 'formatExpression' => 'css_var(v2, paddingrightfallback)']);
            $tf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'paddingrightfallback', 'conditionExpression' => '(a2 !== null && b2 !== null) || (a2 === null && b2 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'])', 'formatExpression' => 'b2 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'] ? b2 : a2 ~ b2']));
            $uf = new BuilderiusSettingValueExpression(['name' => 'paddingBottom', 'conditionExpression' => 'v3 !== null || paddingbottomfallback !== null', 'formatExpression' => 'css_var(v3, paddingbottomfallback)']);
            $uf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'paddingbottomfallback', 'conditionExpression' => '(a3 !== null && b3 !== null) || (a3 === null && b3 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'])', 'formatExpression' => 'b3 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'] ? b3 : a3 ~ b3']));
            $vf = new BuilderiusSettingValueExpression(['name' => 'paddingLeft', 'conditionExpression' => 'v4 !== null || paddingleftfallback !== null', 'formatExpression' => 'css_var(v4, paddingleftfallback)']);
            $vf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'paddingleftfallback', 'conditionExpression' => '(a4 !== null && b4 !== null) || (a4 === null && b4 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'])', 'formatExpression' => 'b4 in [\'unset\', \'initial\', \'inherit\', \'revert\', \'revert-layer\'] ? b4 : a4 ~ b4']));

            $rf->addValueExpression($sf);
            $rf->addValueExpression($tf);
            $rf->addValueExpression($uf);
            $rf->addValueExpression($vf);
            $wf = new BuilderiusModuleCssSetting(['name' => 'margin', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'a3' => ['type' => 'scalar'], 'b3' => ['type' => 'string'], 'a4' => ['type' => 'scalar'], 'b4' => ['type' => 'string'], 'v1' => ['type' => 'array'], 'v2' => ['type' => 'array'], 'v3' => ['type' => 'array'], 'v4' => ['type' => 'array']]]);

            $xf = new BuilderiusSettingValueExpression(['name' => 'marginTop', 'conditionExpression' => 'v1 !== null || margintopfallback !== null', 'formatExpression' => 'css_var(v1, margintopfallback)']);
            $xf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'margintopfallback', 'conditionExpression' => '(a1 !== null && b1 !== null) || (a1 === null && b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b1 in [\'auto\', \'unset\', \'initial\', \'inherit\'] ? b1 : a1 ~ b1']));
            $yf = new BuilderiusSettingValueExpression(['name' => 'marginRight', 'conditionExpression' => 'v2 !== null || marginrightfallback !== null', 'formatExpression' => 'css_var(v2, marginrightfallback)']);
            $yf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'marginrightfallback', 'conditionExpression' => '(a2 !== null && b2 !== null) || (a2 === null && b2 in [\'auto\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b2 in [\'auto\', \'unset\', \'initial\', \'inherit\'] ? b2 : a2 ~ b2']));
            $zf = new BuilderiusSettingValueExpression(['name' => 'marginBottom', 'conditionExpression' => 'v3 !== null || marginbottomfallback !== null', 'formatExpression' => 'css_var(v3, marginbottomfallback)']);
            $zf->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'marginbottomfallback', 'conditionExpression' => '(a3 !== null && b3 !== null) || (a3 === null && b3 in [\'auto\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b3 in [\'auto\', \'unset\', \'initial\', \'inherit\'] ? b3 : a3 ~ b3']));
            $ag = new BuilderiusSettingValueExpression(['name' => 'marginLeft', 'conditionExpression' => 'v4 !== null || marginleftfallback !== null', 'formatExpression' => 'css_var(v4, marginleftfallback)']);
            $ag->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'marginleftfallback', 'conditionExpression' => '(a4 !== null && b4 !== null) || (a4 === null && b4 in [\'auto\', \'unset\', \'initial\', \'inherit\'])', 'formatExpression' => 'b4 in [\'auto\', \'unset\', \'initial\', \'inherit\'] ? b4 : a4 ~ b4']));

            $wf->addValueExpression($xf);
            $wf->addValueExpression($yf);
            $wf->addValueExpression($zf);
            $wf->addValueExpression($ag);
            $bg = new BuilderiusModuleCssSetting(['name' => 'clear', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $bg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'clear', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $cg = new BuilderiusModuleCssSetting(['name' => 'float', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $cg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'float', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $dg = new BuilderiusModuleCssSetting(['name' => 'overflow', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $dg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'overflow', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $eg = new BuilderiusModuleCssSetting(['name' => 'visibility', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $eg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'visibility', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $fg = new BuilderiusModuleCssSetting(['name' => 'boxSizing', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $fg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'boxSizing', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $gg = new BuilderiusModuleCssSetting(['name' => 'zIndex', 'schema' => ['a1' => ['type' => 'scalar'], 'v1' => ['type' => 'array']]]);
            $gg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'zIndex', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $hg = new BuilderiusModuleCssSetting(['name' => 'top', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ig = new BuilderiusSettingValueExpression(['name' => 'top', 'conditionExpression' => 'a1 !== null || b1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ig->addDependsOnSettingValueExpression($o);
            $jg = new BuilderiusSettingValueExpression(['name' => 'left', 'conditionExpression' => 'a1 !== null || b1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $jg->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || b1 !== null', 'formatExpression' => '(b1 in [\'auto\',\'unset\',\'revert\',\'revert-layer\',\'initial\',\'inherit\'] ? b1 : a1 ~ b1)']));

            $hg->addValueExpression($ig);
            $hg->setName('left');
            $hg->setLabel('Left');
            $hg->setSortOrder(6);
            $hg->setValueExpressions([0 => $jg]);
            $kg = new BuilderiusModuleCssSetting(['name' => 'top', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $lg = new BuilderiusSettingValueExpression(['name' => 'bottom', 'conditionExpression' => 'a1 !== null || b1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $lg->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || b1 !== null', 'formatExpression' => '(b1 in [\'auto\',\'unset\',\'revert\',\'revert-layer\',\'initial\',\'inherit\'] ? b1 : a1 ~ b1)']));

            $kg->addValueExpression($ig);
            $kg->setName('bottom');
            $kg->setLabel('Bottom');
            $kg->setSortOrder(5);
            $kg->setValueExpressions([0 => $lg]);
            $mg = new BuilderiusModuleCssSetting(['name' => 'top', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ng = new BuilderiusSettingValueExpression(['name' => 'right', 'conditionExpression' => 'a1 !== null || b1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ng->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || b1 !== null', 'formatExpression' => '(b1 in [\'auto\',\'unset\',\'revert\',\'revert-layer\',\'initial\',\'inherit\'] ? b1 : a1 ~ b1)']));

            $mg->addValueExpression($ig);
            $mg->setName('right');
            $mg->setLabel('Right');
            $mg->setSortOrder(4);
            $mg->setValueExpressions([0 => $ng]);
            $og = new BuilderiusModuleCssSetting(['name' => 'top', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $og->addValueExpression($ig);
            $pg = new BuilderiusModuleCssSetting(['name' => 'inset', 'schema' => ['a1' => ['type' => 'scalar'], 'a3' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $qg = new BuilderiusSettingValueExpression(['name' => 'inset', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $qg->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || a3 !== null', 'formatExpression' => 'a1 !== null ? a1 : a3']));

            $pg->addValueExpression($qg);
            $rg = new BuilderiusModuleCssSetting(['name' => 'position', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $rg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'position', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $sg = new BuilderiusModuleCssSetting(['name' => 'contentVisibility', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $sg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'contentVisibility', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $tg = new BuilderiusModuleCssSetting(['name' => 'contain', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $tg->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'contain', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $ug = new BuilderiusModuleCssSetting(['name' => 'alignSelf', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $vg = new BuilderiusSettingValueExpression(['name' => '-msFlexItemAlign', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $vg->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null', 'formatExpression' => 'a1 == \'flex-start\' ? \'start\' : (a1 == \'flex-end\' ? \'end\' : a1)']));

            $ug->addValueExpression($vg);
            $ug->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'alignSelf', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $wg = new BuilderiusModuleCssSetting(['name' => 'flexBasis', 'schema' => ['a1' => ['type' => 'scalar'], 'a3' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $xg = new BuilderiusSettingValueExpression(['name' => 'flexBasis', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $yg = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || a3 !== null', 'formatExpression' => 'a1 !== null ? a1 : a3']);

            $xg->addDependsOnSettingValueExpression($yg);
            $xg->setName('-msFlexPreferredSize');
            $zg = new BuilderiusSettingValueExpression(['name' => 'flexBasis', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $zg->addDependsOnSettingValueExpression($yg);

            $wg->addValueExpression($xg);
            $wg->addValueExpression($zg);
            $ah = new BuilderiusModuleCssSetting(['name' => 'flexShrink', 'schema' => ['a1' => ['type' => 'scalar'], 'a3' => ['type' => 'string'], 'v1' => ['type' => 'array']], 'showIf' => true]);

            $bh = new BuilderiusSettingValueExpression(['name' => 'flexShrink', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $ch = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || a3 !== null', 'formatExpression' => 'a1 !== null ? a1 : a3']);

            $bh->addDependsOnSettingValueExpression($ch);
            $bh->setName('-msFlexNegative');
            $dh = new BuilderiusSettingValueExpression(['name' => 'flexShrink', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $dh->addDependsOnSettingValueExpression($ch);

            $ah->addValueExpression($bh);
            $ah->addValueExpression($dh);
            $eh = new BuilderiusModuleCssSetting(['name' => 'flexGrow', 'schema' => ['a1' => ['type' => 'scalar'], 'a3' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $fh = new BuilderiusSettingValueExpression(['name' => 'flexGrow', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);

            $gh = new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null || a3 !== null', 'formatExpression' => 'a1 !== null ? a1 : a3']);

            $fh->addDependsOnSettingValueExpression($gh);
            $fh->setName('-msFlexPositive');
            $hh = new BuilderiusSettingValueExpression(['name' => 'flexGrow', 'conditionExpression' => 'a1 !== null || a3 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $hh->addDependsOnSettingValueExpression($gh);

            $eh->addValueExpression($fh);
            $eh->addValueExpression($hh);
            $ih = new BuilderiusModuleCssSetting(['name' => 'order', 'schema' => ['a1' => ['type' => 'scalar'], 'v1' => ['type' => 'array']]]);

            $jh = new BuilderiusSettingValueExpression(['name' => 'order', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']);
            $jh->setName('-msFlexOrder');

            $ih->addValueExpression($jh);
            $ih->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'order', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $kh = new BuilderiusModuleCssSetting(['name' => 'gap', 'schema' => ['a1' => ['type' => 'scalar'], 'b1' => ['type' => 'string'], 'a2' => ['type' => 'scalar'], 'b2' => ['type' => 'string'], 'g1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $lh = new BuilderiusSettingValueExpression(['name' => 'gap', 'conditionExpression' => 'v1 !== null || fallback !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $lh->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'g1 !== null && g1 in [\'unset\',\'initial\',\'inherit\', \'revert\', \'revert-layer\']', 'formatExpression' => 'g1']));
            $lh->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'g1 === null && (a1 !== null && b1 !== null) || (a2 !== null && b2 !== null)', 'formatExpression' => '((a1 !== null && b1 !== null) && (a2 !== null && b2 !== null)) ? a1 ~ b1 ~ \' \' ~ a2 ~ b2 : ((a1 !== null && b1 !== null) ? a1 ~ b1 : a2 ~ b2)']));

            $kh->addValueExpression($lh);
            $mh = new BuilderiusModuleCssSetting(['name' => 'alignItems', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $nh = new BuilderiusSettingValueExpression(['name' => '-msFlexAlign', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $nh->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null', 'formatExpression' => 'a1 == \'flex-start\' ? \'start\' : (a1 == \'flex-end\' ? \'end\' : a1)']));

            $mh->addValueExpression($nh);
            $mh->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'alignItems', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $oh = new BuilderiusModuleCssSetting(['name' => 'alignContent', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $ph = new BuilderiusSettingValueExpression(['name' => '-msFlexLinePack', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $ph->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null', 'formatExpression' => 'a1 == \'flex-start\' ? \'start\' : (a1 == \'flex-end\' ? \'end\' : (a1 == \'space-between\' ? \'justify\' : (a1 == \'space-around\' ? \'distribute\' : a1)))']));

            $oh->addValueExpression($ph);
            $oh->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'alignContent', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $qh = new BuilderiusModuleCssSetting(['name' => 'justifyContent', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $rh = new BuilderiusSettingValueExpression(['name' => '-msFlexPack', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, fallback)']);
            $rh->addDependsOnSettingValueExpression(new BuilderiusSettingValueExpression(['name' => 'fallback', 'conditionExpression' => 'a1 !== null', 'formatExpression' => 'a1 == \'flex-start\' ? \'start\' : (a1 == \'flex-end\' ? \'end\' : (a1 == \'space-between\' ? \'justify\' : (a1 == \'space-around\' ? \'distribute\' : a1)))']));

            $qh->addValueExpression($rh);
            $qh->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'justifyContent', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $sh = new BuilderiusModuleCssSetting(['name' => 'flexWrap', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $th = new BuilderiusSettingValueExpression(['name' => 'flexWrap', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']);
            $th->setName('-msFlexWrap');

            $sh->addValueExpression($th);
            $sh->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'flexWrap', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $uh = new BuilderiusModuleCssSetting(['name' => 'flexDirection', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);

            $vh = new BuilderiusSettingValueExpression(['name' => 'flexDirection', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']);
            $vh->setName('-msFlexDirection');

            $uh->addValueExpression($vh);
            $uh->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'flexDirection', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));
            $wh = new BuilderiusModuleCssSetting(['name' => 'display', 'schema' => ['a1' => ['type' => 'string'], 'v1' => ['type' => 'array']]]);
            $wh->addValueExpression(new BuilderiusSettingValueExpression(['name' => 'display', 'conditionExpression' => 'a1 !== null || v1 !== null', 'formatExpression' => 'css_var(v1, a1)']));

            $instance->addSetting($f);
            $instance->addSetting($h);
            $instance->addSetting($i);
            $instance->addSetting($j);
            $instance->addSetting($k);
            $instance->addSetting($m);
            $instance->addSetting($p);
            $instance->addSetting($r);
            $instance->addSetting($s);
            $instance->addSetting($u);
            $instance->addSetting($w);
            $instance->addSetting($y);
            $instance->addSetting($z);
            $instance->addSetting($ba);
            $instance->addSetting($da);
            $instance->addSetting($ea);
            $instance->addSetting($ha);
            $instance->addSetting($ja);
            $instance->addSetting($lb);
            $instance->addSetting($rb);
            $instance->addSetting($yb);
            $instance->addSetting($zb);
            $instance->addSetting($ac);
            $instance->addSetting($dc);
            $instance->addSetting($gc);
            $instance->addSetting($hc);
            $instance->addSetting($ic);
            $instance->addSetting($kc);
            $instance->addSetting($lc);
            $instance->addSetting($nc);
            $instance->addSetting($oc);
            $instance->addSetting($pc);
            $instance->addSetting($qc);
            $instance->addSetting($rc);
            $instance->addSetting($tc);
            $instance->addSetting($vc);
            $instance->addSetting($wc);
            $instance->addSetting($xc);
            $instance->addSetting($yc);
            $instance->addSetting($ad);
            $instance->addSetting($cd);
            $instance->addSetting($ed);
            $instance->addSetting($gd);
            $instance->addSetting($id);
            $instance->addSetting($kd);
            $instance->addSetting($od);
            $instance->addSetting($pd);
            $instance->addSetting($rd);
            $instance->addSetting($wd);
            $instance->addSetting($be);
            $instance->addSetting($de);
            $instance->addSetting($fe);
            $instance->addSetting($ge);
            $instance->addSetting($he);
            $instance->addSetting($ie);
            $instance->addSetting($ke);
            $instance->addSetting($le);
            $instance->addSetting($me);
            $instance->addSetting($oe);
            $instance->addSetting($qe);
            $instance->addSetting($re);
            $instance->addSetting($se);
            $instance->addSetting($te);
            $instance->addSetting($ue);
            $instance->addSetting($we);
            $instance->addSetting($ye);
            $instance->addSetting($af);
            $instance->addSetting($ff);
            $instance->addSetting($if);
            $instance->addSetting($jf);
            $instance->addSetting($mf);
            $instance->addSetting($pf);
            $instance->addSetting($qf);
            $instance->addSetting($rf);
            $instance->addSetting($wf);
            $instance->addSetting($bg);
            $instance->addSetting($cg);
            $instance->addSetting($dg);
            $instance->addSetting($eg);
            $instance->addSetting($fg);
            $instance->addSetting($gg);
            $instance->addSetting($hg);
            $instance->addSetting($kg);
            $instance->addSetting($mg);
            $instance->addSetting($og);
            $instance->addSetting($pg);
            $instance->addSetting($rg);
            $instance->addSetting($sg);
            $instance->addSetting($tg);
            $instance->addSetting($ug);
            $instance->addSetting($wg);
            $instance->addSetting($ah);
            $instance->addSetting($eh);
            $instance->addSetting($ih);
            $instance->addSetting($kh);
            $instance->addSetting($mh);
            $instance->addSetting($oh);
            $instance->addSetting($qh);
            $instance->addSetting($sh);
            $instance->addSetting($uh);
            $instance->addSetting($wh);

            $this->settingsRegistry = $instance;
        }

        return $this->settingsRegistry;
    }

    private function formatModuleCssPropertiesConfig(
        array $settingsConfig
    ): string
    {
        $cssPropertiesConfig = [];
        $mediaQueries = [];
        foreach ($settingsConfig as $settingData) {
            $setting = $this->getSettingsRegistry()->getSetting('html', $settingData['name']);
            foreach ($settingData['value'] as $mediaQuery => $pseudoClassData) {
                foreach ($pseudoClassData as $pseudoClass => $value) {
                    if (empty($pseudoClass)) {
                        continue;
                    }
                    $settingValue = $this->settingValueFactory->create([
                        BuilderiusSettingCssAwareInterface::CSS_FIELD => true,
                        BuilderiusSettingValue::VALUE_FIELD => $value,
                        BuilderiusSettingCssValue::PSEUDO_CLASS_FIELD => $pseudoClass,
                        BuilderiusSettingCssValue::MEDIA_QUERY_FIELD => $mediaQuery
                    ]);
                    $setting->addValue($settingValue, false);
                }
            }
            $event = new SettingContainingEvent($setting);
            $this->eventDispatcher->dispatch($event, 'builderius_setting_before_generate_final_value');
            $setting = $event->getSetting();
            /** @var BuilderiusSettingCssValueInterface $cssValue */
            foreach ($setting->getValues() as $cssValue) {
                $validMediaQuery = $cssValue->getMediaQuery();
                if (!in_array($validMediaQuery, $mediaQueries)) {
                    $mediaQueries[] = $validMediaQuery;
                }
                $pseudoClass = $cssValue->getPseudoClass();
                $identifier = '%root%';
                if ($pseudoClass !== BuilderiusSettingCssValue::DEFAULT_PSEUDO_CLASS) {
                    $identifier = sprintf('%s%s', '%root%', $pseudoClass);
                }
                $valueExpressions = $setting->getValueExpressions();
                $finalSettingValue = null;
                foreach ($valueExpressions as $valueExpression) {
                    $finalSettingValue = $this->finalSettingValueGenerator->generateFinalSettingValue(
                        $cssValue,
                        $valueExpression,
                        $setting->getValueSchema()
                    );
                    if ($finalSettingValue !== null) {
                        $name = strtolower(implode('-', preg_split('/(?=[A-Z])/', $valueExpression->getName() ?: '' )));
                        $finalSettingValue = $name === '' ?
                            sprintf('%s;', $finalSettingValue) :
                            sprintf('%s: %s;', $name, $finalSettingValue);
                        $finalSettingValue = str_replace(';;', ';', $finalSettingValue);
                        $cssPropertiesConfig[$validMediaQuery][$identifier]
                        [] = $finalSettingValue;
                    }
                }
            }
            $setting->resetValues();
        }
        $notSortedMediaQueries = $mediaQueries;
        $sortedMediaQueries = $this->responsiveStrategy->sort($notSortedMediaQueries);
        usort($sortedMediaQueries, function ($a, $b) {
            return $a ==='all' ? -1 : 1;
        });
        $value = '';
        foreach ($sortedMediaQueries as $mq) {
            $mqItem = $cssPropertiesConfig[$mq];
            foreach ($mqItem as $selector => $props) {
                $newProps = [];
                foreach ($props as $p) {
                    $items = explode(';', trim($p));
                    foreach($items as $item) {
                        if (!empty(trim($item))) {
                            $newProps[] = trim($item) . ';';
                        }
                    }
                }
                sort($newProps);
                if ('all' === $mq) {
                    $value .= $selector . " {\r\n";
                    foreach ($newProps as $prop) {
                        $value .= "  " . trim($prop) . "\r\n";
                    }
                    $value .= "}\r\n";
                } else {
                    $value .= "@media " . $mq . " {\r\n";
                    $value .= "  ". $selector . " {\r\n";
                    foreach ($newProps as $prop) {
                        $value .= "    " . trim($prop) . "\r\n";
                    }
                    $value .= "  }\r\n";
                    $value .= "}\r\n";
                }
            }
        }

        return $value;
    }

    private function formatTemplateCssPropertiesConfig(
        array $settingsConfig
    ) {
        $cssPropertiesConfig = [];
        $mediaQueries = [];
        foreach ($settingsConfig as $settingData) {
            $setting = $this->getSettingsRegistry()->getSetting('html', $settingData['name']);
            foreach ($settingData['value'] as $mediaQuery => $pseudoClassData) {
                foreach ($pseudoClassData as $pseudoClass => $value) {
                    if (empty($pseudoClass)) {
                        continue;
                    }
                    $settingValue = $this->settingValueFactory->create([
                        BuilderiusSettingCssAwareInterface::CSS_FIELD => true,
                        BuilderiusSettingValue::VALUE_FIELD => $value,
                        BuilderiusSettingCssValue::PSEUDO_CLASS_FIELD => $pseudoClass,
                        BuilderiusSettingCssValue::MEDIA_QUERY_FIELD => $mediaQuery
                    ]);
                    $setting->addValue($settingValue);
                }
            }
            $event = new SettingContainingEvent($setting);
            $this->eventDispatcher->dispatch($event, 'builderius_setting_before_generate_final_value');
            $setting = $event->getSetting();
            /** @var BuilderiusSettingCssValueInterface $cssValue */
            foreach ($setting->getValues() as $cssValue) {
                $validMediaQuery = $cssValue->getMediaQuery();
                if (!in_array($validMediaQuery, $mediaQueries)) {
                    $mediaQueries[] = $validMediaQuery;
                }
                $pseudoClass = $cssValue->getPseudoClass();
                $identifier = '.builderiusContent%';
                if ($pseudoClass !== BuilderiusSettingCssValue::DEFAULT_PSEUDO_CLASS) {
                    $identifier = sprintf('%s%s', '.builderiusContent', $pseudoClass);
                }
                $valueExpressions = $setting->getValueExpressions();
                $finalSettingValue = null;
                foreach ($valueExpressions as $valueExpression) {
                    $finalSettingValue = $this->finalSettingValueGenerator->generateFinalSettingValue(
                        $cssValue,
                        $valueExpression,
                        $setting->getValueSchema()
                    );
                    if ($finalSettingValue !== null) {
                        $name = strtolower(implode('-', preg_split('/(?=[A-Z])/', $valueExpression->getName() ?: '' )));
                        $finalSettingValue = $name === '' ?
                            sprintf('%s;', $finalSettingValue) :
                            sprintf('%s: %s;', $name, $finalSettingValue);
                        $finalSettingValue = str_replace(';;', ';', $finalSettingValue);
                        $cssPropertiesConfig[$validMediaQuery][$identifier]
                        [] = $finalSettingValue;
                    }
                }
            }
            $setting->resetValues();
        }
        $notSortedMediaQueries = $mediaQueries;
        $sortedMediaQueries = $this->responsiveStrategy->sort($notSortedMediaQueries);
        usort($sortedMediaQueries, function ($a, $b) {
            return $a ==='all' ? -1 : 1;
        });
        $value = '';
        foreach ($sortedMediaQueries as $mq) {
            $mqItem = $cssPropertiesConfig[$mq];
            foreach ($mqItem as $selector => $props) {
                $newProps = [];
                foreach ($props as $p) {
                    $items = explode(';', trim($p));
                    foreach($items as $item) {
                        if (!empty(trim($item))) {
                            $newProps[] = trim($item) . ';';
                        }
                    }
                }
                sort($newProps);
                if ('all' === $mq) {
                    $value .= $selector . " {\r\n";
                    foreach ($newProps as $prop) {
                        $value .= "  " . trim($prop) . "\r\n";
                    }
                    $value .= "}\r\n";
                } else {
                    $value .= "@media " . $mq . " {\r\n";
                    $value .= "  ". $selector . " {\r\n";
                    foreach ($newProps as $prop) {
                        $value .= "    " . trim($prop) . "\r\n";
                    }
                    $value .= "  }\r\n";
                    $value .= "}\r\n";
                }
            }
        }

        return $value;
    }
}
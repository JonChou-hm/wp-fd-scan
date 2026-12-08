<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\ModuleBundle\Provider\BuilderiusModulesProviderInterface;
use Builderius\Bundle\SettingBundle\Factory\SettingValue\BuilderiusSettingValueFactoryInterface;
use Builderius\Bundle\SettingBundle\Generator\FinalSettingValue\FinalSettingValueGeneratorInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingCssAwareInterface;
use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingValue;
use Builderius\Bundle\TemplateBundle\Converter\ConfigToHierarchicalConfigConverter;
use Builderius\Bundle\TemplateBundle\Event\ConfigContainingEvent;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;
use Builderius\Symfony\Component\Templating\EngineInterface;

class BuilderiusTemplateHtmlContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    const CONTENT_TYPE = 'html';

    public function __construct(
        private BuilderiusSettingValueFactoryInterface $settingValueFactory,
        private BuilderiusModulesProviderInterface $modulesProvider,
        private EngineInterface $templatingEngine,
        private FinalSettingValueGeneratorInterface $finalSettingValueGenerator,
        private EventDispatcher $eventDispatcher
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
        $hierarchicalConfig =
            ConfigToHierarchicalConfigConverter::convert($contentConfig);
        $htmlParts = [];
        $templateConfig = $contentConfig['template'] ?? [];
        foreach ($hierarchicalConfig as $moduleConfig) {
            $htmlParts = $this->generateModuleHtml($moduleConfig, $templateConfig, $htmlParts);
        }

        $html = $this->templatingEngine->render(
            'BuilderiusTemplateBundle:templateHtml.twig',
            [
                'parts' => $htmlParts
            ]
        );
        preg_match_all('/\[\[\[(.*?)]]]/s', $html, $nonEscapedDataVars);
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
            $html = str_replace(
                sprintf("[[[%s]]]", $nonEscapedDataVarName),
                sprintf("[^builderius_data_var('%s')|raw^]", str_replace("'", "\'", trim($nonEscapedDataVarName))),
                $html
            );
        }
        preg_match_all('/\[\[(.*?)]]/s', $html, $escapedDataVars);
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
            $html = str_replace(
                sprintf("[[%s]]", $escapedDataVarName),
                sprintf("[^builderius_data_var_escaped('%s')|raw^]", str_replace("'", "\'", trim($escapedDataVarName))),
                $html
            );
        }

        return $html;
    }

    /**
     * @throws \Exception
     */
    protected function generateModuleHtml(array $moduleConfig, array $templateConfig, array $htmlParts): array
    {
        $childrenHtml = [];
        if (isset($moduleConfig['children'])) {
            foreach ($moduleConfig['children'] as $childrenModuleConfig) {
                $childrenHtml = $this->generateModuleHtml($childrenModuleConfig, $templateConfig, $childrenHtml);
            }
        }

        $module = $this->modulesProvider->getModule(
            $moduleConfig['name'],
            $templateConfig['technology']
        );
        /*
         * A module the registry does not know.
         *
         * `$module` is dereferenced twice below — `getSetting()` and
         * `getRenderTemplate()` — and neither was guarded, so a name in stored
         * content with no module behind it was a fatal: "Call to a member
         * function getSetting() on null". Reported from a 1.4.10-beta install on
         * 2026-10-08, thrown out of the v1_0_5 migration, which runs on `init`
         * and walks every saved config on the site. A fatal there is not one
         * broken page, it is the whole site and every REST call with it.
         *
         * The sibling CSS provider has guarded this since the first commit in
         * 2023 and the components provider guards it too; this one never did.
         *
         * Nothing is lost by skipping. If the registry cannot resolve the name
         * then no renderer can draw it — this provider IS what draws it — so
         * there was never any markup to produce. The children are kept, because
         * they were resolved on their own and only the wrapper is missing.
         */
        if (null === $module) {
            return array_merge($htmlParts, $childrenHtml);
        }
        $moduleSettingsValues = [];
        $cssHasId = false;
        $hasCssForAutoClass = false;
        foreach ($moduleConfig['settings'] as $settingData) {
            $setting = $module->getSetting($settingData['name']);
            if ($setting) {
                if ($setting->getContentType() === self::CONTENT_TYPE) {
                    $settingValue = $this->settingValueFactory->create([
                        BuilderiusSettingCssAwareInterface::CSS_FIELD => false,
                        BuilderiusSettingValue::VALUE_FIELD => self::unwrapLegacyValue($settingData['value'])
                    ]);
                    $setting->addValue($settingValue);
                    $settingValues = $setting->getValues();
                    $settingValue = reset($settingValues);
                    $valueExpressions = $setting->getValueExpressions();
                    if (!empty($valueExpressions)) {
                        foreach ($valueExpressions as $valueExpression) {
                            $moduleSettingsValues[$valueExpression->getName() ?? $setting->getName()] =
                                $this->finalSettingValueGenerator->generateFinalSettingValue(
                                    $settingValue,
                                    $valueExpression,
                                    $setting->getValueSchema()
                                );
                        }
                    } else {
                        $moduleSettingsValues[$setting->getName()] = $settingValue->getValue();
                    }
                }
                if ($settingData['name'] === 'css') {
                    $normalizedCss = preg_replace('/\s+/', '', $settingData['value'] ?? '');

                    if ($normalizedCss !== '%local%{}' && $normalizedCss !== '%#local%{}' && $normalizedCss !== '') {
                        $hasCssForAutoClass = true;
                    }

                    if (str_contains($normalizedCss, '%#local%') && $normalizedCss !== '%#local%{}') {
                        $cssHasId = true;
                    }
                }

                $setting->resetValues();
            }
        }

        $htmlConfig = $moduleSettingsValues;
        $htmlConfig['id'] = $moduleConfig['id'];
        /*
         * One id, from one place.
         *
         * An element could carry its id in two settings at once: `tagId`, which
         * the importer writes and `#id` styling reads, and an `id` row in the
         * htmlAttribute repeater, which until recently was the only way to type
         * one by hand. HtmlElement.twig prints `id="{tagId}"` and then prints
         * every htmlAttribute row after it, so an element with both went out as
         *
         *     <main id="uni-node-xyz" class="..." id="content">
         *
         * Two id attributes. A parser keeps the FIRST, so the typed one was
         * silently dropped - reported as "the hidden value silently wins". The
         * builder canvas, meanwhile, joined the two with a space and rendered
         * `id="content uni-node-xyz"`, which is not a valid id at all. Three
         * renderers, three answers.
         *
         * `tagId` is the id now. A row called `id` folds into it and stops being
         * an attribute, so there is one of them wherever it is rendered.
         *
         * Folded BEFORE the auto-id below, so a typed id is what `#id` styling
         * binds to rather than being shadowed by a generated `uni-node-*`.
         * `class` has always been merged this way a few lines down; the same was
         * simply never written for `id`.
         */
        $this->foldIdAttributeIntoTagId($htmlConfig);
        if (!isset($htmlConfig['tagId']) && $cssHasId === true) {
            $htmlConfig['tagId'] = sprintf('uni-node-%s', $moduleConfig['id']);
        }
        if (!empty($childrenHtml)) {
            $htmlConfig['children'] = $childrenHtml;
        }
        $fullConfig = [
            'module' => $module,
            'htmlConfig' => $htmlConfig,
            'settings' => $moduleConfig['settings']
        ];
        $event = new ConfigContainingEvent($fullConfig);
        $this->eventDispatcher->dispatch($event, 'builderius_html_config_before_render');
        $fullConfig = $event->getConfig();
        $htmlConfig = $fullConfig['htmlConfig'] ?? [];
        $this->transformHtmlConfig($htmlConfig, $hasCssForAutoClass);
        $htmlParts[] = $this->templatingEngine->render($module->getRenderTemplate(), $htmlConfig);

        return $htmlParts;
    }

    /**
     * Move an `id` row out of htmlAttribute and into tagId.
     *
     * tagId wins when both are set and differ: it is what `#id` styling, the
     * Selectors chip and the id field are all bound to, so letting the row win
     * would silently restyle the element. The row is removed either way - it has
     * no business being printed as an attribute once tagId exists, which is the
     * whole duplicate.
     *
     * @param array<string, mixed> $data
     */
    private function foldIdAttributeIntoTagId(array &$data): void
    {
        if (!isset($data['htmlAttribute']) || !is_array($data['htmlAttribute'])) {
            return;
        }

        $kept = [];
        $fromAttribute = null;
        foreach ($data['htmlAttribute'] as $attribute) {
            if (is_array($attribute) && ($attribute['name'] ?? null) === 'id') {
                if ($fromAttribute === null) {
                    $fromAttribute = (string) ($attribute['value'] ?? '');
                }

                continue;
            }
            $kept[] = $attribute;
        }

        if ($fromAttribute === null) {
            return;
        }

        $data['htmlAttribute'] = $kept;
        if ((string) ($data['tagId'] ?? '') === '' && $fromAttribute !== '') {
            $data['tagId'] = $fromAttribute;
        }
    }

    private function transformHtmlConfig(&$data, $hasCssForAutoClass): void
    {
        if (!isset($data['htmlAttribute'])) {
            $data['htmlAttribute'] = [];
        }
        // Handle 'tagClass'
        if (isset($data['tagClass']) && is_array($data['tagClass'])) {
            $tagClassString = implode(' ', $this->classList($data['tagClass']));

            $hasClass = false;
            foreach ($data['htmlAttribute'] as &$attribute) {
                if ($attribute['name'] === 'class') {
                    // Merge 'tagClass' into existing class value, ensuring uniqueness
                    $mergedClasses = $this->classList([$data['tagClass'], $attribute['value']]);
                    $attribute['value'] = implode(' ', $mergedClasses);
                    $hasClass = true;
                    break;
                }
            }

            if (!$hasClass) {
                $data['htmlAttribute'][] = [
                    'name' => 'class',
                    'value' => $tagClassString,
                ];
            }

            unset($data['tagClass']);
        }

        // Handle 'id'
        if (isset($data['id']) && $hasCssForAutoClass) {
            $idClass = 'uni-node-' . $data['id'];

            $hasClass = false;
            foreach ($data['htmlAttribute'] as &$attribute) {
                if ($attribute['name'] === 'class') {
                    // Prepend 'idClass' ensuring uniqueness
                    $mergedClasses = $this->classList([$idClass, $attribute['value']]);
                    $attribute['value'] = implode(' ', $mergedClasses);
                    $hasClass = true;
                    break;
                }
            }

            if (!$hasClass) {
                $data['htmlAttribute'][] = [
                    'name' => 'class',
                    'value' => $idClass,
                ];
            }

            unset($data['id']);
        }
    }

    /**
     * A class attribute's worth of class names, out of whatever was stored.
     *
     * `tagClass` is declared `type: 'array'` with no item type, so an array of
     * ARRAYS satisfies its schema and reaches here intact. `implode()` then did
     * two things: raised "Array to string conversion" — 18 of them in one
     * migration run on a 1.4.10-beta site, 2026-10-08 — and, worse, quietly
     * wrote the word `Array` into the markup:
     *
     *     implode(' ', [['a', 'b'], 'c'])   ->   "Array c"
     *
     * So those elements went out carrying a literal `class="Array …"`. The
     * warning was the visible half; a bogus class name on every one of them was
     * the half that mattered.
     *
     * Nesting is not the only shape worth surviving. An existing `class`
     * attribute's value is read the same way, and a dynamic value can resolve
     * to anything at all. So: walk whatever arrives, keep the scalars, split
     * them on whitespace — one stored string is often several class names — drop
     * the blanks, and de-duplicate keeping first-seen order, which is what
     * array_unique() did before and what CSS authors expect to see.
     *
     * @param mixed $value
     * @return string[]
     */
    private function classList($value): array
    {
        $names = [];
        $visit = static function ($node) use (&$visit, &$names): void {
            if (is_array($node)) {
                foreach ($node as $item) {
                    $visit($item);
                }

                return;
            }
            // Anything that is not a scalar has no string form worth printing:
            // null, booleans and objects all become noise in a class attribute.
            if (!is_string($node) && !is_int($node) && !is_float($node)) {
                return;
            }
            foreach (preg_split('/\s+/', trim((string) $node)) as $name) {
                if ('' !== $name && !in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        };
        $visit($value);

        return $names;
    }

    /**
     * A setting value still wearing its old single-key wrapper.
     *
     * Settings used to be stored as a record keyed `a1` — `{"a1": true}` for a
     * checkbox, `{"a1": "a"}` for a tag — and v0_92_0's converter flattens them
     * back to the bare value. It cannot reach every config that needs it.
     * `CompositeBuilderiusTemplateConfigVersionConverter::filterConverters()`
     * only runs a converter whose own version is >= the version stamped on the
     * config:
     *
     *     version_compare($converter->getVersion(), $versions[$plugin]) >= 0
     *
     * So once a config is stamped past 0.92.0 the unwrapper is out of reach
     * for good, and anything it had not already flattened stays wrapped. A site
     * carrying 1,014 of them was found on 2026-10-08: `isLinkWrapper` stored as
     * `{"a1": false}` against a `type: boolean` schema, which the value checker
     * refuses — "Setting value is not applicable to schema" — taking the whole
     * entity's markup down with it. Thirty-two configs could not be rebuilt.
     *
     * The rule here is v0_92_0's own, applied where the value is read rather
     * than where it is stored: ONE key, named `a1` or `i1`, and nothing else.
     * A current record list is `[{"a1": …, "b1": …}]` — a list, and its records
     * have several keys — so it is not this shape and is left alone.
     *
     * This renders stale content rather than repairing it. The stored config
     * still holds the wrapper.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function unwrapLegacyValue($value)
    {
        if (!is_array($value) || 1 !== count($value)) {
            return $value;
        }
        foreach (['a1', 'i1'] as $key) {
            if (array_key_exists($key, $value)) {
                return $value[$key];
            }
        }

        return $value;
    }
}

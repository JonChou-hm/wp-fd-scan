<?php

namespace Builderius\Bundle\TemplateBundle\Provider\Content\Template;

use Builderius\Bundle\TemplateBundle\Provider\TemplateType\BuilderiusTemplateTypesProviderInterface;

class BuilderiusTemplateCompositeContentProvider extends AbstractBuilderiusTemplateContentProvider
{
    /**
     * @var BuilderiusTemplateContentProviderInterface[]
     */
    private array $providers = [];

    public function __construct(
        BuilderiusTemplateTypesProviderInterface $templateTypesProvider,
        private array $forbiddenHtmlAttributeNames = []
    ) {
        foreach ($templateTypesProvider->getTechnologies() as $technology) {
            $technologyName = $technology->getName();
            $this->technologies[$technologyName] = $technologyName;
        }
    }

    public function addProvider(BuilderiusTemplateContentProviderInterface $provider): static
    {
        foreach ($provider->getTechnologies() as $technology) {
            $this->providers[$technology][$provider->getContentType()] = $provider;
        }
        return $this;
    }

    public function getContentType(): string
    {
        return '';
    }

    public function getContent(string $technology, array $contentConfig): array
    {
        $content = [];
        if (in_array($technology, $this->technologies) && isset($this->providers[$technology])) {
            $contentConfig = $this->stripForbiddenHtmlAttributes($contentConfig);
            foreach ($this->providers[$technology] as $provider) {
                $content[$provider->getContentType()] = $provider->getContent($technology, $contentConfig);
            }
        }

        return $content;
    }

    /**
     * Remove forbidden HTML attribute names (e.g. on* event handlers) from every module's
     * `htmlAttribute` setting before any sub-provider compiles the config. Such attribute names
     * are rejected by the setting value schema validator; left in place they abort the whole
     * template compile via an uncaught exception, so the commit/branch-head content is never
     * written and the page renders blank. Stripping them here keeps rendering resilient to
     * configs that bypassed the builder's client-side guard (paste, import, direct DB insert,
     * external API) while still honouring the same forbidden list the validator enforces.
     */
    private function stripForbiddenHtmlAttributes(array $contentConfig): array
    {
        if (empty($contentConfig['modules']) || !is_array($contentConfig['modules'])) {
            return $contentConfig;
        }
        $forbidden = $this->forbiddenHtmlAttributeNames;
        foreach ($contentConfig['modules'] as $moduleId => $module) {
            if (empty($module['settings']) || !is_array($module['settings'])) {
                continue;
            }
            $tag = '';
            foreach ($module['settings'] as $setting) {
                if (($setting['name'] ?? null) === 'tag') {
                    $tag = strtolower((string) ($setting['value'] ?? ''));
                    break;
                }
            }
            foreach ($module['settings'] as $settingIndex => $setting) {
                if (($setting['name'] ?? null) !== 'htmlAttribute' || !is_array($setting['value'] ?? null)) {
                    continue;
                }
                $contentConfig['modules'][$moduleId]['settings'][$settingIndex]['value'] = array_values(
                    array_filter(
                        $setting['value'],
                        static fn ($attribute) => !self::isForbiddenAttributeName(
                            (string)($attribute['name'] ?? ''),
                            $forbidden,
                            $tag
                        )
                    )
                );
            }
        }

        return $contentConfig;
    }

    /**
     * The configured list, plus every `on*` handler by shape.
     *
     * The list is hand-written and names about twenty handlers, so `onclick`
     * was stripped here and `ontoggle`, `onfocusin`, `onpointerdown` and
     * `onloadstart` were not — they reached the page and ran. Matching the
     * shape needs no maintaining as the HTML spec grows new events, and the
     * list stays for the names that are not handlers at all (`className`,
     * `tabIndex`, `ref` and the rest), which no pattern would catch.
     *
     * This is the last line: the importer drops handlers before they are ever
     * stored. A config can still arrive by paste, by direct DB write or from an
     * older version, and rendering has to be safe for those too.
     */
    private static function isForbiddenAttributeName(string $name, array $forbidden, string $tag = ''): bool
    {
        // Handlers by shape, case-insensitively: `onClick` and `onclick` are
        // the same danger written two ways.
        if (preg_match('/^on[a-z]+$/', strtolower($name)) === 1) {
            return true;
        }

        /*
         * The rest of the list is React's spellings of real HTML attributes —
         * `className`, `tabIndex`, `htmlFor`, `dateTime`, `contentEditable` —
         * plus `ref`, which is React's own and means nothing in HTML. They are
         * on the list because pasting JSX should not produce attributes the
         * browser ignores.
         *
         * Compared CASE-SENSITIVELY, which they were not. Lowercasing both
         * sides made `tabIndex` match the real `tabindex`, `contentEditable`
         * match `contenteditable` and `dateTime` match `datetime` — three
         * standard attributes, silently removed at compile while sitting in
         * the stored config looking fine. Keyboard order and editable regions
         * quietly stopped working and nothing said why.
         */
        if (in_array($name, $forbidden, true)) {
            // `data` is the exception that proves it: bare `data` is a React-ism
            // anywhere else, and on <object> it is the attribute naming the
            // resource, without which the element has nothing to show.
            return !('data' === $name && 'object' === $tag);
        }

        return false;
    }
}
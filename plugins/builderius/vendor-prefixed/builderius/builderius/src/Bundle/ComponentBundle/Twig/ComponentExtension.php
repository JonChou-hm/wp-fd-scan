<?php

namespace Builderius\Bundle\ComponentBundle\Twig;

use Builderius\Bundle\ComponentBundle\Provider\BuilderiusComponentsProviderInterface;
use Builderius\Bundle\ComponentBundle\Provider\DataVar\DataVarsFinalValuesProviderInterface;
use Builderius\Bundle\ComponentBundle\Provider\DeliverableComponentSubModule\DeliverableComponentSubModuleProviderInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Helper\ShortcodeUnescapeHelper;
use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateHtmlContentProvider;
use Builderius\Bundle\TemplateBundle\Twig\TemplateDataVarsExtension;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Builderius\Symfony\Component\Templating\EngineInterface;
use Builderius\Twig\Extension\AbstractExtension;
use Builderius\Twig\TwigFunction;

class ComponentExtension extends AbstractExtension
{
    const NAME = 'builderius_component';

    /** Marker written by the component_props_encode Twig filter. */
    const PROPS_ENCODING_PREFIX = 'cprops64:';
    const RECURSION_LENGTH = 10;

    /**
     * The components whose HTML is being expanded right now, innermost last: pushed when an
     * expansion starts and popped when it ends. A name that is in here already is a component
     * inside itself — directly, or through a chain A → B → A.
     */
    private array $htmlRenderStack = [];

    /**
     * The same, for data-variable resolution: the components whose variables are being resolved
     * right now, innermost last. Separate from the HTML stack because the two nest
     * independently — a data variable resolves while its component's HTML is open, and must not
     * be charged against the HTML budget.
     */
    private array $dataVarStack = [];

    public function __construct(
        private ExpressionLanguage $expressionLanguage,
        private BuilderiusRuntimeObjectCache $cache,
        private BuilderiusComponentsProviderInterface $componentsProvider,
        private DeliverableComponentSubModuleProviderInterface $dcsmProvider,
        private EngineInterface $templatingEngine,
        private DataVarsFinalValuesProviderInterface $dataVarsFinalValuesProvider,
        private array $previewConditions,
        private array $frontendConditions,
    ) {
        if (extension_loaded('xdebug')) {
            ini_set('xdebug.max_nesting_level', 500);
        }
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'builderius_component_html_content',
                [$this, 'getComponentHtmlContent']
            ),
            new TwigFunction(
                'builderius_component_data_var',
                [$this, 'getNonEscapedDataVarValue']
            ),
            new TwigFunction(
                'builderius_component_data_var_escaped',
                [$this, 'getEscapedDataVarValue']
            ),
            new TwigFunction(
                'builderius_component_visibility_condition',
                [$this, 'evaluateVisibilityCondition']
            ),
            new TwigFunction(
                'builderius_visibility_condition_for_css_identifier',
                [$this, 'getVisibilityConditionForCssIdentifier']
            )
        ];
    }

    private function isPreview(): bool
    {
        foreach ($this->previewConditions as $previewCondition) {
            if (!$previewCondition->evaluate()) {
                return false;
            }
        }

        return true;
    }

    private function isFrontend(): bool
    {
        foreach ($this->frontendConditions as $frontendCondition) {
            if (!$frontendCondition->evaluate()) {
                return false;
            }
        }

        return true;
    }

    /**
     * How many expansions of `$name` are open right now — its depth in the current render.
     */
    private function componentRenderDepth(string $name): int
    {
        return count(array_keys($this->htmlRenderStack, $name, true));
    }

    /**
     * A component inside itself is bounded by DEPTH, not by how often the component is used
     * (BLDR-328).
     *
     * This used to count, for the life of the request, how many times each
     * (component, properties) pair had been rendered, and return '' past ten. The count never
     * came back down, which made it wrong in both directions:
     *
     *   - the ELEVENTH SIBLING use of a component on one page rendered as nothing, silently.
     *     Any component repeated with identical properties qualifies — a prop-less partial, a
     *     divider, a repeated call to action — and the page simply lost it from the eleventh
     *     onwards;
     *   - it missed the recursion it was written for whenever the properties differed down the
     *     chain, because then every level hashed to a different key and no key ever reached the
     *     limit. That is the unbounded case: an infinite page load.
     *
     * Depth is what cannot be allowed to grow. A component containing itself has no base case
     * — nothing inside it ever decides to stop — so this is the only place the recursion can
     * end. Siblings are popped before the next one is pushed, so repeated use costs nothing,
     * and genuine nesting is still allowed the same ten levels the constant always named.
     */
    public function getComponentHtmlContent(
        string $name,
        string $serializedProperties,
        string $enclosingComponent = '',
        string $enclosingProperties = ''
    ): string {
        if ($this->componentRenderDepth($name) >= self::RECURSION_LENGTH) {
            return '';
        }

        $this->htmlRenderStack[] = $name;

        try {
            return $this->renderComponentHtmlContent(
                $name,
                $serializedProperties,
                $enclosingComponent,
                $enclosingProperties
            );
        } finally {
            // every exit pops, including the early returns and anything thrown from inside
            array_pop($this->htmlRenderStack);
        }
    }

    private function renderComponentHtmlContent(
        string $name,
        string $serializedProperties,
        string $enclosingComponent = '',
        string $enclosingProperties = ''
    ): string {
        // Properties arrive base64-encoded (see the component_props_encode
        // filter) so that nothing in them can be mistaken for template syntax
        // while the surrounding source is compiled. Decode first, so every step
        // below sees exactly the plain JSON it always did. Content compiled
        // before that filter existed carries raw JSON and skips this.
        if (strncmp($serializedProperties, self::PROPS_ENCODING_PREFIX, strlen(self::PROPS_ENCODING_PREFIX)) === 0) {
            $decodedProps = base64_decode(substr($serializedProperties, strlen(self::PROPS_ENCODING_PREFIX)), true);
            if ($decodedProps !== false) {
                // MATCH WHAT THE OLD PATH DELIVERED, EXACTLY.
                //
                // The emitted source nests — a single-quoted string producing a
                // double-quoted one — so compiling it ran the payload through
                // two unescape passes, which together cancelled the one escape
                // level json_encode had added. Bypassing the escaping also
                // bypasses those passes, so without this the payload arrives a
                // level over-escaped and every value keeps its backslashes.
                // Apply the same single net unescape here.
                $serializedProperties = stripcslashes($decodedProps);
            }
        }

        // RESOLVE DYNAMIC DATA IN PROPERTY VALUES — TOKEN BY TOKEN.
        //
        // This branch used to test the ESCAPED string, but escapeTwigString()
        // base64-encodes any input containing [ ] { } or ", and a serialized
        // property set is always JSON, so it always qualifies. The check looked
        // for 'builderius_data_var' inside a base64 blob and never matched: the
        // branch could not fire for any component instance. An instance override
        // such as [[wp.page__contact__url]] therefore reached the browser as its
        // unevaluated token, [^builderius_data_var_escaped('...')|raw^], which
        // the browser then percent-encoded into a broken relative href.
        //
        // Only the tokens are rendered, never the whole payload: property values
        // are user text and may legitimately contain Builderius delimiters (a
        // literal "[% ... %]", say). Handing that to Twig raises "Unknown tag"
        // and takes the entire page down with a fatal — strictly worse than the
        // broken link this fixes. Same token-scoped approach the component HTML
        // below already uses. Resolved values are re-encoded for their JSON
        // string context so a value containing a quote cannot corrupt the payload.
        if (str_contains($serializedProperties, 'builderius_data_var')) {
            $serializedProperties = preg_replace_callback(
                '/\[\^builderius_data_var(?:_escaped)?\(.*?\)\|raw\^]/',
                function ($matches) use ($enclosingComponent, $enclosingProperties) {
                    /*
                     * IN THE ENCLOSING COMPONENT'S SCOPE, when there is one (BLDR-328).
                     *
                     * A property value is authored INSIDE the parent component, so a token in
                     * it means what it means there: `[[props.n]]` is the parent's property,
                     * and `[[someVar]]` is a data variable the parent declares. Rendered bare,
                     * as this did, the token is resolved with no component context at all — so
                     * only a globally resolvable one works (which is what BLDR-395 fixed for
                     * `[[wp.page__contact__url]]`), and everything scoped to the parent comes
                     * back EMPTY.
                     *
                     * The visible symptom: a component placed inside itself and handed
                     * `n = "[[props.n]]."` rendered `1`, then `.`, `.`, `.` — the chain lost
                     * at the first nesting. A nested instance could not be passed anything
                     * dynamic at all; only literals survived.
                     *
                     * Rewriting to the component-scoped function is exactly what the
                     * component's OWN html gets a few lines below. The two had simply drifted.
                     * With no enclosing component — a top-level instance in a template — there
                     * is no scope to name, and the bare render stays correct.
                     */
                    $token = $matches[0];

                    if ('' !== $enclosingComponent) {
                        $token = str_replace(
                            ['builderius_data_var(', 'builderius_data_var_escaped('],
                            [
                                sprintf(
                                    'builderius_component_data_var(\'%s\', \'%s\', ',
                                    $enclosingComponent,
                                    $enclosingProperties
                                ),
                                sprintf(
                                    'builderius_component_data_var_escaped(\'%s\', \'%s\', ',
                                    $enclosingComponent,
                                    $enclosingProperties
                                )
                            ],
                            $token
                        );
                    }

                    $resolved = ShortcodeUnescapeHelper::doBlocksAndShortcode($this->templatingEngine->render(
                        'BuilderiusTemplateBundle:templateDynamicContent.twig',
                        [
                            'dynamicContent' => $token
                        ]
                    ));

                    // Trim the quotes json_encode adds — the token sits INSIDE an
                    // existing JSON string, so only the inner escaping is wanted.
                    // Slashes and unicode stay literal: this payload is consumed
                    // as a string further down as well as decoded, and escaping
                    // them put "http:\/\/example.com" straight into an href.
                    return substr(
                        json_encode($resolved, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        1,
                        -1
                    );
                },
                $serializedProperties
            ) ?? $serializedProperties;
        }

        // Enhanced escaping for serialized properties containing SVG and complex content
        // MUST happen BEFORE templating engine processing to prevent token stream errors
        $escapedSerializedProperties = $this->escapeTwigString($serializedProperties);
        $html = '';
        if ($this->isPreview()) {
            $component = $this->componentsProvider->getComponent($name);
            if ($component) {
                $commit = $component->getActiveBranch()->getActiveCommit();
                $html = $commit->getContent(BuilderiusTemplateHtmlContentProvider::CONTENT_TYPE);
            }
        } elseif ($this->isFrontend()) {
            $componentSm = $this->dcsmProvider->getComponentSubModule($name);
            if ($componentSm) {
                $html = $componentSm->getContent(BuilderiusTemplateHtmlContentProvider::CONTENT_TYPE);
            }
        }
        if (!$html) {
            return '';
        }

        // For template string insertion, we need to escape single quotes to prevent breaking the template syntax
        $templateSafeProperties = str_replace("'", "\\'", $escapedSerializedProperties);
        
        $html = str_replace('builderius_data_var(', sprintf('builderius_component_data_var(\'%s\', \'%s\', ', $name, $templateSafeProperties), $html);
        $html = str_replace('builderius_data_var_escaped(', sprintf('builderius_component_data_var_escaped(\'%s\', \'%s\', ', $name, $templateSafeProperties), $html);
        $html = str_replace('builderius_visibility_condition(', sprintf('builderius_component_visibility_condition(\'%s\', \'%s\', ', $name, $templateSafeProperties), $html);

        // Regex pattern to match the inner [^ ... ^]
        $regex = '/\[\^builderius_component_data_var(?:_escaped)?\(.*?\)\|raw\^]/';

        $html = preg_replace_callback($regex, function ($matches) {
            $innerContent = $matches[0];

            return $this->templatingEngine->render(
                'BuilderiusTemplateBundle:templateDynamicContent.twig',
                [
                    'dynamicContent' => $innerContent
                ]
            );
        }, $html);

        // The data-var tokens are resolved now, so a rendering condition whose
        // value came from a loop row is readable for the first time: it holds
        // the row's `{{ field }}` placeholder, which no Twig-time answer can be
        // right about. Hand those conditions to the Mustache pass instead.
        $html = LoopAwareComponentConditions::defer($html);

        // Check for unescaped serialized JSON and fix it
        if (preg_match_all('/\[\^-\s*builderius_component_html_content\([^)]*\)\|raw\s*-\^\]/', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $fullMatch = $match[0];

                // Extract both parameters by simple string replacement and splitting
                $cleanMatch = str_replace(['[^- builderius_component_html_content(', ')|raw -^]'], '', $fullMatch);
                $firstCommaPos = strpos($cleanMatch, ',');

                if ($firstCommaPos !== false) {
                    $componentName = trim($cleanMatch, '"');
                    $componentName = substr($componentName, 0, $firstCommaPos - 1);
                    $componentName = trim($componentName, '"');

                    $serializedProperties = substr($cleanMatch, $firstCommaPos + 1);
                    $serializedProperties = trim($serializedProperties);
                    $serializedProperties = trim($serializedProperties, '"');

                    /*
                     * This instance sits INSIDE the component being rendered here, so its
                     * property values are written in THIS component's scope — pass it down,
                     * or a `[[props.x]]` or a component data variable in them resolves to
                     * nothing (BLDR-328). `$templateSafeProperties` is this component's own
                     * resolved properties, escaped exactly as the tokens in its html receive
                     * them a few lines above.
                     */
                    $renderedContent = $this->getComponentHtmlContent(
                        $componentName,
                        $serializedProperties,
                        $name,
                        $templateSafeProperties
                    );

                    // Replace the full match with the rendered content
                    $html = str_replace($fullMatch, $renderedContent, $html);
                }
            }
        }


        // CRITICAL FIX: Escape any SVG content in the HTML before sending to Twig
        if (stripos($html, '<svg') !== false) {
            // Replace SVG elements with base64 encoded placeholders
            $html = preg_replace_callback('/<svg[^>]*>.*?<\/svg>/si', function($matches) {
                $svgContent = $matches[0];
                $base64Content = base64_encode($svgContent);
                return '<!--SVG_BASE64:' . $base64Content . '-->';
            }, $html);
        }

        $renderedHtml = $this->templatingEngine->render(
            'BuilderiusTemplateBundle:templateDynamicContent.twig',
            [
                'dynamicContent' => $html
            ]
        );

        // Decode any SVG placeholders back to original SVG after Twig processing
        if (strpos($renderedHtml, '<!--SVG_BASE64:') !== false) {
            $renderedHtml = preg_replace_callback('/<!--SVG_BASE64:([^-]+)-->/', function($matches) {
                return base64_decode($matches[1]);
            }, $renderedHtml);
        }

        // Check if HTML contains Mustache syntax (indicating it's in a loop context)
        // If so, defer shortcode processing until after Mustache rendering
        if (preg_match('/\{\{.*?\}\}/', $renderedHtml)) {
            // Skip shortcode processing, let Mustache resolve first
            return do_blocks($renderedHtml);
        }

        // Normal processing for content without Mustache syntax
        return ShortcodeUnescapeHelper::doBlocksAndShortcode($renderedHtml);
    }

    /**
     * A data variable is bounded by DEPTH too (BLDR-328, second half).
     *
     * The HTML expansion above was moved off a counting guard and onto a depth stack. This one
     * was left on the old guard, on the reasoning that its only remaining defect was the same
     * eleventh-instance hole. That was wrong, and it is why the ticket's own reproduction still
     * died after that fix: it keyed on
     * `md5($name . serialize($properties . $expression))`, so a component inside itself whose
     * PROPERTIES CHANGE as it descends produced a brand-new key at every level, the count never
     * reached the limit, and the descent never ended. The page exhausted 256 MB and answered a
     * PHP fatal — which is the infinite page load that was reported, still happening.
     *
     * Depth is the thing that cannot grow, so the same discipline applies here: push the
     * component when its data variable starts resolving, pop in a `finally` so every exit path
     * releases, and refuse once that component is already this many levels deep. Siblings cost
     * nothing, which closes the eleventh-instance hole as a side effect rather than as its own
     * fix.
     */
    public function getDataVarValue(string $name, string $serializedProperties, string $dataVarExpression): mixed
    {
        if ($this->componentDataVarDepth($name) >= self::RECURSION_LENGTH) {
            return '';
        }

        $this->dataVarStack[] = $name;

        try {
            return $this->resolveDataVarValue($name, $serializedProperties, $dataVarExpression);
        } finally {
            // every exit pops, including the early returns and anything thrown from inside
            array_pop($this->dataVarStack);
        }
    }

    /** How many resolutions of `$name`'s data variables are open right now — its depth. */
    private function componentDataVarDepth(string $name): int
    {
        return count(array_keys($this->dataVarStack, $name, true));
    }

    private function resolveDataVarValue(string $name, string $serializedProperties, string $dataVarExpression): mixed
    {
        $dataVarExpression = str_replace(
            "&quot;",
            "\"",
            str_replace(
                "&#039;",
                "'",
                $dataVarExpression
            )
        );
        $dataVarExpression = htmlspecialchars_decode($dataVarExpression, ENT_NOQUOTES);
        try {
            $dataVarConfig = [
                'name' => 'no_cache',
                'type' => 'expression',
                'value' => $dataVarExpression
            ];
            $context = $this->dataVarsFinalValuesProvider->getDataVarsFinalValues($name);
            if (isset($context['props']) && $serializedProperties !== 'null') {
                $decodedProperties = $this->decodeTwigString($serializedProperties);
                $instanceProps = $this->fixNestedJsonStrings($decodedProperties) ? : [];
                foreach ($instanceProps as $v) {
                    $propName = $v['name'];
                    if (is_object($context['props'])) {
                        if (isset($context['props']->$propName)) {
                            $context['props']->$propName = $v['value'];
                        }
                    } elseif (is_array($context['props']) && isset($context['props'][$propName])) {
                        $context['props'][$propName] = $v['value'];
                    }
                }
            }

            $value = $this->expressionLanguage->evaluate($dataVarConfig['value'], $context);
            if (is_string($value)) {
                $value = $this->matchDataVar($name, $serializedProperties, $value);
            } elseif (is_array($value) || is_object($value)) {
                $value = $this->matchDataVarInArray($name, $serializedProperties, $value);
            }

            return $value;
        } catch (\Exception) {
            return '';
        }
    }

    public function getNonEscapedDataVarValue(
        string $name,
        string $serializedProperties,
        string $dataVarExpression,
        bool $forDisplay = true
    ): string
    {
        try {
            $data = $this->getDataVarValue($name, $serializedProperties, $dataVarExpression);
            $attr = $data;
            if (is_object($data)) {
                $data = (array)$data;
            }
            if (is_array($data)) {
                $attr = json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE);
            }
            if ($forDisplay === true && is_bool($attr)) {
                $attr = ($attr === true) ? 'true' : 'false';
            }

            return $attr ?? '';
        } catch (\Exception) {
            return '';
        }
    }

    public function getEscapedDataVarValue(
        string $name,
        string $serializedProperties,
        string $dataVarExpression
    ): string
    {
        try {
            $data = $this->getDataVarValue($name, $serializedProperties, $dataVarExpression);
            $attr = $data;
            if (is_object($data)) {
                $data = (array)$data;
            }
            if (is_array($data)) {
                $attr = json_encode($data, TemplateDataVarsExtension::ATTRIBUTE_SAFE_JSON_FLAGS);
            }
            if (is_bool($attr)) {
                $attr = ($attr === true) ? 'true' : 'false';
            }
            return $attr ? esc_html($attr) : '';
        } catch (\Exception) {
            return '';
        }
    }

    /**
     * @throws \Exception
     */
    public function evaluateVisibilityCondition(
        string $name,
        string $serializedProperties,
        string $dataVarExpression
    ): bool
    {
        if (in_array($dataVarExpression, [null, ''])) {
            return true;
        }
        try {
            preg_match_all('/\[\[\[(.*?)]]]/s', $dataVarExpression, $nonEscapedDataVars);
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
                // Use our enhanced escaping method instead of basic str_replace
                $escapedSerializedProperties = $this->escapeTwigString($serializedProperties);
                $templateSafeProperties = str_replace("'", "\\'", $escapedSerializedProperties);
                $dataVarExpression = str_replace(
                    sprintf("[[[%s]]]", $nonEscapedDataVarName),
                    sprintf(
                        "[^builderius_component_data_var('%s','%s','%s')|raw^]",
                        $name,
                        $templateSafeProperties,
                        str_replace("'", "\'", trim($nonEscapedDataVarName))
                    ),
                    $dataVarExpression
                );
            }
            preg_match_all('/\[\[(.*?)]]/s', $dataVarExpression, $escapedDataVars);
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
                // Use our enhanced escaping method instead of basic str_replace
                $escapedSerializedProperties = $this->escapeTwigString($serializedProperties);
                $templateSafeProperties = str_replace("'", "\\'", $escapedSerializedProperties);
                $dataVarExpression = str_replace(
                    sprintf("[[%s]]", $escapedDataVarName),
                    sprintf(
                        "[^builderius_component_data_var_escaped('%s','%s','%s')|raw^]",
                        $name,
                        $templateSafeProperties,
                        str_replace("'", "\'", trim($escapedDataVarName))
                    ),
                    $dataVarExpression
                );
            }
            $dataVarConfig = [
                'name' => 'no_cache',
                'type' => 'expression',
                'value' => $dataVarExpression
            ];
            $context = $this->dataVarsFinalValuesProvider->getDataVarsFinalValues($name);
            if (isset($context['props']) && $serializedProperties !== 'null') {
                $decodedProperties = $this->decodeTwigString($serializedProperties);
                $instanceProps = $this->fixNestedJsonStrings($decodedProperties) ? : [];
                foreach ($instanceProps as $v) {
                    $propName = $v['name'];
                    if (is_object($context['props'])) {
                        if (isset($context['props']->$propName)) {
                            $context['props']->$propName = $v['value'];
                        }
                    } elseif (is_array($context['props']) && isset($context['props'][$propName])) {
                        $context['props'][$propName] = $v['value'];
                    }
                }
            }

            $result = $this->expressionLanguage->evaluate($dataVarConfig['value'], $context);
            if ($result === false) {
                $gettingHookArgsBeforeHook = $this->cache->get('getting_hook_args_before_hook');
                if (true === $gettingHookArgsBeforeHook) {
                    return true;
                }
            }

            return $result == true;
        } catch (\Exception) {
            $gettingHookArgsBeforeHook = $this->cache->get('getting_hook_args_before_hook');
            if (true === $gettingHookArgsBeforeHook) {
                return true;
            }
            return false;
        }
    }

    public function getVisibilityConditionForCssIdentifier(
        string $cssIdentivier,
        array $availableVisibilityConditions
    ): ?string
    {
        foreach (array_keys($availableVisibilityConditions) as $id) {
            if (str_contains($cssIdentivier, $id)) {
                return $availableVisibilityConditions[$id];
            }
        }

        return null;
    }

    protected function matchDataVar(string $name, string $serializedProperties, string $value): string
    {
        preg_match_all('/\[\[\[(.*?)]]]/s', $value, $nonEscapedDataVars);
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
            $value = str_replace(
                sprintf("[[[%s]]]", $nonEscapedDataVarName),
                $this->getNonEscapedDataVarValue($name, $serializedProperties, trim($nonEscapedDataVarName)),
                $value
            );
        }
        preg_match_all('/\[\[(.*?)]]/s', $value, $escapedDataVars);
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
            $value = str_replace(
                sprintf("[[%s]]", $escapedDataVarName),
                $this->getEscapedDataVarValue($name, $serializedProperties, trim($escapedDataVarName)),
                $value
            );
        }

        return $value;
    }

    protected function matchDataVarInArray(
        string $name,
        string $serializedProperties,
        object|array $value
    ): object|array
    {
        foreach ((array)$value as $k => $v) {
            if (is_string($v)) {
                if (is_array($value)) {
                    $value[$k] = $this->matchDataVar($name, $serializedProperties, $v);
                } else {
                    $value->$k = $this->matchDataVar($name, $serializedProperties, $v);
                }
            } elseif (is_array($v) || is_object($v)) {
                if (is_array($value)) {
                    $value[$k] = $this->matchDataVarInArray($name, $serializedProperties, $v);
                } else {
                    $value->$k = $this->matchDataVarInArray($name, $serializedProperties, $v);
                }
            }
        }

        return $value;
    }

    private function escapeTwigString(string $input): string {
        // Enhanced escaping specifically for Twig template insertion
        // Handle the most problematic cases for Twig token stream

        // First, base64 encode if the content contains complex SVG or HTML that could break Twig
        if (preg_match('/<svg[^>]*>.*?<\/svg>/s', $input) ||
            preg_match('/<path[^>]*d="[^"]*"/s', $input) ||
            preg_match('/viewBox="[^"]*"/s', $input)) {
            return 'base64:' . base64_encode($input);
        }

        // Check if content contains Unicode escape sequences or non-ASCII characters
        $isAscii = function_exists('mb_check_encoding') ? mb_check_encoding($input, 'ASCII') : !preg_match('/[^\x00-\x7F]/', $input);
        if (preg_match('/u[0-9a-fA-F]{4}/', $input) || !$isAscii) {
            // Only decode Unicode escape sequences if they appear to be unintentional double-encoding
            if (preg_match('/u[0-9a-fA-F]{4}/', $input)) {
                // Check if this looks like unintentional Unicode encoding in JSON values
                $shouldDecode = false;

                // Pattern 1: JSON with "value":"u0427..." - looks like unintentional encoding
                if (preg_match('/"value"\s*:\s*"u[0-9a-fA-F]{4}/', $input)) {
                    $shouldDecode = true;
                }

                // Pattern 2: Multiple consecutive Unicode escapes without separators - likely text
                if (preg_match('/u[0-9a-fA-F]{4}u[0-9a-fA-F]{4}/', $input)) {
                    $shouldDecode = true;
                }

                // Pattern 3: Unicode escapes for common Latin/Cyrillic ranges (user content)
                if (preg_match('/u0[0-9a-fA-F]{3}/', $input)) { // Latin Extended, Cyrillic, and other common ranges
                    $shouldDecode = true;
                }

                if ($shouldDecode) {
                    // Decode Unicode escape sequences like u00e9 back to actual characters
                    $input = preg_replace_callback('/u([0-9a-fA-F]{4})/', function($matches) {
                        $codepoint = hexdec($matches[1]);
                        if (function_exists('mb_chr')) {
                            return mb_chr($codepoint, 'UTF-8');
                        }
                        // Fallback: manual UTF-8 encoding
                        if ($codepoint < 0x80) {
                            return chr($codepoint);
                        } elseif ($codepoint < 0x800) {
                            return chr(0xC0 | ($codepoint >> 6)) . chr(0x80 | ($codepoint & 0x3F));
                        } elseif ($codepoint < 0x10000) {
                            return chr(0xE0 | ($codepoint >> 12)) . chr(0x80 | (($codepoint >> 6) & 0x3F)) . chr(0x80 | ($codepoint & 0x3F));
                        }
                        return chr(0xF0 | ($codepoint >> 18)) . chr(0x80 | (($codepoint >> 12) & 0x3F)) . chr(0x80 | (($codepoint >> 6) & 0x3F)) . chr(0x80 | ($codepoint & 0x3F));
                    }, $input);
                }
            }

            // Content contains Unicode or non-ASCII - use base64 to preserve it properly
            return 'base64:' . base64_encode($input);
        }

        // For ANY JSON content that could create backslashes when escaped, use base64
        if (preg_match('/[\[\]{}"]/', $input)) {
            return 'base64:' . base64_encode($input);
        }

        // Check for other problematic characters that should be base64 encoded
        if (preg_match('/[\\\\]/', $input) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $input)) {
            return 'base64:' . base64_encode($input);
        }

        // For simple ASCII content, use basic escaping
        $escaped = '';
        $length = strlen($input);

        for ($i = 0; $i < $length; $i++) {
            $char = $input[$i];

            switch ($char) {
                case "'":
                    $escaped .= "\\'";
                    break;
                case "\n":
                    $escaped .= '\\n';
                    break;
                case "\r":
                    $escaped .= '\\r';
                    break;
                case "\t":
                    $escaped .= '\\t';
                    break;
                default:
                    $escaped .= $char;
                    break;
            }
        }

        return $escaped;
    }

    private function decodeTwigString(string $input): string {

        // Check if this is a base64 encoded string
        if (str_starts_with($input, 'base64:')) {
            $encoded = substr($input, 7); // Remove 'base64:' prefix
            $decoded = base64_decode($encoded);
            return $decoded !== false ? $decoded : $input;
        }

        // Regular escaped content - return as is
        return $input;
    }

    private function fixNestedJsonStrings(string $json): array|null {
        // First attempt: try direct JSON decoding
        $data = json_decode($json, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            return $this->processNestedJsonInData($data);
        }

        // Second attempt: fix the specific issue with unescaped quotes in values
        $fixedJson = $this->fixUnescapedQuotesInValues($json);
        $data = json_decode($fixedJson, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            return $this->processNestedJsonInData($data);
        }

        // Third attempt: clean up HTML entities and try again
        $cleanedJson = $this->cleanHtmlEntities($json);
        $fixedJson = $this->fixUnescapedQuotesInValues($cleanedJson);
        $data = json_decode($fixedJson, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
            return $this->processNestedJsonInData($data);
        }

        // Fourth attempt: manual parsing for severely malformed JSON
        $manualResult = $this->manualJsonParse($json);
        if (is_array($manualResult)) {
            return $manualResult;
        }

        // Fifth attempt: remove backslashes before double quotes and try again.
        // Only when that actually changed something - on a string with no
        // escaped quotes left the replacement is a no-op, and the call recursed
        // on its own argument until the stack ran out. Any property blob the
        // four attempts above cannot parse reaches this, and it took the whole
        // request down with "Maximum call stack size reached".
        $unescapedJson = str_replace('\\"', '"', $json);
        if ($unescapedJson !== $json) {
            $data = $this->fixNestedJsonStrings($unescapedJson);
            if (is_array($data)) {
                return $data;
            }
        }

        return null;
    }

    private function fixUnescapedQuotesInValues(string $json): string {
        // Handle completely malformed JSON where quotes break the structure
        $result = '';
        $length = strlen($json);
        $i = 0;

        while ($i < $length) {
            // Look for "value":" pattern
            if (substr($json, $i, 8) === '"value":') {
                $result .= '"value":';
                $i += 8;

                // Skip whitespace
                while ($i < $length && in_array($json[$i], [' ', "\t", "\n", "\r"])) {
                    $result .= $json[$i];
                    $i++;
                }

                // Must find opening quote
                if ($i < $length && $json[$i] === '"') {
                    $result .= '"';
                    $i++;

                    // Collect everything until we find the structural end
                    $valueContent = '';
                    $braceDepth = 0;

                    while ($i < $length) {
                        $char = $json[$i];

                        // Track nested braces for complex values
                        if ($char === '{') {
                            $braceDepth++;
                        } elseif ($char === '}' && $braceDepth > 0) {
                            $braceDepth--;
                        }

                        // Check for end pattern: quote followed by } or },
                        if ($char === '"' && $braceDepth === 0) {
                            $lookAhead = $i + 1;
                            // Skip whitespace
                            while ($lookAhead < $length && in_array($json[$lookAhead], [' ', "\t", "\n", "\r"])) {
                                $lookAhead++;
                            }

                            // Check if this quote is followed by } or }, (end of object or next property)
                            if ($lookAhead < $length && ($json[$lookAhead] === '}' || substr($json, $lookAhead, 2) === '},')) {
                                // This is the structural end
                                break;
                            }
                        }

                        $valueContent .= $char;
                        $i++;
                    }

                    // Escape the content properly - be more aggressive with escaping
                    $valueContent = str_replace('\\', '\\\\', $valueContent); // Escape existing backslashes first
                    $valueContent = str_replace('"', '\\"', $valueContent);   // Escape quotes
                    $valueContent = str_replace(["\n", "\r", "\t"], ["\\n", "\\r", "\\t"], $valueContent); // Escape newlines and tabs
                    $valueContent = str_replace(["\f", "\b"], ["\\f", "\\b"], $valueContent); // Escape other control chars

                    $result .= $valueContent . '"';
                    if ($i < $length && $json[$i] === '"') {
                        $i++; // Skip the closing quote
                    }
                } else {
                    $result .= $json[$i];
                    $i++;
                }
            } else {
                $result .= $json[$i];
                $i++;
            }
        }

        return $result;
    }

    private function cleanHtmlEntities(string $json): string {
        // Clean up backslash-escaped HTML entities
        $replacements = [
            '\&quot;' => '&quot;',
            '\&amp;' => '&amp;',
            '\&lt;' => '&lt;',
            '\&gt;' => '&gt;',
            '\&#039;' => '&#039;',
            '\&#x27;' => '&#x27;'
        ];

        $json = str_replace(array_keys($replacements), array_values($replacements), $json);

        // Decode HTML entities to get proper quotes for JSON parsing
        return html_entity_decode($json, ENT_QUOTES | ENT_HTML401, 'UTF-8');
    }

    private function processNestedJsonInData(array $data): array {
        foreach ($data as &$item) {
            if (isset($item['value']) && is_string($item['value'])) {
                $trimmedValue = trim($item['value']);

                // Check if this looks like JSON (starts with [ or {)
                if (str_starts_with($trimmedValue, '[') || str_starts_with($trimmedValue, '{')) {
                    $decodedInner = json_decode($trimmedValue, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $item['value'] = $decodedInner;
                    }
                }
            }
        }
        return $data;
    }

    private function manualJsonParse(string $json): array|null {
        // Last resort: manual parsing for malformed JSON
        try {
            // Remove outer brackets if present
            $json = trim($json);
            if (str_starts_with($json, '[') && str_ends_with($json, ']')) {
                $json = substr($json, 1, -1);
            }

            $result = [];
            $items = [];
            $depth = 0;
            $inQuotes = false;
            $escapeNext = false;
            $currentItem = '';

            for ($i = 0; $i < strlen($json); $i++) {
                $char = $json[$i];

                if ($escapeNext) {
                    $currentItem .= $char;
                    $escapeNext = false;
                    continue;
                }

                if ($char === '\\') {
                    $currentItem .= $char;
                    $escapeNext = true;
                    continue;
                }

                if ($char === '"' && !$escapeNext) {
                    $inQuotes = !$inQuotes;
                    $currentItem .= $char;
                    continue;
                }

                if (!$inQuotes) {
                    if ($char === '{') {
                        $depth++;
                    } elseif ($char === '}') {
                        $depth--;
                    }

                    if ($char === ',' && $depth === 0) {
                        $items[] = trim($currentItem);
                        $currentItem = '';
                        continue;
                    }
                }

                $currentItem .= $char;
            }

            if (!empty($currentItem)) {
                $items[] = trim($currentItem);
            }

            // Parse each item
            foreach ($items as $item) {
                $parsed = json_decode('{' . $item . '}', true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $result[] = $parsed;
                } else {
                    // Try to extract name and value manually for malformed JSON
                    if (preg_match('/"name"\s*:\s*"([^"]+)"/', $item, $nameMatch)) {
                        // For value, we need to be more careful about extracting content between quotes
                        if (preg_match('/"value"\s*:\s*"(.*?)"\s*$/s', $item, $valueMatch)) {
                            $result[] = [
                                'name' => $nameMatch[1],
                                'value' => $valueMatch[1]
                            ];
                        } elseif (preg_match('/"value"\s*:\s*"(.*?)$/s', $item, $valueMatch)) {
                            // Handle case where closing quote might be missing or malformed
                            $value = $valueMatch[1];
                            // Remove trailing quote if present
                            $value = rtrim($value, '"');
                            $result[] = [
                                'name' => $nameMatch[1],
                                'value' => $value
                            ];
                        } elseif (preg_match('/"value"\s*:\s*(true|false|\d+)/', $item, $valueMatch)) {
                            // Handle boolean and numeric values
                            $value = $valueMatch[1];
                            if ($value === 'true') $value = true;
                            elseif ($value === 'false') $value = false;
                            elseif (is_numeric($value)) $value = is_float($value) ? (float)$value : (int)$value;

                            $result[] = [
                                'name' => $nameMatch[1],
                                'value' => $value
                            ];
                        }
                    }
                }
            }

            return !empty($result) ? $result : null;
        } catch (\Exception) {
            return null;
        }
    }
}
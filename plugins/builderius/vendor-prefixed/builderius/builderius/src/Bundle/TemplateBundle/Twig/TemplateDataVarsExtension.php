<?php

namespace Builderius\Bundle\TemplateBundle\Twig;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Provider\DataVar\DataVarsFinalValuesProviderInterface;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Builderius\Symfony\Component\ExpressionLanguage\Lexer;
use Builderius\Symfony\Component\ExpressionLanguage\Token;
use Builderius\Twig\Extension\AbstractExtension;
use Builderius\Twig\TwigFilter;
use Builderius\Twig\TwigFunction;

class TemplateDataVarsExtension extends AbstractExtension
{
    const NAME = 'builderius_template_data_vars';

    /**
     * json_encode flags for JSON that ends up inside an HTML attribute.
     *
     * esc_html/esc_attr never double-encode, so an entity that is CONTENT —
     * the_content of a post with a lightbox image carries
     * data-wp-context="{&quot;imageId&quot;:...}" — is left as &quot; in the
     * attribute, the browser decodes it to a bare " inside a JSON string and
     * the collection's JSON no longer parses (the editor builds its JSON
     * client-side, so it is unaffected). Hex-escaping & < > ' " inside string
     * values leaves no entity for any number of decode passes to resolve;
     * JSON.parse/json_decode turn & etc. back into the original text.
     *
     * Only the two attribute-bound paths use these flags — the esc_attr filter
     * and the `[[x]]` binding, whose json_encode branch is only reached by an
     * array or object, which is the collection payload. The `[[[x]]]` bindings
     * are emitted raw into the body, where a & would be VISIBLE, so they
     * keep the plain flags.
     */
    const ATTRIBUTE_SAFE_JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE
        | JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT;

    public function __construct(
        private ExpressionLanguage $expressionLanguage,
        private Lexer $lexer,
        private BuilderiusRuntimeObjectCache $cache,
        private DataVarsFinalValuesProviderInterface $dataVarsFinalValuesProvider
    ) {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'builderius_data_var',
                [$this, 'getNonEscapedDataVarValue']
            ),
            new TwigFunction(
                'builderius_data_var_escaped',
                [$this, 'getEscapedDataVarValue']
            ),
            new TwigFunction(
                'builderius_dynamic_css_var',
                [$this, 'getDynamicCssVarValue']
            ),
            new TwigFunction(
                'builderius_visibility_condition',
                [$this, 'evaluateVisibilityCondition']
            ),
            new TwigFunction(
                'builderius_visibility_condition_for_css_identifier',
                [$this, 'getVisibilityConditionForCssIdentifier']
            )
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter(
                'esc_attr',
                [$this, 'escapeAttributes']
            ),
            new TwigFilter(
                'escape_quotes',
                [$this, 'escapeQuotes']
            ),
            new TwigFilter(
                'component_props_encode',
                [$this, 'encodeComponentProps']
            )
        ];
    }

    public function escapeAttributes(mixed $data): string
    {
        $attr = $data;
        if (is_object($data)) {
            $data = (array)$data;
        }
        if (is_array($data)) {
            $attr = json_encode($data, self::ATTRIBUTE_SAFE_JSON_FLAGS);
        }
        if (is_bool($attr)) {
            $attr = ($attr === true) ? 'true' : 'false';
        }

        return esc_attr($attr);
    }

    /**
     * @throws \Exception
     */
    public function getDataVarValue(string $dataVarExpression): mixed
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
            $context = [];
            foreach ($this->getDependsOnDataVars($dataVarConfig) as $dependsOnDataVarName) {
                try {
                    $dataVarValue = $this->dataVarsFinalValuesProvider->getDataVarFinalValue($dependsOnDataVarName);
                    $context[$dependsOnDataVarName] = $dataVarValue;
                } catch (\Exception|\Error) {
                    $context[$dependsOnDataVarName] = null;
                }
            }

            $value = $this->expressionLanguage->evaluate($dataVarConfig['value'], $context);
            if (is_string($value)) {
                $value = $this->matchDataVar($value);
            } elseif (is_array($value) || is_object($value)) {
                $value = $this->matchDataVarInArray($value);
            }

            return $value;
        } catch (\Exception|\Error) {
            return '';
        }
    }

    public function getNonEscapedDataVarValue(string $dataVarExpression, bool $forDisplay = true): string
    {
        try {
            $data = $this->getDataVarValue($dataVarExpression);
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

    public function getEscapedDataVarValue(string $dataVarExpression): string
    {
        try {
            $data = $this->getDataVarValue($dataVarExpression);
            $attr = $data;
            if (is_object($data)) {
                $data = (array)$data;
            }
            if (is_array($data)) {
                $attr = json_encode($data, self::ATTRIBUTE_SAFE_JSON_FLAGS);
            }
            if (is_bool($attr)) {
                $attr = ($attr === true) ? 'true' : 'false';
            }

            // Only an absent value is empty. 0, 0.0 and "0" are values, and a
            // truthiness test here collapsed all three to '' - so a count of zero
            // reached the page as an empty string and no numeric condition on it
            // could be written. Content had to carry
            // `expression_result("x.count > 0 ? 'yes' : 'no'")` to test a count at
            // all. getNonEscapedDataVarValue() has always used ?? for this; the
            // two only ever disagreed here.
            return $attr === null ? '' : esc_html((string)$attr);
        } catch (\Exception) {
            return '';
        }
    }

    public function getDynamicCssVarValue(string $name, string $value): string
    {
        if (in_array($value, [null, ''])) {
            return '';
        }

        return sprintf('%s: %s;', $name, $value);
    }

    /**
     * @throws \Exception
     */
    public function evaluateVisibilityCondition(string $dataVarExpression): mixed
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
                $dataVarExpression = str_replace(
                    sprintf("[[[%s]]]", $nonEscapedDataVarName),
                    sprintf(
                        "[^builderius_data_var('%s')|raw^]",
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
                $dataVarExpression = str_replace(
                    sprintf("[[%s]]", $escapedDataVarName),
                    sprintf(
                        "[^builderius_data_var_escaped('%s')|raw^]",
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
            $context = [];
            foreach ($this->getDependsOnDataVars($dataVarConfig) as $dependsOnDataVarName) {
                $dataVarValue = $this->dataVarsFinalValuesProvider->getDataVarFinalValue($dependsOnDataVarName);
                $context[$dependsOnDataVarName] = $dataVarValue;
            }

            $result = $this->expressionLanguage->evaluate($dataVarConfig['value'], $context);

            return $result == true;
        } catch (\Exception|\Error) {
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
    ): ?string {
        foreach (array_keys($availableVisibilityConditions) as $id) {
            if (str_contains($cssIdentivier, $id)) {
                return $availableVisibilityConditions[$id];
            }
        }

        return null;
    }

    /**
     * Escape a value for embedding in a Twig double-quoted string literal.
     *
     * Every caller does the same thing: concatenate the value into emitted
     * template source of the shape
     *
     *     [% if builderius_visibility_condition("<value>") == true %]
     *
     * which is compiled later, so the value goes through exactly one unescape
     * pass. Escaping quotes alone survives that only while the value contains
     * no backslashes. One does — a regex condition like matches("/\d+/"), or a
     * path comparison — and the pass eats it: at best the condition silently
     * changes meaning, at worst a trailing \" ends the string early and the
     * lexer takes the page down, the same way component properties did.
     *
     * Backslashes first, then quotes; the reverse order would escape the
     * backslashes the second step just introduced. For a value with no
     * backslashes this is byte-identical to the old behaviour, so existing
     * conditions are unaffected.
     */
    public function escapeQuotes(string $string): string
    {
        $escaped = str_replace(chr(92), chr(92) . chr(92), $string);

        return str_replace(chr(34), chr(92) . chr(34), $escaped);
    }

    /**
     * Encode component properties so they can never be read as template syntax.
     *
     * The properties are interpolated into template SOURCE that is stored and
     * compiled later, and that source nests: a single-quoted string emitting a
     * double-quoted one. Escaping a JSON payload correctly for both levels is
     * the bug factory this replaces — escape_quotes escaped quotes but not
     * backslashes, so json_encode's \" became an escaped backslash plus a LIVE
     * quote that ended the string early (killing the page with SyntaxError:
     * Unexpected character "[" once a property grew past a few hundred KB),
     * and its \\u00f1 lost the backslash to stripcslashes, arriving as a bare
     * u00f1 — the mangled-accents symptom.
     *
     * Base64 has no quotes and no backslashes, so there is nothing left to
     * escape at any nesting depth and no payload can terminate its own string.
     * getComponentHtmlContent() decodes it before anything else reads it;
     * content compiled before this change carries plain JSON and still works.
     */
    public function encodeComponentProps(string $json): string
    {
        // Convert BEFORE encoding. The [[...]] -> [^...^] pass runs over the
        // finished HTML, so once the payload is base64 it can no longer see
        // inside — a dynamic expression used as a property override would be
        // encoded verbatim and never evaluated.
        return 'cprops64:' . base64_encode($this->convertDataVarPlaceholders($json));
    }

    /**
     * Rewrite [[[name]]] / [[name]] placeholders into their resolver tokens.
     *
     * Mirrors the pass BuilderiusTemplateHtmlContentProvider runs over rendered
     * HTML, including its bracket-balancing for names that themselves contain
     * brackets. Kept here so component properties are converted before they are
     * encoded out of that pass's reach.
     */
    private function convertDataVarPlaceholders(string $subject): string
    {
        foreach ([
            ['/\[\[\[(.*?)]]]/s', '[[[%s]]]', "[^builderius_data_var('%s')|raw^]"],
            ['/\[\[(.*?)]]/s',     '[[%s]]',   "[^builderius_data_var_escaped('%s')|raw^]"],
        ] as [$pattern, $placeholder, $replacement]) {
            preg_match_all($pattern, $subject, $matches);
            foreach (array_unique($matches[1]) as $name) {
                $diff = substr_count($name, '[') - substr_count($name, ']');
                if ($diff > 0) {
                    $name .= str_repeat(']', $diff);
                }
                $subject = str_replace(
                    sprintf($placeholder, $name),
                    sprintf($replacement, str_replace("'", "\'", trim($name))),
                    $subject
                );
            }
        }

        return $subject;
    }

    private function getDependsOnDataVars(array $dataVarConfig): array
    {
        if ($dataVarConfig['name'] === 'no_cache') {
            $dependsOnDataVars = false;
        } else {
            $dependsOnDataVars = $this->cache->get(sprintf('%s_depends_on_data_vars', $dataVarConfig['name']));
        }
        if (false === $dependsOnDataVars) {
            $expression = $dataVarConfig['value'];
            $tokensStream = $this->lexer->tokenize($expression);
            $dependsOnDataVars = [];
            $prev = null;
            do {
                if (isset($current)) {
                    $prev = $current;
                }
                /** @var Token $current */
                $current = $tokensStream->current;
                /*if($current->type === 'string') {
                    $subTokensStream = $this->lexer->tokenize($current->value);
                    $internalExpression = false;
                    do {
                        if ($subTokensStream->current->type === 'punctuation' || $subTokensStream->current->type === 'operator') {
                            $internalExpression = true;
                            break;
                        } else {
                            $subTokensStream->next();
                        }
                    } while (!$subTokensStream->isEOF());
                    if ($internalExpression === true) {
                        $subDependsOnDataVars = $this->getDependsOnDataVars([
                            'name' => 'no_cache',
                            'type' => 'expression',
                            'value' => $current->value
                        ]);
                        foreach ($subDependsOnDataVars as $subDep) {
                            if (!in_array($subDep, $dependsOnDataVars)) {
                                $dependsOnDataVars[] = $subDep;
                            }
                        }
                    }
                }*/
                $tokensStream->next();
                $next = $tokensStream->current;
                if ($current->type === 'name' && $current->value !== 'true'
                    && $next->value !== '(' && (!$prev || ($prev->type !== 'punctuation'
                            || in_array($prev->value, ['(', ',', ':', ' '])))) {
                    if (!in_array($current->value, $dependsOnDataVars)) {
                        $dependsOnDataVars[] = $current->value;
                    }
                }
            } while (!$tokensStream->isEOF());
            if ($dataVarConfig['name'] !== 'no_cache') {
                $this->cache->set(sprintf('%s_depends_on_data_vars', $dataVarConfig['name']), $dependsOnDataVars);
            }
        }

        return $dependsOnDataVars;
    }

    protected function matchDataVar(string $value): string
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
                $this->getNonEscapedDataVarValue(trim($nonEscapedDataVarName)),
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
                $this->getEscapedDataVarValue(trim($escapedDataVarName)),
                $value
            );
        }

        return $value;
    }

    protected function matchDataVarInArray(object|array $value): object|array
    {
        foreach ((array)$value as $k => $v) {
            if (is_string($v)) {
                if (is_array($value)) {
                    $value[$k] = $this->matchDataVar($v);
                } else {
                    $value->$k = $this->matchDataVar($v);
                }
            } elseif (is_array($v) || is_object($v)) {
                if (is_array($value)) {
                    $value[$k] = $this->matchDataVarInArray($v);
                } else {
                    $value->$k = $this->matchDataVarInArray($v);
                }
            }
        }

        return $value;
    }
}
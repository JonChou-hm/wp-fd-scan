<?php

namespace Builderius\Bundle\ModuleBundle\Twig;

use Builderius\enshrined\svgSanitize\Sanitizer;
use Builderius\Twig\Extension\AbstractExtension;
use Builderius\Twig\TwigFunction;

class ModuleExtension extends AbstractExtension
{
    const NAME = 'builderius_module';
    const BOOL_HTML_ATTRIBUTES = [
    'checked',
    'disabled',
    'readonly',
    'required',
    'autofocus',
    'multiple',
    'selected',
    'hidden',
    'download',
    'novalidate',
    'formnovalidate',
    'ismap',
    'defer',
    'async',
    'controls',
    'loop',
    'muted',
    'autoplay',
    'playsinline',
    'default',
    'open',
    'inert',
    ];


    public function getName(): string
    {
        return self::NAME;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'builderius_format_htmlattributes',
                [$this, 'formatHtmlAttributes']
            ),
            new TwigFunction(
                'builderius_format_datetime',
                [$this, 'formatDateTime']
            ),
            new TwigFunction(
                'builderius_get_svg_attributes',
                [$this, 'getSvgAttributes']
            ),
            new TwigFunction(
                'builderius_get_svg_content',
                [$this, 'getSvgContent']
            ),
            new TwigFunction(
                'builderius_render_hidden_form_fields',
                [$this, 'renderHiddenFormFields']
            ),
            new TwigFunction(
                'builderius_get_form_field_names',
                [$this, 'getFormFieldNames']
            ),
            new TwigFunction(
                'builderius_filter_cookie_notice_htmlattributes',
                [$this, 'filterCookieNoticeHtmlAttributes']
            )
        ];
    }

    public function formatHtmlAttributes(array $value): string
    {
        $result = '';
        foreach ($value as $item) {
            /*
             * These rows come straight out of stored content, so neither field
             * is guaranteed to be a string. On PHP 8.4 that was 317 copies of
             *
             *     str_starts_with(): Passing null to parameter #1 ($haystack)
             *       of type string is deprecated
             *
             * in a single migration run (2026-10-08), and a deprecation today
             * is a TypeError in PHP 9.
             *
             * A row with no name is dropped rather than normalised. It cannot
             * be rendered — there is nothing to call it — and what it used to
             * produce was `="" ` loose in the markup, which is not an attribute
             * at all and breaks the tag it lands in.
             */
            $item['name'] = isset($item['name']) ? (string) $item['name'] : '';
            if ('' === trim($item['name'])) {
                continue;
            }
            if (in_array($item['name'], self::BOOL_HTML_ATTRIBUTES)) {
                if (in_array($item['value'], [false, 'false', 0, '0'], true)) {
                    continue;
                }
                $item['value'] = null;
            }
            if (str_starts_with($item['name'], 'data-expression')
                && str_starts_with((string) ($item['value'] ?? ''), '[[')) {
                if (preg_match('/^\[\[\[(.*?)]]]$/', $item['value'], $matches)) {
                    $result .= "[^((builderius_data_var(\"" . esc_attr($matches[1]) . "\")|raw))|raw^] ";
                } elseif (preg_match('/^\[\[(.*?)]]$/', $item['value'], $matches)) {
                    $result .= "[^((builderius_data_var_escaped(\"" . esc_attr($matches[1]) . "\")|raw))|raw^] ";
                }
            } else {
                if ($item['value'] === null || trim($item['value']) === '') {
                    /*
                     * An empty value is written OUT, not left bare.
                     *
                     * `<img src=x alt>` and `<img src=x alt="">` are the same
                     * thing to a parser — the bare form has the empty string as
                     * its value — so this was never the bug it looked like. But
                     * it reads like a dropped attribute, and someone reviewing
                     * their own markup concluded exactly that: a field report
                     * has `alt=""` "silently dropped", and twenty decorative
                     * images were rewritten to role="presentation" to work
                     * around a problem that did not exist.
                     *
                     * Boolean attributes stay bare, because `disabled` is the
                     * idiomatic form and `disabled=""` would be the odd one.
                     */
                    if (in_array($item['name'], self::BOOL_HTML_ATTRIBUTES)) {
                        $result .= $item['name'] . " ";
                    } else {
                        $result .= $item['name'] . '="" ';
                    }
                }else {
                    // First check if value contains any data vars
                    if (strpos($item['value'], '[[') !== false && strpos($item['value'], ']]') !== false) {
                        // Split the value into parts to handle mixed content
                        $parts = [];
                        $lastPos = 0;
                        
                        // Find all data vars (both [[ ]] and [[[ ]]]) and process them
                        if (preg_match_all('/(\[\[\[.*?\]\]\]|\[\[.*?\]\])/s', $item['value'], $matches, PREG_OFFSET_CAPTURE)) {
                            foreach ($matches[0] as $match) {
                                $dataVar = $match[0];
                                $pos = $match[1];
                                
                                // Add any text before this data var
                                if ($pos > $lastPos) {
                                    $parts[] = "'" . str_replace("'", "\\'", substr($item['value'], $lastPos, $pos - $lastPos)) . "'";
                                }
                                
                                // Process the data var
                                if (preg_match('/^\[\[\[(.*?)\]\]\]$/s', $dataVar, $innerMatch)) {
                                    $parts[] = "builderius_data_var('" . str_replace("'", "\\'", $innerMatch[1]) . "')|raw";
                                } elseif (preg_match('/^\[\[(.*?)\]\]$/s', $dataVar, $innerMatch)) {
                                    $parts[] = "builderius_data_var_escaped('" . str_replace("'", "\\'", $innerMatch[1]) . "')|raw";
                                }
                                
                                $lastPos = $pos + strlen($dataVar);
                            }
                            
                            // Add any remaining text after the last data var
                            if ($lastPos < strlen($item['value'])) {
                                $parts[] = "'" . str_replace("'", "\\'", substr($item['value'], $lastPos)) . "'";
                            }
                            
                            // Join all parts with Twig concatenation
                            $twigExpression = implode(' ~ ', $parts);
                            $result .= "[^('" . $item['name'] . "=\"' ~ (" . $twigExpression . ")|esc_attr ~ '\"')|raw^] ";
                        } else {
                            // Fallback to regular attribute
                            $result .= $item['name'] . "=\"" . esc_attr($item['value']) . "\" ";
                        }
                    } else {
                        // No data vars, regular attribute
                        $result .= $item['name'] . "=\"" . esc_attr($item['value']) . "\" ";
                    }
                }
            }
        }

        return trim($result);
    }

    public function filterCookieNoticeHtmlAttributes(array $value): array
    {
        foreach ($value as $i => $item) {
            if ($item['name'] === 'open') {
                unset($value[$i]);
            }
        }
        ksort($value);

        return $value;
    }

    public function formatDateTime(string $datetimeString, ?string $format = null): string
    {
        if (!$datetimeString || !$format || preg_match('/{{(.*?)}}/', $datetimeString) || preg_match('/{{{(.*?)}}}/', $datetimeString)) {
            return $datetimeString;
        }
        if (preg_match('/^\[\[\[(.*?)]]]$/', $datetimeString, $matches)) {
            return sprintf(
                "[^builderius_format_datetime(builderius_data_var('%s')|raw, \"%s\")^]",
                $matches[1],
                $format
            );
        } elseif (preg_match('/^\[\[(.*?)]]$/', $datetimeString, $matches)) {
            return sprintf(
                "[^builderius_format_datetime(builderius_data_var_escaped('%s')|raw, \"%s\")^]",
                $matches[1],
                $format
            );
        }
        try {
            $utcTimeZone = new \DateTimeZone('UTC');
            $datetime = new \DateTime($datetimeString, $utcTimeZone);

            return $datetime->format($format);
        } catch (\Exception) {
            return '';
        }
    }

    public function getSvgAttributes(string $input): string
    {
        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

        $input = $this->sanitizeSvg($input);
        if (empty(trim($input))) {
            return '';
        }
        $dom = new \DOMdocument();
        @$dom->loadHTML($input);
        $xpath = new \DOMXPath($dom);

        $attributes = '';
        $nodes = $xpath->query("//svg");
        if ($nodes) {
            $node = $nodes->item(0);
            if( $node->nodeType==XML_ELEMENT_NODE ) {
                foreach ($node->attributes as $attr) {
                    $attributes = $attributes . ' ' . $attr->nodeName . '="' . $attr->nodeValue . '"';
                }
            }
        }

        return $attributes;
    }

    public function getSvgContent(string $input): string
    {
        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

        $input = $this->sanitizeSvg($input);
        if (empty(trim($input))) {
            return '';
        }
        $dom = new \DOMdocument();
        @$dom->loadHTML($input);
        $xpath = new \DOMXPath($dom);
        $innerHtml = '';
        $nodes = $xpath->query("//svg");
        if ($nodes) {
            $node = $nodes->item(0);
            if( $node->nodeType==XML_ELEMENT_NODE ) {
                $innerHtml = $innerHtml . trim($node->nodeValue);
            }
        }
        $nodes = $xpath->query("//svg/*");
        if ($nodes) {
            foreach( $nodes as $node ) {
                $innerHtml = $innerHtml . $dom->saveHtml($node);
            }
        }

        return $innerHtml;
    }

    protected function sanitizeSvg(string $input): string
    {
        $sanitizer = new Sanitizer();
        $sanitizer->minify(true);
        $sanitizer->removeXMLTag(true);

        return trim($sanitizer->sanitize($input));
    }

    public function renderHiddenFormFields(array $fieldNames): string
    {
        $result = '';
        foreach ($_GET as $key => $value) {
            if (!in_array($key, $fieldNames)) {
                $result .= sprintf('<input type="hidden" name="%s" value="%s" />', $key, $value);
            }
        }

        return $result;
    }

    public function getFormFieldNames(array $fields): string
    {
        $names = [];
        foreach ($fields as $field) {
            preg_match('/name="(.*?)"/', $field, $nm);
            if (isset($nm[1]) && strlen($nm[1]) > 0) {
                $names[] = $nm[1];
            }
        }

        return !empty($names) ? sprintf('["%s"]', implode('","', $names)) : '[]';
    }
}
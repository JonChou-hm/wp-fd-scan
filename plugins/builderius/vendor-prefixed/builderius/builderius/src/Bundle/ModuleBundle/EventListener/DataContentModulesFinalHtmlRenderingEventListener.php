<?php

namespace Builderius\Bundle\ModuleBundle\EventListener;

use Builderius\Bundle\ModuleBundle\Helper\BuilderiusHtmlEncodingHint;
use Builderius\Bundle\ModuleBundle\Helper\MustacheTemplateRenderingHelper;
use Builderius\Bundle\TemplateBundle\Event\HtmlContainingEvent;
use Builderius\Bundle\TemplateBundle\Helper\ShortcodeUnescapeHelper;
use Builderius\Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class DataContentModulesFinalHtmlRenderingEventListener
{
    const CHARACTERS_TO_DECODE = ["&quot;", "&amp;", "&lt;", "&gt;", "&#039;"];

    public function __construct(
        private MustacheTemplateRenderingHelper $mustacheTemplateRenderingHelper,
        private ExpressionLanguage $expressionLanguage
    ) {
    }

    public function onBuilderiusHtmlRendered(HtmlContainingEvent $event): void
    {
        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        libxml_use_internal_errors(true);

        $html = $event->getHtml();
        //return;
        preg_match_all('/&(?:[[:alpha:]][[:alnum:]]*|#(?:[[:digit:]]+|[Xx][[:xdigit:]]+));/', $html, $matches);
        $f = [];
        if (!empty($matches[0])) {
            $uniqueMatches = array_unique($matches[0]);
            foreach ($uniqueMatches as $k => $match) {
                $key = '-|' . $k . '|-';
                $f[$key] = $match;
                $html = str_replace($match, $key, $html);
            }
        }

        $doc = BuilderiusHtmlEncodingHint::load($html);
        $doc->formatOutput = true;

        $xpath = new \DomXPath($doc);

        // Step 1: Build context from "data-b-interactive" and "data-b-context" attributes
        $context = [];
        $interactiveElements = $xpath->query('//*[@data-b-interactive and @data-b-context]');

        foreach ($interactiveElements as $element) {
            $interactiveKey = $element->getAttribute('data-b-interactive');
            $contextValue = $element->getAttribute('data-b-context');
            $context[$interactiveKey] = $contextValue;
        }


        // Step 2: Process elements with "data-b-bind--{attribute-name}" that have data-b-interactive
        $elementsWithBindings = $xpath->query('//*[@data-b-interactive and @*[starts-with(name(), "data-b-bind--")]]');

        foreach ($elementsWithBindings as $element) {
            foreach ($element->attributes as $attribute) {
                $attrName = $attribute->name;

                // Process only attributes starting with "data-b-bind--"
                if (str_starts_with($attrName, 'data-b-bind--')) {
                    $boundAttribute = substr($attrName, strlen('data-b-bind--'));
                    $expression = $attribute->value;

                    try {
                        $value = $this->expressionLanguage->evaluate($expression, $context);
                    } catch (\Exception) {
                        $value = '';
                    }

                    if (!is_scalar($value)) {
                        $value = json_encode($value);
                    }

                    // Update the corresponding attribute with the resolved value
                    $element->setAttribute($boundAttribute, $value);
                }
            }
        }

        // Step 3: Process elements with "data-b-text"
        $elementsWithTextBindings = $xpath->query('//*[@data-b-text]');

        foreach ($elementsWithTextBindings as $element) {
            $expression = $element->getAttribute('data-b-text');

            try {
                $value = $this->expressionLanguage->evaluate($expression, $context);
            } catch (\Exception) {
                $value = '';
            }
            if (!is_scalar($value)) {
                $value = json_encode($value);
            }

            // Replace innerText with the resolved value
            while ($element->hasChildNodes()) {
                $element->removeChild($element->firstChild);
            }
            $element->appendChild($doc->createTextNode($value));
        }

        // Step 4: Process template rendering (data-content and data-b-context)
        // data-b-context without data-b-interactive should be processed like data-content
        // data-b-context takes priority over data-content when both exist
        $dataContentElements = $xpath->query('//*[@data-content or (@data-b-context and not(@data-b-interactive))]');

        foreach ($dataContentElements as $dataContentElement) {
            $attr = $dataContentElement->attributes;
            
            // Check for data-b-context first (priority over data-content)
            $contextAttr = $attr->getNamedItem('data-b-context');
            $contentAttr = $attr->getNamedItem('data-content');
            
            $dataContent = null;
            if ($contextAttr && !empty($contextAttr->nodeValue) && !$dataContentElement->hasAttribute('data-b-interactive')) {
                // Use data-b-context if it exists and element has no data-b-interactive
                $dataContent = $contextAttr->nodeValue;
            } elseif ($contentAttr && !empty($contentAttr->nodeValue)) {
                // Fall back to data-content
                $dataContent = $contentAttr->nodeValue;
            }
            
            if (!empty($dataContent)) {
                foreach ($f as $k => $match) {
                    if (in_array($match, self::CHARACTERS_TO_DECODE)) {
                        $dataContent = str_replace($k, $match, $dataContent);
                        // Also replace backslash-escaped placeholders
                        $dataContent = str_replace('\\' . $k, $match, $dataContent);
                    }
                }
                
                // Note: backslash-escaped entities like \&quot; are JSON escape sequences
                // for quotes inside string values - the backslash MUST be preserved
                // so that html_entity_decode produces \" (valid JSON) not " (broken JSON)
                
                // DECODE ONLY IF IT IS ACTUALLY STILL ENCODED.
                //
                // DOMDocument already decodes attribute values, so nodeValue is
                // normally valid JSON as it stands. Decoding again turns entities
                // that are CONTENT — a post whose markup contains &quot;, which
                // esc_attr wrote as &amp;quot; and the DOM handed back as &quot; —
                // into bare quotes inside a JSON string. json_decode then fails,
                // is_array() is false, and the collection silently renders nothing
                // on the frontend while working in the editor (BLDR-338).
                //
                // Some callers do still pass an encoded value, so keep that path:
                // try as-is first, and only fall back to decoding.
                $decodedContent = json_decode($dataContent, true);
                if (!is_array($decodedContent)) {
                    $decodedContent = json_decode(
                        html_entity_decode($dataContent, ENT_QUOTES, 'UTF-8'),
                        true
                    );
                }
                $dataContent = $decodedContent;
                if (is_array($dataContent)) {
                    $globals = null;
                    $glob = $attr->getNamedItem('data-globals');
                    if (!empty($glob->nodeValue)) {
                        $globals = $glob->nodeValue;
                        foreach ($f as $k => $match) {
                            if (in_array($match, self::CHARACTERS_TO_DECODE)) {
                                $globals = str_replace($k, $match, $globals);
                            }
                        }
                        // Same reasoning as the context value above.
                        $decodedGlobals = json_decode($globals, true);
                        if (!is_array($decodedGlobals)) {
                            $decodedGlobals = json_decode(
                                html_entity_decode($globals, ENT_QUOTES, 'UTF-8'),
                                true
                            );
                        }
                        $globals = $decodedGlobals;
                    }
                    $originalTmpls = [];
                    $virtualTmpl = $doc->createElement('template');
                    $virtualTmpl->setAttribute('class', 'uniParentTmpl');
                    foreach ($dataContentElement->childNodes as $childNode) {
                        if (property_exists($childNode, 'tagName') && $childNode->tagName === 'template') {
                            $originalTmpls[] = $childNode;
                        }
                    }
                    if (!empty($originalTmpls)) {
                        foreach ($originalTmpls as $tmpl) {
                            $virtualTmpl->appendChild(clone $tmpl);
                        }

                        $decodedVirtualTmpl = $this->decodeDomElement($virtualTmpl, $f);
                        $rendered = $this->mustacheTemplateRenderingHelper->render($decodedVirtualTmpl, $dataContent, $globals);

                        $this->mustacheTemplateRenderingHelper->appendHTML($dataContentElement, $rendered);
                        
                        // Check if this is SSR mode (data-ssr attribute present)
                        $ssr = $attr->getNamedItem('data-ssr');
                        if ($ssr && $ssr->nodeValue === 'true') {
                            // In SSR mode, remove the original templates from the DOM
                            // since we've already processed them and rendered the content
                            foreach ($originalTmpls as $tmpl) {
                                if ($tmpl->parentNode) {
                                    $tmpl->parentNode->removeChild($tmpl);
                                }
                            }
                            
                            // Remove mustache-related attributes
                            $dataContentElement->removeAttribute('data-content');
                            $dataContentElement->removeAttribute('data-b-context');
                            $dataContentElement->removeAttribute('data-globals');
                            $dataContentElement->removeAttribute('data-source-url');
                            $dataContentElement->removeAttribute('data-ssr');
                            
                            // Remove any data attributes related to mustache templating
                            $attributesToRemove = [];
                            foreach ($dataContentElement->attributes as $attribute) {
                                $attrName = $attribute->name;
                                if (str_starts_with($attrName, 'data-source') || 
                                    str_starts_with($attrName, 'data-when') ||
                                    str_starts_with($attrName, 'data-if') ||
                                    str_starts_with($attrName, 'data-section') ||
                                    str_starts_with($attrName, 'data-partial') ||
                                    str_starts_with($attrName, 'data-condition') ||
                                    str_starts_with($attrName, 'data-recursive-name')) {
                                    $attributesToRemove[] = $attrName;
                                }
                            }
                            
                            foreach ($attributesToRemove as $attrName) {
                                $dataContentElement->removeAttribute($attrName);
                            }

                            // Clean up has and data-source attributes from nested subcollection elements
                            $this->cleanupNestedCollectionAttributes($dataContentElement);
                        }
                    }
                }
            }
        }
        
        
        $html = preg_replace('~<(?:!DOCTYPE|/?(?:html|body))[^>]*>\s*~i', '', html_entity_decode($doc->saveHTML(), ENT_QUOTES, 'UTF-8'));
        
        // The encoding hint is gone from the DOM before this, so there is
        // nothing left here to strip. It used to be a string replacement of the
        // PROCESSING-INSTRUCTION spelling, which newer libxml does not produce -
        // it writes a bogus comment instead, and that went out to the front end.
        /*$beautify = new HtmlBeautifyHelper();
        $html = $beautify->beautify($html);*/
        $html = str_replace(
            "%7B%7B",
            "{{",
            str_replace(
                "%7D%7D",
                "}}",
                str_replace(
                    "%7B%7B%7B",
                    "{{{",
                    str_replace(
                        "%7D%7D%7D",
                        "}}}",
                        str_replace(
                            "&amp;&amp;",
                            "&&",
                            $html
                        )
                    )
                )
            )
        );

        $xpath = new \DomXPath($doc);
        $elsWithDataContent = $xpath->query('//*[@data-content]');
        foreach ($elsWithDataContent as $dataEl) {
            $origAttr = $dataEl->getAttribute('data-content');
            
            // Clean backslash-escaped entities from the attribute before processing
            $cleanedAttr = str_replace('\&quot;', '&quot;', $origAttr);
            $cleanedAttr = str_replace('\&amp;', '&amp;', $cleanedAttr);
            $cleanedAttr = str_replace('\&lt;', '&lt;', $cleanedAttr);
            $cleanedAttr = str_replace('\&gt;', '&gt;', $cleanedAttr);
            $cleanedAttr = str_replace('\&#039;', '&#039;', $cleanedAttr);
            
            $dataCont = esc_attr($cleanedAttr);
            $html = str_replace($origAttr, $dataCont, $html);
        }
        $elsWithDataGlobals = $xpath->query('//*[@data-globals]');
        foreach ($elsWithDataGlobals as $dataEl) {
            $origAttr = $dataEl->getAttribute('data-globals');
            
            // Clean backslash-escaped entities from the attribute before processing
            $cleanedAttr = str_replace('\&quot;', '&quot;', $origAttr);
            $cleanedAttr = str_replace('\&amp;', '&amp;', $cleanedAttr);
            $cleanedAttr = str_replace('\&lt;', '&lt;', $cleanedAttr);
            $cleanedAttr = str_replace('\&gt;', '&gt;', $cleanedAttr);
            $cleanedAttr = str_replace('\&#039;', '&#039;', $cleanedAttr);
            
            $dataCont = esc_attr($cleanedAttr);
            $html = str_replace($origAttr, $dataCont, $html);
        }
        foreach ($f as $k => $match) {
            $html = str_replace($k, $match, $html);
        }
        foreach ($f as $k => $match) {
            $html = str_replace(urlencode($k), $match, $html);
        }
        libxml_clear_errors();
        $html = str_replace(
            "&amp;&amp;",
            "&&",
            $html
        );
        preg_match_all('/\{\{(.*?)}}/s', $html, $localVars);
        foreach ($localVars[1] as $localVar) {
            // Only decode if the content actually contains URL-encoded characters
            if (preg_match('/%[0-9A-Fa-f]{2}/', $localVar)) {
                // Replace + with a placeholder before decoding to preserve literal + signs
                $placeholder = '___PLUS_SIGN___';
                $localVarWithPlaceholder = str_replace('+', $placeholder, $localVar);
                $decodedVar = urldecode($localVarWithPlaceholder);
                // Restore the + signs
                $decodedVar = str_replace($placeholder, '+', $decodedVar);
                
                $html = str_replace(
                    sprintf("{{%s}}", $localVar),
                    sprintf("{{%s}}", $decodedVar),
                    $html
                );
            }
        }

        // Process deferred shortcodes after Mustache rendering is complete
        $html = $this->processDeferredShortcodes($html);

        // Final cleanup: Remove any remaining data-ssr attributes
        $html = preg_replace('/\s*data-ssr="[^"]*"/', '', $html);

        $event->setHtml($html . "\n");
    }

    private function decodeDomElement(\DomNode $element, array $characters): \DomNode
    {
        if ($element->hasAttributes()) {
            $attr = $element->attributes;
            /** @var \DOMAttr $attribute */
            foreach ($attr as $attribute) {
                $attrName = $attribute->name;
                $attrValue = $attribute->value;
                foreach ($characters as $k => $match) {
                    if (in_array($match, self::CHARACTERS_TO_DECODE)) {
                        $attrValue = str_replace($k, $match, $attrValue);
                    }
                }
                foreach ($characters as $k => $match) {
                    if (in_array($match, self::CHARACTERS_TO_DECODE)) {
                        $attrValue = str_replace(urlencode($k), $match, $attrValue);
                    }
                }
                $attrValue = html_entity_decode($attrValue, ENT_QUOTES, 'UTF-8');
                $element->setAttribute($attrName, $attrValue);
            }
        }
        if ($element->hasChildNodes()) {
            foreach ($element->childNodes as $child) {
                $this->decodeDomElement($child, $characters);
            }
        }

        return $element;
    }

    /**
     * Process deferred shortcodes after Mustache rendering is complete
     * This ensures shortcodes with Mustache variables are processed correctly
     * Note: Shortcodes inside <template> tags are NOT processed as they are template content
     */
    private function processDeferredShortcodes(string $html): string
    {
        // Check if HTML still contains shortcodes that need processing
        // (This happens when shortcode processing was deferred due to Mustache syntax)
        if (preg_match('/\[[a-zA-Z_][a-zA-Z0-9_-]*(?:\s+[^\[\]]*)?]/', $html)) {
            // First, temporarily replace template contents to protect them
            $templatePlaceholders = [];
            $placeholderIndex = 0;
            
            $html = preg_replace_callback(
                '/(<template[^>]*>)(.*?)(<\/template>)/is',
                function ($matches) use (&$templatePlaceholders, &$placeholderIndex) {
                    $placeholder = "___TEMPLATE_PLACEHOLDER_{$placeholderIndex}___";
                    $templatePlaceholders[$placeholder] = $matches[2]; // Store only inner content
                    $placeholderIndex++;
                    return $matches[1] . $placeholder . $matches[3]; // Keep template tags, replace content
                },
                $html
            );
            
            // Process shortcodes in the remaining HTML (outside templates)
            $html = ShortcodeUnescapeHelper::doBlocksAndShortcode($html);
            
            // Restore template contents
            foreach ($templatePlaceholders as $placeholder => $originalContent) {
                $html = str_replace($placeholder, $originalContent, $html);
            }
        }

        return $html;
    }

    /**
     * Recursively clean up has and data-source attributes from nested subcollection elements
     * This is needed for SSR mode where rendered content should not have collection behavior attributes
     */
    private function cleanupNestedCollectionAttributes(\DOMElement $element): void
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                // Remove has and data-source attributes from subcollection elements
                if ($child->hasAttribute('has')) {
                    $child->removeAttribute('has');
                }
                if ($child->hasAttribute('data-source')) {
                    $child->removeAttribute('data-source');
                }
                if ($child->hasAttribute('data-section')) {
                    $child->removeAttribute('data-section');
                }
                if ($child->hasAttribute('data-when')) {
                    $child->removeAttribute('data-when');
                }

                // Recursively clean child elements
                $this->cleanupNestedCollectionAttributes($child);
            }
        }
    }
}
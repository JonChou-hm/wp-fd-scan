<?php

namespace Builderius\Bundle\ModuleBundle\Helper;

use Builderius\Bundle\ExpressionLanguageBundle\ExpressionLanguage;
use Builderius\Mustache\Cache\FilesystemCache;
use Builderius\Mustache\Engine;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

class MustacheTemplateRenderingHelper
{
    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img',
        'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    private array $partials = [];
    private array $specs = [];

    public function __construct(
        private ExpressionLanguage $expressionLanguage
    ) {
    }

    public function render($mustacheTemplateNode, array $dataContent, ?array $globals = null): string
    {
        $this->partials = [];
        $this->specs = [];

        $traversed = $this->traverseTmpl($mustacheTemplateNode);
        $conditions = [];
        foreach ($this->partials as $name => $parts) {
            $conditions[$name] = str_replace(
                ["%7B%7B%7B", "%7D%7D%7D", "%7B%7B", "%7D%7D"],
                ["{{{", "}}}", "{{", "}}"],
                implode('', $parts)
            );
        }

        $dataExprRegex = '/(data-expression+(-+[a-z]+)*=(\'|"){{(.*?)}}(\'|")|data-expression+(-+[a-z]+)*=(\'|"){{{(.*?)}}}(\'|"))/';
        $dataVarRegex = '/[^{]{{[^{].*?[^}]}}[^}]|[^{]{{{[^{].*?[^}]}}}[^}]/';
        if (!empty($conditions)) {
            foreach ($conditions as $k => $condition) {
                preg_match($dataExprRegex, $condition, $matched);
                if (!empty($matched)) {
                    preg_match($dataVarRegex, $matched[0], $submatched);
                    if (!empty($submatched)) {
                        $submatched = $submatched[0];
                        $first = substr($submatched, 0, 1);
                        if ('{' !== $first) {
                            $submatched = ltrim($submatched, $submatched[0]);
                        }
                        $last = substr($submatched, -1);
                        if ('}' !== $last) {
                            $submatched = rtrim($submatched, $last);
                        }
                        $conditions[$k] = str_replace($matched[0], $submatched, $condition);
                    }
                }
            }
        }

        preg_match($dataExprRegex, $traversed, $matched2);
        if (!empty($matched2)) {
            preg_match($dataVarRegex, $matched2[0], $submatched2);
            if (!empty($submatched2)) {
                $submatched2 = $submatched2[0];
                $first = substr($submatched2, 0, 1);
                if ('{' !== $first) {
                    $submatched2 = ltrim($submatched2, $submatched2[0]);
                }
                $last = substr($submatched2, -1);
                if ('}' !== $last) {
                    $submatched2 = rtrim($submatched2, $last);
                }
                $traversed = str_replace($matched2[0], $submatched2, $traversed);
            }
        }

        // Ensure the cache directory exists
        $uploadDir = wp_upload_dir()['basedir'];
        $cacheDir = sprintf('%s/builderius/cache/mustache-templates/', $uploadDir);
        if (!file_exists($cacheDir)) {
            wp_mkdir_p($cacheDir);
        }

        $fsCache = new FilesystemCache($cacheDir);

        $m = new Engine(['cache' => $fsCache]);
        $m->setExpressionLanguage($this->expressionLanguage);

        // Expand recursive templates in the main template
        $traversed = $this->expandRecursiveTemplates($traversed, $conditions);

        // Also expand recursive templates in each partial
        $expandedConditions = [];
        foreach ($conditions as $name => $content) {
            $expandedConditions[$name] = $this->expandRecursiveTemplates($content, $conditions);
        }

        $m->setPartials($expandedConditions);
        if (null === $globals) {
            $globals = $this->specs;
        } else {
            $globals = array_merge($globals, $this->specs);
        }

        $processedContext = $this->preprocessContext($dataContent);

        $rendered = $m->render($traversed, $processedContext, $globals);

        return preg_replace('/^\s*[\r\n]+/m', '', trim($rendered));
    }

    protected function preprocessContext(array $context): array
    {
        foreach ($context as $index => $value) {
            if (is_array($value)) {
                if (!isset($value['index'])) {
                    $context[$index]['index'] = $index;
                }
                foreach ($value as $key => $subvalue) {
                    if (is_array($subvalue)) {
                        if (isset($subvalue[0])) {
                            $context[$index][$key] = $this->preprocessContext($subvalue);
                        } elseif (empty($subvalue)) {
                            // Wrap only empty arrays in ArrayObject to make them truthy (JS-like behavior)
                            // This fixes expressions like "children && is_empty(children)" where children=[]
                            $context[$index][$key] = new \ArrayObject($subvalue);
                        }
                        // Non-empty associative arrays (e.g. media: {url, alt_text}) are left as-is
                        // so Mustache dot notation ({{media.url}}) can resolve them correctly
                    }
                }
            } elseif(is_object($value) && !property_exists($value, 'index')) {
                $value->index = $index;
            }
        }

        return $context;
    }

    protected function traverseTmpl($targetNode): string
    {
        $onlyTagRegex = '/<[a-zA-Z]+[a-zA-Z-_:0-9]*( [a-zA-Z-_:0-9]+(=(\'|").+(\'|"))?)*\/? *>/';
        $nodeName = $targetNode->nodeName;
        $data = [];
        $conditionVar = null;
        $cloned = null;
        $openingTag = '';

        if ($targetNode instanceof DOMElement) {
            // Check if this is a collection source node (template or has="subcollection")
            $isCollectionSource = $this->isCollectionSourceNode($targetNode);
            $isTemplate = 'template' === $nodeName;

            $source = $targetNode->getAttribute('data-source') ? : ($targetNode->getAttribute('data-section') ? : ($targetNode->getAttribute('data-when') ? : null));
            $condition = $targetNode->getAttribute('data-condition') ? : ($targetNode->getAttribute('data-partial') ? : ($targetNode->getAttribute('data-if') ? : null));
            $recursiveName = $targetNode->getAttribute('data-recursive-name') ? : ($targetNode->getAttribute('data-partial-name') ? : ($targetNode->getAttribute('data-if-name') ? : null));
            
            // Strip outer {{}} from source, condition, and recursiveName if present
            $curlyReplaceReg = '/^\{\{+|\}+\}$/';
            if ($source) {
                $source = preg_replace($curlyReplaceReg, '', $source);
            }
            if ($condition) {
                $condition = preg_replace($curlyReplaceReg, '', $condition);
                // Decode HTML entities in conditions
                $condition = html_entity_decode($condition, ENT_QUOTES);
            }
            if ($recursiveName) {
                $recursiveName = preg_replace($curlyReplaceReg, '', $recursiveName);
            }

            // Apply attribute restrictions (match JavaScript behavior)
            // - data-condition: any element (existing behavior)
            // - data-source: only <template> or has="subcollection" elements
            // - data-recursive-name: only <template> elements
            if (!$isCollectionSource) {
                $source = null; // data-source only on templates or subcollections
            }
            if (!$isTemplate) {
                $recursiveName = null; // data-recursive-name only on templates
            }

            if (!in_array($nodeName, ['builderius-collection', 'builderius-collection-ul', 'template'])) {
                $cloned = clone $targetNode;
            }

            $children = $targetNode->childNodes;

            if ('template' === $nodeName && $targetNode->nodeName !== 'builderius-dynamic-table') {
                if (str_contains($targetNode->getAttribute('class'), 'uniParentTmpl')) {
                    $data[] = '{{#.}}';
                } else if (!is_null($condition) || !is_null($recursiveName)) {
                    $conditionVar = !is_null($recursiveName) ? $recursiveName : ('a' . uniqid());
                    if (!is_null($condition)) {
                        $data[] = sprintf('{{> %s ? "%s" : ""}}', $condition, $conditionVar);
                    } else {
                        $data[] = sprintf('{{> %s}}', $conditionVar);
                    }
                } else if (!is_null($source)) {
                    $data[] = sprintf('{{#%s}}', $source);
                }
            } else if ($isCollectionSource && !is_null($source)) {
                // Handle has="subcollection" elements with data-source

                // Prepare the opening tag by removing collection attributes
                if ($cloned) {
                    $cloned->removeAttribute('data-source');
                    $cloned->removeAttribute('data-section');
                    $cloned->removeAttribute('data-when');
                    $cloned->removeAttribute('data-condition');
                    $cloned->removeAttribute('data-if');
                    $cloned->removeAttribute('data-partial');
                    $cloned->removeAttribute('data-recursive-name');
                    $cloned->removeAttribute('data-partial-name');
                    $cloned->removeAttribute('data-if-name');
                    $cloned->removeAttribute('has');
                    $cloned->removeAttribute('data-ssr');

                    $this->setInnerHTML($cloned, '');
                    $copiedOuterHtml = $this->getOuterHTML($cloned);
                    preg_match($onlyTagRegex, $copiedOuterHtml, $matched);
                    $openingTag = !empty($matched) ? $matched[0] : '';
                }

                // Check if we also have a condition - if so, wrap everything in a conditional partial
                if (!is_null($condition) || !is_null($recursiveName)) {
                    // Create conditional partial that wraps the source loop
                    $conditionVar = !is_null($recursiveName) ? $recursiveName : ('a' . uniqid());
                    if (!is_null($condition)) {
                        $data[] = sprintf('{{> %s ? "%s" : ""}}', $condition, $conditionVar);
                    } else {
                        $data[] = sprintf('{{> %s}}', $conditionVar);
                    }
                    // Opening tag and source loop will be added to partial in the child processing section
                } else {
                    // No condition - simple data-source loop
                    // Output: <ul>{{#items}}...{{/items}}</ul>
                    $data[] = $openingTag;
                    $data[] = sprintf('{{#%s}}', $source);
                }
            } else if (!is_null($condition) || !is_null($recursiveName)) {
                // Handle conditional attributes on real HTML tags using partial mechanism
                $conditionVar = !is_null($recursiveName) ? $recursiveName : ('a' . uniqid());
                if (!is_null($condition)) {
                    $data[] = sprintf('{{> %s ? "%s" : ""}}', $condition, $conditionVar);
                } else {
                    $data[] = sprintf('{{> %s}}', $conditionVar);
                }

                // Remove conditional attributes from cloned element and store the opening tag
                if ($cloned) {
                    $cloned->removeAttribute('data-condition');
                    $cloned->removeAttribute('data-if');
                    $cloned->removeAttribute('data-partial');
                    $cloned->removeAttribute('data-recursive-name');
                    $cloned->removeAttribute('data-partial-name');
                    $cloned->removeAttribute('data-if-name');

                    // Generate opening tag for the partial
                    $this->setInnerHTML($cloned, '');
                    $copiedOuterHtml = $this->getOuterHTML($cloned);
                    preg_match($onlyTagRegex, $copiedOuterHtml, $matched);
                    $openingTag = !empty($matched) ? $matched[0] : '';

                    // Initialize partial with opening tag for standard HTML elements
                    if (!isset($this->partials[$conditionVar])) {
                        $this->partials[$conditionVar] = [];
                    }
                    $this->partials[$conditionVar][] = $openingTag;
                }
            } else {
                if (in_array($nodeName, ['builderius-fancy-select']) && $cloned) {
                    $copiedInnerHtml = $this->getInnerHTML($cloned);
                    $this->setInnerHTML($cloned, '');
                    $copiedOuterHtml = $this->getOuterHTML($cloned);
                    preg_match($onlyTagRegex, $copiedOuterHtml, $matched);
                    $openingTag = !empty($matched) ? $matched[0] : '';
                    $data[] = $openingTag;
                    $data[] = '{{=<%% %%>=}}';
                    $data[] = $copiedInnerHtml;
                    $children = [];
                } else if ($cloned) {
                    $isAttr = $cloned->getAttribute('is') ? : null;

                    if ($isAttr && str_contains($isAttr, 'builderius')) {
                        foreach ($cloned->attributes as $a) {
                            if (!in_array($a->name, ['data-content', 'data-globals', 'data-tab', 'data-tab-panel'])) {
                                preg_match('/{{.*?}}/', $a->value, $submatched);
                                if (!empty($submatched)) {
                                    $parti = 'a' . md5($a->value);
                                    $this->specs[$parti] = $a->value;
                                    $cloned->setAttribute($a->name, sprintf('{{%s}}', $parti));
                                }
                            }
                        }
                    }
                    $this->setInnerHTML($cloned, '');
                    $copiedOuterHtml = $this->getOuterHTML($cloned);
                    preg_match($onlyTagRegex, $copiedOuterHtml, $matched);
                    $openingTag = !empty($matched) ? $matched[0] : '';
                    $data[] = $openingTag;
                } else {
                    $data[] = $this->getOuterHTML($targetNode);
                }
            }

            foreach ($children as $child) {
                $childData = $this->traverseTmpl($child);

                // If both source (loop) and condition exist, wrap child with loop
                if (!is_null($source) && !is_null($condition) && !is_null($conditionVar)) {
                    // Skip wrapping for empty/whitespace-only content
                    if (trim($childData) === '') {
                        continue;
                    }
                    // Wrap each child with the loop iterator (matches JavaScript line 685)
                    $childData = sprintf('{{#%s}}%s{{/%s}}', $source, $childData, $source);
                }

                if (!is_null($conditionVar)) {
                    if (!isset($this->partials[$conditionVar])) {
                        $this->partials[$conditionVar] = [];
                    }
                    $this->partials[$conditionVar][] = $childData;
                } else {
                    $data[] = $childData;
                }
            }

            //after
            if ('template' === $nodeName) {
                if (str_contains($targetNode->getAttribute('class'), 'uniParentTmpl')) {
                    $data[] = '{{/.}}';
                } else if (!is_null($source) && is_null($condition)) {
                    $data[] = sprintf('{{/%s}}', $source);
                }
            } else if ($isCollectionSource && !is_null($source) && is_null($condition) && is_null($recursiveName)) {
                // Close the loop for subcollection elements (only if no condition - conditions go in partials)
                $data[] = sprintf('{{/%s}}', $source);

                // Add the closing tag after the loop
                if ($cloned && !empty($openingTag)) {
                    $closingTag = '</' . $nodeName . '>';
                    $data[] = $closingTag;
                }
            } else if ($isCollectionSource && !is_null($conditionVar) && !is_null($source)) {
                // Subcollection with condition: wrap the partial content with opening tag, loop, and closing tag
                if (isset($this->partials[$conditionVar]) && $cloned && !empty($openingTag)) {
                    $closingTag = '</' . $nodeName . '>';
                    // Wrap: <ul> + content (already has loops from child wrapping) + </ul>
                    // (matches JavaScript line 726 - no loop added here!)
                    $wrappedContent = $openingTag . implode('', $this->partials[$conditionVar]) . $closingTag;
                    $this->partials[$conditionVar] = [$wrappedContent];
                }
            } else {
                if (in_array($nodeName, ['builderius-fancy-select']) && $cloned) {
                    $data[] = '<%%={{ }}=%%>';
                    $closingTag = '</' . $nodeName . '>';
                    $data[] = $closingTag;
                } else if (!is_null($conditionVar) && $cloned && !empty($openingTag)) {
                    // Add closing tag to conditional partial
                    $closingTag = '</' . $nodeName . '>';
                    $this->partials[$conditionVar][] = $closingTag;
                } else if (!in_array($nodeName, self::VOID_ELEMENTS) && $cloned && !empty($openingTag)) {
                    // Compute the closing tag based on the element's tag name
                    $closingTag = '</' . $nodeName . '>';

                    // Add closing tag to the same place as child content went (partial or data)
                    if (!is_null($conditionVar)) {
                        $this->partials[$conditionVar][] = $closingTag;
                    } else {
                        $data[] = $closingTag;
                    }
                }
            }
        } else if ($targetNode instanceof DOMText) {
            $data[] = $targetNode->nodeValue;
        }

        return str_replace(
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
                        implode('', $data)
                    )
                )
            )
        );
    }

    private function getInnerHTML(DOMElement $element): string
    {
        $doc = $element->ownerDocument;

        $html = '';

        foreach ($element->childNodes as $node) {
            $html .= $doc->saveHTML($node);
        }

        return $html;
    }

    private function setInnerHTML(DOMElement $element, string $html): void
    {
        while ($element->hasChildNodes())
            $element->removeChild($element->firstChild);
        if (!empty($html)) {
            $fragment = $element->ownerDocument->createDocumentFragment();
            $fragment->appendXML($html);
            $element->appendChild($fragment);
        }
    }

    private function getOuterHTML(DOMElement $element): string
    {
        $doc = new DOMDocument();
        $doc->appendChild($doc->importNode($element, true));

        return $doc->saveHTML();
    }

    public function appendHTML(DOMNode $parent, $source): void
    {
        // Every child of <body> is copied below, so a hint libxml decided to
        // leave INSIDE the body would be copied with it.
        $tmpDoc = BuilderiusHtmlEncodingHint::load($source);
        $body = $tmpDoc->getElementsByTagName('body')->item(0);
        if ($body instanceof DOMElement) {
            foreach ($tmpDoc->getElementsByTagName('body')->item(0)->childNodes as $node) {
                $node = $parent->ownerDocument->importNode($node, true);
                $parent->appendChild($node);
            }
        }
    }

    private function expandRecursiveTemplates($template, $partials, $depth = 0, $maxDepth = 5): string
    {
        if ($depth >= $maxDepth) {
            return $template;
        }

        $expanded = $template;
        
        foreach ($partials as $partialName => $partialContent) {
            $partialCall = '{{> ' . $partialName . '}}';
            if (strpos($expanded, $partialCall) !== false) {
                $expandedPartialContent = $this->expandRecursiveTemplates($partialContent, $partials, $depth + 1, $maxDepth);
                $expanded = str_replace($partialCall, $expandedPartialContent, $expanded);
            }
        }

        return $expanded;
    }

    /**
     * Determines if a node should be treated as a collection source
     * Matches both <template> elements and elements with has="subcollection"
     */
    private function isCollectionSourceNode(DOMElement $node): bool
    {
        // <template> elements are always collection sources
        if ('template' === $node->nodeName) {
            return true;
        }

        // Check for has="subcollection" (supports multiple space-separated behaviors)
        if ($node->hasAttribute('has')) {
            $hasValue = $node->getAttribute('has');
            $behaviors = preg_split('/\s+/', trim($hasValue));
            return in_array('subcollection', $behaviors);
        }

        return false;
    }
}
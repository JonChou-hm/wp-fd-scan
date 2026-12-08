<?php

namespace Builderius\Bundle\SettingBundle\Validation\Rule;

use Builderius\Bundle\SettingBundle\Validation\Exta\SvgAllowedAttributes;
use Builderius\enshrined\svgSanitize\Sanitizer;
use Builderius\Respect\Validation\Rules\AbstractRule;

class Svg extends AbstractRule
{
    /**
     * What the sanitizer took out, in words — read by the exception to say
     * which attribute or element is the problem. Without it the message is
     * the whole SVG followed by "is not valid", which names neither what is
     * wrong nor where, and leaves a page with several icons on it unfixable
     * by anything but guesswork.
     */
    public string $removed = 'it contains markup that cannot be stored';

    /**
     * {@inheritDoc}
     */
    public function validate($input) : bool
    {
        $formattedInput = trim(
            str_replace(
                '> <',
                '><',
                preg_replace(
                    '/\\s+/',
                    ' ',
                    str_replace(
                        '\t',
                        '',
                        str_replace(
                            '\n',
                            '',
                            $input
                        )
                    )
                )
            )
        );
        /*
         * SAY NO; NEVER THROW.
         *
         * The sanitizer requires the value to BE one `<svg>` document: its
         * XPath helper throws `LogicException: Got 0 svg elements, expected
         * exactly one` for anything else. Nothing on the way out catches it —
         * `assert()` in the schema chain element propagates, and so does
         * `addValue()` — so a value as ordinary as an icon still wrapped in the
         * `<div>` it was copied with reached the user as a crash instead of a
         * message, and the save it was part of simply failed.
         *
         * Checked first, so the reason can name the actual problem rather than
         * the attribute inventory of a comparison that never ran. The catch
         * stays as well, for whatever else the sanitizer cannot read.
         */
        $shape = $this->describeShape($input);
        if ($shape !== null) {
            $this->removed = $shape;

            return false;
        }

        $sanitizer = new Sanitizer();
        $sanitizer->minify(true);
        $sanitizer->removeXMLTag(true);
        $sanitizer->setAllowedAttrs(new SvgAllowedAttributes());
        try {
            $sanitizedInput = trim($sanitizer->sanitize($input));
        } catch (\Throwable $e) {
            $this->removed = 'it could not be read as a single <svg> element';

            return false;
        }

        $inputAttributes = $this->getSvgAttributes($input);
        ksort($inputAttributes);
        $sanitizedAttributes = $this->getSvgAttributes($sanitizedInput);
        ksort($sanitizedAttributes);

        $inputContent = $this->getSvgContent($formattedInput);
        $sanitizedContent = $this->getSvgContent($sanitizedInput);

        $isValid = $inputAttributes === $sanitizedAttributes && $inputContent === $sanitizedContent;
        if (!$isValid) {
            $this->removed = $this->describeDifference($input, $sanitizedInput);
        }

        return $isValid;
    }

    /**
     * Is this value one `<svg>` element and nothing else?
     *
     * Returns the reason it is not, or null when it is. An empty value is
     * nobody's problem — the setting is optional — and is left to the ordinary
     * comparison, which passes it.
     *
     * What is deliberately NOT a problem: an XML prolog, a doctype, an
     * exporter's comment, and surrounding whitespace. Every tool that writes
     * an `.svg` file emits some of those, and pasting a file's contents has to
     * keep working.
     */
    private function describeShape(string $input): ?string
    {
        if (trim($input) === '') {
            return null;
        }

        $dom = new \DOMDocument();
        if (!@$dom->loadHTML($input)) {
            return 'it could not be read as markup';
        }

        $svgs = (new \DOMXPath($dom))->query('//svg');
        $count = $svgs ? $svgs->length : 0;
        if ($count === 0) {
            return 'it has no <svg> element in it';
        }
        if ($count > 1) {
            return sprintf('it holds %d <svg> elements, and a value holds one', $count);
        }

        $svg = $svgs->item(0);
        $parent = $svg->parentNode;
        if ($parent instanceof \DOMElement && !in_array($parent->nodeName, ['body', 'html'], true)) {
            return sprintf('the <svg> is inside a <%s>; the value has to be the <svg> itself', $parent->nodeName);
        }

        foreach ($this->siblingsOf($svg) as $node) {
            if ($node->nodeType === XML_TEXT_NODE && trim($node->nodeValue) !== '') {
                return 'there is text outside the <svg>';
            }
            if ($node->nodeType === XML_ELEMENT_NODE) {
                return sprintf('there is a <%s> outside the <svg>', $node->nodeName);
            }
        }

        /*
         * An uppercase `<SVG>` passes everything above: an HTML parse lowercases
         * tag names. In XML it is a different element, and whether the
         * sanitizer then throws or quietly empties it depends on its version —
         * `master-dev` is resolved afresh on every build. So it is read from
         * the source, past the preamble, rather than left to the sanitizer.
         */
        $source = preg_replace('/<!--.*?-->|<\?.*?\?>|<![^>]*>/s', '', $input);
        if (preg_match('/<\s*(svg)\b/i', (string) $source, $match) && $match[1] !== 'svg') {
            return sprintf('it is written <%s>, which as XML is not an <svg>, so it could not be read as a single <svg> element', $match[1]);
        }

        return null;
    }

    /**
     * Everything beside the `<svg>`, from the two wrappers an HTML parse adds.
     *
     * `loadHTML` puts the element under `html > body`, and what came before it
     * in the source — a doctype, a comment, a prolog — lands under `html`
     * beside the body. Both levels are walked so a stray element is found
     * wherever the parser decided to put it.
     */
    private function siblingsOf(\DOMNode $svg): array
    {
        $siblings = [];
        foreach ([$svg->parentNode, $svg->parentNode ? $svg->parentNode->parentNode : null] as $level) {
            if (!$level instanceof \DOMNode) {
                continue;
            }
            foreach ($level->childNodes as $node) {
                if ($node === $svg || $node === $svg->parentNode) {
                    continue;
                }
                $siblings[] = $node;
            }
        }

        return $siblings;
    }

    /**
     * Names what sanitizing took out. Elements first — losing one takes its
     * attributes with it, and reporting those too would bury the real cause.
     */
    private function describeDifference(string $input, string $sanitized): string
    {
        $before = $this->inventory($input);
        $after = $this->inventory($sanitized);

        $lostElements = [];
        foreach ($before['elements'] as $tag => $count) {
            $missing = $count - ($after['elements'][$tag] ?? 0);
            if ($missing > 0) {
                $lostElements[] = sprintf('<%s>', $tag);
            }
        }
        if (!empty($lostElements)) {
            return $this->listOf($lostElements, 'removed');
        }

        $lostAttributes = [];
        foreach ($before['attributes'] as $pair => $_) {
            if (!isset($after['attributes'][$pair])) {
                [$tag, $attribute] = explode(' ', $pair, 2);
                $lostAttributes[] = sprintf('%s on <%s>', $attribute, $tag);
            }
        }
        if (!empty($lostAttributes)) {
            return $this->listOf($lostAttributes, 'not allowed');
        }

        return 'it contains markup that cannot be stored';
    }

    /**
     * @return array{elements: array<string, int>, attributes: array<string, true>}
     */
    private function inventory(string $html): array
    {
        $elements = [];
        $attributes = [];
        if (trim($html) === '') {
            return ['elements' => $elements, 'attributes' => $attributes];
        }
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        foreach ((new \DOMXPath($dom))->query('//svg | //svg//*') ?: [] as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $tag = $node->nodeName;
            $elements[$tag] = ($elements[$tag] ?? 0) + 1;
            foreach ($node->attributes as $attribute) {
                $attributes[$tag . ' ' . $attribute->nodeName] = true;
            }
        }

        return ['elements' => $elements, 'attributes' => $attributes];
    }

    /** At most four, so the message stays readable. */
    private function listOf(array $items, string $verdict): string
    {
        $shown = array_slice($items, 0, 4);
        $rest = count($items) - count($shown);

        return implode(', ', $shown)
            . ($rest > 0 ? sprintf(' and %d more', $rest) : '')
            . ' ' . (count($items) === 1 ? 'is' : 'are') . ' ' . $verdict;
    }

    /**
     * @param string $input
     * @return array
     */
    private function getSvgAttributes($input)
    {
        if (empty(trim($input))) {
            return [];
        }
        $dom = new \DOMdocument();
        @$dom->loadHTML($input);
        $xpath = new \DOMXPath($dom);

        $attributes = [];
        $nodes = $xpath->query("//svg");
        if ($nodes) {
            $node = $nodes->item(0);
            if( $node->nodeType==XML_ELEMENT_NODE ) {
                foreach ($node->attributes as $attr) {
                    $attributes[$attr->nodeName] = $attr->nodeValue;
                }
            }
        }

        return $attributes;
    }

    /**
     * @param string $input
     * @return string
     */
    private function getSvgContent($input)
    {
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
}

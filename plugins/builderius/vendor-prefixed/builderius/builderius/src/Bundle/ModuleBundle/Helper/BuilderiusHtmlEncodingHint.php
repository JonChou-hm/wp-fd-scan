<?php

namespace Builderius\Bundle\ModuleBundle\Helper;

/**
 * The `<?xml encoding="utf-8" ?>` that has to be fed to DOMDocument, and taken
 * back out again.
 *
 * DOMDocument::loadHTML assumes ISO-8859-1 for a fragment with no charset
 * declaration, which turns every non-ASCII character into mojibake. Prepending
 * an XML declaration is the long-standing way to tell it otherwise, and every
 * place here that parses a fragment does it.
 *
 * What nobody could rely on is where it goes afterwards. libxml's HTML parser
 * has no business with an XML declaration, so it keeps it as SOMETHING and the
 * spelling has changed:
 *
 *   - libxml 2.9 keeps a processing instruction, and saveHTML writes it back
 *     as `<?xml encoding="utf-8" ?>`;
 *   - newer libxml follows HTML5 and makes it a BOGUS COMMENT, which saveHTML
 *     writes as `<!--?xml encoding="utf-8" ?-->`.
 *
 * The rendering listener stripped the first spelling out of the output by
 * string replacement, so on a newer stack the second sailed through and landed
 * at the top of every rendered page. Reported on the 1.4.4-beta retest as
 * `<!--?xml encoding="utf-8" ?-->` in the front-end markup.
 *
 * So it is removed as a NODE, before anything reads or serialises the document.
 * Then it does not matter how this libxml, or the next one, chose to spell it.
 */
final class BuilderiusHtmlEncodingHint
{
    /** Prepended to a fragment so DOMDocument reads it as UTF-8. */
    public const PROLOG = '<?xml encoding="utf-8" ?>';

    /** Exactly what the prolog above becomes as a bogus comment. */
    private const AS_COMMENT = '?xml encoding="utf-8" ?';

    /**
     * Parse a fragment as UTF-8 and hand back a document with no trace of how.
     *
     * @param int $options libxml flags, passed straight through.
     */
    public static function load(string $html, int $options = 0): \DOMDocument
    {
        $document = new \DOMDocument('1.0');
        // A fragment is not a document, and libxml says so loudly about every
        // stray tag in it. The caller decides whether it wants to hear that.
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(self::PROLOG . $html, $options);
        libxml_use_internal_errors($previous);
        self::remove($document);

        return $document;
    }

    /**
     * Take the hint back out, whatever this libxml turned it into.
     *
     * Only the node this class put there: matched on its exact text, so a
     * comment that happened to be in the imported page is left alone.
     */
    public static function remove(\DOMDocument $document): void
    {
        $doomed = [];
        $visit = static function (\DOMNode $node) use (&$visit, &$doomed): void {
            foreach (iterator_to_array($node->childNodes ?? []) as $child) {
                if ($child->nodeType === XML_PI_NODE && $child->nodeName === 'xml') {
                    $doomed[] = $child;
                } elseif ($child->nodeType === XML_COMMENT_NODE
                    && trim((string) $child->nodeValue) === self::AS_COMMENT) {
                    $doomed[] = $child;
                } elseif ($child->nodeType === XML_ELEMENT_NODE) {
                    // Only the outer shell: the hint can only land before or at
                    // the very start of <html>/<head>/<body>, never deeper.
                    $tag = strtolower($child->nodeName);
                    if (in_array($tag, ['html', 'head', 'body'], true)) {
                        $visit($child);
                    }
                }
            }
        };
        $visit($document);

        foreach ($doomed as $node) {
            if ($node->parentNode !== null) {
                $node->parentNode->removeChild($node);
            }
        }
    }
}

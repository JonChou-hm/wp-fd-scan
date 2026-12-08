<?php

namespace SoftminalCache\App\Rewriter\Html;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * A page parsed once into text and tags, so every optimisation pass edits the
 * same parse. It is a scanner, not a DOM: it never repairs or re-orders
 * markup, so whatever a pass does not touch is written back byte for byte.
 *
 * Comments, doctype, and the bodies of script, style, textarea and title are
 * kept as text, so nothing inside them is ever mistaken for a tag.
 *
 * Pure PHP: runs without WordPress so it can be unit tested.
 */
final class Document
{
    /** @var list<string|Tag> */
    private array $parts = [];

    /** @var array<string, list<Tag>> Start tags by lower-case name. */
    private array $byName = [];

    /** @var array<int, int> Index in $parts by tag object id, for sorting tags back into page order. */
    private array $order = [];

    private ?Tag $headStart = null;
    private ?Tag $headEnd   = null;
    private ?Tag $bodyStart = null;
    private ?Tag $bodyEnd   = null;

    public static function parse(string $html): self
    {
        $doc = new self();
        $doc->scan($html);

        return $doc;
    }

    /**
     * Start tags with any of these names, in page order, minus removed ones.
     * With no names, every start tag.
     *
     * @return list<Tag>
     */
    public function tags(string ...$names): array
    {
        $found = [];
        if ($names === []) {
            foreach ($this->byName as $tags) {
                $found = array_merge($found, $tags);
            }
            usort($found, fn(Tag $a, Tag $b) => $this->position($a) <=> $this->position($b));
        } else {
            foreach ($names as $name) {
                $found = array_merge($found, $this->byName[strtolower($name)] ?? []);
            }
            if (count($names) > 1) {
                usort($found, fn(Tag $a, Tag $b) => $this->position($a) <=> $this->position($b));
            }
        }

        return array_values(array_filter($found, fn(Tag $tag) => !$tag->isRemoved()));
    }

    /** Add HTML at the end of <head>. False when the page has no head and no body to anchor it. */
    public function appendToHead(string $html): bool
    {
        $anchor = $this->headEnd ?? $this->bodyStart;
        if ($anchor === null) {
            return false;
        }
        $anchor->insertBefore($html);

        return true;
    }

    /** Add HTML right after the opening <head> tag. */
    public function prependToHead(string $html): bool
    {
        if ($this->headStart === null) {
            return false;
        }
        $this->headStart->insertAfter($html);

        return true;
    }

    /** Add HTML at the end of <body>. */
    public function appendToBody(string $html): bool
    {
        if ($this->bodyEnd === null) {
            return false;
        }
        $this->bodyEnd->insertBefore($html);

        return true;
    }

    /** Replace the whole page with new markup and read it again. For passes that work on the page as text. */
    public function reload(string $html): void
    {
        $this->parts     = [];
        $this->byName    = [];
        $this->order     = [];
        $this->headStart = null;
        $this->headEnd   = null;
        $this->bodyStart = null;
        $this->bodyEnd   = null;
        $this->scan($html);
    }

    public function toHtml(): string
    {
        $html = '';
        foreach ($this->parts as $part) {
            $html .= is_string($part) ? $part : $part->html();
        }

        return $html;
    }

    private function position(Tag $tag): int
    {
        return $this->order[spl_object_id($tag)] ?? 0;
    }

    private function scan(string $html): void
    {
        $length     = strlen($html);
        $pos        = 0;
        $text       = '';
        $inHead     = false;
        $noscript   = 0;
        $template   = 0;
        $picture    = 0;

        while ($pos < $length) {
            $lt = strpos($html, '<', $pos);
            if ($lt === false) {
                $text .= substr($html, $pos);
                break;
            }
            $text .= substr($html, $pos, $lt - $pos);
            $pos = $lt;
            $next = $html[$pos + 1] ?? '';

            if ($next === '!' || $next === '?') {
                $end = $this->markupEnd($html, $pos);
                $text .= substr($html, $pos, $end - $pos);
                $pos = $end;
                continue;
            }

            if ($next === '/') {
                if (preg_match('~</([a-z][^\s/>]*)[^>]*>~Ai', $html, $m, 0, $pos) !== 1) {
                    $text .= '<';
                    ++$pos;
                    continue;
                }
                $name = strtolower($m[1]);
                $raw  = $m[0];
                $pos += strlen($raw);

                if ($name === 'noscript' && $noscript > 0) {
                    --$noscript;
                } elseif ($name === 'template' && $template > 0) {
                    --$template;
                } elseif ($name === 'picture' && $picture > 0) {
                    --$picture;
                }

                if ($name === 'head' || $name === 'body' || $this->tracked($name)) {
                    $tag = new Tag($name, $raw, true, $inHead, $noscript > 0, $template > 0, $picture > 0);
                    $this->flush($text);
                    $this->add($tag);
                    if ($name === 'head') {
                        $this->headEnd ??= $tag;
                        $inHead = false;
                    } elseif ($name === 'body') {
                        $this->bodyEnd = $tag;
                    }
                } else {
                    $text .= $raw;
                }
                continue;
            }

            if (preg_match('~<([a-z][^\s/>]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>~Ai', $html, $m, 0, $pos) !== 1) {
                $text .= '<';
                ++$pos;
                continue;
            }

            $name = strtolower($m[1]);
            $raw  = $m[0];
            $pos += strlen($raw);

            if ($name === 'head') {
                $inHead = true;
            } elseif ($name === 'body') {
                $inHead = false;
            }

            $tag = new Tag($name, $raw, false, $inHead, $noscript > 0, $template > 0, $picture > 0);

            if ($name === 'noscript') {
                ++$noscript;
            } elseif ($name === 'template') {
                ++$template;
            } elseif ($name === 'picture') {
                ++$picture;
            }

            if (in_array($name, Tag::RAW_TEXT, true)) {
                $close = stripos($html, '</' . $name, $pos);
                if ($close === false) {
                    $tag->setRawBody((string) substr($html, $pos), '');
                    $pos = $length;
                } else {
                    $closeEnd = strpos($html, '>', $close);
                    $closeEnd = $closeEnd === false ? $length : $closeEnd + 1;
                    $tag->setRawBody(substr($html, $pos, $close - $pos), substr($html, $close, $closeEnd - $close));
                    $pos = $closeEnd;
                }
            }

            $this->flush($text);
            $this->add($tag);
            $this->byName[$name][] = $tag;

            if ($name === 'head') {
                $this->headStart ??= $tag;
            } elseif ($name === 'body') {
                $this->bodyStart ??= $tag;
            }
        }

        $this->flush($text);
    }

    /** Closing tags that passes never look for are folded into the surrounding text. */
    private function tracked(string $name): bool
    {
        return $name === 'noscript' || $name === 'template' || $name === 'picture';
    }

    private function add(Tag $tag): void
    {
        $this->order[spl_object_id($tag)] = count($this->parts);
        $this->parts[] = $tag;
    }

    private function flush(string &$text): void
    {
        if ($text !== '') {
            $this->parts[] = $text;
            $text = '';
        }
    }

    /** End offset (exclusive) of a comment, doctype, CDATA or processing instruction starting at $pos. */
    private function markupEnd(string $html, int $pos): int
    {
        if (substr($html, $pos, 4) === '<!--') {
            // `<!-->` and `<!--->` are complete (empty) comments in HTML, not the start of a longer one.
            if (substr($html, $pos, 5) === '<!-->') {
                return $pos + 5;
            }
            if (substr($html, $pos, 6) === '<!--->') {
                return $pos + 6;
            }
            $close = strpos($html, '-->', $pos + 4);

            return $close === false ? strlen($html) : $close + 3;
        }
        $close = strpos($html, '>', $pos);

        return $close === false ? strlen($html) : $close + 1;
    }
}

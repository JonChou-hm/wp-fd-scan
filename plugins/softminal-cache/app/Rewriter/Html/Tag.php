<?php

namespace SoftminalCache\App\Rewriter\Html;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * One start tag of a parsed page (or a closing tag the document needs to
 * find, such as </head>). Unchanged tags are written back exactly as they
 * came in; a tag whose attributes were edited is rebuilt with double quotes.
 *
 * Pure PHP: runs without WordPress so it can be unit tested.
 */
final class Tag
{
    /** Elements whose body is plain text, never parsed for tags. */
    const RAW_TEXT = ['script', 'style', 'textarea', 'title'];

    private string $name;
    private string $raw;
    private bool $end;
    private bool $inHead;
    private bool $inNoscript;
    private bool $inTemplate;
    private bool $inPicture;

    /** @var list<array{0: string, 1: string|null}>|null [name as written, decoded value or null for a bare attribute]; parsed on first use */
    private ?array $attrs = null;
    private bool $dirty = false;
    private bool $selfClosing = false;

    private bool $raws = false;
    private string $content = '';
    private string $closing = '';

    private bool $removed = false;
    private ?string $replacement = null;
    private string $before = '';
    private string $after = '';

    public function __construct(string $name, string $raw, bool $end, bool $inHead, bool $inNoscript, bool $inTemplate, bool $inPicture = false)
    {
        $this->name       = $name;
        $this->raw        = $raw;
        $this->end        = $end;
        $this->inHead     = $inHead;
        $this->inNoscript = $inNoscript;
        $this->inTemplate = $inTemplate;
        $this->inPicture  = $inPicture;
    }

    /** @internal Called by the parser for script, style, textarea and title. */
    public function setRawBody(string $content, string $closing): void
    {
        $this->raws    = true;
        $this->content = $content;
        $this->closing = $closing;
    }

    /** Lower-case tag name. */
    public function name(): string
    {
        return $this->name;
    }

    public function isEnd(): bool
    {
        return $this->end;
    }

    public function inHead(): bool
    {
        return $this->inHead;
    }

    /** True inside <picture>: the page already chose which file to show. */
    public function inPicture(): bool
    {
        return $this->inPicture;
    }

    /** True inside <noscript>: browsers with scripts on treat that markup as text, so passes should leave it alone. */
    public function inNoscript(): bool
    {
        return $this->inNoscript;
    }

    public function inTemplate(): bool
    {
        return $this->inTemplate;
    }

    public function isRemoved(): bool
    {
        return $this->removed;
    }

    public function hasAttr(string $name): bool
    {
        return $this->indexOf($name) !== null;
    }

    /** Decoded value of the first attribute with this name; '' for a bare attribute; null when absent. */
    public function attr(string $name): ?string
    {
        $index = $this->indexOf($name);
        if ($index === null) {
            return null;
        }

        return $this->loadAttrs()[$index][1] ?? '';
    }

    /**
     * All attributes, first occurrence of each, names lower-cased.
     *
     * @return array<string, string>
     */
    public function attrs(): array
    {
        $all = [];
        foreach ($this->loadAttrs() as [$name, $value]) {
            $key = strtolower($name);
            if (!isset($all[$key])) {
                $all[$key] = $value ?? '';
            }
        }

        return $all;
    }

    /**
     * @param string|true $value A string (written escaped, in double quotes) or true for a bare attribute such as `defer`.
     */
    public function setAttr(string $name, $value): void
    {
        $attrs  = $this->loadAttrs();
        $stored = $value === true ? null : (string) $value;
        $index  = $this->indexOf($name);
        if ($index === null) {
            $attrs[] = [$name, $stored];
        } else {
            $attrs[$index] = [$attrs[$index][0], $stored];
        }
        $this->attrs = $attrs;
        $this->dirty = true;
    }

    public function removeAttr(string $name): void
    {
        $this->loadAttrs();
        $kept = [];
        foreach ($this->attrs ?? [] as $attr) {
            if (strcasecmp($attr[0], $name) !== 0) {
                $kept[] = $attr;
            }
        }
        if (count($kept) !== count($this->attrs ?? [])) {
            $this->attrs = $kept;
            $this->dirty = true;
        }
    }

    /** Body of script, style, textarea and title; '' for every other tag. */
    public function content(): string
    {
        return $this->content;
    }

    public function setContent(string $content): void
    {
        if ($this->raws) {
            $this->content = $content;
        }
    }

    /** Drop the tag; for script, style, textarea and title that includes the body and end tag. */
    public function remove(): void
    {
        $this->removed = true;
    }

    /** Write this HTML instead of the tag (and, for raw-text elements, its body and end tag). */
    public function replaceWith(string $html): void
    {
        $this->replacement = $html;
    }

    /** Add HTML just before the tag. */
    public function insertBefore(string $html): void
    {
        $this->before .= $html;
    }

    /** Add HTML just after the tag; for raw-text elements, after the end tag. */
    public function insertAfter(string $html): void
    {
        $this->after .= $html;
    }

    /** The tag as it will be written, including any inserted or replaced HTML. */
    public function html(): string
    {
        if ($this->removed) {
            return $this->before . $this->after;
        }
        if ($this->replacement !== null) {
            return $this->before . $this->replacement . $this->after;
        }

        return $this->before . $this->openTag() . $this->content . $this->closing . $this->after;
    }

    private function openTag(): string
    {
        if (!$this->dirty) {
            return $this->raw;
        }

        $html = '<' . $this->writtenName();
        foreach ($this->attrs ?? [] as [$name, $value]) {
            $html .= ' ' . $name;
            if ($value !== null) {
                $html .= '="' . htmlspecialchars($value, ENT_QUOTES, self::charset($value)) . '"';
            }
        }

        return $html . ($this->selfClosing ? ' />' : '>');
    }

    /** Tag name in the case it was written. */
    private function writtenName(): string
    {
        return (string) substr($this->raw, 1, strlen($this->name));
    }

    private function indexOf(string $name): ?int
    {
        foreach ($this->loadAttrs() as $index => $attr) {
            if (strcasecmp($attr[0], $name) === 0) {
                return $index;
            }
        }

        return null;
    }

    /** @return list<array{0: string, 1: string|null}> */
    private function loadAttrs(): array
    {
        if ($this->attrs !== null) {
            return $this->attrs;
        }

        $this->attrs = [];
        if ($this->end) {
            return $this->attrs;
        }

        $inner = (string) substr($this->raw, 1 + strlen($this->name), -1);
        $this->selfClosing = substr(rtrim($inner), -1) === '/';

        // An unquoted value runs to the next whitespace or `>`; browsers keep a `=` inside it (`src=/a.jpg?v=2`).
        preg_match_all('~([^\s"\'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'<>`]+)))?~', $inner, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $value = null;
            if (isset($match[4])) {
                $value = $match[4];
            } elseif (isset($match[3]) && $match[3] !== '') {
                $value = $match[3];
            } elseif (isset($match[2])) {
                $value = $match[2];
            }
            $this->attrs[] = [$match[1], $value === null ? null : html_entity_decode($value, ENT_QUOTES | ENT_HTML5, self::charset($value))];
        }

        return $this->attrs;
    }

    /**
     * The charset to decode or escape a value with: UTF-8 when the bytes are valid UTF-8, otherwise a
     * byte-safe single-byte charset, so a page in another encoding is written back with its bytes intact.
     */
    private static function charset(string $value): string
    {
        return preg_match('//u', $value) === 1 ? 'UTF-8' : 'ISO-8859-1';
    }
}

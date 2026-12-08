<?php

namespace SoftminalCache\App\Rewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Makes a page's HTML smaller without changing how it looks: runs of spaces between words and tags
 * become one space (or one line break when the run had one), and comments go.
 *
 * Only text between tags changes. Tags and their attributes are copied as they are, and so is
 * everything inside `pre`, `textarea`, `script`, `style`, `title`, `xmp` and `listing`. Kept comments:
 * conditional comments (`<!--[if IE]>`, `<![endif]-->`), `<!--!` ones marked to keep, and the ones
 * other tools read (ESI, SSI, Knockout, `noindex`, `googleon`/`googleoff`). A space between two
 * inline tags matters to the layout, so whitespace is never removed outright, only shortened.
 *
 * When the page cannot be read safely (a `pre` or `script` that never closes, `plaintext`), or the
 * result is not smaller, the page comes back unchanged.
 *
 * Pure PHP: runs without WordPress so it can be unit tested.
 */
final class HtmlMinifier
{
    /** Elements whose content is copied as it is, up to their closing tag. */
    const KEEP = ['pre', 'textarea', 'script', 'style', 'title', 'xmp', 'listing'];

    /** Comments that start with one of these are kept (after `<!--` and any spaces). */
    const KEEP_COMMENTS = ['[if', '<![endif]', '!', 'esi', '/esi', 'ko ', '/ko', 'noindex', '/noindex', 'googleon', 'googleoff'];

    public static function minify(string $html): string
    {
        $length = strlen($html);
        $out    = '';
        $text   = '';
        $pos    = 0;

        while ($pos < $length) {
            $lt = strpos($html, '<', $pos);
            if ($lt === false) {
                $text .= substr($html, $pos);
                break;
            }
            $text .= substr($html, $pos, $lt - $pos);
            $pos = $lt;
            $next = $html[$pos + 1] ?? '';

            if (substr($html, $pos, 4) === '<!--') {
                $end     = self::commentEnd($html, $pos);
                $comment = substr($html, $pos, $end - $pos);
                $pos     = $end;
                // A removed comment leaves the text on both sides joined, so their spaces merge into one run.
                // After a stray `<` or `</` it stays: joining `<<!-- -->script>` would write a real tag.
                if (self::keepComment($comment) || preg_match('~</?\z~', $text) === 1) {
                    $out .= self::collapse($text) . $comment;
                    $text = '';
                }
                continue;
            }

            if ($next === '!' || $next === '?') {
                $close = strpos($html, '>', $pos);
                $end   = $close === false ? $length : $close + 1;
                $out  .= self::collapse($text) . substr($html, $pos, $end - $pos);
                $text  = '';
                $pos   = $end;
                continue;
            }

            if (preg_match('~</?([a-z][^\s/>]*+)(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~Ai', $html, $m, 0, $pos) !== 1) {
                $text .= '<';
                ++$pos;
                continue;
            }

            $name = strtolower($m[1]);
            $out .= self::collapse($text) . $m[0];
            $text = '';
            $pos += strlen($m[0]);

            if ($name === 'plaintext' && $next !== '/') {
                return $html;
            }
            if ($next !== '/' && in_array($name, self::KEEP, true)) {
                $close = stripos($html, '</' . $name, $pos);
                $end   = $close === false ? false : strpos($html, '>', $close);
                if ($end === false) {
                    return $html;
                }
                $out .= substr($html, $pos, $end + 1 - $pos);
                $pos  = $end + 1;
            }
        }

        $out .= self::collapse($text);

        return strlen($out) < $length ? $out : $html;
    }

    /** Shorten every run of two or more whitespace characters. Only ASCII whitespace: a UTF-8 no-break space is text. */
    private static function collapse(string $text): string
    {
        if ($text === '') {
            return '';
        }

        return (string) preg_replace_callback(
            '/[ \t\n\r\f]{2,}/',
            static fn(array $m): string => strpbrk($m[0], "\n\r") === false ? ' ' : "\n",
            $text
        );
    }

    private static function keepComment(string $comment): bool
    {
        // Server-side includes are `<!--#include …-->` with nothing in between; `<!-- #main -->` is a theme's note.
        if (($comment[4] ?? '') === '#') {
            return true;
        }
        $body = ltrim(substr($comment, 4));
        foreach (self::KEEP_COMMENTS as $start) {
            if (strncasecmp($body, $start, strlen($start)) === 0) {
                return true;
            }
        }

        return false;
    }

    /** End offset (exclusive) of the comment at $pos, the same way Document reads it. */
    private static function commentEnd(string $html, int $pos): int
    {
        if (substr($html, $pos, 5) === '<!-->') {
            return $pos + 5;
        }
        if (substr($html, $pos, 6) === '<!--->') {
            return $pos + 6;
        }
        $close = strpos($html, '-->', $pos + 4);

        return $close === false ? strlen($html) : $close + 3;
    }
}

<?php

namespace Builderius\Bundle\TemplateBundle\Sanitizer;

use Builderius\MatthiasMullie\Minify\CSS;

class CssContentSanitizer
{
    /** How far a source query may sit from a breakpoint and still be snapped to it. */
    const SNAP_TOLERANCE = 0.15;

    /** A media query's rem/em are relative to the initial font size — there is no element. */
    const ROOT_FONT_PX = 16;

    public static function sanitize(string $css): string
    {
        preg_match_all('/@media \(+[a-z0-9-: ]+\) {}/m', $css, $emptyMediaQueries);
        $emptyMediaQueries = array_unique($emptyMediaQueries[0]);

        foreach ($emptyMediaQueries as $emptyMediaQuery) {
            $css = str_replace($emptyMediaQuery, '', $css);
        }

        return trim(self::neutraliseStyleClose($css));
    }

    /**
     * Stop a stylesheet ending its own <style> element.
     *
     * This CSS is printed inside `<style>...</style>`, and inside that element
     * the parser is not reading CSS — it is watching for the closing tag. The
     * first `</style` ANYWHERE, including inside a string or a comment, ends
     * the element, and everything after it becomes markup:
     *
     *     content: "</style><img src=x onerror=...>"
     *
     * CSS reaches here from an imported page, from the CSS editor and from
     * pasted rules, so the guard belongs at the point it is stored rather than
     * at each of those.
     *
     * The escape is CSS's own: a backslash before the `/` is ignored inside a
     * string and by the tokenizer, so the declaration still means what it said,
     * while the HTML parser no longer sees a closing tag. Matching is
     * case-insensitive because the HTML parser's is.
     */
    public static function neutraliseStyleClose(string $css): string
    {
        return (string) preg_replace('~</(?=style)~i', '<\\/', $css);
    }

    public static function minify(string $css): string
    {
        $minifier = new CSS($css);

        return $minifier->minify();
    }

    // -----------------------------------------------------------------
    // Merging
    //
    // Builderius stores a stylesheet as ONE setting — the whole framework, or a
    // template's whole CSS, in a single string. The only way to change it was to
    // write the string, so changing one rule meant reading everything back,
    // splicing by hand, and writing everything again. Forget the read and the
    // site loses every class and every variable at once, silently.
    //
    // Splitting the string into addressable rules turns that into "send what
    // changed". The declaration-level half matters most for `:root`, where the
    // entire design token set lives in a single rule: merging BY SELECTOR
    // replaces that rule, so adding one token would delete the other several
    // hundred.
    // -----------------------------------------------------------------

    /**
     * Split a stylesheet into top-level rules.
     *
     * Brace-counting rather than a real CSS parser, because that is all this
     * needs: strings and comments are skipped so a `{` inside content:"{" or a
     * comment cannot desync the depth, and an at-rule (@media and friends) is
     * kept whole as a single addressable block rather than descended into.
     *
     * @return array<int,array{prelude: ?string, text: string}>
     */
    public static function splitTopLevelRules(string $css): array
    {
        $rules = [];
        $length = strlen($css);
        $i = 0;
        $start = 0;
        $depth = 0;
        $preludeEnd = -1;

        while ($i < $length) {
            $c = $css[$i];
            if ($c === '/' && $i + 1 < $length && $css[$i + 1] === '*') {
                $end = strpos($css, '*/', $i + 2);
                $i = $end === false ? $length : $end + 2;
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
                $i++;
                while ($i < $length && $css[$i] !== $quote) {
                    $i += ($css[$i] === '\\') ? 2 : 1;
                }
                $i++;
                continue;
            }
            if ($c === '{') {
                if ($depth === 0) {
                    $preludeEnd = $i;
                }
                $depth++;
                $i++;
                continue;
            }
            if ($c === '}') {
                $depth--;
                if ($depth === 0) {
                    // A comment above a rule belongs to its TEXT, so it survives
                    // a rewrite, but not to its key — otherwise `/* grid */
                    // .team` would never match an incoming `.team`.
                    $prelude = substr($css, $start, $preludeEnd - $start);
                    $prelude = preg_replace('/\/\*[\s\S]*?\*\//', '', $prelude);
                    $prelude = trim(preg_replace('/\s+/', ' ', (string) $prelude));
                    $rules[] = [
                        'prelude' => $prelude,
                        'text' => trim(substr($css, $start, $i + 1 - $start)),
                    ];
                    $start = $i + 1;
                }
                $i++;
                continue;
            }
            $i++;
        }

        $tail = trim(substr($css, $start));
        if ($tail !== '') {
            $rules[] = ['prelude' => null, 'text' => $tail];
        }

        return $rules;
    }

    /** Split a rule body into declarations, respecting parens, strings and comments. */
    public static function splitDeclarations(string $body): array
    {
        $out = [];
        $length = strlen($body);
        $i = 0;
        $start = 0;
        $depth = 0;

        while ($i < $length) {
            $c = $body[$i];
            if ($c === '/' && $i + 1 < $length && $body[$i + 1] === '*') {
                $end = strpos($body, '*/', $i + 2);
                $i = $end === false ? $length : $end + 2;
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
                $i++;
                while ($i < $length && $body[$i] !== $quote) {
                    $i += ($body[$i] === '\\') ? 2 : 1;
                }
                $i++;
                continue;
            }
            if ($c === '(' || $c === '{' || $c === '[') {
                $depth++;
                $i++;
                continue;
            }
            if ($c === ')' || $c === '}' || $c === ']') {
                $depth--;
                $i++;
                continue;
            }
            if ($c === ';' && $depth === 0) {
                $out[] = substr($body, $start, $i - $start);
                $start = $i + 1;
                $i++;
                continue;
            }
            $i++;
        }

        $tail = substr($body, $start);
        if (trim($tail) !== '') {
            $out[] = $tail;
        }

        return array_values(array_filter($out, static function ($d) {
            return trim($d) !== '';
        }));
    }

    /** The property a declaration sets, or null if it is a comment or junk. */
    public static function declarationProperty(string $raw): ?string
    {
        $stripped = trim((string) preg_replace('/\/\*[\s\S]*?\*\//', '', $raw));
        if ($stripped === '') {
            return null;
        }
        $colon = strpos($stripped, ':');
        if ($colon === false || $colon === 0) {
            return null;
        }
        $prop = trim(substr($stripped, 0, $colon));
        if ($prop === '' || strpbrk($prop, '{}') !== false) {
            return null;
        }

        // Custom properties are case-SENSITIVE; ordinary properties are not.
        return strpos($prop, '--') === 0 ? $prop : strtolower($prop);
    }

    private static function ruleBody(string $text): ?string
    {
        $open = strpos($text, '{');
        $close = strrpos($text, '}');
        if ($open === false || $close === false || $close < $open) {
            return null;
        }

        return substr($text, $open + 1, $close - $open - 1);
    }

    private static function rulePrelude(string $text): string
    {
        $open = strpos($text, '{');

        return $open === false ? trim($text) : trim(substr($text, 0, $open));
    }

    /**
     * Merge one rule's declarations into another's, keeping every declaration
     * the incoming rule does not mention.
     *
     * This is the difference between adding a design token and replacing the
     * design system.
     */
    public static function mergeRuleDeclarations(string $existingText, string $incomingText): array
    {
        $existingBody = self::ruleBody($existingText);
        $incomingBody = self::ruleBody($incomingText);
        if ($existingBody === null || $incomingBody === null) {
            return ['text' => $incomingText, 'replaced' => [], 'added' => []];
        }

        $entries = [];
        foreach (self::splitDeclarations($existingBody) as $raw) {
            $entries[] = ['raw' => trim($raw), 'key' => self::declarationProperty($raw)];
        }

        $replaced = [];
        $added = [];
        foreach (self::splitDeclarations($incomingBody) as $raw) {
            $entry = ['raw' => trim($raw), 'key' => self::declarationProperty($raw)];
            if ($entry['key'] === null) {
                $entries[] = $entry;   // a bare comment: keep it
                continue;
            }
            $at = null;
            foreach ($entries as $index => $existing) {
                if ($existing['key'] === $entry['key']) {
                    $at = $index;
                    break;
                }
            }
            if ($at === null) {
                $entries[] = $entry;
                $added[] = $entry['key'];
            } else {
                $entries[$at] = $entry;
                $replaced[] = $entry['key'];
            }
        }

        $indent = preg_match('/\n([ \t]+)\S/', $existingBody, $m) ? $m[1] : '    ';
        $body = implode("\n", array_map(
            static function (array $e) use ($indent): string {
                return $indent . preg_replace('/;+\s*$/', '', $e['raw']) . ';';
            },
            $entries
        ));

        return [
            'text' => self::rulePrelude($existingText) . " {\n" . $body . "\n}",
            'replaced' => $replaced,
            'added' => $added,
        ];
    }

    /**
     * Merge `incoming` into `existing` by selector.
     *
     * `$mergeDeclarations` decides what happens when a selector matches on both
     * sides. False: the incoming rule replaces the existing one whole, which is
     * what you want for a class you are restyling. True: the two are merged
     * declaration by declaration, and an at-rule's CONTENTS are merged
     * recursively rather than the at-rule being swapped — so adding one rule
     * inside `@media (--tablet)` does not discard what is already in there.
     *
     * @return array{css: string, merged: array, replaced: array, added: array}
     */
    public static function mergeCss(string $existing, string $incoming, bool $mergeDeclarations = true): array
    {
        $base = self::splitTopLevelRules($existing);
        $next = self::splitTopLevelRules($incoming);
        $merged = [];
        $replaced = [];
        $added = [];

        /*
         * Only the rules that came from $existing are merge targets, and each of
         * them only once.
         *
         * $base grows as incoming rules are appended to it, so searching all of
         * it meant an incoming rule could match an earlier INCOMING rule - and a
         * stylesheet repeats a selector on purpose. Every real page has several
         * `@media (max-width: 1080px)` blocks, one per section; a page imported
         * into Builderius had them all folded into the first one's position,
         * which moves the later sections' responsive rules up, in front of the
         * plain rules they were written to override. A media query carries no
         * extra weight in the cascade, so those overrides then lose, and the
         * import "breaks styles" at every breakpoint.
         *
         * Merging into an existing rule at most once has the same reason behind
         * it: the second incoming copy is a later step in the incoming
         * document's own cascade and has to stay where the author put it.
         */
        $targets = count($base);
        $consumed = [];

        foreach ($next as $rule) {
            if ($rule['prelude'] === null) {
                $base[] = $rule;
                $added[] = '(trailing content)';
                continue;
            }

            $at = null;
            foreach ($base as $index => $existingRule) {
                if ($index >= $targets || isset($consumed[$index])) {
                    continue;
                }
                if ($existingRule['prelude'] === $rule['prelude']) {
                    $at = $index;
                    break;
                }
            }
            if ($at === null) {
                $base[] = $rule;
                $added[] = $rule['prelude'];
                continue;
            }
            $consumed[$at] = true;

            if ($mergeDeclarations) {
                if (strpos($rule['prelude'], '@') === 0) {
                    // An at-rule holds rules, not declarations, so recurse.
                    $innerExisting = self::ruleBody($base[$at]['text']);
                    $innerIncoming = self::ruleBody($rule['text']);
                    if ($innerExisting !== null && $innerIncoming !== null) {
                        $inner = self::mergeCss($innerExisting, $innerIncoming, true);
                        $indented = implode("\n", array_map(
                            static function (string $line): string {
                                return $line === '' ? $line : '    ' . $line;
                            },
                            explode("\n", $inner['css'])
                        ));
                        $base[$at] = [
                            'prelude' => $rule['prelude'],
                            'text' => $rule['prelude'] . " {\n" . $indented . "\n}",
                        ];
                        $merged[] = $rule['prelude'];
                        continue;
                    }
                } else {
                    $m = self::mergeRuleDeclarations($base[$at]['text'], $rule['text']);
                    $base[$at] = ['prelude' => $rule['prelude'], 'text' => $m['text']];
                    $merged[] = $rule['prelude'];
                    continue;
                }
            }

            // Keep whatever comment sat above the rule being replaced: it is
            // part of the existing rule's text, and dropping it would quietly
            // delete the author's note every time the rule is touched.
            $lead = preg_match('/^(?:\s*\/\*[\s\S]*?\*\/\s*)+/', $base[$at]['text'], $lm) ? $lm[0] : '';
            $keepsComment = (bool) preg_match('/^\s*\/\*/', $rule['text']);
            $base[$at] = [
                'prelude' => $rule['prelude'],
                'text' => ($lead !== '' && !$keepsComment ? $lead : '') . $rule['text'],
            ];
            $replaced[] = $rule['prelude'];
        }

        return [
            'css' => implode("\n\n", array_column($base, 'text')),
            'merged' => $merged,
            'replaced' => $replaced,
            'added' => $added,
        ];
    }

    /**
     * What a stylesheet contains, for telling a caller what a write cost them.
     *
     * A write that silently drops 40 classes and 300 variables looks exactly
     * like one that changed a colour. Counting both sides makes the loss
     * reportable, which is the only reason this is here.
     *
     * @return array{selectors: string[], variables: string[]}
     */
    public static function cssSurface(string $css): array
    {
        $selectors = [];
        $variables = [];

        $walk = static function (string $text) use (&$walk, &$selectors, &$variables): void {
            foreach (self::splitTopLevelRules($text) as $rule) {
                if ($rule['prelude'] === null) {
                    continue;
                }
                if (strpos($rule['prelude'], '@') === 0) {
                    $inner = self::ruleBody($rule['text']);
                    if ($inner !== null) {
                        $walk($inner);
                    }
                    continue;
                }
                foreach (explode(',', $rule['prelude']) as $selector) {
                    $selector = trim($selector);
                    if ($selector !== '') {
                        $selectors[$selector] = true;
                    }
                }
                $body = self::ruleBody($rule['text']);
                if ($body === null) {
                    continue;
                }
                foreach (self::splitDeclarations($body) as $declaration) {
                    $property = self::declarationProperty($declaration);
                    if ($property !== null && strpos($property, '--') === 0) {
                        $variables[$property] = true;
                    }
                }
            }
        };
        $walk($css);

        return ['selectors' => array_keys($selectors), 'variables' => array_keys($variables)];
    }

    /**
     * Substitute breakpoint NAMES for the queries they stand for.
     *
     * `@media (--tablet)` becomes `@media (max-width: 991px)` on the way to the
     * browser. This used to be a bare `str_replace('--tablet', …)` over the
     * whole stylesheet, repeated at all five places CSS is compiled — which also
     * rewrote any DECLARATION that happened to mention the name. A site with a
     * custom property called `--tablet-gap`, or a single `var(--tablet)`, had it
     * turned into `var(max-width: 991px)`: invalid, silently dropped by the
     * browser, and traceable to nothing.
     *
     * Confining the substitution to `@media` preludes is also what the canvas
     * has always done — IframeStylesInjector matches `(--tablet)` with a
     * regex — so this closes a gap between what the builder previews and what
     * the front end serves.
     *
     * A breakpoint reference is the PARENTHESISED form, `@media (--tablet)`,
     * which is what the panel's inserter badge writes. That is the syntax, and
     * it is the only thing substituted here.
     *
     * A bare `--tablet` is NOT a breakpoint reference and is left exactly as
     * written. It used to be rewritten to `max-width: 991px` without parens,
     * which is not a valid prelude — the browser then discarded the whole block,
     * so a rule the author could see in the editor was absent from the page with
     * no error anywhere. Leaving it alone does not make the rule work, because
     * `@media --tablet` is not valid CSS either, but it stops this compiler
     * turning one invalid thing into another and keeps the text the author's.
     *
     * @param array<string,string> $mediaQueries name => query, e.g. ['--tablet' => 'max-width: 991px']
     */
    public static function compileMediaQueries(string $css, array $mediaQueries): string
    {
        if ($css === '' || !$mediaQueries || strpos($css, '@media') === false) {
            return $css;
        }

        // Longest name first, so `--tablet-large` is not eaten by `--tablet`.
        uksort($mediaQueries, static function ($a, $b) {
            return strlen((string) $b) <=> strlen((string) $a);
        });

        $compiled = preg_replace_callback(
            '/@media([^{]*)\{/',
            static function (array $m) use ($mediaQueries): string {
                $prelude = $m[1];
                foreach ($mediaQueries as $name => $query) {
                    if ((string) $name === '') {
                        continue;
                    }

                    $quoted = preg_quote((string) $name, '/');

                    // Only `(--tablet)`, with optional inner spaces. One pair of
                    // parens comes out, never two.
                    $prelude = preg_replace(
                        '/\(\s*' . $quoted . '\s*\)/',
                        '(' . (string) $query . ')',
                        $prelude
                    );
                }

                return '@media' . $prelude . '{';
            },
            $css
        );

        return $compiled ?? $css;
    }

    /**
     * Turn raw width queries into the site's own breakpoint names.
     *
     * The inverse of compileMediaQueries(), and the reason it exists: Builderius
     * only ever reads breakpoints FORWARD, name to query. CSS that arrives
     * carrying `max-width: 768px` renders correctly and is still lost — the
     * breakpoint switcher does not show it, editing at that breakpoint does not
     * find it, and moving the site's tablet width moves everything except it.
     * Every "the import dropped my breakpoints" report is that.
     *
     * Instructing authors not to write raw queries does not hold, because the
     * CSS usually starts life elsewhere — a Tailwind export, a designer's
     * stylesheet — and arrives with real pixel values in it. So the conversion
     * happens on the way in, where it is mechanical.
     *
     * Two limits, both deliberate:
     *
     *   • A query is snapped to a breakpoint only within SNAP_TOLERANCE of its
     *     width. 1024px against a 991px tablet is a rounding difference; 640px
     *     is a breakpoint the site does not have, and pretending otherwise would
     *     move a layout by a third of its width without telling anyone.
     *   • Direction must match the strategy. A name compiles to `max-width` on a
     *     desktop-first site and `min-width` on a mobile-first one; there is no
     *     name meaning the other direction, so such a query is reported, never
     *     rewritten.
     *
     * @param array $breakpoints [['name' => '--tablet', 'width' => 991], …]
     * @return array{css: string, rewrites: array, unmapped: array}
     */
    public static function normalizeMediaQueries(
        string $css,
        array $breakpoints,
        string $strategy = 'desktop-first'
    ): array {
        $rewrites = [];
        $unmapped = [];
        if ($css === '' || strpos($css, '@media') === false) {
            return ['css' => $css, 'rewrites' => $rewrites, 'unmapped' => $unmapped];
        }

        $wanted = $strategy === 'mobile-first' ? 'min' : 'max';

        $points = [];
        foreach ($breakpoints as $breakpoint) {
            if (!is_array($breakpoint)) {
                continue;
            }
            $name = isset($breakpoint['name']) ? trim((string) $breakpoint['name']) : '';
            $width = isset($breakpoint['width']) ? (float) $breakpoint['width'] : 0.0;
            if ($name !== '' && $width > 0) {
                $points[] = ['name' => $name, 'width' => $width];
            }
        }

        $out = preg_replace_callback(
            '/@media([^{]*)\{/',
            static function (array $m) use ($points, $wanted, $strategy, &$rewrites, &$unmapped): string {
                $touched = false;
                $prelude = preg_replace_callback(
                    '/\(\s*(min|max)-width\s*:\s*(-?[\d.]+)(px|rem|em)\s*\)/i',
                    static function (array $f) use (
                        $points,
                        $wanted,
                        $strategy,
                        &$rewrites,
                        &$unmapped,
                        &$touched
                    ): string {
                        $shown = trim($f[0]);
                        $direction = strtolower($f[1]);
                        $unit = strtolower($f[3]);
                        $px = (float) $f[2] * ($unit === 'px' ? 1 : self::ROOT_FONT_PX);

                        if (!$points) {
                            $unmapped[] = [
                                'query' => $shown,
                                'reason' => 'this site defines no named breakpoints',
                            ];

                            return $f[0];
                        }
                        if ($direction !== $wanted) {
                            $unmapped[] = [
                                'query' => $shown,
                                'reason' => sprintf(
                                    'the site is %s, where breakpoint names compile to %s-width — '
                                    . 'a %s-width query has no name to become',
                                    $strategy,
                                    $wanted,
                                    $direction
                                ),
                            ];

                            return $f[0];
                        }

                        $best = null;
                        foreach ($points as $point) {
                            $delta = abs($point['width'] - $px);
                            if ($best === null || $delta < $best['delta']) {
                                $best = $point + ['delta' => $delta];
                            }
                        }

                        if ($best['delta'] == 0.0
                            || $best['delta'] / $best['width'] <= self::SNAP_TOLERANCE) {
                            $touched = true;
                            $rewrites[] = [
                                'from' => $shown,
                                'to' => '(' . $best['name'] . ')',
                                'breakpoint' => $best['name'],
                                'shift_px' => (int) round($best['width'] - $px),
                                'from_px' => $px,
                                'to_px' => $best['width'],
                            ];

                            return '(' . $best['name'] . ')';
                        }

                        $unmapped[] = [
                            'query' => $shown,
                            'reason' => sprintf(
                                'no breakpoint within %d%% of %dpx — nearest is %s at %dpx',
                                (int) round(self::SNAP_TOLERANCE * 100),
                                (int) round($px),
                                $best['name'],
                                (int) $best['width']
                            ),
                            'nearest' => $best['name'],
                        ];

                        return $f[0];
                    },
                    $m[1]
                );

                return $touched ? '@media' . $prelude . '{' : $m[0];
            },
            $css
        );

        // A snapped query can orphan its other half.
        //
        // `max-width: 1080px` and `min-width: 1081px` are one decision written
        // twice: the pair meets exactly, so every width is covered. Snapping the
        // max-width to a 991px breakpoint while leaving the min-width at 1081px
        // — which is what happens on a desktop-first site, where a min-width
        // query has no name to become — opens 992-1080px, where NEITHER block
        // applies. Move the orphan by the same snap so it goes on meeting its
        // partner. It stays a raw query; it still has no name.
        $css = $out ?? $css;
        $paired = [];
        if ($rewrites) {
            $opposite = $wanted === 'max' ? 'min' : 'max';
            $step = $wanted === 'max' ? 1 : -1;
            $byComplement = [];
            foreach ($rewrites as $rewrite) {
                $byComplement[(int) round($rewrite['from_px'] + $step)]
                    = (int) round($rewrite['to_px'] + $step);
            }

            $css = preg_replace_callback(
                '/\(\s*(min|max)-width\s*:\s*(-?[\d.]+)(px|rem|em)\s*\)/i',
                static function (array $f) use ($opposite, $byComplement, &$paired): string {
                    if (strtolower($f[1]) !== $opposite) {
                        return $f[0];
                    }
                    $unit = strtolower($f[3]);
                    $px = (int) round((float) $f[2] * ($unit === 'px' ? 1 : self::ROOT_FONT_PX));
                    if (!array_key_exists($px, $byComplement) || $byComplement[$px] === $px) {
                        return $f[0];
                    }
                    $moved = $byComplement[$px];
                    $paired[] = [
                        'from' => trim($f[0]),
                        'to' => sprintf('(%s-width: %dpx)', $opposite, $moved),
                        'shift_px' => $moved - $px,
                    ];

                    return sprintf('(%s-width: %dpx)', $opposite, $moved);
                },
                $css
            ) ?? $css;

            // Those queries were reported as unmappable, which is still true —
            // but what a reader needs now is that they moved, not that they
            // lack a name.
            foreach ($paired as $pair) {
                foreach ($unmapped as $i => $entry) {
                    if (($entry['query'] ?? null) === $pair['from']) {
                        $unmapped[$i]['moved_to'] = $pair['to'];
                        $unmapped[$i]['reason'] .= '; moved to ' . $pair['to']
                            . ' so it still meets the breakpoint its pair was snapped to';
                        break;
                    }
                }
            }
        }

        return [
            'css' => $css,
            'rewrites' => $rewrites,
            'unmapped' => $unmapped,
            'paired' => $paired,
        ];
    }

    /**
     * One human-readable block describing what normalizeMediaQueries() did.
     *
     * A snapped width moves a layout and an unmapped query is a decision the
     * caller has to make, so neither may be left to be discovered later.
     */
    public static function describeMediaQueryNormalization(array $result, array $breakpoints = []): string
    {
        $lines = [];

        if (!empty($result['rewrites'])) {
            $pairs = array_map(
                static function (array $r): string {
                    return $r['from'] . ' → ' . $r['to'];
                },
                $result['rewrites']
            );
            $lines[] = sprintf(
                'Matched %d media quer%s to breakpoints: %s',
                count($result['rewrites']),
                count($result['rewrites']) === 1 ? 'y' : 'ies',
                implode(', ', $pairs)
            );

            $shifted = array_values(array_filter(
                $result['rewrites'],
                static function (array $r): bool {
                    return (int) $r['shift_px'] !== 0;
                }
            ));
            if ($shifted) {
                $moves = array_map(
                    static function (array $r): string {
                        return sprintf(
                            '%s → %s (%s%dpx)',
                            $r['from'],
                            $r['breakpoint'],
                            $r['shift_px'] > 0 ? '+' : '',
                            $r['shift_px']
                        );
                    },
                    $shifted
                );
                $lines[] = 'Moved to the nearest breakpoint: ' . implode(', ', $moves)
                    . ' Add a breakpoint if the exact width matters.';
            }
        }

        if (!empty($result['paired'])) {
            $moves = array_map(
                static function (array $p): string {
                    return $p['from'] . ' → ' . $p['to'];
                },
                $result['paired']
            );
            $lines[] = 'Also moved, so paired ranges leave no gap: ' . implode(', ', $moves);
        }

        if (!empty($result['unmapped'])) {
            $rows = array_map(
                static function (array $u): string {
                    return '  • ' . $u['query'] . ' (' . $u['reason'] . ')';
                },
                $result['unmapped']
            );
            $names = [];
            foreach ($breakpoints as $breakpoint) {
                if (is_array($breakpoint) && !empty($breakpoint['name'])) {
                    $names[] = $breakpoint['name'] . ' (' . ($breakpoint['width'] ?? '?') . 'px)';
                }
            }
            $lines[] = "Kept as raw media queries:\n" . implode("\n", $rows)
                . "\nThese work, but don't show in the breakpoint controls or follow breakpoint "
                . "changes."
                . ($names ? "\nThis site's breakpoints: " . implode(', ', $names) : '');
        }

        return implode("\n\n", $lines);
    }
}

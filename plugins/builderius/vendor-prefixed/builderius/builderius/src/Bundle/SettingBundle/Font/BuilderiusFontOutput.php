<?php

namespace Builderius\Bundle\SettingBundle\Font;

/**
 * What the Font Manager's entries put in the page head.
 *
 * Two things come out, and they are separate because WordPress can carry only
 * one of them:
 *
 *   css    every @font-face rule, for ONE shared <style> tag. A stylesheet per
 *          entry would be a handle per entry, and a family of six weights is
 *          six entries - six <style> tags saying nothing to each other.
 *   links  <link rel=preload|preconnect|stylesheet>. None of these is
 *          wp_enqueue_style()-shaped, so they are written as markup.
 *
 * Pure: it is handed entries and gives back strings. Where the entries came
 * from - a commit on the dev branch, a deliverable sub-module on the published
 * one, the builder's preview cache - is the listeners' problem, and the three
 * must agree about the output, so none of them owns it.
 */
final class BuilderiusFontOutput
{
    /** The two descriptors a face is identified by, and the setting each reads. */
    private const FACE_DEFAULTS = ['font-weight' => 'w1', 'font-style' => 's1'];

    /** What the browser assumes for those when they are absent - written out instead. */
    private const FACE_DEFAULTS_VALUES = ['font-weight' => '400', 'font-style' => 'normal'];

    /** What a @font-face says when the entry does not choose. Matches the panel's default. */
    public const DEFAULT_DISPLAY = 'swap';

    /** The four the spec offers. Anything else is dropped rather than printed. */
    private const DISPLAYS = ['swap', 'block', 'fallback', 'optional'];

    /**
     * @param array $entries the `fonts` setting's value
     * @return array{css: string, links: array<int, array{rel: string, href: string, attributes: array}>}
     */
    public static function build(array $entries, ?string $siteUrl = null): array
    {
        $rules = [];
        $links = [];
        // A preconnect is a connection, not a file: two entries from the same
        // provider want one. Keyed by origin, and `true` wins, because an
        // origin we will fetch a font from needs crossorigin even if another
        // entry only wanted its stylesheet.
        $preconnects = [];

        foreach ($entries as $entry) {
            if (!is_array($entry) || !self::isEnabled($entry)) {
                continue;
            }
            $url = trim((string) ($entry['c1'] ?? ''));
            if ($url === '') {
                continue;
            }

            $kind = BuilderiusFontUrl::classify($url, $siteUrl);
            $hint = !empty($entry['h1']);

            if ($hint) {
                foreach (self::hintOrigins($kind, $url) as $origin => $crossorigin) {
                    $preconnects[$origin] = ($preconnects[$origin] ?? false) || $crossorigin;
                }
            }

            if (BuilderiusFontUrl::REMOTE_STYLESHEET === $kind) {
                // The stylesheet carries its own @font-face rules, so there is
                // nothing for us to write - only the link that loads it, which
                // is the one place this entry's attributes can go.
                $links[] = [
                    'rel' => 'stylesheet',
                    'href' => $url,
                    'attributes' => self::attributes($entry),
                ];
                continue;
            }

            $rule = self::fontFace($entry, $url);
            if ($rule !== '') {
                $rules[] = $rule;
            }

            // Preload is the local kind of hint and is opt-in: it is a promise
            // that this font is needed immediately, and a page that preloads
            // every face it owns has told the browser nothing.
            if ($hint && BuilderiusFontUrl::LOCAL_FILE === $kind) {
                $links[] = self::preload($entry, $url);
            }
        }

        // Ahead of the stylesheet links, which is the only order in which a
        // preconnect is worth anything.
        $hints = [];
        foreach ($preconnects as $origin => $crossorigin) {
            $hints[] = [
                'rel' => 'preconnect',
                'href' => $origin,
                'attributes' => $crossorigin ? ['crossorigin' => ''] : [],
            ];
        }

        return [
            'css' => implode("\n", $rules),
            'links' => array_merge($hints, $links),
        ];
    }

    /** Absent means enabled: an entry written before the flag existed still works. */
    public static function isEnabled(array $entry): bool
    {
        return ($entry['x1'] ?? true) !== false;
    }

    /**
     * The sidebar's label: family, weight, style, format.
     *
     * Here rather than in the panel because the same words name an entry in a
     * warning or a log, and two spellings of one entry is how a bug report
     * stops matching the screen.
     */
    public static function label(array $entry): string
    {
        $parts = array_filter([
            trim((string) ($entry['n1'] ?? '')),
            trim((string) ($entry['w1'] ?? '')),
            trim((string) ($entry['s1'] ?? '')),
            BuilderiusFontUrl::extension((string) ($entry['c1'] ?? '')),
        ], static fn (string $part): bool => $part !== '');

        return implode(', ', $parts);
    }

    private static function fontFace(array $entry, string $url): string
    {
        $family = trim((string) ($entry['n1'] ?? ''));
        if ($family === '') {
            // Without a family the rule names nothing and no style can ask for
            // it. Skipped rather than written as `font-family: ""`.
            return '';
        }

        $lines = [sprintf('  font-family: "%s";', self::escapeString($family))];

        $format = BuilderiusFontUrl::format($url);
        $lines[] = $format === null
            ? sprintf('  src: url("%s");', self::escapeUrl($url))
            : sprintf('  src: url("%s") format("%s");', self::escapeUrl($url), $format);

        /*
         * Always written, defaulted when the entry leaves them blank.
         *
         * An @font-face with no font-weight declares `normal` - so a family
         * added as four entries, none of which filled the field in, is four
         * rules all claiming weight 400, and the last one wins for every weight
         * the page asks for. The three other files are downloaded and never
         * used. Omitting the line is the same declaration as writing 400, with
         * the difference that nobody reading the CSS can see it.
         */
        foreach (self::FACE_DEFAULTS as $property => $key) {
            $value = trim((string) ($entry[$key] ?? ''));
            $lines[] = sprintf(
                '  %s: %s;',
                $property,
                $value === '' ? self::FACE_DEFAULTS_VALUES[$property] : self::escapeValue($value)
            );
        }

        $display = trim((string) ($entry['y1'] ?? ''));
        $lines[] = sprintf(
            '  font-display: %s;',
            in_array($display, self::DISPLAYS, true) ? $display : self::DEFAULT_DISPLAY
        );

        return "@font-face {\n" . implode("\n", $lines) . "\n}";
    }

    private static function preload(array $entry, string $url): array
    {
        // `crossorigin` even on this site's own file. A font is fetched in CORS
        // mode whatever its origin, so a preload without it warms a request the
        // @font-face will not reuse - and the browser downloads the font twice.
        $attributes = self::attributes($entry) + ['as' => 'font', 'crossorigin' => ''];
        $type = BuilderiusFontUrl::mimeType($url);
        if ($type !== null) {
            $attributes['type'] = $type;
        }

        return ['rel' => 'preload', 'href' => $url, 'attributes' => $attributes];
    }

    /** @return array<string, bool> origin => needs crossorigin */
    private static function hintOrigins(string $kind, string $url): array
    {
        return BuilderiusFontUrl::LOCAL_FILE === $kind
            ? []                                     // nothing to connect to
            : BuilderiusFontUrl::preconnectOrigins($url);
    }

    /**
     * The entry's own attributes, as a name => value map.
     *
     * Only ever on a link. The <style> tag is shared by every local entry on
     * the page, so an attribute from one of them would be a claim about all of
     * them - which is why the panel disables Attributes when no link is output.
     */
    private static function attributes(array $entry): array
    {
        $attributes = [];
        foreach ((array) ($entry['d1'] ?? []) as $attribute) {
            if (!is_array($attribute)) {
                continue;
            }
            $name = trim((string) ($attribute['name'] ?? ''));
            if ($name !== '' && !in_array($name, ['rel', 'href'], true)) {
                $attributes[$name] = (string) ($attribute['value'] ?? '');
            }
        }

        return $attributes;
    }

    /** A CSS string's own escapes: a quote or a backslash would end it early. */
    private static function escapeString(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }

    /** Same, plus the newlines a url() may not contain. */
    private static function escapeUrl(string $url): string
    {
        return self::escapeString(str_replace(["\r", "\n"], '', $url));
    }

    /** A declaration's value stops at the first `;`, `}` or newline, so none may be in it. */
    private static function escapeValue(string $value): string
    {
        return trim((string) preg_replace('/[;{}<>\r\n]+/', ' ', $value));
    }
}

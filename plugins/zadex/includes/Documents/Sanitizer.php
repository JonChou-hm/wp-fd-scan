<?php
namespace Zadex\Documents;

defined('ABSPATH') || exit;

use Zadex\Widgets\WidgetRegistry;

/**
 * Sanitizes a document coming from the editor before it is stored.
 * Uses the widget manifests to apply a per-control sanitizer; unknown keys fall back to a generic clean.
 */
final class Sanitizer
{
    private WidgetRegistry $registry;
    private int $depth = 0;

    public function __construct(WidgetRegistry $registry)
    {
        $this->registry = $registry;
    }

    public function sanitize_document(array $data): array
    {
        $elements = is_array($data['elements'] ?? null) ? $data['elements'] : [];
        return [
            'version'  => Document::VERSION,
            'elements' => $this->sanitize_elements($elements),
        ];
    }

    /** @param array<int, mixed> $elements */
    public function sanitize_elements(array $elements): array
    {
        if ($this->depth > 60) {
            return [];
        }
        $out = [];
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }
            $clean = $this->sanitize_element($element);
            if ($clean !== null) {
                $out[] = $clean;
            }
        }
        return $out;
    }

    public function sanitize_element(array $element): ?array
    {
        $type = isset($element['type']) && is_string($element['type']) ? $element['type'] : '';
        $id = isset($element['id']) && is_string($element['id']) ? $element['id'] : '';
        if (!$this->registry->has($type) || !preg_match('/^[a-z][a-z0-9]{2,15}$/', $id)) {
            return null;
        }
        $controls = $this->registry->controls($type);
        $settings = is_array($element['settings'] ?? null) ? $element['settings'] : [];
        $clean = [
            'id'       => $id,
            'type'     => $type,
            'settings' => $this->sanitize_settings($settings, $controls),
            'children' => [],
        ];
        if (!empty($element['children']) && is_array($element['children'])) {
            $this->depth++;
            $clean['children'] = $this->sanitize_elements($element['children']);
            $this->depth--;
        }
        if (!empty($element['label']) && is_string($element['label'])) {
            $clean['label'] = sanitize_text_field($element['label']);
        }
        if (!empty($element['locked'])) {
            $clean['locked'] = true;
        }
        if (!empty($element['hidden'])) {
            $clean['hidden'] = true;
        }
        if (!empty($element['designLocked'])) { // T170: content-only roles cannot change this element
            $clean['designLocked'] = true;
        }
        if (!empty($element['classes']) && is_array($element['classes'])) {
            $clean['classes'] = array_values(array_filter(array_map(static fn($c) => is_string($c) ? sanitize_key($c) : '', $element['classes'])));
        }
        // Element-type specific cleaning (component instances re-sanitize their overrides with the inner controls, T210).
        $filtered = apply_filters('zadex/sanitize/element', $clean, $element, $this);
        return is_array($filtered) ? $filtered : $clean;
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, array> $controls control id => control definition
     */
    public function sanitize_settings(array $settings, array $controls): array
    {
        $out = [];
        foreach ($settings as $key => $value) {
            if (!is_string($key) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(::[a-z_]+)?(@[a-z_]+)?$/', $key)) {
                continue;
            }
            $base = preg_replace('/(::[a-z_]+)?(@[a-z_]+)?$/', '', $key) ?? $key;
            if ($base === '_custom_css') { // Removed feature (arbitrary CSS): old values are dropped on save.
                continue;
            }
            if ($base === '_attributes') { // Advanced > Attributes: never event handlers, styles or script URLs.
                $out[$key] = self::sanitize_custom_attributes($value);
                continue;
            }
            $control = $controls[$base] ?? null;
            $out[$key] = $control ? $this->sanitize_value($value, $control) : $this->generic($value);
        }
        return $out;
    }

    /**
     * Custom attributes (`name|value` per line). Drops lines that could run code or restyle/replace markup:
     * `on*` handlers, `style`, `srcdoc`, `formaction`, `xlink:href`, reserved names (class, id, data-zx-*), and
     * `javascript:` / `vbscript:` / `data:` URL values (same policy as Renderer::attrs(), which checks again).
     *
     * @param mixed $value
     */
    public static function sanitize_custom_attributes($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $lines = [];
        foreach (preg_split('/\r?\n/', (string) $value) ?: [] as $line) {
            if (!str_contains($line, '|')) {
                continue;
            }
            [$name, $val] = array_map('trim', explode('|', $line, 2));
            if ($name === '' || !preg_match('/^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/', $name) || preg_match('/^on/i', $name)) {
                continue;
            }
            if (in_array(strtolower($name), ['class', 'id', 'style', 'data-zx-id', 'data-zx-type'], true)) {
                continue;
            }
            if (\Zadex\Frontend\Renderer::is_unsafe_custom_attr($name, $val)) {
                continue;
            }
            $lines[] = $name . '|' . sanitize_text_field($val);
        }
        return implode("\n", $lines);
    }

    /** Generic sanitization for settings without a manifest (page settings, unknown keys). */
    public function sanitize_settings_generic(array $settings): array
    {
        $out = [];
        foreach ($settings as $key => $value) {
            if (is_string($key)) {
                // Keys keep the `id::state@breakpoint` encoding (sanitize_key would strip `::` and `@`,
                // silently dropping per-device page settings such as `scroll_snap@tablet`).
                $clean = preg_replace('/[^a-zA-Z0-9_:@\-]/', '', $key) ?? '';
                if ($clean !== '') {
                    $out[$clean] = $this->generic($value);
                }
            }
        }
        return $out;
    }

    private function sanitize_value($value, array $control)
    {
        $type = (string) ($control['type'] ?? 'text');
        // Dynamic tag binding (T114) on a control type that supports it.
        if (\Zadex\Dynamic\Value::category_for_control($type) !== null && \Zadex\Dynamic\Value::is($value)) {
            return $this->sanitize_dynamic($value);
        }
        switch ($type) {
            case 'number':
                return is_numeric($value) ? $value + 0 : ($control['default'] ?? 0);
            case 'switch':
                return (bool) $value;
            case 'select':
            case 'choose':
                if (is_array($value)) {
                    return array_map('sanitize_text_field', array_filter($value, 'is_scalar'));
                }
                $value = is_scalar($value) ? (string) $value : '';
                // Legacy option values renamed in a manifest (`"aliases": {"old": "new"}`) are migrated.
                if (isset($control['aliases'][$value]) && is_string($control['aliases'][$value])) {
                    $value = $control['aliases'][$value];
                }
                $options = $control['options'] ?? null;
                // Runtime option lists (`optionsFrom`: popups, REST-loaded lists ...) are not in the manifest.
                if (is_array($options) && $options && empty($control['optionsFrom']) && !$this->option_exists($options, $value)) {
                    return $control['default'] ?? '';
                }
                return sanitize_text_field($value);
            case 'text':
                return is_scalar($value) ? sanitize_text_field((string) $value) : '';
            case 'textarea':
                return is_scalar($value) ? wp_kses((string) $value, $this->inline_tags()) : '';
            case 'richtext':
                return is_scalar($value) ? wp_kses_post((string) $value) : '';
            case 'code':
            case 'html':
                if (!is_scalar($value)) {
                    return '';
                }
                $value = (string) $value;
                if (($control['language'] ?? '') === 'svg') {
                    return $this->sanitize_svg($value);
                }
                if (($control['language'] ?? '') === 'html') {
                    // Never raw (no unfiltered_html bypass): no script or style elements, on* handlers or javascript: URLs.
                    return wp_kses_post($value);
                }
                if (($control['language'] ?? '') === 'text') {
                    // Plain text shown as code (code-highlight): kept verbatim, every render escapes it.
                    return str_replace("\0", '', $value);
                }
                return wp_strip_all_tags($value);
            case 'url':
                return $this->sanitize_url_value($value);
            case 'color':
                return is_scalar($value) ? $this->sanitize_color((string) $value) : '';
            case 'media':
                return $this->sanitize_media($value);
            case 'background':
                return $this->sanitize_background($value);
            case 'gallery':
                if (!is_array($value)) {
                    return [];
                }
                return array_values(array_map([$this, 'sanitize_media'], array_filter($value, 'is_array')));
            case 'icon':
                return $this->sanitize_icon($value);
            case 'interactions': // T211 (selectors keep `>`; the generic clean would entity-encode it)
                return \Zadex\Frontend\Interactions::sanitize($value);
            case 'scrollKeyframes': // T212
                return \Zadex\Frontend\Interactions::sanitize_keyframes($value);
            case 'repeater':
                if (!is_array($value)) {
                    return [];
                }
                $fields = [];
                foreach ($control['fields'] ?? [] as $f) {
                    if (isset($f['id'])) {
                        $fields[$f['id']] = $f;
                    }
                }
                $items = [];
                foreach ($value as $item) {
                    if (is_array($item)) {
                        $id = isset($item['_id']) && is_string($item['_id']) ? sanitize_key($item['_id']) : '';
                        unset($item['_id']);
                        $clean = $this->sanitize_settings($item, $fields);
                        if ($id !== '') {
                            $clean['_id'] = $id;
                        }
                        $items[] = $clean;
                    }
                }
                return $items;
            default:
                // slider, dimensions, typography, background, border, boxShadow, gap, transform ...
                return $this->generic($value);
        }
    }

    /**
     * `{__dynamic: {tag, settings, before, after, fallback}}`: the tag slug is cleaned, its settings go through
     * the tag's own controls (generic clean for unknown tags, e.g. a deactivated ACF), the texts keep inline
     * tags and surrounding spaces ("Posted on ").
     */
    public function sanitize_dynamic($value): array
    {
        $data = \Zadex\Dynamic\Value::of($value) ?? ['tag' => '', 'settings' => [], 'before' => '', 'after' => '', 'fallback' => ''];
        $tag = preg_replace('/[^a-z0-9_-]/', '', strtolower($data['tag'])) ?? '';
        $controls = $tag !== '' ? \Zadex\Dynamic\Registry::instance()->controls($tag) : [];
        $settings = $controls ? $this->sanitize_settings($data['settings'], $controls) : (array) $this->generic($data['settings']);
        $text = fn(string $s): string => wp_kses($s, $this->inline_tags());
        $clean = \Zadex\Dynamic\Value::make($tag, $settings, $text($data['before']), $text($data['after']), $text($data['fallback']));
        if (!$settings) {
            $clean[\Zadex\Dynamic\Value::KEY]['settings'] = new \stdClass(); // stays `{}` (not `[]`) in the stored JSON
        }
        return $clean;
    }

    private function option_exists(array $options, string $value): bool
    {
        if (array_is_list($options)) {
            foreach ($options as $opt) {
                if ((is_array($opt) && (string) ($opt['value'] ?? '') === $value) || (is_scalar($opt) && (string) $opt === $value)) {
                    return true;
                }
            }
            return false;
        }
        return array_key_exists($value, $options);
    }

    private function generic($value)
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $key = is_string($k) ? preg_replace('/[^a-zA-Z0-9_:@\-]/', '', $k) : $k;
                $out[$key] = $this->generic($v);
            }
            return $out;
        }
        if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
            return $value;
        }
        if (is_string($value)) {
            return wp_kses($value, $this->inline_tags());
        }
        return '';
    }

    private function sanitize_url_value($value)
    {
        if (is_string($value)) {
            return ['url' => esc_url_raw($value), 'target' => '', 'nofollow' => false];
        }
        if (!is_array($value)) {
            return ['url' => '', 'target' => '', 'nofollow' => false];
        }
        $url = isset($value['url']) && is_string($value['url']) ? $value['url'] : '';
        // Allow same-page anchors, mailto, tel and dynamic tags.
        $safe = (str_starts_with($url, '#') || str_starts_with($url, '{{')) ? $url : esc_url_raw($url);
        return [
            'url'      => $safe,
            'target'   => ($value['target'] ?? '') === '_blank' ? '_blank' : '',
            'nofollow' => !empty($value['nofollow']),
            'rel'      => isset($value['rel']) && is_string($value['rel']) ? sanitize_text_field($value['rel']) : '',
        ];
    }

    private function sanitize_color(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)) {
            return $value;
        }
        if (preg_match('/^(rgba?|hsla?|color|color-mix)\([\w\s%.,\/\-#()]+\)$/i', $value)) {
            return $value;
        }
        if (preg_match('/^var\(--[a-z0-9\-]+(,\s*[^)]*)?\)$/i', $value)) {
            return $value;
        }
        if (preg_match('/^[a-z]+$/i', $value)) {
            return $value; // named color
        }
        return '';
    }

    private function sanitize_media($value): array
    {
        if (!is_array($value)) {
            return ['id' => 0, 'url' => '', 'alt' => ''];
        }
        $out = [
            'id'  => (int) ($value['id'] ?? 0),
            'url' => isset($value['url']) && is_string($value['url']) ? esc_url_raw($value['url']) : '',
            'alt' => isset($value['alt']) && is_string($value['alt']) ? sanitize_text_field($value['alt']) : '',
        ];
        // Optional original dimensions + WordPress image sizes (filled by the media picker, T216).
        foreach (['width', 'height'] as $dim) {
            if (isset($value[$dim]) && is_numeric($value[$dim]) && (int) $value[$dim] > 0) {
                $out[$dim] = (int) $value[$dim];
            }
        }
        if (isset($value['sizes']) && is_array($value['sizes'])) {
            $sizes = [];
            foreach ($value['sizes'] as $name => $size) {
                $key = is_string($name) ? sanitize_key($name) : '';
                if ($key === '' || !is_array($size) || !isset($size['url']) || !is_string($size['url'])) {
                    continue;
                }
                $url = esc_url_raw($size['url']);
                if ($url === '') {
                    continue;
                }
                $sizes[$key] = [
                    'url'    => $url,
                    'width'  => isset($size['width']) && is_numeric($size['width']) ? max(0, (int) $size['width']) : 0,
                    'height' => isset($size['height']) && is_numeric($size['height']) ? max(0, (int) $size['height']) : 0,
                ];
            }
            if ($sizes) {
                $out['sizes'] = $sizes;
            }
        }
        return $out;
    }

    private function sanitize_icon($value): array
    {
        if (!is_array($value)) {
            return ['library' => '', 'value' => ''];
        }
        $out = [
            'library' => isset($value['library']) && is_string($value['library']) ? sanitize_key($value['library']) : '',
            'value'   => isset($value['value']) && is_string($value['value']) ? sanitize_text_field($value['value']) : '',
        ];
        if (!empty($value['svg']) && is_string($value['svg'])) {
            $out['svg'] = $this->sanitize_svg($value['svg']);
        }
        return $out;
    }

    /**
     * `background` control: generic clean, then every URL inside it (image, video, poster, slideshow images)
     * goes through esc_url_raw so a javascript:/data: URL can never reach the CSS generator or render.php.
     */
    private function sanitize_background($value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = $this->generic($value);
        if (isset($out['image']) && is_array($out['image']) && \Zadex\Dynamic\Value::is($value['image'])) {
            $out['image'] = $this->sanitize_dynamic($value['image']); // dynamic background image (T114)
        } elseif (isset($out['image']) && is_array($out['image'])) {
            $out['image'] = $this->sanitize_media($value['image']);
        }
        if (isset($out['video']) && is_array($out['video'])) {
            $video = $value['video'];
            $out['video']['url'] = isset($video['url']) && is_string($video['url']) ? esc_url_raw($video['url']) : '';
            if (isset($video['poster']) && is_array($video['poster'])) {
                $out['video']['poster'] = $this->sanitize_media($video['poster']);
            }
        }
        if (isset($out['slideshow']['images']) && is_array($out['slideshow']['images'])) {
            $images = is_array($value['slideshow']['images'] ?? null) ? $value['slideshow']['images'] : [];
            $out['slideshow']['images'] = array_values(array_map([$this, 'sanitize_media'], array_filter($images, 'is_array')));
        }
        return $out;
    }

    private function sanitize_svg(string $svg): string
    {
        return self::clean_svg($svg);
    }

    /** Elements allowed in inline SVG (lower case local names). Everything else is dropped with its subtree. */
    private const SVG_TAGS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'a', 'switch', 'view',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textpath', 'image',
        'lineargradient', 'radialgradient', 'stop', 'pattern', 'clippath', 'mask', 'marker',
        'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix',
        'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood', 'fefunca',
        'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'feimage', 'femerge', 'femergenode', 'femorphology',
        'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
        'animate', 'animatetransform', 'animatemotion', 'set', 'mpath',
    ]; // The SVG style element is not allowed: CSS inside an inline SVG applies to the whole page.

    /** CSS that must never appear in an inline SVG style (external fetches, legacy script vectors). */
    private const SVG_UNSAFE_CSS = '/expression\s*\(|javascript:|@import|behavior\s*:|-moz-binding|url\s*\(\s*[\'"]?\s*(?!#)/i';

    /**
     * Sanitizes inline SVG markup (icon SVGs, the SVG widget). Used on save and again by render.php as
     * defense in depth. Parses with DOMDocument and keeps only allow-listed elements/attributes: scripts,
     * style elements, foreignObject, event handlers, javascript:/data: links, external use/image references
     * references, external url() in style attributes and href-targeting animations are removed. Falls back to a
     * regex cleaner when the markup is not well-formed XML (HTML entities, `<svg/onload=…>`). Returns '' when no <svg> remains.
     */
    public static function clean_svg(string $svg): string
    {
        $svg = trim($svg);
        if ($svg === '' || stripos($svg, '<svg') === false) {
            return '';
        }
        // The XML parser must never see a DOCTYPE / entity declarations (XXE, entity expansion).
        $svg = preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?\s*>/is', '', $svg) ?? '';
        $svg = preg_replace('/<\?xml[^>]*\?>/i', '', $svg) ?? '';
        if (class_exists('DOMDocument')) {
            $clean = self::clean_svg_dom($svg);
            if ($clean !== null) {
                return $clean;
            }
        }
        return self::clean_svg_regex($svg);
    }

    private static function clean_svg_dom(string $svg): ?string
    {
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $doc->loadXML($svg, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$doc->documentElement) {
            return null;
        }
        $root = $doc->documentElement;
        if (strtolower((string) $root->localName) !== 'svg') {
            $list = $doc->getElementsByTagName('svg');
            if (!$list->length) {
                return '';
            }
            $root = $list->item(0);
        }
        self::clean_svg_element($root);
        $out = trim((string) $doc->saveXML($root));
        if (!$root->hasChildNodes() && str_ends_with($out, '/>')) {
            $out = substr($out, 0, -2) . '></svg>'; // keep the familiar <svg …></svg> form for an empty root
        }
        return $out;
    }

    private static function clean_svg_element(\DOMElement $el): void
    {
        $tag = strtolower((string) $el->localName);
        foreach (iterator_to_array($el->childNodes, false) as $child) {
            if ($child instanceof \DOMElement) {
                $name = strtolower((string) $child->localName);
                $ns = (string) $child->namespaceURI;
                $foreign = $ns !== '' && $ns !== 'http://www.w3.org/2000/svg';
                $anim = in_array($name, ['animate', 'animatetransform', 'animatemotion', 'set'], true)
                    && preg_match('/href/i', (string) $child->getAttribute('attributeName'));
                if ($foreign || !in_array($name, self::SVG_TAGS, true) || $anim) {
                    $el->removeChild($child);
                    continue;
                }
                self::clean_svg_element($child);
            } elseif ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $el->removeChild($child);
            }
        }
        foreach (iterator_to_array($el->attributes, false) as $attr) {
            $qualified = strtolower((string) $attr->nodeName);
            $local = str_contains($qualified, ':') ? substr($qualified, strpos($qualified, ':') + 1) : $qualified;
            $value = (string) $attr->nodeValue;
            if (!self::svg_attr_allowed($tag, $local, $value)) {
                $el->removeAttributeNode($attr);
            }
        }
    }

    /** Attribute policy shared by the DOM cleaner (the regex fallback approximates it). */
    private static function svg_attr_allowed(string $tag, string $local, string $value): bool
    {
        if (str_starts_with($local, 'on') || in_array($local, ['srcdoc', 'formaction'], true)) {
            return false;
        }
        $probe = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $value) ?? '');
        if ($local === 'href' || $local === 'src') {
            return self::svg_href_allowed($tag, $probe);
        }
        if ($local === 'style') {
            return !preg_match(self::SVG_UNSAFE_CSS, $value);
        }
        if (preg_match('/^(javascript|vbscript|data):/', $probe)) {
            return false;
        }
        // fill="url(https://…)", filter="url(//…)" … : only same-document references are allowed.
        return !preg_match('/url\s*\(\s*[\'"]?\s*(?!#)/i', $value);
    }

    private static function svg_href_allowed(string $tag, string $probe): bool
    {
        if ($probe === '' || $probe[0] === '#') {
            return true;
        }
        if ($tag === 'a') {
            return !preg_match('/^[a-z][a-z0-9+.\-]*:/', $probe) || (bool) preg_match('/^(https?|mailto|tel):/', $probe);
        }
        if ($tag === 'image' || $tag === 'feimage') {
            return (bool) preg_match('#^(https?://|/|\./|\.\./|data:image/(png|jpe?g|gif|webp);)#', $probe);
        }
        return false; // use, pattern, gradients, filters, mpath, textPath …: same-document only
    }

    /** Regex fallback for markup DOMDocument cannot parse. Conservative: styles and animations are dropped. */
    private static function clean_svg_regex(string $svg): string
    {
        $svg = preg_replace('/<!--.*?-->/s', '', $svg) ?? '';
        $blocks = 'script|foreignObject|iframe|object|embed|style|set|animate|animateTransform|animateMotion|metadata';
        $svg = preg_replace('/<\s*(' . $blocks . ')\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $svg) ?? '';
        $svg = preg_replace('/<\s*\/?\s*(' . $blocks . ')\b[^>]*>/i', '', $svg) ?? '';
        // Event handlers anywhere (also the separator-less `<svg/onload=…>` form), regardless of tag boundaries.
        $svg = preg_replace_callback(
            '/([\s\/])on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]*)/i',
            static fn(array $m): string => $m[1] === '/' ? ' ' : '',
            $svg
        ) ?? '';
        // Per tag: apply the attribute policy (URL schemes, external url(), srcdoc …).
        $svg = preg_replace_callback(
            '/<([a-zA-Z][a-zA-Z0-9:\-]*)\b([^>]*)>/',
            static function (array $m): string {
                $tag = strtolower($m[1]);
                $attrs = preg_replace_callback(
                    '/([\s\/])([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>\/]*))/',
                    static function (array $a) use ($tag): string {
                        $qualified = strtolower($a[2]);
                        $local = str_contains($qualified, ':') ? substr($qualified, strpos($qualified, ':') + 1) : $qualified;
                        $raw = isset($a[4]) && $a[4] !== '' ? $a[4] : (isset($a[5]) && $a[5] !== '' ? $a[5] : ($a[6] ?? ''));
                        $value = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        return self::svg_attr_allowed($tag, $local, $value) ? ' ' . $a[2] . '=' . $a[3] : '';
                    },
                    $m[2]
                ) ?? '';
                return '<' . $m[1] . rtrim($attrs) . '>';
            },
            $svg
        ) ?? '';
        $svg = trim($svg);
        return preg_match('/<svg[\s>\/]/i', $svg) ? $svg : '';
    }

    private function inline_tags(): array
    {
        return [
            'a'      => ['href' => true, 'title' => true, 'target' => true, 'rel' => true, 'class' => true],
            'br'     => [],
            'em'     => [],
            'strong' => [],
            'b'      => [],
            'i'      => ['class' => true],
            'u'      => [],
            's'      => [],
            'span'   => ['class' => true, 'style' => true],
            'small'  => [],
            'sup'    => [],
            'sub'    => [],
            'mark'   => [],
            'code'   => [],
        ];
    }
}

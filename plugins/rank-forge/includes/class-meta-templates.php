<?php
if (!defined('ABSPATH')) exit;

class RANKFORGE_Meta_Templates {
    /**
 * Names the Rank Math import stored in templates until 16.10.2026 that are not variables of Rank Forge but have an
 * exact equivalent, so that a site that imported before keeps the value without importing again:
 * {{siteDescription}} (from %sitedesc%) is {{siteDesc}}, the tagline of the site, in a post and in a term archive.
 * The other names that import wrote ({{tags}}, {{currentDate}}, {{searchPhrase}}) have no equivalent and are dropped.
 */
    const LEGACY_ALIASES = ['siteDescription' => 'siteDesc'];

    /**
 * More of them that mean something only on the archive of a term: {{termName}} (from %term%) is {{title}} and
 * {{termDescription}} (from %term_description%) is {{excerpt}}, the name and the description of the term.
 */
    const LEGACY_TERM_ALIASES = ['termName' => 'title', 'termDescription' => 'excerpt'];

    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {}

    /**
 * Get default templates per post type
 */
    public function get_default_templates() {
        return [
            'post' => [
                'title' => '{{title}} {{separator}} {{siteName}}',
                'description' => '{{excerpt}}',
            ],
            'page' => [
                'title' => '{{title}} {{separator}} {{siteName}}',
                'description' => '{{excerpt}}',
            ],
            'product' => [
                'title' => '{{title}} {{separator}} {{siteName}}',
                'description' => '{{excerpt}}',
            ],
        ];
    }

    /**
 * Get list of available variables with descriptions
 */
    public function get_available_variables() {
        return [
            '{{title}}'         => __('Post title', 'rank-forge'),
            '{{siteName}}'      => __('Site name', 'rank-forge'),
            '{{siteDesc}}'      => __('Site tagline', 'rank-forge'),
            '{{excerpt}}'       => __('Post excerpt or first paragraph', 'rank-forge'),
            '{{author}}'        => __('Author display name', 'rank-forge'),
            '{{category}}'      => __('Primary category name', 'rank-forge'),
            '{{date}}'          => __('Publish date', 'rank-forge'),
            '{{modifiedDate}}'  => __('Modified date', 'rank-forge'),
            '{{currentYear}}'   => __('Current year', 'rank-forge'),
            '{{currentMonth}}'  => __('Current month name', 'rank-forge'),
            '{{separator}}'     => __('Configurable separator', 'rank-forge'),
            '{{page}}'          => __('Page number, from page 2 on', 'rank-forge'),
            // The token goes in through sprintf rather than sitting in the msgid.
            // Inside the msgid its per-cents read as printf directives — `%f` is
            // a real one — so xgettext flags the whole string php-format, and
            // msgfmt --check-format then rejects any translation that moves the
            // full stop past the closing per-cent. That cost fourteen locales
            // their compiled .mo before anybody noticed. The
            // /* xgettext:no-php-format */ comment that used to sit here does not
            // survive wp-cli's extractor. As a bonus the token can no longer be
            // translated by mistake, which it also could.
            /* translators: %s is a literal template token the user types, shown verbatim. */
            '{{field:NAME}}'    => sprintf(__('Custom field value (FieldForge / ACF). Also accepts %s syntax.', 'rank-forge'), '%field:NAME%'),
        ];
    }

    /**
 * Resolve a template string by replacing variables with actual post values
 */
    public function resolve($template, $post_id) {
        if (empty($template)) return '';

        $post = get_post($post_id);
        if (!$post) return $template;

        $separator = $this->get_separator();

        // Build excerpt: post_excerpt or first paragraph
        $excerpt = '';
        if (!empty($post->post_excerpt)) {
            $excerpt = wp_strip_all_tags($post->post_excerpt);
        } else {
            // Shortcodes are taken out, not run (as core does for an automatic excerpt): [x] is not a description.
            $content = wp_strip_all_tags(strip_shortcodes($post->post_content));
            $sentences = preg_split('/[.!?]+/', $content, 4);
            foreach ($sentences as $s) {
                $s = trim($s);
                if (empty($s)) continue;
                if (mb_strlen($excerpt . $s . '. ') > 160) break;
                $excerpt .= $s . '. ';
            }
            $excerpt = trim($excerpt) ?: mb_substr($content, 0, 160);
        }

        // Primary category
        $category = '';
        $cats = get_the_category($post_id);
        if (!empty($cats)) {
            $category = $cats[0]->name;
        }

        $replacements = [
            '{{title}}'         => $post->post_title,
            '{{siteName}}'      => get_bloginfo('name'),
            '{{siteDesc}}'      => get_bloginfo('description'),
            '{{excerpt}}'       => $excerpt,
            '{{author}}'        => get_the_author_meta('display_name', $post->post_author),
            '{{category}}'      => $category,
            '{{date}}'          => get_the_date('', $post),
            '{{modifiedDate}}'  => get_the_modified_date('', $post),
            '{{currentYear}}'   => gmdate('Y'),
            '{{currentMonth}}'  => gmdate('F'),
            '{{separator}}'     => $separator,
        ];

        $template = $this->drop_unknown_variables($template, ['title', 'siteName', 'siteDesc', 'excerpt', 'author', 'category', 'date', 'modifiedDate', 'currentYear', 'currentMonth', 'separator', 'page'], self::LEGACY_ALIASES);
        $replacements['{{page}}'] = strpos($template, '{{page}}') !== false ? $this->get_page_label() : '';
        $result   = strtr($template, $replacements); // One pass: a value with braces in it is text, not a template.

        // Field tokens: %field:NAME% and {{field:NAME}}
        // Resolves to FieldForge / ACF custom field values on the same post.
        // Empty / missing fields render as empty string (cleanup then drops dangling separators).
        $result = $this->resolve_field_tokens($result, $post_id);

        // Cleanup: remove empty variables that left dangling separators
        $result = $this->cleanup($result, $separator);

        return $result;
    }

    /**
 * Replace %field:NAME% and {{field:NAME}} tokens with the post's
 * FieldForge / ACF custom field value. Both syntaxes are accepted —
 * %field:…% mirrors how RankForge's older inline help describes custom
 * fields, {{field:…}} keeps consistency with the Mustache-style {{title}}
 * tokens above.
 *
 * Resolution order:
 * 1. apply_filters('rankforge_resolve_meta_token', null, $name, $post_id)
 * — themes / 3rd-party can short-circuit (returns string ⇒ used as-is)
 * 2. get_field($name, $post_id) when ACF / FieldForge ACF-compat is loaded
 * 3. get_post_meta($post_id, $name, true) as a flat fallback
 *
 * Arrays/objects are JSON-encoded so we never inject "Array" into
 * <meta> output. Empty values render empty (cleanup strips dangling
 * separators).
 *
 * @param string $text Template / manual-override text after {{…}} replacement.
 * @param int $post_id Current post id.
 * @return string
 */
    public function resolve_field_tokens($text, $post_id) {
        if ($text === '' || strpos($text, 'field:') === false) return $text;

        return preg_replace_callback(
            '/(?:%field:([A-Za-z0-9_\-]+)%|\{\{\s*field:([A-Za-z0-9_\-]+)\s*\}\})/',
            function ($m) use ($post_id) {
                $name = $m[1] !== '' ? $m[1] : $m[2];
                if ($name === '') return '';

                // Filter hook for theme overrides (e.g. computed values that
                // aren't in postmeta).
                $override = apply_filters('rankforge_resolve_meta_token', null, $name, $post_id);
                if (is_string($override)) {
                    return $override;
                }

                $value = '';
                if (function_exists('get_field')) {
                    $value = get_field($name, $post_id);
                }
                if ($value === '' || $value === null || $value === false) {
                    $value = get_post_meta($post_id, $name, true);
                }

                if (is_array($value) || is_object($value)) {
                    // Avoid injecting "Array" into HTML attribute. JSON keeps
                    // some debuggability if a theme accidentally points to a
                    // repeater — but cleanup will collapse empty-ish output.
                    $value = wp_json_encode($value);
                }

                return (string) $value;
            },
            $text
        );
    }

    /**
 * Cascade: Post → Taxonomy → Global → fallback
 * Returns resolved title/description for a post
 */
    public function get_resolved_meta($post_id, $field = 'title') {
        // Level 1: Post-level manual override
        $meta_key = ($field === 'title') ? '_rankforge_meta_title' : '_rankforge_meta_description';
        $manual = get_post_meta($post_id, $meta_key, true);
        if (!empty($manual)) {
            // Manual override may still contain %field:NAME% / {{field:NAME}}
            // tokens — let editors reference FieldForge / ACF values without
            // hand-typing them per post.
            return $this->resolve_field_tokens($manual, $post_id);
        }

        // Level 2: Taxonomy-level template
        $tax_templates = get_option('rankforge_tax_templates', []);
        $post = get_post($post_id);
        if ($post) {
            $taxonomies = get_object_taxonomies($post->post_type, 'names');
            foreach ($taxonomies as $tax) {
                $terms = wp_get_post_terms($post_id, $tax, ['fields' => 'ids']);
                if (!empty($terms) && !is_wp_error($terms)) {
                    foreach ($terms as $term_id) {
                        $key = $tax . '_' . $term_id;
                        if (!empty($tax_templates[$key][$field])) {
                            return $this->resolve($tax_templates[$key][$field], $post_id);
                        }
                    }
                }
            }
        }

        // Level 3: Global template per post type
        $global_templates = get_option('rankforge_title_templates', []);
        $post_type = $post ? $post->post_type : 'post';
        if (!empty($global_templates[$post_type][$field])) {
            return $this->resolve($global_templates[$post_type][$field], $post_id);
        }

        // Level 4: Default templates
        $defaults = $this->get_default_templates();
        if (!empty($defaults[$post_type][$field])) {
            return $this->resolve($defaults[$post_type][$field], $post_id);
        }

        // Final fallback: WordPress default
        if ($field === 'title') {
            return $post ? $post->post_title : '';
        }
        return $post ? mb_substr(wp_strip_all_tags(strip_shortcodes($post->post_content)), 0, 160) : '';
    }

    /**
 * The template a term archive is published with, for 'title' or 'description': the template of the whole taxonomy
 * `{taxonomy}_archive` (the key the Yoast / Rank Math import writes), else the legacy `{taxonomy}_0`. '' when none is
 * set: the built-in default stays.
 *
 * The key with a term id, `{taxonomy}_{term_id}`, is a link of the cascade of a POST that carries the term
 * (get_resolved_meta) and is not read here. Nor does a post take `{taxonomy}_archive`: an archive template reads
 * "{{title}} Archives" and would turn the title of every post of the taxonomy into that.
 *
 * @param string $taxonomy
 * @param string $field 'title' or 'description'
 * @return string
 */
    public function get_term_template($taxonomy, $field = 'title') {
        $tax_templates = get_option('rankforge_tax_templates', []);
        if (!is_array($tax_templates)) return '';

        foreach ([$taxonomy . '_archive', $taxonomy . '_0'] as $key) {
            if (!empty($tax_templates[$key]) && is_array($tax_templates[$key]) && !empty($tax_templates[$key][$field])) {
                return (string) $tax_templates[$key][$field];
            }
        }
        return '';
    }

    /**
 * The title or description a term archive (category, tag, custom taxonomy) gets from a template, resolved for that
 * term. '' when no template applies or it resolves to nothing, so the caller keeps the built-in default (the term
 * name, the term description, the title of core). The text typed on the term screen is the caller's to put first.
 *
 * @param object $term WP_Term (term_id, taxonomy, name, description).
 * @param string $field 'title' or 'description'
 * @return string
 */
    public function get_resolved_term_meta($term, $field = 'title') {
        if (!is_object($term) || empty($term->taxonomy)) return '';

        $template = $this->get_term_template($term->taxonomy, $field);
        if ($template === '') return '';

        return $this->resolve_term($template, $term);
    }

    /**
 * Replace the variables of a template with the values of a term. {{title}} is the term name and {{excerpt}} its
 * description (both imports write these now); {{termName}} and {{termDescription}}, which the Rank Math import wrote
 * before it learnt to write them, are read as the same two (LEGACY_TERM_ALIASES). The site variables work as for a
 * post. What only a post has (author, category, dates) is empty, and cleanup drops the separators it leaves. A
 * variable Rank Forge does not have is dropped, never printed with its braces.
 *
 * @param string $template
 * @param object $term
 * @return string
 */
    private function resolve_term($template, $term) {
        $separator   = $this->get_separator();
        $name        = isset($term->name) ? (string) $term->name : '';
        $description = isset($term->description) ? wp_strip_all_tags((string) $term->description) : '';

        $replacements = [
            '{{title}}'           => $name,
            '{{excerpt}}'         => $description,
            '{{siteName}}'        => get_bloginfo('name'),
            '{{siteDesc}}'        => get_bloginfo('description'),
            '{{author}}'          => '',
            '{{category}}'        => '',
            '{{date}}'            => '',
            '{{modifiedDate}}'    => '',
            '{{currentYear}}'     => gmdate('Y'),
            '{{currentMonth}}'    => gmdate('F'),
            '{{separator}}'       => $separator,
            '{{page}}'            => '',
        ];
        $template = $this->drop_unknown_variables(
            $template,
            array_map(function ($token) { return trim($token, '{}'); }, array_keys($replacements)),
            self::LEGACY_ALIASES + self::LEGACY_TERM_ALIASES
        );
        if (strpos($template, '{{page}}') !== false) {
            $replacements['{{page}}'] = $this->get_page_label();
        }
        $result   = strtr($template, $replacements); // One pass: a value with braces in it is text, not a template.

        // Custom field tokens belong to a post; on a term they are empty rather than printed as typed.
        $result = preg_replace('/(?:%field:[A-Za-z0-9_\-]+%|\{\{\s*field:[A-Za-z0-9_\-]+\s*\}\})/', '', $result);

        return $this->cleanup($result, $separator);
    }

    /**
 * Drop the {{variables}} a template holds that Rank Forge does not have, so that a name in braces (left in a stored
 * template by an import that did not know it) is never printed on the page. A name in $aliases is rewritten to the
 * variable it is the old name of (a site that imported before keeps the value). A known variable typed with spaces
 * inside the braces is written back as the variable. Done on the template, before the values go in: a value that has
 * braces in it (a post title "Use {{this}}") is text and stays. A name may hold letters, digits, `_` and `-`
 * ({{foo-bar}}). {{field:NAME}} is not matched here (the colon).
 * cleanup then removes the separator the dropped variable leaves.
 *
 * @param string $template
 * @param string $known Names of the variables, without braces.
 * @param array<string,string> $aliases Old name => name of the variable it stands for.
 * @return string
 */
    private function drop_unknown_variables($template, array $known, array $aliases = []) {
        return preg_replace_callback(
            '/\{\{\s*([A-Za-z0-9_\-]+)\s*\}\}/',
            function ($m) use ($known, $aliases) {
                $name = isset($aliases[$m[1]]) ? $aliases[$m[1]] : $m[1];
                return in_array($name, $known, true) ? '{{' . $name . '}}' : '';
            },
            $template
        );
    }

    /**
 * The number of the page of the request as core counts it for the title (wp_get_document_title): the larger of the
 * query vars `paged` (archives) and `page` (a post split with <!--nextpage-->), and none on a 404. 0 on page 1.
 *
 * @return int 2 or more on a later page, 0 otherwise.
 */
    public function get_page_number() {
        $number = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($number < 2 || is_404()) return 0;
        return $number;
    }

    /**
 * "Page 2" on page 2 and later, '' on page 1: the value of {{page}}. The wording is the string of core ("Page %s",
 * the one wp_get_document_title uses), so it comes in the language of the site without a string of our own.
 *
 * @return string
 */
    public function get_page_label() {
        $number = $this->get_page_number();
        if ($number === 0) return '';
        /* translators: %s: page number */
        return sprintf(__('Page %s'), $number); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- the string of core, translated by WordPress itself.
    }

    /**
 * Whether a template holds {{page}} (with or without spaces inside the braces).
 *
 * @param string $template
 * @return bool
 */
    public function has_page_variable($template) {
        return (bool) preg_match('/\{\{\s*page\s*\}\}/', (string) $template);
    }

    /**
 * The title with the separator of the site and "Page N" at its end on page 2 and later; page 1 and a 404: the title.
 *
 * @param string $title
 * @return string
 */
    public function append_page_label($title) {
        $label = $this->get_page_label();
        if ($label === '') return $title;
        // The separator may come with spaces of its own (" | " from the Rank Math import): one space each side, as for the other parts.
        return $title . ' ' . trim($this->get_separator()) . ' ' . $label;
    }

    /**
 * The <title> of a term archive when Rank Forge answers for it, '' when it does not (the caller keeps the title of
 * core, which has its own "Page N"). The text typed on the term screen ($typed) comes first, then the template of
 * the taxonomy. Core prints a value that comes through `pre_get_document_title` as it is, so the number of the page
 * is ours to give: a template holds {{page}} where it wants it, any other title gets the separator and "Page N" at
 * its end on page 2 and later. The result is not escaped; the filter that returns it to core does that.
 *
 * @param object $term WP_Term.
 * @param string $typed Meta Title typed on the term screen, '' if none.
 * @return string
 */
    public function get_term_document_title($term, $typed = '') {
        $typed = (string) $typed;
        if ($typed !== '') {
            return $this->append_page_label($typed);
        }
        if (!is_object($term) || empty($term->taxonomy)) return '';

        $title = $this->get_resolved_term_meta($term, 'title');
        if ($title === '') return '';

        return $this->has_page_variable($this->get_term_template($term->taxonomy, 'title')) ? $title : $this->append_page_label($title);
    }

    /**
 * Get configured separator
 */
    public function get_separator() {
        $sep = get_option('rankforge_title_separator', '|');
        return !empty($sep) ? $sep : '|';
    }

    /**
 * Clean up resolved template: remove empty values and dangling separators
 */
    private function cleanup($text, $separator) {
        $sep_escaped = preg_quote($separator, '/');

        // Remove double separators (e.g. "Title | | Site")
        $text = preg_replace('/\s*' . $sep_escaped . '\s*' . $sep_escaped . '\s*/', ' ' . $separator . ' ', $text);

        // Remove leading separator
        $text = preg_replace('/^\s*' . $sep_escaped . '\s*/', '', $text);

        // Remove trailing separator
        $text = preg_replace('/\s*' . $sep_escaped . '\s*$/', '', $text);

        // Collapse multiple spaces
        $text = preg_replace('/\s{2,}/', ' ', $text);

        return trim($text);
    }
}

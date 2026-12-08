<?php
/**
 * The CSV field register for SEO meta.
 *
 * One array that names every column the CSV knows, what meta key it maps to,
 * how it is sanitized, and whether it applies to posts, terms or both. Export,
 * parser, plan and rollback all read from here, so a column can never mean two
 * different things in two places.
 *
 * Modelled on PRO's scalar_fields() (tam-rank-pro/includes/mcp/class-rest-meta.php:45)
 * plus the seven advanced robots directives from tamrank_robots_directive_defs()
 * (includes/helpers.php:1066). The logic is copied, not shared: FREE may not
 * depend on a PRO file.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Meta_Fields
{
    /**
     * Read-only columns. They exist so a spreadsheet tells you where you are;
     * the importer never writes them.
     *
     * @var string[]
     */
    const READONLY = array('object_type', 'id', 'type', 'url', 'title', 'seo_score');

    /**
     * The "basic" export set: the three fields people actually bulk-edit.
     *
     * @var string[]
     */
    const BASIC = array('meta_title', 'meta_description', 'focus_keyword');

    /**
     * Every writable column, in export order.
     *
     * type:    text | textarea | url | bool | list | robots_int | robots_enum
     * key:     meta key (post meta and term meta share the same keys)
     * objects: which object types carry this field
     *
     * @return array<string,array{type:string,key:string,objects:string[]}>
     */
    public static function editable()
    {
        $fields = array(
            'meta_title'         => array('type' => 'text',     'key' => '_tam_rank_meta_title',        'objects' => array('post', 'term')),
            'meta_description'   => array('type' => 'textarea', 'key' => '_tam_rank_meta_description',  'objects' => array('post', 'term')),
            'focus_keyword'      => array('type' => 'text',     'key' => '_tam_rank_focus_keyword',     'objects' => array('post', 'term')),
            'secondary_keywords' => array('type' => 'list',     'key' => '_tamrank_secondary_keywords', 'objects' => array('post')),
            'canonical_url'      => array('type' => 'url',      'key' => '_tam_rank_canonical',         'objects' => array('post', 'term')),
            'social_title'       => array('type' => 'text',     'key' => '_tam_rank_social_title',      'objects' => array('post', 'term')),
            'social_description' => array('type' => 'textarea', 'key' => '_tam_rank_social_description', 'objects' => array('post', 'term')),
            'social_image'       => array('type' => 'url',      'key' => '_tam_rank_social_image',      'objects' => array('post', 'term')),
            'noindex'            => array('type' => 'bool',     'key' => '_tam_rank_noindex',           'objects' => array('post', 'term')),
            'nofollow'           => array('type' => 'bool',     'key' => '_tam_rank_nofollow',          'objects' => array('post', 'term')),
            // The "Not in the sitemap" switch of the meta box and the term
            // screen (1.3.14), stored as '1' or absent like the switch does.
            'exclude_from_sitemap' => array('type' => 'bool',   'key' => '_tam_rank_exclude_from_sitemap', 'objects' => array('post', 'term')),
        );

        // The seven advanced robots directives keep their own definition as the
        // single source: adding one there adds a CSV column here automatically.
        $types = array('bool' => 'bool', 'int' => 'robots_int', 'enum' => 'robots_enum');
        foreach (tamrank_robots_directive_defs() as $name => $def) {
            $fields[$name] = array(
                'type'    => $types[$def['type']],
                'key'     => $def['key'],
                'objects' => array('post', 'term'),
            );
        }

        return $fields;
    }

    /**
     * Writable column names that apply to one object type.
     *
     * @param string $object_type 'post' or 'term'.
     * @param string $set         'all' or 'basic'.
     * @return string[]
     */
    public static function editable_for($object_type, $set = 'all')
    {
        $out = array();
        foreach (self::editable() as $name => $def) {
            if (!in_array($object_type, $def['objects'], true)) {
                continue;
            }
            if ($set === 'basic' && !in_array($name, self::BASIC, true)) {
                continue;
            }
            $out[] = $name;
        }
        return $out;
    }

    /**
     * The full column list of an export file: read-only columns first, then the
     * writable ones. Posts and terms share one header so a mixed file stays a
     * single table; a column a term does not have is simply empty on that row.
     *
     * @param string $set 'all' or 'basic'.
     * @return string[]
     */
    public static function export_columns($set = 'all')
    {
        $editable = array();
        foreach (self::editable() as $name => $def) {
            if ($set === 'basic' && !in_array($name, self::BASIC, true)) {
                continue;
            }
            $editable[] = $name;
        }
        return array_merge(self::READONLY, $editable);
    }

    /**
     * Human labels for the plan table. Column names themselves stay English in
     * the file — a CSV header is data, not UI, and a translated header would
     * make a Dutch export unreadable by a German install.
     *
     * @return array<string,string>
     */
    public static function labels()
    {
        return array(
            'meta_title'         => tamrank__('csv_field_meta_title', 'Meta title'),
            'meta_description'   => tamrank__('csv_field_meta_description', 'Meta description'),
            'focus_keyword'      => tamrank__('csv_field_focus_keyword', 'Focus keyword'),
            'secondary_keywords' => tamrank__('csv_field_secondary_keywords', 'Secondary keywords'),
            'canonical_url'      => tamrank__('csv_field_canonical_url', 'Canonical URL'),
            'social_title'       => tamrank__('csv_field_social_title', 'Social title'),
            'social_description' => tamrank__('csv_field_social_description', 'Social description'),
            'social_image'       => tamrank__('csv_field_social_image', 'Social image'),
            'noindex'            => tamrank__('csv_field_noindex', 'Noindex'),
            'nofollow'           => tamrank__('csv_field_nofollow', 'Nofollow'),
            'exclude_from_sitemap' => tamrank__('sitemap_exclude_label', 'Not in the sitemap'),
            'noarchive'          => tamrank__('csv_field_noarchive', 'No archive'),
            'nosnippet'          => tamrank__('csv_field_nosnippet', 'No snippet'),
            'noimageindex'       => tamrank__('csv_field_noimageindex', 'No image index'),
            'notranslate'        => tamrank__('csv_field_notranslate', 'No translation'),
            'max_snippet'        => tamrank__('csv_field_max_snippet', 'Max snippet'),
            'max_image_preview'  => tamrank__('csv_field_max_image_preview', 'Max image preview'),
            'max_video_preview'  => tamrank__('csv_field_max_video_preview', 'Max video preview'),
        );
    }

    /**
     * Column aliases: header names other SEO plugins use for the same thing.
     *
     * Every one of the four competitors reads only its own export back. Mapping
     * the unambiguous foreign names means a Rank Math or Yoast export can be
     * dropped in as-is — and because the plan names every mapping it made, the
     * user sees the interpretation before anything is written.
     *
     * @return array<string,string> foreign header (normalised) => our column
     */
    public static function aliases()
    {
        return array(
            // Generic
            'seo_title'                    => 'meta_title',
            'seo_description'              => 'meta_description',
            'meta_desc'                    => 'meta_description',
            'description'                  => 'meta_description',
            'keyword'                      => 'focus_keyword',
            'focus_keyphrase'              => 'focus_keyword',
            'canonical'                    => 'canonical_url',
            // Rank Math
            'rank_math_title'              => 'meta_title',
            'rank_math_description'        => 'meta_description',
            'rank_math_focus_keyword'      => 'focus_keyword',
            'rank_math_canonical_url'      => 'canonical_url',
            'rank_math_facebook_title'     => 'social_title',
            'rank_math_facebook_description' => 'social_description',
            'rank_math_facebook_image'     => 'social_image',
            // Yoast SEO
            '_yoast_wpseo_title'           => 'meta_title',
            '_yoast_wpseo_metadesc'        => 'meta_description',
            '_yoast_wpseo_focuskw'         => 'focus_keyword',
            '_yoast_wpseo_canonical'       => 'canonical_url',
            '_yoast_wpseo_opengraph_title' => 'social_title',
            '_yoast_wpseo_opengraph_description' => 'social_description',
            '_yoast_wpseo_opengraph_image' => 'social_image',
            // SEOPress
            '_seopress_titles_title'       => 'meta_title',
            '_seopress_titles_desc'        => 'meta_description',
            '_seopress_analysis_target_kw' => 'focus_keyword',
            '_seopress_robots_canonical'   => 'canonical_url',
            '_seopress_social_fb_title'    => 'social_title',
            '_seopress_social_fb_desc'     => 'social_description',
            '_seopress_social_fb_img'      => 'social_image',
            // AIOSEO
            'aioseo_title'                 => 'meta_title',
            'aioseo_description'           => 'meta_description',
            'og_title'                     => 'social_title',
            'og_description'               => 'social_description',
            'og_image'                     => 'social_image',
        );
    }

    /**
     * The literal cell values that mean "make this field empty".
     *
     * An empty cell means "leave alone" (§2.C rule 6), so clearing a field needs
     * a word. All four UI languages are accepted regardless of the current
     * setting: a CSV travels between installs, and a file written on a Dutch
     * site has to keep working on a French one.
     *
     * @return string[] lowercase
     */
    public static function empty_sentinels()
    {
        return array('[empty]', '[leeg]', '[leer]', '[vide]');
    }

    /**
     * The sentinel to show in this install's UI and template.
     *
     * @return string
     */
    public static function empty_sentinel()
    {
        $map = array('nl' => '[leeg]', 'de' => '[leer]', 'fr' => '[vide]');
        $lang = function_exists('tamrank_get_language') ? tamrank_get_language() : 'en';
        return isset($map[$lang]) ? $map[$lang] : '[empty]';
    }

    /**
     * The separator inside the secondary_keywords cell.
     *
     * A pipe, not a comma: a comma inside a cell is legal but forces quoting,
     * and a semicolon collides with the delimiter a Dutch or German Excel uses.
     *
     * @var string
     */
    const LIST_SEPARATOR = '|';
}

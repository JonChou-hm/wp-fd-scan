<?php

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_MCP_Tools
{
    private static $instance = null;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Tool names that modify site content, media, SEO metadata, or settings.
     *
     * @return array
     */
    public function get_write_tools()
    {
        return array(
            'create_post',
            'update_post',
            'delete_post',
            'create_taxonomy_term',
            'sideload_media_from_url',
            'set_featured_image',
            'update_media_alt',
            'bulk_optimize_image_alt',
            'import_stock_image',
            'update_post_seo',
            'bulk_update_post_seo',
            'update_seo_settings',
            'save_post_schema',
            'insert_internal_link',
            'ping_search_engines',
            'submit_indexnow',
            'save_redirect',
            'delete_redirect',
            'clear_404_logs',
            'manage_rank_keyword',
        );
    }

    /**
     * Get definitions of all available MCP tools.
     */
    public function get_tools_definitions()
    {
        $seo_props = array(
            'title'              => array('type' => 'string', 'description' => 'Custom SEO meta title (ideal 30-60 chars).'),
            'desc'               => array('type' => 'string', 'description' => 'Custom SEO meta description (ideal 120-160 chars).'),
            'focus_kw'           => array('type' => 'string', 'description' => 'Primary focus keyword.'),
            'secondary_keywords' => array('type' => 'string', 'description' => 'Comma-separated secondary/LSI keywords.'),
            'canonical'          => array('type' => 'string', 'description' => 'Canonical URL override.'),
            'noindex'            => array('type' => 'boolean', 'description' => 'Set true to add noindex directive.'),
            'nofollow'           => array('type' => 'boolean', 'description' => 'Set true to add nofollow directive.'),
            'og_title'           => array('type' => 'string', 'description' => 'Open Graph / social title override.'),
            'og_desc'            => array('type' => 'string', 'description' => 'Open Graph / social description override.'),
            'schema_type'        => array('type' => 'string', 'description' => 'Schema type override (e.g. Article, BlogPosting, NewsArticle, HowTo, Product, FAQPage).'),
            'breadcrumb_title'   => array('type' => 'string', 'description' => 'Breadcrumb label override.'),
        );

        return array(
            // ── Site & System ────────────────────────────────────────────────
            array(
                'name'        => 'get_site_info',
                'description' => 'Retrieve WordPress site overview, active theme, public post types, user capabilities, and DominoPost SEO/GSC/GA status.',
                'category'    => 'Site & System',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array('type' => 'object', 'properties' => new \stdClass()),
            ),

            // ── Content Management ───────────────────────────────────────────
            array(
                'name'        => 'list_posts',
                'description' => 'Search, list, and filter posts, pages, or custom post types along with focus keywords and SEO scores.',
                'category'    => 'Content Management',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_type'        => array('type' => 'string', 'description' => 'Post type (e.g. "post", "page", "any"). Defaults to "post".', 'default' => 'post'),
                        'post_status'      => array('type' => 'string', 'description' => 'Post status ("publish", "draft", "pending", "future", "any"). Defaults to "any".', 'default' => 'any'),
                        'search'           => array('type' => 'string', 'description' => 'Search term matching title and content.'),
                        'category_name'    => array('type' => 'string', 'description' => 'Category slug to filter by.'),
                        'tag'              => array('type' => 'string', 'description' => 'Tag slug to filter by.'),
                        'author'           => array('type' => 'integer', 'description' => 'Filter by author user ID.'),
                        'orderby'          => array('type' => 'string', 'description' => 'Sort field ("date", "modified", "title"). Defaults to "date".', 'default' => 'date'),
                        'order'            => array('type' => 'string', 'description' => 'Sort order ("DESC" or "ASC"). Defaults to "DESC".', 'default' => 'DESC'),
                        'missing_focus_kw' => array('type' => 'boolean', 'description' => 'If true, only return posts missing a DominoPost focus keyword.'),
                        'limit'            => array('type' => 'integer', 'description' => 'Maximum posts to return (1-100). Defaults to 10.', 'default' => 10),
                        'offset'           => array('type' => 'integer', 'description' => 'Pagination offset. Defaults to 0.', 'default' => 0),
                    ),
                ),
            ),
            array(
                'name'        => 'get_post',
                'description' => 'Retrieve full content, title, slug, excerpt, categories, tags, headings outline, featured image, word count, and DominoPost SEO metadata for a post.',
                'category'    => 'Content Management',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'id'   => array('type' => 'integer', 'description' => 'WordPress Post ID.'),
                        'slug' => array('type' => 'string', 'description' => 'Post slug if ID is unknown.'),
                    ),
                ),
            ),
            array(
                'name'        => 'create_post',
                'description' => 'Create or schedule a WordPress post or page with title, HTML content, slug, excerpt, taxonomies, featured image, and full DominoPost SEO metadata.',
                'category'    => 'Content Management',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('title', 'content'),
                    'properties' => array(
                        'title'             => array('type' => 'string', 'description' => 'Title of the post or page.'),
                        'content'           => array('type' => 'string', 'description' => 'HTML body content.'),
                        'post_type'         => array('type' => 'string', 'description' => 'Post type ("post", "page", or custom type). Defaults to "post".', 'default' => 'post'),
                        'post_status'       => array('type' => 'string', 'description' => '"draft", "publish", "pending", "future", or "private". Defaults to "draft".', 'default' => 'draft'),
                        'slug'              => array('type' => 'string', 'description' => 'Custom URL slug.'),
                        'post_date'         => array('type' => 'string', 'description' => 'Optional publish/schedule date in Y-m-d H:i:s format.'),
                        'excerpt'           => array('type' => 'string', 'description' => 'Custom post excerpt.'),
                        'featured_image_id' => array('type' => 'integer', 'description' => 'Optional Media Library attachment ID to set as Featured Image.'),
                        'categories'        => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Category names, slugs, or numeric IDs.'),
                        'tags'              => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Array of tag names.'),
                        'seo'               => array('type' => 'object', 'description' => 'DominoPost SEO metadata fields.', 'properties' => $seo_props),
                    ),
                ),
            ),
            array(
                'name'        => 'update_post',
                'description' => 'Update an existing post or page (title, full/append/prepend content, status, slug, categories, tags, featured image, and DominoPost SEO metadata).',
                'category'    => 'Content Management',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('id'),
                    'properties' => array(
                        'id'                => array('type' => 'integer', 'description' => 'Post ID to update.'),
                        'title'             => array('type' => 'string', 'description' => 'New post title.'),
                        'content'           => array('type' => 'string', 'description' => 'New full body HTML content.'),
                        'append_content'    => array('type' => 'string', 'description' => 'HTML content appended to the end of existing content.'),
                        'prepend_content'   => array('type' => 'string', 'description' => 'HTML content prepended before existing content.'),
                        'post_status'       => array('type' => 'string', 'description' => 'New status ("publish", "draft", "pending", "future", "trash").'),
                        'slug'              => array('type' => 'string', 'description' => 'Updated URL slug.'),
                        'post_date'         => array('type' => 'string', 'description' => 'Updated publish/schedule datetime (Y-m-d H:i:s).'),
                        'excerpt'           => array('type' => 'string', 'description' => 'New post excerpt.'),
                        'featured_image_id' => array('type' => 'integer', 'description' => 'Media Library attachment ID to set as Featured Image (0 to remove).'),
                        'categories'        => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Replace categories with these names, slugs, or IDs.'),
                        'tags'              => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Replace tags with these names.'),
                        'seo'               => array('type' => 'object', 'description' => 'Partial or full DominoPost SEO metadata fields.', 'properties' => $seo_props),
                    ),
                ),
            ),
            array(
                'name'        => 'delete_post',
                'description' => 'Move a post or page to trash, or permanently delete it.',
                'category'    => 'Content Management',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => true),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('id'),
                    'properties' => array(
                        'id'           => array('type' => 'integer', 'description' => 'Post ID to delete.'),
                        'force_delete' => array('type' => 'boolean', 'description' => 'Bypass trash and permanently delete. Defaults to false.', 'default' => false),
                    ),
                ),
            ),
            array(
                'name'        => 'list_post_revisions',
                'description' => 'Inspect saved revision history for a specific WordPress post or page.',
                'category'    => 'Content Management',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('post_id'),
                    'properties' => array(
                        'post_id' => array('type' => 'integer', 'description' => 'Parent post ID.'),
                        'limit'   => array('type' => 'integer', 'description' => 'Maximum revisions to return (1-25). Defaults to 10.', 'default' => 10),
                    ),
                ),
            ),

            // ── Taxonomies ───────────────────────────────────────────────────
            array(
                'name'        => 'list_taxonomies',
                'description' => 'List categories, tags, custom taxonomy terms, or pass taxonomy="all" to discover registered public taxonomies.',
                'category'    => 'Taxonomies',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'taxonomy'   => array('type' => 'string', 'description' => 'Taxonomy name ("category", "post_tag", "all", or custom taxonomy). Defaults to "category".', 'default' => 'category'),
                        'hide_empty' => array('type' => 'boolean', 'description' => 'Hide terms with 0 posts. Defaults to false.', 'default' => false),
                        'search'     => array('type' => 'string', 'description' => 'Filter terms by keyword.'),
                    ),
                ),
            ),
            array(
                'name'        => 'create_taxonomy_term',
                'description' => 'Create a new WordPress category, tag, or custom taxonomy term.',
                'category'    => 'Taxonomies',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('name'),
                    'properties' => array(
                        'name'        => array('type' => 'string', 'description' => 'Display name of the term.'),
                        'taxonomy'    => array('type' => 'string', 'description' => 'Taxonomy ("category", "post_tag", etc.). Defaults to "category".', 'default' => 'category'),
                        'slug'        => array('type' => 'string', 'description' => 'Optional custom slug.'),
                        'parent_id'   => array('type' => 'integer', 'description' => 'Optional parent term ID (for hierarchical taxonomies).'),
                        'description' => array('type' => 'string', 'description' => 'Optional term description.'),
                    ),
                ),
            ),

            // ── Media Library ────────────────────────────────────────────────
            array(
                'name'        => 'search_media',
                'description' => 'Search uploaded media attachments in the WordPress Media Library along with URLs, alt text, and MIME types.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'query'     => array('type' => 'string', 'description' => 'Keyword matching media title, caption, or filename.'),
                        'mime_type' => array('type' => 'string', 'description' => 'Optional MIME prefix filter (e.g. "image", "application/pdf").'),
                        'limit'     => array('type' => 'integer', 'description' => 'Maximum items to return (1-50). Defaults to 10.', 'default' => 10),
                    ),
                ),
            ),
            array(
                'name'        => 'sideload_media_from_url',
                'description' => 'Download a remote image URL into the WordPress Media Library, set alt text/title, and optionally attach it as a post Featured Image.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('url'),
                    'properties' => array(
                        'url'             => array('type' => 'string', 'description' => 'HTTP/HTTPS image URL to import.'),
                        'title'           => array('type' => 'string', 'description' => 'Attachment title / filename seed.'),
                        'alt_text'        => array('type' => 'string', 'description' => 'Image alt text for accessibility and SEO.'),
                        'caption'         => array('type' => 'string', 'description' => 'Optional attachment caption.'),
                        'post_id'         => array('type' => 'integer', 'description' => 'Optional post ID to attach the media item to.'),
                        'set_as_featured' => array('type' => 'boolean', 'description' => 'When true and post_id > 0, sets this image as the post Featured Image.', 'default' => false),
                    ),
                ),
            ),
            array(
                'name'        => 'set_featured_image',
                'description' => 'Assign an existing Media Library attachment as the Featured Image of a post, or remove it.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('post_id', 'attachment_id'),
                    'properties' => array(
                        'post_id'       => array('type' => 'integer', 'description' => 'Target post ID.'),
                        'attachment_id' => array('type' => 'integer', 'description' => 'Media Library attachment ID (pass 0 to remove).'),
                    ),
                ),
            ),
            array(
                'name'        => 'update_media_alt',
                'description' => 'Update alt text, title, or caption for an existing Media Library image.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('attachment_id'),
                    'properties' => array(
                        'attachment_id' => array('type' => 'integer', 'description' => 'Attachment post ID.'),
                        'alt_text'      => array('type' => 'string', 'description' => 'Updated image alt attribute.'),
                        'title'         => array('type' => 'string', 'description' => 'Updated media title.'),
                        'caption'       => array('type' => 'string', 'description' => 'Updated media caption.'),
                    ),
                ),
            ),
            array(
                'name'        => 'list_images_missing_alt',
                'description' => 'Audit the WordPress Media Library for image attachments missing alt text, including suggested cleaned-filename alt text and overall Image SEO stats.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'limit'         => array('type' => 'integer', 'description' => 'Maximum unoptimized images to return (1-100). Defaults to 25.', 'default' => 25),
                        'include_total' => array('type' => 'boolean', 'description' => 'Include total & unoptimized Media Library image counts. Defaults to true.', 'default' => true),
                    ),
                ),
            ),
            array(
                'name'        => 'bulk_optimize_image_alt',
                'description' => 'Run DominoPost Image SEO (Autobute) in batches to automatically generate clean alt text, titles, and captions from filenames for images missing alt text.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'limit'     => array('type' => 'integer', 'description' => 'Number of images to optimize in this batch (1-50). Defaults to 20.', 'default' => 20),
                        'test_mode' => array('type' => 'boolean', 'description' => 'When true, optimizes only 1 image as a preview.', 'default' => false),
                    ),
                ),
            ),
            array(
                'name'        => 'search_stock_images',
                'description' => 'Search free high-resolution landscape stock photos on Unsplash using the site\'s configured Unsplash Access Key.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('query'),
                    'properties' => array(
                        'query'    => array('type' => 'string', 'description' => 'Descriptive search query (e.g. "podcast microphone studio").'),
                        'per_page' => array('type' => 'integer', 'description' => 'Number of photos to return (1-30). Defaults to 6.', 'default' => 6),
                    ),
                ),
            ),
            array(
                'name'        => 'import_stock_image',
                'description' => 'Import a selected Unsplash photo into the WordPress Media Library with SEO alt text, photographer attribution, Unsplash download tracking, and optional Featured Image assignment.',
                'category'    => 'Media Library',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('url'),
                    'properties' => array(
                        'url'               => array('type' => 'string', 'description' => 'Full Unsplash image URL returned by search_stock_images.'),
                        'title'             => array('type' => 'string', 'description' => 'Descriptive SEO title / filename seed.'),
                        'alt_text'          => array('type' => 'string', 'description' => 'SEO alt text describing the photo.'),
                        'caption'           => array('type' => 'string', 'description' => 'Optional caption (defaults to "Photo by <photographer> on Unsplash" when photographer is supplied).'),
                        'photographer'      => array('type' => 'string', 'description' => 'Unsplash photographer name for attribution.'),
                        'photographer_url'  => array('type' => 'string', 'description' => 'Unsplash photographer profile URL.'),
                        'download_location' => array('type' => 'string', 'description' => 'Unsplash download_location tracking URL from search_stock_images.'),
                        'post_id'           => array('type' => 'integer', 'description' => 'Optional post ID to attach the imported image to.'),
                        'set_as_featured'   => array('type' => 'boolean', 'description' => 'When true and post_id > 0, sets the imported image as the post Featured Image.', 'default' => false),
                    ),
                ),
            ),

            // ── DominoPost On-Page SEO Suite ─────────────────────────────────
            array(
                'name'        => 'analyze_post_seo',
                'description' => 'Compute a full DominoPost on-page SEO & readability audit for a post (score 0-100, keyword placement, density %, link counts, sentence/paragraph readability, and stale age).',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('post_id'),
                    'properties' => array(
                        'post_id'       => array('type' => 'integer', 'description' => 'Post ID to audit.'),
                        'focus_keyword' => array('type' => 'string', 'description' => 'Optional override focus keyword to evaluate before saving.'),
                    ),
                ),
            ),
            array(
                'name'        => 'update_post_seo',
                'description' => 'Update DominoPost SEO metadata fields (SEO title, meta description, focus keyword, secondary keywords, canonical, robots, social OG tags, schema type, score) on a post.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('post_id'),
                    'properties' => array_merge(
                        array('post_id' => array('type' => 'integer', 'description' => 'Target post ID.')),
                        $seo_props,
                        array('score' => array('type' => 'integer', 'description' => 'Optional cached SEO score (0-100).'))
                    ),
                ),
            ),
            array(
                'name'        => 'check_keyword_uniqueness',
                'description' => 'Check whether a focus keyword is already assigned to other posts on this WordPress site to avoid keyword cannibalization.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('keyword'),
                    'properties' => array(
                        'keyword'         => array('type' => 'string', 'description' => 'Focus keyword phrase to check.'),
                        'exclude_post_id' => array('type' => 'integer', 'description' => 'Optional post ID to exclude from collision matches.'),
                    ),
                ),
            ),
            array(
                'name'        => 'get_seo_audit',
                'description' => 'Run a site-wide DominoPost SEO Audit returning health summary stats (average score, missing focus keywords, missing meta descriptions, low scores, noindex) and filtered post lists.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'filter'      => array('type' => 'string', 'description' => 'Gap filter: "all", "missing_kw", "missing_desc", "missing_title", "low_score", "no_score", or "noindex". Defaults to "all".', 'default' => 'all'),
                        'post_type'   => array('type' => 'string', 'description' => 'Optional post type ("post", "page", or custom type). Empty audits all public DominoPost SEO post types.'),
                        'post_status' => array('type' => 'string', 'description' => 'Post status ("publish", "draft", "pending", "future", "any"). Defaults to "publish".', 'default' => 'publish'),
                        'search'      => array('type' => 'string', 'description' => 'Filter posts matching this title/content substring.'),
                        'score_below' => array('type' => 'integer', 'description' => 'Score threshold when filter="low_score". Defaults to 50.', 'default' => 50),
                        'page'        => array('type' => 'integer', 'description' => 'Page number (>=1). Defaults to 1.', 'default' => 1),
                        'per_page'    => array('type' => 'integer', 'description' => 'Items per page (1-100). Defaults to 25.', 'default' => 25),
                    ),
                ),
            ),
            array(
                'name'        => 'list_duplicate_keywords',
                'description' => 'Scan all site posts and pages at once to find every focus keyword assigned to 2 or more competing posts.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_type'      => array('type' => 'string', 'description' => 'Optional post type filter (e.g. "post", "page"). Defaults to all SEO post types.'),
                        'include_drafts' => array('type' => 'boolean', 'description' => 'Include draft/pending/scheduled posts alongside published posts. Defaults to true.', 'default' => true),
                        'limit'          => array('type' => 'integer', 'description' => 'Maximum duplicate keyword groups to return (1-100). Defaults to 50.', 'default' => 50),
                    ),
                ),
            ),
            array(
                'name'        => 'list_missing_featured_images',
                'description' => 'Find posts or pages that have no featured image set, including inline image counts so AI can assign or sideload visuals.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_type'   => array('type' => 'string', 'description' => 'Post type (e.g. "post", "page", or "any"). Defaults to "post".', 'default' => 'post'),
                        'post_status' => array('type' => 'string', 'description' => 'Post status ("publish", "draft", "any"). Defaults to "publish".', 'default' => 'publish'),
                        'limit'       => array('type' => 'integer', 'description' => 'Maximum items to return (1-100). Defaults to 25.', 'default' => 25),
                        'page'        => array('type' => 'integer', 'description' => 'Page number (>=1). Defaults to 1.', 'default' => 1),
                    ),
                ),
            ),
            array(
                'name'        => 'list_thin_content',
                'description' => 'Identify published posts or pages whose body word count falls below a threshold (shortest first) to prioritize content expansion.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_type'   => array('type' => 'string', 'description' => 'Post type (e.g. "post", "page", or "any"). Defaults to "post".', 'default' => 'post'),
                        'post_status' => array('type' => 'string', 'description' => 'Post status ("publish", "draft", "any"). Defaults to "publish".', 'default' => 'publish'),
                        'max_words'   => array('type' => 'integer', 'description' => 'Maximum word count to flag as thin content (50-3000). Defaults to 500.', 'default' => 500),
                        'limit'       => array('type' => 'integer', 'description' => 'Maximum thin posts to return (1-100). Defaults to 25.', 'default' => 25),
                    ),
                ),
            ),
            array(
                'name'        => 'list_stale_posts',
                'description' => 'Find published posts that have not been updated within a target age threshold (content decay candidates), sorted oldest-modified first with SEO score and priority.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'min_days_old' => array('type' => 'integer', 'description' => 'Minimum days since last modified (1-3650). Defaults to 180.', 'default' => 180),
                        'post_type'    => array('type' => 'string', 'description' => 'Post type to scan. Defaults to "post".', 'default' => 'post'),
                        'limit'        => array('type' => 'integer', 'description' => 'Maximum posts to return (1-100). Defaults to 25.', 'default' => 25),
                    ),
                ),
            ),
            array(
                'name'        => 'save_post_schema',
                'description' => 'Save, update, or clear DominoPost custom JSON-LD structured data and schema_type override for a specific post.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('post_id'),
                    'properties' => array(
                        'post_id'     => array('type' => 'integer', 'description' => 'Target post ID.'),
                        'schema_type' => array('type' => 'string', 'description' => 'Optional schema type override (e.g. Article, BlogPosting, NewsArticle, HowTo, Product, FAQPage).'),
                        'schema_json' => array('type' => 'object', 'description' => 'Valid JSON-LD schema object (with @context and/or @type) stored in _dominopost_seo_custom_schema.'),
                        'clear'       => array('type' => 'boolean', 'description' => 'Set true to remove the saved custom JSON-LD schema from this post.', 'default' => false),
                    ),
                ),
            ),
            array(
                'name'        => 'bulk_update_post_seo',
                'description' => 'Batch-update DominoPost SEO metadata (title, description, focus keyword, secondary keywords, canonical, noindex, schema_type) across up to 25 posts in one call.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('items'),
                    'properties' => array(
                        'items' => array(
                            'type'        => 'array',
                            'description' => 'Array of up to 25 post SEO update objects, each requiring post_id plus any SEO fields to update.',
                            'items'       => array(
                                'type'       => 'object',
                                'required'   => array('post_id'),
                                'properties' => array_merge(
                                    array('post_id' => array('type' => 'integer', 'description' => 'Target post ID.')),
                                    $seo_props
                                ),
                            ),
                        ),
                    ),
                ),
            ),
            array(
                'name'        => 'get_seo_settings',
                'description' => 'Read DominoPost SEO Suite global configuration, enabled modules (Schema, Sitemap, Redirects, Image SEO, Rank Tracker), title/social defaults, and Local SEO fields.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array('type' => 'object', 'properties' => new \stdClass()),
            ),
            array(
                'name'        => 'update_seo_settings',
                'description' => 'Update DominoPost SEO Suite global settings, module toggles (schema, sitemap, redirects, image_seo, local_seo, rank_tracker), Knowledge Graph, and Local SEO fields.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('settings'),
                    'properties' => array(
                        'settings' => array(
                            'type'        => 'object',
                            'description' => 'Key-value map of DominoPost SEO settings or nested "modules" toggles to update.',
                        ),
                    ),
                ),
            ),
            array(
                'name'        => 'list_woocommerce_seo_gaps',
                'description' => 'Audit published WooCommerce products for missing focus keywords, meta descriptions, featured images, and low SEO scores.',
                'category'    => 'DominoPost SEO Suite',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'filter' => array('type' => 'string', 'description' => 'Gap filter: "all", "missing_kw", "missing_desc", "missing_image", or "low_score". Defaults to "all".', 'default' => 'all'),
                        'limit'  => array('type' => 'integer', 'description' => 'Maximum products to return (1-100). Defaults to 25.', 'default' => 25),
                    ),
                ),
            ),

            // ── DominoPost Link Building ─────────────────────────────────────
            array(
                'name'        => 'list_orphan_posts',
                'description' => 'Scan published posts using DominoPost Link Analytics to find orphan posts with zero inbound internal links plus site-wide link averages.',
                'category'    => 'DominoPost Link Building',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'limit' => array('type' => 'integer', 'description' => 'Maximum orphan posts to return (1-100). Defaults to 25.', 'default' => 25),
                    ),
                ),
            ),
            array(
                'name'        => 'scan_internal_links',
                'description' => 'Analyze site-wide internal links and, when post_id is provided, return contextual bidirectional inbound/outbound internal link and anchor-text suggestions.',
                'category'    => 'DominoPost Link Building',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_id' => array('type' => 'integer', 'description' => 'Post ID to analyze for bidirectional internal linking opportunities.'),
                    ),
                ),
            ),
            array(
                'name'        => 'find_broken_internal_links',
                'description' => 'Scan published posts for internal links pointing to URLs on this site that do not resolve to an existing published post or page.',
                'category'    => 'DominoPost Link Building',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_type' => array('type' => 'string', 'description' => 'Post type to scan. Defaults to "post".', 'default' => 'post'),
                        'limit'     => array('type' => 'integer', 'description' => 'Maximum broken link entries to return (1-100). Defaults to 50.', 'default' => 50),
                    ),
                ),
            ),
            array(
                'name'        => 'insert_internal_link',
                'description' => 'Safely insert an internal link into a post by wrapping the first matching unlinked occurrence of anchor_text in body paragraphs with an <a> link to target_post_id or target_url.',
                'category'    => 'DominoPost Link Building',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('source_post_id', 'anchor_text'),
                    'properties' => array(
                        'source_post_id' => array('type' => 'integer', 'description' => 'Post ID whose content will receive the new internal link.'),
                        'target_post_id' => array('type' => 'integer', 'description' => 'Target post ID to link to (resolved via permalink).'),
                        'target_url'     => array('type' => 'string', 'description' => 'Optional explicit target URL (overrides target_post_id permalink if supplied).'),
                        'anchor_text'    => array('type' => 'string', 'description' => 'Exact phrase in the source post body to convert into a hyperlink.'),
                    ),
                ),
            ),

            // ── DominoPost Sitemaps, Search & Indexing ───────────────────────
            array(
                'name'        => 'get_sitemap_info',
                'description' => 'Inspect DominoPost XML Sitemap engine status, public sitemap URL, total URLs indexed, collections, and external sitemap detection.',
                'category'    => 'DominoPost SEO & Sitemaps',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array('type' => 'object', 'properties' => new \stdClass()),
            ),
            array(
                'name'        => 'ping_search_engines',
                'description' => 'Trigger an immediate search engine ping notification with your DominoPost XML sitemap URL.',
                'category'    => 'DominoPost SEO & Sitemaps',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array('type' => 'object', 'properties' => new \stdClass()),
            ),
            array(
                'name'        => 'submit_indexnow',
                'description' => 'Submit one or more live URLs (or a post_id) immediately to Bing, Yandex, and Naver via DominoPost IndexNow.',
                'category'    => 'DominoPost SEO & Sitemaps',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'urls'    => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Full URLs to submit to IndexNow.'),
                        'post_id' => array('type' => 'integer', 'description' => 'Optional post ID whose permalink should be submitted.'),
                    ),
                ),
            ),
            array(
                'name'        => 'get_webmaster_status',
                'description' => 'Check active search engine verification meta tags (Google, Bing, Pinterest, Yandex, Baidu) configured in DominoPost.',
                'category'    => 'DominoPost SEO & Sitemaps',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array('type' => 'object', 'properties' => new \stdClass()),
            ),

            // ── Redirects & 404 Monitor ──────────────────────────────────────
            array(
                'name'        => 'list_redirects',
                'description' => 'List and search URL redirect rules configured in DominoPost SEO Redirects.',
                'category'    => 'DominoPost Redirects & 404',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'search'   => array('type' => 'string', 'description' => 'Filter rules by source or target substring.'),
                        'page'     => array('type' => 'integer', 'description' => 'Page number (1+). Defaults to 1.', 'default' => 1),
                        'per_page' => array('type' => 'integer', 'description' => 'Items per page (5-100). Defaults to 20.', 'default' => 20),
                    ),
                ),
            ),
            array(
                'name'        => 'save_redirect',
                'description' => 'Create or update a redirect rule (301, 302, 307, 308, 410, 451; exact path or regex) in DominoPost SEO Redirects.',
                'category'    => 'DominoPost Redirects & 404',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('source'),
                    'properties' => array(
                        'id'          => array('type' => 'integer', 'description' => 'Existing rule ID to update (omit to create new).'),
                        'source'      => array('type' => 'string', 'description' => 'Source path or regex pattern (e.g. "/old-slug").'),
                        'target'      => array('type' => 'string', 'description' => 'Target path or full URL (optional for 410/451).'),
                        'status_code' => array('type' => 'integer', 'description' => 'HTTP redirect/status code (301, 302, 307, 308, 410, 451). Defaults to 301.', 'default' => 301),
                        'match_type'  => array('type' => 'string', 'description' => '"exact" or "regex". Defaults to "exact".', 'default' => 'exact'),
                        'enabled'     => array('type' => 'boolean', 'description' => 'Whether the rule is active. Defaults to true.', 'default' => true),
                    ),
                ),
            ),
            array(
                'name'        => 'list_404_logs',
                'description' => 'Retrieve logged 404 URLs sorted by hit count and last seen time so broken links can be redirected.',
                'category'    => 'DominoPost Redirects & 404',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'page'     => array('type' => 'integer', 'description' => 'Page number (1+). Defaults to 1.', 'default' => 1),
                        'per_page' => array('type' => 'integer', 'description' => 'Rows per page (5-100). Defaults to 20.', 'default' => 20),
                    ),
                ),
            ),
            array(
                'name'        => 'delete_redirect',
                'description' => 'Delete one or more DominoPost URL redirect rules by ID.',
                'category'    => 'DominoPost Redirects & 404',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => true),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'id'  => array('type' => 'integer', 'description' => 'Single redirect rule ID to delete.'),
                        'ids' => array('type' => 'array', 'description' => 'List of redirect rule IDs to delete.', 'items' => array('type' => 'integer')),
                    ),
                ),
            ),
            array(
                'name'        => 'clear_404_logs',
                'description' => 'Delete a specific 404 log entry by ID or clear all logged 404 errors when clear_all is true.',
                'category'    => 'DominoPost Redirects & 404',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => true),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'id'        => array('type' => 'integer', 'description' => 'Single 404 log row ID to remove.'),
                        'clear_all' => array('type' => 'boolean', 'description' => 'Set true to clear all 404 log entries.', 'default' => false),
                    ),
                ),
            ),
            array(
                'name'        => 'auto_match_404_redirects',
                'description' => 'Match logged 404 URLs (or provided broken paths) against live posts, pages, and products using DominoPost fuzzy slug similarity to recommend 301 redirect targets.',
                'category'    => 'DominoPost Redirects & 404',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'threshold' => array('type' => 'integer', 'description' => 'Minimum slug similarity score (50-100). Defaults to 70.', 'default' => 70),
                        'limit'     => array('type' => 'integer', 'description' => 'Maximum 404 entries to analyze (1-50). Defaults to 20.', 'default' => 20),
                        'urls'      => array('type' => 'array', 'description' => 'Optional explicit list of broken paths/URLs to match instead of querying the 404 log table.', 'items' => array('type' => 'string')),
                    ),
                ),
            ),

            // ── Growth Insights, SEO Analytics (GSC), GA4 & Rank Tracker ─────
            array(
                'name'        => 'get_seo_analytics',
                'description' => 'Query live Google Search Console performance data from DominoPost SEO Analytics (clicks, impressions, CTR, position) by keyword, page, country, or device, with smart opportunity filters (striking positions 8-20, low_ctr, zero_click, high_imp, top).',
                'category'    => 'DominoPost Growth & Analytics',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'range'        => array('type' => 'string', 'description' => 'Date range preset ("7d", "28d", "30d", "90d"). Defaults to "28d".', 'default' => '28d'),
                        'start_date'   => array('type' => 'string', 'description' => 'Optional explicit start date (Y-m-d).'),
                        'end_date'     => array('type' => 'string', 'description' => 'Optional explicit end date (Y-m-d).'),
                        'dimensions'   => array('type' => 'string', 'description' => 'Breakdown dimension: "query", "page", "country", or "device". Defaults to "query".', 'default' => 'query'),
                        'smart_filter' => array('type' => 'string', 'description' => 'Opportunity filter: "top" (pos<=10), "high_imp" (>=300 impr), "striking" (pos 8-20), "zero_click" (0 clicks & >=50 impr), or "low_ctr" (pos<=10 & CTR<2.5%).'),
                        'search'       => array('type' => 'string', 'description' => 'Filter rows containing this substring.'),
                        'page_filter'  => array('type' => 'string', 'description' => 'Exact page URL to inspect queries for.'),
                        'device'       => array('type' => 'string', 'description' => 'Filter by device: "DESKTOP", "MOBILE", or "TABLET".'),
                        'country'      => array('type' => 'string', 'description' => 'Filter by 3-letter ISO country code (e.g. "usa", "gbr").'),
                        'limit'        => array('type' => 'integer', 'description' => 'Maximum rows to return (1-250). Defaults to 50.', 'default' => 50),
                    ),
                ),
            ),
            array(
                'name'        => 'compare_seo_analytics',
                'description' => 'Compare current vs previous Google Search Console periods in DominoPost SEO Analytics to identify biggest click gainers, traffic drops, and ranking changes.',
                'category'    => 'DominoPost Growth & Analytics',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'days'                => array('type' => 'integer', 'description' => 'Number of days per period when custom dates are omitted (7, 28, 30, 90). Defaults to 30.', 'default' => 30),
                        'dimensions'          => array('type' => 'string', 'description' => 'Comparison dimension: "query", "page", "country", or "device". Defaults to "query".', 'default' => 'query'),
                        'start_date'          => array('type' => 'string', 'description' => 'Optional current period start (Y-m-d).'),
                        'end_date'            => array('type' => 'string', 'description' => 'Optional current period end (Y-m-d).'),
                        'previous_start_date' => array('type' => 'string', 'description' => 'Optional previous period start (Y-m-d).'),
                        'previous_end_date'   => array('type' => 'string', 'description' => 'Optional previous period end (Y-m-d).'),
                        'limit'               => array('type' => 'integer', 'description' => 'Maximum comparison items returned (1-200). Defaults to 50.', 'default' => 50),
                    ),
                ),
            ),
            array(
                'name'        => 'get_merged_seo_analytics',
                'description' => 'Retrieve DominoPost combined Google Search Console + Google Analytics 4 metrics per page (clicks, impressions, CTR, position, active users, engagement time, conversions, bounce rate, sessions).',
                'category'    => 'DominoPost Growth & Analytics',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'range'      => array('type' => 'string', 'description' => 'Date range preset ("7d", "30d", "90d"). Defaults to "30d".', 'default' => '30d'),
                        'start_date' => array('type' => 'string', 'description' => 'Optional start date (Y-m-d).'),
                        'end_date'   => array('type' => 'string', 'description' => 'Optional end date (Y-m-d).'),
                        'limit'      => array('type' => 'integer', 'description' => 'Maximum pages to return (1-100). Defaults to 40.', 'default' => 40),
                    ),
                ),
            ),
            array(
                'name'        => 'get_google_analytics',
                'description' => 'Fetch Google Analytics 4 (GA4) reports from DominoPost Google Analytics: overview totals/daily sessions/countries/devices, top_content, content_performance, traffic_sources, compare, events, landing_pages, or ecommerce.',
                'category'    => 'DominoPost Growth & Analytics',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'report'     => array('type' => 'string', 'description' => 'Report: "overview", "top_content", "content_performance", "traffic_sources", "compare", "events", "landing_pages", or "ecommerce". Defaults to "overview".', 'default' => 'overview'),
                        'range'      => array('type' => 'string', 'description' => 'Range: "today", "yesterday", "7d", "28d", "30d", "90d", "thisMonth", "lastMonth". Defaults to "30d".', 'default' => '30d'),
                        'start_date' => array('type' => 'string', 'description' => 'Optional custom start date (Y-m-d).'),
                        'end_date'   => array('type' => 'string', 'description' => 'Optional custom end date (Y-m-d).'),
                        'limit'      => array('type' => 'integer', 'description' => 'Row limit for list reports. Defaults to 25.', 'default' => 25),
                    ),
                ),
            ),
            array(
                'name'        => 'get_ga_realtime',
                'description' => 'Fetch live active users right now, top active pages, and per-minute activity from DominoPost Google Analytics 4 Realtime.',
                'category'    => 'DominoPost Growth & Analytics',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array('type' => 'object', 'properties' => new \stdClass()),
            ),
            array(
                'name'        => 'get_growth_insights',
                'description' => 'Run DominoPost Growth Insights reports (rankings, cannibalization, publish_times, audience, site_search, publishing) from connected GSC/GA4.',
                'category'    => 'DominoPost Growth & Analytics',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('report'),
                    'properties' => array(
                        'report' => array('type' => 'string', 'description' => 'One of: "rankings", "cannibalization", "publish_times", "audience", "site_search", "publishing".'),
                        'days'   => array('type' => 'integer', 'description' => 'Reporting window (7, 28, or 90). Defaults to 28.', 'default' => 28),
                    ),
                ),
            ),
            array(
                'name'        => 'research_keywords',
                'description' => 'Expand a seed keyword using DominoPost Google Autocomplete Keyword Research with search intent classification and existing site content coverage.',
                'category'    => 'DominoPost Growth & Analytics',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('keyword'),
                    'properties' => array(
                        'keyword' => array('type' => 'string', 'description' => 'Seed keyword phrase.'),
                        'modes'   => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Expansion modes: "suggest", "questions", "alphabet", "modifiers". Defaults to ["suggest","questions"].'),
                        'lang'    => array('type' => 'string', 'description' => 'Two-letter language code (e.g. "en"). Defaults to "en".', 'default' => 'en'),
                        'country' => array('type' => 'string', 'description' => 'Optional two-letter country code (e.g. "us", "gb").'),
                    ),
                ),
            ),
            array(
                'name'        => 'list_rank_keywords',
                'description' => 'List keywords tracked in DominoPost Rank Tracker along with current positions, changes, clicks, impressions, and summary metrics.',
                'category'    => 'DominoPost Rank Tracker',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'properties' => array(
                        'post_id' => array('type' => 'integer', 'description' => 'Optional filter to keywords attached to a specific post ID.'),
                        'search'  => array('type' => 'string', 'description' => 'Optional keyword search filter.'),
                    ),
                ),
            ),
            array(
                'name'        => 'manage_rank_keyword',
                'description' => 'Add or remove a keyword in DominoPost Rank Tracker.',
                'category'    => 'DominoPost Rank Tracker',
                'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('action', 'keyword'),
                    'properties' => array(
                        'action'     => array('type' => 'string', 'description' => '"add" or "delete".'),
                        'keyword'    => array('type' => 'string', 'description' => 'Keyword string (or numeric row ID when deleting).'),
                        'post_id'    => array('type' => 'integer', 'description' => 'Optional linked post ID when adding.'),
                        'target_url' => array('type' => 'string', 'description' => 'Optional target URL when adding.'),
                    ),
                ),
            ),

            // ── Content Formatting Utilities ─────────────────────────────────
            array(
                'name'        => 'format_faq_schema',
                'description' => 'Generate clean DominoPost FAQ accordion HTML and valid JSON-LD FAQPage schema markup from questions and answers.',
                'category'    => 'DominoPost Content & AI',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('faqs'),
                    'properties' => array(
                        'faqs'  => array(
                            'type'        => 'array',
                            'description' => 'Array of FAQ items with "question" and "answer".',
                            'items'       => array(
                                'type'       => 'object',
                                'required'   => array('question', 'answer'),
                                'properties' => array(
                                    'question' => array('type' => 'string'),
                                    'answer'   => array('type' => 'string'),
                                ),
                            ),
                        ),
                        'title' => array('type' => 'string', 'description' => 'Section heading. Defaults to "Frequently Asked Questions".', 'default' => 'Frequently Asked Questions'),
                    ),
                ),
            ),
            array(
                'name'        => 'generate_toc_block',
                'description' => 'Parse HTML H2/H3 headings from content and generate a styled DominoPost Table of Contents block.',
                'category'    => 'DominoPost Content & AI',
                'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false),
                'inputSchema' => array(
                    'type'       => 'object',
                    'required'   => array('content'),
                    'properties' => array(
                        'content' => array('type' => 'string', 'description' => 'HTML content containing H2/H3 headings.'),
                        'title'   => array('type' => 'string', 'description' => 'Heading title. Defaults to "Table of Contents".', 'default' => 'Table of Contents'),
                    ),
                ),
            ),
        );
    }

    /**
     * Dispatch and execute a tool call.
     */
    public function execute_tool($name, $arguments, $user, $permissions)
    {
        if (in_array($name, $this->get_write_tools(), true) && $permissions === 'read_only') {
            throw new \Exception("Permission Denied: This token only has read_only access. The tool '{$name}' requires write permissions.");
        }

        $arguments = is_array($arguments) ? $arguments : array();

        switch ($name) {
            case 'get_site_info':
                return $this->tool_get_site_info($user);
            case 'list_posts':
                return $this->tool_list_posts($arguments);
            case 'get_post':
                return $this->tool_get_post($arguments);
            case 'create_post':
                return $this->tool_create_post($arguments, $user);
            case 'update_post':
                return $this->tool_update_post($arguments);
            case 'delete_post':
                return $this->tool_delete_post($arguments);
            case 'list_post_revisions':
                return $this->tool_list_post_revisions($arguments);
            case 'list_taxonomies':
                return $this->tool_list_taxonomies($arguments);
            case 'create_taxonomy_term':
                return $this->tool_create_taxonomy_term($arguments);
            case 'search_media':
                return $this->tool_search_media($arguments);
            case 'sideload_media_from_url':
                return $this->tool_sideload_media_from_url($arguments);
            case 'set_featured_image':
                return $this->tool_set_featured_image($arguments);
            case 'update_media_alt':
                return $this->tool_update_media_alt($arguments);
            case 'list_images_missing_alt':
                return $this->tool_list_images_missing_alt($arguments);
            case 'bulk_optimize_image_alt':
                return $this->tool_bulk_optimize_image_alt($arguments);
            case 'search_stock_images':
                return $this->tool_search_stock_images($arguments);
            case 'import_stock_image':
                return $this->tool_import_stock_image($arguments);
            case 'analyze_post_seo':
                return $this->tool_analyze_post_seo($arguments);
            case 'update_post_seo':
                return $this->tool_update_post_seo($arguments);
            case 'check_keyword_uniqueness':
                return $this->tool_check_keyword_uniqueness($arguments);
            case 'get_seo_audit':
                return $this->tool_get_seo_audit($arguments);
            case 'list_duplicate_keywords':
                return $this->tool_list_duplicate_keywords($arguments);
            case 'list_missing_featured_images':
                return $this->tool_list_missing_featured_images($arguments);
            case 'list_thin_content':
                return $this->tool_list_thin_content($arguments);
            case 'list_stale_posts':
                return $this->tool_list_stale_posts($arguments);
            case 'save_post_schema':
                return $this->tool_save_post_schema($arguments);
            case 'bulk_update_post_seo':
                return $this->tool_bulk_update_post_seo($arguments);
            case 'get_seo_settings':
                return $this->tool_get_seo_settings();
            case 'update_seo_settings':
                return $this->tool_update_seo_settings($arguments);
            case 'list_woocommerce_seo_gaps':
                return $this->tool_list_woocommerce_seo_gaps($arguments);
            case 'list_orphan_posts':
                return $this->tool_list_orphan_posts($arguments);
            case 'scan_internal_links':
                return $this->tool_scan_internal_links($arguments);
            case 'find_broken_internal_links':
                return $this->tool_find_broken_internal_links($arguments);
            case 'insert_internal_link':
                return $this->tool_insert_internal_link($arguments);
            case 'get_sitemap_info':
                return $this->tool_get_sitemap_info();
            case 'ping_search_engines':
                return $this->tool_ping_search_engines();
            case 'submit_indexnow':
                return $this->tool_submit_indexnow($arguments);
            case 'get_webmaster_status':
                return $this->tool_get_webmaster_status();
            case 'list_redirects':
                return $this->tool_list_redirects($arguments);
            case 'save_redirect':
                return $this->tool_save_redirect($arguments);
            case 'list_404_logs':
                return $this->tool_list_404_logs($arguments);
            case 'delete_redirect':
                return $this->tool_delete_redirect($arguments);
            case 'clear_404_logs':
                return $this->tool_clear_404_logs($arguments);
            case 'auto_match_404_redirects':
                return $this->tool_auto_match_404_redirects($arguments);
            case 'get_seo_analytics':
                return $this->tool_get_seo_analytics($arguments);
            case 'compare_seo_analytics':
                return $this->tool_compare_seo_analytics($arguments);
            case 'get_merged_seo_analytics':
                return $this->tool_get_merged_seo_analytics($arguments);
            case 'get_google_analytics':
                return $this->tool_get_google_analytics($arguments);
            case 'get_ga_realtime':
                return $this->tool_get_ga_realtime();
            case 'get_growth_insights':
                return $this->tool_get_growth_insights($arguments);
            case 'research_keywords':
                return $this->tool_research_keywords($arguments);
            case 'list_rank_keywords':
                return $this->tool_list_rank_keywords($arguments);
            case 'manage_rank_keyword':
                return $this->tool_manage_rank_keyword($arguments);
            case 'format_faq_schema':
                return $this->tool_format_faq_schema($arguments);
            case 'generate_toc_block':
                return $this->tool_generate_toc_block($arguments);
            default:
                throw new \Exception("Unknown MCP tool: '{$name}'. Use tools/list to see all available tools.");
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Shared Helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function extract_headings($html)
    {
        $out = array();
        if (preg_match_all('/<h([1-6])[^>]*>(.*?)<\/h\1>/is', (string) $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $out[] = array(
                    'level' => (int) $m[1],
                    'text'  => trim(wp_strip_all_tags($m[2])),
                );
            }
        }
        return $out;
    }

    private function get_post_seo_meta($post_id)
    {
        if (class_exists('DominoPost_SEO')) {
            return DominoPost_SEO::get_post_meta($post_id);
        }
        $keys = array('title', 'desc', 'focus_kw', 'secondary_keywords', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_desc', 'schema_type', 'score', 'breadcrumb_title');
        $out  = array();
        foreach ($keys as $k) {
            $out[$k] = get_post_meta($post_id, '_dominopost_seo_' . $k, true);
        }
        return $out;
    }

    private function save_post_seo_meta($post_id, array $seo)
    {
        $saved = array();
        $line_keys = array('title', 'focus_kw', 'secondary_keywords', 'og_title', 'schema_type', 'breadcrumb_title');
        $text_keys = array('desc', 'og_desc');
        $bool_keys = array('noindex', 'nofollow');

        foreach ($line_keys as $k) {
            if (array_key_exists($k, $seo)) {
                $val = sanitize_text_field((string) $seo[$k]);
                update_post_meta($post_id, '_dominopost_seo_' . $k, $val);
                $saved[$k] = $val;
            }
        }
        foreach ($text_keys as $k) {
            if (array_key_exists($k, $seo)) {
                $val = sanitize_textarea_field((string) $seo[$k]);
                update_post_meta($post_id, '_dominopost_seo_' . $k, $val);
                $saved[$k] = $val;
            }
        }
        if (array_key_exists('canonical', $seo)) {
            $val = esc_url_raw((string) $seo['canonical']);
            update_post_meta($post_id, '_dominopost_seo_canonical', $val);
            $saved['canonical'] = $val;
        }
        foreach ($bool_keys as $k) {
            if (array_key_exists($k, $seo)) {
                $val = !empty($seo[$k]) ? '1' : '';
                update_post_meta($post_id, '_dominopost_seo_' . $k, $val);
                $saved[$k] = $val === '1';
            }
        }
        if (array_key_exists('score', $seo)) {
            $val = max(0, min(100, intval($seo['score'])));
            update_post_meta($post_id, '_dominopost_seo_score', $val);
            $saved['score'] = $val;
        }
        return $saved;
    }

    private function assign_categories($post_id, array $categories)
    {
        $cat_ids = array();
        foreach ($categories as $raw) {
            if (is_numeric($raw) && (int) $raw > 0) {
                $cat_ids[] = (int) $raw;
                continue;
            }
            $name = sanitize_text_field((string) $raw);
            if ($name === '') {
                continue;
            }
            $term = get_term_by('slug', sanitize_title($name), 'category');
            if (!$term) {
                $term = get_term_by('name', $name, 'category');
            }
            if ($term && !is_wp_error($term)) {
                $cat_ids[] = (int) $term->term_id;
            } else {
                $created = wp_insert_term($name, 'category');
                if (!is_wp_error($created) && isset($created['term_id'])) {
                    $cat_ids[] = (int) $created['term_id'];
                }
            }
        }
        if (!empty($cat_ids)) {
            wp_set_post_categories($post_id, array_values(array_unique($cat_ids)), false);
        }
    }

    private function dispatch_internal_rest($method, $route, array $query = array(), array $json_body = array())
    {
        if (!function_exists('rest_do_request')) {
            throw new \Exception('WordPress REST API dispatcher unavailable.');
        }
        $req = new \WP_REST_Request($method, $route);
        if (!empty($query)) {
            $req->set_query_params($query);
        }
        if (!empty($json_body)) {
            $req->set_header('Content-Type', 'application/json');
            $req->set_body(wp_json_encode($json_body));
        }
        $res = rest_do_request($req);
        if (is_wp_error($res)) {
            throw new \Exception($res->get_error_message());
        }
        $data = $res->get_data();
        if ($res->get_status() >= 400) {
            $msg = is_array($data) && !empty($data['message']) ? $data['message'] : ('REST request failed with HTTP ' . $res->get_status());
            throw new \Exception($msg);
        }
        return $data;
    }

    private function assert_module($class_name, $relative_path = '')
    {
        if (!class_exists($class_name) && $relative_path !== '' && defined('DOMINOPOST_PLUGIN_DIR')) {
            $full = DOMINOPOST_PLUGIN_DIR . ltrim($relative_path, '/');
            if (file_exists($full)) {
                require_once $full;
            }
        }
        if (!class_exists($class_name)) {
            throw new \Exception("Required DominoPost module '{$class_name}' is not available.");
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Tool Implementations
    // ─────────────────────────────────────────────────────────────────────────

    private function tool_get_site_info($user)
    {
        $theme      = wp_get_theme();
        $post_types = get_post_types(array('public' => true), 'names');
        $gsc        = get_option('dominopost_gsc_tokens');
        $ga         = get_option('dominopost_ga_tokens');

        return array(
            'site_name'       => get_bloginfo('name'),
            'site_url'        => get_site_url(),
            'home_url'        => home_url(),
            'admin_email'     => get_bloginfo('admin_email'),
            'wordpress_ver'   => get_bloginfo('version'),
            'dominopost_ver'  => defined('DOMINOPOST_VERSION') ? DOMINOPOST_VERSION : '3.5.4',
            'active_theme'    => $theme->get('Name') . ' ' . $theme->get('Version'),
            'public_types'    => array_values($post_types),
            'current_user'    => array(
                'id'           => $user ? $user->ID : 0,
                'display_name' => $user ? $user->display_name : 'Anonymous',
                'roles'        => $user ? $user->roles : array(),
            ),
            'sitemap_enabled' => class_exists('DominoPost_Sitemap') ? DominoPost_Sitemap::is_enabled() : false,
            'seo_suite'       => array(
                'enabled' => class_exists('DominoPost_SEO') ? DominoPost_SEO::is_enabled() : false,
                'modules' => class_exists('DominoPost_SEO') ? DominoPost_SEO::get('modules', array()) : array(),
            ),
            'connections'     => array(
                'gsc_connected' => is_array($gsc) && !empty($gsc['connected']),
                'ga_connected'  => is_array($ga) && !empty($ga['connected']),
            ),
        );
    }

    private function tool_list_posts($args)
    {
        $post_type   = !empty($args['post_type']) ? ($args['post_type'] === 'any' ? 'any' : sanitize_key($args['post_type'])) : 'post';
        $post_status = !empty($args['post_status']) ? sanitize_key($args['post_status']) : 'any';
        $limit       = isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 10;
        $offset      = isset($args['offset']) ? max(0, intval($args['offset'])) : 0;
        $orderby     = isset($args['orderby']) && in_array($args['orderby'], array('date', 'modified', 'title'), true) ? $args['orderby'] : 'date';
        $order       = isset($args['order']) && strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';

        $query_args = array(
            'post_type'      => $post_type,
            'post_status'    => $post_status,
            'posts_per_page' => $limit,
            'offset'         => $offset,
            'orderby'        => $orderby,
            'order'          => $order,
        );

        if (!empty($args['search'])) {
            $query_args['s'] = sanitize_text_field($args['search']);
        }
        if (!empty($args['category_name'])) {
            $query_args['category_name'] = sanitize_text_field($args['category_name']);
        }
        if (!empty($args['tag'])) {
            $query_args['tag'] = sanitize_text_field($args['tag']);
        }
        if (!empty($args['author'])) {
            $query_args['author'] = intval($args['author']);
        }
        if (!empty($args['missing_focus_kw'])) {
            $query_args['meta_query'] = array(
                'relation' => 'OR',
                array('key' => '_dominopost_seo_focus_kw', 'compare' => 'NOT EXISTS'),
                array('key' => '_dominopost_seo_focus_kw', 'value' => '', 'compare' => '='),
            );
        }

        $query     = new \WP_Query($query_args);
        $posts_out = array();

        foreach ($query->posts as $p) {
            if ($p->post_status !== 'publish' && !current_user_can('edit_post', $p->ID)) {
                continue;
            }
            $cats = wp_get_post_categories($p->ID, array('fields' => 'names'));
            $tags = wp_get_post_tags($p->ID, array('fields' => 'names'));
            $score = get_post_meta($p->ID, '_dominopost_seo_score', true);

            $posts_out[] = array(
                'id'            => $p->ID,
                'title'         => get_the_title($p->ID),
                'slug'          => $p->post_name,
                'status'        => $p->post_status,
                'post_type'     => $p->post_type,
                'date'          => $p->post_date,
                'modified'      => $p->post_modified,
                'link'          => get_permalink($p->ID),
                'excerpt'       => wp_strip_all_tags(get_the_excerpt($p->ID)),
                'word_count'    => str_word_count(wp_strip_all_tags($p->post_content)),
                'focus_keyword' => (string) get_post_meta($p->ID, '_dominopost_seo_focus_kw', true),
                'seo_title'     => (string) get_post_meta($p->ID, '_dominopost_seo_title', true),
                'seo_score'     => $score !== '' ? intval($score) : null,
                'categories'    => $cats,
                'tags'          => $tags,
            );
        }

        return array(
            'total_found' => (int) $query->found_posts,
            'returned'    => count($posts_out),
            'offset'      => $offset,
            'limit'       => $limit,
            'posts'       => $posts_out,
        );
    }

    private function tool_get_post($args)
    {
        $post = null;
        if (!empty($args['id'])) {
            $post = get_post(intval($args['id']));
        } elseif (!empty($args['slug'])) {
            $posts = get_posts(array(
                'name'        => sanitize_title($args['slug']),
                'post_type'   => 'any',
                'post_status' => 'any',
                'numberposts' => 1,
            ));
            if (!empty($posts)) {
                $post = $posts[0];
            }
        }

        if (!$post) {
            throw new \Exception('Post not found.');
        }
        if ($post->post_status !== 'publish' && !current_user_can('edit_post', $post->ID)) {
            throw new \Exception("Unauthorized: Cannot view non-public post ID {$post->ID}.");
        }

        $cats         = wp_get_post_categories($post->ID, array('fields' => 'names'));
        $tags         = wp_get_post_tags($post->ID, array('fields' => 'names'));
        $thumb_id     = (int) get_post_thumbnail_id($post->ID);
        $thumbnail    = $thumb_id ? wp_get_attachment_url($thumb_id) : null;
        $plain_words  = str_word_count(wp_strip_all_tags($post->post_content));

        return array(
            'id'                => $post->ID,
            'title'             => get_the_title($post->ID),
            'slug'              => $post->post_name,
            'status'            => $post->post_status,
            'post_type'         => $post->post_type,
            'author_id'         => (int) $post->post_author,
            'date'              => $post->post_date,
            'modified'          => $post->post_modified,
            'permalink'         => get_permalink($post->ID),
            'edit_url'          => admin_url('post.php?post=' . $post->ID . '&action=edit'),
            'excerpt'           => $post->post_excerpt,
            'word_count'        => $plain_words,
            'headings'          => $this->extract_headings($post->post_content),
            'content'           => $post->post_content,
            'featured_image_id' => $thumb_id ?: null,
            'featured_image'    => $thumbnail ?: null,
            'categories'        => $cats,
            'tags'              => $tags,
            'seo'               => $this->get_post_seo_meta($post->ID),
        );
    }

    private function tool_create_post($args, $user)
    {
        if (!current_user_can('edit_posts')) {
            throw new \Exception('Unauthorized: Current user cannot create posts.');
        }

        $title   = sanitize_text_field($args['title']);
        $content = wp_kses_post($args['content']);
        $type    = !empty($args['post_type']) ? sanitize_key($args['post_type']) : 'post';
        $status  = !empty($args['post_status']) ? sanitize_key($args['post_status']) : 'draft';
        $excerpt = !empty($args['excerpt']) ? sanitize_textarea_field($args['excerpt']) : '';

        if ($status === 'publish' && !current_user_can('publish_posts')) {
            $status = 'pending';
        }

        $post_data = array(
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => $status,
            'post_type'    => $type,
            'post_excerpt' => $excerpt,
            'post_author'  => $user ? $user->ID : get_current_user_id(),
        );

        if (!empty($args['slug'])) {
            $post_data['post_name'] = sanitize_title($args['slug']);
        }
        if (!empty($args['post_date'])) {
            $ts = strtotime((string) $args['post_date']);
            if ($ts) {
                $post_data['post_date']     = gmdate('Y-m-d H:i:s', $ts);
                $post_data['post_date_gmt'] = get_gmt_from_date($post_data['post_date']);
                if ($ts > time()) {
                    $post_data['post_status'] = 'future';
                }
            }
        }

        $post_id = wp_insert_post($post_data, true);
        if (is_wp_error($post_id)) {
            throw new \Exception('Failed to create post: ' . $post_id->get_error_message());
        }

        if (!empty($args['categories']) && is_array($args['categories'])) {
            $this->assign_categories($post_id, $args['categories']);
        }
        if (!empty($args['tags']) && is_array($args['tags'])) {
            wp_set_post_tags($post_id, array_map('sanitize_text_field', $args['tags']), false);
        }
        if (!empty($args['featured_image_id']) && intval($args['featured_image_id']) > 0) {
            set_post_thumbnail($post_id, intval($args['featured_image_id']));
        }
        $seo_saved = !empty($args['seo']) && is_array($args['seo']) ? $this->save_post_seo_meta($post_id, $args['seo']) : array();

        return array(
            'success'           => true,
            'post_id'           => $post_id,
            'title'             => get_the_title($post_id),
            'slug'              => get_post_field('post_name', $post_id),
            'status'            => get_post_status($post_id),
            'featured_image_id' => (int) get_post_thumbnail_id($post_id) ?: null,
            'seo'               => $seo_saved,
            'permalink'         => get_permalink($post_id),
            'edit_url'          => admin_url('post.php?post=' . $post_id . '&action=edit'),
        );
    }

    private function tool_update_post($args)
    {
        $post_id = intval($args['id']);
        if (!current_user_can('edit_post', $post_id)) {
            throw new \Exception("Unauthorized: Cannot edit post ID {$post_id}.");
        }

        $existing = get_post($post_id);
        if (!$existing) {
            throw new \Exception("Post ID {$post_id} not found.");
        }

        $post_data = array('ID' => $post_id);
        if (isset($args['title'])) {
            $post_data['post_title'] = sanitize_text_field($args['title']);
        }
        if (isset($args['content'])) {
            $post_data['post_content'] = wp_kses_post($args['content']);
        } elseif (isset($args['append_content'])) {
            $post_data['post_content'] = $existing->post_content . "\n\n" . wp_kses_post($args['append_content']);
        } elseif (isset($args['prepend_content'])) {
            $post_data['post_content'] = wp_kses_post($args['prepend_content']) . "\n\n" . $existing->post_content;
        }
        if (isset($args['post_status'])) {
            $post_data['post_status'] = sanitize_key($args['post_status']);
        }
        if (isset($args['slug'])) {
            $post_data['post_name'] = sanitize_title($args['slug']);
        }
        if (isset($args['excerpt'])) {
            $post_data['post_excerpt'] = sanitize_textarea_field($args['excerpt']);
        }
        if (!empty($args['post_date'])) {
            $ts = strtotime((string) $args['post_date']);
            if ($ts) {
                $post_data['post_date']     = gmdate('Y-m-d H:i:s', $ts);
                $post_data['post_date_gmt'] = get_gmt_from_date($post_data['post_date']);
            }
        }

        $updated = wp_update_post($post_data, true);
        if (is_wp_error($updated)) {
            throw new \Exception('Failed to update post: ' . $updated->get_error_message());
        }

        if (isset($args['categories']) && is_array($args['categories'])) {
            $this->assign_categories($post_id, $args['categories']);
        }
        if (isset($args['tags']) && is_array($args['tags'])) {
            wp_set_post_tags($post_id, array_map('sanitize_text_field', $args['tags']), false);
        }
        if (array_key_exists('featured_image_id', $args)) {
            $aid = intval($args['featured_image_id']);
            if ($aid > 0) {
                set_post_thumbnail($post_id, $aid);
            } else {
                delete_post_thumbnail($post_id);
            }
        }
        if (!empty($args['seo']) && is_array($args['seo'])) {
            $this->save_post_seo_meta($post_id, $args['seo']);
        }

        return array(
            'success'           => true,
            'post_id'           => $post_id,
            'title'             => get_the_title($post_id),
            'slug'              => get_post_field('post_name', $post_id),
            'status'            => get_post_status($post_id),
            'featured_image_id' => (int) get_post_thumbnail_id($post_id) ?: null,
            'permalink'         => get_permalink($post_id),
            'seo'               => $this->get_post_seo_meta($post_id),
        );
    }

    private function tool_delete_post($args)
    {
        $post_id = intval($args['id']);
        if (!current_user_can('delete_post', $post_id)) {
            throw new \Exception("Unauthorized: Cannot delete post ID {$post_id}.");
        }

        $force  = !empty($args['force_delete']);
        $result = wp_delete_post($post_id, $force);
        if (!$result) {
            throw new \Exception("Failed to delete post ID {$post_id}.");
        }

        return array(
            'success' => true,
            'post_id' => $post_id,
            'action'  => $force ? 'permanently_deleted' : 'trashed',
        );
    }

    private function tool_list_post_revisions($args)
    {
        $post_id = intval($args['post_id'] ?? 0);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            throw new \Exception("Unauthorized or invalid post ID.");
        }

        $limit     = isset($args['limit']) ? min(25, max(1, intval($args['limit']))) : 10;
        $revisions = wp_get_post_revisions($post_id, array('posts_per_page' => $limit));
        $out       = array();

        foreach ($revisions as $rev) {
            $author = get_userdata($rev->post_author);
            $out[]  = array(
                'revision_id' => $rev->ID,
                'title'       => $rev->post_title,
                'modified'    => $rev->post_modified,
                'author'      => $author ? $author->display_name : 'Unknown',
                'word_count'  => str_word_count(wp_strip_all_tags($rev->post_content)),
            );
        }

        return array(
            'post_id'   => $post_id,
            'count'     => count($out),
            'revisions' => $out,
        );
    }

    private function tool_list_taxonomies($args)
    {
        $tax = !empty($args['taxonomy']) ? sanitize_key($args['taxonomy']) : 'category';

        if ($tax === 'all') {
            $objs = get_taxonomies(array('public' => true), 'objects');
            $list = array();
            foreach ($objs as $name => $obj) {
                $list[] = array(
                    'name'         => $name,
                    'label'        => $obj->label,
                    'hierarchical' => (bool) $obj->hierarchical,
                );
            }
            return array('taxonomies' => $list, 'count' => count($list));
        }

        $term_args = array(
            'taxonomy'   => $tax,
            'hide_empty' => !empty($args['hide_empty']),
        );
        if (!empty($args['search'])) {
            $term_args['search'] = sanitize_text_field($args['search']);
        }

        $terms = get_terms($term_args);
        if (is_wp_error($terms)) {
            throw new \Exception('Failed to retrieve terms: ' . $terms->get_error_message());
        }

        $out = array();
        foreach ($terms as $t) {
            $out[] = array(
                'term_id' => (int) $t->term_id,
                'name'    => $t->name,
                'slug'    => $t->slug,
                'parent'  => (int) $t->parent,
                'count'   => (int) $t->count,
            );
        }

        return array(
            'taxonomy' => $tax,
            'count'    => count($out),
            'terms'    => $out,
        );
    }

    private function tool_create_taxonomy_term($args)
    {
        $tax = !empty($args['taxonomy']) ? sanitize_key($args['taxonomy']) : 'category';
        if (!current_user_can('manage_categories')) {
            throw new \Exception('Unauthorized: Current user cannot create taxonomy terms.');
        }

        $name = sanitize_text_field((string) ($args['name'] ?? ''));
        if ($name === '') {
            throw new \Exception('Term name is required.');
        }

        $term_args = array();
        if (!empty($args['slug'])) {
            $term_args['slug'] = sanitize_title($args['slug']);
        }
        if (!empty($args['parent_id'])) {
            $term_args['parent'] = intval($args['parent_id']);
        }
        if (!empty($args['description'])) {
            $term_args['description'] = sanitize_textarea_field($args['description']);
        }

        $created = wp_insert_term($name, $tax, $term_args);
        if (is_wp_error($created)) {
            throw new \Exception($created->get_error_message());
        }

        $term = get_term($created['term_id'], $tax);
        return array(
            'success'  => true,
            'term_id'  => (int) $created['term_id'],
            'taxonomy' => $tax,
            'name'     => $term ? $term->name : $name,
            'slug'     => $term ? $term->slug : '',
        );
    }

    private function tool_search_media($args)
    {
        $limit      = isset($args['limit']) ? min(50, max(1, intval($args['limit']))) : 10;
        $query_args = array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => $limit,
            'orderby'        => 'date',
            'order'          => 'DESC',
        );

        if (!empty($args['query'])) {
            $query_args['s'] = sanitize_text_field($args['query']);
        }
        if (!empty($args['mime_type'])) {
            $query_args['post_mime_type'] = sanitize_text_field($args['mime_type']);
        }

        $query = new \WP_Query($query_args);
        $items = array();

        foreach ($query->posts as $m) {
            $file    = get_attached_file($m->ID);
            $items[] = array(
                'id'        => $m->ID,
                'title'     => $m->post_title,
                'alt_text'  => (string) get_post_meta($m->ID, '_wp_attachment_image_alt', true),
                'caption'   => $m->post_excerpt,
                'filename'  => $file ? basename($file) : '',
                'url'       => wp_get_attachment_url($m->ID),
                'mime_type' => $m->post_mime_type,
                'date'      => $m->post_date,
            );
        }

        return array(
            'total_found' => (int) $query->found_posts,
            'items'       => $items,
        );
    }

    private function tool_sideload_media_from_url($args)
    {
        if (!current_user_can('upload_files')) {
            throw new \Exception('Unauthorized: Current user cannot upload media files.');
        }

        $url = esc_url_raw((string) ($args['url'] ?? ''));
        if ($url === '' || !wp_http_validate_url($url)) {
            throw new \Exception('A valid HTTP/HTTPS image URL is required.');
        }

        $post_id         = isset($args['post_id']) ? intval($args['post_id']) : 0;
        $set_as_featured = !empty($args['set_as_featured']);
        if ($post_id > 0 && !current_user_can('edit_post', $post_id)) {
            throw new \Exception("Unauthorized: Cannot attach media to post ID {$post_id}.");
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url($url, 30);
        if (is_wp_error($tmp)) {
            throw new \Exception('Download failed: ' . $tmp->get_error_message());
        }

        $mime = function_exists('wp_get_image_mime') ? wp_get_image_mime($tmp) : '';
        $map  = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif');
        $ext  = ($mime && isset($map[$mime])) ? $map[$mime] : 'jpg';
        if ($mime && strpos($mime, 'image/') !== 0) {
            @unlink($tmp);
            throw new \Exception('Downloaded payload is not a supported image type.');
        }

        $title = !empty($args['title']) ? sanitize_text_field($args['title']) : 'dominopost-media';
        $slug  = sanitize_title($title) ?: 'dominopost-media';

        $att_id = media_handle_sideload(array(
            'name'     => substr($slug, 0, 60) . '.' . $ext,
            'tmp_name' => $tmp,
        ), $post_id, $title);

        if (file_exists($tmp)) {
            @unlink($tmp);
        }
        if (is_wp_error($att_id)) {
            throw new \Exception('Media Library import failed: ' . $att_id->get_error_message());
        }

        if (!empty($args['alt_text'])) {
            update_post_meta($att_id, '_wp_attachment_image_alt', sanitize_text_field($args['alt_text']));
        }
        if (!empty($args['caption'])) {
            wp_update_post(array('ID' => $att_id, 'post_excerpt' => sanitize_textarea_field($args['caption'])));
        }
        if ($set_as_featured && $post_id > 0) {
            set_post_thumbnail($post_id, $att_id);
        }

        return array(
            'success'       => true,
            'attachment_id' => (int) $att_id,
            'url'           => wp_get_attachment_url($att_id),
            'alt_text'      => (string) get_post_meta($att_id, '_wp_attachment_image_alt', true),
            'featured_on'   => ($set_as_featured && $post_id > 0) ? $post_id : null,
        );
    }

    private function tool_set_featured_image($args)
    {
        $post_id = intval($args['post_id'] ?? 0);
        $att_id  = intval($args['attachment_id'] ?? 0);

        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            throw new \Exception("Unauthorized or invalid post ID.");
        }
        if (!get_post($post_id)) {
            throw new \Exception("Post ID {$post_id} not found.");
        }

        if ($att_id > 0) {
            $att = get_post($att_id);
            if (!$att || $att->post_type !== 'attachment') {
                throw new \Exception("Attachment ID {$att_id} not found.");
            }
            set_post_thumbnail($post_id, $att_id);
        } else {
            delete_post_thumbnail($post_id);
        }

        return array(
            'success'           => true,
            'post_id'           => $post_id,
            'featured_image_id' => $att_id > 0 ? $att_id : null,
            'url'               => $att_id > 0 ? wp_get_attachment_url($att_id) : null,
        );
    }

    private function tool_update_media_alt($args)
    {
        $att_id = intval($args['attachment_id'] ?? 0);
        if ($att_id <= 0 || !current_user_can('edit_post', $att_id)) {
            throw new \Exception('Unauthorized or invalid attachment ID.');
        }

        $att = get_post($att_id);
        if (!$att || $att->post_type !== 'attachment') {
            throw new \Exception("Attachment ID {$att_id} not found.");
        }

        if (array_key_exists('alt_text', $args)) {
            update_post_meta($att_id, '_wp_attachment_image_alt', sanitize_text_field((string) $args['alt_text']));
        }
        $update = array('ID' => $att_id);
        if (array_key_exists('title', $args)) {
            $update['post_title'] = sanitize_text_field((string) $args['title']);
        }
        if (array_key_exists('caption', $args)) {
            $update['post_excerpt'] = sanitize_textarea_field((string) $args['caption']);
        }
        if (count($update) > 1) {
            wp_update_post($update);
        }

        return array(
            'success'       => true,
            'attachment_id' => $att_id,
            'alt_text'      => (string) get_post_meta($att_id, '_wp_attachment_image_alt', true),
            'title'         => get_the_title($att_id),
            'url'           => wp_get_attachment_url($att_id),
        );
    }

    private function tool_analyze_post_seo($args)
    {
        $post_id = intval($args['post_id'] ?? 0);
        if ($post_id <= 0) {
            throw new \Exception('Valid post_id is required.');
        }
        $post = get_post($post_id);
        if (!$post) {
            throw new \Exception("Post ID {$post_id} not found.");
        }
        if ($post->post_status !== 'publish' && !current_user_can('edit_post', $post_id)) {
            throw new \Exception("Unauthorized to audit non-public post ID {$post_id}.");
        }

        $meta     = $this->get_post_seo_meta($post_id);
        $kw       = !empty($args['focus_keyword']) ? trim((string) $args['focus_keyword']) : trim((string) ($meta['focus_kw'] ?? ''));
        $seo_title = trim((string) ($meta['title'] ?: $post->post_title));
        $seo_desc  = trim((string) ($meta['desc'] ?: $post->post_excerpt));
        $html      = (string) $post->post_content;
        $plain     = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($html)));
        $words     = $plain !== '' ? preg_split('/\s+/u', $plain) : array();
        $total_w   = count($words);
        $checks    = array();

        $add_check = function ($id, $cat, $weight, $status, $msg) use (&$checks) {
            $checks[] = array('id' => $id, 'category' => $cat, 'weight' => $weight, 'status' => $status, 'message' => $msg);
        };

        // Keyword checks matching DominoPost SEO MetaBox scoring weights
        if ($kw === '') {
            $add_check('kw', 'SEO', 3, 'bad', 'No focus keyword set.');
        } else {
            $kw_lower = mb_strtolower($kw, 'UTF-8');
            $tl_lower = mb_strtolower($seo_title, 'UTF-8');
            $t_pos    = mb_strpos($tl_lower, $kw_lower, 0, 'UTF-8');
            if ($t_pos !== false) {
                $at_start = $t_pos <= max(10, (int) floor(mb_strlen($tl_lower, 'UTF-8') * 0.25));
                $add_check('kw-title', 'SEO', 3, $at_start ? 'good' : 'ok', $at_start ? 'Focus keyword is near the start of SEO title.' : 'Focus keyword is in SEO title, not near start.');
            } else {
                $add_check('kw-title', 'SEO', 3, 'bad', 'Focus keyword missing from SEO title.');
            }

            $in_desc = $seo_desc !== '' && mb_stripos($seo_desc, $kw, 0, 'UTF-8') !== false;
            $add_check('kw-desc', 'SEO', 2, $in_desc ? 'good' : 'bad', $in_desc ? 'Focus keyword present in meta description.' : 'Focus keyword missing from meta description.');

            $kw_slug = sanitize_title($kw);
            $in_slug = $kw_slug !== '' && strpos((string) $post->post_name, $kw_slug) !== false;
            $add_check('kw-slug', 'SEO', 1, $in_slug ? 'good' : 'ok', $in_slug ? 'Focus keyword present in URL slug.' : 'Focus keyword missing from URL slug.');

            $intro    = implode(' ', array_slice($words, 0, 120));
            $in_intro = $intro !== '' && mb_stripos($intro, $kw, 0, 'UTF-8') !== false;
            $add_check('kw-intro', 'SEO', 2, $in_intro ? 'good' : 'bad', $in_intro ? 'Focus keyword present in first 120 words.' : 'Focus keyword missing from first 120 words.');

            $heads   = $this->extract_headings($html);
            $in_head = false;
            foreach ($heads as $h) {
                if ($h['level'] >= 2 && $h['level'] <= 4 && mb_stripos($h['text'], $kw, 0, 'UTF-8') !== false) {
                    $in_head = true;
                    break;
                }
            }
            $add_check('kw-head', 'SEO', 1, $in_head ? 'good' : 'ok', $in_head ? 'Focus keyword appears in a subheading.' : 'Add focus keyword to an H2/H3 subheading.');

            if ($total_w >= 100) {
                $kw_cnt = preg_match_all('/(?<!\p{L})' . preg_quote($kw, '/') . '(?!\p{L})/iu', $plain);
                $kw_w   = max(1, count(preg_split('/\s+/u', $kw)));
                $dens   = round(($kw_cnt * $kw_w / $total_w) * 100, 2);
                $dstat  = ($dens >= 0.5 && $dens <= 2.5) ? 'good' : (($kw_cnt === 0 || $dens > 3.5) ? 'bad' : 'ok');
                $add_check('kw-density', 'SEO', 2, $dstat, "Keyword density is {$dens}% ({$kw_cnt} matches). Target 0.5%-2.5%.");
            }
        }

        $tlen = mb_strlen($seo_title, 'UTF-8');
        $add_check('title-len', 'SEO', 2, ($tlen >= 30 && $tlen <= 60) ? 'good' : ($tlen === 0 ? 'bad' : 'ok'), "SEO title is {$tlen} chars (target 30-60).");

        $dlen = mb_strlen($seo_desc, 'UTF-8');
        $add_check('desc-len', 'SEO', 2, ($dlen >= 120 && $dlen <= 160) ? 'good' : ($dlen === 0 ? 'bad' : 'ok'), "Meta description is {$dlen} chars (target 120-160).");

        $add_check('len', 'SEO', 2, $total_w >= 300 ? 'good' : ($total_w >= 150 ? 'ok' : 'bad'), "Word count is {$total_w} (minimum 300).");

        $this->assert_module('DominoPost_SEO_Links', 'includes/seo/class-dominopost-seo-links.php');
        $hrefs = DominoPost_SEO_Links::extract_hrefs($html);
        $int   = 0;
        $ext   = 0;
        $home  = home_url();
        foreach ($hrefs as $href) {
            if (DominoPost_SEO_Links::is_internal_url($href, $home)) {
                $int++;
            } else {
                $ext++;
            }
        }
        $add_check('int', 'SEO', 1, $int > 0 ? 'good' : 'ok', "{$int} internal links found.");
        $add_check('ext', 'SEO', 1, $ext > 0 ? 'good' : 'ok', "{$ext} external links found.");

        $has_img = (strpos($html, '<img') !== false) || ((int) get_post_thumbnail_id($post_id) > 0);
        $add_check('img', 'SEO', 1, $has_img ? 'good' : 'ok', $has_img ? 'Images or featured image present.' : 'No images or featured image found.');

        $max_w = 0;
        $got_w = 0;
        foreach ($checks as $c) {
            $max_w += $c['weight'];
            $got_w += $c['weight'] * ($c['status'] === 'good' ? 1 : ($c['status'] === 'ok' ? 0.5 : 0));
        }
        $score = $max_w > 0 ? (int) round(($got_w / $max_w) * 100) : 0;

        return array(
            'post_id'       => $post_id,
            'title'         => get_the_title($post_id),
            'focus_keyword' => $kw,
            'seo_score'     => $score,
            'level'         => $score >= 70 ? 'good' : ($score >= 40 ? 'ok' : 'bad'),
            'word_count'    => $total_w,
            'links'         => array('internal' => $int, 'external' => $ext),
            'checks'        => $checks,
        );
    }

    private function tool_update_post_seo($args)
    {
        $post_id = intval($args['post_id'] ?? 0);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            throw new \Exception('Unauthorized or invalid post ID.');
        }
        if (!get_post($post_id)) {
            throw new \Exception("Post ID {$post_id} not found.");
        }

        $saved = $this->save_post_seo_meta($post_id, $args);
        return array(
            'success' => true,
            'post_id' => $post_id,
            'updated' => $saved,
            'seo'     => $this->get_post_seo_meta($post_id),
        );
    }

    private function tool_check_keyword_uniqueness($args)
    {
        $kw      = sanitize_text_field((string) ($args['keyword'] ?? ''));
        $exclude = intval($args['exclude_post_id'] ?? 0);
        if ($kw === '') {
            throw new \Exception('Keyword is required.');
        }

        $posts = get_posts(array(
            'post_type'      => array('post', 'page'),
            'post_status'    => array('publish', 'draft', 'pending', 'future'),
            'posts_per_page' => 25,
            'post__not_in'   => $exclude > 0 ? array($exclude) : array(),
            'meta_query'     => array(
                array(
                    'key'     => '_dominopost_seo_focus_kw',
                    'value'   => $kw,
                    'compare' => '=',
                ),
            ),
        ));

        $matches = array();
        foreach ($posts as $p) {
            $matches[] = array(
                'id'        => $p->ID,
                'title'     => $p->post_title,
                'status'    => $p->post_status,
                'permalink' => get_permalink($p->ID),
                'edit_url'  => admin_url('post.php?post=' . $p->ID . '&action=edit'),
            );
        }

        return array(
            'keyword' => $kw,
            'unique'  => empty($matches),
            'count'   => count($matches),
            'matches' => $matches,
        );
    }

    /**
     * Resolve candidate posts for site-wide SEO & content gap audits.
     */
    private function fetch_audit_posts($post_type_arg = '', $post_status = 'publish', $search = '', $limit = 500)
    {
        if (!empty($post_type_arg) && $post_type_arg !== 'any') {
            $post_types = array(sanitize_key($post_type_arg));
        } elseif ($post_type_arg === 'any') {
            $post_types = 'any';
        } elseif (class_exists('DominoPost_SEO') && method_exists('DominoPost_SEO', 'get_post_types')) {
            $post_types = array_keys(DominoPost_SEO::get_post_types());
            if (empty($post_types)) {
                $post_types = array('post', 'page');
            }
        } else {
            $post_types = array('post', 'page');
        }

        $statuses = $post_status === 'any'
            ? array('publish', 'draft', 'pending', 'future')
            : sanitize_key($post_status ?: 'publish');

        $query_args = array(
            'post_type'        => $post_types,
            'post_status'      => $statuses,
            'posts_per_page'   => max(1, intval($limit)),
            'orderby'          => 'modified',
            'order'            => 'DESC',
            'suppress_filters' => true,
        );
        if ($search !== '') {
            $query_args['s'] = sanitize_text_field($search);
        }

        $posts = get_posts($query_args);
        if (!is_array($posts)) {
            return array();
        }

        // Guard in case test doubles or filters ignore post_type/status/search constraints
        $out = array();
        foreach ($posts as $p) {
            if (!is_object($p) || empty($p->ID)) {
                continue;
            }
            if (is_array($post_types) && !in_array($p->post_type ?? 'post', $post_types, true)) {
                continue;
            }
            if ($post_status !== 'any' && isset($p->post_status) && $p->post_status !== $statuses) {
                continue;
            }
            if ($search !== '') {
                $haystack = strtolower((string) ($p->post_title ?? '') . ' ' . wp_strip_all_tags((string) ($p->post_content ?? '')));
                if (strpos($haystack, strtolower($search)) === false) {
                    continue;
                }
            }
            $out[] = $p;
        }

        return $out;
    }

    /**
     * Build a normalized SEO + content gap summary row for a post object.
     */
    private function build_seo_audit_row($p)
    {
        $seo        = $this->get_post_seo_meta($p->ID);
        $plain      = trim(wp_strip_all_tags((string) ($p->post_content ?? '')));
        $word_count = $plain === '' ? 0 : str_word_count($plain);
        $thumb_id   = (int) get_post_thumbnail_id($p->ID);
        $raw_score  = isset($seo['score']) ? (string) $seo['score'] : '';
        $score      = ($raw_score !== '' && is_numeric($raw_score)) ? (int) $raw_score : null;

        return array(
            'id'                 => (int) $p->ID,
            'title'              => html_entity_decode(wp_strip_all_tags((string) ($p->post_title ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'post_type'          => (string) ($p->post_type ?? 'post'),
            'status'             => (string) ($p->post_status ?? 'publish'),
            'permalink'          => function_exists('get_permalink') ? get_permalink($p->ID) : home_url('/?p=' . $p->ID),
            'edit_url'           => function_exists('admin_url') ? admin_url('post.php?post=' . $p->ID . '&action=edit') : '',
            'modified'           => (string) ($p->post_modified ?? ''),
            'word_count'         => $word_count,
            'seo_title'          => (string) ($seo['title'] ?? ''),
            'meta_description'   => (string) ($seo['desc'] ?? ''),
            'focus_keyword'      => (string) ($seo['focus_kw'] ?? ''),
            'secondary_keywords' => (string) ($seo['secondary_keywords'] ?? ''),
            'score'              => $score,
            'noindex'            => !empty($seo['noindex']) && $seo['noindex'] !== '0',
            'has_featured_image' => $thumb_id > 0,
            'featured_image_id'  => $thumb_id,
        );
    }

    private function tool_get_seo_audit($args)
    {
        $filter      = sanitize_key((string) ($args['filter'] ?? 'all')) ?: 'all';
        $post_type   = sanitize_text_field((string) ($args['post_type'] ?? ''));
        $post_status = sanitize_text_field((string) ($args['post_status'] ?? 'publish')) ?: 'publish';
        $search      = sanitize_text_field((string) ($args['search'] ?? ''));
        $score_below = max(1, min(100, intval($args['score_below'] ?? 50)));
        $page        = max(1, intval($args['page'] ?? 1));
        $per_page    = max(1, min(100, intval($args['per_page'] ?? 25)));

        $posts = $this->fetch_audit_posts($post_type, $post_status, $search, 500);
        $stats = array(
            'total_scanned'            => count($posts),
            'average_score'            => null,
            'missing_focus_keyword'    => 0,
            'missing_meta_description' => 0,
            'missing_seo_title'        => 0,
            'low_score'                => 0,
            'not_analyzed'             => 0,
            'noindex'                  => 0,
        );

        $score_sum   = 0;
        $score_count = 0;
        $matched     = array();

        foreach ($posts as $p) {
            $row = $this->build_seo_audit_row($p);

            $missing_kw    = trim($row['focus_keyword']) === '';
            $missing_desc  = trim($row['meta_description']) === '';
            $missing_title = trim($row['seo_title']) === '';
            $is_no_score   = $row['score'] === null;
            $is_low_score  = !$is_no_score && $row['score'] < $score_below;

            if ($missing_kw) {
                $stats['missing_focus_keyword']++;
            }
            if ($missing_desc) {
                $stats['missing_meta_description']++;
            }
            if ($missing_title) {
                $stats['missing_seo_title']++;
            }
            if ($is_no_score) {
                $stats['not_analyzed']++;
            } else {
                $score_sum += $row['score'];
                $score_count++;
                if ($is_low_score) {
                    $stats['low_score']++;
                }
            }
            if ($row['noindex']) {
                $stats['noindex']++;
            }

            $include = false;
            switch ($filter) {
                case 'missing_kw':
                    $include = $missing_kw;
                    break;
                case 'missing_desc':
                    $include = $missing_desc;
                    break;
                case 'missing_title':
                    $include = $missing_title;
                    break;
                case 'low_score':
                    $include = $is_low_score;
                    break;
                case 'no_score':
                    $include = $is_no_score;
                    break;
                case 'noindex':
                    $include = $row['noindex'];
                    break;
                default:
                    $include = true;
                    break;
            }

            if ($include) {
                $matched[] = $row;
            }
        }

        $stats['average_score'] = $score_count > 0 ? (int) round($score_sum / $score_count) : null;

        $total       = count($matched);
        $total_pages = $total > 0 ? (int) ceil($total / $per_page) : 0;
        $offset      = ($page - 1) * $per_page;
        $items       = array_slice($matched, $offset, $per_page);

        return array(
            'filter'      => $filter,
            'score_below' => $score_below,
            'stats'       => $stats,
            'page'        => $page,
            'per_page'    => $per_page,
            'total'       => $total,
            'total_pages' => $total_pages,
            'items'       => array_values($items),
        );
    }

    private function tool_list_duplicate_keywords($args)
    {
        $post_type      = sanitize_text_field((string) ($args['post_type'] ?? ''));
        $include_drafts = array_key_exists('include_drafts', $args) ? !empty($args['include_drafts']) : true;
        $limit          = max(1, min(100, intval($args['limit'] ?? 50)));

        $posts  = $this->fetch_audit_posts($post_type, $include_drafts ? 'any' : 'publish', '', 500);
        $groups = array();

        foreach ($posts as $p) {
            $row = $this->build_seo_audit_row($p);
            $kw  = trim($row['focus_keyword']);
            if ($kw === '') {
                continue;
            }
            $norm = function_exists('mb_strtolower') ? mb_strtolower($kw, 'UTF-8') : strtolower($kw);
            if (!isset($groups[$norm])) {
                $groups[$norm] = array(
                    'keyword' => $kw,
                    'count'   => 0,
                    'posts'   => array(),
                );
            }
            $groups[$norm]['count']++;
            $groups[$norm]['posts'][] = array(
                'id'        => $row['id'],
                'title'     => $row['title'],
                'post_type' => $row['post_type'],
                'status'    => $row['status'],
                'seo_score' => $row['score'],
                'permalink' => $row['permalink'],
                'edit_url'  => $row['edit_url'],
            );
        }

        $duplicates = array_values(array_filter($groups, function ($g) {
            return $g['count'] >= 2;
        }));
        usort($duplicates, function ($a, $b) {
            return $b['count'] <=> $a['count'];
        });

        $total_groups = count($duplicates);
        $duplicates   = array_slice($duplicates, 0, $limit);

        return array(
            'posts_scanned'          => count($posts),
            'duplicate_group_count'  => $total_groups,
            'duplicates'             => $duplicates,
        );
    }

    private function tool_list_missing_featured_images($args)
    {
        $post_type   = sanitize_text_field((string) ($args['post_type'] ?? 'post')) ?: 'post';
        $post_status = sanitize_text_field((string) ($args['post_status'] ?? 'publish')) ?: 'publish';
        $limit       = max(1, min(100, intval($args['limit'] ?? 25)));
        $page        = max(1, intval($args['page'] ?? 1));

        $posts   = $this->fetch_audit_posts($post_type, $post_status, '', 500);
        $missing = array();

        foreach ($posts as $p) {
            $thumb_id = (int) get_post_thumbnail_id($p->ID);
            if ($thumb_id > 0) {
                continue;
            }
            $row    = $this->build_seo_audit_row($p);
            $inline = preg_match_all('/<img\b[^>]*>/i', (string) ($p->post_content ?? ''), $m) ? (int) count($m[0]) : 0;

            $missing[] = array(
                'id'                 => $row['id'],
                'title'              => $row['title'],
                'post_type'          => $row['post_type'],
                'status'             => $row['status'],
                'focus_keyword'      => $row['focus_keyword'],
                'word_count'         => $row['word_count'],
                'inline_image_count' => $inline,
                'permalink'          => $row['permalink'],
                'edit_url'           => $row['edit_url'],
            );
        }

        $total       = count($missing);
        $total_pages = $total > 0 ? (int) ceil($total / $limit) : 0;
        $offset      = ($page - 1) * $limit;

        return array(
            'posts_scanned' => count($posts),
            'missing_count' => $total,
            'page'          => $page,
            'per_page'      => $limit,
            'total_pages'   => $total_pages,
            'items'         => array_slice($missing, $offset, $limit),
        );
    }

    private function tool_list_thin_content($args)
    {
        $post_type   = sanitize_text_field((string) ($args['post_type'] ?? 'post')) ?: 'post';
        $post_status = sanitize_text_field((string) ($args['post_status'] ?? 'publish')) ?: 'publish';
        $max_words   = max(50, min(3000, intval($args['max_words'] ?? 500)));
        $limit       = max(1, min(100, intval($args['limit'] ?? 25)));

        $posts = $this->fetch_audit_posts($post_type, $post_status, '', 500);
        $thin  = array();

        foreach ($posts as $p) {
            $row = $this->build_seo_audit_row($p);
            if ($row['word_count'] >= $max_words) {
                continue;
            }
            $thin[] = array(
                'id'            => $row['id'],
                'title'         => $row['title'],
                'post_type'     => $row['post_type'],
                'status'        => $row['status'],
                'word_count'    => $row['word_count'],
                'focus_keyword' => $row['focus_keyword'],
                'seo_score'     => $row['score'],
                'modified'      => $row['modified'],
                'permalink'     => $row['permalink'],
                'edit_url'      => $row['edit_url'],
            );
        }

        usort($thin, function ($a, $b) {
            return $a['word_count'] <=> $b['word_count'];
        });

        $total_thin = count($thin);

        return array(
            'posts_scanned'   => count($posts),
            'max_words'       => $max_words,
            'thin_post_count' => $total_thin,
            'items'           => array_slice($thin, 0, $limit),
        );
    }

    private function tool_list_orphan_posts($args)
    {
        $this->assert_module('DominoPost_SEO_Links', 'includes/seo/class-dominopost-seo-links.php');
        $analytics = DominoPost_SEO_Links::get_site_link_analytics();
        $limit     = isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 25;

        return array(
            'total_posts'      => $analytics['total_posts'],
            'orphan_count'     => $analytics['orphan_count'],
            'healthy_count'    => $analytics['healthy_count'],
            'average_inbound'  => $analytics['average_inbound'],
            'average_outbound' => $analytics['average_outbound'],
            'orphans'          => array_slice($analytics['orphans'], 0, $limit),
        );
    }

    private function tool_scan_internal_links($args)
    {
        $this->assert_module('DominoPost_SEO_Links', 'includes/seo/class-dominopost-seo-links.php');
        $post_id   = !empty($args['post_id']) ? intval($args['post_id']) : 0;
        $analytics = DominoPost_SEO_Links::get_site_link_analytics();

        $out = array(
            'status'           => 'success',
            'total_posts'      => $analytics['total_posts'],
            'orphan_count'     => $analytics['orphan_count'],
            'average_inbound'  => $analytics['average_inbound'],
            'average_outbound' => $analytics['average_outbound'],
            'orphans_sample'   => array_slice($analytics['orphans'], 0, 10),
        );

        if ($post_id > 0) {
            $target_post = get_post($post_id);
            if (!$target_post) {
                throw new \Exception("Post ID {$post_id} not found.");
            }
            $target = (object) array(
                'ID'           => $target_post->ID,
                'post_title'   => $target_post->post_title,
                'focus_kw'     => get_post_meta($post_id, '_dominopost_seo_focus_kw', true),
                'post_content' => $target_post->post_content,
            );
            $candidates = get_posts(array(
                'post_type'      => array('post', 'page'),
                'post_status'    => 'publish',
                'posts_per_page' => 60,
                'post__not_in'   => array($post_id),
            ));
            foreach ($candidates as $cand) {
                $cand->focus_kw = get_post_meta($cand->ID, '_dominopost_seo_focus_kw', true);
            }
            $out['post_id']            = $post_id;
            $out['inbound_count']      = isset($analytics['inbound_counts'][$post_id]) ? (int) $analytics['inbound_counts'][$post_id] : 0;
            $out['outbound_counts']    = isset($analytics['outbound_counts'][$post_id]) ? $analytics['outbound_counts'][$post_id] : array('internal' => 0, 'external' => 0);
            $out['opportunities']      = DominoPost_SEO_Links::find_bidirectional_opportunities($target, $candidates);
        }

        return $out;
    }

    private function tool_get_sitemap_info()
    {
        if (!class_exists('DominoPost_Sitemap')) {
            return array('status' => 'DominoPost Sitemap module not active.');
        }

        $options = DominoPost_Sitemap::get_options();
        $stats   = DominoPost_Sitemap::get_stats();
        $ext     = DominoPost_Sitemap::detect_existing_sitemap(false);

        return array(
            'enabled'            => DominoPost_Sitemap::is_enabled(),
            'sitemap_url'        => DominoPost_Sitemap::get_sitemap_url(),
            'total_urls_indexed' => isset($stats['total_urls']) ? $stats['total_urls'] : 0,
            'collections'        => isset($stats['breakdown']) ? $stats['breakdown'] : array(),
            'post_types'         => isset($options['post_types']) ? $options['post_types'] : array(),
            'include_images'     => !empty($options['include_images']) && $options['include_images'] !== '0',
            'external_conflict'  => $ext,
        );
    }

    private function tool_ping_search_engines()
    {
        if (!class_exists('DominoPost_Sitemap')) {
            throw new \Exception('DominoPost Sitemap module not active.');
        }

        $res = DominoPost_Sitemap::ping_search_engines();
        return array(
            'success' => !empty($res['success']),
            'results' => isset($res['results']) ? $res['results'] : array(),
            'message' => isset($res['message']) ? $res['message'] : 'Ping executed.',
        );
    }

    private function tool_submit_indexnow($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can submit IndexNow URLs.');
        }
        $this->assert_module('DominoPost_SEO_IndexNow', 'includes/seo/class-dominopost-seo-indexnow.php');

        $urls = !empty($args['urls']) && is_array($args['urls']) ? array_map('esc_url_raw', $args['urls']) : array();
        if (!empty($args['post_id'])) {
            $link = get_permalink(intval($args['post_id']));
            if ($link) {
                $urls[] = $link;
            }
        }
        $urls = array_values(array_unique(array_filter($urls)));
        if (empty($urls)) {
            throw new \Exception('Provide at least one valid URL or post_id.');
        }

        return DominoPost_SEO_IndexNow::submit_urls($urls);
    }

    private function tool_get_webmaster_status()
    {
        $gen = get_option('dominopost_general_options', array());
        return array(
            'google'    => !empty($gen['gsc_verification_code']) ? 'Active' : 'Not Configured',
            'bing'      => !empty($gen['bing_verification_code']) ? 'Active' : 'Not Configured',
            'pinterest' => !empty($gen['pinterest_verification_code']) ? 'Active' : 'Not Configured',
            'yandex'    => !empty($gen['yandex_verification_code']) ? 'Active' : 'Not Configured',
            'baidu'     => !empty($gen['baidu_verification_code']) ? 'Active' : 'Not Configured',
        );
    }

    private function tool_list_redirects($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can inspect redirect rules.');
        }
        $this->assert_module('DominoPost_SEO_Redirects', 'includes/seo/class-dominopost-seo-redirects.php');

        return DominoPost_SEO_Redirects::instance()->query(array(
            'search'   => sanitize_text_field((string) ($args['search'] ?? '')),
            'page'     => isset($args['page']) ? intval($args['page']) : 1,
            'per_page' => isset($args['per_page']) ? intval($args['per_page']) : 20,
        ));
    }

    private function tool_save_redirect($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can manage redirects.');
        }
        $this->assert_module('DominoPost_SEO_Redirects', 'includes/seo/class-dominopost-seo-redirects.php');

        $payload = array(
            'id'          => isset($args['id']) ? intval($args['id']) : 0,
            'source'      => wp_slash((string) ($args['source'] ?? '')),
            'target'      => wp_slash((string) ($args['target'] ?? '')),
            'status_code' => isset($args['status_code']) ? intval($args['status_code']) : 301,
            'match_type'  => isset($args['match_type']) ? sanitize_key($args['match_type']) : 'exact',
            'enabled'     => array_key_exists('enabled', $args) ? (bool) $args['enabled'] : true,
        );

        $res = DominoPost_SEO_Redirects::instance()->save($payload);
        if (is_wp_error($res)) {
            throw new \Exception($res->get_error_message());
        }

        return array(
            'success' => true,
            'id'      => (int) $res['id'],
        );
    }

    private function tool_list_404_logs($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can inspect 404 logs.');
        }
        $this->assert_module('DominoPost_SEO_Redirects', 'includes/seo/class-dominopost-seo-redirects.php');

        return DominoPost_SEO_Redirects::instance()->query_404(array(
            'page'     => isset($args['page']) ? intval($args['page']) : 1,
            'per_page' => isset($args['per_page']) ? intval($args['per_page']) : 20,
        ));
    }

    private function tool_get_seo_analytics($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can query SEO Analytics.');
        }

        $tokens       = get_option('dominopost_gsc_tokens');
        $is_connected = is_array($tokens) && !empty($tokens['connected']);
        if (!$is_connected) {
            return array(
                'connected' => false,
                'message'   => 'Google Search Console is not connected yet in DominoPost SEO Analytics.',
            );
        }

        $this->assert_module('DominoPost_GSC', 'includes/class-dominopost-gsc.php');
        $gsc = new DominoPost_GSC();

        $range      = !empty($args['range']) ? sanitize_text_field((string) $args['range']) : '28d';
        $req_start  = !empty($args['start_date']) ? sanitize_text_field((string) $args['start_date']) : '';
        $req_end    = !empty($args['end_date']) ? sanitize_text_field((string) $args['end_date']) : '';
        list($start_date, $end_date) = $gsc->resolve_date_range($range, $req_start, $req_end);

        $dim   = !empty($args['dimensions']) && in_array($args['dimensions'], array('query', 'page', 'country', 'device'), true) ? $args['dimensions'] : 'query';
        $limit = isset($args['limit']) ? min(250, max(1, intval($args['limit']))) : 50;

        $fetch_args = array(
            'dimensions' => $dim,
            'rowLimit'   => $limit,
            'startRow'   => 0,
        );
        if (!empty($args['smart_filter'])) {
            $fetch_args['smartFilter'] = sanitize_key($args['smart_filter']);
        }
        if (!empty($args['search'])) {
            $fetch_args['search'] = sanitize_text_field($args['search']);
        }
        if (!empty($args['page_filter'])) {
            $fetch_args['pageFilter'] = esc_url_raw($args['page_filter']);
        }
        if (!empty($args['device'])) {
            $fetch_args['device'] = sanitize_text_field($args['device']);
        }
        if (!empty($args['country'])) {
            $fetch_args['country'] = sanitize_text_field($args['country']);
        }

        $data = $gsc->fetch_search_analytics($start_date, $end_date, $fetch_args);
        if (is_wp_error($data)) {
            throw new \Exception('GSC API error: ' . $data->get_error_message());
        }

        $raw_rows     = isset($data['rows']) && is_array($data['rows']) ? $data['rows'] : array();
        $total_clicks = 0;
        $total_impr   = 0;
        $pos_sum      = 0.0;
        $rows_out     = array();

        foreach ($raw_rows as $r) {
            $key  = isset($r['keys'][0]) ? (string) $r['keys'][0] : '';
            $clk  = (int) ($r['clicks'] ?? 0);
            $impr = (int) ($r['impressions'] ?? 0);
            $pos  = round((float) ($r['position'] ?? 0), 1);
            $ctr  = round(((float) ($r['ctr'] ?? 0)) * 100, 2);

            $total_clicks += $clk;
            $total_impr   += $impr;
            $pos_sum      += $pos * $impr;

            if (count($rows_out) < $limit) {
                $item = array(
                    'key'         => $key,
                    'clicks'      => $clk,
                    'impressions' => $impr,
                    'ctr_pct'     => $ctr,
                    'position'    => $pos,
                );
                if ($dim === 'page' && $key !== '' && function_exists('url_to_postid')) {
                    $pid = (int) url_to_postid($key);
                    if ($pid > 0) {
                        $item['post_id'] = $pid;
                        $item['title']   = html_entity_decode(wp_strip_all_tags(get_the_title($pid)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                }
                $rows_out[] = $item;
            }
        }

        return array(
            'connected'  => true,
            'site_url'   => isset($tokens['siteUrl']) ? $tokens['siteUrl'] : trailingslashit(get_site_url()),
            'start_date' => $start_date,
            'end_date'   => $end_date,
            'dimension'  => $dim,
            'totals'     => array(
                'clicks'       => $total_clicks,
                'impressions'  => $total_impr,
                'avg_ctr_pct'  => $total_impr > 0 ? round(($total_clicks / $total_impr) * 100, 2) : 0,
                'avg_position' => $total_impr > 0 ? round($pos_sum / $total_impr, 1) : null,
                'rows_matched' => count($raw_rows),
            ),
            'rows'       => $rows_out,
        );
    }

    private function tool_compare_seo_analytics($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can compare SEO Analytics periods.');
        }

        $tokens = get_option('dominopost_gsc_tokens');
        if (!is_array($tokens) || empty($tokens['connected'])) {
            return array(
                'connected' => false,
                'message'   => 'Google Search Console is not connected yet in DominoPost SEO Analytics.',
            );
        }

        $this->assert_module('DominoPost_GSC', 'includes/class-dominopost-gsc.php');
        $gsc = new DominoPost_GSC();

        $limit = isset($args['limit']) ? min(200, max(1, intval($args['limit']))) : 50;
        $res   = $gsc->compare_search_analytics(array(
            'days'              => isset($args['days']) ? intval($args['days']) : 30,
            'dimensions'        => !empty($args['dimensions']) ? sanitize_text_field($args['dimensions']) : 'query',
            'startDate'         => sanitize_text_field((string) ($args['start_date'] ?? '')),
            'endDate'           => sanitize_text_field((string) ($args['end_date'] ?? '')),
            'previousStartDate' => sanitize_text_field((string) ($args['previous_start_date'] ?? '')),
            'previousEndDate'   => sanitize_text_field((string) ($args['previous_end_date'] ?? '')),
            'rowLimit'          => max($limit, 250),
        ));

        if (is_wp_error($res)) {
            throw new \Exception($res->get_error_message());
        }

        $gainers = $res;
        usort($gainers, function ($a, $b) { return ($b['diff'] <=> $a['diff']) ?: ($b['current'] <=> $a['current']); });
        $losers = $res;
        usort($losers, function ($a, $b) { return ($a['diff'] <=> $b['diff']) ?: ($b['previous'] <=> $a['previous']); });

        return array(
            'connected'   => true,
            'total_items' => count($res),
            'top_gainers' => array_slice($gainers, 0, min(15, $limit)),
            'top_losers'  => array_slice(array_values(array_filter($losers, function ($r) { return $r['diff'] < 0; })), 0, min(15, $limit)),
            'items'       => array_slice($gainers, 0, $limit),
        );
    }

    private function tool_get_merged_seo_analytics($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can inspect merged GSC + GA4 analytics.');
        }

        $query = array(
            'range' => !empty($args['range']) ? sanitize_text_field((string) $args['range']) : '30d',
        );
        if (!empty($args['start_date'])) {
            $query['startDate'] = sanitize_text_field((string) $args['start_date']);
        }
        if (!empty($args['end_date'])) {
            $query['endDate'] = sanitize_text_field((string) $args['end_date']);
        }

        $data  = $this->dispatch_internal_rest('GET', '/dominopost/v1/gsc/seo-analytics-merged', $query);
        $limit = isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 40;
        if (is_array($data) && isset($data['data']) && is_array($data['data'])) {
            $data['data'] = array_slice($data['data'], 0, $limit);
        }
        return $data;
    }

    private function tool_get_google_analytics($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can query Google Analytics.');
        }

        $tokens = get_option('dominopost_ga_tokens');
        if (!is_array($tokens) || empty($tokens['connected'])) {
            return array(
                'connected' => false,
                'message'   => 'Google Analytics 4 is not connected yet in DominoPost Google Analytics.',
            );
        }

        $report = sanitize_key((string) ($args['report'] ?? 'overview'));
        $routes = array(
            'overview'            => '/dominopost/v1/ga/data',
            'top_content'         => '/dominopost/v1/ga/top-content',
            'content_performance' => '/dominopost/v1/ga/content-performance',
            'traffic_sources'     => '/dominopost/v1/ga/traffic-sources',
            'compare'             => '/dominopost/v1/ga/compare',
            'events'              => '/dominopost/v1/ga/events',
            'landing_pages'       => '/dominopost/v1/ga/landing-pages',
            'ecommerce'           => '/dominopost/v1/ga/ecommerce',
        );
        if (!isset($routes[$report])) {
            throw new \Exception('Invalid GA4 report. Choose one of: ' . implode(', ', array_keys($routes)) . '.');
        }

        $query = array(
            'range' => !empty($args['range']) ? sanitize_text_field((string) $args['range']) : '30d',
            'limit' => isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 25,
        );
        if (!empty($args['start_date'])) {
            $query['startDate'] = sanitize_text_field((string) $args['start_date']);
        }
        if (!empty($args['end_date'])) {
            $query['endDate'] = sanitize_text_field((string) $args['end_date']);
        }

        return $this->dispatch_internal_rest('GET', $routes[$report], $query);
    }

    private function tool_get_ga_realtime()
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can inspect GA4 realtime activity.');
        }

        $tokens = get_option('dominopost_ga_tokens');
        if (!is_array($tokens) || empty($tokens['connected'])) {
            return array(
                'connected' => false,
                'message'   => 'Google Analytics 4 is not connected yet in DominoPost Google Analytics.',
            );
        }

        return $this->dispatch_internal_rest('GET', '/dominopost/v1/ga/realtime');
    }

    private function tool_get_growth_insights($args)
    {
        $report = sanitize_key((string) ($args['report'] ?? 'rankings'));
        $map    = array(
            'rankings'        => 'rankings',
            'cannibalization' => 'cannibalization',
            'publish_times'   => 'publish-times',
            'audience'        => 'audience',
            'site_search'     => 'site-search',
            'publishing'      => 'publishing',
        );
        if (!isset($map[$report])) {
            throw new \Exception('Invalid report name. Choose one of: ' . implode(', ', array_keys($map)) . '.');
        }
        $days = isset($args['days']) && in_array(intval($args['days']), array(7, 28, 90), true) ? intval($args['days']) : 28;

        return $this->dispatch_internal_rest('GET', '/dominopost/v1/growth/' . $map[$report], array('days' => $days));
    }

    private function tool_research_keywords($args)
    {
        $keyword = sanitize_text_field((string) ($args['keyword'] ?? ''));
        if ($keyword === '') {
            throw new \Exception('Keyword is required.');
        }

        $body = array(
            'keyword' => $keyword,
            'lang'    => !empty($args['lang']) ? sanitize_text_field($args['lang']) : 'en',
            'country' => !empty($args['country']) ? sanitize_text_field($args['country']) : '',
            'modes'   => !empty($args['modes']) && is_array($args['modes']) ? array_map('sanitize_key', $args['modes']) : array('suggest', 'questions'),
        );

        return $this->dispatch_internal_rest('POST', '/dominopost/v1/keywords/research', array(), $body);
    }

    private function tool_list_rank_keywords($args)
    {
        if (!current_user_can('manage_options') && !current_user_can('edit_posts')) {
            throw new \Exception('Unauthorized to inspect Rank Tracker keywords.');
        }
        $this->assert_module('DominoPost_SEO_Rank_Tracker', 'includes/seo/class-dominopost-seo-rank-tracker.php');

        $query = array();
        if (!empty($args['post_id'])) {
            $query['post_id'] = intval($args['post_id']);
        }
        if (!empty($args['search'])) {
            $query['search'] = sanitize_text_field($args['search']);
        }

        $rows    = DominoPost_SEO_Rank_Tracker::get_keywords($query);
        $summary = DominoPost_SEO_Rank_Tracker::compute_summary_metrics($rows);

        return array(
            'summary'  => $summary,
            'count'    => count($rows),
            'keywords' => $rows,
        );
    }

    private function tool_manage_rank_keyword($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can add or remove Rank Tracker keywords.');
        }
        $this->assert_module('DominoPost_SEO_Rank_Tracker', 'includes/seo/class-dominopost-seo-rank-tracker.php');

        $action  = sanitize_key((string) ($args['action'] ?? ''));
        $keyword = sanitize_text_field((string) ($args['keyword'] ?? ''));
        if ($keyword === '') {
            throw new \Exception('Keyword is required.');
        }

        if ($action === 'add') {
            $post_id    = isset($args['post_id']) ? intval($args['post_id']) : 0;
            $target_url = !empty($args['target_url']) ? esc_url_raw($args['target_url']) : ($post_id > 0 ? get_permalink($post_id) : '');
            $id         = DominoPost_SEO_Rank_Tracker::add_keyword($keyword, $target_url, $post_id);
            if (is_wp_error($id)) {
                throw new \Exception($id->get_error_message());
            }
            return array('success' => true, 'action' => 'added', 'id' => (int) $id, 'keyword' => $keyword);
        }

        if ($action === 'delete') {
            $deleted = DominoPost_SEO_Rank_Tracker::delete_keyword(is_numeric($keyword) ? intval($keyword) : $keyword);
            return array('success' => (bool) $deleted, 'action' => 'deleted', 'keyword' => $keyword);
        }

        throw new \Exception("Invalid action '{$action}'. Must be 'add' or 'delete'.");
    }

    private function tool_format_faq_schema($args)
    {
        $faqs = !empty($args['faqs']) && is_array($args['faqs']) ? $args['faqs'] : array();
        if (empty($faqs)) {
            throw new \Exception("At least one FAQ item with 'question' and 'answer' is required.");
        }

        $title        = !empty($args['title']) ? sanitize_text_field($args['title']) : 'Frequently Asked Questions';
        $html         = '<div class="dominopost-faq-wrapper">' . "\n";
        $html        .= '  <h3 class="dominopost-faq-header">' . esc_html($title) . '</h3>' . "\n";
        $html        .= '  <div class="dominopost-faq-list">' . "\n";
        $schema_items = array();

        foreach ($faqs as $f) {
            $q = sanitize_text_field($f['question']);
            $a = wp_kses_post($f['answer']);

            $html .= '    <details class="dominopost-faq-item">' . "\n";
            $html .= '      <summary class="dominopost-faq-question">' . esc_html($q) . '</summary>' . "\n";
            $html .= '      <div class="dominopost-faq-answer"><p>' . $a . '</p></div>' . "\n";
            $html .= '    </details>' . "\n";

            $schema_items[] = array(
                '@type'          => 'Question',
                'name'           => $q,
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text'  => wp_strip_all_tags($a),
                ),
            );
        }
        $html .= '  </div>' . "\n";

        $schema = array(
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $schema_items,
        );

        $schema_script = '<script type="application/ld+json">' . "\n" . wp_json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n" . '</script>';
        $html         .= $schema_script . "\n</div>";

        return array(
            'html'          => $html,
            'schema_json'   => $schema,
            'schema_script' => $schema_script,
        );
    }

    private function tool_generate_toc_block($args)
    {
        $content = !empty($args['content']) ? $args['content'] : '';
        if (empty($content)) {
            throw new \Exception('Content containing headings is required.');
        }

        $title = !empty($args['title']) ? sanitize_text_field($args['title']) : 'Table of Contents';
        preg_match_all('/<h([2-3])[^>]*>(.*?)<\/h[2-3]>/i', $content, $matches, PREG_SET_ORDER);
        if (empty($matches)) {
            return array(
                'headings_found' => 0,
                'message'        => 'No H2 or H3 headings detected in content.',
                'toc_html'       => '',
            );
        }

        $toc_html  = '<div class="dominopost-toc-container">' . "\n";
        $toc_html .= '  <div class="dominopost-toc-header">' . esc_html($title) . '</div>' . "\n";
        $toc_html .= '  <ul class="dominopost-toc-list">' . "\n";
        $headings  = array();

        foreach ($matches as $m) {
            $level  = intval($m[1]);
            $text   = wp_strip_all_tags($m[2]);
            $slug   = sanitize_title($text);
            $indent = $level === 3 ? ' style="margin-left: 20px;"' : '';

            $toc_html .= '    <li class="dominopost-toc-item dominopost-toc-level-' . $level . '"' . $indent . '><a href="#' . esc_attr($slug) . '">' . esc_html($text) . '</a></li>' . "\n";
            $headings[] = array(
                'level'  => $level,
                'text'   => $text,
                'anchor' => '#' . $slug,
            );
        }

        $toc_html .= "  </ul>\n</div>";

        return array(
            'headings_found' => count($headings),
            'headings'       => $headings,
            'toc_html'       => $toc_html,
        );
    }

    /**
     * Ensure DominoPost_SEO_Images is loaded when running outside full plugin bootstrap.
     */
    private function ensure_seo_images_class()
    {
        if (!class_exists('DominoPost_SEO_Images') && defined('DOMINOPOST_PLUGIN_DIR')) {
            $path = DOMINOPOST_PLUGIN_DIR . 'includes/seo/class-dominopost-seo-images.php';
            if (file_exists($path)) {
                require_once $path;
            }
        }
        return class_exists('DominoPost_SEO_Images');
    }

    /**
     * Ensure DominoPost_Unsplash is loaded when running outside full plugin bootstrap.
     */
    private function ensure_unsplash_class()
    {
        if (!class_exists('DominoPost_Unsplash') && defined('DOMINOPOST_PLUGIN_DIR')) {
            $path = DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-unsplash.php';
            if (file_exists($path)) {
                require_once $path;
            }
        }
        return class_exists('DominoPost_Unsplash');
    }

    private function tool_list_images_missing_alt($args)
    {
        $limit         = isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 25;
        $include_total = !isset($args['include_total']) || !empty($args['include_total']);
        $has_seo_img   = $this->ensure_seo_images_class();

        $attachments = get_posts(array(
            'post_type'      => 'attachment',
            'post_mime_type' => 'image',
            'post_status'    => 'inherit',
            'posts_per_page' => $limit,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => array(
                'relation' => 'OR',
                array(
                    'key'     => '_wp_attachment_image_alt',
                    'value'   => '',
                    'compare' => '=',
                ),
                array(
                    'key'     => '_wp_attachment_image_alt',
                    'compare' => 'NOT EXISTS',
                ),
            ),
        ));

        $items = array();
        foreach ($attachments as $att) {
            $alt = (string) get_post_meta($att->ID, '_wp_attachment_image_alt', true);
            if ($alt !== '') {
                continue;
            }

            $file      = function_exists('get_attached_file') ? get_attached_file($att->ID) : '';
            $filename  = $file ? basename($file) : ((string) $att->post_title);
            $suggested = $has_seo_img
                ? \DominoPost_SEO_Images::clean_filename($filename)
                : ucwords(trim(str_replace(array('-', '_'), ' ', pathinfo($filename, PATHINFO_FILENAME))));

            $items[] = array(
                'id'            => (int) $att->ID,
                'title'         => (string) $att->post_title,
                'filename'      => $filename,
                'suggested_alt' => $suggested,
                'url'           => function_exists('wp_get_attachment_url') ? wp_get_attachment_url($att->ID) : '',
                'mime_type'     => isset($att->post_mime_type) ? (string) $att->post_mime_type : '',
                'post_parent'   => isset($att->post_parent) ? (int) $att->post_parent : 0,
                'date'          => isset($att->post_date) ? (string) $att->post_date : '',
            );

            if (count($items) >= $limit) {
                break;
            }
        }

        $result = array(
            'missing_count' => count($items),
            'items'         => $items,
        );

        if ($include_total && $has_seo_img) {
            $result['status'] = \DominoPost_SEO_Images::get_status(true);
        }

        return $result;
    }

    private function tool_bulk_optimize_image_alt($args)
    {
        if (!current_user_can('upload_files') && !current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Current user cannot modify Media Library attributes.');
        }
        if (!$this->ensure_seo_images_class()) {
            throw new \Exception('DominoPost Image SEO module is not available.');
        }

        $limit     = isset($args['limit']) ? min(50, max(1, intval($args['limit']))) : 20;
        $test_mode = !empty($args['test_mode']);

        return \DominoPost_SEO_Images::run_bulk_update($limit, $test_mode);
    }

    private function tool_search_stock_images($args)
    {
        $query = sanitize_text_field((string) ($args['query'] ?? ''));
        if ($query === '') {
            throw new \Exception('A search query is required.');
        }
        if (!$this->ensure_unsplash_class()) {
            throw new \Exception('DominoPost Unsplash module is not available.');
        }

        $per_page = isset($args['per_page']) ? min(30, max(1, intval($args['per_page']))) : 6;
        $res      = \DominoPost_Unsplash::search($query, $per_page);
        $error    = isset($res['error']) ? (string) $res['error'] : '';

        if ($error !== '' && $error !== 'none_found') {
            return array(
                'connected' => !in_array($error, array('no_key', 'invalid_key'), true),
                'error'     => $error,
                'message'   => \DominoPost_Unsplash::notice($error),
                'query'     => $query,
                'total'     => 0,
                'images'    => array(),
            );
        }

        $images = isset($res['images']) && is_array($res['images']) ? $res['images'] : array();
        return array(
            'connected' => true,
            'error'     => $error,
            'query'     => $query,
            'total'     => count($images),
            'images'    => $images,
        );
    }

    private function tool_import_stock_image($args)
    {
        $photographer     = sanitize_text_field((string) ($args['photographer'] ?? ''));
        $photographer_url = esc_url_raw((string) ($args['photographer_url'] ?? ''));
        $download_loc     = esc_url_raw((string) ($args['download_location'] ?? ''));

        $sideload_args = $args;
        if (empty($sideload_args['caption']) && $photographer !== '') {
            $sideload_args['caption'] = sprintf('Photo by %s on Unsplash', $photographer);
        }

        $result = $this->tool_sideload_media_from_url($sideload_args);
        $att_id = (int) $result['attachment_id'];

        if ($photographer !== '') {
            update_post_meta($att_id, '_dominopost_unsplash_photographer', $photographer);
        }
        if ($photographer_url !== '') {
            update_post_meta($att_id, '_dominopost_unsplash_photographer_url', $photographer_url);
        }

        $tracked = false;
        if ($download_loc !== '' && $this->ensure_unsplash_class()) {
            \DominoPost_Unsplash::track_download(array('download_location' => $download_loc));
            $tracked = true;
        }

        $result['photographer']     = $photographer;
        $result['photographer_url'] = $photographer_url;
        $result['download_tracked'] = $tracked;

        return $result;
    }

    private function tool_list_stale_posts($args)
    {
        $min_days  = isset($args['min_days_old']) ? min(3650, max(1, intval($args['min_days_old']))) : 180;
        $post_type = !empty($args['post_type']) ? sanitize_key($args['post_type']) : 'post';
        $limit     = isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 25;

        $posts = $this->fetch_audit_posts($post_type, 'publish', '', 500);
        $now   = time();
        $stale = array();

        foreach ($posts as $p) {
            $mod_ts   = !empty($p->post_modified) ? strtotime($p->post_modified) : 0;
            $days_old = $mod_ts ? max(0, (int) floor(($now - $mod_ts) / 86400)) : 0;

            if ($days_old < $min_days) {
                continue;
            }

            $row             = $this->build_seo_audit_row($p);
            $row['modified'] = isset($p->post_modified) ? (string) $p->post_modified : '';
            $row['days_old'] = $days_old;
            $row['priority'] = ($days_old >= 365 || $row['score'] < 60) ? 'high' : 'medium';
            $stale[]         = $row;
        }

        usort($stale, function ($a, $b) {
            return $b['days_old'] - $a['days_old'];
        });

        return array(
            'post_type'        => $post_type,
            'min_days_old'     => $min_days,
            'stale_post_count' => count($stale),
            'items'            => array_slice($stale, 0, $limit),
        );
    }

    private function tool_save_post_schema($args)
    {
        $post_id = intval($args['post_id'] ?? 0);
        if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
            throw new \Exception('Unauthorized or invalid post ID.');
        }

        $post = get_post($post_id);
        if (!$post) {
            throw new \Exception("Post ID {$post_id} not found.");
        }

        $cleared = false;
        if (!empty($args['clear'])) {
            if (function_exists('delete_post_meta')) {
                delete_post_meta($post_id, '_dominopost_seo_custom_schema');
            } else {
                update_post_meta($post_id, '_dominopost_seo_custom_schema', '');
            }
            $cleared = true;
        }

        if (isset($args['schema_type'])) {
            $schema_type = sanitize_text_field((string) $args['schema_type']);
            update_post_meta($post_id, '_dominopost_seo_schema_type', $schema_type);
        }

        $saved_schema = null;
        if (isset($args['schema_json'])) {
            if (!is_array($args['schema_json']) || empty($args['schema_json'])) {
                throw new \Exception('schema_json must be a non-empty JSON-LD object.');
            }
            $schema = $args['schema_json'];
            if (empty($schema['@context'])) {
                $schema['@context'] = 'https://schema.org';
            }
            if (empty($schema['@type'])) {
                throw new \Exception('schema_json must include an "@type" property.');
            }
            update_post_meta($post_id, '_dominopost_seo_custom_schema', wp_json_encode($schema, JSON_UNESCAPED_SLASHES));
            $saved_schema = $schema;
        }

        return array(
            'success'       => true,
            'post_id'       => $post_id,
            'cleared'       => $cleared,
            'schema_type'   => (string) get_post_meta($post_id, '_dominopost_seo_schema_type', true),
            'custom_schema' => $saved_schema,
        );
    }

    private function tool_delete_redirect($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can delete redirect rules.');
        }
        $this->assert_module('DominoPost_SEO_Redirects', 'includes/seo/class-dominopost-seo-redirects.php');

        $ids = array();
        if (!empty($args['ids']) && is_array($args['ids'])) {
            $ids = array_merge($ids, array_map('intval', $args['ids']));
        }
        if (!empty($args['id'])) {
            $ids[] = intval($args['id']);
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) {
            throw new \Exception('At least one valid redirect ID ("id" or "ids") is required.');
        }

        $deleted = DominoPost_SEO_Redirects::instance()->delete_many($ids);
        return array(
            'success' => true,
            'deleted' => (int) $deleted,
            'ids'     => $ids,
        );
    }

    private function tool_clear_404_logs($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can clear 404 logs.');
        }
        $this->assert_module('DominoPost_SEO_Redirects', 'includes/seo/class-dominopost-seo-redirects.php');

        $id        = isset($args['id']) ? intval($args['id']) : 0;
        $clear_all = !empty($args['clear_all']);

        if ($id <= 0 && !$clear_all) {
            throw new \Exception('Specify a 404 log "id" to delete, or set "clear_all": true to clear all 404 logs.');
        }

        $deleted = DominoPost_SEO_Redirects::instance()->delete_404($clear_all ? 0 : $id);
        return array(
            'success'     => true,
            'cleared_all' => $clear_all,
            'deleted'     => (int) $deleted,
        );
    }

    private function tool_bulk_update_post_seo($args)
    {
        $items = isset($args['items']) && is_array($args['items']) ? $args['items'] : array();
        if (empty($items)) {
            throw new \Exception('A non-empty "items" array is required.');
        }

        $items   = array_slice($items, 0, 25);
        $results = array();
        $updated = 0;
        $failed  = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $pid = intval($item['post_id'] ?? 0);
            try {
                $res       = $this->tool_update_post_seo($item);
                $results[] = $res;
                $updated++;
            } catch (\Exception $e) {
                $results[] = array(
                    'success' => false,
                    'post_id' => $pid,
                    'error'   => $e->getMessage(),
                );
                $failed++;
            }
        }

        return array(
            'total'         => count($results),
            'updated_count' => $updated,
            'failed_count'  => $failed,
            'results'       => $results,
        );
    }

    private function tool_get_seo_settings()
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can inspect global SEO settings.');
        }

        if (class_exists('DominoPost_SEO')) {
            $opts = \DominoPost_SEO::get_options();
        } else {
            $opts = get_option('dominopost_seo_options', array());
            if (!is_array($opts)) {
                $opts = array();
            }
        }

        $has_indexnow = !empty($opts['indexnow_key']);
        $log_count    = (isset($opts['indexnow_logs']) && is_array($opts['indexnow_logs'])) ? count($opts['indexnow_logs']) : 0;
        unset($opts['indexnow_key'], $opts['indexnow_logs']);

        return array(
            'settings'           => $opts,
            'has_indexnow_key'   => $has_indexnow,
            'indexnow_log_count' => $log_count,
        );
    }

    private function tool_find_broken_internal_links($args)
    {
        $post_type = !empty($args['post_type']) ? sanitize_key($args['post_type']) : 'post';
        $limit     = isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 50;

        $posts     = $this->fetch_audit_posts($post_type, 'publish', '', 500);
        $site_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));

        $known_paths = array('/' => true);
        foreach ($posts as $p) {
            $plink = get_permalink($p->ID);
            $ppath = '/' . trim((string) wp_parse_url($plink, PHP_URL_PATH), '/');
            $known_paths[$ppath]               = true;
            $known_paths[$ppath . '/']         = true;
            if (!empty($p->post_name)) {
                $known_paths['/' . trim($p->post_name, '/')]       = true;
                $known_paths['/' . trim($p->post_name, '/') . '/'] = true;
            }
        }

        $broken = array();
        foreach ($posts as $p) {
            if (empty($p->post_content) || stripos($p->post_content, '<a ') === false) {
                continue;
            }
            if (!preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $p->post_content, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $m) {
                $href   = trim((string) $m[1]);
                $anchor = trim(wp_strip_all_tags((string) $m[2]));
                if ($href === '' || $href[0] === '#' || preg_match('/^(mailto:|tel:|javascript:)/i', $href)) {
                    continue;
                }

                $parsed = wp_parse_url($href);
                $host   = isset($parsed['host']) ? strtolower($parsed['host']) : '';
                $is_rel = ($host === '' && strpos($href, '/') === 0);
                if (!$is_rel && $host !== $site_host) {
                    continue;
                }

                $path = isset($parsed['path']) ? '/' . trim($parsed['path'], '/') : '/';
                if (preg_match('#^/(wp-content|wp-admin|wp-includes|feed|sitemap)#i', $path)) {
                    continue;
                }

                $resolved = isset($known_paths[$path]) || isset($known_paths[$path . '/']);
                if (!$resolved && function_exists('url_to_postid')) {
                    $resolved = (url_to_postid($href) > 0);
                }

                if (!$resolved) {
                    $broken[] = array(
                        'source_post_id' => (int) $p->ID,
                        'source_title'   => (string) $p->post_title,
                        'broken_url'     => $href,
                        'path'           => $path,
                        'anchor_text'    => $anchor,
                    );
                    if (count($broken) >= $limit) {
                        break 2;
                    }
                }
            }
        }

        return array(
            'post_type'         => $post_type,
            'posts_scanned'     => count($posts),
            'broken_link_count' => count($broken),
            'items'             => $broken,
        );
    }

    private function tool_insert_internal_link($args)
    {
        $source_id = intval($args['source_post_id'] ?? 0);
        $target_id = intval($args['target_post_id'] ?? 0);
        $anchor    = trim((string) ($args['anchor_text'] ?? ''));

        if ($source_id <= 0 || !current_user_can('edit_post', $source_id)) {
            throw new \Exception('Unauthorized or invalid source_post_id.');
        }
        if ($anchor === '') {
            throw new \Exception('anchor_text is required.');
        }

        $source_post = get_post($source_id);
        if (!$source_post) {
            throw new \Exception("Source post ID {$source_id} not found.");
        }

        $target_url = !empty($args['target_url']) ? esc_url_raw((string) $args['target_url']) : '';
        if ($target_url === '' && $target_id > 0) {
            $target_post = get_post($target_id);
            if (!$target_post) {
                throw new \Exception("Target post ID {$target_id} not found.");
            }
            $target_url = get_permalink($target_id);
        }
        if ($target_url === '') {
            throw new \Exception('Provide either target_post_id or target_url.');
        }

        // Split HTML by existing <a>...</a>, <h1..6>...</h1..6>, and tags so we never nest links or alter attributes.
        $parts   = preg_split('/(<a\b[^>]*>.*?<\/a>|<h[1-6]\b[^>]*>.*?<\/h[1-6]>|<[^>]+>)/is', (string) $source_post->post_content, -1, PREG_SPLIT_DELIM_CAPTURE);
        $matched = false;
        $pattern = '/(?<!\w)(' . preg_quote($anchor, '/') . ')(?!\w)/i';

        foreach ($parts as $idx => $part) {
            if ($idx % 2 !== 0 || $part === '') {
                continue;
            }
            if (preg_match($pattern, $part)) {
                $parts[$idx] = preg_replace($pattern, '<a href="' . esc_url($target_url) . '">$1</a>', $part, 1);
                $matched     = true;
                break;
            }
        }

        if (!$matched) {
            return array(
                'success'        => false,
                'matched'        => false,
                'source_post_id' => $source_id,
                'target_url'     => $target_url,
                'anchor_text'    => $anchor,
                'message'        => 'Anchor text was not found in unlinked body text.',
            );
        }

        $new_content = implode('', $parts);
        wp_update_post(array(
            'ID'           => $source_id,
            'post_content' => $new_content,
        ));

        return array(
            'success'        => true,
            'matched'        => true,
            'source_post_id' => $source_id,
            'target_post_id' => $target_id > 0 ? $target_id : null,
            'target_url'     => $target_url,
            'anchor_text'    => $anchor,
        );
    }

    private function tool_update_seo_settings($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can update global SEO settings.');
        }

        $input = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : array();
        if (empty($input)) {
            throw new \Exception('A non-empty "settings" object is required.');
        }

        $allowed_scalars = array(
            'separator', 'schema_enabled', 'org_type', 'org_name', 'org_logo', 'social_profiles',
            'schema_article', 'bc_separator', 'bc_home', 'bc_show_current',
            'redirect_attachments', 'auto_redirect_slug', 'auto_redirect_404_fuzzy',
            'auto_redirect_404_threshold', 'log_404', 'wc_remove_category_base',
            'local_type', 'local_name', 'local_phone', 'local_street', 'local_city',
            'local_state', 'local_postcode', 'local_country',
        );
        $allowed_modules = array('instant_indexing', 'image_seo', 'schema', 'redirects', 'sitemap', 'local_seo', 'rank_tracker');

        $current = class_exists('DominoPost_SEO') ? \DominoPost_SEO::get_options() : get_option('dominopost_seo_options', array());
        if (!is_array($current)) {
            $current = array();
        }

        $updated_keys = array();
        foreach ($allowed_scalars as $key) {
            if (array_key_exists($key, $input)) {
                $val = $input[$key];
                if (is_bool($val)) {
                    $current[$key] = $val ? '1' : '0';
                } else {
                    $current[$key] = sanitize_text_field((string) $val);
                }
                $updated_keys[] = $key;
            }
        }

        if (isset($input['modules']) && is_array($input['modules'])) {
            if (!isset($current['modules']) || !is_array($current['modules'])) {
                $current['modules'] = array();
            }
            foreach ($allowed_modules as $mod) {
                if (array_key_exists($mod, $input['modules'])) {
                    $current['modules'][$mod] = !empty($input['modules'][$mod]) && $input['modules'][$mod] !== '0' ? '1' : '0';
                    $updated_keys[]           = 'modules.' . $mod;
                }
            }
        }

        if (class_exists('DominoPost_SEO') && method_exists('DominoPost_SEO', 'save_options')) {
            \DominoPost_SEO::save_options($current);
        } else {
            update_option('dominopost_seo_options', $current);
        }

        $payload                 = $this->tool_get_seo_settings();
        $payload['success']      = true;
        $payload['updated_keys'] = $updated_keys;
        return $payload;
    }

    private function tool_list_woocommerce_seo_gaps($args)
    {
        $wc_active = class_exists('WooCommerce') || function_exists('wc_get_product') || (function_exists('post_type_exists') && post_type_exists('product'));
        $products  = $this->fetch_audit_posts('product', 'publish', '', 500);

        if (!$wc_active && empty($products)) {
            return array(
                'woocommerce_active' => false,
                'total_products'     => 0,
                'items'              => array(),
                'message'            => 'WooCommerce is not active on this site.',
            );
        }

        $filter = isset($args['filter']) ? sanitize_key($args['filter']) : 'all';
        $limit  = isset($args['limit']) ? min(100, max(1, intval($args['limit']))) : 25;

        $stats = array(
            'total_products'           => count($products),
            'missing_focus_keyword'    => 0,
            'missing_meta_description' => 0,
            'missing_featured_image'   => 0,
            'low_score'                => 0,
            'average_score'            => 0,
        );

        $score_sum   = 0;
        $score_count = 0;
        $items       = array();

        foreach ($products as $p) {
            $row = $this->build_seo_audit_row($p);
            if ($row['focus_kw'] === '') {
                $stats['missing_focus_keyword']++;
            }
            if ($row['seo_desc'] === '') {
                $stats['missing_meta_description']++;
            }
            if (!$row['has_thumbnail']) {
                $stats['missing_featured_image']++;
            }
            if ($row['score'] > 0) {
                $score_sum += $row['score'];
                $score_count++;
                if ($row['score'] < 60) {
                    $stats['low_score']++;
                }
            }

            $include = true;
            if ($filter === 'missing_kw') {
                $include = ($row['focus_kw'] === '');
            } elseif ($filter === 'missing_desc') {
                $include = ($row['seo_desc'] === '');
            } elseif ($filter === 'missing_image') {
                $include = (!$row['has_thumbnail']);
            } elseif ($filter === 'low_score') {
                $include = ($row['score'] > 0 && $row['score'] < 60);
            }

            if ($include && count($items) < $limit) {
                $items[] = $row;
            }
        }

        $stats['average_score'] = $score_count > 0 ? (int) round($score_sum / $score_count) : 0;

        return array(
            'woocommerce_active' => true,
            'filter'             => $filter,
            'stats'              => $stats,
            'items'              => $items,
        );
    }

    private function tool_auto_match_404_redirects($args)
    {
        if (!current_user_can('manage_options')) {
            throw new \Exception('Unauthorized: Only administrators can inspect 404 redirect suggestions.');
        }
        $this->assert_module('DominoPost_SEO_Redirects', 'includes/seo/class-dominopost-seo-redirects.php');

        $threshold = isset($args['threshold']) ? min(100, max(50, intval($args['threshold']))) : 70;
        $limit     = isset($args['limit']) ? min(50, max(1, intval($args['limit']))) : 20;

        $rows = array();
        if (!empty($args['urls']) && is_array($args['urls'])) {
            foreach (array_slice($args['urls'], 0, $limit) as $u) {
                $rows[] = array('id' => 0, 'url' => sanitize_text_field((string) $u), 'hits' => 1);
            }
        } else {
            $log  = DominoPost_SEO_Redirects::instance()->query_404(array('page' => 1, 'per_page' => $limit));
            $rows = isset($log['items']) && is_array($log['items']) ? $log['items'] : array();
        }

        $candidates = $this->fetch_audit_posts('any', 'publish', '', 500);
        $suggestions = array();
        $unmatched   = array();

        foreach ($rows as $row) {
            $url   = isset($row['url']) ? (string) $row['url'] : '';
            $match = DominoPost_SEO_Redirects::match_slug_against_candidates($url, $candidates, $threshold);
            if ($match) {
                $suggestions[] = array(
                    'log_404_id'           => isset($row['id']) ? (int) $row['id'] : 0,
                    'source'               => $url,
                    'hits'                 => isset($row['hits']) ? (int) $row['hits'] : 0,
                    'suggested_post_id'    => (int) $match->ID,
                    'suggested_title'      => (string) $match->post_title,
                    'suggested_target_url' => get_permalink($match->ID),
                    'status_code'          => 301,
                );
            } else {
                $unmatched[] = array(
                    'log_404_id' => isset($row['id']) ? (int) $row['id'] : 0,
                    'source'     => $url,
                    'hits'       => isset($row['hits']) ? (int) $row['hits'] : 0,
                );
            }
        }

        return array(
            'threshold'       => $threshold,
            'analyzed_count'  => count($rows),
            'matched_count'   => count($suggestions),
            'unmatched_count' => count($unmatched),
            'suggestions'     => $suggestions,
            'unmatched'       => $unmatched,
        );
    }
}

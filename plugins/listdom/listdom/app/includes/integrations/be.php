<?php

class LSD_Integrations_BE extends LSD_Integrations
{
    private $settings;
    private $registry;

    public function __construct()
    {
        // Listdom Settings
        $this->settings = LSD_Options::settings();

        $this->registry = new LSD_Integrations_Blockeditor_Registry();
    }

    public function init()
    {
        // Block Editor is not Available!
        if (!function_exists('register_block_type')) return;

        // WordPress 5.8 replaced block_categories with block_categories_all.
        $category_hook = version_compare(get_bloginfo('version'), '5.8', '<') ? 'block_categories' : 'block_categories_all';
        add_filter($category_hook, [$this, 'category'], 9999);
        add_filter('lsd_block_editor_blocks', [$this, 'blocks']);
        add_filter('lsd_is_listdom_page', [$this, 'layout_page']);
        add_filter('render_block', [$this, 'legacy_shortcode'], 10, 2);

        // Core renders post_content with do_blocks at priority 9.
        add_filter('the_content', [LSD_Integrations_Blockeditor_Listing::class, 'begin_content'], 7);
        add_filter('the_content', [LSD_Integrations_Blockeditor_Listing::class, 'end_content'], 10);
        add_action('init', [$this, 'register_blocks'], 20);
        add_action('rest_api_init', [$this, 'editor_routes']);
        add_action('enqueue_block_editor_assets', [$this, 'assets']);
        add_action('enqueue_block_assets', [$this, 'content_assets']);

        foreach (['listing', 'shortcode', 'search'] as $post_type)
        {
            add_filter('lsd_ptype_' . $post_type . '_args', [$this, 'enable_be'], 9999);
        }

        // Block Editor Status for Taxonomies
        foreach (['category', 'location', 'tag', 'feature', 'label'] as $taxonomy)
        {
            add_filter('lsd_taxonomy_' . $taxonomy . '_args', [$this, 'enable_be'], 9999);
        }
    }

    public function category($categories): array
    {
        $existing = array_column($categories, 'slug');
        $groups = [
            ['slug' => 'listdom-single-listing', 'title' => esc_html__('Listing Elements', 'listdom'), 'icon' => 'list-view'],
            ['slug' => 'listdom', 'title' => esc_html__('Listdom', 'listdom'), 'icon' => 'list-view'],
        ];

        foreach (array_reverse($groups) as $group)
        {
            if (!in_array($group['slug'], $existing, true)) array_unshift($categories, $group);
        }

        return $categories;
    }

    public function register_blocks(): void
    {
        // Block editor styles reach iframed editors on WordPress versions before 6.3.
        wp_register_style('lsd-frontend', $this->lsd_asset_url('css/frontend.min.css'), [], LSD_Assets::version());
        $styles = ['lsd-frontend'];
        if (is_rtl())
        {
            wp_register_style('lsd-frontend-rtl', $this->lsd_asset_url('css/frontend-rtl.min.css'), ['lsd-frontend'], LSD_Assets::version());
            $styles[] = 'lsd-frontend-rtl';
        }
        if (!isset($this->settings['fontawesome_status']) || $this->settings['fontawesome_status'])
        {
            wp_register_style('fontawesome', $this->lsd_asset_url('packages/font-awesome/css/font-awesome.min.css'), [], LSD_Assets::version());
            $styles[] = 'fontawesome';
        }
        wp_register_style('lsd-blockeditor', $this->lsd_asset_url('css/blockeditor.min.css'), $styles, LSD_Assets::version());

        $this->registry->register();

        // The original parent block remains registered for existing integrations.
        $legacy_shortcodes = [
            'api_version' => 3,
            'category' => 'listdom',
            'editor_script' => 'lsd-blockeditor',
            'editor_style' => 'lsd-blockeditor',
        ];
        $legacy_shortcodes = (new LSD_Controls_Generator_Gutenberg(LSD_Controls::registry()))
            ->attach('shortcodeslegacy', $legacy_shortcodes);
        register_block_type('listdom/shortcodes', $legacy_shortcodes);
    }

    public function blocks($blocks): array
    {
        $blocks[] = [
            'name' => 'listdom/layout',
            'title' => esc_html__('Listdom Layout', 'listdom'),
            'description' => esc_html__('Display a saved Listdom layout.', 'listdom'),
            'icon' => 'list-view',
            'category' => 'listdom',
            'attributes' => ['layoutId' => ['type' => 'integer']],
            'defaults' => ['layoutId' => 0],
            'supports' => ['html' => false],
            'render_callback' => LSD_Integrations_Blockeditor_Layout::class,
            'editor_style' => 'lsd-blockeditor',
            'editor_dependencies' => ['lsd-blockeditor-layout'],
            'editor' => [
                'type' => 'layout',
                'selectLabel' => esc_html__('Saved Layout', 'listdom'),
                'selectPrompt' => esc_html__('Select a layout', 'listdom'),
                'empty' => esc_html__('Select a saved layout to display.', 'listdom'),
                'missing' => esc_html__('This layout is no longer available. Select another layout.', 'listdom'),
                'previewUnavailable' => esc_html__('Preview is unavailable in this WordPress version.', 'listdom'),
            ],
        ];

        foreach (LSD_Integrations_Blockeditor_Application::definitions() as $definition) $blocks[] = $definition;

        $supports = [
            'html' => false,
            'align' => ['wide', 'full'],
            'anchor' => true,
            'customClassName' => true,
            'spacing' => ['margin' => true, 'padding' => true],
            'typography' => ['fontSize' => true, 'lineHeight' => true],
            'color' => ['text' => true, 'background' => true],
        ];

        foreach ([
            'title' => [
                'title' => esc_html__('Listing Title', 'listdom'),
                'icon' => 'heading',
                'attributes' => [],
                'canonical' => 'title',
            ],
            'address' => [
                'title' => esc_html__('Listing Address', 'listdom'),
                'icon' => 'location',
                'attributes' => [],
                'canonical' => 'address',
            ],
            'excerpt' => [
                'title' => esc_html__('Listing Excerpt', 'listdom'),
                'icon' => 'editor-paragraph',
                'attributes' => [],
                'canonical' => 'excerpt',
            ],
            'image' => [
                'title' => esc_html__('Listing Image', 'listdom'),
                'icon' => 'format-image',
                'attributes' => [],
                'canonical' => 'image',
                'historical' => true,
                'canonicalStyleIds' => ['image_height', 'image_object_fit'],
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => '',
            ],
            'gallery' => [
                'title' => esc_html__('Listing Gallery', 'listdom'),
                'icon' => 'format-gallery',
                'canonical' => 'gallery',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'attributes' => [],
            ],
            'content' => [
                'title' => esc_html__('Listing Content', 'listdom'),
                'icon' => 'text-page',
                'attributes' => [],
                'canonical' => 'content',
            ],
            'video' => [
                'title' => esc_html__('Listing Video', 'listdom'),
                'icon' => 'video-alt3',
                'attributes' => [],
                'canonical' => 'video',
            ],
            'embeds' => [
                'title' => esc_html__('Listing Embeds', 'listdom'),
                'icon' => 'embed-generic',
                'attributes' => [],
                'canonical' => 'embeds',
            ],
            'faqs' => [
                'title' => esc_html__('Listing FAQs', 'listdom'),
                'icon' => 'editor-help',
                'attributes' => [],
                'canonical' => 'faq',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
            ],
            'categories' => [
                'title' => esc_html__('Listing Categories', 'listdom'),
                'icon' => 'category',
                'attributes' => [],
                'canonical' => 'categories',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => 'color_',
            ],
            'locations' => [
                'title' => esc_html__('Listing Locations', 'listdom'),
                'icon' => 'location',
                'attributes' => [],
                'canonical' => 'locations',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => 'icon',
            ],
            'tags' => [
                'title' => esc_html__('Listing Tags', 'listdom'),
                'icon' => 'tag',
                'attributes' => [],
                'canonical' => 'tags',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
            ],
            'labels' => [
                'title' => esc_html__('Listing Labels', 'listdom'),
                'icon' => 'tag',
                'attributes' => [],
                'canonical' => 'labels',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
            ],
            'features' => [
                'title' => esc_html__('Listing Features', 'listdom'),
                'icon' => 'yes-alt',
                'attributes' => [],
                'canonical' => 'features',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
            ],
            'attributes' => [
                'title' => esc_html__('Listing Attributes', 'listdom'),
                'icon' => 'list-view',
                'canonical' => 'attributes',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'attributes' => [],
            ],
            'price' => [
                'title' => esc_html__('Listing Price', 'listdom'),
                'icon' => 'money-alt',
                'attributes' => [],
                'canonical' => 'price',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => '',
            ],
            'price-class' => [
                'title' => esc_html__('Listing Price Class', 'listdom'),
                'icon' => 'money-alt',
                'attributes' => [],
                'canonical' => 'pc',
            ],
            'availability' => [
                'title' => esc_html__('Listing Availability', 'listdom'),
                'icon' => 'clock',
                'canonical' => 'availability',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'attributes' => [],
            ],
            'remark' => [
                'title' => esc_html__('Listing Remark', 'listdom'),
                'icon' => 'format-chat',
                'attributes' => [],
                'canonical' => 'remark',
            ],
            'rate' => [
                'title' => esc_html__('Listing Rate', 'listdom'),
                'icon' => 'star-filled',
                'attributes' => [],
                'canonical' => 'rate',
            ],
            'contact' => [
                'title' => esc_html__('Listing Contact', 'listdom'),
                'icon' => 'email',
                'canonical' => 'contact',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => '',
                'attributes' => [],
            ],
            'contact-item' => [
                'title' => esc_html__('Contact Item', 'listdom'),
                'icon' => 'email',
                'canonical' => 'contactitem',
                'attributes' => [],
            ],
            'owner' => [
                'title' => esc_html__('Listing Owner', 'listdom'),
                'icon' => 'admin-users',
                'canonical' => 'owner',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => '',
                'attributes' => [],
            ],
            'abuse' => [
                'title' => esc_html__('Report Abuse', 'listdom'),
                'icon' => 'warning',
                'canonical' => 'abuse',
                'attributes' => [],
            ],
            'map' => [
                'title' => esc_html__('Listing Map', 'listdom'),
                'icon' => 'location-alt',
                'canonical' => 'map',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => '',
                'attributes' => [],
            ],
            'direction' => [
                'title' => esc_html__('Listing Direction', 'listdom'),
                'icon' => 'location',
                'canonical' => 'direction',
                'historical' => true,
                'canonicalSelection' => 'functional_with_history',
                'contentPrefix' => '',
                'attributes' => [],
            ],
            'breadcrumb' => [
                'title' => esc_html__('Listing Breadcrumb', 'listdom'),
                'icon' => 'admin-links',
                'attributes' => [],
                'canonical' => 'breadcrumb',
            ],
            'share' => [
                'title' => esc_html__('Listing Share', 'listdom'),
                'icon' => 'share',
                'attributes' => [],
                'canonical' => 'share',
            ],
            'back-button' => [
                'title' => esc_html__('Listing Back Button', 'listdom'),
                'icon' => 'undo',
                'attributes' => [],
                'canonical' => 'backbutton',
            ],
            'cta' => [
                'title' => esc_html__('Call to Action', 'listdom'),
                'icon' => 'megaphone',
                'attributes' => [],
                'canonical' => 'cta',
            ],
            'related' => [
                'title' => esc_html__('Related Listings', 'listdom'),
                'icon' => 'networking',
                'attributes' => [],
                'canonical' => 'related',
            ],
        ] as $kind => $settings)
        {
            $block = [
                'name' => 'listdom/listing-' . $kind,
                'title' => $settings['title'],
                'icon' => $settings['icon'],
                'category' => 'listdom-single-listing',
                'attributes' => $settings['attributes'] + ['anchor' => ['type' => 'string']],
                'supports' => $supports,
                'render_callback' => [LSD_Integrations_Blockeditor_Elements::class, str_replace('-', '_', $kind)],
                'editor_style' => 'lsd-blockeditor',
                'editor_dependencies' => ['lsd-blockeditor-listing'],
                'editor' => [
                    'type' => 'listing',
                    'kind' => $kind,
                    'controls' => $settings['controls'] ?? [],
                    'panel' => esc_html__('Listing', 'listdom'),
                    'linkMethod' => esc_html__('Link Method', 'listdom'),
                    'imageSize' => esc_html__('Image Size', 'listdom'),
                    'imageSizes' => array_merge([['label' => esc_html__('Full Size', 'listdom'), 'value' => 'full']], array_map(function ($size)
                    {
                        return ['label' => $size, 'value' => $size];
                    }, get_intermediate_image_sizes())),
                    'galleryStyle' => esc_html__('Gallery Layout', 'listdom'),
                    'galleryStyles' => [
                        ['label' => esc_html__('List', 'listdom'), 'value' => 'list'],
                        ['label' => esc_html__('Slider', 'listdom'), 'value' => 'slider'],
                        ['label' => esc_html__('Linear Gallery', 'listdom'), 'value' => 'linear'],
                    ],
                    'lightbox' => esc_html__('Image Lightbox', 'listdom'),
                    'includeThumbnail' => esc_html__('Include Featured Image', 'listdom'),
                    'imageLimit' => esc_html__('Number of Images', 'listdom'),
                    'autoplay' => esc_html__('Autoplay', 'listdom'),
                    'thumbnailStatus' => esc_html__('Thumbnails', 'listdom'),
                    'thumbnailStatuses' => [
                        ['label' => esc_html__('On the Image', 'listdom'), 'value' => 'image'],
                        ['label' => esc_html__('List', 'listdom'), 'value' => 'list'],
                        ['label' => esc_html__('Disabled', 'listdom'), 'value' => 'disabled'],
                    ],
                    'navigationMethod' => esc_html__('Navigation', 'listdom'),
                    'navigationMethods' => [
                        ['label' => esc_html__('Dots', 'listdom'), 'value' => 'dots'],
                        ['label' => esc_html__('Arrows', 'listdom'), 'value' => 'nav'],
                        ['label' => esc_html__('Disabled', 'listdom'), 'value' => 'disabled'],
                    ],
                    'autoHeight' => esc_html__('Auto Height', 'listdom'),
                    'loop' => esc_html__('Loop', 'listdom'),
                    'faqLimit' => esc_html__('Question Count (0 for all)', 'listdom'),
                    'empty' => esc_html__('This listing has no content for this block.', 'listdom'),
                    'linkMethods' => $kind === 'gallery' ? $this->listing_link_methods() : [],
                    'previewUnavailable' => esc_html__('Preview is unavailable in this WordPress version.', 'listdom'),
                ],
            ];
            // Attach each migrated block to its canonical definition and existing wrapper.
            if (!empty($settings['canonical']))
            {
                $block['canonicalStyleAttachment'] = 'existing';
                $block['canonicalBreakpoints'] = ['tablet' => 1024, 'phone' => 768];
                $block = (new LSD_Controls_Generator_Gutenberg(LSD_Controls::registry()))->attach($settings['canonical'], $block);
            }
            $blocks[] = $block;
        }

        return $blocks;
    }

    private function listing_link_methods(): array
    {
        $methods = [];
        foreach (LSD_Base::get_listing_link_methods() as $value => $label)
        {
            $methods[] = ['label' => $label, 'value' => $value];
        }

        return $methods;
    }

    public function should_include($include)
    {
        $screen = get_current_screen();
        if ($screen && method_exists($screen, 'is_block_editor') && $screen->is_block_editor()) $include = true;

        return $include;
    }

    public function layout_page($status): bool
    {
        if ($status || is_admin()) return (bool) $status;

        $names = array_fill_keys(array_keys($this->registry->blocks()), true);
        if (!$names) return false;

        $seen = [];
        $post = get_post();
        if ($post instanceof WP_Post && $this->content_has_registered_block($post->post_content, $names, $seen)) return true;

        // WordPress resolves the active block template before wp_head.
        global $_wp_current_template_content;
        if (is_string($_wp_current_template_content) && $this->content_has_registered_block($_wp_current_template_content, $names, $seen)) return true;

        return $this->block_widgets_have_registered_block($names, $seen);
    }

    private function block_widgets_have_registered_block(array $names, array &$seen): bool
    {
        $widgets = get_option('widget_block', []);
        if (!is_array($widgets) || !$widgets) return false;

        // Block widgets render after wp_head, so inspect active sidebars before assets are printed.
        foreach (wp_get_sidebars_widgets() as $sidebar => $ids)
        {
            if ($sidebar === 'wp_inactive_widgets' || strpos($sidebar, 'orphaned_widgets') === 0 || !is_array($ids)) continue;

            foreach ($ids as $widget)
            {
                if (strpos($widget, 'block-') !== 0) continue;

                $number = (int) substr($widget, 6);
                $content = $widgets[$number]['content'] ?? '';
                if (is_string($content) && $this->content_has_registered_block($content, $names, $seen)) return true;
            }
        }

        return false;
    }

    private function content_has_registered_block(string $content, array $names, array &$seen): bool
    {
        // Shortcodes inside patterns, template parts, and block widgets also render after wp_head.
        if (preg_match('/\[(listdom(?:[-_][\w-]+)?)(\s|]|\/)/i', $content)) return true;
        if (!has_blocks($content)) return false;
        return $this->parsed_content_has_registered_block(parse_blocks($content), $names, $seen);
    }

    private function parsed_content_has_registered_block(array $blocks, array $names, array &$seen): bool
    {
        foreach ($blocks as $block)
        {
            $type = $block['blockName'] ?? '';
            $attrs = $block['attrs'] ?? [];
            if (isset($names[$type])) return true;
            if (is_string($type) && preg_match('~^listdom/shortcodes-[0-9]+$~', $type)) return true;

            if ($type === 'core/template-part' && !empty($attrs['slug']) && function_exists('get_block_templates'))
            {
                $theme = $attrs['theme'] ?? get_stylesheet();
                if ($theme === get_stylesheet())
                {
                    $id = $theme . '//' . $attrs['slug'];
                    if (!isset($seen[$id]))
                    {
                        $seen[$id] = true;
                        // Match the published customization or theme file used on the frontend.
                        foreach (get_block_templates(['slug__in' => [$attrs['slug']]], 'wp_template_part') as $part)
                        {
                            if ($part->id === $id && $this->content_has_registered_block($part->content, $names, $seen)) return true;
                        }
                    }
                }
            }
            elseif ($type === 'core/block' && !empty($attrs['ref']))
            {
                $id = 'wp_block:' . (int) $attrs['ref'];
                if (!isset($seen[$id]))
                {
                    $seen[$id] = true;
                    $pattern = get_post((int) $attrs['ref']);
                    if ($pattern instanceof WP_Post && $pattern->post_type === 'wp_block' && LSD_Integrations_Blockeditor_Layout::reusable_eligible($pattern) && $this->content_has_registered_block($pattern->post_content, $names, $seen)) return true;
                }
            }
            elseif ($type === 'core/pattern' && !empty($attrs['slug']) && class_exists('WP_Block_Patterns_Registry'))
            {
                $id = 'pattern:' . $attrs['slug'];
                if (!isset($seen[$id]))
                {
                    $seen[$id] = true;
                    $pattern = WP_Block_Patterns_Registry::get_instance()->get_registered($attrs['slug']);
                    if (isset($pattern['content']) && $this->content_has_registered_block($pattern['content'], $names, $seen)) return true;
                }
            }

            if (!empty($block['innerBlocks']) && $this->parsed_content_has_registered_block($block['innerBlocks'], $names, $seen)) return true;
        }

        return false;
    }

    public function legacy_shortcode($content, $block): string
    {
        $name = $block['blockName'] ?? '';
        if (!is_string($name) || !preg_match('~^listdom/shortcodes-[0-9]+$~', $name)) return $content;

        // The old block saved its layout ID in the shortcode, never in the numeric block name.
        $saved = $block['innerHTML'] ?? '';
        if (!is_string($saved)) return $content;

        $id = LSD_Integrations_Blockeditor_Layout::legacy_id($saved);
        if (!$id) return $content;

        $layout = get_post($id);
        if (!LSD_Integrations_Blockeditor_Layout::eligible($layout)) return '';

        $styles_before = wp_styles()->queue;
        $html = do_shortcode('[listdom id="' . $id . '"]');
        return LSD_Integrations_Blockeditor_Assets::frontend($styles_before) . $html;
    }

    private function legacy_blocks(string $content): array
    {
        $names = [];
        $seen = [];
        foreach (parse_blocks($content) as $block) $this->collect_legacy_blocks($block, $names, $seen);
        return array_keys($names);
    }

    private function collect_legacy_blocks(array $block, array &$names, array &$seen): void
    {
        $name = $block['blockName'] ?? '';
        if (is_string($name) && preg_match('~^listdom/shortcodes-[0-9]+$~', $name)) $names[$name] = true;

        if ($name === 'core/block' && !empty($block['attrs']['ref']))
        {
            $id = absint($block['attrs']['ref']);
            if ($id && !isset($seen[$id]))
            {
                $seen[$id] = true;
                $pattern = get_post($id);
                if ($pattern instanceof WP_Post && $pattern->post_type === 'wp_block' && LSD_Integrations_Blockeditor_Layout::reusable_eligible($pattern))
                {
                    foreach (parse_blocks($pattern->post_content) as $inner) $this->collect_legacy_blocks($inner, $names, $seen);
                }
            }
        }

        foreach ($block['innerBlocks'] ?? [] as $inner) $this->collect_legacy_blocks($inner, $names, $seen);
    }

    private function editor_legacy_blocks(): array
    {
        $names = [];
        if (isset($GLOBALS['post']) && $GLOBALS['post'] instanceof WP_Post)
        {
            foreach ($this->legacy_blocks($GLOBALS['post']->post_content) as $name) $names[$name] = true;
        }

        $screen = get_current_screen();
        if (!$screen) return array_keys($names);

        if ($screen->id === 'site-editor')
        {
            // Site Editor entities are fetched later by JavaScript, so register their saved names first.
            global $wpdb;
            $like = '%' . $wpdb->esc_like('<!-- wp:listdom/shortcodes-') . '%';
            $contents = $wpdb->get_col($wpdb->prepare("SELECT post_content FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_status NOT IN ('trash', 'auto-draft') AND post_type != 'revision'", $like));
            foreach ($contents as $content)
            {
                foreach ($this->legacy_blocks($content) as $name) $names[$name] = true;
            }

            if (function_exists('get_block_templates'))
            {
                foreach (['wp_template', 'wp_template_part'] as $type)
                {
                    foreach (get_block_templates([], $type) as $template)
                    {
                        foreach ($this->legacy_blocks($template->content) as $name) $names[$name] = true;
                    }
                }
            }
        }
        elseif ($screen->id === 'widgets')
        {
            foreach (get_option('widget_block', []) as $widget)
            {
                if (!is_array($widget) || !isset($widget['content']) || !is_string($widget['content'])) continue;
                foreach ($this->legacy_blocks($widget['content']) as $name) $names[$name] = true;
            }
        }

        return array_keys($names);
    }

    public function assets(): void
    {
        LSD_Assets::select2();
        LSD_Assets::nouislider();

        $dependencies = ['wp-blocks', 'wp-element', 'wp-hooks'];
        $editor_handle = wp_script_is('wp-block-editor', 'registered') ? 'wp-block-editor' : 'wp-editor';
        $dependencies[] = $editor_handle;

        $layout_dependencies = ['wp-element', 'wp-components', 'wp-hooks', $editor_handle];
        if (wp_script_is('wp-server-side-render', 'registered')) $layout_dependencies[] = 'wp-server-side-render';

        wp_register_script(
            'lsd-blockeditor-layout',
            $this->lsd_asset_url('js/blockeditor-layout.min.js'),
            $layout_dependencies,
            LSD_Assets::version(),
            true
        );

        $listing_dependencies = ['wp-element', 'wp-components', 'wp-hooks', 'wp-data', $editor_handle];
        if (wp_script_is('wp-server-side-render', 'registered')) $listing_dependencies[] = 'wp-server-side-render';
        wp_register_script(
            'lsd-blockeditor-listing',
            $this->lsd_asset_url('js/blockeditor-listing.min.js'),
            $listing_dependencies,
            LSD_Assets::version(),
            true
        );

        $app_dependencies = ['jquery', 'select2', 'no-ui-slider', 'wp-element', 'wp-components', 'wp-hooks', 'wp-api-fetch', $editor_handle];
        if (wp_script_is('wp-server-side-render', 'registered')) $app_dependencies[] = 'wp-server-side-render';
        wp_register_script(
            'lsd-blockeditor-app',
            $this->lsd_asset_url('js/blockeditor-app.min.js'),
            $app_dependencies,
            LSD_Assets::version(),
            true
        );

        foreach ($this->registry->editor_dependencies() as $handle) $dependencies[] = $handle;

        // Include Listdom Block Dependencies
        wp_enqueue_script(
            'lsd-blockeditor',
            $this->lsd_asset_url('js/blockeditor.min.js'),
            array_unique($dependencies),
            LSD_Assets::version(),
            true
        );

        $shortcodes = $this->getShortcodes(true);

        // Keep the data exposed to existing editor integrations.
        wp_localize_script('lsd-blockeditor', 'lsd', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'shortcodes' => $shortcodes,
        ]);

        wp_localize_script('lsd-blockeditor', 'lsdBlockEditor', [
            'blocks' => $this->registry->editor_blocks(),
            'shortcodes' => $shortcodes,
            'legacyBlocks' => $this->editor_legacy_blocks(),
            'legacyTitle' => esc_html__('Listdom Shortcode', 'listdom'),
            'canonicalAdd' => esc_html__('Add', 'listdom'),
            'canonicalRemove' => esc_html__('Remove', 'listdom'),
            'canonicalClear' => esc_html__('Clear', 'listdom'),
            'canonicalDevices' => [
                'desktop' => esc_html__('Desktop', 'listdom'),
                'tablet' => esc_html__('Tablet', 'listdom'),
                'phone' => esc_html__('Phone', 'listdom'),
            ],
            'canonicalStates' => [
                'normal' => esc_html__('Normal', 'listdom'),
                'hover' => esc_html__('Hover', 'listdom'),
            ],
        ]);

    }

    public function editor_routes(): void
    {
        register_rest_route('listdom/v1', '/block-searches', [
            'methods' => 'GET',
            'callback' => [LSD_Integrations_Blockeditor_Application::class, 'searches'],
            'permission_callback' => function () { return current_user_can('edit_posts') || current_user_can('edit_theme_options'); },
        ]);
    }

    public function content_assets(): void
    {
        if (!is_admin()) return;

        // Native previews need the same frontend assets as the published blocks.
        (new LSD_Assets())->site(true);
        LSD_Assets::map();

        wp_enqueue_style('lsd-blockeditor');
    }

    public function enable_be($args)
    {
        if (!empty($this->settings['blockeditor_status'])) $args['show_in_rest'] = true;
        return $args;
    }
}

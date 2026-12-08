<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class FAQ_Manager {


    public static function init() {
        add_action('init', [__CLASS__, 'register_faq_cpt']);
        add_action('init', [__CLASS__, 'register_faq_block']);
        add_action('enqueue_block_editor_assets', [__CLASS__, 'enqueue_block_assets']);
        add_action('add_meta_boxes', [__CLASS__, 'add_meta_boxes']);
        add_action('save_post', [__CLASS__, 'save_faq_meta']);
        add_action('save_post_sentient_ai_faq', [__CLASS__, 'invalidate_faq_cache']);
        add_action('delete_post', [__CLASS__, 'invalidate_faq_cache']);
        add_action('admin_menu', [__CLASS__, 'move_faq_menu'], 99);
        add_action('wp_head', [__CLASS__, 'output_faq_schema']);
    }

    /**
     * Invalidate FAQ cache when posts are saved/deleted
     */
    public static function invalidate_faq_cache() {
        wp_cache_delete('sentient_ai_faqs_cache', 'sentientai');
    }

    public static function register_faq_cpt() {
        $labels = [
            'name'               => esc_html__('FAQs', 'sentient-ai'),
            'singular_name'      => esc_html__('FAQ', 'sentient-ai'),
            'add_new'            => esc_html__('Add New', 'sentient-ai'),
            'add_new_item'       => esc_html__('Add New FAQ', 'sentient-ai'),
            'edit_item'          => esc_html__('Edit FAQ', 'sentient-ai'),
            'new_item'           => esc_html__('New FAQ', 'sentient-ai'),
            'view_item'          => esc_html__('View FAQ', 'sentient-ai'),
            'search_items'       => esc_html__('Search FAQs', 'sentient-ai'),
            'not_found'          => esc_html__('No FAQs found', 'sentient-ai'),
            'not_found_in_trash' => esc_html__('No FAQs found in Trash', 'sentient-ai'),
            'menu_name'          => esc_html__('Sentient AI FAQs', 'sentient-ai'),
        ];

        $args = [
            'labels'             => $labels,
            'public'             => false,
            'show_ui'            => true,
            'show_in_menu'       => false,
            'capability_type'    => 'post',
            'hierarchical'       => false,
            'menu_icon'          => 'dashicons-editor-help',
            'supports'           => ['title', 'editor', 'custom-fields'],
            'has_archive'        => false,
            'exclude_from_search'=> true,
            'publicly_queryable' => false,
            'show_in_rest'       => true,
        ];

        register_post_type('sentient_ai_faq', $args);
    }

    public static function move_faq_menu() {
        global $submenu;
        // Remove the auto-generated top-level FAQ menu
        if (isset($submenu['edit.php?post_type=sentient_ai_faq'])) {
            unset($submenu['edit.php?post_type=sentient_ai_faq']);
        }
        // Add it under the Sentient AI parent menu
        if (isset($submenu['sentientai-assistant-settings'])) {
            $submenu['sentientai-assistant-settings'][] = [
                __('FAQs', 'sentient-ai'),
                'manage_options',
                'edit.php?post_type=sentient_ai_faq',
            ];
        }
    }

    public static function add_meta_boxes() {
        add_meta_box(
            'sentient_ai_faq_keywords',
            esc_html__('FAQ Keywords', 'sentient-ai'),
            [__CLASS__, 'render_keywords_metabox'],
            'sentient_ai_faq',
            'normal',
            'default'
        );
    }

    public static function render_keywords_metabox($post) {
        $keywords = get_post_meta($post->ID, '_sentient_ai_faq_keywords', true);
        wp_nonce_field('sentient_ai_faq_meta_nonce', 'sentient_ai_faq_nonce');
        echo '<label for="sentient_ai_faq_keywords">' . esc_html__('Enter keywords/aliases separated by commas', 'sentient-ai') . '</label>';
        echo '<input type="text" id="sentient_ai_faq_keywords" name="sentient_ai_faq_keywords" value="' . esc_attr($keywords) . '" style="width:100%;" />';
    }

    public static function save_faq_meta($post_id) {
        if (!isset($_POST['sentient_ai_faq_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sentient_ai_faq_nonce'])), 'sentient_ai_faq_meta_nonce')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['sentient_ai_faq_keywords'])) {
            $keywords = sanitize_text_field(wp_unslash($_POST['sentient_ai_faq_keywords']));
            update_post_meta($post_id, '_sentient_ai_faq_keywords', $keywords);
        }
    }

    /**
     * Register the FAQ Gutenberg block.
     */
    public static function register_faq_block() {
        if (!function_exists('register_block_type')) return;

        // Register FAQ block using block.json
        $block_json_path = SENTIENTAI_ASSISTANT_DIR . 'blocks/faq/block.json';
        if (file_exists($block_json_path)) {
            register_block_type($block_json_path, [
                'render_callback' => [__CLASS__, 'render_faq_block'],
            ]);
        }

        // Register FAQ Item block using block.json
        $item_json_path = SENTIENTAI_ASSISTANT_DIR . 'blocks/faq-item/block.json';
        if (file_exists($item_json_path)) {
            register_block_type($item_json_path, [
                'render_callback' => [__CLASS__, 'render_faq_item_block'],
            ]);
        }
    }

    /**
     * Enqueue FAQ block assets.
     */
    public static function enqueue_block_assets() {
        $block_dir = SENTIENTAI_ASSISTANT_DIR . 'blocks/faq';
        $block_url = SENTIENTAI_ASSISTANT_URL . 'blocks/faq';

        // Editor script
        wp_enqueue_script(
            'sentient-ai-faq-block',
            $block_url . '/index.js',
            ['wp-blocks', 'wp-element', 'wp-components', 'wp-data', 'wp-block-editor'],
            file_exists($block_dir . '/index.js') ? filemtime($block_dir . '/index.js') : '1.0.0',
            true
        );

        // Editor style
        wp_enqueue_style(
            'sentient-ai-faq-block-editor',
            $block_url . '/editor.css',
            [],
            file_exists($block_dir . '/editor.css') ? filemtime($block_dir . '/editor.css') : '1.0.0'
        );

        // Frontend style
        wp_enqueue_style(
            'sentient-ai-faq-block-view',
            $block_url . '/view.css',
            [],
            file_exists($block_dir . '/view.css') ? filemtime($block_dir . '/view.css') : '1.0.0'
        );

        // Frontend script
        wp_enqueue_script(
            'sentient-ai-faq-block-view',
            $block_url . '/view.js',
            [],
            file_exists($block_dir . '/view.js') ? filemtime($block_dir . '/view.js') : '1.0.0',
            true
        );
    }

    /**
     * Render FAQ block on frontend.
     *
     * @param array $attributes Block attributes.
     * @param string $content Inner blocks content.
     * @return string Rendered HTML.
     */
    public static function render_faq_block($attributes, $content) {
        $layout = $attributes['layout'] ?? 'accordion';
        $showSearch = $attributes['showSearch'] ?? false;
        $showSchema = $attributes['showSchema'] ?? true;
        $openFirst = $attributes['openFirst'] ?? false;

        $className = 'sentientai-faq-block layout-' . esc_attr($layout);
        if ($openFirst) {
            $className .= ' open-first';
        }

        $output = '<div class="' . $className . '">';

        // Search box
        if ($showSearch) {
            $output .= '<div class="sentientai-faq-search">';
            $output .= '<input type="text" placeholder="' . esc_attr__('Search FAQs...', 'sentient-ai') . '" class="sentientai-faq-search-input" data-sentientai-faq-search>';
            $output .= '</div>';
        }

        // FAQ items
        $output .= '<div class="sentientai-faq-items">';
        $output .= $content;
        $output .= '</div>';

        // Schema output (will be populated by view.js)
        if ($showSchema) {
            $output .= '<script type="application/ld+json" class="sentientai-faq-schema" data-sentientai-faq-schema></script>';
        }

        $output .= '</div>';

        return $output;
    }

    /**
     * Render FAQ item block on frontend.
     *
     * @param array $attributes Block attributes.
     * @param string $content Inner content.
     * @return string Rendered HTML.
     */
    public static function render_faq_item_block($attributes, $content) {
        // Extract question and answer from content
        preg_match('/<div class="sentientai-faq-question-text"[^>]*>(.*?)<\/div>/s', $content, $question_match);
        preg_match('/<div class="sentientai-faq-answer-content"[^>]*>(.*?)<\/div>/s', $content, $answer_match);

        $question = $question_match[1] ?? '';
        $answer = $answer_match[1] ?? '';

        $output = '<details class="sentientai-faq-item">';
        $output .= '<summary class="sentientai-faq-question">';
        $output .= '<span class="sentientai-faq-question-text">' . wp_kses_post($question) . '</span>';
        $output .= '</summary>';
        $output .= '<div class="sentientai-faq-answer">';
        $output .= '<div class="sentientai-faq-answer-content">' . wp_kses_post($answer) . '</div>';
        $output .= '</div>';
        $output .= '</details>';

        return $output;
    }

    /**
     * Output FAQPage schema in wp_head for posts with FAQ blocks.
     */
    public static function output_faq_schema() {
        if (!is_singular()) return;
        if (!get_option('sentient_ai_schema_auto_output', true)) return;

        $post_id = get_the_ID();
        $post = get_post($post_id);
        if (!$post) return;

        // Check if post content contains FAQ blocks
        if (strpos($post->post_content, 'sentientai-faq-block') === false) return;

        // Extract FAQ items from content
        $questions = [];
        
        // Parse FAQ blocks from content
        preg_match_all('/<details class="sentientai-faq-item">(.*?)<\/details>/s', $post->post_content, $matches);
        
        if (!empty($matches[1])) {
            foreach ($matches[1] as $faq_content) {
                preg_match('/<span class="sentientai-faq-question-text">(.*?)<\/span>/s', $faq_content, $q_match);
                preg_match('/<div class="sentientai-faq-answer-content">(.*?)<\/div>/s', $faq_content, $a_match);
                
                if (!empty($q_match[1]) && !empty($a_match[1])) {
                    $questions[] = [
                        'question' => wp_strip_all_tags($q_match[1]),
                        'answer' => wp_strip_all_tags($a_match[1])
                    ];
                }
            }
        }

        if (empty($questions)) return;

        // Build FAQPage schema
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => []
        ];

        foreach ($questions as $qa) {
            $schema['mainEntity'][] = [
                '@type' => 'Question',
                'name' => $qa['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $qa['answer']
                ]
            ];
        }

        // Output schema
        echo '<script type="application/ld+json">' . "\n";
        echo wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        echo "\n" . '</script>' . "\n";
    }
}

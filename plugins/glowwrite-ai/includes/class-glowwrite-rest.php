<?php
/**
 * REST API Endpoints
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GlowWrite_REST {
    /**
     * Initialize REST routes.
     */
    public static function init() {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
    }

    /**
     * Register REST API routes.
     */
    public static function register_routes() {
        register_rest_route( 'glowwrite-ai/v1', '/generate-post', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_post' ],
            'permission_callback' => [ __CLASS__, 'check_upload_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-seo', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_seo' ],
            'permission_callback' => [ __CLASS__, 'check_upload_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-outline', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_outline' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-from-outline', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_from_outline' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-toc', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_toc' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-meta', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_meta' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-product', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_product' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-social', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_social' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/rewrite', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_rewrite_content' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/upload-image', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_upload_image_from_url' ],
            'permission_callback' => [ __CLASS__, 'check_upload_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/generate-image', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_generate_featured_image' ],
            'permission_callback' => [ __CLASS__, 'check_upload_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/test-connection', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_test_connection' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );

        register_rest_route( 'glowwrite-ai/v1', '/dismiss-notice', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'glowwrite_dismiss_notice' ],
            'permission_callback' => [ __CLASS__, 'check_permission' ],
        ] );
    }

    /**
     * Permission callback for editor endpoints.
     */
    public static function check_permission() {
        return is_user_logged_in() && current_user_can( 'edit_posts' );
    }

    /**
     * Permission callback for image upload endpoints.
     */
    public static function check_upload_permission() {
        return is_user_logged_in() && current_user_can( 'edit_posts' ) && current_user_can( 'upload_files' );
    }

    /**
     * Record a successful AI generation to track growth/review triggers.
     */
    public static function record_generation() {
        $count = (int) get_option( 'glowwrite_ai_generation_count', 0 );
        update_option( 'glowwrite_ai_generation_count', $count + 1 );
    }

    /**
     * Generate full post.
     */
    public static function glowwrite_generate_post( $request ) {
        $topic             = sanitize_text_field( $request->get_param( 'topic' ) );
        $tone              = sanitize_text_field( $request->get_param( 'tone' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $topic ) ) {
            return new \WP_Error( 'missing_topic', __( 'Topic is required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $options = get_option( 'glowwrite_ai_settings' );
        if ( empty( $tone ) ) {
            $tone = isset( $options['default_tone'] ) ? $options['default_tone'] : 'professional';
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt = \GlowWrite_Prompts::get_blog_post_prompt( $topic, $tone );
        $gen_args = [ 'max_tokens' => 4000 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $result = $provider->generate( $prompt, $gen_args );

        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        $result = preg_replace( '/^```(?:html)?\s*/i', '', trim( $result ) );
        $result = preg_replace( '/\s*```$/', '', $result );

        $result = self::glowwrite_process_image_shortcodes( $result );
        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        $options     = get_option( 'glowwrite_ai_settings', [] );
        $toc_enabled = isset( $options['enable_table_of_contents'] ) ? $options['enable_table_of_contents'] === '1' : true;
        $result      = self::glowwrite_ensure_consistent_toc( $result, $toc_enabled );

        $metadata = self::glowwrite_extract_metadata( $result, $topic, '' );

        self::record_generation();

        return rest_ensure_response( [
            'success' => true,
            'content' => $result,
            'seo'     => $metadata['seo'],
            'social'  => $metadata['social'],
        ] );
    }

    /**
     * Generate SEO-targeted post.
     */
    public static function glowwrite_generate_seo( $request ) {
        $topic             = sanitize_text_field( $request->get_param( 'topic' ) );
        $keyword           = sanitize_text_field( $request->get_param( 'keyword' ) );
        $tone              = sanitize_text_field( $request->get_param( 'tone' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $topic ) || empty( $keyword ) ) {
            return new \WP_Error( 'missing_params', __( 'Topic and keyword required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $options = get_option( 'glowwrite_ai_settings' );
        if ( empty( $tone ) ) {
            $tone = isset( $options['default_tone'] ) ? $options['default_tone'] : 'professional';
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt = \GlowWrite_Prompts::get_seo_content_prompt( $topic, $keyword, $tone );
        $gen_args = [ 'max_tokens' => 4000 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $result = $provider->generate( $prompt, $gen_args );

        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        $result = preg_replace( '/^```(?:html)?\s*/i', '', trim( $result ) );
        $result = preg_replace( '/\s*```$/', '', $result );

        $result = self::glowwrite_process_image_shortcodes( $result );
        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        $toc_enabled = isset( $options['enable_table_of_contents'] ) ? $options['enable_table_of_contents'] === '1' : true;
        $result      = self::glowwrite_ensure_consistent_toc( $result, $toc_enabled );

        $metadata = self::glowwrite_extract_metadata( $result, $topic, $keyword );

        self::record_generation();

        return rest_ensure_response( [
            'success' => true,
            'content' => $result,
            'seo'     => $metadata['seo'],
            'social'  => $metadata['social'],
        ] );
    }

    /**
     * Generate SEO Titles & H2/H3 Outline.
     */
    public static function glowwrite_generate_outline( $request ) {
        $topic             = sanitize_text_field( $request->get_param( 'topic' ) );
        $tone              = sanitize_text_field( $request->get_param( 'tone' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $topic ) ) {
            return new \WP_Error( 'missing_topic', __( 'Topic is required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $options = get_option( 'glowwrite_ai_settings' );
        if ( empty( $tone ) ) {
            $tone = isset( $options['default_tone'] ) ? $options['default_tone'] : 'professional';
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt = \GlowWrite_Prompts::get_headings_and_outline_prompt( $topic, $tone );
        $gen_args = [ 'max_tokens' => 2500 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $raw_result = $provider->generate( $prompt, $gen_args );
        if ( is_wp_error( $raw_result ) ) {
            return rest_ensure_response( $raw_result );
        }

        $raw_result = preg_replace( '/^```(?:html)?\s*/i', '', trim( $raw_result ) );
        $raw_result = preg_replace( '/\s*```$/', '', $raw_result );

        // Extract title choices
        $titles = [];
        if ( preg_match( '/<!--\s*TITLES_START\s*-->(.*?)<!--\s*TITLES_END\s*-->/is', $raw_result, $title_matches ) ) {
            if ( preg_match_all( '/<li>(.*?)<\/li>/i', $title_matches[1], $li_matches ) ) {
                foreach ( $li_matches[1] as $t ) {
                    $cleaned = trim( wp_strip_all_tags( $t ) );
                    if ( ! empty( $cleaned ) ) {
                        $titles[] = $cleaned;
                    }
                }
            }
        }

        // Fallback title extraction if tag format differs
        if ( empty( $titles ) ) {
            $titles[] = $topic;
        }

        // Extract outline HTML
        $outline_html = '';
        if ( preg_match( '/<!--\s*OUTLINE_START\s*-->(.*?)<!--\s*OUTLINE_END\s*-->/is', $raw_result, $outline_matches ) ) {
            $outline_html = trim( $outline_matches[1] );
        } else {
            // Strip any titles block and use the remainder
            $clean = preg_replace( '/<!--\s*TITLES_START\s*-->.*?<!--\s*TITLES_END\s*-->/is', '', $raw_result );
            $outline_html = trim( $clean );
        }

        self::record_generation();

        return rest_ensure_response( [
            'success'       => true,
            'titles'        => $titles,
            'default_title' => ! empty( $titles[0] ) ? $titles[0] : $topic,
            'outline'       => $outline_html,
        ] );
    }

    /**
     * Generate complete article content from a Table of Contents / Outline.
     */
    public static function glowwrite_generate_from_outline( $request ) {
        $outline           = wp_kses_post( $request->get_param( 'outline' ) );
        $topic             = sanitize_text_field( $request->get_param( 'topic' ) );
        $tone              = sanitize_text_field( $request->get_param( 'tone' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $outline ) && empty( $topic ) ) {
            return new \WP_Error( 'missing_params', __( 'An outline or Table of Contents is required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $options = get_option( 'glowwrite_ai_settings' );
        if ( empty( $tone ) ) {
            $tone = isset( $options['default_tone'] ) ? $options['default_tone'] : 'professional';
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt   = \GlowWrite_Prompts::get_content_from_outline_prompt( $outline, $topic, $tone );
        $gen_args = [ 'max_tokens' => 3500 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $result = $provider->generate( $prompt, $gen_args );
        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        $result = preg_replace( '/^```(?:html)?\s*/i', '', trim( $result ) );
        $result = preg_replace( '/\s*```$/', '', $result );

        $result = self::glowwrite_process_image_shortcodes( $result );
        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        $toc_enabled = isset( $options['enable_table_of_contents'] ) ? $options['enable_table_of_contents'] === '1' : true;
        $result      = self::glowwrite_ensure_consistent_toc( $result, $toc_enabled );

        $metadata = self::glowwrite_extract_metadata( $result, $topic, '' );

        self::record_generation();

        return rest_ensure_response( [
            'success' => true,
            'content' => $result,
            'seo'     => $metadata['seo'],
            'social'  => $metadata['social'],
        ] );
    }

    /**
     * Ensure a 100% consistent Table of Contents matching the exact generated headings.
     *
     * @param string $html       Generated article HTML.
     * @param bool   $enable_toc Whether TOC is enabled.
     * @return string
     */
    public static function glowwrite_ensure_consistent_toc( $html, $enable_toc = true ) {
        if ( empty( $html ) ) {
            return $html;
        }

        // 1. Clean any truncated or dangling HTML elements at the very end
        $html = self::glowwrite_clean_truncated_html( $html );

        // 2. Remove any pre-generated/hallucinated TOC list placed before the first H2
        $first_h2_pos = stripos( $html, '<h2' );
        if ( $first_h2_pos !== false ) {
            $intro_part = substr( $html, 0, $first_h2_pos );
            $body_part  = substr( $html, $first_h2_pos );

            // Strip any existing TOC block or loose TOC unordered list
            $cleaned_intro = preg_replace( '/<div[^>]*class=[\'"][^\'"]*toc[^\'"]*[\'"][^>]*>.*?<\/div>/is', '', $intro_part );
            $cleaned_intro = preg_replace( '/<ul>(?:\s*<li><a\s+href=[\'"]#[^\'"]*[\'"][^>]*>.*?<\/a><\/li>\s*)+<\/ul>/is', '', $cleaned_intro );
            $html = $cleaned_intro . $body_part;
        }

        if ( ! $enable_toc ) {
            return $html;
        }

        // 3. Scan all existing H2 and H3 tags that were ACTUALLY generated
        $pattern = '/<h([23])([^>]*)>(.*?)<\/h\1>/i';
        if ( ! preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER ) ) {
            return $html;
        }

        $toc_items      = [];
        $used_slugs     = [];
        $processed_html = $html;

        foreach ( $matches as $index => $match ) {
            $level      = $match[1];
            $attrs      = $match[2];
            $raw_text   = $match[3];
            $clean_text = trim( wp_strip_all_tags( $raw_text ) );

            if ( empty( $clean_text ) || stripos( $clean_text, 'table of content' ) !== false ) {
                continue;
            }

            // Determine slug
            if ( preg_match( '/id=[\'"]([^\'"]+)[\'"]/i', $attrs, $id_m ) ) {
                $slug = sanitize_title_with_dashes( $id_m[1] );
            } else {
                $slug = sanitize_title_with_dashes( $clean_text );
            }

            if ( empty( $slug ) ) {
                $slug = 'section-' . ( $index + 1 );
            }

            $base_slug = $slug;
            $counter   = 1;
            while ( isset( $used_slugs[ $slug ] ) ) {
                $slug = $base_slug . '-' . $counter;
                $counter++;
            }
            $used_slugs[ $slug ] = true;

            // Ensure id is on heading tag
            if ( ! preg_match( '/id=[\'"][^\'"]+[\'"]/i', $attrs ) ) {
                $new_tag = '<h' . $level . ' id="' . esc_attr( $slug ) . '"' . $attrs . '>' . $raw_text . '</h' . $level . '>';
                $pos = strpos( $processed_html, $match[0] );
                if ( $pos !== false ) {
                    $processed_html = substr_replace( $processed_html, $new_tag, $pos, strlen( $match[0] ) );
                }
            }

            $toc_items[] = [
                'level' => $level,
                'slug'  => $slug,
                'title' => $clean_text,
            ];
        }

        if ( count( $toc_items ) < 2 ) {
            return $processed_html;
        }

        // Build the guaranteed-consistent Table of Contents HTML
        $toc_html  = "\n" . '<div class="glowwrite-toc-wrapper" style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:16px 20px; margin:24px 0;">' . "\n";
        $toc_html .= '<h4 class="glowwrite-toc-title" style="margin:0 0 10px 0; font-size:15px; font-weight:700; color:#1e293b;">📑 ' . esc_html__( 'Table of Contents', 'glowwrite-ai' ) . '</h4>' . "\n";
        $toc_html .= '<ul class="glowwrite-toc-list" style="margin:0; padding-left:20px; list-style-type:disc; font-size:13.5px; line-height:1.7;">' . "\n";

        foreach ( $toc_items as $item ) {
            $indent = $item['level'] === '3' ? ' style="margin-left:18px; list-style-type:circle;"' : '';
            $toc_html .= sprintf(
                '<li%s><a href="#%s" style="color:#4f46e5; text-decoration:none;">%s</a></li>' . "\n",
                $indent,
                esc_attr( $item['slug'] ),
                esc_html( $item['title'] )
            );
        }
        $toc_html .= '</ul>' . "\n" . '</div>' . "\n\n";

        // Insert TOC right before the first H2 tag
        $first_h2_pos = stripos( $processed_html, '<h2' );
        if ( $first_h2_pos !== false ) {
            $final_html = substr( $processed_html, 0, $first_h2_pos ) . $toc_html . substr( $processed_html, $first_h2_pos );
        } else {
            $final_html = $toc_html . $processed_html;
        }

        return $final_html;
    }

    /**
     * Clean any truncated HTML ending gracefully.
     *
     * @param string $html
     * @return string
     */
    public static function glowwrite_clean_truncated_html( $html ) {
        // Strip incomplete JSON metadata comment at end if unclosed
        $html = preg_replace( '/<!--\s*GLOWWRITE_META:(?:(?!<\/body|-->).)*$/is', '', $html );

        // If ends with unclosed tag like <p or <li or <h2, remove the dangling fragment
        $html = preg_replace( '/<[a-z0-9]+[^>]*$/i', '', $html );

        // Close any commonly unclosed tags at the end
        $open_tags = [ 'p', 'li', 'ul', 'ol', 'div', 'blockquote', 'table', 'tbody' ];
        foreach ( $open_tags as $tag ) {
            $opens  = preg_match_all( "/<{$tag}\b[^>]*>/i", $html );
            $closes = preg_match_all( "/<\/{$tag}>/i", $html );
            if ( $opens > $closes ) {
                $html .= str_repeat( "</{$tag}>", $opens - $closes );
            }
        }

        return trim( $html );
    }

    /**
     * Generate 1-Click Table of Contents.
     */
    public static function glowwrite_generate_toc( $request ) {
        $content = wp_kses_post( $request->get_param( 'content' ) );

        if ( empty( $content ) ) {
            return new \WP_Error( 'missing_content', __( 'Content is required to generate a Table of Contents.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        // Find all H2 and H3 tags
        $pattern = '/<h([23])([^>]*)>(.*?)<\/h\1>/i';
        if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
            return new \WP_Error( 'no_headings_found', __( 'No H2 or H3 subheadings found in the post. Add some headings first or generate an outline.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $toc_items    = [];
        $used_slugs   = [];
        $replacements = [];

        foreach ( $matches as $index => $match ) {
            $level      = $match[1];
            $attrs      = $match[2];
            $text       = wp_strip_all_tags( $match[3] );
            $clean_slug = sanitize_title_with_dashes( $text );

            if ( empty( $clean_slug ) ) {
                $clean_slug = 'section-' . ( $index + 1 );
            }

            // Ensure uniqueness
            $slug = $clean_slug;
            $count = 1;
            while ( isset( $used_slugs[ $slug ] ) ) {
                $slug = $clean_slug . '-' . $count;
                $count++;
            }
            $used_slugs[ $slug ] = true;

            // Preserve existing id attribute if present, or add the new id
            if ( preg_match( '/id=[\'"][^\'"]*[\'"]/i', $attrs ) ) {
                // Keep existing id
                if ( preg_match( '/id=[\'"]([^\'"]*)[\'"]/i', $attrs, $id_match ) ) {
                    $slug = $id_match[1];
                }
            } else {
                $new_attrs = ' id="' . esc_attr( $slug ) . '"' . $attrs;
                $new_tag = '<h' . $level . $new_attrs . '>' . $match[3] . '</h' . $level . '>';
                $content = substr_replace( $content, $new_tag, strpos( $content, $match[0] ), strlen( $match[0] ) );
            }

            $toc_items[] = [
                'level' => $level,
                'slug'  => $slug,
                'title' => $text,
            ];
        }

        // Build semantic TOC HTML
        $toc_html = '<div class="glowwrite-toc-wrapper" style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:16px 20px; margin:24px 0;">' . "\n";
        $toc_html .= '<h4 class="glowwrite-toc-title" style="margin:0 0 10px 0; font-size:15px; font-weight:700; color:#1e293b;">📑 ' . esc_html__( 'Table of Contents', 'glowwrite-ai' ) . '</h4>' . "\n";
        $toc_html .= '<ul class="glowwrite-toc-list" style="margin:0; padding-left:20px; list-style-type:disc; font-size:13.5px; line-height:1.7;">' . "\n";

        foreach ( $toc_items as $item ) {
            $indent_style = ( $item['level'] === '3' ) ? ' style="margin-left: 18px; list-style-type: circle;"' : '';
            $toc_html .= sprintf(
                '<li class="glowwrite-toc-item glowwrite-toc-h%s"%s><a href="#%s" style="color:#4f46e5; text-decoration:none;">%s</a></li>' . "\n",
                esc_attr( $item['level'] ),
                $indent_style,
                esc_attr( $item['slug'] ),
                esc_html( $item['title'] )
            );
        }

        $toc_html .= '</ul>' . "\n";
        $toc_html .= '</div>' . "\n";

        return rest_ensure_response( [
            'success'         => true,
            'toc_html'        => $toc_html,
            'toc_items'       => $toc_items,
            'updated_content' => $content,
        ] );
    }

    /**
     * Generate SEO meta description.
     */
    public static function glowwrite_generate_meta( $request ) {
        $title             = sanitize_text_field( $request->get_param( 'title' ) );
        $content           = wp_kses_post( $request->get_param( 'content' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $title ) && empty( $content ) ) {
            return new \WP_Error( 'missing_params', __( 'Title or content required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        if ( empty( $title ) ) {
            $title = 'Article';
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt = \GlowWrite_Prompts::get_meta_description_prompt( $title, $content );
        $gen_args = [ 'max_tokens' => 200 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $result = $provider->generate( $prompt, $gen_args );

        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        $clean_meta = trim( str_replace( [ '"', "\n", "\r" ], ' ', $result ) );
        $clean_meta = preg_replace( '/\s+/', ' ', $clean_meta );

        self::record_generation();

        return rest_ensure_response( [
            'success'    => true,
            'meta'       => $clean_meta,
            'char_count' => mb_strlen( $clean_meta ),
        ] );
    }

    /**
     * Generate product description.
     */
    public static function glowwrite_generate_product( $request ) {
        $title             = sanitize_text_field( $request->get_param( 'title' ) );
        $attributes        = sanitize_text_field( $request->get_param( 'attributes' ) );
        $type              = sanitize_text_field( $request->get_param( 'type' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $title ) ) {
            return new \WP_Error( 'missing_title', __( 'Product title required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt = \GlowWrite_Prompts::get_product_prompt( $title, $attributes, $type );
        $gen_args = [ 'max_tokens' => $type === 'short' ? 150 : 800 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $result = $provider->generate( $prompt, $gen_args );

        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        self::record_generation();

        return rest_ensure_response( [ 'success' => true, 'content' => $result ] );
    }

    /**
     * Generate social caption.
     */
    public static function glowwrite_generate_social( $request ) {
        $content           = wp_kses_post( $request->get_param( 'content' ) );
        $platform          = sanitize_text_field( $request->get_param( 'platform' ) );
        $hashtags          = sanitize_text_field( $request->get_param( 'hashtags' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $content ) || empty( $platform ) ) {
            return new \WP_Error( 'missing_params', __( 'Content and platform required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt = \GlowWrite_Prompts::get_social_prompt( $content, $platform, $hashtags );
        $gen_args = [ 'max_tokens' => 300 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $result = $provider->generate( $prompt, $gen_args );

        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        self::record_generation();

        return rest_ensure_response( [ 'success' => true, 'content' => trim( $result ) ] );
    }

    /**
     * Rewrite content.
     */
    public static function glowwrite_rewrite_content( $request ) {
        $content           = wp_kses_post( $request->get_param( 'content' ) );
        $mode              = sanitize_text_field( $request->get_param( 'mode' ) );
        $provider_override = sanitize_text_field( $request->get_param( 'provider' ) );
        $model_override    = sanitize_text_field( $request->get_param( 'model' ) );

        if ( empty( $content ) || empty( $mode ) ) {
            return new \WP_Error( 'missing_params', __( 'Content and mode required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $provider = \GlowWrite_API_Provider::get_instance( $provider_override );
        if ( is_wp_error( $provider ) ) {
            return rest_ensure_response( $provider );
        }

        $prompt = \GlowWrite_Prompts::get_rewrite_prompt( $content, $mode );
        $gen_args = [ 'max_tokens' => 2500 ];
        if ( ! empty( $model_override ) ) {
            $gen_args['model'] = $model_override;
        }

        $result = $provider->generate( $prompt, $gen_args );

        if ( is_wp_error( $result ) ) {
            return rest_ensure_response( $result );
        }

        self::record_generation();

        return rest_ensure_response( [ 'success' => true, 'content' => $result ] );
    }

    /**
     * Test API connection live.
     */
    public static function glowwrite_test_connection( $request ) {
        $provider = sanitize_text_field( $request->get_param( 'provider' ) );
        $api_key  = sanitize_text_field( $request->get_param( 'api_key' ) );
        $save     = (bool) $request->get_param( 'save' );

        if ( empty( $provider ) ) {
            return new \WP_Error( 'missing_provider', __( 'Provider name is required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        // If no key was supplied in request, read currently saved key for that provider
        if ( empty( $api_key ) && $provider !== 'pollinations' ) {
            $api_key = \GlowWrite_Settings::get_api_key( $provider );
        }

        if ( empty( $api_key ) && $provider !== 'pollinations' ) {
            return new \WP_Error( 'empty_key', __( 'Please enter an API key to test.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        // Run live ping test
        $test_provider = null;
        switch ( $provider ) {
            case 'pollinations':
                $test_provider = new \GlowWrite_API_Pollinations();
                break;
            case 'openai':
                $test_provider = new \GlowWrite_API_OpenAI( $api_key );
                break;
            case 'anthropic':
                $test_provider = new \GlowWrite_API_Anthropic( $api_key );
                break;
            case 'gemini':
                $test_provider = new \GlowWrite_API_Gemini( $api_key );
                break;
            default:
                return new \WP_Error( 'invalid_provider', __( 'Unknown AI provider.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $res = $test_provider->generate( 'Say: GlowWrite AI Connected', [ 'max_tokens' => 15 ] );

        if ( is_wp_error( $res ) ) {
            return rest_ensure_response( [
                'success' => false,
                'message' => $res->get_error_message(),
            ] );
        }

        // Optionally save key if requested and user has manage_options permission
        if ( $save && current_user_can( 'manage_options' ) ) {
            $settings = get_option( 'glowwrite_ai_settings', [] );
            if ( $provider === 'openai' ) {
                $settings['openai_api_key'] = \GlowWrite_Settings::encrypt( $api_key );
            } elseif ( $provider === 'anthropic' ) {
                $settings['anthropic_api_key'] = \GlowWrite_Settings::encrypt( $api_key );
            } elseif ( $provider === 'gemini' ) {
                $settings['gemini_api_key'] = \GlowWrite_Settings::encrypt( $api_key );
            }
            $settings['provider'] = $provider;
            update_option( 'glowwrite_ai_settings', $settings );
        }

        $provider_labels = [
            'pollinations' => 'Free Instant AI',
            'openai'       => 'OpenAI',
            'gemini'       => 'Google Gemini',
            'anthropic'    => 'Anthropic Claude',
        ];
        $display_name = isset( $provider_labels[ $provider ] ) ? $provider_labels[ $provider ] : ucfirst( $provider );

        return rest_ensure_response( [
            'success' => true,
            'message' => sprintf(
                /* translators: %s: provider name */
                __( 'Connection verified! Successfully connected to %s.', 'glowwrite-ai' ),
                esc_html( $display_name )
            ),
        ] );
    }

    /**
     * Dismiss admin notice (onboarding or review).
     */
    public static function glowwrite_dismiss_notice( $request ) {
        $notice = sanitize_text_field( $request->get_param( 'notice' ) );

        if ( $notice === 'onboarding' ) {
            update_option( 'glowwrite_ai_dismissed_onboarding', '1' );
        } elseif ( $notice === 'review' ) {
            update_option( 'glowwrite_ai_dismissed_review', '1' );
        }

        return rest_ensure_response( [ 'success' => true ] );
    }

    /**
     * Process featured image shortcode with graceful fallback to Free Instant Model (Flux).
     */
    private static function glowwrite_process_image_shortcodes( $content ) {
        $error = null;
        $processed = preg_replace_callback( '/\[FEATURED_IMAGE:\s*(.+?)\]/i', function( $matches ) use ( &$error ) {
            $desc = trim( $matches[1] );
            $desc_slug = sanitize_title_with_dashes( $desc );
            if ( empty( $desc_slug ) ) {
                $desc_slug = 'generated-image';
            }
            
            $options = get_option( 'glowwrite_ai_settings', [] );
            $image_model = ! empty( $options['image_generation_model'] ) ? $options['image_generation_model'] : 'flux';

            $body = null;

            // 1. Native OpenAI DALL-E 3 / DALL-E 2 Integration (Only if key available)
            if ( $image_model === 'dall-e-3' || $image_model === 'dall-e-2' ) {
                $openai_key = \GlowWrite_Settings::get_api_key( 'openai' );

                if ( ! empty( $openai_key ) ) {
                    $openai = new \GlowWrite_API_OpenAI( $openai_key );
                    $dalle_url = $openai->generate_image( $desc, $image_model );

                    if ( ! is_wp_error( $dalle_url ) && ! empty( $dalle_url ) ) {
                        $img_res = wp_remote_get( $dalle_url, [
                            'timeout'   => 60,
                            'sslverify' => false,
                        ] );

                        if ( ! is_wp_error( $img_res ) && wp_remote_retrieve_response_code( $img_res ) === 200 ) {
                            $body = wp_remote_retrieve_body( $img_res );
                        }
                    }
                }
                // If OpenAI key is missing or failed, gracefully fall back to free community model instead of breaking!
            }

            // 2. Free Community Models (via Pollinations)
            if ( empty( $body ) ) {
                $style_modifier = 'high quality, highly detailed';
                if ( $image_model === 'flux-anime' ) {
                    $style_modifier = 'anime illustration, clean linework, vibrant aesthetic, masterpiece';
                } elseif ( $image_model === 'flux-3d' ) {
                    $style_modifier = '3d render, octane render, smooth lighting, volumetric depth';
                } elseif ( $image_model === 'flux-realism' || $image_model === 'flux' || $image_model === 'dall-e-3' || $image_model === 'dall-e-2' ) {
                    $style_modifier = 'ultra realistic, photorealistic, high resolution, photographic, highly detailed, 8k';
                }

                $styled_prompt = $desc . ', ' . $style_modifier;
                $pollinations_model = ( $image_model === 'dall-e-3' || $image_model === 'dall-e-2' ) ? 'flux' : $image_model;

                $url = "https://image.pollinations.ai/prompt/" . urlencode( $styled_prompt ) . "?nologo=true&model=" . urlencode( $pollinations_model );

                $timeout_filter = function() { return 60; };
                $ipv4_filter = function( $handle ) { curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 ); };
                add_filter( 'http_request_timeout', $timeout_filter, 9999 );
                add_action( 'http_api_curl', $ipv4_filter, 10, 1 );

                $response = wp_remote_get( $url, [
                    'timeout'    => 60,
                    'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    'sslverify'  => false,
                ] );

                remove_action( 'http_api_curl', $ipv4_filter, 10 );

                if ( is_wp_error( $response ) && strpos( $response->get_error_message(), 'cURL error' ) !== false ) {
                    add_filter( 'use_curl_transport', '__return_false' );
                    $fallback = wp_remote_get( $url, [
                        'timeout'    => 60,
                        'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                        'sslverify'  => false,
                    ] );
                    remove_filter( 'use_curl_transport', '__return_false' );

                    if ( ! is_wp_error( $fallback ) || strpos( $fallback->get_error_message(), 'transports available' ) === false ) {
                        $response = $fallback;
                    }
                }

                remove_filter( 'http_request_timeout', $timeout_filter, 9999 );

                if ( is_wp_error( $response ) ) {
                    // Do not block post generation if image generation fails; silently skip image
                    return '';
                }

                $status_code = wp_remote_retrieve_response_code( $response );
                $body = wp_remote_retrieve_body( $response );

                if ( empty( $body ) || $status_code !== 200 || strpos( $body, '{"error"' ) !== false ) {
                    return '';
                }
            }

            require_once( ABSPATH . 'wp-admin/includes/file.php' );
            require_once( ABSPATH . 'wp-admin/includes/media.php' );
            require_once( ABSPATH . 'wp-admin/includes/image.php' );

            $filename = 'generated-image-' . time() . '.jpg';
            $upload = wp_upload_bits( $filename, null, $body );

            if ( ! empty( $upload['error'] ) ) {
                return '';
            }

            $file_path = $upload['file'];

            $file_array = [
                'name'     => basename( $file_path ),
                'tmp_name' => $file_path,
                'error'    => 0,
                'size'     => filesize( $file_path ),
            ];

            $attachment_id = media_handle_sideload( $file_array, 0 );

            if ( is_wp_error( $attachment_id ) ) {
                wp_delete_file( $file_path );
                return '';
            }

            $attachment_url = wp_get_attachment_url( $attachment_id );

            $html = "<!-- wp:image {\"id\":{$attachment_id},\"sizeSlug\":\"large\"} -->\n";
            $html .= "<figure class=\"wp-block-image size-large\"><img src=\"" . esc_url( $attachment_url ) . "\" alt=\"" . esc_attr( $desc ) . "\" class=\"wp-image-{$attachment_id}\" data-attachment-id=\"{$attachment_id}\" /></figure>\n";
            $html .= "<!-- /wp:image -->";
            return $html;
        }, $content );

        if ( is_wp_error( $error ) ) {
            return $error;
        }

        return $processed;
    }

    /**
     * Download and sideload image from URL.
     */
    public static function glowwrite_upload_image_from_url( $request ) {
        $image_url = esc_url_raw( $request->get_param( 'image_url' ) );

        if ( empty( $image_url ) ) {
            return new \WP_Error( 'missing_param', __( 'Image URL is required.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        require_once( ABSPATH . 'wp-admin/includes/file.php' );
        require_once( ABSPATH . 'wp-admin/includes/media.php' );
        require_once( ABSPATH . 'wp-admin/includes/image.php' );

        $ipv4_filter = function( $handle ) { curl_setopt( $handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4 ); };
        add_action( 'http_api_curl', $ipv4_filter, 10, 1 );

        $response = wp_remote_get( $image_url, [
            'timeout'    => 60,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/115.0.0.0 Safari/537.36',
        ] );
        
        remove_action( 'http_api_curl', $ipv4_filter, 10 );

        if ( is_wp_error( $response ) && strpos( $response->get_error_message(), 'cURL error' ) !== false ) {
            add_filter( 'use_curl_transport', '__return_false' );
            $fallback = wp_remote_get( $image_url, [
                'timeout'    => 60,
                'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/115.0.0.0 Safari/537.36',
            ] );
            remove_filter( 'use_curl_transport', '__return_false' );
            
            if ( ! is_wp_error( $fallback ) || strpos( $fallback->get_error_message(), 'transports available' ) === false ) {
                $response = $fallback;
            }
        }

        if ( is_wp_error( $response ) ) {
            $response = \GlowWrite_API_Provider::handle_connection_error( $response );
            return $response;
        }

        $body = wp_remote_retrieve_body( $response );
        $status_code = wp_remote_retrieve_response_code( $response );

        if ( empty( $body ) || $status_code !== 200 ) {
            return new \WP_Error( 'empty_image', __( 'Downloaded image is empty or invalid.', 'glowwrite-ai' ) );
        }

        $filename = 'generated-image-' . time() . '.jpg';
        $upload = wp_upload_bits( $filename, null, $body );

        if ( ! empty( $upload['error'] ) ) {
            return new \WP_Error( 'upload_failed', $upload['error'] );
        }

        $file_path = $upload['file'];

        $file_array = [
            'name'     => $filename,
            'tmp_name' => $file_path,
            'error'    => 0,
            'size'     => filesize( $file_path ),
        ];

        $attachment_id = media_handle_sideload( $file_array, 0 );

        if ( is_wp_error( $attachment_id ) ) {
            wp_delete_file( $file_path );
            return $attachment_id;
        }

        $attachment_url = wp_get_attachment_url( $attachment_id );

        return rest_ensure_response( [
            'success'        => true,
            'attachment_id'  => $attachment_id,
            'attachment_url' => $attachment_url,
        ] );
    }

    /**
     * Generate an AI featured image from prompt or title.
     */
    public static function glowwrite_generate_featured_image( $request ) {
        $prompt  = sanitize_text_field( $request->get_param( 'prompt' ) );
        $post_id = (int) $request->get_param( 'post_id' );

        if ( empty( $prompt ) && $post_id ) {
            $post = get_post( $post_id );
            if ( $post && ! empty( $post->post_title ) ) {
                $prompt = $post->post_title;
            }
        }

        if ( empty( $prompt ) ) {
            return new \WP_Error( 'missing_prompt', __( 'Please provide an image description or title.', 'glowwrite-ai' ), [ 'status' => 400 ] );
        }

        $options     = get_option( 'glowwrite_ai_settings', [] );
        $image_model = ! empty( $options['image_generation_model'] ) ? $options['image_generation_model'] : 'flux';

        $image_url = 'https://image.pollinations.ai/prompt/' . rawurlencode( $prompt ) . '?width=1200&height=630&nologo=true&model=' . rawurlencode( $image_model );

        $req = new \WP_REST_Request( 'POST', '/glowwrite-ai/v1/upload-image' );
        $req->set_param( 'image_url', $image_url );

        $upload_res = self::glowwrite_upload_image_from_url( $req );
        if ( is_wp_error( $upload_res ) ) {
            return $upload_res;
        }

        $data = $upload_res->get_data();
        $attach_id = isset( $data['attachment_id'] ) ? (int) $data['attachment_id'] : 0;
        $url       = isset( $data['attachment_url'] ) ? $data['attachment_url'] : '';

        if ( $attach_id && $post_id ) {
            set_post_thumbnail( $post_id, $attach_id );
        }

        self::record_generation();

        return rest_ensure_response( [
            'success'       => true,
            'attachment_id' => $attach_id,
            'url'           => $url,
            'message'       => __( 'Featured image generated and set successfully!', 'glowwrite-ai' ),
        ] );
    }

    /**
     * Extract SEO and social metadata from comments or content fallback.
     */
    public static function glowwrite_extract_metadata( &$content, $topic = '', $keyword = '' ) {
        $meta_data = [
            'seo' => [
                'seo_title'        => '',
                'meta_description' => '',
                'focus_keyword'    => ! empty( $keyword ) ? $keyword : $topic,
            ],
            'social' => [
                'social_title'       => '',
                'social_description' => '',
            ],
        ];

        // 1. Look for <!-- GLOWWRITE_META: ... -->
        if ( preg_match( '/<!--\s*GLOWWRITE_META:\s*(\{.*?\})\s*-->/is', $content, $matches ) ) {
            $json_str = trim( $matches[1] );
            $decoded = json_decode( $json_str, true );
            if ( is_array( $decoded ) ) {
                if ( ! empty( $decoded['seo_title'] ) ) {
                    $meta_data['seo']['seo_title'] = sanitize_text_field( $decoded['seo_title'] );
                }
                if ( ! empty( $decoded['meta_description'] ) ) {
                    $meta_data['seo']['meta_description'] = sanitize_text_field( $decoded['meta_description'] );
                }
                if ( ! empty( $decoded['focus_keyword'] ) ) {
                    $meta_data['seo']['focus_keyword'] = sanitize_text_field( $decoded['focus_keyword'] );
                }
                if ( ! empty( $decoded['social_title'] ) ) {
                    $meta_data['social']['social_title'] = sanitize_text_field( $decoded['social_title'] );
                }
                if ( ! empty( $decoded['social_description'] ) ) {
                    $meta_data['social']['social_description'] = sanitize_text_field( $decoded['social_description'] );
                }
            }
            $content = str_replace( $matches[0], '', $content );
            $content = trim( $content );
        }

        // 2. Fallbacks
        $h1_title = '';
        if ( preg_match( '/<h1[^>]*>(.*?)<\/h1>/i', $content, $h1_matches ) ) {
            $h1_title = wp_strip_all_tags( $h1_matches[1] );
        }
        $fallback_title = ! empty( $h1_title ) ? $h1_title : ( ! empty( $topic ) ? $topic : 'Article' );

        if ( empty( $meta_data['seo']['seo_title'] ) ) {
            $meta_data['seo']['seo_title'] = mb_substr( $fallback_title, 0, 60 );
        }

        if ( empty( $meta_data['social']['social_title'] ) ) {
            $meta_data['social']['social_title'] = $fallback_title;
        }

        if ( empty( $meta_data['seo']['meta_description'] ) ) {
            if ( preg_match( '/<p[^>]*>(.*?)<\/p>/is', $content, $p_matches ) ) {
                $p_text = wp_strip_all_tags( $p_matches[1] );
                $meta_data['seo']['meta_description'] = mb_substr( $p_text, 0, 155 );
            } else {
                $meta_data['seo']['meta_description'] = mb_substr( wp_strip_all_tags( $content ), 0, 155 );
            }
        }

        if ( empty( $meta_data['social']['social_description'] ) ) {
            $hashtag_slug = preg_replace( '/[^a-zA-Z0-9]/', '', ucwords( ! empty( $keyword ) ? $keyword : $topic ) );
            $meta_data['social']['social_description'] = $meta_data['seo']['meta_description'] . ( ! empty( $hashtag_slug ) ? ' #' . $hashtag_slug : '' );
        }

        return $meta_data;
    }
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

class WGBP_Image_Handler {

        private static $instance = null;

        private $options;

        public static function get_instance() {
                if ( null === self::$instance ) {
                        self::$instance = new self();
                }
                return self::$instance;
        }

        private function __construct() {
                $this->options = get_option( 'wgbp_settings', array() );
        }

        public function refresh_options() {
                $this->options = get_option( 'wgbp_settings', array() );
        }

        /**
         * Search stock image provider, download, upload to Media Library, return attachment ID.
         *
         * @param string $topic Topic title used to derive search keyword.
         * @return int|WP_Error Attachment ID or WP_Error.
         */
        public function get_featured_image( $topic ) {
                $this->refresh_options();

                // Allow Pro (or any add-on) to fully replace featured image retrieval.
                $override = apply_filters( 'wgbp_featured_image_id', null, $topic );
                if ( null !== $override ) {
                        return $override;
                }

                $image_source = $this->options['image_source'] ?? 'unsplash';
                $image_source = apply_filters( 'wgbp_pro_image_source', $image_source, $topic );

                if ( 'unsplash' === $image_source ) {
                        return $this->get_unsplash_image( $topic );
                }

                return new WP_Error( 'no_image_source', __( 'No image source configured.', 'webgears-ai-blog-publisher' ) );
        }

        /**
         * Fetch an image from Unsplash.
         *
         * @param string $topic Topic title.
         * @return int|WP_Error Attachment ID or WP_Error.
         */
        private function get_unsplash_image( $topic ) {
                $api_key = $this->options['unsplash_api_key'] ?? '';
                if ( empty( $api_key ) ) {
                        return new WP_Error( 'no_unsplash_key', __( 'Unsplash API key is not configured.', 'webgears-ai-blog-publisher' ) );
                }

                $keyword = $this->get_image_keywords( $topic );
                $page    = wp_rand( 1, 3 );
                $args    = array(
                        'query'       => rawurlencode( $keyword ),
                        'per_page'    => 30,
                        'page'        => $page,
                        'orientation' => 'landscape',
                );

                $response = wp_remote_get(
                        add_query_arg( $args, 'https://api.unsplash.com/search/photos' ),
                        array(
                                'timeout' => 15,
                                'headers' => array( 'Authorization' => 'Client-ID ' . $api_key ),
                        )
                );

                if ( is_wp_error( $response ) ) {
                        return $response;
                }

                $status_code = wp_remote_retrieve_response_code( $response );
                if ( $status_code !== 200 ) {
                        return new WP_Error(
                                'unsplash_error',
                                sprintf(
                                        /* translators: %d: HTTP status code */
                                        __( 'Unsplash API error: %d', 'webgears-ai-blog-publisher' ),
                                        $status_code
                                )
                        );
                }

                $data    = json_decode( wp_remote_retrieve_body( $response ), true );
                $results = $data['results'] ?? array();

                // If the random page returned nothing, retry with page 1.
                if ( empty( $results ) && $page > 1 ) {
                        $args['page'] = 1;
                        $retry = wp_remote_get(
                                add_query_arg( $args, 'https://api.unsplash.com/search/photos' ),
                                array(
                                        'timeout' => 15,
                                        'headers' => array( 'Authorization' => 'Client-ID ' . $api_key ),
                                )
                        );
                        if ( ! is_wp_error( $retry ) && 200 === wp_remote_retrieve_response_code( $retry ) ) {
                                $data    = json_decode( wp_remote_retrieve_body( $retry ), true );
                                $results = $data['results'] ?? array();
                        }
                }

                if ( empty( $results ) ) {
                        return new WP_Error( 'no_unsplash_results', __( 'No Unsplash images found for this topic.', 'webgears-ai-blog-publisher' ) );
                }

                $photo      = $this->select_from_pool( $results, $keyword, 'unsplash' );
                $image_url  = $photo['urls']['regular'] ?? '';
                $image_desc = sanitize_text_field( $photo['alt_description'] ?? $keyword );

                if ( empty( $image_url ) ) {
                        return new WP_Error( 'no_image_url', __( 'Could not get Unsplash image URL.', 'webgears-ai-blog-publisher' ) );
                }

                return $this->download_and_attach_image( $image_url, $image_desc, $topic );
        }

        /**
         * Download a remote image and attach it to the Media Library.
         *
         * @param string $image_url  Remote image URL.
         * @param string $image_desc Image description / alt text.
         * @param string $topic      Topic title for the attachment title.
         * @param int    $index      Image index (1-based) for SEO template placeholders.
         * @return int|WP_Error Attachment ID or WP_Error.
         */
        public function download_and_attach_image( $image_url, $image_desc, $topic, $index = 1 ) {
                if ( ! function_exists( 'media_handle_sideload' ) ) {
                        require_once ABSPATH . 'wp-admin/includes/media.php';
                        require_once ABSPATH . 'wp-admin/includes/file.php';
                        require_once ABSPATH . 'wp-admin/includes/image.php';
                }

                $tmp_file = download_url( $image_url );
                if ( is_wp_error( $tmp_file ) ) {
                        return $tmp_file;
                }

                $file_array = array(
                        'name'     => sanitize_file_name( $topic . '.jpg' ),
                        'tmp_name' => $tmp_file,
                );

                $context = array(
                        'topic'       => $topic,
                        'index'       => $index,
                        'description' => $image_desc,
                );

                /**
                 * Filter attachment metadata before sideload.
                 * Pro can hook this to apply SEO templates for ALT, title, and caption.
                 *
                 * @param array $args    Default metadata: post_title, post_content, post_excerpt, alt.
                 * @param array $context Context: topic, index, description.
                 */
                $args = apply_filters(
                        'wgbp_image_attachment_args',
                        array(
                                'post_title'   => sanitize_text_field( $topic ),
                                'post_content' => sanitize_text_field( $image_desc ),
                                'post_excerpt' => sanitize_text_field( $image_desc ),
                                'alt'          => sanitize_text_field( $image_desc ),
                        ),
                        $context
                );

                $attachment_id = media_handle_sideload(
                        $file_array,
                        0,
                        sanitize_text_field( $topic ),
                        array(
                                'post_title'   => $args['post_title'],
                                'post_content' => $args['post_content'],
                                'post_excerpt' => $args['post_excerpt'],
                        )
                );

                if ( file_exists( $tmp_file ) ) {
                        wp_delete_file( $tmp_file );
                }

                if ( is_wp_error( $attachment_id ) ) {
                        return $attachment_id;
                }

                update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $args['alt'] ) );

                return $attachment_id;
        }

        /**
         * Select one item from a pool of results, respecting the configured image selection mode.
         *
         * In Random mode (default) picks a random item via array_rand().
         * In Sequential mode cycles through a shuffled queue stored in a transient keyed to
         * keyword + source. Resets when exhausted or after 1 hour.
         *
         * @param array  $pool    Non-empty array of result items from the stock API.
         * @param string $keyword Search keyword used for this query.
         * @param string $source  Source identifier ('unsplash', 'pexels', …).
         * @return mixed One element from $pool.
         */
        private function select_from_pool( $pool, $keyword, $source ) {
                $mode = $this->options['image_selection_mode'] ?? 'random';

                if ( 'sequential' !== $mode || empty( $pool ) ) {
                        return $pool[ array_rand( $pool ) ];
                }

                $transient_key = 'wgbp_seq_' . md5( $keyword . '_' . $source );
                $queue         = get_transient( $transient_key );

                if ( empty( $queue ) || ! is_array( $queue ) ) {
                        $queue = $pool;
                        shuffle( $queue );
                }

                $selected = array_shift( $queue );

                if ( ! empty( $queue ) ) {
                        set_transient( $transient_key, $queue, HOUR_IN_SECONDS );
                } else {
                        delete_transient( $transient_key );
                }

                return $selected;
        }

        /**
         * Get image search keyword for the given topic, respecting the configured keyword mode.
         *
         * Modes:
         *  - title  (default) : stop-word removal, first 3 meaningful words
         *  - custom            : random keyword from comma-separated list in settings
         *  - ai                : the chosen AI service (OpenAI or Gemini) extracts 2-3 visual keywords
         *
         * @param string $topic Post topic / title.
         * @return string Keyword string for stock photo search.
         */
        public function get_image_keywords( $topic ) {
                $mode    = $this->options['image_keyword_mode'] ?? 'title';
                $keyword = '';

                if ( 'custom' === $mode ) {
                        $custom = $this->options['custom_image_keywords'] ?? '';
                        if ( ! empty( $custom ) ) {
                                $items = array_values( array_filter( array_map( 'trim', explode( ',', $custom ) ) ) );
                                if ( ! empty( $items ) ) {
                                        $keyword = $items[ array_rand( $items ) ];
                                }
                        }
                        if ( empty( $keyword ) ) {
                                // No custom keywords configured: fall back to "From title" (the Images tab warns about this).
                                $keyword = $this->extract_keyword( $topic );
                        }
                } elseif ( 'ai' === $mode ) {
                        $keyword = $this->ai_translate_keywords( $topic );
                } else {
                        /*
                         * "From title" mode. If the topic contains non-ASCII characters
                         * (e.g. Cyrillic, Bulgarian) the stop-word filter is useless and
                         * Unsplash / Pexels will return no results.
                         * Auto-upgrade to AI translation when the chosen AI service has a key.
                         */
                        $has_non_ascii = (bool) preg_match( '/[^\x00-\x7F]/', $topic );
                        $has_api_key   = WGBP_AI::has_key( $this->options );

                        if ( $has_non_ascii && $has_api_key ) {
                                $keyword = $this->ai_translate_keywords( $topic );
                        } else {
                                $keyword = $this->extract_keyword( $topic );
                        }
                }

                /**
                 * Allow Pro or other add-ons to override the final keyword string.
                 *
                 * @param string $keyword Computed keyword.
                 * @param string $topic   Original topic/title.
                 * @param string $mode    Keyword mode that was used (title|custom|ai).
                 */
                return (string) apply_filters( 'wgbp_image_keywords', $keyword, $topic, $mode );
        }

        /**
         * Ask the chosen AI service (OpenAI or Gemini) for 2-3 visual stock-photo keywords
         * in English. Falls back to stop-word extraction if there is no key or the call fails.
         *
         * @param string $topic Post topic / title.
         * @return string Comma-separated keyword string.
         */
        private function ai_translate_keywords( $topic ) {
                if ( ! WGBP_AI::has_key( $this->options ) ) {
                        return $this->extract_keyword( $topic );
                }

                $prompt = 'Translate the following text to English and extract 2-3 visual keywords suitable for stock photo search. Return only the keywords separated by commas, nothing else: ' . $topic;

                $result = WGBP_AI::complete(
                        'You are a translator and keyword extractor. Return only keywords, no explanations.',
                        $prompt,
                        array(
                                'max_tokens'  => 100,
                                // Gemini models think before they answer; 100 tokens would not be enough.
                                'min_tokens'  => 2048,
                                'temperature' => 0.3,
                                'timeout'     => 30,
                                'retries'     => 0,
                                // OpenAI thinking models are swapped for a fast regular model here.
                                'fast'        => true,
                        ),
                        $this->options
                );

                if ( is_wp_error( $result ) ) {
                        return $this->extract_keyword( $topic );
                }

                $keywords = sanitize_text_field( $result['content'] );
                return '' !== $keywords ? $keywords : $this->extract_keyword( $topic );
        }

        /**
         * Extract a clean keyword from a topic title using stop-word filtering.
         *
         * @param string $topic Topic title.
         * @return string Keyword for image search.
         */
        private function extract_keyword( $topic ) {
                // Non-ASCII topic (e.g. Cyrillic): English stop-word filtering is meaningless.
                // Return a transliterated slug so at least the search makes sense.
                if ( preg_match( '/[^\x00-\x7F]/', $topic ) ) {
                        $slug = sanitize_title( $topic ); // WP transliterates Cyrillic → Latin slug.
                        return ! empty( $slug ) ? str_replace( '-', ' ', $slug ) : 'nature';
                }

                $stop_words = array( 'how', 'to', 'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'for', 'with', 'about', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could', 'should', 'may', 'might', 'of', 'from', 'by', 'as', 'into', 'through', 'during', 'before', 'after', 'above', 'below', 'up', 'down', 'out', 'off', 'over', 'under', 'again' );

                $words    = explode( ' ', strtolower( $topic ) );
                $keywords = array_filter(
                        $words,
                        function ( $word ) use ( $stop_words ) {
                                return strlen( $word ) > 2 && ! in_array( $word, $stop_words, true );
                        }
                );

                $keyword = implode( ' ', array_slice( $keywords, 0, 3 ) );

                if ( empty( $keyword ) ) {
                        $keyword = sanitize_title( $topic );
                }

                return $keyword ?: 'nature';
        }
}

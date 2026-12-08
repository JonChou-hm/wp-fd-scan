<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Frontend' ) ) {
    class Wpcsq_Frontend {
        protected static $instance = null;

        public static function instance() {
            if ( is_null( self::$instance ) ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        function __construct() {
            add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
            add_shortcode( 'wpcsq_quiz', [ $this, 'shortcode_quiz' ] );
            add_shortcode( 'wpcsq_finder', [ $this, 'shortcode_quiz' ] );
            add_shortcode( 'wpcsq_btn', [ $this, 'shortcode_btn' ] );

            // AJAX handlers
            add_action( 'wp_ajax_wpcsq_submit_quiz', [ $this, 'ajax_submit_quiz' ] );
            add_action( 'wp_ajax_nopriv_wpcsq_submit_quiz', [ $this, 'ajax_submit_quiz' ] );
            add_action( 'wp_ajax_wpcsq_start_quiz', [ $this, 'ajax_start_quiz' ] );
            add_action( 'wp_ajax_nopriv_wpcsq_start_quiz', [ $this, 'ajax_start_quiz' ] );
            add_action( 'wp_ajax_wpcsq_load_quiz_popup', [ $this, 'ajax_load_quiz_popup' ] );
            add_action( 'wp_ajax_nopriv_wpcsq_load_quiz_popup', [ $this, 'ajax_load_quiz_popup' ] );
            add_action( 'wp_ajax_wpcsq_track_conversion', [ $this, 'ajax_track_conversion' ] );
            add_action( 'wp_ajax_nopriv_wpcsq_track_conversion', [ $this, 'ajax_track_conversion' ] );
            add_action( 'wp_ajax_wpcsq_track_step', [ $this, 'ajax_track_step' ] );
            add_action( 'wp_ajax_nopriv_wpcsq_track_step', [ $this, 'ajax_track_step' ] );

            // Track quiz referral from product page links
            add_action( 'template_redirect', [ $this, 'store_quiz_ref' ] );
            add_action( 'woocommerce_add_to_cart', [ $this, 'track_product_page_conversion' ], 10, 2 );

            // Tag cart items with quiz origin
            add_filter( 'woocommerce_add_cart_item_data', [ $this, 'tag_cart_item_quiz_origin' ], 10, 2 );

            // Validate quiz coupon
            add_filter( 'woocommerce_coupon_is_valid', [ $this, 'validate_quiz_coupon' ], 10, 3 );

            // Floating button entry point
            add_action( 'wp_footer', [ $this, 'render_floating_button' ] );

            // Dynamic popup container
            add_action( 'wp_footer', [ $this, 'render_popup_container' ] );
        }

        function enqueue_scripts() {
            wp_enqueue_style( 'wpcsq-frontend', WPCSQ_URI . 'assets/css/frontend.css', [], WPCSQ_VERSION );
            wp_enqueue_script( 'wpcsq-frontend', WPCSQ_URI . 'assets/js/frontend.js', [ 'jquery' ], WPCSQ_VERSION, true );

            wp_localize_script( 'wpcsq-frontend', 'wpcsq_vars', [
                    'ajax_url'     => admin_url( 'admin-ajax.php' ),
                    'nonce'        => wp_create_nonce( 'wpcsq_frontend' ),
                    'is_logged_in' => is_user_logged_in(),
                    'i18n'         => [
                            'loading'          => esc_html__( 'Finding your perfect match...', 'wpc-shop-quiz' ),
                            'error'            => esc_html__( 'Something went wrong. Please try again.', 'wpc-shop-quiz' ),
                            'no_results'       => esc_html__( 'No products found matching your preferences.', 'wpc-shop-quiz' ),
                            'required'         => esc_html__( 'Please select an answer to continue.', 'wpc-shop-quiz' ),
                            'next'             => esc_html__( 'Next', 'wpc-shop-quiz' ),
                            'prev'             => esc_html__( 'Back', 'wpc-shop-quiz' ),
                            'submit'           => esc_html__( 'See My Results', 'wpc-shop-quiz' ),
                            'retake'           => esc_html__( 'Retake Quiz', 'wpc-shop-quiz' ),
                            'add_all'          => esc_html__( 'Add All to Cart', 'wpc-shop-quiz' ),
                            'share'            => esc_html__( 'Share Results', 'wpc-shop-quiz' ),
                            'share_copied'     => esc_html__( 'Link copied!', 'wpc-shop-quiz' ),
                            'share_copy'       => esc_html__( 'Copy', 'wpc-shop-quiz' ),
                            'email_gate_title' => esc_html__( 'Almost there!', 'wpc-shop-quiz' ),
                            'email_gate_desc'  => esc_html__( 'Enter your email to see your personalized results.', 'wpc-shop-quiz' ),
                            'email_gate_btn'   => esc_html__( 'Show My Results', 'wpc-shop-quiz' ),
                            'skip'             => esc_html__( 'Skip (Preview only)', 'wpc-shop-quiz' ),
                            'welcome_heading'  => esc_html__( 'Find Your Perfect Product', 'wpc-shop-quiz' ),
                            'welcome_desc'     => esc_html__( 'Answer a few quick questions and we\'ll recommend the best products for you.', 'wpc-shop-quiz' ),
                            'welcome_btn'      => esc_html__( 'Start Quiz', 'wpc-shop-quiz' ),
                    ],
            ] );
        }

        /**
         * Quiz shortcode: [wpcsq_quiz id="123"]
         */
        function shortcode_quiz( $atts ) {
            $atts = shortcode_atts( [
                    'id' => 0,
            ], $atts );

            $quiz_id = absint( $atts['id'] );

            if ( ! $quiz_id ) {
                return '';
            }

            $quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz || $quiz['status'] !== 'publish' ) {
                return '';
            }

            // Check role-based access
            if ( ! $this->user_can_view_quiz( $quiz ) ) {
                return '';
            }

            ob_start();
            $this->render_quiz( $quiz );

            return ob_get_clean();
        }

        /**
         * Button shortcode: [wpcsq_btn id="123" text="Take Quiz" heading="Find Your Match"]
         * Renders a button that opens the quiz in a popup modal.
         * If heading is omitted, the button text is used as the popup heading.
         */
        function shortcode_btn( $atts ) {
            $atts = shortcode_atts( [
                    'id'      => 0,
                    'text'    => esc_html__( '🔍 Take the Quiz', 'wpc-shop-quiz' ),
                    'heading' => '',
            ], $atts );

            $quiz_id = absint( $atts['id'] );
            $heading = ! empty( $atts['heading'] ) ? $atts['heading'] : $atts['text'];

            if ( ! $quiz_id ) {
                return '';
            }

            $quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz || $quiz['status'] !== 'publish' ) {
                return '';
            }

            // Check user access
            if ( ! $this->user_can_view_quiz( $quiz ) ) {
                return '';
            }

            return sprintf(
                    '<button type="button" class="wpcsq-btn wpcsq-btn-primary wpcsq-popup-trigger" data-id="%s" data-heading="%s">%s</button>',
                    esc_attr( $quiz_id ),
                    esc_attr( $heading ),
                    esc_html( $atts['text'] )
            );
        }

        /**
         * Render the quiz HTML shell (steps loaded via JS from inline data).
         */
        public function render_quiz( $quiz ) {
            $quiz_id  = $quiz['id'];
            $settings = $quiz['settings'];
            $steps    = $quiz['steps'];

            if ( empty( $steps ) ) {
                return;
            }

            // Prepare quiz data for frontend JS
            $quiz_data = [
                    'id'       => $quiz_id,
                    'title'    => $quiz['title'],
                    'steps'    => $this->prepare_steps_for_frontend( $steps ),
                    'settings' => $settings,
            ];

            // Theme presets
            $themes = [
                    'default' => [ '#6366f1', '#8b5cf6', '#eef2ff', '#a5b4fc', '#f5f3ff' ],
                    'emerald' => [ '#10b981', '#059669', '#ecfdf5', '#6ee7b7', '#f0fdf4' ],
                    'rose'    => [ '#f43f5e', '#e11d48', '#fff1f2', '#fda4af', '#fef2f2' ],
                    'amber'   => [ '#f59e0b', '#d97706', '#fffbeb', '#fcd34d', '#fefce8' ],
                    'cyan'    => [ '#06b6d4', '#0891b2', '#ecfeff', '#67e8f9', '#f0fdfa' ],
                    'slate'   => [ '#64748b', '#475569', '#f1f5f9', '#94a3b8', '#f8fafc' ],
            ];

            $theme_key = $settings['quiz_theme'] ?? 'default';

            if ( $theme_key === 'custom' ) {
                $primary = sanitize_hex_color( $settings['quiz_primary'] ?? '#6366f1' ) ?: '#6366f1';
                $colors  = [ $primary, $primary, $primary . '1a', $primary . '80', $primary . '0d' ];
            } else {
                $colors = $themes[ $theme_key ] ?? $themes['default'];
            }

            $transition = sanitize_text_field( $settings['quiz_transition'] ?? 'slide' );

            $css_vars = sprintf(
                    '--wpcsq-primary:%s;--wpcsq-primary-dark:%s;--wpcsq-primary-bg:%s;--wpcsq-primary-border:%s;--wpcsq-primary-light:%s;',
                    $colors[0], $colors[1], $colors[2], $colors[3], $colors[4]
            );
            ?>
            <div class="wpcsq-quiz-wrapper" data-quiz-id="<?php echo esc_attr( $quiz_id ); ?>"
                 data-transition="<?php echo esc_attr( $transition ); ?>" style="<?php echo esc_attr( $css_vars ); ?>">

                <script type="application/json" class="wpcsq-quiz-data">
					<?php echo wp_json_encode( $quiz_data ); ?>



                </script>

                <!-- Quiz container — populated by JS -->
                <div class="wpcsq-quiz-container">
                    <!-- Progress bar -->
                    <div class="wpcsq-progress">
                        <div class="wpcsq-progress-bar" style="width: 0%"></div>
                        <span class="wpcsq-progress-text">0%</span>
                    </div>

                    <!-- Steps rendered here by JS -->
                    <div class="wpcsq-steps-container"></div>

                    <!-- Navigation -->
                    <div class="wpcsq-nav">
                        <button type="button" class="wpcsq-btn wpcsq-btn-prev" style="display:none;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m15 18-6-6 6-6"/>
                            </svg>
                            <?php esc_html_e( 'Back', 'wpc-shop-quiz' ); ?>
                        </button>

                        <?php if ( ( $settings['coupon_enabled'] ?? 'no' ) === 'yes' && ! empty( $settings['coupon_value'] ) ) :
                            $coupon_label = ( $settings['coupon_type'] ?? 'percent' ) === 'percent'
                                    ? $settings['coupon_value'] . '%'
                                    : wc_price( $settings['coupon_value'] );
                            ?>
                            <div class="wpcsq-coupon-incentive">
                                🎟️ <?php echo wp_kses_post( sprintf(
                                        /* translators: %s: discount amount or percentage */
                                        __( 'Complete this quiz to receive a %s discount coupon!', 'wpc-shop-quiz' ),
                                        $coupon_label
                                ) ); ?>
                            </div>
                        <?php endif; ?>

                        <button type="button" class="wpcsq-btn wpcsq-btn-next wpcsq-btn-primary">
                            <?php esc_html_e( 'Next', 'wpc-shop-quiz' ); ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m9 18 6-6-6-6"/>
                            </svg>
                        </button>
                        <button type="button" class="wpcsq-btn wpcsq-btn-submit wpcsq-btn-primary"
                                style="display:none;">
                            <?php esc_html_e( 'See My Results', 'wpc-shop-quiz' ); ?>
                        </button>
                    </div>
                </div>

                <!-- Results container — shown after quiz submit -->
                <div class="wpcsq-results-container" style="display:none;"></div>

                <!-- Loading overlay -->
                <div class="wpcsq-loading" style="display:none;">
                    <div class="wpcsq-spinner"></div>
                    <p><?php esc_html_e( 'Finding your perfect match...', 'wpc-shop-quiz' ); ?></p>
                </div>
            </div>
            <?php
        }

        /**
         * Prepare steps for frontend consumption (strip unnecessary data).
         */
        protected function prepare_steps_for_frontend( $steps ) {
            $prepared = [];

            foreach ( $steps as $step ) {
                $s = [
                        'id'       => $step['id'],
                        'question' => $step['question'],
                        'type'     => $step['type'],
                        'required' => ! empty( $step['required'] ),
                ];

                $answers = [];
                foreach ( $step['answers'] as $answer ) {
                    $a = [
                            'id'    => $answer['id'],
                            'label' => $answer['label'],
                    ];

                    if ( ! empty( $answer['image'] ) ) {
                        $a['image'] = $answer['image'];
                    }

                    $answers[] = $a;
                }

                $s['answers'] = $answers;

                // Conditional logic
                if ( ! empty( $step['conditions'] ) ) {
                    $s['conditions']         = $step['conditions'];
                    $s['condition_behavior'] = ! empty( $step['condition_behavior'] ) ? $step['condition_behavior'] : 'skip';
                }

                $prepared[] = $s;
            }

            return $prepared;
        }

        /**
         * AJAX: Start quiz (record session start).
         */
        function ajax_start_quiz() {
            check_ajax_referer( 'wpcsq_frontend', 'nonce' );

            $quiz_id = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );

            if ( ! $quiz_id ) {
                wp_send_json_error( 'Invalid quiz.' );
            }

            $quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz || ! $this->user_can_view_quiz( $quiz ) ) {
                wp_send_json_error( __( 'You do not have permission to access this quiz.', 'wpc-shop-quiz' ) );
            }

            $session_key = Wpcsq_Helper::get_session_key();
            $session_id  = Wpcsq_Analytics::record_start( $quiz_id, $session_key );

            wp_send_json_success( [ 'session_id' => $session_id ] );
        }

        /**
         * AJAX: Submit quiz answers and get results.
         */
        function ajax_submit_quiz() {
            check_ajax_referer( 'wpcsq_frontend', 'nonce' );

            $quiz_id    = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );
            $answers    = isset( $_POST['answers'] ) ? (array) map_deep( wp_unslash( $_POST['answers'] ), 'sanitize_text_field' ) : [];

            if ( ! $quiz_id || empty( $answers ) ) {
                wp_send_json_error( 'Invalid quiz data.' );
            }

            $quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz ) {
                wp_send_json_error( 'Quiz not found.' );
            }

            if ( ! $this->user_can_view_quiz( $quiz ) ) {
                wp_send_json_error( __( 'You do not have permission to access this quiz.', 'wpc-shop-quiz' ) );
            }

            // Get results
            $engine      = Wpcsq_Result_Engine::instance();
            $product_ids = $engine->get_results( $quiz_id, $answers );

            // Store recommended products in WooCommerce session
            if ( function_exists( 'WC' ) && WC()->session ) {
                if ( ! WC()->session->has_session() ) {
                    WC()->session->set_customer_session_cookie( true );
                }
                $recommended = WC()->session->get( 'wpcsq_recommended_products', [] );
                if ( ! is_array( $recommended ) ) {
                    $recommended = [];
                }
                $recommended[ $quiz_id ] = array_map( 'absint', $product_ids );
                WC()->session->set( 'wpcsq_recommended_products', $recommended );
            }

            // Detect preview mode
            $is_preview = isset( $_POST['is_preview'] ) && sanitize_text_field( wp_unslash( $_POST['is_preview'] ) ) === '1';

            // Resolve user email for coupon restriction and analytics
            $user_email = '';
            if ( is_user_logged_in() ) {
                $user_email = wp_get_current_user()->user_email;
            } elseif ( ! empty( $_POST['email'] ) ) {
                $user_email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
            }

            // Record analytics (skip in preview)
            if ( ! $is_preview ) {
                $session_key = Wpcsq_Helper::get_session_key();
                Wpcsq_Analytics::record_completion( $quiz_id, $session_key, $answers, $product_ids, $user_email );

                /**
                 * Fires when a quiz is completed.
                 *
                 * @param int $quiz_id Quiz post ID.
                 * @param string $session_key Visitor session key.
                 * @param array $answers User's answers.
                 * @param array $product_ids Recommended product IDs.
                 * @param string $user_email User email (if available).
                 */
                do_action( 'wpcsq_quiz_completed', $quiz_id, $session_key, $answers, $product_ids, $user_email );
            }

            // Generate coupon if enabled (placeholder in preview)
            $coupon_code = '';
            $settings    = $quiz['settings'];
            if ( ( $settings['coupon_enabled'] ?? 'no' ) === 'yes' && ! empty( $settings['coupon_value'] ) ) {
                if ( $is_preview ) {
                    $prefix      = strtoupper( $settings['coupon_prefix'] ?? 'QUIZ' );
                    $coupon_code = $prefix . '-XXXXXX';
                } else {
                    $coupon_code = $this->generate_coupon( $quiz_id, $settings, $product_ids, $user_email );
                }
            }

            // Render results HTML
            ob_start();
            $this->render_results( $quiz, $product_ids, $answers, $coupon_code );
            $html = ob_get_clean();

            wp_send_json_success( [
                    'html'        => $html,
                    'product_ids' => $product_ids,
                    'count'       => count( $product_ids ),
            ] );
        }

        /**
         * Render quiz results.
         */
        public function render_results( $quiz, $product_ids, $answers = [], $coupon_code = '' ) {
            $settings = $quiz['settings'];
            $heading  = ! empty( $settings['result_heading'] )
                    ? $settings['result_heading']
                    : esc_html__( 'Your Perfect Match', 'wpc-shop-quiz' );
            $desc     = ! empty( $settings['result_desc'] )
                    ? $settings['result_desc']
                    : esc_html__( 'Based on your answers, we recommend these products for you.', 'wpc-shop-quiz' );

            if ( empty( $product_ids ) ) {
                ?>
                <div class="wpcsq-no-results">
                    <div class="wpcsq-no-results-icon">🔍</div>
                    <h3><?php esc_html_e( 'No exact match found', 'wpc-shop-quiz' ); ?></h3>
                    <p><?php esc_html_e( 'Try adjusting your preferences or browse our full catalog.', 'wpc-shop-quiz' ); ?></p>
                    <div class="wpcsq-results-actions" style="justify-content: center; margin-top: 24px;">
                        <?php if ( ( $settings['show_retake'] ?? 'yes' ) === 'yes' ) : ?>
                            <button type="button" class="wpcsq-btn wpcsq-btn-outline wpcsq-retake">
                                🔄 <?php esc_html_e( 'Retake Quiz', 'wpc-shop-quiz' ); ?>
                            </button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"
                           class="wpcsq-btn wpcsq-btn-primary">
                            <?php esc_html_e( 'Browse All Products', 'wpc-shop-quiz' ); ?>
                        </a>
                    </div>
                </div>
                <?php
                return;
            }
            ?>
            <div class="wpcsq-results">
                <div class="wpcsq-results-header">
                    <div class="wpcsq-results-icon">✨</div>
                    <h2 class="wpcsq-results-heading"><?php echo esc_html( $heading ); ?></h2>
                    <p class="wpcsq-results-desc"><?php echo esc_html( $desc ); ?></p>
                </div>

                <?php if ( ! empty( $coupon_code ) ) :
                    $coupon_label = ( $settings['coupon_type'] ?? 'percent' ) === 'percent'
                            ? $settings['coupon_value'] . '%'
                            : wc_price( $settings['coupon_value'] );
                    ?>
                    <div class="wpcsq-coupon-reward">
                        <div class="wpcsq-coupon-reward-icon">🎉</div>
                        <div class="wpcsq-coupon-reward-info">
                            <strong><?php echo wp_kses_post( sprintf(
                                        /* translators: %s: discount amount or percentage */
                                        __( 'You earned a %s discount!', 'wpc-shop-quiz' ),
                                        $coupon_label
                                ) ); ?></strong>
                            <span class="wpcsq-coupon-reward-hint"><?php esc_html_e( 'Add the products below to your cart and you can use this coupon:', 'wpc-shop-quiz' ); ?></span>
                        </div>
                        <code class="wpcsq-coupon-code"><?php echo esc_html( $coupon_code ); ?></code>
                    </div>
                <?php endif; ?>

                <?php if ( ( $settings['show_filter'] ?? 'no' ) === 'yes' && count( $product_ids ) > 1 ) : ?>
                    <div class="wpcsq-results-sort">
                        <label for="wpcsq-sort-select"><?php esc_html_e( 'Sort by:', 'wpc-shop-quiz' ); ?></label>
                        <select class="wpcsq-sort-select">
                            <option value="relevance"><?php esc_html_e( 'Relevance', 'wpc-shop-quiz' ); ?></option>
                            <option value="name-asc"><?php esc_html_e( 'Name: A → Z', 'wpc-shop-quiz' ); ?></option>
                            <option value="name-desc"><?php esc_html_e( 'Name: Z → A', 'wpc-shop-quiz' ); ?></option>
                            <option value="price-asc"><?php esc_html_e( 'Price: Low to High', 'wpc-shop-quiz' ); ?></option>
                            <option value="price-desc"><?php esc_html_e( 'Price: High to Low', 'wpc-shop-quiz' ); ?></option>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="wpcsq-results-products wpcsq-layout-<?php echo esc_attr( $settings['result_layout'] ); ?>">
                    <?php
                    foreach ( $product_ids as $product_id ) {
                        $product = wc_get_product( $product_id );

                        if ( ! $product ) {
                            continue;
                        }

                        Wpcsq_Helper::get_template( 'content-product.php', [
                                '_product' => $product,
                                'quiz_id'  => $quiz['id'],
                                'settings' => $settings,
                        ] );
                    }
                    ?>
                </div>

                <div class="wpcsq-results-actions">

                    <?php if ( Wpcsq_Share::is_enabled() ) : ?>
                        <button type="button" class="wpcsq-btn wpcsq-btn-outline wpcsq-share-btn"
                                data-quiz-id="<?php echo esc_attr( $quiz['id'] ); ?>"
                                data-product-ids="<?php echo esc_attr( implode( ',', $product_ids ) ); ?>">
                            🔗 <?php esc_html_e( 'Share Results', 'wpc-shop-quiz' ); ?>
                        </button>
                    <?php endif; ?>

                    <?php if ( $settings['show_retake'] === 'yes' ) : ?>
                        <button type="button" class="wpcsq-btn wpcsq-btn-outline wpcsq-retake">
                            🔄 <?php esc_html_e( 'Retake Quiz', 'wpc-shop-quiz' ); ?>
                        </button>
                    <?php endif; ?>

                    <a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"
                       class="wpcsq-btn wpcsq-btn-text">
                        <?php esc_html_e( 'Continue Shopping', 'wpc-shop-quiz' ); ?>
                    </a>
                </div>

                <?php if ( Wpcsq_Share::is_enabled() ) : ?>
                    <div class="wpcsq-share-result" style="display:none;">
                        <div class="wpcsq-share-result-inner">
                            <label><?php esc_html_e( 'Share this link:', 'wpc-shop-quiz' ); ?></label>
                            <div class="wpcsq-share-input-wrap">
                                <input type="text" class="wpcsq-share-url" readonly/>
                                <button type="button" class="wpcsq-btn wpcsq-btn-primary wpcsq-share-copy">
                                    <?php esc_html_e( 'Copy', 'wpc-shop-quiz' ); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <?php
        }

        /**
         * Generate a unique WooCommerce coupon (with deduplication).
         */
        private function generate_coupon( $quiz_id, $settings, $product_ids = [], $email = '' ) {
            // Check for existing active coupon for this user + quiz
            $existing = $this->find_existing_coupon( $quiz_id, $email );
            if ( $existing ) {
                return $existing;
            }

            $prefix = strtoupper( sanitize_text_field( $settings['coupon_prefix'] ?? 'QUIZ' ) );
            $code   = $prefix . '-' . strtoupper( wp_generate_password( 6, false ) );

            $coupon = new WC_Coupon();
            $coupon->set_code( $code );
            $coupon->set_discount_type( $settings['coupon_type'] ?? 'percent' );
            $coupon->set_amount( floatval( $settings['coupon_value'] ?? 0 ) );
            $coupon->set_usage_limit( 1 );
            $coupon->set_individual_use( true );
            $coupon->set_description( sprintf(
            /* translators: %d: quiz post ID */
                    __( 'Auto-generated by WPC Shop Quiz #%d', 'wpc-shop-quiz' ),
                    $quiz_id
            ) );

            // Restrict coupon to user's email when Email Gate is enabled
            if ( ( $settings['email_gate'] ?? 'no' ) === 'yes' && ! empty( $email ) && is_email( $email ) ) {
                $coupon->set_email_restrictions( [ $email ] );
            }

            // Expire in 30 days
            $coupon->set_date_expires( strtotime( '+30 days' ) );
            $coupon->save();

            // Store quiz_id and identity in coupon meta for dedup lookups
            update_post_meta( $coupon->get_id(), '_wpcsq_quiz_id', $quiz_id );

            if ( is_user_logged_in() ) {
                update_post_meta( $coupon->get_id(), '_wpcsq_user_id', get_current_user_id() );
            }

            if ( ! empty( $email ) && is_email( $email ) ) {
                update_post_meta( $coupon->get_id(), '_wpcsq_email', sanitize_email( $email ) );
            }

            $session_key = Wpcsq_Helper::get_session_key();
            update_post_meta( $coupon->get_id(), '_wpcsq_session_key', $session_key );

            return $code;
        }

        /**
         * Find an existing active (unused, not expired) coupon for this user + quiz.
         */
        private function find_existing_coupon( $quiz_id, $email = '' ) {
            $meta_queries = [
                    [
                            'key'   => '_wpcsq_quiz_id',
                            'value' => $quiz_id,
                            'type'  => 'NUMERIC',
                    ],
            ];

            // Build identity query: user_id > email > session_key
            $identity_queries = [];

            if ( is_user_logged_in() ) {
                $identity_queries[] = [
                        'key'   => '_wpcsq_user_id',
                        'value' => get_current_user_id(),
                        'type'  => 'NUMERIC',
                ];
            }

            if ( ! empty( $email ) && is_email( $email ) ) {
                $identity_queries[] = [
                        'key'   => '_wpcsq_email',
                        'value' => sanitize_email( $email ),
                ];
            }

            $session_key = Wpcsq_Helper::get_session_key();
            if ( $session_key ) {
                $identity_queries[] = [
                        'key'   => '_wpcsq_session_key',
                        'value' => $session_key,
                ];
            }

            if ( empty( $identity_queries ) ) {
                return false;
            }

            // Try each identity method (most specific first)
            foreach ( $identity_queries as $id_query ) {
                $args = [
                        'post_type'      => 'shop_coupon',
                        'post_status'    => 'publish',
                        'posts_per_page' => 1,
                        'meta_query'     => array_merge( $meta_queries, [ $id_query ] ),
                ];

                $coupons = get_posts( $args );

                if ( ! empty( $coupons ) ) {
                    $coupon = new WC_Coupon( $coupons[0]->ID );

                    // Verify: not expired and not yet used
                    $expires = $coupon->get_date_expires();
                    if ( $expires && $expires->getTimestamp() < time() ) {
                        continue;
                    }

                    if ( $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
                        continue;
                    }

                    return $coupon->get_code();
                }
            }

            return false;
        }

        /**
         * Public wrapper for coupon generation (used by REST API).
         */
        public function generate_coupon_via_api( $quiz_id, $settings, $product_ids = [], $email = '' ) {
            return $this->generate_coupon( $quiz_id, $settings, $product_ids, $email );
        }

        /**
         * Tag cart items with quiz origin when added from quiz context.
         */
        function tag_cart_item_quiz_origin( $cart_item_data, $product_id ) {
            $quiz_id = 0;

            // Check POST param (from direct add-to-cart AJAX on quiz results) with nonce verification
            if ( isset( $_POST['wpcsq_nonce'], $_POST['wpcsq_quiz_id'] ) ) {
                $nonce = sanitize_text_field( wp_unslash( $_POST['wpcsq_nonce'] ) );
                if ( wp_verify_nonce( $nonce, 'wpcsq_add_to_cart' ) || wp_verify_nonce( $nonce, 'wpcsq_frontend' ) ) {
                    $quiz_id = absint( wp_unslash( $_POST['wpcsq_quiz_id'] ) );
                }
            }

            // Check cookie (from product page referral)
            if ( ! $quiz_id && ! empty( $_COOKIE['wpcsq_ref'] ) ) {
                $ref_data       = explode( ':', sanitize_text_field( wp_unslash( $_COOKIE['wpcsq_ref'] ) ) );
                $cookie_quiz_id = absint( $ref_data[0] ?? 0 );
                $cookie_prod_id = absint( $ref_data[1] ?? 0 );

                // If cookie contains product ID, ensure it matches current product or parent
                $parent_id = wp_get_post_parent_id( $product_id );
                if ( ! $cookie_prod_id || $cookie_prod_id === $product_id || ( $parent_id && $cookie_prod_id === $parent_id ) ) {
                    $quiz_id = $cookie_quiz_id;
                }
            }

            // Validate that this product was genuinely recommended by the quiz for the current user/session
            if ( $quiz_id && $this->is_product_recommended( $quiz_id, $product_id ) ) {
                $cart_item_data['_wpcsq_quiz_id'] = $quiz_id;
            }

            return $cart_item_data;
        }

        /**
         * Check if a product is in the recommended results of a quiz for the current session/user.
         *
         * @param int $quiz_id
         * @param int $product_id
         * @return bool
         */
        public function is_product_recommended( $quiz_id, $product_id ) {
            $quiz_id    = absint( $quiz_id );
            $product_id = absint( $product_id );

            if ( ! $quiz_id || ! $product_id ) {
                return false;
            }

            $check_ids = [ $product_id ];
            $parent_id = wp_get_post_parent_id( $product_id );
            if ( $parent_id ) {
                $check_ids[] = $parent_id;
            }

            // 1. Check WooCommerce session
            if ( function_exists( 'WC' ) && WC()->session ) {
                $recommended = WC()->session->get( 'wpcsq_recommended_products', [] );
                if ( ! empty( $recommended[ $quiz_id ] ) && is_array( $recommended[ $quiz_id ] ) ) {
                    $recommended_ids = array_map( 'absint', $recommended[ $quiz_id ] );
                    if ( array_intersect( $check_ids, $recommended_ids ) ) {
                        return true;
                    }
                }
            }

            // 2. Check DB sessions table for completed quiz session
            global $wpdb;
            $table       = esc_sql( Wpcsq_Helper::table( 'sessions' ) );
            $session_key = Wpcsq_Helper::get_session_key();
            $user_id     = get_current_user_id();

            $rows = $wpdb->get_col( $wpdb->prepare(
                "SELECT result_ids FROM {$table} WHERE quiz_id = %d AND completed = 1 AND ( session_key = %s OR ( user_id > 0 AND user_id = %d ) ) ORDER BY id DESC LIMIT 5",
                $quiz_id,
                $session_key,
                $user_id
            ) );

            if ( ! empty( $rows ) ) {
                foreach ( $rows as $row ) {
                    $result_ids = json_decode( $row, true );
                    if ( is_array( $result_ids ) ) {
                        $result_ids = array_map( 'absint', $result_ids );
                        if ( array_intersect( $check_ids, $result_ids ) ) {
                            return true;
                        }
                    }
                }
            }

            // 3. Fallback: check shared results if applicable
            $shares_table = esc_sql( Wpcsq_Helper::table( 'shares' ) );
            $share_rows   = $wpdb->get_col( $wpdb->prepare(
                "SELECT product_ids FROM {$shares_table} WHERE quiz_id = %d ORDER BY id DESC LIMIT 10",
                $quiz_id
            ) );

            if ( ! empty( $share_rows ) ) {
                foreach ( $share_rows as $s_row ) {
                    $s_ids = array_filter( array_map( 'absint', explode( ',', $s_row ) ) );
                    if ( array_intersect( $check_ids, $s_ids ) ) {
                        return true;
                    }
                }
            }

            return false;
        }

        /**
         * Validate quiz coupon: only allow if cart has items added from the quiz.
         */
        function validate_quiz_coupon( $valid, $coupon, $discount ) {
            $coupon_quiz_id = absint( get_post_meta( $coupon->get_id(), '_wpcsq_quiz_id', true ) );

            // Not a quiz coupon — skip
            if ( ! $coupon_quiz_id ) {
                return $valid;
            }

            // Check if cart has at least one item from this quiz
            $cart = WC()->cart;
            if ( ! $cart ) {
                return false;
            }

            foreach ( $cart->get_cart() as $item ) {
                if ( isset( $item['_wpcsq_quiz_id'] ) && absint( $item['_wpcsq_quiz_id'] ) === $coupon_quiz_id ) {
                    $item_product_id = ! empty( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
                    if ( ! $item_product_id || $this->is_product_recommended( $coupon_quiz_id, $item_product_id ) ) {
                        return $valid;
                    }
                }
            }

            // Use WooCommerce standard coupon error message
            add_filter( 'woocommerce_coupon_error', function ( $err, $err_code, $c ) use ( $coupon ) {
                if ( $c->get_code() === $coupon->get_code() ) {
                    return __( 'This coupon is only valid when your cart contains products added from the quiz.', 'wpc-shop-quiz' );
                }

                return $err;
            }, 10, 3 );

            return false;
        }

        /**
         * Render floating button for quizzes that have it enabled.
         */
        function render_floating_button() {
            $floating_quiz = Wpcsq_Helper::get_setting( 'floating_quiz_id', 0 );

            if ( ! $floating_quiz ) {
                return;
            }

            $quiz = Wpcsq_Quiz::get_quiz( $floating_quiz );

            if ( ! $quiz || $quiz['status'] !== 'publish' ) {
                return;
            }

            $button_text = Wpcsq_Helper::get_setting( 'floating_button_text', '' );

            if ( empty( $button_text ) ) {
                $button_text = esc_html__( '🔍 Find Your Match', 'wpc-shop-quiz' );
            }
            ?>
            <button type="button" class="wpcsq-btn wpcsq-floating-btn"
                    data-id="<?php echo esc_attr( $floating_quiz ); ?>"
                    data-heading="<?php esc_attr_e( 'Find Your Match', 'wpc-shop-quiz' ); ?>">
                <?php echo esc_html( $button_text ); ?>
            </button>
            <?php
        }

        /**
         * AJAX: Load quiz HTML for dynamic popup.
         */
        function ajax_load_quiz_popup() {
            check_ajax_referer( 'wpcsq_frontend', 'nonce' );

            $quiz_id = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );

            if ( ! $quiz_id ) {
                wp_send_json_error( 'Invalid quiz.' );
            }

            $quiz = Wpcsq_Quiz::get_quiz( $quiz_id );

            if ( ! $quiz || $quiz['status'] !== 'publish' ) {
                wp_send_json_error( 'Quiz not found.' );
            }

            ob_start();
            $this->render_quiz( $quiz );
            $html = ob_get_clean();

            wp_send_json_success( [ 'html' => $html ] );
        }

        /**
         * AJAX: Track add-to-cart conversion from quiz results.
         */
        function ajax_track_conversion() {
            check_ajax_referer( 'wpcsq_frontend', 'nonce' );

            $quiz_id    = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );
            $product_id = absint( wp_unslash( $_POST['product_id'] ?? 0 ) );

            if ( ! $quiz_id || ! $product_id ) {
                wp_send_json_error( 'Invalid data.' );
            }

            $tracked = Wpcsq_Analytics::record_add_to_cart( $quiz_id, $product_id );

            if ( $tracked ) {
                $session_key = Wpcsq_Helper::get_session_key();

                /**
                 * Fires when a quiz-driven add-to-cart conversion is tracked.
                 *
                 * @param int $quiz_id Quiz post ID.
                 * @param int $product_id Product ID added to cart.
                 * @param string $session_key Visitor session key.
                 */
                do_action( 'wpcsq_conversion_tracked', $quiz_id, $product_id, $session_key );
            }

            wp_send_json_success( [ 'tracked' => $tracked ] );
        }

        /**
         * AJAX: Track the step a user has reached.
         */
        function ajax_track_step() {
            check_ajax_referer( 'wpcsq_frontend', 'nonce' );

            $quiz_id = absint( wp_unslash( $_POST['quiz_id'] ?? 0 ) );
            $step    = absint( wp_unslash( $_POST['step'] ?? 0 ) );

            if ( ! $quiz_id ) {
                wp_send_json_error( 'Invalid data.' );
            }

            $session_key = Wpcsq_Helper::get_session_key();
            Wpcsq_Analytics::record_step( $quiz_id, $session_key, $step );

            wp_send_json_success();
        }

        /**
         * Store quiz referral from URL parameter to cookie.
         * When user clicks a product link from quiz results, the URL contains ?wpcsq_ref={quiz_id}.
         */
        function store_quiz_ref() {
            if ( ! isset( $_GET['wpcsq_ref'] ) ) {
                return;
            }

            $quiz_id    = absint( wp_unslash( $_GET['wpcsq_ref'] ?? 0 ) );
            $product_id = is_singular( 'product' ) ? get_the_ID() : 0;
            $nonce      = isset( $_GET['wpcsq_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['wpcsq_nonce'] ) ) : '';

            if ( ! $quiz_id || ! $product_id ) {
                return;
            }

            // Verify nonce if present, and verify product was recommended by this quiz
            if ( $nonce && wp_verify_nonce( $nonce, 'wpcsq_ref_' . $quiz_id . '_' . $product_id ) ) {
                // Nonce verified
            } elseif ( ! $this->is_product_recommended( $quiz_id, $product_id ) ) {
                return;
            }

            $cookie_val = $quiz_id . ':' . $product_id;
            setcookie( 'wpcsq_ref', $cookie_val, time() + HOUR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
        }

        /**
         * Track conversion when user adds to cart from a quiz-referred product page.
         */
        function track_product_page_conversion( $cart_item_key, $product_id ) {
            if ( empty( $_COOKIE['wpcsq_ref'] ) ) {
                return;
            }

            $ref_val = sanitize_text_field( wp_unslash( $_COOKIE['wpcsq_ref'] ) );
            $parts   = explode( ':', $ref_val );
            $quiz_id = absint( $parts[0] ?? 0 );
            $prod_id = absint( $parts[1] ?? 0 );

            if ( ! $quiz_id ) {
                return;
            }

            $parent_id = wp_get_post_parent_id( $product_id );
            if ( $prod_id && $prod_id !== $product_id && ( ! $parent_id || $prod_id !== $parent_id ) ) {
                return;
            }

            Wpcsq_Analytics::record_add_to_cart( $quiz_id, $product_id );

            // Clear cookie after tracking
            setcookie( 'wpcsq_ref', '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
            unset( $_COOKIE['wpcsq_ref'] );
        }

        /**
         * Render reusable popup container for dynamic quiz triggers.
         */
        function render_popup_container() {
            ?>
            <div class="wpcsq-modal-overlay wpcsq-dynamic-popup" style="display:none;">
                <div class="wpcsq-modal">
                    <div class="wpcsq-modal-header">
                        <h3 class="wpcsq-modal-title"></h3>
                        <span class="wpcsq-modal-close">&times;</span>
                    </div>
                    <div class="wpcsq-modal-body">
                        <div class="wpcsq-loading" style="position:static;background:transparent;min-height:200px;">
                            <div class="wpcsq-spinner"></div>
                            <p><?php esc_html_e( 'Loading quiz...', 'wpc-shop-quiz' ); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Check if the current user is allowed to view a quiz based on role settings.
         *
         * @param array $quiz Quiz data array.
         *
         * @return bool
         */
        public function user_can_view_quiz( $quiz ) {
            return Wpcsq_Helper::user_can_access_quiz( $quiz );
        }

        /**
         * Sanitize quiz answers from POST data.
         */
        protected function sanitize_answers( $answers ) {
            $clean = [];

            if ( ! is_array( $answers ) ) {
                return $clean;
            }

            foreach ( $answers as $step_id => $answer ) {
                $step_id = sanitize_text_field( $step_id );

                if ( is_array( $answer ) ) {
                    $clean[ $step_id ] = array_map( 'sanitize_text_field', $answer );
                } else {
                    $clean[ $step_id ] = sanitize_text_field( $answer );
                }
            }

            return $clean;
        }
    }
}

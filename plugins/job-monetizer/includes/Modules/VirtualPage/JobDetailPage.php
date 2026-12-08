<?php

namespace JobMonetizer\Modules\VirtualPage;

use JobMonetizer\API\Client;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class JobDetailPage {

    /**
     * Fetched job data (set during template_redirect).
     */
    private array|false $job = false;

    /**
     * Similar jobs (set during template_redirect).
     */
    private array $similar = [];

    /**
     * Whether we are rendering the virtual job page.
     */
    private bool $is_job_page = false;

    /**
     * Register hooks.
     */
    public function init(): void {
        add_action( 'init', [ $this, 'register_rewrite_rules' ] );
        add_filter( 'query_vars', [ $this, 'register_query_vars' ] );
        add_action( 'template_redirect', [ $this, 'redirect_legacy_urls' ], 5 );
        add_action( 'template_redirect', [ $this, 'handle_template_redirect' ], 10 );

        // Auto-flush rewrite rules once after the rule is registered.
        if ( '1' !== get_option( 'jobmo_flush_rewrite' ) ) {
            add_action( 'init', function () {
                flush_rewrite_rules();
                update_option( 'jobmo_flush_rewrite', '1' );
            }, 99 );
        }
    }

    /**
     * Add rewrite rule for /job/{slug}/.
     */
    public function register_rewrite_rules(): void {
        add_rewrite_rule(
            '^job/([^/]+)/?$',
            'index.php?jobmo_job_slug=$matches[1]',
            'top'
        );
    }

    /**
     * Register custom query var.
     */
    public function register_query_vars( array $vars ): array {
        $vars[] = 'jobmo_job_slug';
        return $vars;
    }

    /**
     * Redirect old ?job=slug URLs to new /job/slug/ format.
     */
    public function redirect_legacy_urls(): void {
        if ( ! empty( $_GET['job'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $slug = sanitize_text_field( wp_unslash( $_GET['job'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            wp_safe_redirect( home_url( '/job/' . $slug . '/' ), 301 );
            exit;
        }
    }

    /**
     * Intercept the request and render the job detail page.
     */
    public function handle_template_redirect(): void {
        $slug = get_query_var( 'jobmo_job_slug' );

        if ( empty( $slug ) ) {
            return;
        }

        $slug   = sanitize_text_field( $slug );
        $client = new Client();
        $result = $client->fetch_job_detail_parallel( $slug );

        if ( ! $result['job'] ) {
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            nocache_headers();
            include get_query_template( '404' );
            exit;
        }

        // Keep raw API data (detail template uses fields like company_info, keywords, etc.)
        // but ensure apply_url is set for the apply button redirect.
        $job_data = $result['job'];
        if ( ! isset( $job_data['apply_url'] ) && isset( $job_data['url'] ) ) {
            $job_data['apply_url'] = $job_data['url'];
        }
        $this->job     = $job_data;
        $this->similar = is_array( $result['similar'] ) ? array_slice( $result['similar'], 0, 6 ) : [];
        $this->is_job_page  = true;

        status_header( 200 );
        $this->render_page( $slug );
        exit;
    }

    /**
     * Render the full detail page using theme header/footer.
     */
    private function render_page( string $slug ): void {
        // Enqueue assets.
        wp_enqueue_style( 'jobmo-frontend' );
        wp_enqueue_style( 'jobmo-detail' );
        wp_enqueue_script( 'jobmo-frontend' );
        wp_enqueue_script( 'jobmo-detail' );

        // Pass config to detail JS via wp_add_inline_script (no raw <script> tags).
        $jobmo_domain = \JobMonetizer\Modules\Tracking\TrackingService::get_site_domain();

        $jobmo_detail_config = [
            'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'jobmo_load_more' ),
            'isAdmin'     => current_user_can( 'manage_options' ),
            'pageUrl'     => home_url( '/job/' . $slug . '/' ),
            'atts'        => [],
            'applyParams' => [
                'clientId'   => '6973480d54ba3dc1224e0173',
                'clientName' => $jobmo_domain,
                'domainName' => $jobmo_domain,
                'source'     => 'artha-link',
            ],
        ];
        wp_add_inline_script( 'jobmo-detail', 'var jobmoConfig = ' . wp_json_encode( $jobmo_detail_config ) . ';', 'before' );

        // SEO meta tags.
        add_filter( 'pre_get_document_title', [ $this, 'get_page_title' ] );
        add_action( 'wp_head', [ $this, 'render_meta_tags' ] );

        // Template vars.
        $jobmo_job     = $this->job;
        $jobmo_similar = $this->similar;

        get_header();
        include JOBMO_PLUGIN_DIR . 'templates/job-detail.php';
        get_footer();
    }

    /**
     * Set the page title for the virtual page.
     */
    public function get_page_title(): string {
        $title = $this->job['title'] ?? '';
        $company = $this->job['company'] ?? '';
        $site = get_bloginfo( 'name' );

        if ( $company ) {
            /* translators: 1: job title, 2: company name, 3: site name */
            return sprintf( __( '%1$s at %2$s - %3$s', 'job-monetizer' ), $title, $company, $site );
        }
        return $title . ' - ' . $site;
    }

    /**
     * Output OG and meta tags in wp_head.
     */
    public function render_meta_tags(): void {
        if ( ! $this->is_job_page || ! $this->job ) {
            return;
        }

        $job         = $this->job;
        $title       = esc_attr( $job['title'] ?? '' );
        $company     = esc_attr( $job['company'] ?? '' );
        $slug        = esc_attr( $job['slug'] ?? '' );
        $logo        = esc_url( $job['logo'] ?? '' );
        $canonical   = esc_url( home_url( '/job/' . $slug . '/' ) );
        $site_name   = esc_attr( get_bloginfo( 'name' ) );

        // Description: strip HTML, limit to 160 chars.
        $raw_desc    = wp_strip_all_tags( $job['description'] ?? '' );
        $description = esc_attr( mb_substr( $raw_desc, 0, 160 ) );

        /* translators: 1: job title, 2: company name */
        $og_title    = $company ? sprintf( __( '%1$s at %2$s', 'job-monetizer' ), $title, $company ) : $title;

        echo "\n<!-- Job Monetizer SEO -->\n";
        echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
        echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
        echo '<meta property="og:type" content="article" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
        echo '<meta property="og:description" content="' . esc_attr( $description ) . '" />' . "\n";
        echo '<meta property="og:url" content="' . esc_url( $canonical ) . '" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '" />' . "\n";

        if ( $logo ) {
            echo '<meta property="og:image" content="' . esc_url( $logo ) . '" />' . "\n";
        }

        echo '<meta name="twitter:card" content="summary" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
        echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '" />' . "\n";
        echo "<!-- /Job Monetizer SEO -->\n";
    }
}

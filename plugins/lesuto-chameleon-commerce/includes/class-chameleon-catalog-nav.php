<?php
/**
 * Builds WordPress pages + dropdown menus from live product types.
 * Empty types stay hidden. Parent codes come from lesuto_type_nav_parents
 * (for example "furniture") so every merchant can opt in.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Catalog_Nav {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init', [ $this, 'maybe_schedule' ] );
        add_action( 'lesuto_sync_catalog_nav', [ $this, 'sync' ] );
        add_action( 'admin_post_lesuto_sync_catalog_nav', [ $this, 'handle_admin_sync' ] );
        add_action( 'admin_notices', [ $this, 'admin_notice' ] );
    }

    public function maybe_schedule(): void {
        wp_clear_scheduled_hook( 'lcc_sync_catalog_nav' );
        if ( self::parent_codes() && ! wp_next_scheduled( 'lesuto_sync_catalog_nav' ) ) {
            wp_schedule_event( time() + 120, 'daily', 'lesuto_sync_catalog_nav' );
        }
        if ( self::parent_codes() && (string) get_option( 'lesuto_child_type_scope_fix', '' ) !== '1' ) {
            $next = wp_next_scheduled( 'lesuto_sync_catalog_nav' );
            if ( ! $next || $next > time() + 60 ) {
                wp_schedule_single_event( time() + 20, 'lesuto_sync_catalog_nav' );
            }
        }
    }

    /**
     * @return string[]
     */
    public static function parent_codes(): array {
        $raw = (string) get_option( 'lesuto_type_nav_parents', '' );
        $out = [];
        foreach ( explode( ',', $raw ) as $code ) {
            $code = sanitize_title( trim( $code ) );
            if ( $code !== '' ) {
                $out[] = $code;
            }
        }
        return array_values( array_unique( $out ) );
    }

    public function handle_admin_sync(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'lesuto-chameleon-commerce' ) );
        }
        check_admin_referer( 'lesuto_sync_catalog_nav' );
        delete_transient( 'lesuto_product_types' );
        $this->sync();
        wp_safe_redirect( add_query_arg( 'lesuto_nav_synced', '1', Lesuto_Settings::admin_page_url() ) . '#lcc-tab-store' );
        exit;
    }

    public function admin_notice(): void {
        if ( empty( $_GET['lesuto_nav_synced'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        echo '<div class="notice notice-success is-dismissible"><p>';
        esc_html_e( 'Catalog type menus synced from live product types.', 'lesuto-chameleon-commerce' );
        echo '</p></div>';
    }

    public function sync(): void {
        $wanted = self::parent_codes();
        if ( ! $wanted || ! Lesuto_Settings::is_connected() ) {
            return;
        }

        $groups = Lesuto_API::get_product_types();
        if ( ! $groups ) {
            return;
        }

        foreach ( $groups as $group ) {
            $code = sanitize_title( (string) ( $group['code'] ?? '' ) );
            if ( ! in_array( $code, $wanted, true ) ) {
                continue;
            }
            $parent_page_id = $this->ensure_parent_page( $code, (string) ( $group['name'] ?? $code ) );
            if ( ! $parent_page_id ) {
                continue;
            }
            $live_children = [];
            foreach ( (array) ( $group['children'] ?? [] ) as $child ) {
                $child_code = sanitize_title( (string) ( $child['code'] ?? '' ) );
                $child_name = sanitize_text_field( (string) ( $child['name'] ?? '' ) );
                if ( $child_code === '' || $child_name === '' ) {
                    continue;
                }
                $live_children[] = $child_code;
                $this->ensure_child_page( $parent_page_id, $child_code, $child_name, $code );
            }
            $this->prune_missing_children( $parent_page_id, $live_children );
            $this->sync_menu( $parent_page_id, $live_children );
        }
        $this->unlock_search_page();
        update_option( 'lesuto_child_type_scope_fix', '1' );
    }

    /**
     * Site-wide /search/ stays unlocked so aisle chips can pass productType.
     * Dedicated type pages (/home-plans/, /furniture/) stay locked.
     */
    private function unlock_search_page(): void {
        $page = get_page_by_path( 'search' );
        if ( ! $page || strpos( (string) $page->post_content, 'lesuto_search' ) === false ) {
            return;
        }
        $content = (string) $page->post_content;
        $updated = preg_replace( '/lock_scope="true"/', 'lock_scope="false"', $content, 1 );
        if ( ! is_string( $updated ) ) {
            return;
        }
        if ( strpos( $updated, 'url_sync=' ) === false ) {
            $with_sync = preg_replace(
                '/\[lesuto_search([^\]]*)\]/',
                '[lesuto_search$1 url_sync="true"]',
                $updated,
                1
            );
            if ( is_string( $with_sync ) ) {
                $updated = $with_sync;
            }
        }
        if ( $updated !== $content ) {
            wp_update_post( [ 'ID' => $page->ID, 'post_content' => $updated ] );
        }
    }

    private function catalog_shortcode( string $type_code, $lock_scope = true, string $parent_code = '' ): string {
        $atts = [
            'layout'       => 'sidebar',
            // Child type pages (furniture/seating) must lock product_type to the child code.
            // Passing a collection slug of seating looks up a collection that does not exist
            // and the aisle renders zero products.
            'product_type' => $type_code,
        ];
        $is_parent = ( $parent_code === '' || $parent_code === $type_code );
        if ( $is_parent && strpos( $type_code, '-' ) === false ) {
            $atts['include_child_types'] = 'true';
        }
        $atts += [
            'lock_scope'           => $lock_scope ? 'true' : 'false',
            'url_sync'             => 'true',
            'image_backdrop'       => 'blur',
            'image_position'       => 'center',
            'limit'                => '24',
            'columns'              => '4',
            'show_suggestion_rail' => 'true',
        ];
        // Values equal to the module default stay out of the page, so Command Center and
        // Studio settings apply (a typed attribute would beat them).
        if ( class_exists( 'Lesuto_Module_Config' ) ) {
            $atts = Lesuto_Module_Config::instance()->without_module_defaults( 'search', $atts );
        }
        $out = '[lesuto_search';
        foreach ( $atts as $key => $value ) {
            $out .= ' ' . $key . '="' . esc_attr( (string) $value ) . '"';
        }
        return $out . ']';
    }

    private function listing_intro( string $code, string $name, string $parent_code = '' ): string {
        return Lesuto_Storefront::hero_html( $code, $name, $parent_code );
    }

    private function ensure_parent_page( string $code, string $name ): int {
        $page = get_page_by_path( $code );
        if ( $page ) {
            $content = (string) $page->post_content;
            if ( strpos( $content, 'lesuto_search' ) === false && strpos( $content, 'lesuto_products' ) === false ) {
                wp_update_post( [
                    'ID'           => $page->ID,
                    'post_content' => $this->catalog_shortcode( $code, true ),
                ] );
            }
            // A page that already has a catalog shortcode keeps its content as is. Nothing is
            // injected: the search module's defaults (url_sync on, blur backdrop) apply without
            // typed attributes, and typed ones would override Command Center and Studio settings.
            update_post_meta( $page->ID, '_lesuto_type_code', $code );
            Lesuto_Storefront::mark_full_width( (int) $page->ID );
            return (int) $page->ID;
        }

        $id = wp_insert_post( [
            'post_title'   => $name,
            'post_name'    => $code,
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => $this->catalog_shortcode( $code, true ),
        ], true );
        if ( is_wp_error( $id ) ) {
            return 0;
        }
        update_post_meta( $id, '_lesuto_type_code', $code );
        Lesuto_Storefront::mark_full_width( (int) $id );
        return (int) $id;
    }

    private function ensure_child_page( int $parent_id, string $code, string $name, string $parent_code = '' ): int {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- lookup by type code
        $existing = get_posts( [
            'post_type'      => 'page',
            'post_status'    => [ 'publish', 'draft' ],
            'posts_per_page' => 1,
            'meta_key'       => '_lesuto_type_code',
            'meta_value'     => $code,
            'fields'         => 'ids',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        $page_id = $existing ? (int) $existing[0] : 0;
        $content = $this->catalog_shortcode( $code, true, $parent_code );

        if ( $page_id ) {
            $existing_post    = get_post( $page_id );
            $existing_content = $existing_post ? (string) $existing_post->post_content : '';
            $update           = [
                'ID'          => $page_id,
                'post_parent' => $parent_id,
            ];
            $has_commerce = strpos( $existing_content, 'lesuto_search' ) !== false
                || strpos( $existing_content, 'lesuto_products' ) !== false;
            if ( ! $has_commerce && trim( $existing_content ) === '' ) {
                $update['post_content'] = $content;
            } elseif ( $has_commerce ) {
                $rewritten = $this->rewrite_child_type_scope( $existing_content, $code, $parent_code );
                if ( $rewritten !== $existing_content ) {
                    $update['post_content'] = $rewritten;
                }
            }
            wp_update_post( $update );
            update_post_meta( $page_id, '_lesuto_type_code', $code );
            Lesuto_Storefront::mark_full_width( $page_id );
            return $page_id;
        }

        $id = wp_insert_post( [
            'post_title'   => $name,
            'post_name'    => $code,
            'post_parent'  => $parent_id,
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_content' => $content,
        ], true );
        if ( is_wp_error( $id ) ) {
            return 0;
        }
        update_post_meta( $id, '_lesuto_type_code', $code );
        Lesuto_Storefront::mark_full_width( (int) $id );
        return (int) $id;
    }

    /**
     * Older child type pages locked a collection slug that does not exist
     * (furniture/seating). Strip that attr and set product_type to the child.
     */
    private function rewrite_child_type_scope( string $content, string $code, string $parent_code ): string {
        if ( $parent_code === '' || $parent_code === $code ) {
            return $content;
        }
        $quoted   = preg_quote( $code, '/' );
        $parent_q = preg_quote( $parent_code, '/' );
        $updated  = $content;
        foreach ( [
            '/\scollection=(["\'])' . $quoted . '\1/',
            '/\scollection=(["\'])' . $parent_q . '\/' . $quoted . '\1/',
        ] as $pattern ) {
            $try = preg_replace( $pattern, '', $updated, 1 );
            if ( is_string( $try ) && $try !== $updated ) {
                $updated = $try;
                break;
            }
        }
        if ( $updated === $content ) {
            return $content;
        }
        $with_type = preg_replace(
            '/product_type=(["\'])' . $parent_q . '\1/',
            'product_type="' . esc_attr( $code ) . '"',
            $updated,
            1
        );
        return is_string( $with_type ) ? $with_type : $updated;
    }

    /**
     * @param string[] $live_codes
     */
    private function prune_missing_children( int $parent_id, array $live_codes ): void {
        $pages = get_posts( [
            'post_type'      => 'page',
            'post_parent'    => $parent_id,
            'post_status'    => [ 'publish', 'draft' ],
            'posts_per_page' => 100,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- lookup by type code
            'meta_key'       => '_lesuto_type_code',
        ] );
        foreach ( $pages as $page ) {
            $code = (string) get_post_meta( $page->ID, '_lesuto_type_code', true );
            if ( $code !== '' && ! in_array( $code, $live_codes, true ) ) {
                wp_update_post( [ 'ID' => $page->ID, 'post_status' => 'draft' ] );
            }
        }
    }

    /**
     * @param string[] $live_codes
     */
    private function sync_menu( int $parent_page_id, array $live_codes ): void {
        $menu_id = $this->menu_id_for_page( $parent_page_id );
        if ( ! $menu_id ) {
            return;
        }
        $items = wp_get_nav_menu_items( $menu_id );
        if ( ! is_array( $items ) ) {
            return;
        }

        $parent_item_id = 0;
        $by_page        = [];
        foreach ( $items as $item ) {
            if ( $item->object === 'page' && (int) $item->object_id === $parent_page_id && (int) $item->menu_item_parent === 0 ) {
                $parent_item_id = (int) $item->ID;
            }
            if ( $item->object === 'page' ) {
                $by_page[ (int) $item->object_id ] = $item;
            }
        }
        if ( ! $parent_item_id ) {
            return;
        }

        $child_pages = get_posts( [
            'post_type'      => 'page',
            'post_parent'    => $parent_page_id,
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- lookup by type code
            'meta_key'       => '_lesuto_type_code',
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );

        $keep_item_ids = [];
        foreach ( $child_pages as $page ) {
            $code = (string) get_post_meta( $page->ID, '_lesuto_type_code', true );
            if ( ! in_array( $code, $live_codes, true ) ) {
                continue;
            }
            $existing = $by_page[ (int) $page->ID ] ?? null;
            $item_id  = wp_update_nav_menu_item( $menu_id, $existing ? (int) $existing->ID : 0, [
                'menu-item-title'     => $page->post_title,
                'menu-item-object'    => 'page',
                'menu-item-object-id' => $page->ID,
                'menu-item-type'      => 'post_type',
                'menu-item-status'    => 'publish',
                'menu-item-parent-id' => $parent_item_id,
            ] );
            if ( ! is_wp_error( $item_id ) ) {
                $keep_item_ids[] = (int) $item_id;
            }
        }

        foreach ( $items as $item ) {
            if ( (int) $item->menu_item_parent !== $parent_item_id ) {
                continue;
            }
            if ( in_array( (int) $item->ID, $keep_item_ids, true ) ) {
                continue;
            }
            $child_code = $item->object === 'page'
                ? (string) get_post_meta( (int) $item->object_id, '_lesuto_type_code', true )
                : '';
            if ( $child_code !== '' ) {
                wp_delete_post( (int) $item->ID, true );
            }
        }
    }

    private function menu_id_for_page( int $page_id ): int {
        $locations = get_nav_menu_locations();
        foreach ( $locations as $menu_id ) {
            if ( $this->menu_contains_page( (int) $menu_id, $page_id ) ) {
                return (int) $menu_id;
            }
        }
        $menus = wp_get_nav_menus();
        foreach ( $menus as $menu ) {
            if ( $this->menu_contains_page( (int) $menu->term_id, $page_id ) ) {
                return (int) $menu->term_id;
            }
        }
        return 0;
    }

    private function menu_contains_page( int $menu_id, int $page_id ): bool {
        $items = wp_get_nav_menu_items( $menu_id );
        if ( ! is_array( $items ) ) {
            return false;
        }
        foreach ( $items as $item ) {
            if ( $item->object === 'page' && (int) $item->object_id === $page_id ) {
                return true;
            }
        }
        return false;
    }
}

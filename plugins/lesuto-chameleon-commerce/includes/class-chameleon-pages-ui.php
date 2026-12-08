<?php
/**
 * Pages tab pieces that are not the create-pages table itself: the per-row status cell,
 * the Fill action, and the Permalinks section.
 *
 * @package Lesuto_Chameleon_Commerce
 */

defined( 'ABSPATH' ) || exit;

final class Lesuto_Pages_UI {

    public static function init(): void {
        add_action( 'wp_ajax_lesuto_fill_page', [ __CLASS__, 'ajax_fill_page' ] );
    }

    /**
     * Status cell content for one row. Echoes escaped HTML.
     *
     * @param array<string, mixed> $def
     * @param array{status: string, post: ?\WP_Post} $state
     */
    public static function render_status( string $key, array $def, array $state ): void {
        $status = $state['status'];
        $post   = $state['post'];
        $key_a  = esc_attr( $key );

        if ( $status === Lesuto_Page_State::NOT_CREATED || ! $post instanceof \WP_Post ) {
            echo '<span class="lcc-page-status" data-page-key="' . $key_a . '" style="color: #999;">' . esc_html__( 'Not created', 'lesuto-chameleon-commerce' ) . '</span>';
            echo ' <button type="button" class="button button-small lcc-create-one-btn" data-page-key="' . $key_a . '" style="margin-left: 6px;">' . esc_html__( 'Create', 'lesuto-chameleon-commerce' ) . '</button>';
            return;
        }

        $edit = get_edit_post_link( (int) $post->ID );
        $view = get_permalink( (int) $post->ID );

        if ( $status === Lesuto_Page_State::SLUG_IN_USE ) {
            echo '<span class="lcc-page-status" data-page-key="' . $key_a . '" style="color: #b45309;">';
            echo esc_html(
                sprintf(
                    /* translators: %s: URL slug such as /cart */
                    __( 'Slug in use by your page (/%s)', 'lesuto-chameleon-commerce' ),
                    $post->post_name
                )
            );
            echo '</span> ';
            if ( $edit ) {
                echo '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'lesuto-chameleon-commerce' ) . '</a>';
            }
            echo ' <button type="button" class="button button-small lcc-create-one-btn" data-page-key="' . $key_a . '" style="margin-left: 6px;">' . esc_html__( 'Create with new slug', 'lesuto-chameleon-commerce' ) . '</button>';
            return;
        }

        $labels = [
            Lesuto_Page_State::LIVE      => [ "\u{2713} " . __( 'Live', 'lesuto-chameleon-commerce' ), 'green' ],
            Lesuto_Page_State::DRAFT     => [ __( 'Draft', 'lesuto-chameleon-commerce' ), '#b45309' ],
            Lesuto_Page_State::EMPTY     => [ __( 'Empty', 'lesuto-chameleon-commerce' ), '#b45309' ],
            Lesuto_Page_State::NO_MODULE => [ __( 'Has your content, no Lesuto module', 'lesuto-chameleon-commerce' ), '#6b7280' ],
        ];
        [ $label, $color ] = $labels[ $status ] ?? $labels[ Lesuto_Page_State::NO_MODULE ];

        echo '<span class="lcc-page-status" data-page-key="' . $key_a . '" style="color: ' . esc_attr( $color ) . ';">' . esc_html( $label );
        if ( $status === Lesuto_Page_State::LIVE && $view ) {
            echo ' <a href="' . esc_url( $view ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View', 'lesuto-chameleon-commerce' ) . '</a>';
        }
        if ( $edit ) {
            echo ' | <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'lesuto-chameleon-commerce' ) . '</a>';
        }
        echo '</span>';
        if ( $status === Lesuto_Page_State::EMPTY ) {
            echo ' <button type="button" class="button button-small lcc-fill-page-btn" data-page-key="' . $key_a . '" style="margin-left: 6px;">' . esc_html__( 'Fill', 'lesuto-chameleon-commerce' ) . '</button>';
        }
    }

    /**
     * AJAX: put the page type's module on an empty, mapped page. Never touches a page that has content.
     */
    public static function ajax_fill_page(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }
        $key  = isset( $_POST['page_key'] ) ? sanitize_key( wp_unslash( $_POST['page_key'] ) ) : '';
        $defs = Lesuto_Settings::get_page_definitions();
        if ( $key === '' || ! isset( $defs[ $key ] ) ) {
            wp_send_json_error( __( 'Unknown page type.', 'lesuto-chameleon-commerce' ) );
        }
        $post = Lesuto_Page_State::mapped_page( $key );
        if ( ! $post instanceof \WP_Post ) {
            wp_send_json_error( __( 'This page type is not created yet.', 'lesuto-chameleon-commerce' ) );
        }
        if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }
        if ( ! Lesuto_Page_State::is_blank( $post ) ) {
            wp_send_json_error( __( 'This page already has content. Add the shortcode in the editor instead.', 'lesuto-chameleon-commerce' ) );
        }
        $collection_map = Lesuto_Settings::get_page_collection_map();
        $shortcode      = Lesuto_Settings::build_shortcode( $key, $collection_map[ $key ] ?? null );
        if ( $shortcode === '' ) {
            wp_send_json_error( __( 'No module is available for this page type.', 'lesuto-chameleon-commerce' ) );
        }
        $result = wp_update_post( [ 'ID' => (int) $post->ID, 'post_content' => $shortcode ], true );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        ob_start();
        self::render_status( $key, $defs[ $key ], Lesuto_Page_State::status( $key, $defs[ $key ] ) );
        wp_send_json_success( [ 'html' => (string) ob_get_clean() ] );
    }

    /**
     * Permalinks section: one row per catalog route. Posts with the main settings form.
     */
    public static function render_permalinks(): void {
        echo '<h2 id="lcc-permalinks" style="margin-top: 28px;">' . esc_html__( 'Permalinks', 'lesuto-chameleon-commerce' ) . '</h2>';
        echo '<p class="description" style="max-width: 760px;">' . esc_html__( 'Where product, collection, and brand pages live on your site. A published WordPress page at the same address always wins, so Lesuto never replaces your own pages. Changing a base only moves Lesuto pages; it does not create or delete any WordPress page.', 'lesuto-chameleon-commerce' ) . '</p>';
        echo '<table class="widefat striped" style="max-width: 1000px;"><thead><tr>';
        echo '<th>' . esc_html__( 'Route', 'lesuto-chameleon-commerce' ) . '</th>';
        echo '<th>' . esc_html__( 'On', 'lesuto-chameleon-commerce' ) . '</th>';
        echo '<th>' . esc_html__( 'Base path', 'lesuto-chameleon-commerce' ) . '</th>';
        echo '<th>' . esc_html__( 'Example', 'lesuto-chameleon-commerce' ) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ( Lesuto_Routes::TYPES as $type ) {
            $enabled_name = Lesuto_Routes::option_enabled( $type );
            $base_name    = Lesuto_Routes::option_base( $type );
            $enabled      = Lesuto_Routes::enabled( $type );
            echo '<tr><td><strong>' . esc_html( Lesuto_Routes::type_label( $type ) ) . '</strong></td>';
            echo '<td><input type="hidden" name="' . esc_attr( $enabled_name ) . '" value="0" />';
            echo '<input type="checkbox" name="' . esc_attr( $enabled_name ) . '" value="1" ' . checked( $enabled, true, false ) . ' /></td>';
            echo '<td><code>/</code><input type="text" name="' . esc_attr( $base_name ) . '" value="' . esc_attr( Lesuto_Routes::base( $type ) ) . '" class="regular-text" style="width: 180px;" maxlength="64" /><code>/slug/</code></td>';
            echo '<td><code>' . esc_html( Lesuto_Routes::url( $type, 'example' ) ) . '</code></td></tr>';
        }
        echo '</tbody></table>';
        echo '<p>';
        submit_button( __( 'Save permalinks', 'lesuto-chameleon-commerce' ), 'secondary', 'submit', false );
        echo '</p>';
    }
}

<?php
/**
 * LogsPage
 *
 * @package JetpackSocialPostCustomizer
 */

namespace JetpackSocialPostCustomizer\Admin;

use JetpackSocialPostCustomizer\Core\Plugin;

use JetpackSocialPostCustomizer\Admin\Logs\LogsController;
use JetpackSocialPostCustomizer\Admin\Logs\LogsRenderer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class LogsPage {
    
    /**
 * Logs controller.
 *
 * @var LogsController
 */
    private LogsController $controller;
    
    /**
 * Logs renderer.
 *
 * @var LogsRenderer
 */
    private LogsRenderer $renderer;
    
    /**
 * Constructor.
 *
 * @param LogsController $controller Logs controller.
 * @param LogsRenderer   $renderer   Logs renderer.
 */
    public function __construct(
    LogsController $controller,
    LogsRenderer $renderer
    ) {
        $this->controller = $controller;
        $this->renderer   = $renderer;

        add_action( 'admin_post_jspc_clear_logs', array( $this, 'handleClearLogs' ) );
        add_action( 'admin_post_jspc_export_logs', array( $this, 'handleExportLogs' ) );
    }

    /**
     * Handle the log-clear request.
     *
     * @return void
     */
    public function handleClearLogs(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'social-post-customizer-for-jetpack-social' ), '', array( 'response' => 403 ) );
        }

        check_admin_referer( 'jspc_clear_logs_action', 'jspc_clear_logs_nonce' );

        $this->controller->clearLogs();

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => $this->getPageSlug(),
                    'jspc_logs_cleared' => '1',
                    '_wpnonce' => wp_create_nonce( 'jspc_logs_cleared_notice' ),
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }
    
    /** Export diagnostic logs as a JSON file. */
    public function handleExportLogs(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'social-post-customizer-for-jetpack-social' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'jspc_export_logs_action', 'jspc_export_logs_nonce' );
        $logs = $this->controller->getLogs();
        $payload = wp_json_encode( array(
            'plugin' => 'Post Customizer for Jetpack Social',
            'exported_at_utc' => gmdate( 'c' ),
            'log_count' => count( $logs ),
            'logs' => $logs,
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( false === $payload ) {
            wp_die( esc_html__( 'Could not export logs.', 'social-post-customizer-for-jetpack-social' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="jspc-diagnostic-logs-' . gmdate( 'Ymd-His' ) . '.json"' );
        echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
        exit;
    }

    /**
     * Render page.
     *
     * @return void
     */
    public function render(): void {

    // Load the selected JSPC locale before building/rendering any UI strings.
    Plugin::beginSelectedLocale();
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'social-post-customizer-for-jetpack-social' ) );
        }
        
        if (
            isset( $_GET['jspc_logs_cleared'], $_GET['_wpnonce'] )
            && '1' === sanitize_text_field( wp_unslash( $_GET['jspc_logs_cleared'] ) )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'jspc_logs_cleared_notice' )
        ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Logs cleared.', 'social-post-customizer-for-jetpack-social' ) . '</p></div>';
        }

        $logs = $this->controller->getLogs();
        
        // Always render the logs page, even when there are no log entries.
        // The renderer is responsible for displaying the page title and empty-state notice.
        $this->renderer->render( $logs );
    }
    
    /**
 * Return admin page slug.
 *
 * @return string
 */
    public function getPageSlug(): string
    {
        return 'jspc-logs';
    }
}
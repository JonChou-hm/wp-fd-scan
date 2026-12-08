<?php
/**
 * LogsPage
 *
 * @package JetpackSocialPostCustomizer
 */

namespace JetpackSocialPostCustomizer\Admin\Logs;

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
    }
    
    /**
     * Render page.
     *
     * @return void
     */
    public function render(): void {
        
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'social-post-customizer-for-jetpack-social' ) );
        }
        
        $logs = $this->controller->getLogs();
        
        // Always render the logs page, even when there are no log entries.
        // The renderer is responsible for displaying the page title and empty-state notice.
        $this->renderer->render( $logs );
            
    }
}
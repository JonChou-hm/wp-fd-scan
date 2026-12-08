<?php
/**
 * Logs Renderer
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin\Logs;

defined( 'ABSPATH' ) || exit;

/**
 * Logs Renderer.
 */
final class LogsRenderer {
    
    /**
     * Render logs table.
     *
     * @param array<int,array<string,mixed>> $logs Log records.
     *
     * @return void
     */
    public function render( array $logs ): void {
        
        ?>
        <div class="wrap">
            
            <h1><?php esc_html_e( 'Post Customizer for Jetpack Social - Logs', 'social-post-customizer-for-jetpack-social' ); ?></h1>
            
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 12px 0;">
                <input type="hidden" name="action" value="jspc_export_logs">
                <?php wp_nonce_field( 'jspc_export_logs_action', 'jspc_export_logs_nonce' ); ?>
                <?php submit_button( __( 'Export diagnostic logs (JSON)', 'social-post-customizer-for-jetpack-social' ), 'secondary', 'submit', false ); ?>
            </form>

            <?php if ( ! empty( $logs ) ) : ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 12px 0;">
                    <input type="hidden" name="action" value="jspc_clear_logs">
                    <?php wp_nonce_field( 'jspc_clear_logs_action', 'jspc_clear_logs_nonce' ); ?>
                    <?php submit_button( __( 'Clear logs', 'social-post-customizer-for-jetpack-social' ), 'delete', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'Are you sure you want to delete all plugin logs?', 'social-post-customizer-for-jetpack-social' ) ) . "');" ) ); ?>
                </form>
            <?php endif; ?>

            <?php if ( empty( $logs ) ) : ?>
            
            <div class="notice notice-info">
                <p><?php esc_html_e( 'No log entries found.', 'social-post-customizer-for-jetpack-social' ); ?></p>
            </div>
            
            <?php else : ?>
            
            <table class="widefat striped">
                
                <thead>
                <tr>
                    <th style="width:180px;">
                    <?php esc_html_e( 'Date', 'social-post-customizer-for-jetpack-social' ); ?>
                    </th>
                    
                    <th style="width:100px;">
                    <?php esc_html_e( 'Level', 'social-post-customizer-for-jetpack-social' ); ?>
                    </th>
                    
                    <th>
                    <?php esc_html_e( 'Message', 'social-post-customizer-for-jetpack-social' ); ?>
                    </th>
                </tr>
                </thead>
                
                <tbody>
                
                <?php foreach ( $logs as $log ) : ?>
                
                <tr>
                    
                    <td>
                        <?php
                        $timestamp = (string) ( $log['timestamp'] ?? '' );
                        $date      = $timestamp;

                        if ( '' !== $timestamp ) {
                            $unix_timestamp = strtotime( $timestamp );

                            if ( false !== $unix_timestamp ) {
                                $date = wp_date(
                                    'Y-m-d H:i:s',
                                    $unix_timestamp
                                );
                            }
                        }

                        echo esc_html( $date );
                        ?>
                    </td>
                    
                    <td>
                        <?php echo esc_html( strtoupper( (string) ( $log['level'] ?? '' ) ) ); ?>
                    </td>
                    
                    <td>
                        <?php $message = (string) ( $log['message'] ?? '' );
                        // Normalize messages written by older versions in the active admin language.
                        if ( 'SNS投稿文の生成が完了しました。' === $message || 'SNS投稿文の生成が完了しました' === $message ) {
                            $message = __( 'Social post generation completed', 'social-post-customizer-for-jetpack-social' );
                        }
                        echo esc_html( $message ); ?>
                        <?php if ( ! empty( $log['context'] ) && is_array( $log['context'] ) ) : ?>
                            <details><summary><?php esc_html_e( 'Diagnostic details', 'social-post-customizer-for-jetpack-social' ); ?></summary><pre style="white-space:pre-wrap;max-width:900px;"><?php echo esc_html( (string) wp_json_encode( $log['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre></details>
                        <?php endif; ?>
                    </td>
                    
                </tr>
                
                <?php endforeach; ?>
                
                </tbody>
                
            </table>
            
            <?php endif; ?>
            
        </div>
        <?php
    }
}
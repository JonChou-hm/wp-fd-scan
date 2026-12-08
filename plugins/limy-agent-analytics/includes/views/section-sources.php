<?php
/**
 * @var array $sources cdn, page_cache, server, log (AccessLog::status()), wp_engine (bool).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$laa_source       = $sources['log']['source'];
$laa_source_label = [
    'php'        => __( 'Plugin capture (requests that reach WordPress)', 'limy-agent-analytics' ),
    'access_log' => __( 'Web server access log', 'limy-agent-analytics' ),
];
?>
<div class="laa-section" id="laa-sources">
    <div class="laa-section-header">
        <span class="dashicons dashicons-randomize"></span>
        <h2><?php esc_html_e( 'Data Sources', 'limy-agent-analytics' ); ?></h2>
        <p class="laa-section-desc"><?php esc_html_e( 'Cached pages never reach WordPress. Use the source that sees the most traffic.', 'limy-agent-analytics' ); ?></p>
    </div>
    <div class="laa-section-body">

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Active source', 'limy-agent-analytics' ); ?></th>
                <td>
                    <strong><?php echo esc_html( $laa_source_label[ $laa_source ] ?? $laa_source ); ?></strong>
                    <?php if ( $laa_source === 'access_log' ) : ?>
                        <br><code><?php echo esc_html( $sources['log']['path'] ); ?></code>
                        <?php if ( $sources['log']['synced'] ) : ?>
                            <br><small><?php echo esc_html( sprintf( /* translators: %s: time since last read */ __( 'Last read %s ago', 'limy-agent-analytics' ), human_time_diff( $sources['log']['synced'] ) ) ); ?></small>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ( $laa_source !== 'php' ) : ?>
                        <p><button type="button" class="button button-link" id="laa-btn-reset-source"><?php esc_html_e( 'Switch back to plugin capture', 'limy-agent-analytics' ); ?></button></p>
                    <?php endif; ?>
                    <?php if ( $sources['log']['error'] !== '' ) : ?>
                        <div class="laa-error-banner"><?php echo esc_html( $sources['log']['error'] ); ?></div>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'CDN in front', 'limy-agent-analytics' ); ?></th>
                <td><?php echo esc_html( $sources['cdn'] ?? __( 'None detected', 'limy-agent-analytics' ) ); ?></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Page cache', 'limy-agent-analytics' ); ?></th>
                <td><?php echo esc_html( $sources['page_cache'] ?? __( 'No WordPress page-cache drop-in', 'limy-agent-analytics' ) ); ?></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Web server', 'limy-agent-analytics' ); ?></th>
                <td><?php echo esc_html( $sources['server'] ?? __( 'Unknown', 'limy-agent-analytics' ) ); ?></td>
            </tr>
        </table>

        <?php if ( $laa_source === 'php' && $sources['wp_engine'] ) : ?>
        <h3><?php esc_html_e( 'WP Engine access log (recommended)', 'limy-agent-analytics' ); ?></h3>
        <p><?php esc_html_e( 'This site is hosted on WP Engine. Limy can read WP Engine\'s access log, which also records pages served from WP Engine\'s cache.', 'limy-agent-analytics' ); ?></p>
        <p><button type="button" class="button button-primary" id="laa-btn-use-wpengine"><?php esc_html_e( 'Use WP Engine access log', 'limy-agent-analytics' ); ?></button></p>
        <?php elseif ( $laa_source === 'php' ) : ?>
        <h3><?php esc_html_e( 'Web server access log', 'limy-agent-analytics' ); ?></h3>
        <p><?php esc_html_e( 'If your host lets WordPress read its access log, Limy can ship it instead. The log also records pages served from cache.', 'limy-agent-analytics' ); ?></p>
        <p>
            <button type="button" class="button" id="laa-btn-scan-logs"><?php esc_html_e( 'Scan for access logs', 'limy-agent-analytics' ); ?></button>
        </p>
        <div id="laa-log-results"></div>
        <p>
            <input type="text" id="laa-log-path" class="regular-text code"
                   placeholder="<?php esc_attr_e( '/path/to/access.log', 'limy-agent-analytics' ); ?>" />
            <button type="button" class="button" id="laa-btn-use-log"><?php esc_html_e( 'Use this log', 'limy-agent-analytics' ); ?></button>
        </p>
        <?php endif; ?>

        <div id="laa-sources-feedback" class="laa-feedback" style="display:none;"></div>
    </div>
</div>

<?php
/**
 * Connection section — API endpoint and dispatch settings.
 *
 * @var array $opts Current plugin settings.
 * @var \LimyAnalytics\Configuration $cfg Configuration instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="laa-section laa-section--connection">
    <div class="laa-section-header">
        <span class="dashicons dashicons-admin-links"></span>
        <h2><?php esc_html_e( 'Connection', 'limy-agent-analytics' ); ?></h2>
        <p class="laa-section-desc"><?php esc_html_e( 'API endpoint and dispatch settings.', 'limy-agent-analytics' ); ?></p>
    </div>
    <div class="laa-section-body">
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">
                    <label for="laa_active"><?php esc_html_e( 'Activate Tracking', 'limy-agent-analytics' ); ?></label>
                </th>
                <td>
                    <input type="checkbox" id="laa_active" name="limy_analytics_config[active]" value="1"
                        <?php checked( $opts['active'] ); ?> />
                    <p class="description"><?php esc_html_e( 'Start capturing HTTP request data.', 'limy-agent-analytics' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="laa_credential"><?php esc_html_e( 'API Key', 'limy-agent-analytics' ); ?></label>
                </th>
                <td>
                    <?php if ( defined( 'LIMY_ANALYTICS_API_KEY' ) || defined( 'LIMY_AGENTIC_ANALYTICS_API_KEY' ) ) : ?>
                        <input type="text" class="regular-text" value="<?php echo esc_attr__( '[Set via environment]', 'limy-agent-analytics' ); ?>" disabled />
                        <p class="description"><?php esc_html_e( 'Provided through an environment variable or constant.', 'limy-agent-analytics' ); ?></p>
                    <?php else : ?>
                        <?php $masked = $cfg->redacted_api_key(); ?>
                        <?php if ( $masked ) : ?>
                            <code class="laa-key-display"><?php echo esc_html( $masked ); ?></code>
                            <br><br>
                            <label>
                                <input type="checkbox" id="laa_replace_key" name="limy_analytics_config[replace_credential]" value="1" />
                                <?php esc_html_e( 'Change API key', 'limy-agent-analytics' ); ?>
                            </label>
                            <br><br>
                        <?php endif; ?>
                        <input type="text" id="laa_credential" name="limy_analytics_config[credential]" class="regular-text"
                               placeholder="<?php echo $masked
                                   ? esc_attr__( 'Paste new key', 'limy-agent-analytics' )
                                   : esc_attr__( 'Paste API key', 'limy-agent-analytics' ); ?>" />
                        <p class="description"><?php esc_html_e( 'Your Limy analytics API key.', 'limy-agent-analytics' ); ?></p>
                    <?php endif; ?>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="laa_collector_url"><?php esc_html_e( 'Collector URL', 'limy-agent-analytics' ); ?></label>
                </th>
                <td>
                    <input type="url" id="laa_collector_url" name="limy_analytics_config[collector_url]" class="regular-text code"
                           value="<?php echo esc_attr( $opts['collector_url'] ); ?>" />
                    <p class="description"><?php esc_html_e( 'Events are POSTed to this endpoint.', 'limy-agent-analytics' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="laa_dispatch_limit"><?php esc_html_e( 'Batch Size', 'limy-agent-analytics' ); ?></label>
                </th>
                <td>
                    <input type="number" id="laa_dispatch_limit" name="limy_analytics_config[dispatch_limit]"
                           min="50" max="1000" value="<?php echo esc_attr( $opts['dispatch_limit'] ); ?>" />
                    <p class="description"><?php esc_html_e( 'Events per dispatch (50–1 000).', 'limy-agent-analytics' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="laa_dispatch_frequency"><?php esc_html_e( 'Dispatch Interval', 'limy-agent-analytics' ); ?></label>
                </th>
                <td>
                    <input type="number" id="laa_dispatch_frequency" name="limy_analytics_config[dispatch_frequency]"
                           min="30" max="600" value="<?php echo esc_attr( $opts['dispatch_frequency'] ); ?>" />
                    <span><?php esc_html_e( 'seconds', 'limy-agent-analytics' ); ?></span>
                    <p class="description"><?php esc_html_e( 'How frequently queued events are sent (30–600 s).', 'limy-agent-analytics' ); ?></p>
                </td>
            </tr>
        </table>
    </div>
</div>

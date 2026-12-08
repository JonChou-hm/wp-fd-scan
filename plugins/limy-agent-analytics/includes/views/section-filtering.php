<?php
/**
 * Filtering section — control which requests are tracked.
 *
 * @var array $opts Current plugin settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="laa-section laa-section--filtering">
    <div class="laa-section-header">
        <span class="dashicons dashicons-filter"></span>
        <h2><?php esc_html_e( 'Filtering', 'limy-agent-analytics' ); ?></h2>
        <p class="laa-section-desc"><?php esc_html_e( 'Control which requests are tracked.', 'limy-agent-analytics' ); ?></p>
    </div>
    <div class="laa-section-body">
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">
                    <label for="laa_masked_params"><?php esc_html_e( 'Redacted Parameters', 'limy-agent-analytics' ); ?></label>
                </th>
                <td>
                    <input type="text" id="laa_masked_params" name="limy_analytics_config[masked_params]" class="large-text"
                           value="<?php echo esc_attr( $opts['masked_params'] ); ?>" />
                    <p class="description"><?php esc_html_e( 'Comma-separated query-string keys whose values will be replaced with [FILTERED].', 'limy-agent-analytics' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Ignored Request Types', 'limy-agent-analytics' ); ?></th>
                <td>
                    <fieldset>
                        <input type="hidden" name="limy_analytics_config[ignore_dashboard]" value="0" />
                        <label>
                            <input type="checkbox" name="limy_analytics_config[ignore_dashboard]" value="1"
                                <?php checked( $opts['ignore_dashboard'] ); ?> />
                            <?php esc_html_e( 'Dashboard / admin pages', 'limy-agent-analytics' ); ?>
                        </label><br>

                        <input type="hidden" name="limy_analytics_config[ignore_scheduled]" value="0" />
                        <label>
                            <input type="checkbox" name="limy_analytics_config[ignore_scheduled]" value="1"
                                <?php checked( $opts['ignore_scheduled'] ); ?> />
                            <?php esc_html_e( 'WP-Cron (scheduled tasks)', 'limy-agent-analytics' ); ?>
                        </label><br>

                        <input type="hidden" name="limy_analytics_config[ignore_xhr]" value="0" />
                        <label>
                            <input type="checkbox" name="limy_analytics_config[ignore_xhr]" value="1"
                                <?php checked( $opts['ignore_xhr'] ); ?> />
                            <?php esc_html_e( 'AJAX / XHR requests', 'limy-agent-analytics' ); ?>
                        </label><br>

                        <input type="hidden" name="limy_analytics_config[ignore_api]" value="0" />
                        <label>
                            <input type="checkbox" name="limy_analytics_config[ignore_api]" value="1"
                                <?php checked( $opts['ignore_api'] ); ?> />
                            <?php esc_html_e( 'REST API requests', 'limy-agent-analytics' ); ?>
                        </label>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="laa_excluded_routes"><?php esc_html_e( 'Excluded Routes', 'limy-agent-analytics' ); ?></label>
                </th>
                <td>
                    <textarea id="laa_excluded_routes" name="limy_analytics_config[excluded_routes]"
                              rows="8" cols="50" class="large-text code"><?php echo esc_textarea( $opts['excluded_routes'] ); ?></textarea>
                    <p class="description"><?php esc_html_e( 'One path pattern per line. Use * as a wildcard.', 'limy-agent-analytics' ); ?></p>
                </td>
            </tr>
        </table>
    </div>
</div>

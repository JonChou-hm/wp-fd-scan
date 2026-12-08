<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$imLogOptions   = get_option( 'imtextp2p_options' );
$imLogOn        = ! empty( $imLogOptions['im_logging'] ) && $imLogOptions['im_logging'] === 'on';
$imLogVerbose   = ! empty( $imLogOptions['im_logging_verbose'] ) && $imLogOptions['im_logging_verbose'] === 'on';
$imLogDays      = isset( $imLogOptions['im_log_retention_days'] ) ? (int) $imLogOptions['im_log_retention_days'] : 30;

// Viewer filters (read-only GET params, nothing is changed by them).
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$imLogStatus = isset( $_GET['im_log_status'] ) ? sanitize_key( wp_unslash( $_GET['im_log_status'] ) ) : '';
$imLogSearch = isset( $_GET['im_log_search'] ) ? sanitize_text_field( wp_unslash( $_GET['im_log_search'] ) ) : '';
$imLogPaged  = isset( $_GET['im_log_paged'] ) ? max( 1, absint( $_GET['im_log_paged'] ) ) : 1;
$imLogCleared = isset( $_GET['im_log_cleared'] );
// phpcs:enable

$imLogPerPage = 25;
$imLogResult  = imTextP2PLogQuery( $imLogStatus, $imLogSearch, $imLogPaged, $imLogPerPage );
$imLogPages   = max( 1, (int) ceil( $imLogResult['total'] / $imLogPerPage ) );

$imLogBase = admin_url( 'options-general.php?page=' . IM_TEXTP2P_ADMIN_SLUG );
$imLogUrl  = function ( $args = array() ) use ( $imLogBase, $imLogStatus, $imLogSearch ) {
    $args = array_merge( array( 'im_log_status' => $imLogStatus, 'im_log_search' => $imLogSearch ), $args );
    return esc_url( add_query_arg( array_filter( $args, 'strlen' ), $imLogBase ) . '#top#logs' );
};
?>
<div id="im_view_options">
    <h3 class="hndle"><span><?php esc_html_e( 'TextP2P:- Logs', 'textp2p-texting-widget' ); ?></span></h3>
    <div class="inside">

        <?php if ( $imLogCleared ) : ?>
            <div class="updated fade"><p><?php esc_html_e( 'Logs cleared.', 'textp2p-texting-widget' ); ?></p></div>
        <?php endif; ?>

        <table class="form-table">
            <tbody>
                <tr valign="top">
                    <th scope="row"><label for="im_logging"><?php esc_html_e( 'Enable logging:', 'textp2p-texting-widget' ); ?></label></th>
                    <td>
                        <input type="checkbox" id="im_logging" name="im_logging" <?php checked( $imLogOn ); ?> />
                        <p><?php esc_html_e( 'Records every form submission step (nonce check, captcha, TextP2P API response, final result) so failures can be traced later. Phone/e-mail are masked; message text and names are never stored.', 'textp2p-texting-widget' ); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><label for="im_logging_verbose"><?php esc_html_e( 'Verbose logging:', 'textp2p-texting-widget' ); ?></label></th>
                    <td>
                        <input type="checkbox" id="im_logging_verbose" name="im_logging_verbose" <?php checked( $imLogVerbose ); ?> />
                        <p><?php esc_html_e( 'Also log every fresh-nonce request and every successful nonce check. Creates many rows; turn on only while debugging.', 'textp2p-texting-widget' ); ?></p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row"><label for="im_log_retention_days"><?php esc_html_e( 'Keep logs for (days):', 'textp2p-texting-widget' ); ?></label></th>
                    <td>
                        <input type="number" min="1" max="365" id="im_log_retention_days" name="im_log_retention_days" value="<?php echo esc_attr( $imLogDays ); ?>" style="width:80px" />
                        <p><?php esc_html_e( 'Older rows are deleted automatically once a day (1-365).', 'textp2p-texting-widget' ); ?></p>
                    </td>
                </tr>
            </tbody>
        </table>
        <div class="submitbutton"><input type="submit" class="button-primary" name="submit" value="<?php esc_attr_e( 'Update Log Settings', 'textp2p-texting-widget' ); ?>" /></div>
        <br class="clear"/>

        <h3><?php esc_html_e( 'Log viewer', 'textp2p-texting-widget' ); ?></h3>
        <?php if ( ! $imLogOn ) : ?>
            <p><em><?php esc_html_e( 'Logging is currently OFF. Existing rows are still shown below.', 'textp2p-texting-widget' ); ?></em></p>
        <?php endif; ?>

        <p class="im-log-filters">
            <?php
            $imLogTabs = array(
                ''        => __( 'All', 'textp2p-texting-widget' ),
                'error'   => __( 'Errors', 'textp2p-texting-widget' ),
                'warning' => __( 'Warnings', 'textp2p-texting-widget' ),
                'success' => __( 'Success', 'textp2p-texting-widget' ),
                'info'    => __( 'Info', 'textp2p-texting-widget' ),
            );
            $imLogLinks = array();
            foreach ( $imLogTabs as $k => $label ) {
                $cls = ( $imLogStatus === $k ) ? ' style="font-weight:bold"' : '';
                $imLogLinks[] = '<a' . $cls . ' href="' . $imLogUrl( array( 'im_log_status' => $k, 'im_log_paged' => '' ) ) . '">' . esc_html( $label ) . '</a>';
            }
            echo implode( ' | ', $imLogLinks ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from esc_html/esc_url above
            ?>
            &nbsp;&nbsp;
            <input type="search" id="im-log-search" value="<?php echo esc_attr( $imLogSearch ); ?>" placeholder="<?php esc_attr_e( 'Search event, IP, request id…', 'textp2p-texting-widget' ); ?>" style="width:240px" />
            <a href="#" class="button" id="im-log-search-btn" data-base="<?php echo esc_attr( $imLogBase ); ?>" data-status="<?php echo esc_attr( $imLogStatus ); ?>"><?php esc_html_e( 'Search', 'textp2p-texting-widget' ); ?></a>
            <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=imtextp2p_export_logs' ), 'imtextp2p_export_logs' ) ); ?>"><?php esc_html_e( 'Export CSV', 'textp2p-texting-widget' ); ?></a>
            <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=imtextp2p_clear_logs' ), 'imtextp2p_clear_logs' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete ALL TextP2P log rows?', 'textp2p-texting-widget' ) ); ?>');"><?php esc_html_e( 'Clear logs', 'textp2p-texting-widget' ); ?></a>
        </p>

        <table class="widefat striped im-log-table">
            <thead>
                <tr>
                    <th style="width:150px"><?php esc_html_e( 'Time', 'textp2p-texting-widget' ); ?></th>
                    <th style="width:70px"><?php esc_html_e( 'Status', 'textp2p-texting-widget' ); ?></th>
                    <th style="width:150px"><?php esc_html_e( 'Event', 'textp2p-texting-widget' ); ?></th>
                    <th><?php esc_html_e( 'Message / details', 'textp2p-texting-widget' ); ?></th>
                    <th style="width:110px"><?php esc_html_e( 'IP', 'textp2p-texting-widget' ); ?></th>
                    <th style="width:90px"><?php esc_html_e( 'Request', 'textp2p-texting-widget' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ( empty( $imLogResult['rows'] ) ) : ?>
                <tr><td colspan="6"><?php esc_html_e( 'No log entries found.', 'textp2p-texting-widget' ); ?></td></tr>
            <?php else : ?>
                <?php foreach ( $imLogResult['rows'] as $imRow ) :
                    $imTime = get_date_from_gmt( $imRow->created_at, 'Y-m-d H:i:s' );
                    $imCtx  = $imRow->context ? json_decode( $imRow->context, true ) : null;
                    $imColor = array( 'error' => '#d63638', 'warning' => '#dba617', 'success' => '#00a32a', 'info' => '#646970' );
                    $imC = isset( $imColor[ $imRow->status ] ) ? $imColor[ $imRow->status ] : '#646970';
                    ?>
                    <tr>
                        <td><?php echo esc_html( $imTime ); ?></td>
                        <td><strong style="color:<?php echo esc_attr( $imC ); ?>"><?php echo esc_html( ucfirst( $imRow->status ) ); ?></strong></td>
                        <td><code><?php echo esc_html( $imRow->event ); ?></code></td>
                        <td>
                            <?php echo esc_html( $imRow->message ); ?>
                            <?php if ( is_array( $imCtx ) && $imCtx ) : ?>
                                <details style="margin-top:4px"><summary style="cursor:pointer;color:#2271b1"><?php esc_html_e( 'details', 'textp2p-texting-widget' ); ?></summary>
                                    <pre style="white-space:pre-wrap;margin:4px 0 0;font-size:11px"><?php echo esc_html( wp_json_encode( $imCtx, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
                                </details>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html( $imRow->ip ); ?></td>
                        <td><a href="<?php echo $imLogUrl( array( 'im_log_search' => $imRow->request_id, 'im_log_paged' => '' ) ); // phpcs:ignore ?>" title="<?php esc_attr_e( 'Show all events of this request', 'textp2p-texting-widget' ); ?>"><code><?php echo esc_html( substr( $imRow->request_id, 0, 8 ) ); ?></code></a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>

        <p>
            <?php
            /* translators: 1: total rows, 2: current page, 3: total pages */
            printf( esc_html__( '%1$d entries — page %2$d of %3$d', 'textp2p-texting-widget' ), (int) $imLogResult['total'], (int) $imLogPaged, (int) $imLogPages );
            ?>
            <?php if ( $imLogPaged > 1 ) : ?>
                &nbsp;<a class="button" href="<?php echo $imLogUrl( array( 'im_log_paged' => (string) ( $imLogPaged - 1 ) ) ); // phpcs:ignore ?>">&laquo; <?php esc_html_e( 'Newer', 'textp2p-texting-widget' ); ?></a>
            <?php endif; ?>
            <?php if ( $imLogPaged < $imLogPages ) : ?>
                &nbsp;<a class="button" href="<?php echo $imLogUrl( array( 'im_log_paged' => (string) ( $imLogPaged + 1 ) ) ); // phpcs:ignore ?>"><?php esc_html_e( 'Older', 'textp2p-texting-widget' ); ?> &raquo;</a>
            <?php endif; ?>
        </p>
        <p><small><?php esc_html_e( 'Times are shown in your site timezone. Click a Request id to see every event of that submission.', 'textp2p-texting-widget' ); ?></small></p>
    </div>
</div>
<script>
jQuery(function($){
    function imLogSearch(){
        var u = $('#im-log-search-btn').data('base'), st = $('#im-log-search-btn').data('status'), q = $('#im-log-search').val();
        u += '&im_log_status=' + encodeURIComponent(st) + '&im_log_search=' + encodeURIComponent(q) + '#top#logs';
        window.location.href = u;
    }
    $('#im-log-search-btn').on('click', function(e){ e.preventDefault(); imLogSearch(); });
    $('#im-log-search').on('keydown', function(e){ if(e.which === 13){ e.preventDefault(); imLogSearch(); } });
});
</script>

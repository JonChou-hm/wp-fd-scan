<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
// Nonce check first — only THEN read $_POST. Plugin Check + WPCS want the
// nonce verification to dominate every $_POST access in the same control flow.
if ( isset( $_POST['_oaib_nonce'] )
    && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_oaib_nonce'] ) ), 'oaib_clear_logs' )
    && current_user_can( 'manage_options' )
    && isset( $_POST['clear_logs'] ) ) {
    OAIB_Logger::clear();
    echo '<div class="oaib-notice-success">✅ Logs cleared.</div>';
}
$oaib_logs = OAIB_Logger::tail( 200 );
?>
<div class="wrap oaib-wrap">
    <div class="oaib-page-title" style="display:flex;justify-content:space-between;align-items:center">
        <h1>📋 Logs</h1>
        <form method="post" style="margin:0">
            <?php wp_nonce_field( 'oaib_clear_logs', '_oaib_nonce' ); ?>
            <button type="submit" name="clear_logs" class="oaib-btn oaib-btn-ghost" onclick="return confirm('Clear all logs?')">🗑 Clear</button>
        </form>
    </div>
    <p class="oaib-subtitle">Most recent 200 entries — useful when an article fails to generate.</p>

    <div class="oaib-card" style="padding:0;overflow:hidden">
        <?php if ( empty( $oaib_logs ) ) : ?>
            <p style="padding:18px;color:#888">No log entries yet.</p>
        <?php else : ?>
        <table class="oaib-table" style="font-size:12px;width:100%">
            <thead><tr><th>When</th><th>Level</th><th>Message</th></tr></thead>
            <tbody>
            <?php foreach ( $oaib_logs as $oaib_row ) :
                $oaib_level_color = $oaib_row->level === 'error' ? '#dc2626' : ( $oaib_row->level === 'warning' ? '#d97706' : '#16a34a' );
            ?>
            <tr>
                <td style="white-space:nowrap;color:#888"><?php echo esc_html( $oaib_row->created_at ); ?></td>
                <td><span style="color:<?php echo esc_attr( $oaib_level_color ); ?>;font-weight:700"><?php echo esc_html( strtoupper( $oaib_row->level ) ); ?></span></td>
                <td style="font-family:monospace;font-size:11px"><?php echo esc_html( $oaib_row->message ); ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

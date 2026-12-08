<?php
/**
 * Norvis Backup — Settings page.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope
$norvis_ret        = (int) get_option( 'norvis_retention_days', 30 );
$norvis_max        = (int) get_option( 'norvis_max_backups', 5 );
$norvis_enot       = get_option( 'norvis_email_notify', false );
$norvis_email      = get_option( 'norvis_notify_email', get_option( 'admin_email' ) );
$norvis_excludes   = implode( "\n", (array) get_option( 'norvis_exclude_paths', array() ) );
$norvis_email_err  = get_option( 'norvis_last_email_error', null );
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="nb-wrap">
  <header class="nb-header">
    <div class="nb-header__brand"><svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg> <span>⚙️ <strong>Settings</strong></span></div>
  </header>

  <!-- Email error notice -->
  <?php if ( $norvis_email_err ) : ?>
  <div class="nb-alert nb-alert--warning" style="display:flex;align-items:flex-start;gap:12px">
    <span style="font-size:1.4em;flex-shrink:0">⚠️</span>
    <div>
      <strong>Last email notification failed</strong> (<?php echo esc_html( $norvis_email_err['date'] ); ?>)<br>
      <span style="font-size:.85em"><?php echo esc_html( $norvis_email_err['note'] ); ?></span><br>
      <a href="https://wordpress.org/plugins/wp-mail-smtp/" target="_blank" rel="noopener" style="font-size:.85em;color:#92400e;font-weight:600">→ Install WP Mail SMTP (free) to fix this</a>
      &nbsp;·&nbsp;
      <button class="nb-btn nb-btn--sm nb-btn--gray" id="nb-dismiss-email-err" style="vertical-align:middle">Dismiss</button>
    </div>
  </div>
  <?php endif; ?>

  <!-- Retention -->
  <div class="nb-card">
    <h2 class="nb-card__title">🗑️ Retention</h2>

    <div class="nb-form-row">
      <div class="nb-form-group">
        <label class="nb-label">Retention days</label>
        <div class="nb-input-group">
          <input type="number" id="nb-ret" class="nb-input nb-input--sm" value="<?php echo absint( $norvis_ret ); ?>" min="1" max="365">
          <span class="nb-addon">days</span>
        </div>
        <p class="nb-hint">Backups older than this are deleted automatically.</p>
      </div>
      <div class="nb-form-group">
        <label class="nb-label">Max backups stored</label>
        <div class="nb-input-group">
          <input type="number" id="nb-max" class="nb-input nb-input--sm" value="<?php echo absint( $norvis_max ); ?>" min="1" max="100">
          <span class="nb-addon">files</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Email Notifications — Pro only -->
  <div class="nb-card">
    <h2 class="nb-card__title">📧 Email Notifications <span style="display:none" style="font-size:.72rem;background:#ede9fe;color:#5b21b6;padding:2px 8px;border-radius:999px;font-weight:700;vertical-align:middle">PRO</span></h2>

      <div class="nb-alert nb-alert--info" style="margin-bottom:20px;font-size:.85rem">
        ℹ️ <strong>Note:</strong> WordPress email requires SMTP to be reliable.
        If emails aren't arriving, install
        <a href="https://wordpress.org/plugins/wp-mail-smtp/" target="_blank" rel="noopener"><strong>WP Mail SMTP</strong></a> (free).
      </div>

      <div class="nb-form-group">
        <label class="nb-label">Send email after each scheduled backup</label>
        <div class="nb-toggle-row">
          <label class="nb-toggle">
            <input type="checkbox" id="nb-enot" <?php checked( $norvis_enot ); ?>>
            <span class="nb-toggle__slider"></span>
          </label>
          <span id="nb-enot-label"><?php echo $norvis_enot ? esc_html__( 'Enabled', 'norvis-backup' ) : esc_html__( 'Disabled', 'norvis-backup' ); ?></span>
        </div>
      </div>

      <div class="nb-form-group">
        <label class="nb-label">Notification email address</label>
        <div style="display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap">
          <input type="email" id="nb-email" class="nb-input" value="<?php echo esc_attr( $norvis_email ); ?>" style="max-width:320px">
          <button class="nb-btn nb-btn--gray" id="nb-test-email" type="button">📨 Send test email</button>
        </div>
        <div class="nb-alert" id="nb-test-result" style="display:none;margin-top:10px"></div>
      </div>

  </div>

  <!-- Excluded paths -->
  <div class="nb-card">
    <h2 class="nb-card__title">🚫 Excluded paths</h2>
    <textarea id="nb-excludes" class="nb-textarea" rows="5" placeholder="/absolute/path/to/exclude"><?php echo esc_textarea( $norvis_excludes ); ?></textarea>
    <p class="nb-hint">One absolute server path per line. The Norvis backup directory is excluded automatically.</p>
  </div>

  <!-- Server info -->
  <div class="nb-card">
    <h2 class="nb-card__title">🖥️ Server Info</h2>
    <table class="nb-info-table">
      <tr><td>Backup directory</td><td><code><?php echo esc_html( NORVIS_BACKUP_DIR ); ?></code></td></tr>
      <tr><td>Free space</td><td><?php echo esc_html( round( disk_free_space( NORVIS_BACKUP_DIR ) / 1073741824, 2 ) ); ?> GB</td></tr>
      <tr><td>PHP max_execution_time</td><td><?php echo esc_html( ini_get( 'max_execution_time' ) ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged ?>s</td></tr>
      <tr><td>PHP memory_limit</td><td><?php echo esc_html( ini_get( 'memory_limit' ) ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged ?></td></tr>
      <tr><td>PHP upload_max_filesize</td><td><?php echo esc_html( ini_get( 'upload_max_filesize' ) ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged ?></td></tr>
      <tr><td>ZIP Support</td><td><?php $norvis_zs = Norvis_Files::has_zip_support(); echo $norvis_zs ? '✅ ' . esc_html( $norvis_zs ) : '❌ None'; ?></td></tr>
      <tr><td>wp_mail</td><td><?php echo function_exists( 'wp_mail' ) ? '✅ Available' : '❌ Not found'; ?></td></tr>
    </table>
  </div>

  <!-- Save -->
  <div class="nb-card">
    <button class="nb-btn nb-btn--primary nb-btn--lg" id="nb-save-settings">💾 Save Settings</button>
    <div class="nb-alert" id="nb-settings-result" style="display:none;margin-top:12px"></div>
  </div>
</div>



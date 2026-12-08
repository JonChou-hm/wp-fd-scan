<?php
/**
 * Norvis Backup — Restore / Import page.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// $_GET['file'] is used only to pre-select a dropdown option (read-only, no action taken here)
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- no form action, display only
$norvis_preselect = '';
$norvis_files     = Norvis_Helpers::list_backups();
?>
<div class="nb-wrap">
  <header class="nb-header">
    <div class="nb-header__brand"><svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg> <span>Restore / <strong>Import</strong></span></div>
  </header>

  <div class="nb-alert nb-alert--warning">⚠️ <strong>Warning:</strong> Restoring will overwrite current site data. The database is restored in multiple steps to avoid server timeouts.</div>

  <div class="nb-card">
    <h2 class="nb-card__title">♻️ Restore existing backup</h2>
    <?php if ( empty( $norvis_files ) ) : ?>
      <p class="nb-empty">No backups available. <a href="<?php echo esc_url( admin_url( 'admin.php?page=norvis-backup-create' ) ); ?>">Create one</a>.</p>
    <?php else : ?>
      <div class="nb-form-group">
        <label class="nb-label">Select backup</label>
        <select id="nb-restore-file" class="nb-select">
          <option value="">— Select a backup —</option>
          <?php foreach ( $norvis_files as $norvis_f ) : $norvis_n = basename( $norvis_f ); ?>
            <option value="<?php echo esc_attr( $norvis_n ); ?>" <?php selected( $norvis_preselect, $norvis_n ); ?>>
              <?php echo esc_html( $norvis_n . ' (' . Norvis_Helpers::size_format( filesize( $norvis_f ) ) . ') — ' . gmdate( 'd/m/Y H:i', filemtime( $norvis_f ) ) ); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="nb-form-group">
        <label class="nb-label">What to restore?</label>
        <div class="nb-checks">
          <label><input type="checkbox" id="nb-r-db" checked> 🗄️ Database</label>
          <label><input type="checkbox" id="nb-r-files" checked> 📁 Files</label>
        </div>
      </div>
      <button class="nb-btn nb-btn--rose nb-btn--lg" id="nb-do-restore">♻️ Restore Now</button>
    <?php endif; ?>

    <div class="nb-progress-wrap" id="nb-restore-progress" style="display:none">
      <div class="nb-progress"><div class="nb-progress__bar" id="nb-restore-bar" style="width:2%"></div></div>
      <p class="nb-progress__msg" id="nb-restore-msg">Starting…</p>
      <p style="font-size:.75rem;color:var(--nb-gray-400);margin:4px 0 0">Database is restored in chunks. Do not close this page.</p>
    </div>
    <div class="nb-alert" id="nb-restore-result" style="display:none"></div>
  </div>

  <div class="nb-card">
    <h2 class="nb-card__title">📤 Import from your computer</h2>
    <p class="nb-hint">Upload a <code>.zip</code> or <code>.sql</code> file created by Norvis Backup.</p>
    <div class="nb-dropzone" id="nb-dropzone">
      <div class="nb-dropzone__icon">📂</div>
      <p>Drag your file here or click to select</p>
      <input type="file" id="nb-import-file" accept=".zip,.sql" style="display:none">
      <button class="nb-btn nb-btn--gray" onclick="document.getElementById('nb-import-file').click()">Select file</button>
    </div>
    <div id="nb-import-info" class="nb-import-info" style="display:none">
      <span>📎</span> <strong id="nb-import-name"></strong>
    </div>
    <button class="nb-btn nb-btn--primary nb-btn--lg" id="nb-do-import" disabled>📤 Import File</button>
    <div class="nb-progress-wrap" id="nb-import-progress" style="display:none">
      <div class="nb-progress"><div class="nb-progress__bar" style="width:60%"></div></div>
      <p class="nb-progress__msg">Uploading file…</p>
    </div>
    <div class="nb-alert" id="nb-import-result" style="display:none"></div>
  </div>
</div>



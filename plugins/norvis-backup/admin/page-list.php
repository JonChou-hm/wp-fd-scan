<?php
/**
 * Norvis Backup — Backups list page.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope
$norvis_files = Norvis_Helpers::list_backups();
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="nb-wrap">
  <header class="nb-header">
    <div class="nb-header__brand"><svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg> <span>My <strong>Backups</strong></span></div>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=norvis-backup-create' ) ); ?>" class="nb-btn nb-btn--primary">+ New Backup</a>
  </header>

  <div class="nb-alert nb-alert--success" id="nb-list-notice" style="display:none"></div>

  <?php if ( empty( $norvis_files ) ) : ?>
  <div class="nb-card nb-empty-state">
    <div style="font-size:3.5em">🗃️</div>
    <p>No backups yet.</p>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=norvis-backup-create' ) ); ?>" class="nb-btn nb-btn--primary">Create first backup</a>
  </div>
  <?php else : ?>
  <div class="nb-card">
    <table class="nb-table">
      <thead><tr><th>File</th><th>Type</th><th>Date</th><th>Size</th><th>Actions</th></tr></thead>
      <tbody>
      <?php
      foreach ( $norvis_files as $norvis_f ) :
        $norvis_n    = basename( $norvis_f );
        $norvis_ext  = pathinfo( $norvis_f, PATHINFO_EXTENSION );
        $norvis_full = ( false !== strpos( $norvis_n, '-full-' ) );
        $norvis_db   = ( false !== strpos( $norvis_n, '-database-' ) ) || 'sql' === $norvis_ext;
        $norvis_type = $norvis_full ? array( '📦', 'full', 'Full' ) : ( $norvis_db ? array( '🗄️', 'db', 'Database' ) : array( '📁', 'files', 'Files' ) );
        $norvis_dl   = wp_nonce_url(
            admin_url( 'admin.php?page=norvis-backup&norvis_download=' . rawurlencode( $norvis_n ) ),
            'norvis_download'
        );
      ?>
      <tr id="nb-row-<?php echo esc_attr( $norvis_n ); ?>">
        <td><code class="nb-code"><?php echo esc_html( $norvis_n ); ?></code></td>
        <td><span class="nb-badge nb-badge--<?php echo esc_attr( $norvis_type[1] ); ?>"><?php echo esc_html( $norvis_type[0] . ' ' . $norvis_type[2] ); ?></span></td>
        <td><?php echo esc_html( gmdate( 'd/m/Y H:i', filemtime( $norvis_f ) ) ); ?></td>
        <td><?php echo esc_html( Norvis_Helpers::size_format( filesize( $norvis_f ) ) ); ?></td>
        <td class="nb-table__actions">
          <a href="<?php echo esc_url( admin_url( 'admin.php?page=norvis-backup-restore&file=' . rawurlencode( $norvis_n ) ) ); ?>" class="nb-btn nb-btn--sm nb-btn--blue">♻️ Restore</a>
          <a href="<?php echo esc_url( $norvis_dl ); ?>" class="nb-btn nb-btn--sm nb-btn--gray">⬇️ Download</a>
          <button class="nb-btn nb-btn--sm nb-btn--rose nb-delete" data-file="<?php echo esc_attr( $norvis_n ); ?>">🗑️</button>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>


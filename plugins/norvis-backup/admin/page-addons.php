<?php
/**
 * Norvis Backup — Add-ons page.
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );
$norvis_addons = array(
    array( 'icon' => '☁️', 'name' => 'Google Drive', 'desc' => 'Auto-send backups to Google Drive and restore from the cloud.', 'price' => '$19/year', 'url' => 'https://checkout.freemius.com/mode/dialog/plugin/26221/plan/43388/', 'badge' => 'Available' ),
    array( 'icon' => '📦', 'name' => 'Dropbox', 'desc' => 'Send backups automatically to your Dropbox account.', 'price' => '$19/year', 'url' => '#', 'badge' => 'Coming soon' ),
    array( 'icon' => '🌐', 'name' => 'FTP / SFTP', 'desc' => 'Upload backups to any FTP or SFTP server.', 'price' => '$19/year', 'url' => '#', 'badge' => 'Coming soon' ),
    array( 'icon' => '🔄', 'name' => 'Site Migration', 'desc' => 'Move your site to a new domain with automatic URL replacement.', 'price' => '$29/year', 'url' => '#', 'badge' => 'Coming soon' ),
);
?>
<div class="nb-wrap">
  <header class="nb-header"><div class="nb-header__brand"><svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg> <span>⭐ <strong>Add-ons</strong></span></div></header>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-top:16px">
    <?php foreach ( $norvis_addons as $norvis_addon ) : ?>
    <div class="nb-card" style="display:flex;flex-direction:column">
      <div style="font-size:2rem;margin-bottom:8px"><?php echo esc_html( $norvis_addon['icon'] ); ?></div>
      <h3 style="margin:0 0 6px;font-size:1rem"><?php echo esc_html( $norvis_addon['name'] ); ?></h3>
      <p style="margin:0 0 16px;font-size:.82rem;color:var(--nb-gray-500);flex:1"><?php echo esc_html( $norvis_addon['desc'] ); ?></p>
      <div style="display:flex;align-items:center;justify-content:space-between">
        <strong style="color:var(--nb-indigo)"><?php echo esc_html( $norvis_addon['price'] ); ?></strong>
        <?php if ( $norvis_addon['badge'] === 'Available' ) : ?>
        <a href="<?php echo esc_url( $norvis_addon['url'] ); ?>" target="_blank" rel="noopener" class="nb-btn nb-btn--primary nb-btn--sm">Get Add-on →</a>
        <?php else : ?>
        <span style="font-size:.78rem;color:var(--nb-gray-400)"><?php echo esc_html( $norvis_addon['badge'] ); ?></span>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<?php
/**
 * Norvis Backup — Add-ons & Cloud Storage page.
 *
 * This page links to external paid add-ons (Google Drive, Dropbox, etc.)
 * sold on norvis.dev. The core plugin is free and fully functional.
 *
 * @package NorvisBackup
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope
$norvis_addons = array(
    array(
        'icon'  => '☁️',
        'name'  => 'Google Drive Add-on',
        'desc'  => 'Automatically send every backup to Google Drive and restore directly from the cloud. Works with manual and scheduled backups.',
        'price' => '$19 / year',
        'url'   => 'https://checkout.freemius.com/mode/dialog/plugin/26221/plan/43388/',
        'avail' => true,
    ),
    array(
        'icon'  => '📦',
        'name'  => 'Dropbox Add-on',
        'desc'  => 'Send backups automatically to your Dropbox account. Restore from any stored backup without downloading locally.',
        'price' => '$19 / year',
        'url'   => '#',
        'avail' => false,
    ),
    array(
        'icon'  => '🌐',
        'name'  => 'FTP / SFTP Add-on',
        'desc'  => 'Upload backups to any FTP or SFTP server. Great for sending backups to a separate hosting account.',
        'price' => '$19 / year',
        'url'   => '#',
        'avail' => false,
    ),
    array(
        'icon'  => '🔄',
        'name'  => 'Site Migration Add-on',
        'desc'  => 'Move your site to a new domain or hosting with automatic URL replacement in the database.',
        'price' => '$29 / year',
        'url'   => '#',
        'avail' => false,
    ),
);
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="nb-wrap">
  <header class="nb-header">
    <div class="nb-header__brand">
      <svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      <span>⭐ <strong>Add-ons</strong></span>
    </div>
  </header>

  <div class="nb-card" style="background:linear-gradient(135deg,#6366f1,#4f46e5);color:#fff;border:none;margin-bottom:20px">
    <h2 style="margin:0 0 8px;font-size:1.15rem;color:#fff">Extend Norvis Backup with Add-ons</h2>
    <p style="margin:0;opacity:.85;font-size:.88rem">The core plugin is <strong>free and fully functional</strong>. Add-ons add cloud storage destinations and are sold separately.</p>
  </div>

  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px">
    <?php foreach ( $norvis_addons as $norvis_addon ) : ?>
    <div class="nb-card" style="display:flex;flex-direction:column">
      <div style="font-size:2rem;margin-bottom:10px"><?php echo esc_html( $norvis_addon['icon'] ); ?></div>
      <h3 style="margin:0 0 6px;font-size:1rem;color:var(--nb-gray-800)"><?php echo esc_html( $norvis_addon['name'] ); ?></h3>
      <p style="margin:0 0 16px;font-size:.82rem;color:var(--nb-gray-500);flex:1"><?php echo esc_html( $norvis_addon['desc'] ); ?></p>
      <div style="display:flex;align-items:center;justify-content:space-between">
        <strong style="color:var(--nb-indigo);font-size:.95rem"><?php echo esc_html( $norvis_addon['price'] ); ?></strong>
        <?php if ( $norvis_addon['avail'] ) : ?>
          <a href="<?php echo esc_url( $norvis_addon['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="nb-btn nb-btn--primary nb-btn--sm">Get Add-on →</a>
        <?php else : ?>
          <span style="font-size:.78rem;color:var(--nb-gray-400)">Coming soon</span>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="nb-card" style="margin-top:20px;text-align:center;background:var(--nb-gray-50)">
    <p style="margin:0;font-size:.85rem;color:var(--nb-gray-500)">
      All add-ons include a <strong>14-day money-back guarantee</strong> &nbsp;·&nbsp; Secure checkout via Freemius
    </p>
  </div>
</div>

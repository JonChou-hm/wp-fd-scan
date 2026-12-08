<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * Admin page wrapper: header, tabs, notices, sidebar. Tab bodies live in templates/tab-*.php.
 *
 * @var array $swpb_view Injected by SWPB_Admin::render_page().
 */

$swpb_readme_path = SWPB_PLUGIN_DIR . 'readme.txt';
$swpb_readme_content = file_exists($swpb_readme_path) ? (string)file_get_contents($swpb_readme_path) : '';
$swpb_admin = $swpb_view['admin'];
?>
<div class="wrap svf-settings-page swpb-page">

  <!-- ── Documentation modal ─────────────────────────────────────── -->
  <div id="swpb-readme-modal" class="swpb-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="swpb-modal-title">
    <div class="swpb-modal-box">
      <div class="swpb-modal-header">
        <h2 id="swpb-modal-title" style="margin:0;font-size:1.1em"><?php echo esc_html__('Documentation', 'seljebackup'); ?></h2>
        <button type="button" class="swpb-modal-close" id="swpb-readme-close" aria-label="<?php echo esc_attr__('Close', 'seljebackup'); ?>">&times;</button>
      </div>
      <div class="swpb-modal-body">
        <pre class="swpb-readme-pre"><?php echo esc_html($swpb_readme_content); ?></pre>
      </div>
    </div>
  </div>

  <!-- ── Header ──────────────────────────────────────────────────── -->
  <div class="svf-settings-header">
    <div class="svf-settings-header__title">
      <h1><?php echo esc_html__('seljeBackup', 'seljebackup'); ?></h1>
      <div class="svf-settings-header__subtitle">
        <?php echo esc_html__('Simple backups of your database and files — on this server or in your cloud storage.', 'seljebackup'); ?>
      </div>
    </div>
    <div class="svf-settings-header__meta">
      <span class="svf-version"><?php echo esc_html(SWPB_PLUGIN_VERSION); ?></span>
      <a class="button button-secondary svf-donate-button swpb-donate-button" href="<?php echo esc_url(SWPB_DONATION_URL); ?>" target="_blank" rel="noopener noreferrer"
        title="<?php echo esc_attr__('Support development by making a donation.', 'seljebackup'); ?>">
        <?php echo esc_html__('Donate', 'seljebackup'); ?>
      </a>
    </div>
  </div>

  <!-- ── Tabs ────────────────────────────────────────────────────── -->
  <nav class="nav-tab-wrapper swpb-tabs" aria-label="<?php echo esc_attr__('seljeBackup sections', 'seljebackup'); ?>">
    <?php foreach ($swpb_view['tabs'] as $swpb_key => $swpb_label) : ?>
      <a href="<?php echo esc_url($swpb_admin->url($swpb_key)); ?>" class="nav-tab <?php echo $swpb_view['tab'] === $swpb_key ? 'nav-tab-active' : ''; ?>">
        <?php echo esc_html($swpb_label); ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <?php if (!empty($swpb_view['notice'])) : ?>
    <div class="notice notice-<?php echo esc_attr((string)$swpb_view['notice']['type']); ?> is-dismissible">
      <p><?php echo esc_html((string)$swpb_view['notice']['message']); ?></p>
    </div>
  <?php endif; ?>

  <div class="svf-settings-layout">
    <div class="svf-settings-main">
      <?php include SWPB_PLUGIN_DIR . 'templates/tab-' . $swpb_view['tab'] . '.php'; ?>
    </div>

    <!-- ── Sidebar ─────────────────────────────────────────────── -->
    <div class="svf-settings-sidebar">
      <div class="svf-sidebar-box">
        <h3 class="swpb-dev-section-heading"><?php echo esc_html__('-FROM THE DEVELOPER-', 'seljebackup'); ?></h3>
        <ul class="svf-doc-links">
          <li><a href="https://seljenes.no/" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Developer webpage', 'seljebackup'); ?></a></li>
          <li><a href="#" id="swpb-open-readme"><?php echo esc_html__('Documentation', 'seljebackup'); ?></a></li>
        </ul>

        <h4 class="swpb-sidebar-heading"><?php echo esc_html__('Other plugins', 'seljebackup'); ?></h4>
        <ul class="svf-doc-links">
          <li><a href="https://wordpress.org/plugins/seljedrive-document-library-for-google-drive/" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('seljeDrive Document Library for Google Drive', 'seljebackup'); ?></a></li>
          <li><a href="https://wordpress.org/plugins/seljevisitorsflags/" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('seljeVisitorsFlags', 'seljebackup'); ?></a></li>
        </ul>

        <h4 class="swpb-sidebar-heading"><?php echo esc_html__('Other software', 'seljebackup'); ?></h4>
        <ul class="svf-doc-links">
          <li><a href="https://play.google.com/store/apps/details?id=no.league4friends.app" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Leagues 4 Friends - Run any league or tournament with your friends or foes', 'seljebackup'); ?></a></li>
          <li><a href="https://stimeflow.org" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('sTimeFlow - forensic timeline generator', 'seljebackup'); ?></a></li>
          <li><a href="https://skrivline.com" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('skrivline - your notetaking app', 'seljebackup'); ?></a></li>
        </ul>

        <h4 class="swpb-sidebar-heading"><?php echo esc_html__('Contact', 'seljebackup'); ?></h4>
        <ul class="svf-doc-links">
          <li><a href="https://discord.gg/CAdgskTt6Q" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Discord', 'seljebackup'); ?></a></li>
          <li><a href="https://seljenes.no" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('seljeSoft', 'seljebackup'); ?></a></li>
        </ul>

        <h4 class="swpb-sidebar-heading"><?php echo esc_html__('Visit our vacation homes', 'seljebackup'); ?></h4>
        <ul class="svf-doc-links">
          <li><a href="https://en.sansel.no" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Sansel Rental - your vacation homes in Norway and Spain', 'seljebackup'); ?></a></li>
        </ul>
      </div>
    </div>
  </div>
</div>

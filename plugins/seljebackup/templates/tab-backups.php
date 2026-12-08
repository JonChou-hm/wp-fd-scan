<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @var array $swpb_view
 */
$swpb_admin = $swpb_view['admin'];
$swpb_entries = $swpb_view['registry']->all();
?>
<div class="svf-settings-card swpb-card">
  <h2><?php echo esc_html__('Backups', 'seljebackup'); ?></h2>

  <?php if (!$swpb_entries) : ?>
    <p><?php echo esc_html__('No backups yet.', 'seljebackup'); ?>
      <a href="<?php echo esc_url($swpb_admin->url('dashboard')); ?>"><?php echo esc_html__('Create your first backup', 'seljebackup'); ?></a>
    </p>
  <?php else : ?>
    <table class="widefat striped swpb-backups-table">
      <thead>
        <tr>
          <th><?php echo esc_html__('Date', 'seljebackup'); ?></th>
          <th><?php echo esc_html__('Type', 'seljebackup'); ?></th>
          <th><?php echo esc_html__('Size', 'seljebackup'); ?></th>
          <th><?php echo esc_html__('Stored in', 'seljebackup'); ?></th>
          <th colspan="2"><?php echo esc_html__('Actions', 'seljebackup'); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($swpb_entries as $swpb_entry) : ?>
          <?php $swpb_id = (string)$swpb_entry['id']; ?>
          <tr>
            <td>
              <?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)$swpb_entry['created'])); ?>
              <div class="swpb-muted">
                <?php
                $swpb_triggers = [
                    'manual' => __('manual', 'seljebackup'),
                    'schedule' => __('scheduled', 'seljebackup'),
                    'remote' => __('remote', 'seljebackup'),
                ];
                echo esc_html($swpb_triggers[(string)$swpb_entry['trigger']] ?? (string)$swpb_entry['trigger']);
                ?>
              </div>
            </td>
            <td><?php echo esc_html(SWPB_Notifier::type_label((string)$swpb_entry['type'])); ?></td>
            <td><?php echo esc_html(size_format(array_sum(array_column((array)$swpb_entry['files'], 'size')))); ?></td>
            <td>
              <?php if (!empty($swpb_entry['local'])) : ?>
                <div><?php echo esc_html__('This server', 'seljebackup'); ?></div>
              <?php endif; ?>
              <?php foreach ((array)($swpb_entry['remote'] ?? []) as $swpb_remote) : ?>
                <div>
                  <?php echo esc_html((string)($swpb_remote['name'] ?? '')); ?>
                  <?php if (!empty($swpb_remote['error'])) : ?>
                    <span class="swpb-badge swpb-badge--error" title="<?php echo esc_attr((string)$swpb_remote['error']); ?>"><?php echo esc_html__('failed', 'seljebackup'); ?></span>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
              <?php if (!empty($swpb_entry['warnings'])) : ?>
                <span class="swpb-badge swpb-badge--warning" title="<?php echo esc_attr(implode("\n", (array)$swpb_entry['warnings'])); ?>"><?php echo esc_html__('warnings', 'seljebackup'); ?></span>
              <?php endif; ?>
            </td>
            <td>
              <div class="swpb-actions">
              <?php if (!empty($swpb_entry['local'])) : ?>
                <?php foreach ((array)$swpb_entry['files'] as $swpb_file) : ?>
                  <a class="button button-small" href="<?php echo esc_url($swpb_admin->download_url($swpb_id, (string)$swpb_file['name'])); ?>" title="<?php echo esc_attr((string)$swpb_file['name']); ?>">
                    <span class="dashicons dashicons-download" aria-hidden="true"></span>
                    <?php echo esc_html($swpb_file['kind'] === 'database' ? __('Database', 'seljebackup') : __('Files', 'seljebackup')); ?>
                    <span class="swpb-muted">(<?php echo esc_html(size_format((int)$swpb_file['size'])); ?>)</span>
                  </a>
                <?php endforeach; ?>
              <?php endif; ?>
              <?php if (!empty($swpb_entry['log'])) : ?>
                <a class="button button-small" target="_blank" href="<?php echo esc_url($swpb_admin->download_url($swpb_id, (string)$swpb_entry['log'])); ?>"><?php echo esc_html__('Log', 'seljebackup'); ?></a>
              <?php endif; ?>
              </div>
            </td>
            <td class="swpb-delete-cell">
              <form method="post" class="swpb-inline-form" onsubmit="return confirm('<?php echo esc_js(__('Delete this backup?', 'seljebackup')); ?>');">
                <?php $swpb_admin->nonce_field('backups'); ?>
                <input type="hidden" name="swpb_action" value="delete_backup" />
                <input type="hidden" name="backup_id" value="<?php echo esc_attr($swpb_id); ?>" />
                <button type="submit" class="button button-small button-link-delete"><?php echo esc_html__('Delete', 'seljebackup'); ?></button>
                <?php if (!empty($swpb_entry['remote'])) : ?>
                  <label class="swpb-muted"><input type="checkbox" name="delete_remote" value="1" checked /> <?php echo esc_html__('also from cloud', 'seljebackup'); ?></label>
                <?php endif; ?>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <p class="description">
    <?php
    echo esc_html(sprintf(
        /* translators: %s: folder path */
        __('Backups on this server are stored in %s (protected from web access).', 'seljebackup'),
        $swpb_view['fs']->base_dir()
    ));
    ?>
  </p>
</div>

<div class="svf-settings-card swpb-card swpb-restore">
  <details>
    <summary><strong><?php echo esc_html__('How do I restore or rebuild my site from a backup?', 'seljebackup'); ?></strong></summary>

    <p><?php echo esc_html__('Every backup is two ordinary files, so no plugin is needed to restore it: …_database.sql.gz (all posts, pages, settings, users, orders) and …_files.zip (wp-content with themes, plugins and uploads, plus wp-config.php without its security keys, and .htaccess).', 'seljebackup'); ?></p>

    <h4><?php echo esc_html__('What you need', 'seljebackup'); ?></h4>
    <ul class="swpb-restore__list">
      <li><?php echo esc_html__('Both backup files: download them here, or from your cloud storage (for example Dropbox → Apps → <App folder name> → <site>).', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Access to your hosting: a file manager or FTP/SFTP, and phpMyAdmin (or your host\'s database tool).', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('For a full rebuild: WordPress itself from wordpress.org. The WordPress core folders (wp-admin and wp-includes) are not in the backup by default because they are the same for every site and can always be downloaded again.', 'seljebackup'); ?></li>
    </ul>

    <h4><?php echo esc_html__('A. Quick restore — WordPress still runs on the same site', 'seljebackup'); ?></h4>
    <ol>
      <li><?php echo esc_html__('Make a new backup first, so you can go back if needed.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Database: open phpMyAdmin, select the site\'s database, choose Import, pick the …_database.sql.gz file (no need to unzip it) and click Import/Go. The WordPress tables are replaced with the ones from the backup.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Files (only if files are broken or missing): unzip …_files.zip on your computer and upload the wp-content folder to the WordPress folder on the server, replacing the existing files.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Log in again (users and passwords are as they were in the backup), go to Settings → Permalinks and click Save, then clear any cache plugin.', 'seljebackup'); ?></li>
    </ol>

    <h4><?php echo esc_html__('B. Full rebuild — empty hosting account, new server or new address', 'seljebackup'); ?></h4>
    <ol>
      <li><?php echo esc_html__('Unzip …_files.zip on your computer and open seljebackup-manifest.json. Note the WordPress version, the table prefix and the old site address.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Download WordPress from wordpress.org (preferably the same version as in the manifest: wordpress.org/download/releases). Upload the contents of its "wordpress" folder to your web folder (often public_html). Do not run the WordPress installer.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Upload from the unzipped backup: the wp-content folder (replace the one that came with WordPress), and wp-config.php and .htaccess into the same folder as wp-admin.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Create an empty database and a database user in your hosting control panel. If the database name, user, password or server differ from the old site, change DB_NAME, DB_USER, DB_PASSWORD and DB_HOST in wp-config.php. Do not change $table_prefix. Backups never contain the real security keys: replace the eight lines that say "put your unique phrase here" with new ones from api.wordpress.org/secret-key/1.1/salt (if you skip this, WordPress creates keys by itself).', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Import …_database.sql.gz into the new database with phpMyAdmin (Import). If the file is larger than phpMyAdmin allows, use your host\'s import tool, or SSH:', 'seljebackup'); ?>
        <code class="swpb-restore__code">gunzip &lt; backup_database.sql.gz | mysql -u USER -p DATABASE</code>
      </li>
      <li><?php echo esc_html__('Moving to a new address? Replace the old address with the new one using WP-CLI or a search-and-replace plugin (for example Better Search Replace). Never use find/replace in the .sql file itself: WordPress stores some settings in a format that breaks when text lengths change.', 'seljebackup'); ?>
        <code class="swpb-restore__code">wp search-replace 'https://old-site.com' 'https://new-site.com' --all-tables</code>
      </li>
      <li><?php echo esc_html__('Log in at /wp-admin with a user from the backup (everyone has to log in again because the security keys are new), go to Settings → Permalinks and click Save, clear caches, and check a few pages and images.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('In seljeBackup → Storage, connect each storage again (or enter its password again): saved connections are protected with the old security keys and cannot be read on the rebuilt site.', 'seljebackup'); ?></li>
    </ol>
    <p class="description"><?php echo esc_html__('If "Files" was set to "The entire WordPress folder" in Settings, WordPress itself is already in the zip: skip step 2 and upload everything from the zip.', 'seljebackup'); ?></p>

    <h4><?php echo esc_html__('If something goes wrong', 'seljebackup'); ?></h4>
    <ul class="swpb-restore__list">
      <li><?php echo esc_html__('"Error establishing a database connection": the database details in wp-config.php do not match the new database (step B4).', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Only the front page works, other pages show "Not found": go to Settings → Permalinks and click Save, or upload .htaccess again.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('Images are missing: the wp-content/uploads folder was not uploaded completely.', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('The site redirects to the old address: the search-and-replace in step B6 was not done (or not for all tables).', 'seljebackup'); ?></li>
      <li><?php echo esc_html__('The import stops or times out: use the host\'s import tool or the SSH command in step B5.', 'seljebackup'); ?></li>
    </ul>
  </details>
</div>

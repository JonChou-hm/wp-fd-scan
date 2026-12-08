<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @var array $swpb_view
 */
$swpb_admin = $swpb_view['admin'];
$swpb_s = $swpb_view['settings'];
global $wp_locale;
?>
<form method="post">
  <?php $swpb_admin->nonce_field('settings'); ?>
  <input type="hidden" name="swpb_action" value="save_settings" />

  <!-- ── Schedule ─────────────────────────────────────────────────── -->
  <div class="svf-settings-card swpb-card">
    <h2><?php echo esc_html__('Automatic backups', 'seljebackup'); ?></h2>
    <table class="form-table" role="presentation">
      <tr>
        <th scope="row"><label for="swpb-schedule"><?php echo esc_html__('How often', 'seljebackup'); ?></label></th>
        <td>
          <select id="swpb-schedule" name="swpb[schedule]">
            <option value="daily" <?php selected($swpb_s['schedule'], 'daily'); ?>><?php echo esc_html__('Every day', 'seljebackup'); ?></option>
            <option value="weekly" <?php selected($swpb_s['schedule'], 'weekly'); ?>><?php echo esc_html__('Every week', 'seljebackup'); ?></option>
            <option value="monthly" <?php selected($swpb_s['schedule'], 'monthly'); ?>><?php echo esc_html__('Every month', 'seljebackup'); ?></option>
            <option value="off" <?php selected($swpb_s['schedule'], 'off'); ?>><?php echo esc_html__('Off (manual only)', 'seljebackup'); ?></option>
          </select>
          <label>
            <?php echo esc_html__('at', 'seljebackup'); ?>
            <input type="time" name="swpb[schedule_time]" value="<?php echo esc_attr((string)$swpb_s['schedule_time']); ?>" />
          </label>
          <p class="description"><?php echo esc_html($swpb_view['scheduler']->describe()); ?>
            <?php
            /* translators: %s: timezone name */
            echo esc_html(sprintf(__('Times use the site timezone (%s).', 'seljebackup'), wp_timezone_string()));
            ?>
          </p>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-weekday"><?php echo esc_html__('Day (weekly)', 'seljebackup'); ?></label></th>
        <td>
          <select id="swpb-weekday" name="swpb[schedule_weekday]">
            <?php for ($swpb_d = 0; $swpb_d < 7; $swpb_d++) : ?>
              <option value="<?php echo esc_attr((string)$swpb_d); ?>" <?php selected((int)$swpb_s['schedule_weekday'], $swpb_d); ?>><?php echo esc_html($wp_locale->get_weekday($swpb_d)); ?></option>
            <?php endfor; ?>
          </select>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-monthday"><?php echo esc_html__('Day of month (monthly)', 'seljebackup'); ?></label></th>
        <td><input id="swpb-monthday" type="number" min="1" max="28" class="small-text" name="swpb[schedule_monthday]" value="<?php echo esc_attr((string)$swpb_s['schedule_monthday']); ?>" /></td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-schedule-type"><?php echo esc_html__('Automatic backups include', 'seljebackup'); ?></label></th>
        <td>
          <select id="swpb-schedule-type" name="swpb[schedule_type]">
            <option value="full" <?php selected($swpb_s['schedule_type'], 'full'); ?>><?php echo esc_html__('Database + files', 'seljebackup'); ?></option>
            <option value="database" <?php selected($swpb_s['schedule_type'], 'database'); ?>><?php echo esc_html__('Database only', 'seljebackup'); ?></option>
            <option value="files" <?php selected($swpb_s['schedule_type'], 'files'); ?>><?php echo esc_html__('Files only', 'seljebackup'); ?></option>
          </select>
        </td>
      </tr>
    </table>
  </div>

  <!-- ── What to back up ──────────────────────────────────────────── -->
  <div class="svf-settings-card swpb-card">
    <h2><?php echo esc_html__('What to back up', 'seljebackup'); ?></h2>
    <table class="form-table" role="presentation">
      <tr>
        <th scope="row"><?php echo esc_html__('Files', 'seljebackup'); ?></th>
        <td>
          <label><input type="radio" name="swpb[file_scope]" value="content" <?php checked($swpb_s['file_scope'], 'content'); ?> />
            <?php echo esc_html__('wp-content + wp-config.php and .htaccess (recommended — themes, plugins, uploads)', 'seljebackup'); ?></label><br />
          <label><input type="radio" name="swpb[file_scope]" value="full" <?php checked($swpb_s['file_scope'], 'full'); ?> />
            <?php echo esc_html__('The entire WordPress folder (also WordPress core files and anything else in the folder)', 'seljebackup'); ?></label>
          <p class="description"><?php echo esc_html__('wp-config.php is always backed up without its security keys and salts (they are replaced with placeholders), so they never leave this server.', 'seljebackup'); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row"><?php echo esc_html__('Skip', 'seljebackup'); ?></th>
        <td>
          <input type="hidden" name="swpb[exclude_default]" value="0" />
          <label><input type="checkbox" name="swpb[exclude_default]" value="1" <?php checked(!empty($swpb_s['exclude_default'])); ?> />
            <?php echo esc_html__('Cache folders and other backup plugins\' backups (recommended)', 'seljebackup'); ?></label><br />
          <input type="hidden" name="swpb[exclude_vcs]" value="0" />
          <label><input type="checkbox" name="swpb[exclude_vcs]" value="1" <?php checked(!empty($swpb_s['exclude_vcs'])); ?> />
            <?php echo esc_html__('Developer folders (.git, node_modules)', 'seljebackup'); ?></label>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-exclude-custom"><?php echo esc_html__('Also skip', 'seljebackup'); ?></label></th>
        <td>
          <textarea id="swpb-exclude-custom" name="swpb[exclude_custom]" rows="4" class="large-text code" placeholder="wp-content/uploads/videos&#10;wp-content/uploads/*/big-*.zip"><?php echo esc_textarea((string)$swpb_s['exclude_custom']); ?></textarea>
          <p class="description"><?php echo esc_html__('One path per line, relative to the WordPress folder. Wildcards (*) are allowed.', 'seljebackup'); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-max-file"><?php echo esc_html__('Skip files larger than', 'seljebackup'); ?></label></th>
        <td>
          <input id="swpb-max-file" type="number" min="0" class="small-text" name="swpb[max_file_mb]" value="<?php echo esc_attr((string)$swpb_s['max_file_mb']); ?>" /> MB
          <p class="description"><?php echo esc_html__('0 = no limit.', 'seljebackup'); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row"><?php echo esc_html__('Database', 'seljebackup'); ?></th>
        <td>
          <input type="hidden" name="swpb[db_all_tables]" value="0" />
          <label><input type="checkbox" name="swpb[db_all_tables]" value="1" <?php checked(!empty($swpb_s['db_all_tables'])); ?> />
            <?php
            global $wpdb;
            /* translators: %s: table prefix */
            echo esc_html(sprintf(__('Include tables that do not start with "%s" (other applications sharing this database)', 'seljebackup'), $wpdb->base_prefix));
            ?></label>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-exclude-tables"><?php echo esc_html__('Skip tables', 'seljebackup'); ?></label></th>
        <td>
          <textarea id="swpb-exclude-tables" name="swpb[exclude_tables]" rows="3" class="large-text code"><?php echo esc_textarea((string)$swpb_s['exclude_tables']); ?></textarea>
          <p class="description"><?php echo esc_html__('One full table name per line, e.g. large log tables you don\'t need.', 'seljebackup'); ?></p>
        </td>
      </tr>
    </table>
  </div>

  <!-- ── Keep & notify ────────────────────────────────────────────── -->
  <div class="svf-settings-card swpb-card">
    <h2><?php echo esc_html__('Keeping backups and notifications', 'seljebackup'); ?></h2>
    <table class="form-table" role="presentation">
      <tr>
        <th scope="row"><label for="swpb-keep-local"><?php echo esc_html__('Keep on this server', 'seljebackup'); ?></label></th>
        <td>
          <input id="swpb-keep-local" type="number" min="0" max="100" class="small-text" name="swpb[keep_local]" value="<?php echo esc_attr((string)$swpb_s['keep_local']); ?>" />
          <?php echo esc_html__('most recent backups', 'seljebackup'); ?>
          <p class="description"><?php echo esc_html__('0 = remove the local copy as soon as it is safely uploaded to cloud storage (saves disk space). How many to keep in the cloud is set per storage.', 'seljebackup'); ?></p>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-notify-on"><?php echo esc_html__('Email me', 'seljebackup'); ?></label></th>
        <td>
          <select id="swpb-notify-on" name="swpb[notify_on]">
            <option value="failure" <?php selected($swpb_s['notify_on'], 'failure'); ?>><?php echo esc_html__('Only when something goes wrong', 'seljebackup'); ?></option>
            <option value="always" <?php selected($swpb_s['notify_on'], 'always'); ?>><?php echo esc_html__('After every backup', 'seljebackup'); ?></option>
            <option value="never" <?php selected($swpb_s['notify_on'], 'never'); ?>><?php echo esc_html__('Never', 'seljebackup'); ?></option>
          </select>
        </td>
      </tr>
      <tr>
        <th scope="row"><label for="swpb-notify-email"><?php echo esc_html__('Email address', 'seljebackup'); ?></label></th>
        <td>
          <input id="swpb-notify-email" type="text" class="regular-text" name="swpb[notify_email]" value="<?php echo esc_attr((string)$swpb_s['notify_email']); ?>" placeholder="<?php echo esc_attr((string)get_option('admin_email')); ?>" />
          <p class="description"><?php echo esc_html__('Leave empty to use the site admin email. Separate several addresses with commas.', 'seljebackup'); ?></p>
        </td>
      </tr>
    </table>
  </div>

  <!-- ── Advanced ─────────────────────────────────────────────────── -->
  <div class="svf-settings-card swpb-card">
    <details>
      <summary><strong><?php echo esc_html__('Advanced', 'seljebackup'); ?></strong></summary>
      <table class="form-table" role="presentation">
        <tr>
          <th scope="row"><label for="swpb-step-pause"><?php echo esc_html__('Low-impact mode', 'seljebackup'); ?></label></th>
          <td>
            <select id="swpb-step-pause" name="swpb[step_pause]">
              <option value="0" <?php selected((int)$swpb_s['step_pause'], 0); ?>><?php echo esc_html__('Off — finish as fast as possible', 'seljebackup'); ?></option>
              <option value="5" <?php selected((int)$swpb_s['step_pause'], 5); ?>><?php echo esc_html__('Light — pause 5 seconds between steps', 'seljebackup'); ?></option>
              <option value="15" <?php selected((int)$swpb_s['step_pause'], 15); ?>><?php echo esc_html__('Medium — pause 15 seconds between steps', 'seljebackup'); ?></option>
              <option value="30" <?php selected((int)$swpb_s['step_pause'], 30); ?>><?php echo esc_html__('Gentle — pause 30 seconds between steps', 'seljebackup'); ?></option>
            </select>
            <p class="description"><?php echo esc_html__('Gives the server a break between backup steps, so busy or low-cost hosting stays responsive and CPU limits are not hit. Backups of large sites take longer; small sites that finish in one step are not affected. The pause uses no CPU.', 'seljebackup'); ?></p>
          </td>
        </tr>
        <tr>
          <th scope="row"><label for="swpb-budget"><?php echo esc_html__('Time per step', 'seljebackup'); ?></label></th>
          <td>
            <input id="swpb-budget" type="number" min="5" max="120" class="small-text" name="swpb[time_budget]" value="<?php echo esc_attr((string)$swpb_s['time_budget']); ?>" />
            <?php echo esc_html__('seconds', 'seljebackup'); ?>
            <p class="description"><?php echo esc_html__('Backups run in short steps so hosting time limits are never hit. Lower this if backups fail with "stopped by the server". It is automatically reduced after a failed step.', 'seljebackup'); ?></p>
          </td>
        </tr>
        <tr>
          <th scope="row"><label for="swpb-part"><?php echo esc_html__('Split files archive every', 'seljebackup'); ?></label></th>
          <td>
            <input id="swpb-part" type="number" min="0" class="small-text" name="swpb[part_size_mb]" value="<?php echo esc_attr((string)$swpb_s['part_size_mb']); ?>" /> MB
            <p class="description"><?php echo esc_html__('0 = one single .zip file (recommended). Set e.g. 2000 if your storage has a maximum file size. Each part is a complete, separate zip file.', 'seljebackup'); ?></p>
          </td>
        </tr>
      </table>
    </details>
  </div>

  <p class="submit"><button type="submit" class="button button-primary"><?php echo esc_html__('Save settings', 'seljebackup'); ?></button></p>
</form>

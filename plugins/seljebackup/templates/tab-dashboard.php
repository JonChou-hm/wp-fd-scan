<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @var array $swpb_view
 */
$swpb_admin = $swpb_view['admin'];
$swpb_settings = $swpb_view['settings'];
$swpb_status = $swpb_view['runner']->status();
$swpb_latest = $swpb_view['registry']->latest();
$swpb_dests = $swpb_view['destinations']->all();
?>

<?php if (empty($swpb_settings['setup_done'])) : ?>
  <!-- ── Quick setup (shown until completed) ─────────────────────── -->
  <div class="svf-settings-card swpb-card swpb-setup">
    <h2><?php echo esc_html__('Welcome! Set up backups in three quick choices', 'seljebackup'); ?></h2>
    <form method="post">
      <?php $swpb_admin->nonce_field('dashboard'); ?>
      <input type="hidden" name="swpb_action" value="quick_setup" />

      <fieldset class="swpb-setup-step">
        <legend>1. <?php echo esc_html__('What should be backed up?', 'seljebackup'); ?></legend>
        <label><input type="radio" name="schedule_type" value="full" checked /> <?php echo esc_html__('Everything: database + files (recommended)', 'seljebackup'); ?></label>
        <label><input type="radio" name="schedule_type" value="database" /> <?php echo esc_html__('Database only (posts, pages, settings, users — small and fast)', 'seljebackup'); ?></label>
      </fieldset>

      <fieldset class="swpb-setup-step">
        <legend>2. <?php echo esc_html__('How often?', 'seljebackup'); ?></legend>
        <label><input type="radio" name="schedule" value="daily" checked /> <?php echo esc_html__('Every day (recommended)', 'seljebackup'); ?></label>
        <label><input type="radio" name="schedule" value="weekly" /> <?php echo esc_html__('Every week', 'seljebackup'); ?></label>
        <label><input type="radio" name="schedule" value="off" /> <?php echo esc_html__('Only when I click "Back up now"', 'seljebackup'); ?></label>
      </fieldset>

      <fieldset class="swpb-setup-step">
        <legend>3. <?php echo esc_html__('Where should backups be kept?', 'seljebackup'); ?></legend>
        <label><input type="radio" name="where" value="local" checked /> <?php echo esc_html__('On this server only (you can add cloud storage later)', 'seljebackup'); ?></label>
        <?php foreach (SWPB_Destinations::types() as $swpb_type => $swpb_class) : ?>
          <?php if ($swpb_class::is_supported()) : ?>
            <label><input type="radio" name="where" value="<?php echo esc_attr($swpb_type); ?>" /> <?php echo esc_html($swpb_class::label()); ?></label>
          <?php endif; ?>
        <?php endforeach; ?>
        <p class="description"><?php echo esc_html__('A copy outside this server protects you if the server is hacked or the host fails.', 'seljebackup'); ?></p>
      </fieldset>

      <p><button type="submit" class="button button-primary button-hero"><?php echo esc_html__('Save and continue', 'seljebackup'); ?></button></p>
    </form>
  </div>
<?php endif; ?>

<!-- ── Back up now ─────────────────────────────────────────────────── -->
<div class="svf-settings-card swpb-card swpb-backup-now" id="swpb-backup-now" data-running="<?php echo $swpb_status['running'] ? '1' : '0'; ?>">
  <div class="swpb-backup-now__controls" <?php echo $swpb_status['running'] ? 'hidden' : ''; ?>>
    <button type="button" class="button button-primary button-hero" id="swpb-start">
      <span class="dashicons dashicons-backup" aria-hidden="true"></span>
      <?php echo esc_html__('Back up now', 'seljebackup'); ?>
    </button>
    <label class="swpb-type-select">
      <span class="screen-reader-text"><?php echo esc_html__('Backup type', 'seljebackup'); ?></span>
      <select id="swpb-type">
        <option value="full"><?php echo esc_html__('Database + files', 'seljebackup'); ?></option>
        <option value="database"><?php echo esc_html__('Database only', 'seljebackup'); ?></option>
        <option value="files"><?php echo esc_html__('Files only', 'seljebackup'); ?></option>
      </select>
    </label>
    <p class="description"><?php echo esc_html__('Creates two files: one for the database (.sql.gz) and one for your files (.zip).', 'seljebackup'); ?></p>
  </div>

  <div class="swpb-progress" id="swpb-progress" <?php echo $swpb_status['running'] ? '' : 'hidden'; ?>>
    <div class="swpb-progress__label" id="swpb-progress-label"><?php echo esc_html((string)($swpb_status['job']['label'] ?? '')); ?></div>
    <div class="swpb-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string)($swpb_status['job']['progress'] ?? 0)); ?>">
      <span id="swpb-progress-fill" style="width:<?php echo esc_attr((string)($swpb_status['job']['progress'] ?? 0)); ?>%"></span>
    </div>
    <pre class="swpb-progress__log" id="swpb-progress-log"></pre>
    <p class="swpb-progress__hint description" id="swpb-progress-hint" hidden></p>
    <button type="button" class="button button-link-delete" id="swpb-cancel"><?php echo esc_html__('Cancel backup', 'seljebackup'); ?></button>
  </div>

  <div class="swpb-result" id="swpb-result" hidden></div>
</div>

<!-- ── Status ──────────────────────────────────────────────────────── -->
<div class="svf-settings-card swpb-card">
  <h2><?php echo esc_html__('Status', 'seljebackup'); ?></h2>
  <table class="widefat striped swpb-status-table">
    <tbody>
      <tr>
        <th scope="row"><?php echo esc_html__('Last backup', 'seljebackup'); ?></th>
        <td>
          <?php if ($swpb_latest) : ?>
            <?php
            $swpb_size = array_sum(array_column((array)$swpb_latest['files'], 'size'));
            echo esc_html(sprintf(
                /* translators: 1: date, 2: relative time, 3: backup type, 4: size */
                __('%1$s (%2$s ago) — %3$s, %4$s', 'seljebackup'),
                wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)$swpb_latest['created']),
                human_time_diff((int)$swpb_latest['created'], time()),
                SWPB_Notifier::type_label((string)$swpb_latest['type']),
                size_format($swpb_size)
            ));
            ?>
            <?php if (!empty($swpb_latest['warnings'])) : ?>
              <span class="swpb-badge swpb-badge--warning"><?php echo esc_html__('with warnings', 'seljebackup'); ?></span>
            <?php endif; ?>
          <?php else : ?>
            <span class="swpb-badge swpb-badge--warning"><?php echo esc_html__('No backups yet', 'seljebackup'); ?></span>
          <?php endif; ?>
          <?php if (!$swpb_status['running'] && ($swpb_status['job']['status'] ?? '') === 'failed') : ?>
            <div class="swpb-inline-error">
              <?php
              echo esc_html(sprintf(
                  /* translators: %s: error message */
                  __('The most recent attempt failed: %s', 'seljebackup'),
                  (string)$swpb_status['job']['error']
              ));
              ?>
            </div>
          <?php endif; ?>
        </td>
      </tr>
      <tr>
        <th scope="row"><?php echo esc_html__('Schedule', 'seljebackup'); ?></th>
        <td>
          <?php echo esc_html($swpb_view['scheduler']->describe()); ?>
          <a href="<?php echo esc_url($swpb_admin->url('settings')); ?>"><?php echo esc_html__('Change', 'seljebackup'); ?></a>
        </td>
      </tr>
      <tr>
        <th scope="row"><?php echo esc_html__('Stored in', 'seljebackup'); ?></th>
        <td>
          <div><?php
          echo esc_html(sprintf(
              /* translators: %d: number of backups kept */
              _n('This server (keeps the last %d backup)', 'This server (keeps the last %d backups)', max(1, (int)$swpb_settings['keep_local']), 'seljebackup'),
              (int)$swpb_settings['keep_local']
          ));
          ?></div>
          <?php foreach ($swpb_dests as $swpb_dest) : ?>
            <?php
            $swpb_ready = false;
            try {
                $swpb_ready = !empty($swpb_dest['enabled']) && $swpb_view['destinations']->adapter($swpb_dest)->is_ready();
            } catch (Throwable $e) {
                $swpb_ready = false;
            }
            ?>
            <div>
              <?php echo esc_html((string)$swpb_dest['name']); ?>
              <?php if ($swpb_ready) : ?>
                <span class="swpb-badge swpb-badge--ok"><?php echo esc_html__('ready', 'seljebackup'); ?></span>
              <?php elseif (empty($swpb_dest['enabled'])) : ?>
                <span class="swpb-badge"><?php echo esc_html__('paused', 'seljebackup'); ?></span>
              <?php else : ?>
                <span class="swpb-badge swpb-badge--warning"><?php echo esc_html__('not connected', 'seljebackup'); ?></span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if (!$swpb_dests) : ?>
            <p class="description">
              <?php echo esc_html__('Tip: add cloud storage so a copy survives if this server fails.', 'seljebackup'); ?>
              <a href="<?php echo esc_url($swpb_admin->url('storage')); ?>"><?php echo esc_html__('Add storage', 'seljebackup'); ?></a>
            </p>
          <?php endif; ?>
        </td>
      </tr>
    </tbody>
  </table>
</div>

<!-- ── What takes up space? ────────────────────────────────────────── -->
<div class="svf-settings-card swpb-card swpb-space" id="swpb-space">
  <h2><?php echo esc_html__('What takes up space?', 'seljebackup'); ?></h2>
  <p class="description"><?php echo esc_html__('Measures your site\'s folders, largest files and database tables, and shows what goes into your backups. Nothing is changed or deleted — you only choose what to skip.', 'seljebackup'); ?></p>
  <p>
    <button type="button" class="button" id="swpb-space-run"><?php echo esc_html__('Analyze now', 'seljebackup'); ?></button>
    <span id="swpb-space-status" class="swpb-muted" aria-live="polite"></span>
  </p>
  <div id="swpb-space-result"></div>
</div>

<!-- ── System check ────────────────────────────────────────────────── -->
<div class="svf-settings-card swpb-card">
  <details>
    <summary><strong><?php echo esc_html__('System check', 'seljebackup'); ?></strong></summary>
    <table class="widefat striped swpb-checks">
      <tbody>
        <?php foreach ($swpb_view['preflight']->run() as $swpb_check) : ?>
          <tr>
            <td class="swpb-check-icon"><span class="swpb-dot swpb-dot--<?php echo esc_attr($swpb_check['status']); ?>" aria-hidden="true"></span></td>
            <th scope="row"><?php echo esc_html($swpb_check['label']); ?></th>
            <td><?php echo esc_html($swpb_check['message']); ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p>
      <button type="button" class="button" id="swpb-loopback"><?php echo esc_html__('Test background processing', 'seljebackup'); ?></button>
      <span id="swpb-loopback-result" class="swpb-test-result"></span>
    </p>
  </details>
</div>

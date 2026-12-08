<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @var array $swpb_view
 */
$swpb_admin = $swpb_view['admin'];
$swpb_remote = $swpb_view['remote'];
$swpb_new_key = (string)$swpb_view['new_api_key'];
$swpb_info = $swpb_remote->api_key_info();
$swpb_api_base = rest_url(SWPB_REST_NAMESPACE);
$swpb_webhook = $swpb_remote->webhook();
?>

<!-- ── API key ─────────────────────────────────────────────────────── -->
<div class="svf-settings-card swpb-card">
  <h2><?php echo esc_html__('Connect a dashboard', 'seljebackup'); ?></h2>
  <p><?php echo esc_html__('Let your own dashboard (or any tool) start backups and see their status. Create an API key and paste the connection string into your dashboard — that is all it needs.', 'seljebackup'); ?></p>

  <?php if (!is_ssl()) : ?>
    <div class="notice notice-warning inline"><p><?php echo esc_html__('This site does not use HTTPS. The API key would be sent unencrypted — enable HTTPS before using remote access.', 'seljebackup'); ?></p></div>
  <?php endif; ?>

  <?php if ($swpb_new_key !== '') : ?>
    <div class="swpb-new-key">
      <p><strong><?php echo esc_html__('Copy these now — the key is shown only once.', 'seljebackup'); ?></strong></p>
      <p><?php echo esc_html__('Connection string (site address + key in one):', 'seljebackup'); ?></p>
      <div class="swpb-copy-row">
        <code id="swpb-conn"><?php echo esc_html(SWPB_Remote_Auth::connection_string($swpb_new_key)); ?></code>
        <button type="button" class="button button-primary swpb-copy" data-copy-target="swpb-conn"><?php echo esc_html__('Copy', 'seljebackup'); ?></button>
      </div>
      <p><?php echo esc_html__('Or separately — API address:', 'seljebackup'); ?></p>
      <div class="swpb-copy-row">
        <code id="swpb-api-url"><?php echo esc_html($swpb_api_base); ?></code>
        <button type="button" class="button swpb-copy" data-copy-target="swpb-api-url"><?php echo esc_html__('Copy', 'seljebackup'); ?></button>
      </div>
      <p><?php echo esc_html__('API key:', 'seljebackup'); ?></p>
      <div class="swpb-copy-row">
        <code id="swpb-api-key"><?php echo esc_html($swpb_new_key); ?></code>
        <button type="button" class="button swpb-copy" data-copy-target="swpb-api-key"><?php echo esc_html__('Copy', 'seljebackup'); ?></button>
      </div>
    </div>
  <?php endif; ?>

  <form method="post" class="swpb-inline-form">
    <?php $swpb_admin->nonce_field('remote'); ?>
    <?php if ($swpb_remote->has_api_key()) : ?>
      <p>
        <?php
        echo esc_html(sprintf(
            /* translators: 1: key hint, 2: date, 3: last used */
            __('Active key %1$s, created %2$s. Last used: %3$s.', 'seljebackup'),
            $swpb_info['hint'],
            wp_date(get_option('date_format'), $swpb_info['created']),
            $swpb_info['last_used']
                /* translators: %s: time span, e.g. "5 minutes" */
                ? sprintf(__('%s ago', 'seljebackup'), human_time_diff($swpb_info['last_used'], time()))
                : __('never', 'seljebackup')
        ));
        ?>
      </p>
      <button type="submit" name="swpb_action" value="generate_api_key" class="button" onclick="return confirm('<?php echo esc_js(__('Create a new key? The old key stops working immediately.', 'seljebackup')); ?>');"><?php echo esc_html__('Create new key', 'seljebackup'); ?></button>
      <button type="submit" name="swpb_action" value="revoke_api_key" class="button button-link-delete" onclick="return confirm('<?php echo esc_js(__('Revoke the API key? Connected dashboards lose access.', 'seljebackup')); ?>');"><?php echo esc_html__('Revoke key', 'seljebackup'); ?></button>
    <?php else : ?>
      <button type="submit" name="swpb_action" value="generate_api_key" class="button button-primary"><?php echo esc_html__('Create API key', 'seljebackup'); ?></button>
    <?php endif; ?>
  </form>

  <details class="swpb-api-docs">
    <summary><strong><?php echo esc_html__('API reference for developers', 'seljebackup'); ?></strong></summary>
    <p><?php echo esc_html__('Send the key in the header "Authorization: Bearer <key>" (or "X-SWPB-Key: <key>" if your host strips Authorization headers). A WordPress Application Password of an administrator also works.', 'seljebackup'); ?></p>
    <table class="widefat striped">
      <tbody>
        <tr><td><code>GET /status</code></td><td><?php echo esc_html__('Health (ok / warning / error), last backup, running job, next scheduled run, storage status.', 'seljebackup'); ?></td></tr>
        <tr><td><code>POST /backups</code></td><td><?php echo esc_html__('Start a backup. Optional JSON body: {"type": "full" | "database" | "files"}. Returns 202, or 409 if one is already running.', 'seljebackup'); ?></td></tr>
        <tr><td><code>GET /job</code></td><td><?php echo esc_html__('Progress of the current/last backup (poll every few seconds).', 'seljebackup'); ?></td></tr>
        <tr><td><code>GET /backups</code></td><td><?php echo esc_html__('List of backups with sizes and where they are stored.', 'seljebackup'); ?></td></tr>
      </tbody>
    </table>
    <p><?php echo esc_html__('Example:', 'seljebackup'); ?></p>
    <pre class="swpb-code">curl -X POST "<?php echo esc_html($swpb_api_base); ?>/backups" \
  -H "Authorization: Bearer swpb_…" \
  -H "Content-Type: application/json" \
  -d '{"type":"full"}'</pre>
    <p><?php echo esc_html__('The connection string is "swpb1:" followed by base64url-encoded JSON: {"url": "<API address>", "key": "<API key>", "site": "<site name>"}.', 'seljebackup'); ?></p>
  </details>
</div>

<!-- ── Webhook ─────────────────────────────────────────────────────── -->
<div class="svf-settings-card swpb-card">
  <h2><?php echo esc_html__('Webhook (optional)', 'seljebackup'); ?></h2>
  <p><?php echo esc_html__('Your dashboard can be told when a backup finishes or fails, instead of asking repeatedly. We send a JSON POST signed with HMAC-SHA256 in the X-SWPB-Signature header.', 'seljebackup'); ?></p>
  <form method="post">
    <?php $swpb_admin->nonce_field('remote'); ?>
    <input type="hidden" name="swpb_action" value="save_webhook" />
    <input type="url" class="large-text" name="webhook_url" value="<?php echo esc_attr($swpb_webhook['url']); ?>" placeholder="https://dashboard.example.com/api/backup-webhook" />
    <p><button type="submit" class="button"><?php echo esc_html__('Save webhook', 'seljebackup'); ?></button></p>
  </form>
  <?php if ($swpb_webhook['secret'] !== '') : ?>
    <p><?php echo esc_html__('Signing secret:', 'seljebackup'); ?></p>
    <div class="swpb-copy-row">
      <code id="swpb-webhook-secret"><?php echo esc_html($swpb_webhook['secret']); ?></code>
      <button type="button" class="button swpb-copy" data-copy-target="swpb-webhook-secret"><?php echo esc_html__('Copy', 'seljebackup'); ?></button>
    </div>
  <?php endif; ?>
</div>

<!-- ── Cron URL ────────────────────────────────────────────────────── -->
<div class="svf-settings-card swpb-card">
  <h2><?php echo esc_html__('Cron URL (makes schedules reliable)', 'seljebackup'); ?></h2>
  <p><?php echo esc_html__('WordPress only runs scheduled tasks when someone visits the site. On quiet sites, add this address to a free service such as cron-job.org (every 5–15 minutes), or to your host\'s cron jobs. It only starts due backups and continues running ones.', 'seljebackup'); ?></p>
  <div class="swpb-copy-row">
    <code id="swpb-cron-url"><?php echo esc_html($swpb_remote->cron_url()); ?></code>
    <button type="button" class="button swpb-copy" data-copy-target="swpb-cron-url"><?php echo esc_html__('Copy', 'seljebackup'); ?></button>
  </div>
  <form method="post" class="swpb-inline-form">
    <?php $swpb_admin->nonce_field('remote'); ?>
    <p><button type="submit" name="swpb_action" value="regenerate_cron_key" class="button button-small"><?php echo esc_html__('Create a new cron URL', 'seljebackup'); ?></button></p>
  </form>
</div>

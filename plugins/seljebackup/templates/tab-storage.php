<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @var array $swpb_view
 */
$swpb_admin = $swpb_view['admin'];
$swpb_store = $swpb_view['destinations'];
$swpb_all = $swpb_store->all();
$swpb_types = SWPB_Destinations::types();

$swpb_editing = $swpb_view['edit_id'] !== '' ? $swpb_store->get($swpb_view['edit_id']) : null;
$swpb_form_type = $swpb_editing ? (string)$swpb_editing['type'] : $swpb_view['add_type'];
$swpb_form_class = $swpb_form_type !== '' ? SWPB_Destinations::class_for($swpb_form_type) : null;
$swpb_redirect_uri = SWPB_Storage_OAuth::redirect_uri();
?>

<div class="svf-settings-card swpb-card">
  <h2><?php echo esc_html__('Storage', 'seljebackup'); ?></h2>
  <p><?php echo esc_html__('Every backup is kept on this server. Add one or more destinations below to also keep a copy somewhere else — this is what saves you if the server itself fails.', 'seljebackup'); ?></p>

  <?php if ($swpb_all) : ?>
    <table class="widefat striped swpb-dest-table">
      <thead>
        <tr>
          <th><?php echo esc_html__('Name', 'seljebackup'); ?></th>
          <th><?php echo esc_html__('Status', 'seljebackup'); ?></th>
          <th><?php echo esc_html__('Keeps', 'seljebackup'); ?></th>
          <th><?php echo esc_html__('Actions', 'seljebackup'); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($swpb_all as $swpb_dest) : ?>
          <?php
          $swpb_adapter = $swpb_store->adapter($swpb_dest);
          $swpb_is_oauth = $swpb_adapter instanceof SWPB_Storage_OAuth;
          $swpb_connected = $swpb_is_oauth ? $swpb_adapter->is_connected() : $swpb_adapter->is_ready();
          ?>
          <tr>
            <td>
              <strong><?php echo esc_html((string)$swpb_dest['name']); ?></strong>
              <div class="swpb-muted"><?php echo esc_html($swpb_adapter::label()); ?></div>
            </td>
            <td>
              <?php if (empty($swpb_dest['enabled'])) : ?>
                <span class="swpb-badge"><?php echo esc_html__('Paused', 'seljebackup'); ?></span>
              <?php elseif ($swpb_connected) : ?>
                <span class="swpb-badge swpb-badge--ok"><?php echo esc_html($swpb_is_oauth ? __('Connected', 'seljebackup') : __('Ready', 'seljebackup')); ?></span>
              <?php else : ?>
                <span class="swpb-badge swpb-badge--warning"><?php echo esc_html($swpb_is_oauth ? __('Not connected', 'seljebackup') : __('Incomplete', 'seljebackup')); ?></span>
              <?php endif; ?>
              <div class="swpb-test-result" data-test-result="<?php echo esc_attr((string)$swpb_dest['id']); ?>"></div>
            </td>
            <td>
              <?php
              echo (int)$swpb_dest['keep'] > 0
                  ? esc_html(sprintf(
                      /* translators: %d: number of backups */
                      _n('last %d backup', 'last %d backups', (int)$swpb_dest['keep'], 'seljebackup'),
                      (int)$swpb_dest['keep']
                  ))
                  : esc_html__('all backups', 'seljebackup');
              ?>
            </td>
            <td class="swpb-actions">
              <a class="button button-small" href="<?php echo esc_url($swpb_admin->url('storage', ['edit' => $swpb_dest['id']])); ?>"><?php echo esc_html__('Edit', 'seljebackup'); ?></a>
              <button type="button" class="button button-small swpb-test-dest" data-dest="<?php echo esc_attr((string)$swpb_dest['id']); ?>"><?php echo esc_html__('Test connection', 'seljebackup'); ?></button>
              <?php if ($swpb_is_oauth) : ?>
                <form method="post" class="swpb-inline-form">
                  <?php $swpb_admin->nonce_field('storage'); ?>
                  <input type="hidden" name="dest_id" value="<?php echo esc_attr((string)$swpb_dest['id']); ?>" />
                  <?php if ($swpb_adapter->is_connected()) : ?>
                    <button type="submit" name="swpb_action" value="disconnect_destination" class="button button-small"><?php echo esc_html__('Disconnect', 'seljebackup'); ?></button>
                  <?php else : ?>
                    <button type="submit" name="swpb_action" value="connect_destination" class="button button-small button-primary"><?php echo esc_html__('Connect', 'seljebackup'); ?></button>
                  <?php endif; ?>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <h3><?php echo esc_html__('Add storage', 'seljebackup'); ?></h3>
  <div class="swpb-type-grid">
    <?php foreach ($swpb_types as $swpb_type => $swpb_class) : ?>
      <?php if ($swpb_class::is_supported()) : ?>
        <a class="swpb-type-tile <?php echo !$swpb_editing && $swpb_form_type === $swpb_type ? 'is-active' : ''; ?>" href="<?php echo esc_url($swpb_admin->url('storage', ['add' => $swpb_type])); ?>">
          <?php echo esc_html($swpb_class::label()); ?>
        </a>
      <?php else : ?>
        <span class="swpb-type-tile is-disabled" title="<?php echo esc_attr($swpb_class::unsupported_reason()); ?>"><?php echo esc_html($swpb_class::label()); ?></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($swpb_form_class) : ?>
  <?php
  $swpb_values = $swpb_editing ? (array)$swpb_editing['settings'] : [];
  $swpb_secrets = $swpb_editing ? $swpb_store->secrets($swpb_editing) : [];
  $swpb_is_oauth_form = $swpb_form_class::uses_oauth();
  ?>
  <div class="svf-settings-card swpb-card swpb-dest-form">
    <h2>
      <?php
      echo esc_html($swpb_editing
          /* translators: %s: storage name */
          ? sprintf(__('Edit: %s', 'seljebackup'), (string)$swpb_editing['name'])
          /* translators: %s: storage type */
          : sprintf(__('Add %s', 'seljebackup'), $swpb_form_class::label()));
      ?>
    </h2>

    <div class="swpb-guide">
      <h3><?php echo esc_html__('Setup guide', 'seljebackup'); ?></h3>
      <?php $swpb_warning = $swpb_form_class::redirect_warning($swpb_redirect_uri); ?>
      <?php if ($swpb_warning !== '') : ?>
        <div class="notice notice-warning inline"><p><?php echo esc_html($swpb_warning); ?></p></div>
      <?php endif; ?>
      <?php
      // Steps are plain strings; ['heading' => …] starts a new numbered section.
      $swpb_open = false;
      $swpb_copy_id = 0;
      foreach ($swpb_form_class::guide() as $swpb_step) :
          if (is_array($swpb_step)) :
              if ($swpb_open) :
                  echo '</ol>';
              endif;
              ?>
              <h4 class="swpb-guide__heading"><?php echo esc_html((string)$swpb_step['heading']); ?></h4>
              <ol>
              <?php
              $swpb_open = true;
              continue;
          endif;
          if (!$swpb_open) :
              echo '<ol>';
              $swpb_open = true;
          endif;
          $swpb_parts = explode('{redirect}', $swpb_step);
          ?>
          <li>
            <?php echo esc_html($swpb_parts[0]); ?>
            <?php if (count($swpb_parts) > 1) : ?>
              <?php $swpb_copy_id++; ?>
              <span class="swpb-copy-row">
                <code id="swpb-redirect-uri-<?php echo (int)$swpb_copy_id; ?>"><?php echo esc_html($swpb_redirect_uri); ?></code>
                <button type="button" class="button button-small swpb-copy" data-copy-target="swpb-redirect-uri-<?php echo (int)$swpb_copy_id; ?>"><?php echo esc_html__('Copy', 'seljebackup'); ?></button>
              </span>
              <?php echo esc_html($swpb_parts[1]); ?>
            <?php endif; ?>
          </li>
      <?php endforeach; ?>
      <?php if ($swpb_open) : ?>
        </ol>
      <?php endif; ?>
    </div>

    <form method="post">
      <?php $swpb_admin->nonce_field('storage'); ?>
      <input type="hidden" name="swpb_action" value="save_destination" />
      <input type="hidden" name="dest_id" value="<?php echo esc_attr($swpb_editing ? (string)$swpb_editing['id'] : ''); ?>" />
      <input type="hidden" name="dest_type" value="<?php echo esc_attr($swpb_form_type); ?>" />

      <table class="form-table" role="presentation">
        <tr>
          <th scope="row"><label for="swpb-name"><?php echo esc_html__('Name', 'seljebackup'); ?></label></th>
          <td><input id="swpb-name" name="name" type="text" class="regular-text" value="<?php echo esc_attr($swpb_editing ? (string)$swpb_editing['name'] : $swpb_form_class::label()); ?>" /></td>
        </tr>

        <?php foreach ($swpb_form_class::fields() as $swpb_key => $swpb_field) : ?>
          <?php
          $swpb_input_id = 'swpb-field-' . $swpb_key;
          $swpb_value = $swpb_values[$swpb_key] ?? ($swpb_field['default'] ?? '');
          ?>
          <tr>
            <th scope="row">
              <label for="<?php echo esc_attr($swpb_input_id); ?>">
                <?php echo esc_html($swpb_field['label']); ?>
                <?php if (!empty($swpb_field['required'])) : ?><span class="swpb-required" aria-hidden="true">*</span><?php endif; ?>
              </label>
            </th>
            <td>
              <?php if ($swpb_field['type'] === 'checkbox') : ?>
                <input type="hidden" name="field_<?php echo esc_attr($swpb_key); ?>" value="0" />
                <label><input id="<?php echo esc_attr($swpb_input_id); ?>" type="checkbox" name="field_<?php echo esc_attr($swpb_key); ?>" value="1" <?php checked(!empty($swpb_value)); ?> /> <?php echo esc_html__('Yes', 'seljebackup'); ?></label>
              <?php elseif ($swpb_field['type'] === 'select') : ?>
                <select id="<?php echo esc_attr($swpb_input_id); ?>" name="field_<?php echo esc_attr($swpb_key); ?>">
                  <?php foreach ((array)$swpb_field['options'] as $swpb_opt => $swpb_opt_label) : ?>
                    <option value="<?php echo esc_attr((string)$swpb_opt); ?>" <?php selected((string)$swpb_value, (string)$swpb_opt); ?>><?php echo esc_html($swpb_opt_label); ?></option>
                  <?php endforeach; ?>
                </select>
              <?php elseif ($swpb_field['type'] === 'secret') : ?>
                <input id="<?php echo esc_attr($swpb_input_id); ?>" type="password" autocomplete="new-password" class="regular-text" name="field_<?php echo esc_attr($swpb_key); ?>" value=""
                  placeholder="<?php echo esc_attr(!empty($swpb_secrets[$swpb_key]) ? __('•••••••• (saved — leave empty to keep)', 'seljebackup') : ''); ?>" />
              <?php else : ?>
                <input id="<?php echo esc_attr($swpb_input_id); ?>" type="<?php echo $swpb_field['type'] === 'number' ? 'number' : 'text'; ?>" class="regular-text" name="field_<?php echo esc_attr($swpb_key); ?>"
                  value="<?php echo esc_attr((string)$swpb_value); ?>" placeholder="<?php echo esc_attr((string)($swpb_field['placeholder'] ?? '')); ?>" />
              <?php endif; ?>
              <?php if (!empty($swpb_field['help'])) : ?>
                <p class="description"><?php echo esc_html($swpb_field['help']); ?></p>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>

        <tr>
          <th scope="row"><label for="swpb-keep"><?php echo esc_html__('Keep', 'seljebackup'); ?></label></th>
          <td>
            <input id="swpb-keep" name="keep" type="number" min="0" max="1000" class="small-text" value="<?php echo esc_attr((string)($swpb_editing['keep'] ?? 10)); ?>" />
            <?php echo esc_html__('most recent backups here (0 = keep all).', 'seljebackup'); ?>
          </td>
        </tr>
        <tr>
          <th scope="row"><?php echo esc_html__('Active', 'seljebackup'); ?></th>
          <td>
            <label><input type="checkbox" name="enabled" value="1" <?php checked($swpb_editing ? !empty($swpb_editing['enabled']) : true); ?> /> <?php echo esc_html__('Upload new backups to this storage', 'seljebackup'); ?></label>
          </td>
        </tr>
      </table>

      <p class="submit">
        <button type="submit" class="button button-primary"><?php echo esc_html__('Save', 'seljebackup'); ?></button>
        <a class="button" href="<?php echo esc_url($swpb_admin->url('storage')); ?>"><?php echo esc_html__('Close', 'seljebackup'); ?></a>
      </p>
    </form>

    <?php if ($swpb_editing) : ?>
      <?php $swpb_edit_adapter = $swpb_store->adapter($swpb_editing); ?>
      <div class="swpb-dest-form__footer">
        <?php if ($swpb_is_oauth_form) : ?>
          <form method="post" class="swpb-inline-form">
            <?php $swpb_admin->nonce_field('storage'); ?>
            <input type="hidden" name="dest_id" value="<?php echo esc_attr((string)$swpb_editing['id']); ?>" />
            <?php if ($swpb_edit_adapter instanceof SWPB_Storage_OAuth && $swpb_edit_adapter->is_connected()) : ?>
              <span class="swpb-badge swpb-badge--ok"><?php echo esc_html__('Connected', 'seljebackup'); ?></span>
              <button type="submit" name="swpb_action" value="connect_destination" class="button"><?php echo esc_html__('Reconnect', 'seljebackup'); ?></button>
            <?php else : ?>
              <button type="submit" name="swpb_action" value="connect_destination" class="button button-primary"><?php echo esc_html__('Connect', 'seljebackup'); ?></button>
            <?php endif; ?>
          </form>
        <?php endif; ?>
        <button type="button" class="button swpb-test-dest" data-dest="<?php echo esc_attr((string)$swpb_editing['id']); ?>"><?php echo esc_html__('Test connection', 'seljebackup'); ?></button>
        <span class="swpb-test-result" data-test-result="<?php echo esc_attr((string)$swpb_editing['id']); ?>"></span>
        <form method="post" class="swpb-inline-form swpb-push-right" onsubmit="return confirm('<?php echo esc_js(__('Remove this storage? Backups already stored there are not deleted.', 'seljebackup')); ?>');">
          <?php $swpb_admin->nonce_field('storage'); ?>
          <input type="hidden" name="dest_id" value="<?php echo esc_attr((string)$swpb_editing['id']); ?>" />
          <button type="submit" name="swpb_action" value="delete_destination" class="button button-link-delete"><?php echo esc_html__('Remove storage', 'seljebackup'); ?></button>
        </form>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:ignoreFile - WordPress functions provided at runtime
/** @var array|null $item */
?>
<div class="wrap">
  <h1><?php echo esc_html($item ? __('Edit Redirect', 'basis-redirects') : __('Add New Redirect', 'basis-redirects')); ?></h1>
  <?php if (!empty($errors)) : ?>
    <div class="notice notice-error"><p>
      <?php foreach ($errors as $err) { echo esc_html($err) . '<br/>'; } ?>
    </p></div>
  <?php endif; ?>
  <form method="post" action="<?php echo esc_url(add_query_arg(['page'=> 'basis-redirects','action'=>'save'], admin_url('admin.php'))); ?>" class="basis-form">
    <?php wp_nonce_field('basis_redirects_save'); ?>
    <?php if ($item) : ?>
      <input type="hidden" name="id" value="<?php echo esc_attr((string)$item['id']); ?>" />
    <?php endif; ?>

    <div class="basisr-card">
      <h2 class="basisr-card__title"><?php echo esc_html__('Source', 'basis-redirects'); ?></h2>
      <p class="basisr-card__subtitle"><?php echo esc_html__('Define what should be matched.', 'basis-redirects'); ?></p>
      <table class="form-table" role="presentation">
        <tbody>
          <tr>
            <th scope="row">
              <label for="source"><?php echo esc_html__('Source Path', 'basis-redirects'); ?></label>
              <span class="dashicons dashicons-editor-help" title="<?php echo esc_attr__('Examples: /old-path, /category/post. Paths should start with /.', 'basis-redirects'); ?>" aria-label="<?php echo esc_attr__('Source path help', 'basis-redirects'); ?>"></span>
            </th>
            <td>
              <input name="source" id="source" type="text" class="regular-text" value="<?php echo esc_attr($item['source'] ?? ''); ?>" placeholder="/old-path" required>
              <p class="description"><?php echo esc_html__('Enter the path to match (must start with /).', 'basis-redirects'); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row">
              <label for="match_type"><?php echo esc_html__('Match Type', 'basis-redirects'); ?></label>
              <span class="dashicons dashicons-editor-help" title="<?php echo esc_attr__('Exact: matches the path exactly. Wildcard: use * to match parts (e.g., /blog/*). Regex: advanced patterns like /old-(.*)/i. Meta Refresh: client-side redirect.', 'basis-redirects'); ?>" aria-label="<?php echo esc_attr__('Match type help', 'basis-redirects'); ?>"></span>
            </th>
            <td>
              <select name="match_type" id="match_type">
                <?php $mt = $item['match_type'] ?? 'exact'; ?>
                <option value="exact" <?php selected($mt, 'exact'); ?>><?php echo esc_html__('Exact (default)', 'basis-redirects'); ?></option>
                <option value="wildcard" <?php selected($mt, 'wildcard'); ?>><?php echo esc_html__('Wildcard (* pattern)', 'basis-redirects'); ?></option>
                <option value="regex" <?php selected($mt, 'regex'); ?>><?php echo esc_html__('Regex (advanced)', 'basis-redirects'); ?></option>
                <option value="meta" <?php selected($mt, 'meta'); ?>><?php echo esc_html__('Meta Refresh (client-side)', 'basis-redirects'); ?></option>
              </select>
              <p class="description"><?php echo esc_html__('Choose how the source should match incoming requests.', 'basis-redirects'); ?></p>
            </td>
          </tr>
          <tr id="row-regex-pattern">
            <th scope="row">
              <label for="regex_pattern"><?php echo esc_html__('Regex Pattern', 'basis-redirects'); ?></label>
              <span class="dashicons dashicons-editor-help" title="<?php echo esc_attr__('Provide a valid PHP regex (including delimiters), e.g., /old-(.*)/i. Use with care.', 'basis-redirects'); ?>" aria-label="<?php echo esc_attr__('Regex pattern help', 'basis-redirects'); ?>"></span>
            </th>
            <td>
              <input name="regex_pattern" id="regex_pattern" type="text" class="regular-text" value="<?php echo esc_attr($item['regex_pattern'] ?? ''); ?>" placeholder="/old-(.*)/i">
              <p class="description"><?php echo esc_html__('Required when Match Type = Regex.', 'basis-redirects'); ?></p>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="basisr-card">
      <h2 class="basisr-card__title"><?php echo esc_html__('Target', 'basis-redirects'); ?></h2>
      <p class="basisr-card__subtitle"><?php echo esc_html__('Where to send the visitor.', 'basis-redirects'); ?></p>
      <table class="form-table" role="presentation">
        <tbody>
          <tr>
            <th scope="row">
              <label for="target"><?php echo esc_html__('Target URL/Path', 'basis-redirects'); ?></label>
              <span class="dashicons dashicons-editor-help" title="<?php echo esc_attr__('Examples: /new-path (internal) or https://example.com/new (external).', 'basis-redirects'); ?>" aria-label="<?php echo esc_attr__('Target help', 'basis-redirects'); ?>"></span>
            </th>
            <td>
              <input name="target" id="target" type="text" class="regular-text" value="<?php echo esc_attr($item['target'] ?? ''); ?>" placeholder="/new-path or https://example.com/new" required>
              <p class="description"><?php echo esc_html__('Specify where to redirect. Relative paths will use current site domain.', 'basis-redirects'); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row">
              <label for="status_code"><?php echo esc_html__('Status Code', 'basis-redirects'); ?></label>
              <span class="dashicons dashicons-editor-help" title="<?php echo esc_attr__('301: Permanent, 302: Temporary, 307: Temporary (method preserved). Use 301 for SEO when moving content.', 'basis-redirects'); ?>" aria-label="<?php echo esc_attr__('Status code help', 'basis-redirects'); ?>"></span>
            </th>
            <td>
              <?php $sc = isset($item['status_code']) ? (int)$item['status_code'] : 301; ?>
              <input name="status_code" id="status_code" type="number" min="200" max="399" value="<?php echo esc_attr((string)$sc); ?>" placeholder="301" required>
              <p class="description"><?php echo esc_html__('Common: 301 (Permanent), 302 (Temporary), 307 (Temporary).', 'basis-redirects'); ?></p>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="basisr-card">
      <h2 class="basisr-card__title"><?php echo esc_html__('Scheduling', 'basis-redirects'); ?></h2>
      <p class="basisr-card__subtitle"><?php echo esc_html__('Schedule when the rule is active.', 'basis-redirects'); ?></p>
      <table class="form-table" role="presentation">
        <tbody>
          <tr>
            <th scope="row"><label for="start_at"><?php echo esc_html__('Start Date/Time', 'basis-redirects'); ?></label></th>
            <td>
              <input name="start_at" id="start_at" type="datetime-local" value="<?php echo isset($item['start_at']) && $item['start_at'] ? esc_attr(date('Y-m-d\TH:i', strtotime($item['start_at']))) : ''; ?>" />
              <p class="description"><?php echo esc_html__('Optional: When to start applying this redirect.', 'basis-redirects'); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="end_at"><?php echo esc_html__('End Date/Time', 'basis-redirects'); ?></label></th>
            <td>
              <input name="end_at" id="end_at" type="datetime-local" value="<?php echo isset($item['end_at']) && $item['end_at'] ? esc_attr(date('Y-m-d\TH:i', strtotime($item['end_at']))) : ''; ?>" />
              <p class="description"><?php echo esc_html__('Optional: When to stop applying this redirect.', 'basis-redirects'); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="recurrence_days"><?php echo esc_html__('Recurring Days', 'basis-redirects'); ?></label></th>
            <td>
              <?php $days = isset($item['recurrence_days']) ? explode(',', strtolower((string)$item['recurrence_days'])) : []; ?>
              <?php $opts = ['mon','tue','wed','thu','fri','sat','sun']; ?>
              <?php foreach ($opts as $d): ?>
                <label class="basisr-chip" style="margin-right:8px;"><input type="checkbox" name="recurrence_days[]" value="<?php echo esc_attr($d); ?>" <?php checked(in_array($d, $days, true)); ?>> <?php echo esc_html(strtoupper($d)); ?></label>
              <?php endforeach; ?>
              <p class="description"><?php echo esc_html__('Optional: Apply only on selected days of week.', 'basis-redirects'); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="recurrence_start"><?php echo esc_html__('Daily Start Time', 'basis-redirects'); ?></label></th>
            <td>
              <input name="recurrence_start" id="recurrence_start" type="time" value="<?php echo esc_attr($item['recurrence_start'] ?? ''); ?>" />
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="recurrence_end"><?php echo esc_html__('Daily End Time', 'basis-redirects'); ?></label></th>
            <td>
              <input name="recurrence_end" id="recurrence_end" type="time" value="<?php echo esc_attr($item['recurrence_end'] ?? ''); ?>" />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="basisr-card">
      <h2 class="basisr-card__title"><?php echo esc_html__('Conditions', 'basis-redirects'); ?></h2>
      <p class="basisr-card__subtitle"><?php echo esc_html__('Apply only under these conditions.', 'basis-redirects'); ?></p>
      <table class="form-table" role="presentation">
        <tbody>
          <tr>
            <th scope="row"><label for="cond_device"><?php echo esc_html__('Device Type', 'basis-redirects'); ?></label></th>
            <td>
              <?php $cd = $item['cond_device'] ?? ''; ?>
              <select name="cond_device" id="cond_device">
                <option value=""><?php echo esc_html__('Any', 'basis-redirects'); ?></option>
                <option value="desktop" <?php selected($cd, 'desktop'); ?>><?php echo esc_html__('Desktop', 'basis-redirects'); ?></option>
                <option value="mobile" <?php selected($cd, 'mobile'); ?>><?php echo esc_html__('Mobile', 'basis-redirects'); ?></option>
              </select>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="cond_ua_regex"><?php echo esc_html__('User Agent Regex', 'basis-redirects'); ?></label></th>
            <td>
              <input name="cond_ua_regex" id="cond_ua_regex" type="text" class="large-text" value="<?php echo esc_attr($item['cond_ua_regex'] ?? ''); ?>" placeholder="/(Googlebot|Bingbot)/i" />
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="cond_countries"><?php echo esc_html__('Countries (ISO2, comma-separated)', 'basis-redirects'); ?></label></th>
            <td>
              <input name="cond_countries" id="cond_countries" type="text" class="regular-text" value="<?php echo esc_attr($item['cond_countries'] ?? ''); ?>" placeholder="US,DE,FR" />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="basisr-card">
      <h2 class="basisr-card__title"><?php echo esc_html__('Advanced Options', 'basis-redirects'); ?></h2>
      <p class="basisr-card__subtitle"><?php echo esc_html__('Optional settings. You can leave these as-is.', 'basis-redirects'); ?></p>
      <table class="form-table" role="presentation">
        <tbody>
          <tr>
            <th scope="row">
              <label for="priority"><?php echo esc_html__('Priority', 'basis-redirects'); ?></label>
              <span class="dashicons dashicons-editor-help" title="<?php echo esc_attr__('Lower number = higher priority. Useful when multiple rules could match the same path.', 'basis-redirects'); ?>" aria-label="<?php echo esc_attr__('Priority help', 'basis-redirects'); ?>"></span>
            </th>
            <td>
              <?php $pr = isset($item['priority']) ? (int)$item['priority'] : 10; ?>
              <input name="priority" id="priority" type="number" min="0" max="1000" value="<?php echo esc_attr((string)$pr); ?>" placeholder="10">
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="notes"><?php echo esc_html__('Notes', 'basis-redirects'); ?></label></th>
            <td>
              <textarea name="notes" id="notes" rows="4" class="large-text" placeholder="<?php echo esc_attr__('Optional notes', 'basis-redirects'); ?>"><?php echo isset($item['notes']) ? esc_textarea($item['notes']) : ''; ?></textarea>
            </td>
          </tr>
          <tr>
            <th scope="row"><?php echo esc_html__('Enabled', 'basis-redirects'); ?></th>
            <td>
              <?php $en = array_key_exists('enabled', (array)$item) ? !empty($item['enabled']) : true; ?>
              <label><input type="checkbox" name="enabled" value="1" <?php checked($en, true); ?>> <?php echo esc_html__('Active', 'basis-redirects'); ?></label>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="basisr-card">
      <h2 class="basisr-card__title"><?php echo esc_html__('Test & Save', 'basis-redirects'); ?></h2>
      <div class="basisr-stack">
        <p>
          <label for="sample_path"><strong><?php echo esc_html__('Sample Incoming Path', 'basis-redirects'); ?></strong></label>
          <input type="text" id="sample_path" class="regular-text" placeholder="/incoming/path" value="<?php echo esc_attr($item['source'] ?? ''); ?>" />
        </p>
        <p>
          <button type="button" class="button" id="basis-test-redirect"><?php echo esc_html__('Test Redirect', 'basis-redirects'); ?></button>
          <span id="basis-test-result" class="description" aria-live="polite"></span>
        </p>
        <div class="basisr-toolbar">
          <span></span>
          <div>
            <?php submit_button($item ? __('Update Redirect', 'basis-redirects') : __('Add Redirect', 'basis-redirects'), 'primary', '', false); ?>
          </div>
        </div>
      </div>
    </div>
  </form>
</div>


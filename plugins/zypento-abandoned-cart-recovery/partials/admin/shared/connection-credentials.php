<?php
/**
 * Connection panel — credentials group.
 *
 * SHARED PARTIAL. Every Zypento plugin that needs to talk to the
 * Zypento platform ships a byte-identical copy of this file at the
 * same path inside its own plugin directory. The class-admin pattern
 * pushes the `credentials` group key into the
 * `zypento_connection_groups` filter; PHP array semantics dedup to
 * one entry; the render method on whichever plugin's class won the
 * filter race `include`s this file.
 *
 * Drift detection: if you edit this file, **paste the same change
 * into the same path in every other Zypento plugin's `dev/` tree**.
 * `diff -r` between the partials is the canonical "are they in sync?"
 * check.
 *
 * Local variables in scope (the render method sets these before
 * including):
 *   $current_biz       string   business_id value from zypento_settings
 *   $current_api_key   string   api_key value from zypento_settings
 *   $field_labels      array    { business_id: { label, message },
 *                                api_key:     { label, message } }
 *
 * The `zypento-settings-content` form class is the same class
 * api-settings.js scopes to, so the canonical save handler keeps
 * working untouched.
 *
 * @package zypento
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form class="zypento-settings-content" novalidate>

	<div class="zypento-section-row">
		<div class="zypento-section-desc">
			<h3><?php echo esc_html( $field_labels['business_id']['label'] ); ?></h3>
			<p><?php echo esc_html( $field_labels['business_id']['message'] ); ?></p>
		</div>
		<div class="zypento-section-ctrl" data-type="business_id">
			<input class="zypento-input is-mono"
			       name="business_id"
			       type="text"
			       value="<?php echo esc_attr( $current_biz ); ?>"
			       placeholder="TPGHiYjrD48VJ2FJQu1RvnYVdq6vXhA0">
			<p class="zypento-field-error message" hidden></p>
		</div>
	</div>

	<div class="zypento-section-row">
		<div class="zypento-section-desc">
			<h3><?php echo esc_html( $field_labels['api_key']['label'] ); ?></h3>
			<p><?php echo esc_html( $field_labels['api_key']['message'] ); ?></p>
		</div>
		<div class="zypento-section-ctrl" data-type="api_key">
			<input class="zypento-input is-mono"
			       name="api_key"
			       type="password"
			       value="<?php echo esc_attr( $current_api_key ); ?>"
			       placeholder="Y2c1m5VgiSJ59VDLhFQwmv1pWQJiYv9Q">
			<p class="zypento-field-error message" hidden></p>
		</div>
	</div>

	<div class="zypento-panel-foot">
		<p class="zypento-msg zypento-message"></p>
		<button type="button" class="zypento-btn is-primary zypento-submit"><?php esc_html_e( 'Save changes', 'zypento' ); ?></button>
	</div>

</form>

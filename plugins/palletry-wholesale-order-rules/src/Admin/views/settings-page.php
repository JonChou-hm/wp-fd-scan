<?php
/**
 * Rules settings screen template.
 *
 * @package WholesaleOrderRules
 *
 * @var array<string, mixed> $view Prepared by SettingsPage::render().
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Wholesale rules', 'palletry-wholesale-order-rules' ); ?></h1>

	<?php if ( $view['saved'] ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Rules saved.', 'palletry-wholesale-order-rules' ); ?></p></div>
	<?php endif; ?>

	<p><?php esc_html_e( 'Customers with a selected role must meet the rule\'s minimums before they can check out, and get its discount off the regular price. When several rules apply, every minimum must be met and the biggest discount wins.', 'palletry-wholesale-order-rules' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $view['action'] ); ?>" />
		<?php wp_nonce_field( $view['action'] ); ?>

		<?php foreach ( $view['rules'] as $wsor_index => $wsor_rule ) : ?>
			<?php $wsor_name = 'wsor_rules[' . (int) $wsor_index . ']'; ?>
			<div class="postbox" style="padding: 0 12px 12px;">
				<h2><?php echo '' === $wsor_rule['id'] ? esc_html__( 'New rule', 'palletry-wholesale-order-rules' ) : esc_html( '' !== ( $wsor_rule['name'] ?? '' ) ? $wsor_rule['name'] : __( 'Rule', 'palletry-wholesale-order-rules' ) ); ?></h2>
				<input type="hidden" name="<?php echo esc_attr( $wsor_name ); ?>[id]" value="<?php echo esc_attr( $wsor_rule['id'] ); ?>" />

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wsor-name-<?php echo (int) $wsor_index; ?>"><?php esc_html_e( 'Name', 'palletry-wholesale-order-rules' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="wsor-name-<?php echo (int) $wsor_index; ?>" name="<?php echo esc_attr( $wsor_name ); ?>[name]" value="<?php echo esc_attr( $wsor_rule['name'] ?? '' ); ?>" />
							<label><input type="checkbox" name="<?php echo esc_attr( $wsor_name ); ?>[enabled]" value="1" <?php checked( ! empty( $wsor_rule['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'palletry-wholesale-order-rules' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wsor-roles-<?php echo (int) $wsor_index; ?>"><?php esc_html_e( 'Customer roles', 'palletry-wholesale-order-rules' ); ?></label></th>
						<td>
							<select id="wsor-roles-<?php echo (int) $wsor_index; ?>" name="<?php echo esc_attr( $wsor_name ); ?>[roles][]" multiple size="4">
								<?php foreach ( $view['roles'] as $wsor_slug => $wsor_label ) : ?>
									<option value="<?php echo esc_attr( $wsor_slug ); ?>" <?php selected( in_array( $wsor_slug, (array) ( $wsor_rule['roles'] ?? array() ), true ) ); ?>><?php echo esc_html( translate_user_role( $wsor_label ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Minimums', 'palletry-wholesale-order-rules' ); ?></th>
						<td>
							<label><?php esc_html_e( 'Quantity', 'palletry-wholesale-order-rules' ); ?> <input type="number" min="0" step="1" class="small-text" name="<?php echo esc_attr( $wsor_name ); ?>[min_quantity]" value="<?php echo esc_attr( (string) ( $wsor_rule['min_quantity'] ?? '' ) ); ?>" /></label>
							&nbsp;
							<label><?php esc_html_e( 'Subtotal', 'palletry-wholesale-order-rules' ); ?> <input type="number" min="0" step="0.01" class="small-text" name="<?php echo esc_attr( $wsor_name ); ?>[min_amount]" value="<?php echo esc_attr( (string) ( $wsor_rule['min_amount'] ?? '' ) ); ?>" /></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wsor-discount-<?php echo (int) $wsor_index; ?>"><?php esc_html_e( 'Wholesale discount', 'palletry-wholesale-order-rules' ); ?></label></th>
						<td>
							<input type="number" min="0" max="100" step="0.01" class="small-text" id="wsor-discount-<?php echo (int) $wsor_index; ?>" name="<?php echo esc_attr( $wsor_name ); ?>[discount]" value="<?php echo esc_attr( (string) ( $wsor_rule['discount'] ?? '' ) ); ?>" />
							<?php esc_html_e( '% off the regular price', 'palletry-wholesale-order-rules' ); ?>
						</td>
					</tr>
					<?php if ( '' !== $wsor_rule['id'] ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Delete', 'palletry-wholesale-order-rules' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $wsor_name ); ?>[delete]" value="1" /> <?php esc_html_e( 'Delete this rule when saving', 'palletry-wholesale-order-rules' ); ?></label></td>
						</tr>
					<?php endif; ?>
				</table>
			</div>
		<?php endforeach; ?>

		<?php submit_button( __( 'Save rules', 'palletry-wholesale-order-rules' ) ); ?>
	</form>

	<?php if ( ! class_exists( \WholesaleOrderRulesPro\Integration\Plugin::class ) ) : ?>
		<p class="description"><?php esc_html_e( 'Need minimums for product categories or single products, "sold in multiples of" pack sizes, or quantity price tiers? The Palletry Wholesale Order Rules Pro add-on adds them.', 'palletry-wholesale-order-rules' ); ?></p>
	<?php endif; ?>

	<details style="margin-top: 2em;">
		<summary><?php esc_html_e( 'Support report', 'palletry-wholesale-order-rules' ); ?></summary>
		<p><?php esc_html_e( 'Having a problem? Copy this text into a new topic in the plugin\'s support forum. It lists your versions, active plugins and rules, and leaves out your site address and customer data. Nothing is sent automatically.', 'palletry-wholesale-order-rules' ); ?></p>
		<textarea readonly rows="12" class="large-text code"><?php echo esc_textarea( \WholesaleOrderRules\Admin\SupportReport::text() ); ?></textarea>
		<p><a href="https://wordpress.org/support/plugin/palletry-wholesale-order-rules/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the support forum', 'palletry-wholesale-order-rules' ); ?></a></p>
	</details>
</div>

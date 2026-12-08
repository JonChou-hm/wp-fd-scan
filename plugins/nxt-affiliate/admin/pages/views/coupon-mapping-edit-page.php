<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Coupon mapping edit page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupon_Mapping_Edit_Page
 */
class NXTAF_Coupon_Mapping_Edit_Page {

	/**
	 * Render the coupon mapping edit page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$context           = isset( $view_data['context'] ) && is_array( $view_data['context'] ) ? $view_data['context'] : array();
		$mapping           = isset( $context['mapping'] ) && is_array( $context['mapping'] ) ? $context['mapping'] : array();
		$coupon            = isset( $context['coupon'] ) && is_array( $context['coupon'] ) ? $context['coupon'] : array();
		$values            = isset( $view_data['values'] ) && is_array( $view_data['values'] ) ? $view_data['values'] : array();
		$errors            = isset( $view_data['errors'] ) && is_array( $view_data['errors'] ) ? $view_data['errors'] : array();
		$affiliate_options = isset( $view_data['affiliate_options'] ) && is_array( $view_data['affiliate_options'] ) ? $view_data['affiliate_options'] : array();
		$mapping_statuses  = isset( $view_data['mapping_statuses'] ) && is_array( $view_data['mapping_statuses'] ) ? $view_data['mapping_statuses'] : array();
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_coupons_page_slug();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Edit Coupon Assignment', 'nxt-affiliate' );
		$updated           = ! empty( $view_data['updated'] );
		$dependency_notice = isset( $view_data['dependency_notice'] ) ? $view_data['dependency_notice'] : '';
		$mapping_id        = isset( $mapping['id'] ) ? absint( $mapping['id'] ) : 0;
		$coupon_id         = isset( $mapping['coupon_id'] ) ? absint( $mapping['coupon_id'] ) : ( isset( $coupon['coupon_id'] ) ? absint( $coupon['coupon_id'] ) : 0 );
		$is_unassigned     = ! empty( $context['is_unassigned'] );
		$coupon_found      = ! empty( $coupon['found'] );
		$back_url          = add_query_arg(
			array(
				'page' => $page_slug,
			),
			admin_url( 'admin.php' )
		);
		$view_url          = add_query_arg(
			array_filter(
				array(
					'page'       => $page_slug,
					'action'     => 'view',
					'mapping_id' => $mapping_id,
					'coupon_id'  => $mapping_id > 0 ? null : $coupon_id,
				)
			),
			admin_url( 'admin.php' )
		);
		$form_action_url   = add_query_arg(
			array_filter(
				array(
					'page'       => $page_slug,
					'action'     => 'edit',
					'mapping_id' => $mapping_id,
					'coupon_id'  => $mapping_id > 0 ? null : $coupon_id,
				)
			),
			admin_url( 'admin.php' )
		);
		$woo_edit_url      = isset( $coupon['edit_url'] ) ? $coupon['edit_url'] : '';
		$general_error     = isset( $errors['form'] ) ? $errors['form'] : '';
		?>
		<div class="wrap nxtaf-coupon-shell">
			<div class="nxtaf-coupon-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php esc_html_e( 'Assign an eligible affiliate to this WooCommerce coupon and keep the mapping ready for future attribution.', 'nxt-affiliate' ); ?>
					</p>
				</div>
				<div class="nxtaf-coupon-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Coupons', 'nxt-affiliate' ); ?></a>
					<a class="button" href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View Mapping', 'nxt-affiliate' ); ?></a>
					<?php if ( '' !== $woo_edit_url ) : ?>
						<a class="button" href="<?php echo esc_url( $woo_edit_url ); ?>"><?php esc_html_e( 'Edit in WooCommerce', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( '' !== $dependency_notice ) : ?>
				<div class="notice notice-warning">
					<p><?php echo esc_html( $dependency_notice ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! $is_unassigned && ! $coupon_found ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'This WooCommerce coupon is no longer available. You can still update internal notes or unassign the affiliate, but coupon reassignment is unavailable until the coupon exists again.', 'nxt-affiliate' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Coupon assignment saved successfully.', 'nxt-affiliate' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $general_error ) : ?>
				<div class="notice notice-error">
					<p><?php echo esc_html( $general_error ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( $form_action_url ); ?>" class="nxtaf-coupon-form">
				<?php wp_nonce_field( 'nxtaf_save_coupon_mapping', 'nxtaf_coupon_nonce' ); ?>
				<input type="hidden" name="mapping_id" value="<?php echo esc_attr( (string) $mapping_id ); ?>" />
				<input type="hidden" name="coupon_id" value="<?php echo esc_attr( (string) $coupon_id ); ?>" />
				<input type="hidden" name="nxtaf_coupon_form_action" value="save" />

				<div class="nxtaf-coupon-sections">
					<section class="nxtaf-coupon-section">
						<h2><?php esc_html_e( 'WooCommerce Coupon Info', 'nxt-affiliate' ); ?></h2>
						<div class="nxtaf-coupon-grid">
							<?php self::render_detail_row( __( 'Coupon Code', 'nxt-affiliate' ), isset( $coupon['coupon_code_display'] ) ? $coupon['coupon_code_display'] : ( isset( $coupon['coupon_code'] ) ? NXTAF_Config::format_coupon_code_for_display( $coupon['coupon_code'] ) : '' ), __( 'Unavailable', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Coupon ID', 'nxt-affiliate' ), $coupon_id > 0 ? (string) $coupon_id : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Discount Type', 'nxt-affiliate' ), isset( $coupon['discount_type_label'] ) ? $coupon['discount_type_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Amount', 'nxt-affiliate' ), isset( $coupon['amount_display'] ) ? $coupon['amount_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Expiry Date', 'nxt-affiliate' ), isset( $coupon['expiry_date_display'] ) ? $coupon['expiry_date_display'] : '', __( 'No expiry', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Usage Limit', 'nxt-affiliate' ), isset( $coupon['usage_limit_display'] ) ? $coupon['usage_limit_display'] : '', __( 'Unlimited', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Usage Count', 'nxt-affiliate' ), isset( $coupon['usage_count_display'] ) ? $coupon['usage_count_display'] : '0', '0' ); ?>
							<?php self::render_detail_row( __( 'Product Restrictions', 'nxt-affiliate' ), isset( $coupon['product_restriction_summary'] ) ? $coupon['product_restriction_summary'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Category Restrictions', 'nxt-affiliate' ), isset( $coupon['category_restriction_summary'] ) ? $coupon['category_restriction_summary'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
							<div class="nxtaf-coupon-detail">
								<strong><?php esc_html_e( 'WooCommerce Coupon', 'nxt-affiliate' ); ?></strong>
								<div>
									<?php if ( '' !== $woo_edit_url ) : ?>
										<a href="<?php echo esc_url( $woo_edit_url ); ?>"><?php esc_html_e( 'Edit in WooCommerce', 'nxt-affiliate' ); ?></a>
									<?php else : ?>
										<?php esc_html_e( 'WooCommerce coupon is unavailable.', 'nxt-affiliate' ); ?>
									<?php endif; ?>
								</div>
							</div>
						</div>
					</section>

					<section class="nxtaf-coupon-section">
						<h2><?php esc_html_e( 'Affiliate Assignment', 'nxt-affiliate' ); ?></h2>
						<div class="nxtaf-coupon-form__grid">
							<label class="nxtaf-coupon-field nxtaf-coupon-field--full">
								<span><?php esc_html_e( 'Affiliate', 'nxt-affiliate' ); ?> *</span>
								<select name="nxtaf_coupon_mapping[affiliate_id]" id="nxtaf-coupon-affiliate-select" required>
									<option value="0"><?php esc_html_e( 'Select an affiliate', 'nxt-affiliate' ); ?></option>
									<?php foreach ( $affiliate_options as $affiliate_option ) : ?>
										<option value="<?php echo esc_attr( (string) $affiliate_option['id'] ); ?>" <?php selected( isset( $values['affiliate_id'] ) ? absint( $values['affiliate_id'] ) : 0, $affiliate_option['id'] ); ?> data-label="<?php echo esc_attr( strtolower( $affiliate_option['label'] ) ); ?>">
											<?php echo esc_html( $affiliate_option['label'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<?php if ( isset( $errors['affiliate_id'] ) ) : ?>
									<small class="nxtaf-field-error"><?php echo esc_html( $errors['affiliate_id'] ); ?></small>
								<?php endif; ?>
							</label>

							<label class="nxtaf-coupon-field">
								<span><?php esc_html_e( 'Mapping Status', 'nxt-affiliate' ); ?> *</span>
								<select name="nxtaf_coupon_mapping[mapping_status]" required>
									<?php foreach ( $mapping_statuses as $status_key => $status_label ) : ?>
										<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $values['mapping_status'] ) ? $values['mapping_status'] : '', $status_key ); ?>>
											<?php echo esc_html( $status_label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<?php if ( isset( $errors['mapping_status'] ) ) : ?>
									<small class="nxtaf-field-error"><?php echo esc_html( $errors['mapping_status'] ); ?></small>
								<?php endif; ?>
							</label>

							<label class="nxtaf-coupon-field nxtaf-coupon-field--full">
								<span><?php esc_html_e( 'Notes', 'nxt-affiliate' ); ?></span>
								<textarea name="nxtaf_coupon_mapping[notes]" rows="5"><?php echo esc_textarea( isset( $values['notes'] ) ? $values['notes'] : '' ); ?></textarea>
							</label>
						</div>
					</section>
				</div>

				<div class="nxtaf-coupon-form__actions">
					<button type="submit" class="button button-primary"><?php echo esc_html( $is_unassigned ? __( 'Assign Coupon', 'nxt-affiliate' ) : __( 'Save Assignment', 'nxt-affiliate' ) ); ?></button>
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Cancel', 'nxt-affiliate' ); ?></a>
					<?php if ( ! $is_unassigned && $mapping_id > 0 ) : ?>
						<button type="button" class="button nxtaf-coupon-unassign" id="nxtaf-coupon-unassign" data-confirm="<?php echo esc_attr__( 'Unassign this coupon from the affiliate? The WooCommerce coupon will remain available, but affiliate attribution will stop for future orders.', 'nxt-affiliate' ); ?>"><?php esc_html_e( 'Unassign Affiliate', 'nxt-affiliate' ); ?></button>
					<?php endif; ?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render a detail row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $fallback Fallback.
	 * @return void
	 */
	protected static function render_detail_row( $label, $value, $fallback = '' ) {
		?>
		<div class="nxtaf-coupon-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div><?php echo esc_html( '' !== $value ? $value : $fallback ); ?></div>
		</div>
		<?php
	}
}

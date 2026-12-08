<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Affiliate view page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_View_Page
 */
class NXTAF_Affiliate_View_Page {

	/**
	 * Render the affiliate view page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$affiliate          = isset( $view_data['affiliate'] ) && is_array( $view_data['affiliate'] ) ? $view_data['affiliate'] : array();
		$page_slug          = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_affiliates_page_slug();
		$page_title         = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'View Affiliate', 'nxt-affiliate' );
		$affiliate_id       = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$affiliate_number   = isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '';
		$source_application = isset( $affiliate['source_application'] ) && is_array( $affiliate['source_application'] )
			? $affiliate['source_application']
			: null;
		$edit_url           = add_query_arg(
			array(
				'page'         => $page_slug,
				'action'       => 'edit',
				'affiliate_id' => $affiliate_id,
			),
			admin_url( 'admin.php' )
		);
		$application_url    = null;
		$is_trashed         = ! empty( $affiliate['is_trashed'] );
		$list_args          = array( 'page' => $page_slug );

		if ( $is_trashed ) {
			$list_args['affiliate_status'] = 'trash';
		}

		$trash_list_url = add_query_arg(
			array(
				'page'             => $page_slug,
				'affiliate_status' => 'trash',
			),
			admin_url( 'admin.php' )
		);
		$back_url       = add_query_arg( $list_args, admin_url( 'admin.php' ) );
		$restore_url    = add_query_arg(
			array(
				'page'         => $page_slug,
				'action'       => 'view',
				'affiliate_id' => $affiliate_id,
			),
			admin_url( 'admin.php' )
		);

		if ( ! empty( $source_application['application_number'] ) ) {
			$application_url = add_query_arg(
				array(
					'page'   => NXTAF_Config::get_applications_page_slug(),
					'search' => $source_application['application_number'],
					'status' => 'all',
				),
				admin_url( 'admin.php' )
			);
		}
		?>
		<div class="wrap nxtaf-affiliate-shell">
			<div id="nxtaf-affiliates-notice" class="notice" hidden>
				<p class="nxtaf-admin-notice__message"></p>
			</div>

			<div class="nxtaf-affiliate-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php
						printf(
							/* translators: %s: affiliate number */
							esc_html__( 'Review the full profile and source details for %s.', 'nxt-affiliate' ),
							esc_html( $affiliate_number )
						);
						?>
					</p>
				</div>
				<div class="nxtaf-affiliate-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Affiliates', 'nxt-affiliate' ); ?></a>
					<?php if ( $is_trashed ) : ?>
						<button type="button" class="button nxtaf-run-affiliate-action" data-action="restore" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" data-redirect-url="<?php echo esc_url( $restore_url ); ?>"><?php esc_html_e( 'Restore', 'nxt-affiliate' ); ?></button>
						<button type="button" class="button button-link-delete nxtaf-run-affiliate-action" data-action="delete_permanently" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" data-redirect-url="<?php echo esc_url( $trash_list_url ); ?>"><?php esc_html_e( 'Delete Permanently', 'nxt-affiliate' ); ?></button>
					<?php else : ?>
						<a class="button button-primary" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit Affiliate', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<div class="nxtaf-affiliate-sections">
				<section class="nxtaf-affiliate-section">
					<h2><?php esc_html_e( 'Summary', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-affiliate-grid">
						<?php self::render_detail_row( __( 'Affiliate Number', 'nxt-affiliate' ), $affiliate_number ); ?>
						<?php self::render_detail_row( __( 'Referral Code', 'nxt-affiliate' ), isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '' ); ?>
						<?php self::render_detail_row( __( 'Joined Date', 'nxt-affiliate' ), self::format_datetime( isset( $affiliate['created_at'] ) ? $affiliate['created_at'] : '' ) ); ?>
						<?php self::render_detail_row( __( 'Approved At', 'nxt-affiliate' ), self::format_datetime( isset( $affiliate['approved_at'] ) ? $affiliate['approved_at'] : '' ), __( 'Not recorded', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Approved By', 'nxt-affiliate' ), isset( $affiliate['approved_by_label'] ) ? $affiliate['approved_by_label'] : '', __( 'System', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Source Type', 'nxt-affiliate' ), isset( $affiliate['source_type_label'] ) ? $affiliate['source_type_label'] : '', __( 'Not recorded', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Linked User', 'nxt-affiliate' ), isset( $affiliate['linked_user_label'] ) ? $affiliate['linked_user_label'] : '', __( 'Not linked', 'nxt-affiliate' ) ); ?>
						<?php if ( $is_trashed ) : ?>
							<?php self::render_detail_row( __( 'Trash State', 'nxt-affiliate' ), __( 'In Trash', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Trashed At', 'nxt-affiliate' ), self::format_datetime( isset( $affiliate['trashed_at'] ) ? $affiliate['trashed_at'] : '' ), __( 'Not recorded', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Trashed By', 'nxt-affiliate' ), isset( $affiliate['trashed_by_label'] ) ? $affiliate['trashed_by_label'] : '', __( 'Not recorded', 'nxt-affiliate' ) ); ?>
							<div class="nxtaf-affiliate-detail">
								<strong><?php esc_html_e( 'Current State', 'nxt-affiliate' ); ?></strong>
								<div>
									<span class="nxtaf-status-badge nxtaf-status-badge--trashed">
										<?php echo esc_html( isset( $affiliate['current_state_label'] ) ? $affiliate['current_state_label'] : __( 'Trashed', 'nxt-affiliate' ) ); ?>
									</span>
								</div>
							</div>
							<?php self::render_detail_row( __( 'Previous Affiliate Status', 'nxt-affiliate' ), isset( $affiliate['previous_affiliate_status_label'] ) ? $affiliate['previous_affiliate_status_label'] : '', __( 'Unknown', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Previous Portal Status', 'nxt-affiliate' ), isset( $affiliate['previous_portal_status_label'] ) ? $affiliate['previous_portal_status_label'] : '', __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php else : ?>
							<?php self::render_detail_row( __( 'Last Updated', 'nxt-affiliate' ), self::format_datetime( isset( $affiliate['updated_at'] ) ? $affiliate['updated_at'] : '' ), __( 'Not recorded', 'nxt-affiliate' ) ); ?>
							<div class="nxtaf-affiliate-detail">
								<strong><?php esc_html_e( 'Affiliate Status', 'nxt-affiliate' ); ?></strong>
								<div>
									<span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( isset( $affiliate['display_affiliate_status'] ) ? $affiliate['display_affiliate_status'] : '' ); ?>">
										<?php echo esc_html( isset( $affiliate['display_affiliate_status_label'] ) ? $affiliate['display_affiliate_status_label'] : '' ); ?>
									</span>
								</div>
							</div>
							<div class="nxtaf-affiliate-detail">
								<strong><?php esc_html_e( 'Portal Status', 'nxt-affiliate' ); ?></strong>
								<div>
									<span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( isset( $affiliate['display_portal_status'] ) ? $affiliate['display_portal_status'] : '' ); ?>">
										<?php echo esc_html( isset( $affiliate['display_portal_status_label'] ) ? $affiliate['display_portal_status_label'] : '' ); ?>
									</span>
								</div>
							</div>
						<?php endif; ?>
					</div>
				</section>

				<section class="nxtaf-affiliate-section">
					<h2><?php esc_html_e( 'Contact', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-affiliate-grid">
						<?php self::render_detail_row( __( 'Full Name', 'nxt-affiliate' ), isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '' ); ?>
						<?php self::render_detail_row( __( 'Email', 'nxt-affiliate' ), isset( $affiliate['email'] ) ? $affiliate['email'] : '' ); ?>
						<?php self::render_detail_row( __( 'Username', 'nxt-affiliate' ), isset( $affiliate['display_username'] ) ? $affiliate['display_username'] : '', __( 'Not assigned', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Gender', 'nxt-affiliate' ), isset( $affiliate['gender'] ) ? $affiliate['gender'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Website / Profile URL', 'nxt-affiliate' ), isset( $affiliate['website_profile_url'] ) ? $affiliate['website_profile_url'] : '', __( 'Not provided', 'nxt-affiliate' ), true ); ?>
						<?php self::render_detail_row( __( 'Phone Number', 'nxt-affiliate' ), isset( $affiliate['phone_number'] ) ? $affiliate['phone_number'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'WhatsApp Number', 'nxt-affiliate' ), isset( $affiliate['whatsapp_number'] ) ? $affiliate['whatsapp_number'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-affiliate-section">
					<h2><?php esc_html_e( 'Address', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-affiliate-grid">
						<?php self::render_detail_row( __( 'Address Line 1', 'nxt-affiliate' ), isset( $affiliate['address_line_1'] ) ? $affiliate['address_line_1'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Address Line 2', 'nxt-affiliate' ), isset( $affiliate['address_line_2'] ) ? $affiliate['address_line_2'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Town / City', 'nxt-affiliate' ), isset( $affiliate['town_city'] ) ? $affiliate['town_city'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'State / County', 'nxt-affiliate' ), isset( $affiliate['state_county'] ) ? $affiliate['state_county'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Country / Region', 'nxt-affiliate' ), isset( $affiliate['country_region'] ) ? $affiliate['country_region'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Postcode / ZIP', 'nxt-affiliate' ), isset( $affiliate['postcode_zip'] ) ? $affiliate['postcode_zip'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-affiliate-section">
					<h2><?php esc_html_e( 'Payment Details', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-affiliate-grid">
						<?php self::render_detail_row( __( 'Preferred Payment Method', 'nxt-affiliate' ), isset( $affiliate['preferred_payment_method_label'] ) ? $affiliate['preferred_payment_method_label'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'PayPal Email', 'nxt-affiliate' ), isset( $affiliate['payout_paypal_email'] ) ? $affiliate['payout_paypal_email'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'UPI ID', 'nxt-affiliate' ), isset( $affiliate['payout_upi_id'] ) ? $affiliate['payout_upi_id'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Account Holder Name', 'nxt-affiliate' ), isset( $affiliate['payout_bank_account_name'] ) ? $affiliate['payout_bank_account_name'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Bank Account Number', 'nxt-affiliate' ), isset( $affiliate['payout_bank_account_number'] ) ? $affiliate['payout_bank_account_number'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Bank Name', 'nxt-affiliate' ), isset( $affiliate['payout_bank_name'] ) ? $affiliate['payout_bank_name'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'IFSC / Routing Code', 'nxt-affiliate' ), isset( $affiliate['payout_bank_ifsc_code'] ) ? $affiliate['payout_bank_ifsc_code'] : '', __( 'Not provided', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-affiliate-section">
					<h2><?php esc_html_e( 'Source Application', 'nxt-affiliate' ); ?></h2>
					<?php if ( $source_application ) : ?>
						<div class="nxtaf-affiliate-grid">
							<div class="nxtaf-affiliate-detail">
								<strong><?php esc_html_e( 'Application Number', 'nxt-affiliate' ); ?></strong>
								<div>
									<?php if ( $application_url ) : ?>
										<a href="<?php echo esc_url( $application_url ); ?>"><?php echo esc_html( $source_application['application_number'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $source_application['application_number'] ); ?>
									<?php endif; ?>
								</div>
							</div>
							<?php self::render_detail_row( __( 'Application Status', 'nxt-affiliate' ), isset( $source_application['status_label'] ) ? $source_application['status_label'] : '', __( 'Not available', 'nxt-affiliate' ) ); ?>
						</div>
					<?php else : ?>
						<p class="nxtaf-muted"><?php esc_html_e( 'No source application is linked to this affiliate yet.', 'nxt-affiliate' ); ?></p>
					<?php endif; ?>
				</section>

				<section class="nxtaf-affiliate-section">
					<h2><?php esc_html_e( 'Notes', 'nxt-affiliate' ); ?></h2>
					<?php if ( ! empty( $affiliate['notes'] ) ) : ?>
						<div class="nxtaf-affiliate-notes">
							<?php echo nl2br( esc_html( $affiliate['notes'] ) ); ?>
						</div>
					<?php else : ?>
						<p class="nxtaf-muted"><?php esc_html_e( 'No internal notes have been added yet.', 'nxt-affiliate' ); ?></p>
					<?php endif; ?>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one detail row.
	 *
	 * @param string $label Row label.
	 * @param string $value Row value.
	 * @param string $fallback Fallback text.
	 * @param bool   $is_url Whether the value is a URL.
	 * @return void
	 */
	protected static function render_detail_row( $label, $value, $fallback = '', $is_url = false ) {
		$display_value = '' !== $value ? $value : $fallback;
		?>
		<div class="nxtaf-affiliate-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div>
				<?php if ( $is_url && '' !== $value ) : ?>
					<a href="<?php echo esc_url( $value ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $value ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $display_value ); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Format a stored UTC datetime.
	 *
	 * @param string $datetime UTC datetime.
	 * @return string
	 */
	protected static function format_datetime( $datetime ) {
		if ( '' === $datetime ) {
			return '';
		}

		return NXTAF_Datetime_Helper::format_utc_datetime_for_site( $datetime );
	}
}

<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Affiliate portal markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Portal_Page
 */
class NXTAF_Portal_Page {

	/**
	 * Render the affiliate portal.
	 *
	 * @param array $view_data Portal view data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$active_tab   = isset( $view_data['active_tab'] ) ? (string) $view_data['active_tab'] : 'overview';
		$tabs         = isset( $view_data['tabs'] ) && is_array( $view_data['tabs'] ) ? $view_data['tabs'] : array();
		$access_state = isset( $view_data['access_state'] ) ? (string) $view_data['access_state'] : 'unavailable';
		$affiliate    = isset( $view_data['affiliate'] ) && is_array( $view_data['affiliate'] ) ? $view_data['affiliate'] : array();
		$tab_data     = isset( $view_data['tab_data'] ) && is_array( $view_data['tab_data'] ) ? $view_data['tab_data'] : array();
		$request      = isset( $view_data['request'] ) && is_array( $view_data['request'] ) ? $view_data['request'] : array();
		$notice       = isset( $view_data['notice'] ) && is_array( $view_data['notice'] ) ? $view_data['notice'] : array();
		$base_url     = self::get_base_url();
		?>
		<div
			class="nxtaf-portal-wrap"
			data-nxtaf-filter-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-nxtaf-filter-action="nxtaf_portal_filter_tab"
			data-nxtaf-filter-nonce="<?php echo esc_attr( wp_create_nonce( 'nxtaf_portal_filter_tab' ) ); ?>"
		>
			<?php if ( 'granted' !== $access_state ) : ?>
				<?php self::render_access_state( $view_data ); ?>
			<?php else : ?>
				<div class="nxtaf-portal-shell">
					<?php self::render_notice( $notice ); ?>
					<header class="nxtaf-portal-header">
						<div class="nxtaf-portal-header__intro">
							<p class="nxtaf-portal-eyebrow"><?php esc_html_e( 'Affiliate Portal', 'nxt-affiliate' ); ?></p>
							<h2><?php echo esc_html( isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : __( 'Affiliate', 'nxt-affiliate' ) ); ?></h2>
							<p><?php echo esc_html( isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '' ); ?></p>
						</div>
						<div class="nxtaf-portal-header__meta">
							<?php self::render_status_chip( isset( $affiliate['affiliate_status'] ) ? $affiliate['affiliate_status'] : '', isset( $affiliate['affiliate_status_label'] ) ? $affiliate['affiliate_status_label'] : '' ); ?>
							<?php self::render_status_chip( isset( $affiliate['portal_status'] ) ? $affiliate['portal_status'] : '', isset( $affiliate['portal_status_label'] ) ? $affiliate['portal_status_label'] : '' ); ?>
						</div>
					</header>

					<nav class="nxtaf-portal-tabs" aria-label="<?php esc_attr_e( 'Affiliate dashboard tabs', 'nxt-affiliate' ); ?>">
						<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
							<a class="nxtaf-portal-tab <?php echo esc_attr( $active_tab === $tab_key ? 'is-active' : '' ); ?>" href="<?php echo esc_url( self::get_tab_url( $tab_key, $request, $base_url ) ); ?>">
								<?php echo esc_html( $tab_label ); ?>
							</a>
						<?php endforeach; ?>
					</nav>

					<div class="nxtaf-portal-content">
						<?php self::render_active_tab_content( $view_data, $base_url ); ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php self::render_filter_inline_script(); ?>
		<?php
	}

	/**
	 * Render a notice block.
	 *
	 * @param array $notice Notice data.
	 * @return void
	 */
	protected static function render_notice( $notice ) {
		$message = isset( $notice['message'] ) ? (string) $notice['message'] : '';

		if ( '' === $message ) {
			return;
		}
		?>
		<div class="nxtaf-portal-notice <?php echo esc_attr( ! empty( $notice['success'] ) ? 'is-success' : 'is-error' ); ?>">
			<?php echo esc_html( $message ); ?>
		</div>
		<?php
	}

	/**
	 * Render a restricted-access card.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	protected static function render_access_state( $view_data ) {
		$notice = isset( $view_data['notice'] ) && is_array( $view_data['notice'] ) ? $view_data['notice'] : array();
		?>
		<div class="nxtaf-portal-access">
			<?php self::render_notice( $notice ); ?>
			<h2><?php echo esc_html( isset( $view_data['access_title'] ) ? $view_data['access_title'] : __( 'Portal Unavailable', 'nxt-affiliate' ) ); ?></h2>
			<p><?php echo esc_html( isset( $view_data['access_message'] ) ? $view_data['access_message'] : '' ); ?></p>
			<?php if ( ! empty( $view_data['action_label'] ) && ! empty( $view_data['action_url'] ) ) : ?>
				<p class="nxtaf-portal-access__actions">
					<a class="nxtaf-portal-button" href="<?php echo esc_url( $view_data['action_url'] ); ?>">
						<?php echo esc_html( $view_data['action_label'] ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a status chip.
	 *
	 * @param string $status Status key.
	 * @param string $label Status label.
	 * @return void
	 */
	protected static function render_status_chip( $status, $label ) {
		if ( '' === $label ) {
			return;
		}
		?>
		<span class="nxtaf-portal-chip nxtaf-portal-chip--<?php echo esc_attr( sanitize_html_class( $status ) ); ?>">
			<?php echo esc_html( $label ); ?>
		</span>
		<?php
	}

	/**
	 * Render a compact card grid.
	 *
	 * @param array $cards Card rows.
	 * @return void
	 */
	protected static function render_cards( $cards ) {
		if ( empty( $cards ) ) {
			return;
		}
		?>
		<div class="nxtaf-portal-cards">
			<?php foreach ( $cards as $card ) : ?>
				<?php $tone = isset( $card['tone'] ) ? sanitize_html_class( (string) $card['tone'] ) : 'default'; ?>
				<div class="nxtaf-portal-card nxtaf-portal-card--<?php echo esc_attr( $tone ); ?>">
					<p class="nxtaf-portal-card__title"><?php echo esc_html( isset( $card['title'] ) ? $card['title'] : '' ); ?></p>
					<p class="nxtaf-portal-card__value"><?php echo esc_html( isset( $card['value'] ) ? $card['value'] : '' ); ?></p>
					<?php if ( ! empty( $card['meta'] ) ) : ?>
						<p class="nxtaf-portal-card__meta"><?php echo esc_html( $card['meta'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render the tab filter form.
	 *
	 * @param array  $request Current request values.
	 * @param array  $tab_data Current tab data.
	 * @param string $base_url Base URL.
	 * @return void
	 */
	protected static function render_filter_form( $request, $tab_data, $base_url ) {
		$status_options   = isset( $tab_data['status_options'] ) && is_array( $tab_data['status_options'] ) ? $tab_data['status_options'] : array();
		$status_field     = isset( $tab_data['status_field_name'] ) ? (string) $tab_data['status_field_name'] : '';
		$current_status   = isset( $tab_data['current_status'] ) ? (string) $tab_data['current_status'] : 'all';
		$currency_options = isset( $tab_data['currency_options'] ) && is_array( $tab_data['currency_options'] ) ? $tab_data['currency_options'] : array();
		$current_currency = isset( $tab_data['current_currency'] ) ? (string) $tab_data['current_currency'] : '';

		if ( empty( $status_options ) && empty( $currency_options ) ) {
			return;
		}
		?>
		<form class="nxtaf-portal-filter" method="get" action="<?php echo esc_url( $base_url ); ?>" data-nxtaf-free-portal-filter="1" onsubmit="return window.NXTAFFreePortalFilterSubmit ? window.NXTAFFreePortalFilterSubmit(this) : false;">
			<input type="hidden" name="nxtaf_tab" value="<?php echo esc_attr( isset( $request['nxtaf_tab'] ) ? $request['nxtaf_tab'] : ( isset( $request['tab'] ) ? $request['tab'] : 'overview' ) ); ?>" />
			<?php if ( ! empty( $status_options ) && '' !== $status_field ) : ?>
				<div class="nxtaf-portal-filter__group">
					<label for="<?php echo esc_attr( $status_field ); ?>"><?php esc_html_e( 'Status', 'nxt-affiliate' ); ?></label>
					<select id="<?php echo esc_attr( $status_field ); ?>" name="<?php echo esc_attr( $status_field ); ?>">
						<?php foreach ( $status_options as $option_key => $option_label ) : ?>
							<option value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $current_status, $option_key ); ?>>
								<?php echo esc_html( $option_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>
			<?php if ( ! empty( $currency_options ) ) : ?>
				<div class="nxtaf-portal-filter__group">
					<label for="nxtaf-currency"><?php esc_html_e( 'Currency', 'nxt-affiliate' ); ?></label>
					<select id="nxtaf-currency" name="nxtaf_currency">
						<?php foreach ( $currency_options as $currency_key => $currency_label ) : ?>
							<option value="<?php echo esc_attr( $currency_key ); ?>" <?php selected( $current_currency, $currency_key ); ?>>
								<?php echo esc_html( $currency_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>
			<div class="nxtaf-portal-filter__actions">
				<button type="button" class="nxtaf-portal-button nxtaf-portal-button--secondary" data-nxtaf-free-portal-apply="1" onclick="return window.NXTAFFreePortalFilterApply ? window.NXTAFFreePortalFilterApply(this) : false;"><?php esc_html_e( 'Apply', 'nxt-affiliate' ); ?></button>
			</div>
		</form>
		<?php
	}

	/**
	 * Render inline free-portal filter logic.
	 *
	 * @return void
	 */
	protected static function render_filter_inline_script() {
		static $printed = false;

		if ( $printed ) {
			return;
		}

		$printed = true;
		?>
		<script>
			(function () {
				'use strict';

				if (window.NXTAFFreePortalInlineControl) {
					return;
				}

				window.NXTAFFreePortalInlineControl = true;

				function buildPortalFilterUrl(form) {
					var url;
					var fields;
					var removeKeys;

					try {
						url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
					} catch (error) {
						return '';
					}

					removeKeys = [
						'nxtaf_tab',
						'nxtaf_page',
						'nxtaf_currency',
						'nxtaf_commission_status',
						'nxtaf_payment_status',
						'nxtaf_coupon_status'
					];

					removeKeys.forEach(function (key) {
						url.searchParams.delete(key);
					});

					fields = new FormData(form);
					fields.forEach(function (value, key) {
						var stringValue = null == value ? '' : String(value);
						url.searchParams.delete(key);

						if ('' !== stringValue) {
							url.searchParams.set(key, stringValue);
						}
					});

					return url.toString();
				}

				function getErrorMessage(payload) {
					if (payload && payload.data && payload.data.message) {
						return String(payload.data.message);
					}

					return 'The request could not be completed right now.';
				}

				function applyFilter(form, button) {
					var wrap;
					var nextUrl;
					var originalLabel;

					if (!form || form.closest('.nxtaf-pro-portal-wrap')) {
						return false;
					}

					wrap = form.closest('.nxtaf-portal-wrap');

					if (!wrap) {
						return false;
					}

					nextUrl = buildPortalFilterUrl(form);

					if (!nextUrl) {
						return false;
					}

					if ('1' === form.getAttribute('data-nxtaf-submitting')) {
						return false;
					}

					form.setAttribute('data-nxtaf-submitting', '1');

					if (button) {
						originalLabel = button.textContent;
						button.disabled = true;
						button.textContent = 'Loading...';
					}

					fetch(nextUrl, {
						method: 'GET',
						credentials: 'same-origin'
					})
						.then(function (response) {
							if (!response.ok) {
								throw new Error('The request could not be completed right now.');
							}

							return response.text();
						})
						.then(function (html) {
							var content;
							var parser;
							var doc;
							var nextContent;

							parser = new window.DOMParser();
							doc = parser.parseFromString(html, 'text/html');
							nextContent = doc.querySelector('.nxtaf-portal-wrap .nxtaf-portal-content') || doc.querySelector('.nxtaf-portal-content');

							content = wrap.querySelector('.nxtaf-portal-content');

							if (!content || !nextContent) {
								throw new Error('The request could not be completed right now.');
							}

							content.innerHTML = nextContent.innerHTML;

							if (window.history && 'function' === typeof window.history.replaceState) {
								window.history.replaceState({}, document.title, nextUrl);
							}
						})
						.catch(function (error) {
							if ('function' === typeof window.alert) {
								window.alert(error && error.message ? error.message : 'The request could not be completed right now.');
							}
						})
						.then(function () {
							form.setAttribute('data-nxtaf-submitting', '0');

							if (button) {
								button.disabled = false;
								button.textContent = originalLabel || 'Apply';
							}
						});

					return false;
				}

				window.NXTAFFreePortalFilterApply = function (button) {
					var form = button && button.form ? button.form : (button && 'function' === typeof button.closest ? button.closest('form') : null);
					return applyFilter(form, button);
				};

				window.NXTAFFreePortalFilterSubmit = function (form) {
					var button = form ? form.querySelector('[data-nxtaf-free-portal-apply="1"]') : null;
					return applyFilter(form, button);
				};
			}());
		</script>
		<?php
	}

	/**
	 * Render the active tab body.
	 *
	 * @param array  $view_data Portal view data.
	 * @param string $base_url Optional base URL.
	 * @return void
	 */
	public static function render_active_tab_content( $view_data, $base_url = '' ) {
		$active_tab = isset( $view_data['active_tab'] ) ? (string) $view_data['active_tab'] : 'overview';
		$tab_data   = isset( $view_data['tab_data'] ) && is_array( $view_data['tab_data'] ) ? $view_data['tab_data'] : array();
		$request    = isset( $view_data['request'] ) && is_array( $view_data['request'] ) ? $view_data['request'] : array();
		$base_url   = '' !== $base_url ? $base_url : self::get_base_url();
		$custom_tab_markup = apply_filters( 'nxtaf_portal_render_tab', '', $active_tab, $tab_data, $view_data, $base_url );

		if ( is_string( $custom_tab_markup ) && '' !== trim( $custom_tab_markup ) ) {
			echo $custom_tab_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Add-on portal render callbacks must escape their own markup.
			return;
		}

		switch ( $active_tab ) {
			case 'commissions':
				self::render_filter_form( $request, $tab_data, $base_url );
				self::render_cards( isset( $tab_data['cards'] ) ? $tab_data['cards'] : array() );
				self::render_table(
					array(
						'date'               => __( 'Date', 'nxt-affiliate' ),
						'commission_number'  => __( 'Commission ID', 'nxt-affiliate' ),
						'coupon_code'        => __( 'Coupon', 'nxt-affiliate' ),
						'original_amount'    => __( 'Original', 'nxt-affiliate' ),
						'current_amount'     => __( 'Current', 'nxt-affiliate' ),
						'invalidated_amount' => __( 'Invalidated', 'nxt-affiliate' ),
						'status'             => __( 'Status', 'nxt-affiliate' ),
					),
					isset( $tab_data['rows'] ) ? $tab_data['rows'] : array(),
					__( 'No commission records found for the selected filter.', 'nxt-affiliate' )
				);
				self::render_pagination( isset( $tab_data['pagination'] ) ? $tab_data['pagination'] : array(), $active_tab, $request, $base_url );
				break;

			case 'payments':
				self::render_filter_form( $request, $tab_data, $base_url );
				self::render_cards( isset( $tab_data['cards'] ) ? $tab_data['cards'] : array() );
				self::render_table(
					array(
						'payment_number'    => __( 'Payment ID', 'nxt-affiliate' ),
						'date'              => __( 'Date', 'nxt-affiliate' ),
						'gross_amount'      => __( 'Gross', 'nxt-affiliate' ),
						'adjustment_amount' => __( 'Adjustment', 'nxt-affiliate' ),
						'net_amount'        => __( 'Net', 'nxt-affiliate' ),
						'payment_method'    => __( 'Method', 'nxt-affiliate' ),
						'reference'         => __( 'Reference', 'nxt-affiliate' ),
						'status'            => __( 'Status', 'nxt-affiliate' ),
					),
					isset( $tab_data['rows'] ) ? $tab_data['rows'] : array(),
					__( 'No payout records found for the selected filter.', 'nxt-affiliate' )
				);
				self::render_pagination( isset( $tab_data['pagination'] ) ? $tab_data['pagination'] : array(), $active_tab, $request, $base_url );
				break;

			case 'coupons':
				self::render_filter_form( $request, $tab_data, $base_url );
				self::render_cards( isset( $tab_data['cards'] ) ? $tab_data['cards'] : array() );
				if ( ! empty( $tab_data['notice'] ) ) :
					?>
					<div class="nxtaf-portal-inline-notice"><?php echo esc_html( $tab_data['notice'] ); ?></div>
					<?php
				endif;
				self::render_table(
					array(
						'coupon_code'        => __( 'Coupon Code', 'nxt-affiliate' ),
						'status'             => __( 'Status', 'nxt-affiliate' ),
						'discount'           => __( 'Buyer Discount', 'nxt-affiliate' ),
						'discount_type'      => __( 'Discount Type', 'nxt-affiliate' ),
						'tracked_count'      => __( 'Tracked Wins', 'nxt-affiliate' ),
						'current_commission' => __( 'Current Commission', 'nxt-affiliate' ),
						'paid_amount'        => __( 'Paid Amount', 'nxt-affiliate' ),
						'last_activity'      => __( 'Last Activity', 'nxt-affiliate' ),
					),
					isset( $tab_data['rows'] ) ? $tab_data['rows'] : array(),
					__( 'No coupon assignments found for the selected filter.', 'nxt-affiliate' )
				);
				self::render_pagination( isset( $tab_data['pagination'] ) ? $tab_data['pagination'] : array(), $active_tab, $request, $base_url );
				break;

			case 'profile':
				self::render_profile( $tab_data, $base_url, $request );
				break;

			case 'overview':
			default:
				self::render_filter_form( $request, $tab_data, $base_url );
				self::render_cards( isset( $tab_data['cards'] ) ? $tab_data['cards'] : array() );
				break;
		}
	}

	/**
	 * Render a responsive data table.
	 *
	 * @param array  $columns Column labels keyed by row field.
	 * @param array  $rows Row data.
	 * @param string $empty_message Empty-state message.
	 * @return void
	 */
	protected static function render_table( $columns, $rows, $empty_message ) {
		?>
		<div class="nxtaf-portal-table-wrap">
			<table class="nxtaf-portal-table">
				<thead>
					<tr>
						<?php foreach ( $columns as $column_label ) : ?>
							<th scope="col"><?php echo esc_html( $column_label ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="<?php echo esc_attr( count( $columns ) ); ?>" class="nxtaf-portal-empty">
								<?php echo esc_html( $empty_message ); ?>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<?php foreach ( $columns as $column_key => $column_label ) : ?>
									<?php $cell_tone = isset( $row[ $column_key . '_tone' ] ) ? sanitize_html_class( (string) $row[ $column_key . '_tone' ] ) : ''; ?>
									<td class="<?php echo esc_attr( '' !== $cell_tone ? 'nxtaf-portal-cell nxtaf-portal-cell--' . $cell_tone : '' ); ?>" data-label="<?php echo esc_attr( $column_label ); ?>">
										<?php echo esc_html( isset( $row[ $column_key ] ) ? $row[ $column_key ] : '' ); ?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render pagination for a tab table.
	 *
	 * @param array  $pagination Pagination data.
	 * @param string $active_tab Active tab.
	 * @param array  $request Current request.
	 * @param string $base_url Base URL.
	 * @return void
	 */
	protected static function render_pagination( $pagination, $active_tab, $request, $base_url ) {
		$paged = isset( $pagination['paged'] ) ? absint( $pagination['paged'] ) : 1;
		$pages = isset( $pagination['pages'] ) ? absint( $pagination['pages'] ) : 0;

		if ( $pages < 2 ) {
			return;
		}
		?>
		<div class="nxtaf-portal-pagination">
			<?php if ( $paged > 1 ) : ?>
				<a href="<?php echo esc_url( self::get_pagination_url( $active_tab, $request, $base_url, $paged - 1 ) ); ?>">
					<?php esc_html_e( 'Previous', 'nxt-affiliate' ); ?>
				</a>
			<?php endif; ?>
			<span><?php echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'nxt-affiliate' ), number_format_i18n( $paged ), number_format_i18n( $pages ) ) ); ?></span>
			<?php if ( $paged < $pages ) : ?>
				<a href="<?php echo esc_url( self::get_pagination_url( $active_tab, $request, $base_url, $paged + 1 ) ); ?>">
					<?php esc_html_e( 'Next', 'nxt-affiliate' ); ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Build one pagination URL.
	 *
	 * @param string $active_tab Active tab.
	 * @param array  $request Current request.
	 * @param string $base_url Base URL.
	 * @param int    $paged Page number.
	 * @return string
	 */
	protected static function get_pagination_url( $active_tab, $request, $base_url, $paged ) {
		$args = array(
			'nxtaf_tab'  => $active_tab,
			'nxtaf_page' => max( 1, absint( $paged ) ),
		);

		if ( ! empty( $request['currency'] ) ) {
			$args['nxtaf_currency'] = $request['currency'];
		}

		if ( 'commissions' === $active_tab && ! empty( $request['commission_status'] ) ) {
			$args['nxtaf_commission_status'] = $request['commission_status'];
		}

		if ( 'payments' === $active_tab && ! empty( $request['payment_status'] ) ) {
			$args['nxtaf_payment_status'] = $request['payment_status'];
		}

		if ( 'coupons' === $active_tab && ! empty( $request['coupon_status'] ) ) {
			$args['nxtaf_coupon_status'] = $request['coupon_status'];
		}

		return add_query_arg( $args, $base_url );
	}

	/**
	 * Build one tab URL while preserving shared filters.
	 *
	 * @param string $tab_key Tab key.
	 * @param array  $request Current request values.
	 * @param string $base_url Base URL.
	 * @return string
	 */
	protected static function get_tab_url( $tab_key, $request, $base_url ) {
		$args = array(
			'nxtaf_tab' => $tab_key,
		);

		if ( ! empty( $request['currency'] ) ) {
			$args['nxtaf_currency'] = $request['currency'];
		}

		return add_query_arg( $args, $base_url );
	}

	/**
	 * Render the Profile tab.
	 *
	 * @param array  $tab_data Profile tab data.
	 * @param string $base_url Base URL.
	 * @param array  $request Current request values.
	 * @return void
	 */
	protected static function render_profile( $tab_data, $base_url, $request ) {
		$identity_rows = isset( $tab_data['identity_rows'] ) && is_array( $tab_data['identity_rows'] ) ? $tab_data['identity_rows'] : array();
		$methods       = isset( $tab_data['payment_methods'] ) && is_array( $tab_data['payment_methods'] ) ? $tab_data['payment_methods'] : array();
		$values        = isset( $tab_data['payment_preference_values'] ) && is_array( $tab_data['payment_preference_values'] ) ? $tab_data['payment_preference_values'] : array();
		$errors        = isset( $tab_data['form_errors'] ) && is_array( $tab_data['form_errors'] ) ? $tab_data['form_errors'] : array();
		$form_args     = array( 'nxtaf_tab' => 'profile' );

		if ( ! empty( $request['currency'] ) ) {
			$form_args['nxtaf_currency'] = $request['currency'];
		}
		?>
		<div class="nxtaf-portal-profile">
			<section class="nxtaf-portal-panel">
				<div class="nxtaf-portal-panel__header">
					<h3><?php esc_html_e( 'Profile', 'nxt-affiliate' ); ?></h3>
				</div>
				<div class="nxtaf-portal-profile-grid">
					<?php foreach ( $identity_rows as $row ) : ?>
						<div class="nxtaf-portal-profile-row">
							<span class="nxtaf-portal-profile-row__label"><?php echo esc_html( isset( $row['label'] ) ? $row['label'] : '' ); ?></span>
							<span class="nxtaf-portal-profile-row__value"><?php echo esc_html( isset( $row['value'] ) ? $row['value'] : '' ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
			<section class="nxtaf-portal-panel">
				<div class="nxtaf-portal-panel__header">
					<h3><?php esc_html_e( 'Payment Preferences', 'nxt-affiliate' ); ?></h3>
				</div>
				<form class="nxtaf-portal-form" method="post" action="<?php echo esc_url( add_query_arg( $form_args, $base_url ) ); ?>">
					<input type="hidden" name="nxtaf_portal_action" value="save_payment_preferences" />
					<input type="hidden" name="nxtaf_tab" value="profile" />
					<?php wp_nonce_field( 'nxtaf_save_payment_preferences', 'nxtaf_portal_nonce' ); ?>

					<div class="nxtaf-portal-field <?php echo esc_attr( self::has_error( 'preferred_payment_method', $errors ) ? 'has-error' : '' ); ?>">
						<label for="nxtaf-preferred-payment-method"><?php esc_html_e( 'Preferred Payment Method', 'nxt-affiliate' ); ?></label>
						<select id="nxtaf-preferred-payment-method" name="preferred_payment_method" class="nxtaf-portal-payment-method">
							<?php foreach ( $methods as $method_key => $method_label ) : ?>
								<option value="<?php echo esc_attr( $method_key ); ?>" <?php selected( isset( $values['preferred_payment_method'] ) ? $values['preferred_payment_method'] : '', $method_key ); ?>>
									<?php echo esc_html( $method_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php self::render_field_error( 'preferred_payment_method', $errors ); ?>
					</div>

					<div class="nxtaf-portal-payment-fields" data-method="paypal">
						<?php self::render_text_field( 'payout_paypal_email', __( 'PayPal Email', 'nxt-affiliate' ), $values, $errors, 'email' ); ?>
					</div>

					<div class="nxtaf-portal-payment-fields" data-method="upi">
						<?php self::render_text_field( 'payout_upi_id', __( 'UPI ID', 'nxt-affiliate' ), $values, $errors ); ?>
					</div>

					<div class="nxtaf-portal-payment-fields nxtaf-portal-payment-fields--bank" data-method="bank_transfer">
						<?php self::render_text_field( 'payout_bank_account_name', __( 'Account Holder Name', 'nxt-affiliate' ), $values, $errors ); ?>
						<?php self::render_text_field( 'payout_bank_account_number', __( 'Bank Account Number', 'nxt-affiliate' ), $values, $errors ); ?>
						<?php self::render_text_field( 'payout_bank_name', __( 'Bank Name', 'nxt-affiliate' ), $values, $errors ); ?>
						<?php self::render_text_field( 'payout_bank_ifsc_code', __( 'IFSC / Routing Code', 'nxt-affiliate' ), $values, $errors ); ?>
					</div>

					<div class="nxtaf-portal-form__actions">
						<button type="submit" class="nxtaf-portal-button"><?php esc_html_e( 'Save Preferences', 'nxt-affiliate' ); ?></button>
					</div>
				</form>
			</section>
		</div>
		<?php
	}

	/**
	 * Render one profile text field.
	 *
	 * @param string $name Field name.
	 * @param string $label Field label.
	 * @param array  $values Current values.
	 * @param array  $errors Error list.
	 * @param string $type Input type.
	 * @return void
	 */
	protected static function render_text_field( $name, $label, $values, $errors, $type = 'text' ) {
		?>
		<div class="nxtaf-portal-field <?php echo esc_attr( self::has_error( $name, $errors ) ? 'has-error' : '' ); ?>">
			<label for="<?php echo esc_attr( 'nxtaf-' . $name ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( 'nxtaf-' . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( isset( $values[ $name ] ) ? $values[ $name ] : '' ); ?>" />
			<?php self::render_field_error( $name, $errors ); ?>
		</div>
		<?php
	}

	/**
	 * Render one inline field error.
	 *
	 * @param string $field_name Field name.
	 * @param array  $errors Error list.
	 * @return void
	 */
	protected static function render_field_error( $field_name, $errors ) {
		if ( empty( $errors[ $field_name ] ) ) {
			return;
		}
		?>
		<p class="nxtaf-portal-field__error"><?php echo esc_html( $errors[ $field_name ] ); ?></p>
		<?php
	}

	/**
	 * Determine whether a field has an error.
	 *
	 * @param string $field_name Field name.
	 * @param array  $errors Error list.
	 * @return bool
	 */
	protected static function has_error( $field_name, $errors ) {
		return ! empty( $errors[ $field_name ] );
	}

	/**
	 * Get the portal base URL without internal query args.
	 *
	 * @return string
	 */
	protected static function get_base_url() {
		return remove_query_arg(
			array(
				'nxtaf_tab',
				'nxtaf_page',
				'nxtaf_currency',
				'nxtaf_commission_status',
				'nxtaf_payment_status',
				'nxtaf_coupon_status',
			)
		);
	}
}

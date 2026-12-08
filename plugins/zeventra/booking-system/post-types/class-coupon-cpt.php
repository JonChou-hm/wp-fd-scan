<?php
/**
 * Coupon CPT
 *
 * @package Zeventra_Event_Builder
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_Coupon_CPT' ) ) {

	class Zeventra_EB_Coupon_CPT {

		/**
		 * Constructor.
		 */
		public function __construct() {

			add_action(
				'init',
				array(
					$this,
					'register_post_type',
				)
			);

			add_action(
				'add_meta_boxes',
				array(
					$this,
					'register_meta_boxes',
				)
			);

			add_action(
				'save_post_zozo_coupon',
				array(
					$this,
					'save_coupon_meta',
				)
			);

			add_filter(
				'manage_zozo_coupon_posts_columns',
				array(
					$this,
					'coupon_columns',
				)
			);

			add_action(
				'manage_zozo_coupon_posts_custom_column',
				array(
					$this,
					'coupon_column_content',
				),
				10,
				2
			);
		}

		/**
		 * Register CPT.
		 */
		public function register_post_type() {

			register_post_type(
				'zozo_coupon',
				array(
					'labels' => array(
						'name'          => esc_html__(
							'Coupons',
							'zeventra'
						),
						'singular_name' => esc_html__(
							'Coupon',
							'zeventra'
						),
						'add_new_item'  => esc_html__(
							'Add New Coupon',
							'zeventra'
						),
						'edit_item'     => esc_html__(
							'Edit Coupon',
							'zeventra'
						),
					),

					'public'          => false,
					'show_ui'         => true,
					'show_in_menu'    => 'edit.php?post_type=zozo_booking',

					'capability_type' => 'zozo_booking',
					'map_meta_cap'    => true,

					'supports' => array(
						'title',
					),

					'menu_icon' => 'dashicons-tickets-alt',
				)
			);
		}

		/**
		 * Register Meta Box.
		 */
		public function register_meta_boxes() {

			add_meta_box(
				'zozo_coupon_details',
				esc_html__(
					'Coupon Details',
					'zeventra'
				),
				array(
					$this,
					'render_meta_box',
				),
				'zozo_coupon',
				'normal',
				'default'
			);
		}

		/**
		 * Meta Box UI.
		 */
		public function render_meta_box(
			$post
		) {

			wp_nonce_field(
				'zozo_coupon_save',
				'zozo_coupon_nonce'
			);

			$code = get_post_meta(
				$post->ID,
				'_coupon_code',
				true
			);

			$type = get_post_meta(
				$post->ID,
				'_coupon_type',
				true
			);

			$amount = get_post_meta(
				$post->ID,
				'_coupon_amount',
				true
			);

			$coupon_currency = get_post_meta(
				$post->ID,
				'_coupon_currency',
				true
			);

			if ( empty( $coupon_currency ) ) {
				$coupon_currency = 'USD';
			}

			$currencies = array(
				'USD' => 'USD ($)',
				'EUR' => 'EUR (€)',
				'GBP' => 'GBP (£)',
				'INR' => 'INR (₹)',
				'AUD' => 'AUD (A$)',
				'CAD' => 'CAD (C$)',
			);

			$usage_limit = get_post_meta(
				$post->ID,
				'_coupon_usage_limit',
				true
			);

			$used_count = get_post_meta(
				$post->ID,
				'_coupon_used_count',
				true
			);

			$expiry = get_post_meta(
				$post->ID,
				'_coupon_expiry_date',
				true
			);

			$min_amount = get_post_meta(
				$post->ID,
				'_coupon_min_amount',
				true
			);

			$max_discount = get_post_meta(
				$post->ID,
				'_coupon_max_discount',
				true
			);

			$status = get_post_meta(
				$post->ID,
				'_coupon_status',
				true
			);

			$event_ids = get_post_meta(
				$post->ID,
				'_coupon_event_ids',
				true
			);

			?>

			<table class="form-table">

				<tr>
					<th>Coupon Code</th>
					<td>
						<input
							type="text"
							name="coupon_code"
							value="<?php echo esc_attr( $code ); ?>"
							class="regular-text"
						/>
					</td>
				</tr>

				<tr>
					<th>Discount Type</th>
					<td>
						<select name="coupon_type">
							<option value="fixed"
								<?php selected( $type, 'fixed' ); ?>>
								Fixed
							</option>

							<option value="percentage"
								<?php selected( $type, 'percentage' ); ?>>
								Percentage
							</option>
						</select>
					</td>
				</tr>

				<tr>
					<th>Discount Amount</th>
					<td>
						<input
							type="number"
							step="0.01"
							name="coupon_amount"
							value="<?php echo esc_attr( $amount ); ?>"
						/>
					</td>
				</tr>

				<tr>

					<th>
						<?php esc_html_e(
							'Currency',
							'zeventra'
						); ?>
					</th>

					<td>

						<select name="coupon_currency">

							<?php foreach ( $currencies as $code => $label ) : ?>

								<option
									value="<?php echo esc_attr( $code ); ?>"
									<?php selected(
										$coupon_currency,
										$code
									); ?>
								>

									<?php
									echo esc_html( $label );
									?>

								</option>

							<?php endforeach; ?>

						</select>

						<p class="description">

							<?php esc_html_e(
								'Used only for Fixed Amount coupons.',
								'zeventra'
							); ?>

						</p>

					</td>

				</tr>

				<tr>
					<th>Usage Limit</th>
					<td>
						<input
							type="number"
							name="coupon_usage_limit"
							value="<?php echo esc_attr( $usage_limit ); ?>"
						/>
					</td>
				</tr>

				<tr>
					<th>Used Count</th>
					<td>
						<input
							type="number"
							readonly
							value="<?php echo esc_attr( $used_count ); ?>"
						/>
					</td>
				</tr>

				<tr>
					<th>Expiry Date</th>
					<td>
						<input
							type="date"
							name="coupon_expiry_date"
							value="<?php echo esc_attr( $expiry ); ?>"
						/>
					</td>
				</tr>

				<tr>
					<th>Minimum Amount</th>
					<td>
						<input
							type="number"
							step="0.01"
							name="coupon_min_amount"
							value="<?php echo esc_attr( $min_amount ); ?>"
						/>
					</td>
				</tr>

				<tr>
					<th>Maximum Amount</th>
					<td>
						<input
							type="number"
							step="0.01"
							name="coupon_max_discount"
							value="<?php echo esc_attr( $max_discount ); ?>"
						/>
					</td>
				</tr>

				<tr>
					<th>Event IDs</th>
					<td>
						<input
							type="text"
							name="coupon_event_ids"
							value="<?php echo esc_attr( $event_ids ); ?>"
							class="regular-text"
						/>

						<p class="description">
							12,18,25
						</p>
					</td>
				</tr>

				<tr>
					<th>Status</th>
					<td>
						<select name="coupon_status">

							<option value="active"
								<?php selected( $status, 'active' ); ?>>
								Active
							</option>

							<option value="inactive"
								<?php selected( $status, 'inactive' ); ?>>
								Inactive
							</option>

						</select>
					</td>
				</tr>

			</table>

			<?php
		}

		/**
		 * Save Meta.
		 */
		public function save_coupon_meta(
			$post_id
		) {

			if (
				! isset(
					$_POST['zozo_coupon_nonce']
				)
			) {
				return;
			}

			if (
				! wp_verify_nonce(
					sanitize_text_field(
						wp_unslash(
							$_POST['zozo_coupon_nonce']
						)
					),
					'zozo_coupon_save'
				)
			) {
				return;
			}

			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			update_post_meta(
				$post_id,
				'_coupon_code',
				isset( $_POST['coupon_code'] )
					? sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) )
					: ''
			);

			update_post_meta(
				$post_id,
				'_coupon_type',
				isset( $_POST['coupon_type'] )
					? sanitize_text_field( wp_unslash( $_POST['coupon_type'] ) )
					: ''
			);

			update_post_meta(
				$post_id,
				'_coupon_amount',
				isset( $_POST['coupon_amount'] )
					? (float) sanitize_text_field( wp_unslash( $_POST['coupon_amount'] ) )
					: 0
			);

			update_post_meta(
				$post_id,
				'_coupon_currency',
				isset( $_POST['coupon_currency'] )
					? sanitize_text_field( wp_unslash( $_POST['coupon_currency'] ) )
					: ''
			);

			update_post_meta(
				$post_id,
				'_coupon_usage_limit',
				isset( $_POST['coupon_usage_limit'] )
					? absint( wp_unslash( $_POST['coupon_usage_limit'] ) )
					: 0
			);

			update_post_meta(
				$post_id,
				'_coupon_expiry_date',
				isset( $_POST['coupon_expiry_date'] )
					? sanitize_text_field( wp_unslash( $_POST['coupon_expiry_date'] ) )
					: ''
			);

			update_post_meta(
				$post_id,
				'_coupon_min_amount',
				isset( $_POST['coupon_min_amount'] )
					? (float) sanitize_text_field( wp_unslash( $_POST['coupon_min_amount'] ) )
					: 0
			);

			update_post_meta(
				$post_id,
				'_coupon_max_discount',
				isset( $_POST['coupon_max_discount'] )
					? (float) sanitize_text_field( wp_unslash( $_POST['coupon_max_discount'] ) )
					: 0
			);

			update_post_meta(
				$post_id,
				'_coupon_event_ids',
				isset( $_POST['coupon_event_ids'] )
					? sanitize_text_field( wp_unslash( $_POST['coupon_event_ids'] ) )
					: ''
			);

			update_post_meta(
				$post_id,
				'_coupon_status',
				isset( $_POST['coupon_status'] )
					? sanitize_text_field( wp_unslash( $_POST['coupon_status'] ) )
					: ''
			);
		}

		/**
		 * Admin Columns.
		 */
		public function coupon_columns(
			$columns
		) {

			return array(
				'cb'      => $columns['cb'],
				'title'   => 'Coupon',
				'code'    => 'Code',
				'type'    => 'Type',
				'amount'  => 'Discount',
				'usage'   => 'Usage',
				'expiry'  => 'Expiry',
				'status'  => 'Status',
				'date'    => 'Date',
			);
		}

		/**
		 * Column Content.
		 */
		public function coupon_column_content(
			$column,
			$post_id
		) {

			switch ( $column ) {

				case 'code':
					echo esc_html(
						get_post_meta(
							$post_id,
							'_coupon_code',
							true
						)
					);
					break;

				case 'type':
					echo esc_html(
						get_post_meta(
							$post_id,
							'_coupon_type',
							true
						)
					);
					break;

				case 'amount':

					$amount = get_post_meta(
						$post_id,
						'_coupon_amount',
						true
					);

					$type = get_post_meta(
						$post_id,
						'_coupon_type',
						true
					);

					if ( 'percentage' === $type ) {

						echo esc_html( $amount . '%' );

					} else {

						$currency = get_post_meta(
							$post_id,
							'_coupon_currency',
							true
						);

						echo esc_html(
							$amount . ' ' . $currency
						);

					}

					break;

				case 'usage':

					$used = get_post_meta(
						$post_id,
						'_coupon_used_count',
						true
					);

					$limit = get_post_meta(
						$post_id,
						'_coupon_usage_limit',
						true
					);

					echo esc_html(
						$used . ' / ' . $limit
					);

					break;

				case 'expiry':
					echo esc_html(
						get_post_meta(
							$post_id,
							'_coupon_expiry_date',
							true
						)
					);
					break;

				case 'status':
					echo esc_html(
						get_post_meta(
							$post_id,
							'_coupon_status',
							true
						)
					);
					break;
			}
		}
	}

	new Zeventra_EB_Coupon_CPT();
}

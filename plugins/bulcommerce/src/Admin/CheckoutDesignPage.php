<?php
/**
 * BulCommerce → Checkout design: courier logos, colours, shape and density of
 * the delivery options, both currencies and the merchant's own CSS, with a
 * live preview.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Settings;
use BulCommerce\Shipping\Admin\CourierSettingsPage;
use BulCommerce\Shipping\Checkout\CourierBrand;
use BulCommerce\Shipping\CourierProfiles;

final class CheckoutDesignPage {

	public const SLUG = 'bulcom-checkout-design';

	private const FIELDS = array( 'delivery_logos', 'delivery_accent', 'delivery_surface', 'delivery_border', 'delivery_radius', 'delivery_density', 'delivery_shadow', 'office_colors', 'office_near', 'office_surface', 'office_border', 'office_accent', 'delivery_pending_color', 'delivery_time_color', 'hide_cart_shipping', 'approx_courier_fee', 'delivery_popup', 'delivery_note', 'checkout_css' );

	private const SWATCHES = array(
		'delivery_accent'        => array( '#2563eb', '#0f766e', '#7c3aed', '#c2410c', '#111827' ),
		'delivery_surface'       => array( '#ffffff', '#f8fafc', '#fffbeb' ),
		'delivery_border'        => array( '#e3e6ec', '#cbd5e1', '#94a3b8' ),
		'office_surface'         => array( '#ffffff', '#f8fafc', '#fffbeb' ),
		'office_border'          => array( '#e3e6ec', '#cbd5e1', '#94a3b8' ),
		'office_accent'          => array( '#2563eb', '#0f766e', '#7c3aed', '#c2410c', '#111827' ),
		'delivery_pending_color' => array( '#6b7280', '#9ca3af', '#b45309', '#111827' ),
		'delivery_time_color'    => array( '#15803d', '#2563eb', '#b45309', '#6b7280' ),
	);

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_bulcom_design_save', array( $this, 'save' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Checkout design', 'bulcommerce' ), __( 'Checkout design', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Whether this screen has a tab of its own. An add-on that replaces the checkout can answer no —
	 * the screen stays registered, so links to it (from the add-on cards) keep working.
	 */
	public static function tab_visible(): bool {
		// This screen styles the WooCommerce checkout, so on a shop without one it is not offered: the
		// FluentCart checkout has its own looks, set in FluentCart. The screen stays registered and
		// reachable by link, as it does when the paid custom checkout takes the tab away.
		return \BulCommerce\Store::has_woo() && (bool) apply_filters( 'bulcommerce_checkout_design_tab', true );
	}

	public function save(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_design_save' );
		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by the settings sanitiser below.
		if ( ! empty( $posted['reset'] ) ) {
			$defaults = Settings::defaults();
			$values   = array();
			foreach ( self::FIELDS as $key ) {
				$values[ $key ] = in_array( $key, Settings::CHECKBOXES, true ) ? ( 'yes' === $defaults[ $key ] ? 'yes' : '' ) : $defaults[ $key ];
			}
			$values['checkout_css']   = Settings::get( 'checkout_css' );
			CheckoutTemplatesPage::save_settings( $values );
			AdminApp::notice( 'success', __( 'The default design is back.', 'bulcommerce' ) );
			AdminApp::back( self::SLUG );
		}
		$values = array();
		foreach ( self::FIELDS as $key ) {
			$values[ $key ] = is_scalar( $posted['bulcom'][ $key ] ?? null ) ? (string) $posted['bulcom'][ $key ] : '';
		}
		$values['delivery_note_text'] = mb_substr( trim( sanitize_text_field( (string) ( $posted['bulcom']['delivery_note_text'] ?? '' ) ) ), 0, 200 );
		CheckoutTemplatesPage::save_settings( $values );

		foreach ( (array) ( $posted['maps'] ?? array() ) as $courier => $mode ) {
			$profile = CourierProfiles::all()[ sanitize_key( (string) $courier ) ] ?? null;
			$mode    = sanitize_key( (string) $mode );
			if ( $profile && in_array( $mode, array( 'off', 'button', 'inline' ), true ) && self::map_mode( $profile ) !== $mode ) {
				CourierSettingsPage::store(
					$profile,
					array(
						'office_map'  => 'off' === $mode ? 'no' : 'yes',
						'map_display' => 'off' === $mode ? $profile->get( 'map_display' ) : $mode,
					)
				);
			}
		}

		foreach ( (array) ( $posted['logos'] ?? array() ) as $courier => $url ) {
			$profile = CourierProfiles::all()[ sanitize_key( (string) $courier ) ] ?? null;
			$url     = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
			if ( $profile && $url !== $profile->get( 'logo_url' ) ) {
				CourierSettingsPage::store( $profile, array( 'logo_url' => $url ) );
			}
		}
		// Each courier's own words for the "not calculated yet" price and the delivery time.
		foreach ( (array) ( $posted['texts'] ?? array() ) as $courier => $texts ) {
			$profile = CourierProfiles::all()[ sanitize_key( (string) $courier ) ] ?? null;
			if ( ! $profile || ! is_array( $texts ) ) {
				continue;
			}
			$pending = mb_substr( trim( sanitize_text_field( (string) ( $texts['pending'] ?? '' ) ) ), 0, 40 );
			$time    = mb_substr( trim( sanitize_text_field( (string) ( $texts['time'] ?? '' ) ) ), 0, 40 );
			if ( $pending !== $profile->get( 'pending_text' ) || $time !== $profile->get( 'delivery_time_text' ) ) {
				CourierSettingsPage::store( $profile, array( 'pending_text' => $pending, 'delivery_time_text' => $time ) );
			}
		}
		AdminApp::notice( 'success', __( 'Design saved. The checkout shows it now.', 'bulcommerce' ) );
		AdminApp::back( self::SLUG );
	}

	/** How the courier's office picker shows the map: "off", "button" or "inline". */
	private static function map_mode( \BulCommerce\Shipping\CourierProfile $profile ): string {
		if ( ! $profile->yes( 'office_map' ) ) {
			return 'off';
		}
		return $profile->map_inline() ? 'inline' : 'button';
	}

	/** One colour: the swatches, the colour picker and the value. */
	private static function color_row( string $key, string $label ): void {
		$value = Settings::get( $key );
		?>
		<div class="bulcom-design-row">
			<span class="bulcom-design-row__label"><strong><?php echo esc_html( $label ); ?></strong><span data-bulcom-color-value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $value ); ?></span></span>
			<span class="bulcom-design-row__control">
				<?php foreach ( self::SWATCHES[ $key ] as $swatch ) : ?>
					<button type="button" class="bulcom-swatch<?php echo strtolower( $swatch ) === strtolower( $value ) ? ' is-selected' : ''; ?>" style="background:<?php echo esc_attr( $swatch ); ?>" data-bulcom-swatch="<?php echo esc_attr( $key ); ?>" data-color="<?php echo esc_attr( $swatch ); ?>" aria-label="<?php echo esc_attr( $swatch ); ?>"></button>
				<?php endforeach; ?>
				<input type="color" name="bulcom[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" data-bulcom-live="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
			</span>
		</div>
		<?php
	}

	private static function toggle( string $key, string $label, string $help = '' ): void {
		printf(
			'<label class="bulcom-inline-toggle"><span><strong style="display:block;font-size:13px">%1$s</strong>%2$s</span><input type="checkbox" class="bulcom-switch" name="bulcom[%3$s]" value="yes" %4$s data-bulcom-live="%3$s"></label>',
			esc_html( $label ),
			$help ? '<span class="bulcom-muted" style="display:block">' . esc_html( $help ) . '</span>' : '',
			esc_attr( $key ),
			checked( Settings::yes( $key ), true, false )
		);
	}

	/** @param array<string,string> $choices */
	private static function pills( string $key, array $choices ): void {
		echo '<span class="bulcom-radio-pills">';
		foreach ( $choices as $value => $label ) {
			printf(
				'<label><input type="radio" name="bulcom[%1$s]" value="%2$s" %3$s data-bulcom-live="%1$s"><span>%4$s</span></label>',
				esc_attr( $key ),
				esc_attr( $value ),
				checked( Settings::get( $key ), $value, false ),
				esc_html( $label )
			);
		}
		echo '</span>';
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$couriers = CourierProfiles::enabled() ?: array_intersect_key( CourierProfiles::all(), array_flip( array( 'econt', 'speedy' ) ) );
		$style    = \BulCommerce\Shipping\Checkout\DeliveryDisplay::style();
		AdminApp::open( self::SLUG );
		AdminApp::checkout_subnav( self::SLUG );
		// The paid edition's custom checkout renders its own options here (when its template is on).
		do_action( 'bulcommerce_checkout_design_top' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-grid bulcom-grid--side" style="margin-top:0" data-bulcom-design>
			<?php wp_nonce_field( 'bulcom_design_save' ); ?>
			<input type="hidden" name="action" value="bulcom_design_save">
			<div data-bulcom-tabs>
				<div class="bulcom-subtabs" role="tablist">
					<?php
					$tabs = array(
						'look'    => __( 'Look', 'bulcommerce' ),
						'logos'   => __( 'Logos', 'bulcommerce' ),
						'texts'   => __( 'Texts', 'bulcommerce' ),
						'offices' => __( 'Offices', 'bulcommerce' ),
						'more'    => __( 'More', 'bulcommerce' ),
					);
					$first = true;
					foreach ( $tabs as $id => $label ) {
						printf(
							'<button type="button" class="bulcom-subtab%1$s" role="tab" aria-selected="%2$s" data-bulcom-tab="%3$s">%4$s</button>',
							$first ? ' is-active' : '',
							$first ? 'true' : 'false',
							esc_attr( $id ),
							esc_html( $label )
						);
						$first = false;
					}
					?>
				</div>
				<section class="bulcom-design-section" data-bulcom-tabgroup="logos">
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Courier logos', 'bulcommerce' ); ?></p>
					<?php self::toggle( 'delivery_logos', __( 'Logos in the cards', 'bulcommerce' ), __( 'Tiles and rows always show them.', 'bulcommerce' ) ); ?>
					<p class="bulcom-muted"><?php esc_html_e( 'The couriers\' logos are included. Upload another image to replace one; Reset returns to the courier logo.', 'bulcommerce' ); ?></p>
					<div class="bulcom-logo-rows">
						<?php foreach ( $couriers as $profile ) : ?>
							<?php $logo = CourierBrand::logo( $profile->id() ); ?>
							<div class="bulcom-logo-row" data-bulcom-logo-row>
								<span class="bulcom-logo-row__thumb" data-bulcom-logo-thumb data-default="<?php echo esc_url( $logo['default'] ); ?>" data-text="<?php echo esc_attr( $logo['text'] ); ?>" data-color="<?php echo esc_attr( $logo['color'] ); ?>">
									<?php if ( '' !== $logo['url'] ) : ?>
										<img src="<?php echo esc_url( $logo['url'] ); ?>" alt="">
									<?php else : ?>
										<span style="color:<?php echo esc_attr( $logo['color'] ); ?>"><?php echo esc_html( $logo['text'] ); ?></span>
									<?php endif; ?>
								</span>
								<span class="bulcom-logo-row__text">
									<strong><?php echo esc_html( $profile->name() ); ?></strong>
									<span data-bulcom-logo-state><?php echo esc_html( $logo['custom'] ? __( 'Own logo', 'bulcommerce' ) : ( '' !== $logo['default'] ? __( 'Courier logo', 'bulcommerce' ) : __( 'Courier name as text', 'bulcommerce' ) ) ); ?></span>
								</span>
								<input type="hidden" name="logos[<?php echo esc_attr( $profile->id() ); ?>]" value="<?php echo esc_attr( $profile->get( 'logo_url' ) ); ?>" data-bulcom-logo-input>
								<button type="button" class="bulcom-btn bulcom-btn--soft bulcom-btn--small" data-bulcom-logo-pick><?php esc_html_e( 'Upload logo', 'bulcommerce' ); ?></button>
								<button type="button" class="bulcom-link-btn" data-bulcom-logo-reset <?php echo '' === $profile->get( 'logo_url' ) ? 'hidden' : ''; ?>><?php esc_html_e( 'Reset', 'bulcommerce' ); ?></button>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="bulcom-design-section" data-bulcom-tabgroup="look">
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Colours', 'bulcommerce' ); ?></p>
					<?php
					$colors = array(
						'delivery_accent'  => __( 'Accent', 'bulcommerce' ),
						'delivery_surface' => __( 'Option background', 'bulcommerce' ),
						'delivery_border'  => __( 'Borders', 'bulcommerce' ),
					);
					foreach ( $colors as $key => $label ) {
						self::color_row( $key, $label );
					}
					?>
				</section>

				<section class="bulcom-design-section" data-bulcom-tabgroup="texts">
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Note under the delivery', 'bulcommerce' ); ?></p>
					<?php self::toggle( 'delivery_note', __( 'Show a note under the delivery options', 'bulcommerce' ), __( 'With cash on delivery the courier adds a fee on the collected amount, so the delivery price depends on the payment. This line tells the buyer.', 'bulcommerce' ) ); ?>
					<label class="bulcom-textgrid__field" style="max-width:560px;margin:10px 0 4px">
						<span class="bulcom-muted"><?php esc_html_e( 'Wording (empty keeps the default)', 'bulcommerce' ); ?></span>
						<input type="text" name="bulcom[delivery_note_text]" value="<?php echo esc_attr( Settings::get( 'delivery_note_text' ) ); ?>" placeholder="<?php esc_attr_e( 'The final delivery price may change with the chosen payment method.', 'bulcommerce' ); ?>" maxlength="200">
					</label>

					<p class="bulcom-eyebrow" style="margin-top:18px"><?php esc_html_e( 'Texts on the delivery option', 'bulcommerce' ); ?></p>
					<p class="bulcom-muted" style="margin:0 0 12px"><?php esc_html_e( 'Each courier can have its own wording. The delivery time is set here, next to the price; leave a field empty to keep the plugin\'s default.', 'bulcommerce' ); ?></p>
					<div class="bulcom-textgrid">
						<?php foreach ( $couriers as $profile ) : ?>
							<div class="bulcom-textgrid__row">
								<span class="bulcom-textgrid__courier"><?php echo esc_html( $profile->name() ); ?></span>
								<label class="bulcom-textgrid__field">
									<span class="bulcom-muted"><?php esc_html_e( 'While the price is not worked out yet', 'bulcommerce' ); ?></span>
									<input type="text" name="texts[<?php echo esc_attr( $profile->id() ); ?>][pending]" value="<?php echo esc_attr( $profile->get( 'pending_text' ) ); ?>" placeholder="<?php esc_attr_e( 'Not calculated yet', 'bulcommerce' ); ?>" maxlength="40">
								</label>
								<label class="bulcom-textgrid__field">
									<span class="bulcom-muted"><?php esc_html_e( 'Delivery time', 'bulcommerce' ); ?></span>
									<input type="text" name="texts[<?php echo esc_attr( $profile->id() ); ?>][time]" value="<?php echo esc_attr( $profile->get( 'delivery_time_text' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. 1-2 working days', 'bulcommerce' ); ?>" maxlength="40">
								</label>
							</div>
						<?php endforeach; ?>
					</div>
					<p class="bulcom-eyebrow" style="margin-top:16px"><?php esc_html_e( 'Colours', 'bulcommerce' ); ?></p>
					<?php self::color_row( 'delivery_pending_color', __( 'Price placeholder', 'bulcommerce' ) ); ?>
					<?php self::color_row( 'delivery_time_color', __( 'Delivery time', 'bulcommerce' ) ); ?>
				</section>

				<section class="bulcom-design-section" data-bulcom-tabgroup="offices" data-bulcom-office-colors>
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Offices and parcel lockers', 'bulcommerce' ); ?></p>
					<?php self::toggle( 'office_near', __( 'The "Nearest to me" button', 'bulcommerce' ), __( 'Sorts the offices by how far they are from the buyer, who is asked for their location first. Off: the list keeps the courier\'s order and only the search is offered.', 'bulcommerce' ) ); ?>
					<?php self::toggle( 'office_colors', __( 'Own colours for the office list', 'bulcommerce' ), __( 'Off: the list follows the colours above.', 'bulcommerce' ) ); ?>
					<div data-bulcom-office-rows<?php echo Settings::yes( 'office_colors' ) ? '' : ' hidden'; ?>>
						<?php
						$office_colors = array(
							'office_surface' => __( 'Office background', 'bulcommerce' ),
							'office_border'  => __( 'Office borders', 'bulcommerce' ),
							'office_accent'  => __( 'Chosen office', 'bulcommerce' ),
						);
						foreach ( $office_colors as $key => $label ) {
							self::color_row( $key, $label );
						}
						?>
					</div>
				</section>

				<?php
				$mapped = array_filter( $couriers, static fn( $profile ) => $profile->nomenclature()->count_offices() > 0 );
				?>
				<?php if ( $mapped ) : ?>
					<section class="bulcom-design-section" data-bulcom-tabgroup="offices">
						<p class="bulcom-eyebrow"><?php esc_html_e( 'Map of offices and lockers', 'bulcommerce' ); ?></p>
						<p class="bulcom-muted" style="margin:6px 0 8px"><?php esc_html_e( 'The map appears once the buyer has chosen the town. Its tiles come from OpenStreetMap.', 'bulcommerce' ); ?></p>
						<?php foreach ( $mapped as $profile ) : ?>
							<div class="bulcom-design-row bulcom-design-row--stack">
								<label class="bulcom-design-row__label" for="bulcom-map-<?php echo esc_attr( $profile->id() ); ?>"><strong><?php echo esc_html( $profile->name() ); ?></strong></label>
								<span class="bulcom-design-row__control">
									<select id="bulcom-map-<?php echo esc_attr( $profile->id() ); ?>" name="maps[<?php echo esc_attr( $profile->id() ); ?>]">
										<?php
										$choices = array(
											'off'    => __( 'No map', 'bulcommerce' ),
											'button' => __( 'Search and a "View on map" button', 'bulcommerce' ),
											'inline' => __( 'The map right in the checkout', 'bulcommerce' ),
										);
										foreach ( $choices as $value => $label ) {
											printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( self::map_mode( $profile ), $value, false ), esc_html( $label ) );
										}
										?>
									</select>
								</span>
							</div>
						<?php endforeach; ?>
					</section>
				<?php endif; ?>

				<section class="bulcom-design-section" data-bulcom-tabgroup="look">
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Shape and density', 'bulcommerce' ); ?></p>
					<div class="bulcom-design-row">
						<span class="bulcom-design-row__label"><strong><?php esc_html_e( 'Corners', 'bulcommerce' ); ?></strong></span>
						<span class="bulcom-design-row__control"><?php self::pills( 'delivery_radius', array( 'none' => __( 'Square', 'bulcommerce' ), 'medium' => __( 'Medium', 'bulcommerce' ), 'large' => __( 'Large', 'bulcommerce' ) ) ); ?></span>
					</div>
					<div class="bulcom-design-row">
						<span class="bulcom-design-row__label"><strong><?php esc_html_e( 'Density', 'bulcommerce' ); ?></strong></span>
						<span class="bulcom-design-row__control"><?php self::pills( 'delivery_density', array( 'compact' => __( 'Compact', 'bulcommerce' ), 'medium' => __( 'Medium', 'bulcommerce' ), 'spacious' => __( 'Spacious', 'bulcommerce' ) ) ); ?></span>
					</div>
					<?php self::toggle( 'delivery_shadow', __( 'Shadows', 'bulcommerce' ) ); ?>
				</section>

				<?php if ( \BulCommerce\Edition::is_pro() ) : ?>
				<section class="bulcom-design-section" data-bulcom-tabgroup="more">
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Delivery as a pop-up', 'bulcommerce' ); ?> <span class="bulcom-badge bulcom-badge--blue"><?php esc_html_e( 'Pro', 'bulcommerce' ); ?></span></p>
					<?php self::toggle( 'delivery_popup', __( 'Show the delivery in a pop-up', 'bulcommerce' ), __( 'The checkout shows only the chosen delivery with a "Change" button; the full list - in the style you picked - opens in a pop-up. Keeps the checkout short, especially with several couriers.', 'bulcommerce' ) ); ?>
				</section>
				<?php endif; ?>

				<section class="bulcom-design-section" data-bulcom-tabgroup="more">
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Cart and prices', 'bulcommerce' ); ?></p>
					<?php self::toggle( 'hide_cart_shipping', __( 'Hide the delivery choice in the cart', 'bulcommerce' ), __( 'The cart shows only the goods and the total; the buyer chooses the delivery at the checkout. On the classic and the block cart alike.', 'bulcommerce' ) ); ?>
					<div style="margin-top:12px"></div>
					<?php self::toggle( 'approx_courier_fee', __( 'Show the "≈" before an estimated courier fee', 'bulcommerce' ), __( 'When the buyer pays the courier on delivery and the fee is only an estimate from the price table, the "≈" says so. A price the courier gives itself is exact and never gets the "≈". Off, the amount is always shown plainly.', 'bulcommerce' ) ); ?>
				</section>

				<section class="bulcom-design-section" data-bulcom-tabgroup="more">
					<p class="bulcom-eyebrow"><?php esc_html_e( 'Own CSS', 'bulcommerce' ); ?></p>
					<p class="bulcom-muted" style="margin:6px 0 8px"><?php esc_html_e( 'Added on the checkout after the plugin\'s styles, e.g. .bulcom-rate__title { font-size: 16px; }', 'bulcommerce' ); ?></p>
					<label class="screen-reader-text" for="bulcom-checkout-css"><?php esc_html_e( 'Own CSS', 'bulcommerce' ); ?></label>
					<textarea id="bulcom-checkout-css" name="bulcom[checkout_css]" rows="6" spellcheck="false" style="font-family:ui-monospace,Menlo,monospace;font-size:12.5px"><?php echo esc_textarea( Settings::get( 'checkout_css' ) ); ?></textarea>
				</section>

			</div>

			<section class="bulcom-card bulcom-card--flush bulcom-design-preview-card">
				<div class="bulcom-panel-head">
					<h2><?php esc_html_e( 'Checkout preview', 'bulcommerce' ); ?> <span class="bulcom-badge bulcom-badge--green"><?php esc_html_e( 'Live', 'bulcommerce' ); ?></span></h2>
					<div class="bulcom-panel-head__actions">
						<span class="bulcom-seg-group">
							<button type="button" class="bulcom-seg is-active" data-bulcom-device="desktop"><?php esc_html_e( 'Desktop', 'bulcommerce' ); ?></button>
							<button type="button" class="bulcom-seg" data-bulcom-device="mobile"><?php esc_html_e( 'Mobile', 'bulcommerce' ); ?></button>
						</span>
						<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( AdminApp::url( CheckoutTemplatesPage::SLUG ) ); ?>"><?php esc_html_e( 'Template', 'bulcommerce' ); ?></a>
					</div>
				</div>
				<div class="bulcom-preview-stage">
					<?php DeliveryPreview::render( $style, DeliveryPreview::current_flags(), 'bulcom-design-preview' ); ?>
				</div>
			</section>

			<?php // One bar across both columns, kept in view while the settings scroll. ?>
			<div class="bulcom-savebar bulcom-savebar--sticky bulcom-design-savebar">
				<button class="bulcom-btn bulcom-btn--ghost" name="reset" value="1" onclick="return confirm(this.dataset.confirm)" data-confirm="<?php esc_attr_e( 'Return logos display, colours, shape and density to the defaults?', 'bulcommerce' ); ?>"><?php esc_html_e( 'Reset to defaults', 'bulcommerce' ); ?></button>
				<span class="bulcom-savebar__end">
					<span class="bulcom-muted"><?php esc_html_e( 'The preview shows the changes at once; the checkout gets them after saving.', 'bulcommerce' ); ?></span>
					<button class="bulcom-btn"><?php esc_html_e( 'Save the design', 'bulcommerce' ); ?></button>
				</span>
			</div>
		</form>
		<?php
		AdminApp::close();
	}
}

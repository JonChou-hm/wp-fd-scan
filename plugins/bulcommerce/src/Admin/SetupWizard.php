<?php
/**
 * Setup wizard: couriers, delivery methods for Bulgaria, API access and the
 * look of the delivery options, then a summary. Every step saves through the
 * same validation as the full settings screens, so the wizard cannot store
 * anything those screens would refuse, and it can be left and resumed.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Checkout\CodGateway;
use BulCommerce\Settings;
use BulCommerce\Shipping\Admin\CourierSettingsPage;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Store;
use BulCommerce\Shipping\ShippingModule;

final class SetupWizard {

	public const SLUG      = 'bulcom-setup';
	public const DONE      = 'bulcom_setup_done';
	public const TESTS     = 'bulcom_setup_tests';
	public const REDIRECT  = 'bulcom_activation_redirect';
	private const STEPS    = 7;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 63 );
		add_action( 'admin_post_bulcom_setup_save', array( $this, 'save' ) );
		add_action( 'admin_notices', array( $this, 'nudge' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
	}

	/**
	 * On the first activation the shop owner is taken straight to the setup
	 * wizard – once. Skipped for a bulk plugin activation, and only for a user
	 * who can manage the plugin.
	 */
	public function maybe_redirect(): void {
		if ( ! get_transient( self::REDIRECT ) ) {
			return;
		}
		// Contexts where we must not act and must not spend the one-shot flag, so the
		// shop owner still lands on the wizard on their next admin page load: a bulk
		// plugin activation, background requests, or a user who cannot manage the plugin.
		if ( isset( $_GET['activate-multi'] ) || wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ! current_user_can( AdminApp::CAPABILITY ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- core's own flag for bulk activation.
			return;
		}
		delete_transient( self::REDIRECT );
		if ( get_option( self::DONE ) ) {
			return;
		}
		wp_safe_redirect( AdminApp::url( self::SLUG ) );
		exit;
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Setup wizard', 'bulcommerce' ), __( 'Setup wizard', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/** Invite to the wizard until it is finished. */
	public function nudge(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) || get_option( self::DONE ) || '' !== Settings::get( 'seller_name' ) || AdminApp::is_app_page() ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'BulCommerce is not set up yet.', 'bulcommerce' ) . ' <a class="button button-primary" href="' . esc_url( AdminApp::url( self::SLUG ) ) . '">' . esc_html__( 'Start the setup wizard', 'bulcommerce' ) . '</a></p></div>';
	}

	/** @return array<int,array{0:string,1:string}> step => title, subtitle */
	private static function steps(): array {
		return array(
			1 => array( __( 'Invoices', 'bulcommerce' ), __( 'Your details on the documents', 'bulcommerce' ) ),
			2 => array( __( 'Couriers', 'bulcommerce' ), __( 'Which couriers you use', 'bulcommerce' ) ),
			3 => array( __( 'Delivery', 'bulcommerce' ), Store::is( Store::FLUENT ) ? __( 'The couriers in FluentCart', 'bulcommerce' ) : __( 'Methods and the Bulgaria zone', 'bulcommerce' ) ),
			4 => array( __( 'API access', 'bulcommerce' ), __( 'Access for each courier', 'bulcommerce' ) ),
			5 => array( __( 'Payment', 'bulcommerce' ), __( 'Cash on delivery at the checkout', 'bulcommerce' ) ),
			6 => array( __( 'Design', 'bulcommerce' ), __( 'Look of the checkout', 'bulcommerce' ) ),
			7 => array( __( 'Done', 'bulcommerce' ), __( 'Summary and start', 'bulcommerce' ) ),
		);
	}

	private function step(): int {
		return max( 1, min( self::STEPS, absint( $_GET['step'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private static function step_url( int $step, array $args = array() ): string {
		return AdminApp::url( self::SLUG, array( 'step' => $step ) + $args );
	}

	public function save(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_setup_save' );
		$step   = max( 1, min( self::STEPS, absint( $_POST['step'] ?? 1 ) ) );
		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by apply() and the settings screens.
		$result = $this->apply( $step, $posted );
		if ( '' !== $result['message'] ) {
			AdminApp::notice( $result['ok'] ? 'success' : 'error', $result['message'] );
		}
		wp_safe_redirect( self::step_url( $result['step'], $result['args'] ) );
		exit;
	}

	/**
	 * Save one step.
	 *
	 * @return array{ok:bool,message:string,step:int,args:array}
	 */
	public function apply( int $step, array $posted ): array {
		$do  = sanitize_key( (string) ( $posted['do'] ?? 'next' ) );
		$out = array(
			'ok'      => true,
			'message' => '',
			'step'    => $step,
			'args'    => array(),
		);

		if ( 'language' === $do ) {
			$lang = (string) ( $posted['plugin_language'] ?? '' );
			CheckoutTemplatesPage::save_settings( array( 'plugin_language' => in_array( $lang, array( 'bg_BG', 'en_US' ), true ) ? $lang : '' ) );
			return $out;
		}

		if ( 1 === $step ) {
			if ( 'skip' === $do ) {
				$out['step'] = 2;
				return $out;
			}
			$eik = trim( (string) ( $posted['seller_eik'] ?? '' ) );
			if ( '' !== $eik && ! \BulCommerce\Company\EikValidator::is_valid( $eik ) ) {
				return array( 'ok' => false, 'message' => __( 'That EIK / BULSTAT does not check out. Correct it, or leave it empty and fill it in later.', 'bulcommerce' ) ) + $out;
			}
			CheckoutTemplatesPage::save_settings(
				array(
					'documents'             => empty( $posted['documents'] ) ? '' : 'yes',
					// Which shop is being set up: a live one, or one still being tried out. A demo shop
					// issues nothing and spends no number, which is why this is asked here, before the
					// first test order rather than after it. See DemoMode.
					//
					// Only when the question was actually asked. A form that does not carry the field -
					// an older page still open, a save coming from somewhere else - would otherwise read
					// as "live" and switch demo mode off behind the shop's back, which is the quiet kind
					// of mistake this whole feature exists to prevent.
					'demo_documents'        => array_key_exists( 'bulcom_environment', $posted )
						? ( 'demo' === (string) $posted['bulcom_environment'] ? 'yes' : '' )
						: ( \BulCommerce\Documents\DemoMode::on() ? 'yes' : '' ),
					'seller_name'           => trim( (string) ( $posted['seller_name'] ?? '' ) ),
					'seller_eik'            => $eik,
					'seller_mol'            => trim( (string) ( $posted['seller_mol'] ?? '' ) ),
					'seller_city'           => trim( (string) ( $posted['seller_city'] ?? '' ) ),
					'seller_address'        => trim( (string) ( $posted['seller_address'] ?? '' ) ),
					'seller_vat_registered' => empty( $posted['seller_vat_registered'] ) ? '' : 'yes',
					'seller_vat_number'     => trim( (string) ( $posted['seller_vat_number'] ?? '' ) ),
				)
			);
			$out['step'] = 2;
			return $out;
		}

		if ( 2 === $step ) {
			$chosen = array_map( 'strval', (array) ( $posted['couriers'] ?? array() ) );
			if ( ! array_intersect( $chosen, array_keys( CourierProfiles::couriers() ) ) ) {
				return array( 'ok' => false, 'message' => __( 'Choose at least one courier.', 'bulcommerce' ) ) + $out;
			}
			foreach ( CourierProfiles::couriers() as $id => $profile ) {
				$on = in_array( $id, $chosen, true );
				// The stored switch, not enabled(): a courier the edition holds back answers no to that
				// however the merchant left it, and comparing against it quietly dropped a courier being
				// switched off here - the box came back unticked and the setting stayed yes.
				if ( ( 'yes' === $profile->get( 'enabled' ) ) !== $on ) {
					CourierSettingsPage::store( $profile, array( 'enabled' => $on ? 'yes' : 'no' ) );
				}
			}
			$out['step'] = 3;
			return $out;
		}

		if ( 3 === $step ) {
			// Who pays the delivery, for every courier the shop chose. Sent with "Next", and with the
			// button that adds the methods too, so the answer is not lost whichever one is pressed.
			$payer = in_array( (string) ( $posted['payer'] ?? '' ), array( 'receiver', 'sender' ), true ) ? (string) $posted['payer'] : '';
			if ( '' !== $payer ) {
				foreach ( self::chosen_couriers() as $profile ) {
					if ( $profile->supports( 'receiver_pays' ) && $payer !== (string) $profile->get( 'payer' ) ) {
						CourierSettingsPage::store( $profile, array( 'payer' => $payer ) );
					}
				}
			}
			if ( 'create' === $do ) {
				$added          = self::add_methods();
				if ( Store::is( Store::FLUENT ) ) {
					$out['message'] = $added
						/* translators: %d: couriers */
						? sprintf( _n( '%d courier is now offered at the FluentCart checkout.', '%d couriers are now offered at the FluentCart checkout.', $added, 'bulcommerce' ), $added )
						: __( 'The chosen couriers are already offered at the FluentCart checkout.', 'bulcommerce' );
					return $out;
				}
				$out['message'] = $added
					/* translators: %d: delivery methods */
					? sprintf( _n( '%d delivery method added to the "Bulgaria" zone.', '%d delivery methods added to the "Bulgaria" zone.', $added, 'bulcommerce' ), $added )
					: __( 'The "Bulgaria" zone already has the methods of the chosen couriers.', 'bulcommerce' );
				return $out;
			}
			$out['step'] = 4;
			return $out;
		}

		if ( 4 === $step ) {
			$profile = CourierProfiles::couriers_enabled()[ sanitize_key( (string) ( $posted['courier'] ?? '' ) ) ] ?? null;
			if ( $profile && in_array( $do, array( 'save', 'test', 'next_courier' ), true ) ) {
				$changes = array();
				foreach ( $profile->specific_fields() as $key => $field ) {
					if ( 'readonly' === $field['type'] || ! empty( $field['section'] ) || ! isset( $posted['access'][ $key ] ) ) {
						continue;
					}
					$value = trim( (string) $posted['access'][ $key ] );
					if ( 'password' === $field['type'] && '' === $value ) {
						continue; // an empty secret keeps the stored one
					}
					$changes[ $key ] = $value;
				}
				if ( $changes ) {
					CourierSettingsPage::store( $profile, $changes );
				}
				if ( 'test' === $do ) {
					$result         = self::test( CourierProfiles::couriers()[ $profile->id() ] );
					$out['ok']      = $result['ok'];
					$out['message'] = $result['message'];
				}
				$out['args'] = array( 'open' => $profile->id() );
				if ( 'next_courier' === $do ) {
					$ids         = array_keys( CourierProfiles::couriers_enabled() );
					$pos         = array_search( $profile->id(), $ids, true );
					$next        = false === $pos ? '' : ( $ids[ $pos + 1 ] ?? '' );
					$out['args'] = $next ? array( 'open' => $next ) : array();
				}
				return $out;
			}
			$out['step'] = 5;
			return $out;
		}

		if ( 5 === $step ) {
			// Only a form that carried the fields writes them; nothing posted leaves the method as it is.
			if ( is_array( $posted['cod'] ?? null ) ) {
				CodGateway::save( $posted['cod'] );
			}
			$out['step'] = 6;
			return $out;
		}

		if ( 6 === $step ) {
			$logos = ! empty( $posted['logo_buttons'] );
			$rows  = ! empty( $posted['full_rows'] );
			// Only the look these two boxes describe is written. The tabs are not theirs to
			// decide: a template that turned them on keeps them.
			CheckoutTemplatesPage::save_settings( array( 'delivery_style' => $rows ? 'accordion' : ( $logos ? 'tiles' : 'cards' ) ) );
			foreach ( (array) ( $posted['logos'] ?? array() ) as $courier => $url ) {
				$profile = CourierProfiles::couriers()[ sanitize_key( (string) $courier ) ] ?? null;
				$url     = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
				if ( $profile && $url !== $profile->get( 'logo_url' ) ) {
					CourierSettingsPage::store( $profile, array( 'logo_url' => $url ) );
				}
			}
			update_option( self::DONE, time(), false );
			$out['step'] = 7;
			return $out;
		}
		return $out;
	}

	/**
	 * Probe the courier and remember the result for the wizard.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function test( CourierProfile $profile ): array {
		try {
			$message = $profile->probe();
			$ok      = true;
		} catch ( CourierError $e ) {
			/* translators: %s: courier */
			$message = sprintf( __( '%s connection failed:', 'bulcommerce' ), $profile->name() ) . ' ' . $e->getMessage();
			$ok      = false;
		}
		$tests                   = (array) get_option( self::TESTS, array() );
		$tests[ $profile->id() ] = array(
			'ok'  => $ok,
			'at'  => time(),
		);
		update_option( self::TESTS, $tests, false );
		return array(
			'ok'      => $ok,
			'message' => $message,
		);
	}

	/** The WooCommerce shipping zone for Bulgaria, if any. Null on a shop without WooCommerce. */
	public static function bulgaria_zone(): ?\WC_Shipping_Zone {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return null;
		}
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$zone = new \WC_Shipping_Zone( (int) $data['id'] );
			foreach ( $zone->get_zone_locations() as $location ) {
				if ( 'country' === $location->type && 'BG' === $location->code ) {
					return $zone;
				}
			}
		}
		return null;
	}

	/** @return string[] delivery method ids of a courier that it can offer (added to zones by the wizard and "Add") */
	public static function method_ids( CourierProfile $profile ): array {
		return array_values( array_filter( array_keys( ShippingModule::methods( array() ) ), static fn( $id ) => str_starts_with( $id, 'bulcom_' . $profile->id() . '_' ) && $profile->offers_method( $id ) ) );
	}

	/**
	 * Put the chosen couriers where this shop's checkout will find them.
	 *
	 * Which shop decides what that means. WooCommerce has a zone with a method in it per courier and
	 * per way of delivering; FluentCart has a carrier, switched on once, that prices any address it
	 * delivers to. The wizard asks the same question either way and this answers it for the shop that
	 * is really there, which is the whole of the difference between the two setups.
	 *
	 * @return int methods added, or couriers switched on
	 */
	/**
	 * The couriers the merchant chose, read from the switch they set rather than from enabled(): a
	 * courier the edition holds back answers no to that however it was left, and the wizard then skipped
	 * the very courier that was ticked - no method in its zone, no payer - leaving it unoffered when the
	 * edition can serve it again. The method classes stay registered either way, so a method placed in a
	 * zone for a withheld courier simply offers no rate until it can.
	 *
	 * @return array<string,\BulCommerce\Shipping\CourierProfile>
	 */
	private static function chosen_couriers(): array {
		return array_filter( CourierProfiles::couriers(), static fn( $p ) => 'yes' === $p->get( 'enabled' ) );
	}

	public static function add_methods(): int {
		if ( Store::is( Store::FLUENT ) ) {
			return \BulCommerce\FluentCart\Setup::switch_on();
		}
		$zone = self::bulgaria_zone();
		if ( ! $zone ) {
			$zone = new \WC_Shipping_Zone();
			$zone->set_zone_name( __( 'Bulgaria', 'bulcommerce' ) );
			$zone->add_location( 'BG', 'country' );
			$zone->save();
		}
		$present = array_map( static fn( $m ) => (string) $m->id, $zone->get_shipping_methods() );
		$added   = 0;
		foreach ( self::chosen_couriers() as $profile ) {
			foreach ( self::method_ids( $profile ) as $id ) {
				$instance = ! in_array( $id, $present, true ) ? (int) $zone->add_shipping_method( $id ) : 0;
				if ( $instance ) {
					++$added;
					\BulCommerce\Shipping\Admin\ZonesManager::title_method( $instance, $profile, $id );
					if ( str_ends_with( $id, '_locker' ) ) {
						\BulCommerce\Shipping\Admin\ZonesManager::separate_lockers( $zone, $profile );
					}
				}
			}
		}
		return $added;
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$step     = $this->step();
		$steps    = self::steps();
		$progress = (int) round( 100 * ( min( $step, self::STEPS ) - 1 ) / ( self::STEPS - 1 ) );
		?>
		<div class="wrap bulcom-app">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Setup wizard', 'bulcommerce' ); ?></h1>
			<hr class="wp-header-end">
			<div class="bulcom-wizard">
				<div class="bulcom-wizard__brand">
					<div class="bulcom-brand__name"><strong>BulCommerce</strong><span><?php echo esc_html( \BulCommerce\Edition::is_pro() ? 'Pro' : 'BG' ); ?></span></div>
					<small><?php esc_html_e( 'Setup wizard', 'bulcommerce' ); ?></small>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'bulcom_setup_save' ); ?>
						<input type="hidden" name="action" value="bulcom_setup_save">
						<input type="hidden" name="step" value="<?php echo esc_attr( (string) $step ); ?>">
						<input type="hidden" name="do" value="language">
						<label class="screen-reader-text" for="bulcom-wizard-language"><?php esc_html_e( 'Plugin language', 'bulcommerce' ); ?></label>
						<select id="bulcom-wizard-language" name="plugin_language" data-bulcom-autosubmit>
							<?php foreach ( SettingsPage::languages() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, AdminApp::language() ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<noscript><button class="bulcom-btn bulcom-btn--white bulcom-btn--small"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></noscript>
					</form>
				</div>

				<div class="bulcom-progress">
					<strong><?php echo esc_html( self::STEPS === $step ? $steps[ self::STEPS ][0] : sprintf( /* translators: 1: step, 2: steps */ __( 'Step %1$d of %2$d', 'bulcommerce' ), $step, self::STEPS - 1 ) ); ?></strong>
					<span class="bulcom-bar"><span style="width:<?php echo esc_attr( (string) $progress ); ?>%"></span></span>
					<span><?php echo esc_html( sprintf( /* translators: %d: percent */ __( '%d%% complete', 'bulcommerce' ), $progress ) ); ?></span>
				</div>
				<?php
				$notice = get_transient( 'bulcom_admin_notice_' . get_current_user_id() );
				if ( is_array( $notice ) ) {
					delete_transient( 'bulcom_admin_notice_' . get_current_user_id() );
					echo '<div class="bulcom-flash bulcom-flash--' . esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ) . '" style="margin:0 0 14px">' . esc_html( (string) $notice['message'] ) . '</div>';
				}
				?>

				<div class="bulcom-wizard__layout">
					<nav class="bulcom-steps-nav" aria-label="<?php esc_attr_e( 'Setup steps', 'bulcommerce' ); ?>">
						<ol>
							<?php foreach ( $steps as $n => [ $title, $subtitle ] ) : ?>
								<?php $state = $n === $step ? 'is-current' : ( $n < $step ? 'is-done' : '' ); ?>
								<li>
									<a class="<?php echo esc_attr( $state ); ?>" href="<?php echo esc_url( self::step_url( $n ) ); ?>"<?php echo $n === $step ? ' aria-current="step"' : ''; ?>>
										<span class="bulcom-step__num"><?php echo $n < $step || self::STEPS === $n ? Icon::svg( 'check', 14 ) : esc_html( (string) $n ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
										<span class="bulcom-step__text"><strong><?php echo esc_html( $title ); ?></strong><small><?php echo esc_html( $subtitle ); ?></small></span>
									</a>
								</li>
							<?php endforeach; ?>
						</ol>
						<p><?php esc_html_e( 'Each step is saved - you can continue later.', 'bulcommerce' ); ?></p>
					</nav>

					<div class="bulcom-wizard__panel">
						<?php
						match ( $step ) {
							1       => $this->step_invoicing(),
							2       => $this->step_couriers(),
							3       => $this->step_delivery(),
							4       => $this->step_access(),
							5       => $this->step_payment(),
							6       => $this->step_design(),
							default => $this->step_done(),
						};
		?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	private static function form_open( int $step ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'bulcom_setup_save' );
		echo '<input type="hidden" name="action" value="bulcom_setup_save"><input type="hidden" name="step" value="' . esc_attr( (string) $step ) . '">';
	}

	private static function back( int $step ): void {
		if ( $step > 1 ) {
			echo '<a class="bulcom-btn bulcom-btn--ghost" href="' . esc_url( self::step_url( $step - 1 ) ) . '">← ' . esc_html__( 'Back', 'bulcommerce' ) . '</a>';
		}
	}

	private function step_couriers(): void {
		?>
		<h2><?php esc_html_e( 'Choose your couriers', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'Choose the couriers you will use. You can change this later in Shipping methods.', 'bulcommerce' ); ?></p>
		<?php self::form_open( 2 ); ?>
			<div class="bulcom-pick-grid">
				<?php foreach ( CourierProfiles::couriers() as $id => $profile ) : ?>
					<label class="bulcom-pick">
						<input type="checkbox" name="couriers[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( 'yes' === $profile->get( 'enabled' ) ); ?> data-bulcom-count="couriers">
						<span class="bulcom-pick__tick" aria-hidden="true"><?php echo Icon::svg( 'check', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						<?php echo CourierSettingsPage::logo_box( $profile, 'bulcom-pick__logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
						<span class="bulcom-pick__name"><?php echo esc_html( $profile->name() ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="bulcom-wizard__foot">
				<?php self::back( 2 ); ?>
				<span class="bulcom-muted" data-bulcom-count-label="couriers" data-template="<?php /* translators: %d: couriers */ esc_attr_e( '%d couriers selected', 'bulcommerce' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: couriers */ __( '%d couriers selected', 'bulcommerce' ), count( self::chosen_couriers() ) ) ); ?></span>
				<button class="bulcom-btn bulcom-push"><?php esc_html_e( 'Next', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	/**
	 * Who pays the delivery - the one question about it a shop owner must answer, and the one that
	 * decides whether the delivery is a line in the order at all.
	 *
	 * It is asked here, in the step about delivery, because a merchant who never opens a courier's own
	 * settings never meets it and finds out from a buyer that the delivery was not charged. The answer
	 * applies to every courier the shop chose: a shop settles with all of them the same way. The
	 * middle case, where the buyer pays a fixed part and the courier bills the shop the rest, needs an
	 * agreement with that courier and stays in its own settings.
	 */
	private static function payer_question(): void {
		$couriers = array_filter( CourierProfiles::couriers_enabled(), static fn( $p ) => $p->supports( 'receiver_pays' ) );
		if ( ! $couriers ) {
			return;
		}
		$chosen = 'receiver';
		foreach ( $couriers as $profile ) {
			$chosen = 'receiver' === (string) $profile->get( 'payer' ) ? $chosen : 'sender';
		}
		$choices = array(
			'receiver' => array(
				__( 'The customer pays the delivery to the courier on receipt', 'bulcommerce' ),
				__( 'At the checkout the delivery shows as "paid to the courier on delivery" and is not added to the order. Cash on delivery is the goods only, and nothing for the delivery goes through your courier account.', 'bulcommerce' ),
			),
			'sender'   => array(
				__( 'The delivery is included in the order total (I settle with the courier)', 'bulcommerce' ),
				__( 'The delivery price is charged in the order and collected with the cash on delivery. The courier bills you for the service on your contract, and you recover it from the cash on delivery.', 'bulcommerce' ),
			),
		);
		echo '<h3 class="bulcom-choices__q" style="margin-top:18px">' . esc_html__( 'Who pays the delivery?', 'bulcommerce' ) . '</h3><div class="bulcom-choices">';
		foreach ( $choices as $value => [ $title, $desc ] ) {
			printf(
				'<label class="bulcom-choice"><input type="radio" name="payer" value="%1$s"%2$s><span class="bulcom-choice__text"><span class="bulcom-choice__title">%3$s</span><span class="bulcom-choice__help">%4$s</span></span></label>',
				esc_attr( (string) $value ),
				checked( (string) $value, $chosen, false ),
				esc_html( $title ),
				esc_html( $desc )
			);
		}
		echo '</div><p class="bulcom-muted" style="margin-top:8px">' . esc_html__( 'It applies to every courier you chose, and you can change it in each courier\'s own settings.', 'bulcommerce' ) . '</p>';
	}

	private function step_delivery(): void {
		if ( Store::is( Store::FLUENT ) ) {
			$this->step_delivery_fluent();
			return;
		}
		$zone    = self::bulgaria_zone();
		$present = $zone ? array_map( static fn( $m ) => (string) $m->id, $zone->get_shipping_methods() ) : array();
		$methods = ShippingModule::methods( array() );
		?>
		<h2><?php esc_html_e( 'Add the delivery methods', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'BulCommerce creates a "Bulgaria" shipping zone (if there is none) and adds the methods of the chosen couriers. Then set prices, free shipping and options in the zone.', 'bulcommerce' ); ?></p>
		<div class="bulcom-method-rows">
			<?php if ( ! CourierProfiles::couriers_enabled() ) : ?>
				<p class="bulcom-empty"><?php esc_html_e( 'No courier is chosen yet.', 'bulcommerce' ); ?> <a href="<?php echo esc_url( self::step_url( 2 ) ); ?>"><?php esc_html_e( 'Choose couriers', 'bulcommerce' ); ?></a></p>
			<?php endif; ?>
			<?php foreach ( CourierProfiles::couriers_enabled() as $profile ) : ?>
				<div class="bulcom-method-row">
					<strong><?php echo esc_html( $profile->name() ); ?></strong>
					<span class="bulcom-courier__chips">
						<?php foreach ( self::method_ids( $profile ) as $id ) : ?>
							<?php $class = $methods[ $id ] ?? ''; ?>
							<span class="bulcom-chip<?php echo in_array( $id, $present, true ) ? ' bulcom-chip--ok' : ''; ?>"><?php echo in_array( $id, $present, true ) ? Icon::svg( 'check', 12 ) . ' ' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php echo esc_html( $class && class_exists( $class ) ? ( new $class() )->method_title : $id ); ?></span>
						<?php endforeach; ?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>
		<?php self::form_open( 3 ); ?>
			<input type="hidden" name="do" value="create">
			<button class="bulcom-btn bulcom-btn--soft" style="width:100%;margin-top:14px" <?php disabled( ! CourierProfiles::couriers_enabled() ); ?>><?php esc_html_e( 'Add the methods automatically', 'bulcommerce' ); ?></button>
		</form>
		<p class="bulcom-muted" style="margin-top:12px;text-align:center">
			<?php esc_html_e( 'Set prices, free shipping and options:', 'bulcommerce' ); ?>
			<a href="<?php echo esc_url( $zone ? admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . $zone->get_id() ) : admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ); ?>"><?php esc_html_e( 'WooCommerce shipping zones', 'bulcommerce' ); ?> ↗</a>
		</p>
		<?php self::form_open( 3 ); ?>
			<?php self::payer_question(); ?>
			<div class="bulcom-wizard__foot">
				<?php self::back( 3 ); ?>
				<button class="bulcom-btn bulcom-push"><?php esc_html_e( 'Next', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	/**
	 * The same step on a FluentCart shop.
	 *
	 * There is no zone with methods in it here: a courier is a carrier of its own, switched on once,
	 * which then prices every way it delivers. So the step shows each chosen courier with the ways it
	 * will offer, says which are already on, and switches on the rest with the same button.
	 */
	private function step_delivery_fluent(): void {
		$enabled = CourierProfiles::couriers_enabled();
		?>
		<h2><?php esc_html_e( 'Switch the couriers on in FluentCart', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'In FluentCart every courier is a carrier of its own. BulCommerce switches on the chosen couriers and the ways they deliver, and prices each address at the checkout. A courier without access yet is left for later.', 'bulcommerce' ); ?></p>
		<div class="bulcom-method-rows">
			<?php if ( ! $enabled ) : ?>
				<p class="bulcom-empty"><?php esc_html_e( 'No courier is chosen yet.', 'bulcommerce' ); ?> <a href="<?php echo esc_url( self::step_url( 2 ) ); ?>"><?php esc_html_e( 'Choose couriers', 'bulcommerce' ); ?></a></p>
			<?php endif; ?>
			<?php
			foreach ( $enabled as $profile ) :
				$on = ( new \BulCommerce\FluentCart\CarrierSettings( $profile->id() ) )->yes( 'is_active' );
				?>
				<div class="bulcom-method-row">
					<strong><?php echo esc_html( $profile->name() ); ?></strong>
					<span class="bulcom-courier__chips">
						<?php foreach ( \BulCommerce\FluentCart\Rate::types_for( $profile ) as $type ) : ?>
							<span class="bulcom-chip<?php echo $on ? ' bulcom-chip--ok' : ''; ?>"><?php echo $on ? Icon::svg( 'check', 12 ) . ' ' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?><?php echo esc_html( \BulCommerce\FluentCart\Rate::type_label( $type ) ); ?></span>
						<?php endforeach; ?>
						<?php if ( ! $profile->configured() ) : ?>
							<span class="bulcom-muted"><?php esc_html_e( 'waiting for its access', 'bulcommerce' ); ?></span>
						<?php endif; ?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>
		<?php self::form_open( 3 ); ?>
			<input type="hidden" name="do" value="create">
			<button class="bulcom-btn bulcom-btn--soft" style="width:100%;margin-top:14px" <?php disabled( ! $enabled ); ?>><?php esc_html_e( 'Switch the couriers on', 'bulcommerce' ); ?></button>
		</form>
		<p class="bulcom-muted" style="margin-top:12px;text-align:center">
			<?php esc_html_e( 'Set prices, free shipping and options:', 'bulcommerce' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=fluent-cart#/settings/shipping/carriers' ) ); ?>"><?php esc_html_e( 'FluentCart carriers', 'bulcommerce' ); ?> ↗</a>
		</p>
		<?php self::form_open( 3 ); ?>
			<?php self::payer_question(); ?>
			<div class="bulcom-wizard__foot">
				<?php self::back( 3 ); ?>
				<button class="bulcom-btn bulcom-push"><?php esc_html_e( 'Next', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	private function step_access(): void {
		$tests    = (array) get_option( self::TESTS, array() );
		$profiles = CourierProfiles::couriers_enabled();
		$open     = sanitize_key( wp_unslash( $_GET['open'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
		$open     = isset( $profiles[ $open ] ) ? $open : (string) array_key_first( $profiles );
		$tested   = count( array_filter( array_intersect_key( $tests, $profiles ), static fn( $t ) => ! empty( $t['ok'] ) ) );
		$ids      = array_keys( $profiles );
		?>
		<h2><?php esc_html_e( 'API access', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'Enter the access of each chosen courier. You can skip this and add it later in the courier\'s settings.', 'bulcommerce' ); ?></p>
		<?php foreach ( $profiles as $id => $profile ) : ?>
			<?php
			$test  = $tests[ $id ] ?? null;
			$badge = null === $test ? array( '', __( 'Not checked', 'bulcommerce' ) ) : ( $test['ok'] ? array( 'bulcom-badge--green', __( 'Checked', 'bulcommerce' ) ) : array( 'bulcom-badge--red', __( 'Failed', 'bulcommerce' ) ) );
			$pos   = array_search( $id, $ids, true );
			$next  = false === $pos ? '' : ( $ids[ $pos + 1 ] ?? '' );
			?>
			<details class="bulcom-accordion" <?php echo $id === $open ? 'open' : ''; ?>>
				<summary>
					<?php echo CourierSettingsPage::logo_box( $profile, 'bulcom-courier__logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in logo_box(). ?>
					<strong><?php echo esc_html( $profile->name() ); ?></strong>
					<span class="bulcom-badge <?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span>
				</summary>
				<div class="bulcom-accordion__body">
					<?php self::form_open( 4 ); ?>
						<input type="hidden" name="courier" value="<?php echo esc_attr( $id ); ?>">
						<div class="bulcom-fields">
							<?php foreach ( $profile->specific_fields() as $key => $field ) : ?>
								<?php
								if ( 'readonly' === $field['type'] || ! empty( $field['section'] ) ) {
									continue; // only the API access here; the rest is in the courier settings
								}
								$field_id = 'bulcom-access-' . $id . '-' . $key;
								?>
								<div class="bulcom-field">
									<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
									<?php if ( 'select' === $field['type'] ) : ?>
										<select id="<?php echo esc_attr( $field_id ); ?>" name="access[<?php echo esc_attr( $key ); ?>]">
											<?php foreach ( (array) ( $field['options'] ?? array() ) as $value => $label ) : ?>
												<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) $value, $profile->get( $key ) ); ?>><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php elseif ( 'password' === $field['type'] ) : ?>
										<input id="<?php echo esc_attr( $field_id ); ?>" type="password" name="access[<?php echo esc_attr( $key ); ?>]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== $profile->get( $key ) ? __( 'Saved - leave empty to keep', 'bulcommerce' ) : '' ); ?>"<?php echo CourierSettingsPage::reveal_attrs( $profile, $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in reveal_attrs(). ?>>
									<?php else : ?>
										<input id="<?php echo esc_attr( $field_id ); ?>" type="text" name="access[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $profile->get( $key ) ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>" autocomplete="off">
									<?php endif; ?>
									<?php if ( ! empty( $field['description'] ) ) : ?>
										<span class="bulcom-muted"><?php echo esc_html( $field['description'] ); ?></span>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
						<div class="bulcom-accordion__foot">
							<button class="bulcom-btn bulcom-btn--soft bulcom-btn--small" name="do" value="test"><?php esc_html_e( 'Save and test', 'bulcommerce' ); ?></button>
							<span class="bulcom-muted"><?php echo esc_html( null === $test ? __( 'Not tested', 'bulcommerce' ) : sprintf( /* translators: %s: time ago */ __( 'Tested %s ago', 'bulcommerce' ), human_time_diff( (int) $test['at'] ) ) ); ?></span>
							<?php if ( $next ) : ?>
								<button class="bulcom-link-btn bulcom-push" name="do" value="next_courier"><?php echo esc_html( sprintf( /* translators: %s: courier */ __( 'Next courier: %s', 'bulcommerce' ), $profiles[ $next ]->name() ) ); ?> →</button>
							<?php else : ?>
								<button class="bulcom-link-btn bulcom-push" name="do" value="save"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
							<?php endif; ?>
						</div>
					</form>
				</div>
			</details>
		<?php endforeach; ?>
		<p class="bulcom-muted" style="margin-top:12px"><?php echo esc_html( sprintf( /* translators: 1: tested, 2: couriers */ __( '%1$d of %2$d couriers with a checked connection · open only the one you are setting up', 'bulcommerce' ), $tested, count( $profiles ) ) ); ?></p>
		<?php self::form_open( 4 ); ?>
			<div class="bulcom-wizard__foot">
				<?php self::back( 4 ); ?>
				<button class="bulcom-link-btn bulcom-push"><?php esc_html_e( 'Skip for now', 'bulcommerce' ); ?></button>
				<button class="bulcom-btn"><?php esc_html_e( 'Next', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	private function step_payment(): void {
		if ( Store::is( Store::FLUENT ) ) {
			$this->step_payment_fluent();
			return;
		}
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? array_filter( WC()->payment_gateways()->payment_gateways(), static fn( $g ) => 'yes' === $g->enabled ) : array();
		$others   = array_diff_key( $gateways, array( 'cod' => true ) );
		?>
		<h2><?php esc_html_e( 'Cash on delivery', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'Most orders in Bulgaria are paid to the courier. The texts here are what the buyer reads at the checkout, so say plainly who takes the money and when - this is where buyers get confused.', 'bulcommerce' ); ?></p>
		<?php self::form_open( 5 ); ?>
			<?php CodGateway::fields( CodGateway::for_form() ); ?>
			<div class="bulcom-info" style="margin-top:16px">
				<span class="bulcom-info__icon">i</span>
				<div>
					<strong><?php esc_html_e( 'Other payment methods', 'bulcommerce' ); ?></strong>
					<p>
						<?php
						echo esc_html(
							$others
								/* translators: %s: payment methods */
								? sprintf( __( 'Also on: %s', 'bulcommerce' ), implode( ', ', array_map( static fn( $g ) => wp_strip_all_tags( (string) $g->get_title() ), $others ) ) )
								: __( 'Cash on delivery is the only payment method switched on. Bank transfer and card payments are added in WooCommerce.', 'bulcommerce' )
						);
						?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ); ?>"><?php esc_html_e( 'WooCommerce → Payments', 'bulcommerce' ); ?> ↗</a>
					</p>
				</div>
			</div>
			<div class="bulcom-wizard__foot">
				<?php self::back( 5 ); ?>
				<button class="bulcom-btn bulcom-push"><?php esc_html_e( 'Continue', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	/**
	 * The same step on a FluentCart shop.
	 *
	 * The texts of paying on delivery are FluentCart's own: it has one offline payment method and calls
	 * it "Pay with cash upon delivery". There is nothing of ours to write here, so the step says whether
	 * it is switched on, which other methods are, and sends the merchant to FluentCart to change it.
	 */
	private function step_payment_fluent(): void {
		$gateways = \BulCommerce\FluentCart\Payments::gateways();
		$cod      = array_filter( array_keys( $gateways ), static fn( $slug ) => \BulCommerce\FluentCart\Payments::is_cod( (string) $slug ) );
		$others   = array_diff_key( $gateways, array_fill_keys( $cod, true ) );
		?>
		<h2><?php esc_html_e( 'Cash on delivery', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'Most orders in Bulgaria are paid to the courier. In FluentCart that is its own offline payment, and its texts are what the buyer reads at the checkout, so say plainly who takes the money and when - this is where buyers get confused.', 'bulcommerce' ); ?></p>
		<div class="bulcom-info">
			<span class="bulcom-info__icon">i</span>
			<div>
				<strong><?php echo esc_html( $cod ? __( 'Paying on delivery is switched on', 'bulcommerce' ) : __( 'Paying on delivery is not switched on yet', 'bulcommerce' ) ); ?></strong>
				<p>
					<?php
					echo esc_html(
						$cod
							? __( 'BulCommerce reads it as cash the courier collects: the money goes into the cash-on-delivery report, and the fiscal receipt and the invoice wait for the courier to pay out.', 'bulcommerce' )
							: __( 'Switch on the offline payment in FluentCart, which it calls paying with cash upon delivery. Until then no order can be paid to the courier.', 'bulcommerce' )
					);
					?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=fluent-cart#/settings/payments' ) ); ?>"><?php esc_html_e( 'FluentCart → Payments', 'bulcommerce' ); ?> ↗</a>
				</p>
			</div>
		</div>
		<?php if ( $others ) : ?>
			<p class="bulcom-muted" style="margin-top:12px">
				<?php
				echo esc_html(
					/* translators: %s: payment methods */
					sprintf( __( 'Also on: %s', 'bulcommerce' ), implode( ', ', $others ) )
				);
				?>
			</p>
		<?php endif; ?>
		<?php self::form_open( 5 ); ?>
			<div class="bulcom-wizard__foot">
				<?php self::back( 5 ); ?>
				<button class="bulcom-btn bulcom-push"><?php esc_html_e( 'Continue', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	private function step_design(): void {
		$style = \BulCommerce\Shipping\Checkout\DeliveryDisplay::style();
		?>
		<h2><?php esc_html_e( 'Checkout design', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'Quick choices for the delivery options. Everything can be fine-tuned in Checkout design.', 'bulcommerce' ); ?></p>
		<?php self::form_open( 6 ); ?>
			<div class="bulcom-toggles" style="grid-template-columns:minmax(0,1fr);margin-top:16px">
				<label class="bulcom-toggle">
					<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Courier logos instead of radio buttons', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Shows the delivery options as tiles with the courier logos.', 'bulcommerce' ); ?></span></span>
					<input type="checkbox" class="bulcom-switch" name="logo_buttons" value="1" <?php checked( 'tiles' === $style ); ?>>
				</label>
				<label class="bulcom-toggle">
					<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Full-width rows', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Shows each delivery option as a full-width row with logo, price and delivery time; the chosen row opens the office search.', 'bulcommerce' ); ?></span></span>
					<input type="checkbox" class="bulcom-switch" name="full_rows" value="1" <?php checked( 'accordion' === $style ); ?>>
				</label>
			</div>
			<h3 style="margin:22px 0 4px;font-size:14px"><?php esc_html_e( 'Courier logos', 'bulcommerce' ); ?></h3>
			<p class="bulcom-muted"><?php esc_html_e( 'The couriers\' logos are included. Upload another image only if you want to replace one.', 'bulcommerce' ); ?></p>
			<div class="bulcom-logo-rows">
				<?php foreach ( CourierProfiles::couriers_enabled() as $profile ) : ?>
					<?php $logo = \BulCommerce\Shipping\Checkout\CourierBrand::logo( $profile->id() ); ?>
					<div class="bulcom-logo-row" data-bulcom-logo-row>
						<span class="bulcom-logo-row__thumb" data-bulcom-logo-thumb data-default="<?php echo esc_url( $logo['default'] ); ?>" data-text="<?php echo esc_attr( $logo['text'] ); ?>" data-color="<?php echo esc_attr( $logo['color'] ); ?>">
							<?php if ( '' !== $logo['url'] ) : ?>
								<img src="<?php echo esc_url( $logo['url'] ); ?>" alt="">
							<?php else : ?>
								<span style="color:<?php echo esc_attr( $logo['color'] ); ?>"><?php echo esc_html( $logo['text'] ); ?></span>
							<?php endif; ?>
						</span>
						<span class="bulcom-logo-row__text"><strong><?php echo esc_html( $profile->name() ); ?></strong><span data-bulcom-logo-state><?php echo esc_html( $logo['custom'] ? __( 'Own logo', 'bulcommerce' ) : ( '' !== $logo['default'] ? __( 'Courier logo', 'bulcommerce' ) : __( 'Courier name as text', 'bulcommerce' ) ) ); ?></span></span>
						<input type="hidden" name="logos[<?php echo esc_attr( $profile->id() ); ?>]" value="<?php echo esc_attr( $profile->get( 'logo_url' ) ); ?>" data-bulcom-logo-input>
						<button type="button" class="bulcom-btn bulcom-btn--soft bulcom-btn--small" data-bulcom-logo-pick><?php esc_html_e( 'Upload logo', 'bulcommerce' ); ?></button>
						<button type="button" class="bulcom-link-btn" data-bulcom-logo-reset <?php echo '' === $profile->get( 'logo_url' ) ? 'hidden' : ''; ?>><?php esc_html_e( 'Reset', 'bulcommerce' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="bulcom-info" style="margin-top:16px">
				<span class="bulcom-info__icon">i</span>
				<div>
					<strong><?php esc_html_e( 'Cash-on-delivery risk check', 'bulcommerce' ); ?></strong>
					<p><?php esc_html_e( 'Check risky buyers with НепоСтоп (nepostop.com) before cash-on-delivery orders - with your free API key.', 'bulcommerce' ); ?> <a href="<?php echo esc_url( AdminApp::url( AddonsPage::SLUG ) ); ?>"><?php esc_html_e( 'Add-ons', 'bulcommerce' ); ?> →</a></p>
				</div>
			</div>
			<div class="bulcom-wizard__foot">
				<?php self::back( 6 ); ?>
				<button class="bulcom-btn bulcom-push"><?php esc_html_e( 'Finish', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	/**
	 * What most shops install BulCommerce for. The shop's own details are what every invoice and credit
	 * note is printed with, and nothing can be issued without them, so they come before the couriers
	 * rather than being left to the settings screens a new shop never reaches.
	 */
	private function step_invoicing(): void {
		?>
		<h2><?php esc_html_e( 'Invoices', 'bulcommerce' ); ?></h2>
		<p class="bulcom-muted"><?php esc_html_e( 'Your own details, as they are printed on every invoice and credit note. Without them no document can be issued, so this is the step worth doing now - the rest can wait.', 'bulcommerce' ); ?></p>
		<?php self::form_open( 1 ); ?>
			<div class="bulcom-toggles" style="grid-template-columns:minmax(0,1fr);margin-top:16px">
				<label class="bulcom-toggle">
					<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Issue invoices and credit notes', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Switched off, BulCommerce takes care of the delivery side only and issues no documents.', 'bulcommerce' ); ?></span></span>
					<input type="checkbox" class="bulcom-switch" name="documents" value="yes" <?php checked( Settings::yes( 'documents' ) ); ?>>
				</label>
			</div>
			<?php $bulcom_demo = \BulCommerce\Documents\DemoMode::on(); ?>
			<fieldset class="bulcom-choice" style="margin-top:16px;border:0;padding:0">
				<legend class="bulcom-toggle__title" style="padding:0 0 6px"><?php esc_html_e( 'Is this shop live, or are you still trying it out?', 'bulcommerce' ); ?></legend>
				<label class="bulcom-toggle" style="align-items:flex-start">
					<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Live shop', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Documents are issued and numbered for real, as the law requires.', 'bulcommerce' ); ?></span></span>
					<input type="radio" name="bulcom_environment" value="live" <?php checked( ! $bulcom_demo ); ?>>
				</label>
				<label class="bulcom-toggle" style="align-items:flex-start;margin-top:8px">
					<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Demo: I am trying the shop out', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Test orders get no document and spend no number, so the numbering stays untouched for the first real sale. You can still see what each document would look like. Switch to "Live shop" when you go live.', 'bulcommerce' ); ?></span></span>
					<input type="radio" name="bulcom_environment" value="demo" <?php checked( $bulcom_demo ); ?>>
				</label>
			</fieldset>
			<div class="bulcom-fields" style="margin-top:18px">
				<label>
					<span><?php esc_html_e( 'Company name', 'bulcommerce' ); ?></span>
					<input type="text" name="seller_name" value="<?php echo esc_attr( Settings::get( 'seller_name' ) ); ?>" autocomplete="organization">
				</label>
				<label>
					<span><?php esc_html_e( 'EIK / BULSTAT', 'bulcommerce' ); ?></span>
					<input type="text" name="seller_eik" value="<?php echo esc_attr( Settings::get( 'seller_eik' ) ); ?>" inputmode="numeric" maxlength="13">
				</label>
				<label>
					<span><?php esc_html_e( 'Person in charge', 'bulcommerce' ); ?></span>
					<input type="text" name="seller_mol" value="<?php echo esc_attr( Settings::get( 'seller_mol' ) ); ?>">
				</label>
				<label>
					<span><?php esc_html_e( 'Town', 'bulcommerce' ); ?></span>
					<input type="text" name="seller_city" value="<?php echo esc_attr( Settings::get( 'seller_city' ) ); ?>">
				</label>
			</div>
			<div class="bulcom-fields" style="margin-top:14px;grid-template-columns:minmax(0,1fr)">
				<label>
					<span><?php esc_html_e( 'Registered address', 'bulcommerce' ); ?></span>
					<input type="text" name="seller_address" value="<?php echo esc_attr( Settings::get( 'seller_address' ) ); ?>">
				</label>
			</div>
			<div class="bulcom-toggles" style="grid-template-columns:minmax(0,1fr);margin-top:16px">
				<label class="bulcom-toggle">
					<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Registered under the VAT Act', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'On, the invoice carries VAT and your VAT number; off, it says that no VAT is charged.', 'bulcommerce' ); ?></span></span>
					<input type="checkbox" class="bulcom-switch" name="seller_vat_registered" value="yes" <?php checked( Settings::yes( 'seller_vat_registered' ) ); ?>>
				</label>
			</div>
			<div class="bulcom-fields" style="margin-top:14px">
				<label>
					<span><?php esc_html_e( 'VAT number', 'bulcommerce' ); ?></span>
					<input type="text" name="seller_vat_number" value="<?php echo esc_attr( Settings::get( 'seller_vat_number' ) ); ?>" placeholder="BG123456789">
				</label>
			</div>
			<div class="bulcom-wizard__foot">
				<button class="bulcom-btn bulcom-btn--ghost" name="do" value="skip"><?php esc_html_e( 'Skip for now', 'bulcommerce' ); ?></button>
				<button class="bulcom-btn bulcom-push" name="do" value="next"><?php esc_html_e( 'Next', 'bulcommerce' ); ?> →</button>
			</div>
		</form>
		<?php
	}

	private function step_done(): void {
		$profiles = CourierProfiles::couriers_enabled();
		$fluent   = Store::is( Store::FLUENT );
		$zone     = self::bulgaria_zone();
		$ready    = false;
		if ( $fluent ) {
			$ready = \BulCommerce\FluentCart\Setup::done();
		} elseif ( $zone ) {
			foreach ( $zone->get_shipping_methods( true ) as $method ) {
				$ready = $ready || str_starts_with( (string) $method->id, 'bulcom_' );
			}
		}
		$tests  = array_intersect_key( (array) get_option( self::TESTS, array() ), $profiles );
		$tested = count( array_filter( $tests, static fn( $t ) => ! empty( $t['ok'] ) ) );
		$seller = '' !== Settings::get( 'seller_name' ) && \BulCommerce\Company\EikValidator::is_valid( Settings::get( 'seller_eik' ) ) && '' !== Settings::get( 'seller_address' );
		?>
		<div class="bulcom-done">
			<div class="bulcom-done__mark" aria-hidden="true"><?php echo Icon::svg( 'check', 30 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></div>
			<h2><?php esc_html_e( 'All set!', 'bulcommerce' ); ?></h2>
			<?php if ( \BulCommerce\Documents\DemoMode::on() && Settings::yes( 'documents' ) ) : ?>
				<p class="bulcom-alert" style="text-align:left">
					<strong><?php esc_html_e( 'The shop is in demo mode.', 'bulcommerce' ); ?></strong>
					<?php esc_html_e( 'Try everything out: no document is issued and no number is spent. Switch demo mode off here or in the settings before the first real sale.', 'bulcommerce' ); ?>
					<a href="<?php echo esc_url( self::step_url( 1 ) ); ?>"><?php esc_html_e( 'Switch to a live shop', 'bulcommerce' ); ?></a>
				</p>
			<?php endif; ?>
			<p><?php esc_html_e( 'BulCommerce is configured and ready. Go to the settings to fine-tune everything.', 'bulcommerce' ); ?></p>
			<div class="bulcom-done__actions">
				<a class="bulcom-btn" href="<?php echo esc_url( AdminApp::url( SettingsPage::SLUG ) ); ?>"><?php esc_html_e( 'To the settings', 'bulcommerce' ); ?></a>
				<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( admin_url( $fluent ? 'admin.php?page=fluent-cart#/settings/shipping/carriers' : 'admin.php?page=wc-settings&tab=shipping' ) ); ?>"><?php echo esc_html( $fluent ? __( 'FluentCart carriers', 'bulcommerce' ) : __( 'WooCommerce shipping', 'bulcommerce' ) ); ?> ↗</a>
			</div>
			<div class="bulcom-done__stats">
				<div><small><?php esc_html_e( 'Couriers', 'bulcommerce' ); ?></small><strong><?php echo esc_html( sprintf( /* translators: %d: couriers */ _n( '%d active', '%d active', count( $profiles ), 'bulcommerce' ), count( $profiles ) ) ); ?></strong></div>
				<div><small><?php echo esc_html( $fluent ? __( 'Couriers in FluentCart', 'bulcommerce' ) : __( 'Shipping zone', 'bulcommerce' ) ); ?></small><strong>
				<?php
				if ( $fluent ) {
					echo esc_html( $ready ? __( 'Offered', 'bulcommerce' ) : __( 'Waiting', 'bulcommerce' ) );
				} else {
					echo esc_html( $ready ? __( 'Bulgaria · ready', 'bulcommerce' ) : __( 'Bulgaria · waiting', 'bulcommerce' ) );
				}
				?>
				</strong>
				<?php
				if ( ! $ready ) :
					?>
					<a href="<?php echo esc_url( self::step_url( 3 ) ); ?>"><?php echo esc_html( $fluent ? __( 'Switch them on', 'bulcommerce' ) : __( 'Add the methods', 'bulcommerce' ) ); ?></a><?php endif; ?></div>
				<div><small><?php esc_html_e( 'API connections', 'bulcommerce' ); ?></small><strong><?php echo esc_html( sprintf( /* translators: %d: couriers */ _n( '%d tested', '%d tested', $tested, 'bulcommerce' ), $tested ) ); ?></strong></div>
				<div><small><?php esc_html_e( 'Company details', 'bulcommerce' ); ?></small><strong><?php echo esc_html( $seller ? __( 'Complete', 'bulcommerce' ) : __( 'Needed for invoices', 'bulcommerce' ) ); ?></strong>
				<?php
				if ( ! $seller ) :
					?>
					<a href="<?php echo esc_url( self::step_url( 1 ) ); ?>"><?php esc_html_e( 'Fill in', 'bulcommerce' ); ?></a><?php endif; ?></div>
			</div>
			<p style="margin-top:18px"><a href="<?php echo esc_url( self::step_url( 1 ) ); ?>"><?php esc_html_e( 'Run the wizard again', 'bulcommerce' ); ?></a></p>
		</div>
		<?php
	}
}

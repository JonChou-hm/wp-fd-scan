<?php
/**
 * A short setup wizard for one courier, reached from its header.
 *
 * Couriers have many settings and shops often stall on them, so this walks
 * through only the essentials in order — API access, the sender, who pays and
 * adding the methods to the "Bulgaria" zone — and ends by pointing to the full
 * settings for the rest (parcels, dimensions, cash-on-delivery payout, labels,
 * services). Every step saves through the same CourierSettingsPage::store() the
 * settings screen uses, so nothing here is a second source of truth.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Admin\AdminApp;
use BulCommerce\Admin\Icon;
use BulCommerce\Admin\SetupWizard;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\CourierProfiles;

final class CourierWizard {

	public const SLUG  = 'bulcom-courier-setup';
	private const STEPS = 4;
	private const NONCE = 'bulcom_courier_wizard';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 62 );
		add_action( 'admin_post_bulcom_courier_wizard', array( $this, 'save' ) );
	}

	/** A callable page launched from a courier's header; AdminApp::sidebar_menu curates it out of the visible submenu. */
	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Courier setup', 'bulcommerce' ), __( 'Courier setup', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/** The link that opens the wizard for a courier (used by the courier header). */
	public static function url( CourierProfile $profile, int $step = 1 ): string {
		return AdminApp::url( self::SLUG, array( 'courier' => $profile->id(), 'step' => $step ) );
	}

	private function profile(): CourierProfile {
		$id = sanitize_key( wp_unslash( $_REQUEST['courier'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- resolves which courier; the save action checks its own nonce.
		return CourierProfiles::all()[ $id ] ?? CourierProfiles::get( 'econt' );
	}

	private function step(): int {
		return max( 1, min( self::STEPS, absint( $_GET['step'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view parameter.
	}

	/** @return array<int,array{0:string,1:string}> */
	private static function steps(): array {
		return array(
			1 => array( __( 'API access', 'bulcommerce' ), __( 'Connect the courier', 'bulcommerce' ) ),
			2 => array( __( 'Sender', 'bulcommerce' ), __( 'Who the parcels are from', 'bulcommerce' ) ),
			3 => array( __( 'Delivery & payment', 'bulcommerce' ), __( 'Methods and who pays', 'bulcommerce' ) ),
			4 => array( __( 'Done', 'bulcommerce' ), __( 'Ready to ship', 'bulcommerce' ) ),
		);
	}

	/* -------------------------------------------------------------- render */

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$profile = $this->profile();
		$step    = $this->step();
		$steps   = self::steps();
		$prog    = (int) round( 100 * ( $step - 1 ) / ( self::STEPS - 1 ) );
		?>
		<div class="wrap bulcom-app">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Courier setup', 'bulcommerce' ); ?></h1>
			<hr class="wp-header-end">
			<div class="bulcom-wizard">
				<div class="bulcom-wizard__brand">
					<div class="bulcom-brand__name"><strong>BulCommerce</strong><span><?php echo esc_html( $profile->name() ); ?></span></div>
					<small><?php esc_html_e( 'Courier setup', 'bulcommerce' ); ?></small>
					<a class="bulcom-btn bulcom-btn--white bulcom-btn--small" href="<?php echo esc_url( AdminApp::url( CourierSettingsPage::SLUG, array( 'tab' => $profile->id() ) ) ); ?>"><?php esc_html_e( 'All settings', 'bulcommerce' ); ?></a>
				</div>

				<div class="bulcom-progress">
					<strong><?php echo esc_html( self::STEPS === $step ? $steps[ self::STEPS ][0] : sprintf( /* translators: 1: step, 2: steps */ __( 'Step %1$d of %2$d', 'bulcommerce' ), $step, self::STEPS ) ); ?></strong>
					<span class="bulcom-bar"><span style="width:<?php echo esc_attr( (string) $prog ); ?>%"></span></span>
					<span><?php echo esc_html( sprintf( /* translators: %d: percent */ __( '%d%% complete', 'bulcommerce' ), $prog ) ); ?></span>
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
							<?php foreach ( $steps as $n => list( $title, $subtitle ) ) : ?>
								<?php $state = $n === $step ? 'is-current' : ( $n < $step ? 'is-done' : '' ); ?>
								<li>
									<a class="<?php echo esc_attr( $state ); ?>" href="<?php echo esc_url( self::url( $profile, $n ) ); ?>"<?php echo $n === $step ? ' aria-current="step"' : ''; ?>>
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
							1       => $this->step_access( $profile ),
							2       => $this->step_sender( $profile ),
							3       => $this->step_delivery( $profile ),
							default => $this->step_done( $profile ),
						};
		?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/* -------------------------------------------------------------- step markup helpers */

	private function form_open( CourierProfile $profile, int $step ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="bulcom_courier_wizard">';
		echo '<input type="hidden" name="courier" value="' . esc_attr( $profile->id() ) . '">';
		echo '<input type="hidden" name="step" value="' . esc_attr( (string) $step ) . '">';
	}

	private static function field( string $label, string $control, string $help = '' ): void {
		printf(
			'<div class="bulcom-field"><span class="bulcom-field__label">%1$s</span>%2$s%3$s</div>',
			esc_html( $label ),
			$control, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls are built escaped by the callers.
			'' !== $help ? '<span class="bulcom-muted">' . esc_html( $help ) . '</span>' : ''
		);
	}

	private static function text( CourierProfile $profile, string $name, string $key, string $placeholder = '', string $type = 'text' ): string {
		return sprintf(
			'<input type="%1$s" name="%2$s[%3$s]" value="%4$s" placeholder="%5$s" autocomplete="off">',
			esc_attr( $type ),
			esc_attr( $name ),
			esc_attr( $key ),
			esc_attr( (string) $profile->get( $key ) ),
			esc_attr( $placeholder )
		);
	}

	private static function password( string $name, string $key, bool $saved ): string {
		return sprintf(
			'<input type="password" name="%1$s[%2$s]" value="" autocomplete="new-password" data-lpignore="true" data-1p-ignore placeholder="%3$s">',
			esc_attr( $name ),
			esc_attr( $key ),
			esc_attr( $saved ? __( '(saved - leave empty to keep)', 'bulcommerce' ) : '' )
		);
	}

	private static function select( CourierProfile $profile, string $name, string $key, array $options ): string {
		$html = '<select name="' . esc_attr( $name ) . '[' . esc_attr( $key ) . ']">';
		foreach ( $options as $value => $label ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, (string) $profile->get( $key ), false ) . '>' . esc_html( (string) $label ) . '</option>';
		}
		return $html . '</select>';
	}

	private static function nav( string $primary, ?int $back_step = null, ?CourierProfile $profile = null ): void {
		echo '<div class="bulcom-savebar" style="margin-top:18px">';
		echo '<button class="bulcom-btn">' . esc_html( $primary ) . '</button>';
		if ( null !== $back_step && $profile ) {
			echo ' <a class="bulcom-btn bulcom-btn--ghost" href="' . esc_url( self::url( $profile, $back_step ) ) . '">' . esc_html__( 'Back', 'bulcommerce' ) . '</a>';
		}
		echo '</div>';
	}

	/* -------------------------------------------------------------- steps */

	private function step_access( CourierProfile $profile ): void {
		echo '<h2>' . esc_html__( 'Connect the courier', 'bulcommerce' ) . '</h2>';
		echo '<p class="bulcom-muted">' . esc_html( sprintf( /* translators: %s: courier */ __( 'Enter the API access of your %s account. Nothing else works until the courier can be reached.', 'bulcommerce' ), $profile->name() ) ) . '</p>';
		$this->form_open( $profile, 1 );
		echo '<div class="bulcom-fields">';
		foreach ( $profile->specific_fields() as $key => $spec ) {
			if ( empty( $spec['credential'] ) && 'environment' !== $key ) {
				continue; // only the access here; the rest is in the full settings
			}
			if ( 'select' === ( $spec['type'] ?? '' ) ) {
				$control = self::select( $profile, 'access', $key, (array) ( $spec['options'] ?? array() ) );
			} elseif ( 'password' === ( $spec['type'] ?? '' ) ) {
				$control = self::password( 'access', $key, '' !== (string) $profile->get( $key ) );
			} else {
				$control = self::text( $profile, 'access', $key, (string) ( $spec['placeholder'] ?? '' ) );
			}
			self::field( (string) $spec['label'], $control, (string) ( $spec['description'] ?? '' ) );
		}
		echo '</div>';
		echo '<div class="bulcom-savebar" style="margin-top:18px">';
		echo '<button class="bulcom-btn" name="do" value="save">' . esc_html__( 'Save and continue', 'bulcommerce' ) . '</button> ';
		echo '<button class="bulcom-btn bulcom-btn--ghost" name="do" value="test">' . esc_html__( 'Test connection', 'bulcommerce' ) . '</button>';
		echo '</div>';
		echo '</form>';
	}

	private function step_sender( CourierProfile $profile ): void {
		$has_profiles = $profile->supports( 'client_profiles' );
		echo '<h2>' . esc_html__( 'Sender', 'bulcommerce' ) . '</h2>';
		if ( ! $profile->supports( 'sender_contact' ) && ! $has_profiles ) {
			echo '<p class="bulcom-muted">' . esc_html( sprintf( /* translators: %s: courier */ __( '%s takes the sender from your contract, so there is nothing to enter here.', 'bulcommerce' ), $profile->name() ) ) . '</p>';
			echo '<div class="bulcom-savebar" style="margin-top:18px"><a class="bulcom-btn" href="' . esc_url( self::url( $profile, 3 ) ) . '">' . esc_html__( 'Continue', 'bulcommerce' ) . '</a> <a class="bulcom-btn bulcom-btn--ghost" href="' . esc_url( self::url( $profile, 1 ) ) . '">' . esc_html__( 'Back', 'bulcommerce' ) . '</a></div>';
			return;
		}
		$this->form_open( $profile, 2 );
		echo '<div class="bulcom-fields">';

		$from_profile = false;
		if ( $has_profiles ) {
			$profiles = $profile->client_profiles();
			$choices  = array( '' => $profiles ? __( '- choose a profile -', 'bulcommerce' ) : __( '- load the profiles first -', 'bulcommerce' ) );
			foreach ( $profiles as $candidate ) {
				$choices[ (string) $candidate['id'] ] = $candidate['name'] . ( $candidate['phones'] ? ' · ' . $candidate['phones'][0] : '' );
			}
			$load_url = wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_courier_profiles&return=wizard&courier=' . $profile->id() ), 'bulcom_courier_profiles_' . $profile->id() );
			$load     = '<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" href="' . esc_url( $load_url ) . '">' . esc_html( $profiles ? __( 'Reload from the courier', 'bulcommerce' ) : __( 'Load profiles from the courier', 'bulcommerce' ) ) . '</a>';
			echo '<div class="bulcom-field bulcom-field--wide"><span class="bulcom-field__label">' . esc_html__( 'Courier profile', 'bulcommerce' ) . '</span><div class="bulcom-inline-controls">' . self::select( $profile, 'sender', 'client_profile', $choices ) . $load . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
				. '<span class="bulcom-muted">' . esc_html__( 'Choose your contract profile (client number). Cash on delivery needs the sender to be a contract client - that is what the courier means by "the payer must be a contract or own client". The sender name and phone come from the profile and must match your courier account exactly.', 'bulcommerce' ) . '</span></div>';
			if ( ! $profiles ) {
				echo '<p class="bulcom-muted" style="margin:.2em 0 0">' . esc_html__( 'No profiles loaded yet. Press "Load profiles from the courier" (it needs the API access from the previous step), then choose one.', 'bulcommerce' ) . '</p>';
			}
			$from_profile = '' !== (string) $profile->get( 'client_profile' );
		}

		if ( $profile->supports( 'sender_contact' ) ) {
			$note = sprintf( /* translators: %s: courier */ __( 'From your profile at %s.', 'bulcommerce' ), $profile->name() );
			if ( $from_profile ) {
				self::field( __( 'Sender (company)', 'bulcommerce' ), '<input type="text" value="' . esc_attr( (string) $profile->get( 'sender_name' ) ) . '" readonly>', $note );
				self::field( __( 'Sender phone', 'bulcommerce' ), '<input type="text" value="' . esc_attr( (string) $profile->get( 'sender_phone' ) ) . '" readonly>', $note );
			} else {
				self::field( __( 'Sender (company)', 'bulcommerce' ), self::text( $profile, 'sender', 'sender_name', __( 'Your shop or company', 'bulcommerce' ) ) );
				if ( $profile->uses_sender_agent() ) {
					self::field( __( 'Authorised person', 'bulcommerce' ), self::text( $profile, 'sender', 'sender_agent' ), __( 'A contact person, required when the sender is a company.', 'bulcommerce' ) );
				}
				self::field( __( 'Sender phone', 'bulcommerce' ), self::text( $profile, 'sender', 'sender_phone', '0888 123 456', 'tel' ) );
			}
		}
		echo '</div>';
		self::nav( __( 'Save and continue', 'bulcommerce' ), 1, $profile );
		echo '</form>';
	}

	private function step_delivery( CourierProfile $profile ): void {
		echo '<h2>' . esc_html__( 'Delivery & payment', 'bulcommerce' ) . '</h2>';
		$this->form_open( $profile, 3 );
		if ( $profile->supports( 'receiver_pays' ) ) {
			// Asked as a question with its answers spelled out, not as a line in a list of fields: this
			// one decides whether the delivery is a line in the order at all, and a merchant who reads
			// past it finds out from a buyer. The wording is the setup helper's, so the two agree.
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
			if ( $profile->supports( 'receiver_fixed' ) ) {
				$choices['receiver_fixed'] = array(
					__( 'The customer pays a fixed price; I cover the rest', 'bulcommerce' ),
					__( 'The customer pays exactly the delivery price you set; the courier bills you the difference. This needs a third-party-payer agreement with the courier.', 'bulcommerce' ),
				);
			}
			$chosen = (string) $profile->get( 'payer' );
			$chosen = isset( $choices[ $chosen ] ) ? $chosen : 'receiver';
			echo '<h3 class="bulcom-choices__q">' . esc_html__( 'Who pays the delivery?', 'bulcommerce' ) . '</h3><div class="bulcom-choices">';
			foreach ( $choices as $value => [ $title, $desc ] ) {
				printf(
					'<label class="bulcom-choice"><input type="radio" name="delivery[payer]" value="%1$s"%2$s><span class="bulcom-choice__text"><span class="bulcom-choice__title">%3$s</span><span class="bulcom-choice__help">%4$s</span></span></label>',
					esc_attr( (string) $value ),
					checked( (string) $value, $chosen, false ),
					esc_html( $title ),
					esc_html( $desc )
				);
			}
			echo '</div>';
		} else {
			echo '<div class="bulcom-fields">';
			self::field( __( 'Courier fee paid by', 'bulcommerce' ), '<span class="bulcom-static">' . esc_html__( 'us (the sender)', 'bulcommerce' ) . '</span>' );
			echo '</div>';
		}

		$missing = self::methods_missing( $profile );
		echo '<div class="bulcom-toggles" style="margin-top:8px">';
		if ( $missing > 0 ) {
			echo '<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">' . esc_html( sprintf( /* translators: %s: courier */ __( 'Add %s to the "Bulgaria" delivery zone', 'bulcommerce' ), $profile->name() ) ) . '</span><span class="bulcom-toggle__help">' . esc_html__( 'So its methods are offered at the checkout. You set prices and coverage later in "Shipping zones".', 'bulcommerce' ) . '</span></span><input type="checkbox" class="bulcom-switch" name="add_methods" value="yes" checked></label>';
		} else {
			echo '<p class="bulcom-muted">' . esc_html( sprintf( /* translators: %s: courier */ __( '%s is already in the "Bulgaria" delivery zone.', 'bulcommerce' ), $profile->name() ) ) . '</p>';
		}
		echo '</div>';
		self::nav( __( 'Save and finish', 'bulcommerce' ), $profile->supports( 'sender_contact' ) ? 2 : 1, $profile );
		echo '</form>';
	}

	private function step_done( CourierProfile $profile ): void {
		echo '<div style="text-align:center;padding:8px 0">';
		echo '<div style="width:56px;height:56px;border-radius:50%;background:#e6f4ea;color:#1e8e3e;display:inline-flex;align-items:center;justify-content:center;margin-bottom:12px">' . Icon::svg( 'check', 28 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG.
		echo '<h2 style="margin:0 0 6px">' . esc_html( sprintf( /* translators: %s: courier */ __( '%s is set up', 'bulcommerce' ), $profile->name() ) ) . '</h2>';
		echo '<p class="bulcom-muted" style="max-width:520px;margin:0 auto 4px">' . esc_html__( 'The essentials are in place. There are more settings - parcels and dimensions, cash-on-delivery payout, label size, extra services and per-zone prices - that you can fine-tune anytime in the courier\'s settings.', 'bulcommerce' ) . '</p>';
		echo '</div>';
		echo '<div class="bulcom-savebar" style="margin-top:18px;justify-content:center">';
		echo '<a class="bulcom-btn" href="' . esc_url( AdminApp::url( CourierSettingsPage::SLUG, array( 'tab' => $profile->id() ) ) ) . '">' . esc_html__( 'Open the full settings', 'bulcommerce' ) . '</a> ';
		echo '<a class="bulcom-btn bulcom-btn--ghost" href="' . esc_url( AdminApp::url( CourierSettingsPage::SLUG ) ) . '">' . esc_html__( 'All couriers', 'bulcommerce' ) . '</a>';
		echo '</div>';
	}

	/* -------------------------------------------------------------- save */

	public function save(): void {
		AdminApp::guard();
		check_admin_referer( self::NONCE );
		$profile = CourierProfiles::all()[ sanitize_key( wp_unslash( $_POST['courier'] ?? '' ) ) ] ?? null;
		if ( ! $profile instanceof CourierProfile ) {
			AdminApp::back( CourierSettingsPage::SLUG );
		}
		$step = max( 1, min( self::STEPS, absint( $_POST['step'] ?? 1 ) ) );
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$next = $step;

		if ( 1 === $step ) {
			$changes = array();
			foreach ( $profile->specific_fields() as $key => $spec ) {
				if ( empty( $spec['credential'] ) && 'environment' !== $key ) {
					continue;
				}
				if ( ! isset( $_POST['access'][ $key ] ) ) {
					continue;
				}
				$value = trim( (string) wp_unslash( $_POST['access'][ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- stored via the option's own sanitize.
				if ( 'password' === ( $spec['type'] ?? '' ) && '' === $value ) {
					continue; // empty secret keeps the stored one
				}
				$changes[ $key ] = $value;
			}
			if ( $changes ) {
				CourierSettingsPage::store( $profile, $changes );
			}
			$profile = CourierProfiles::get( $profile->id() ); // re-read with the saved access
			if ( 'test' === $do ) {
				$result = SetupWizard::test( $profile );
				AdminApp::notice( $result['ok'] ? 'success' : 'error', $result['message'] );
			} else {
				$next = 2;
			}
		} elseif ( 2 === $step ) {
			$changes = array();
			foreach ( array( 'client_profile', 'sender_name', 'sender_agent', 'sender_phone' ) as $key ) {
				if ( isset( $_POST['sender'][ $key ] ) ) {
					$changes[ $key ] = sanitize_text_field( wp_unslash( $_POST['sender'][ $key ] ) );
				}
			}
			if ( $changes ) {
				// A chosen profile fills the sender: let the option's sanitize derive the name and phone from it.
				CourierSettingsPage::store( $profile, $changes );
			}
			$next = 3;
		} elseif ( 3 === $step ) {
			if ( isset( $_POST['delivery']['payer'] ) ) {
				CourierSettingsPage::store( $profile, array( 'payer' => sanitize_key( wp_unslash( $_POST['delivery']['payer'] ) ) ) );
			}
			$added = ! empty( $_POST['add_methods'] ) ? self::add_methods( $profile ) : 0;
			if ( $added > 0 ) {
				/* translators: %d: delivery methods */
				AdminApp::notice( 'success', sprintf( _n( '%d delivery method added to the "Bulgaria" zone.', '%d delivery methods added to the "Bulgaria" zone.', $added, 'bulcommerce' ), $added ) );
			}
			$next = 4;
		}

		// The wizard guides the order itself; drop the settings screen's carried-over warnings so a
		// half-filled step (e.g. the sender before its own step) does not flash out of turn.
		delete_transient( 'bulcom_admin_warnings_' . get_current_user_id() );
		wp_safe_redirect( self::url( $profile, $next ) );
		exit;
	}

	/* -------------------------------------------------------------- zone helpers */

	/** How many of the courier's methods are not yet in the "Bulgaria" zone. */
	private static function methods_missing( CourierProfile $profile ): int {
		$zone = SetupWizard::bulgaria_zone();
		$ids  = SetupWizard::method_ids( $profile );
		if ( ! $zone ) {
			return count( $ids );
		}
		$present = array_map( static fn( $m ) => (string) $m->id, $zone->get_shipping_methods() );
		return count( array_diff( $ids, $present ) );
	}

	/** Add this courier's methods to the "Bulgaria" zone (creating it if needed). */
	private static function add_methods( CourierProfile $profile ): int {
		$zone = SetupWizard::bulgaria_zone();
		if ( ! $zone ) {
			$zone = new \WC_Shipping_Zone();
			$zone->set_zone_name( __( 'Bulgaria', 'bulcommerce' ) );
			$zone->add_location( 'BG', 'country' );
			$zone->save();
		}
		$present = array_map( static fn( $m ) => (string) $m->id, $zone->get_shipping_methods() );
		$added   = 0;
		foreach ( SetupWizard::method_ids( $profile ) as $id ) {
			if ( in_array( $id, $present, true ) ) {
				continue;
			}
			$instance = (int) $zone->add_shipping_method( $id );
			if ( $instance ) {
				++$added;
				ZonesManager::title_method( $instance, $profile, $id );
				if ( str_ends_with( $id, '_locker' ) ) {
					ZonesManager::separate_lockers( $zone, $profile );
				}
			}
		}
		return $added;
	}
}

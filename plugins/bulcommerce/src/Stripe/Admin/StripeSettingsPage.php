<?php
/**
 * The Stripe add-on's own page inside BulCommerce (BulCommerce → Add-ons →
 * Card payments). It writes the same option the WooCommerce gateway reads
 * (woocommerce_bulcom_stripe_settings), so both places stay in step, and adds a
 * "Test connection" button that checks the keys against Stripe.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe\Admin;

use BulCommerce\Admin\AdminApp;
use BulCommerce\Admin\Icon;
use BulCommerce\Settings;
use BulCommerce\Stripe\StripeClient;
use BulCommerce\Stripe\StripeError;
use BulCommerce\Stripe\StripeSettings;
use BulCommerce\Stripe\StripeWebhook;

final class StripeSettingsPage {

	public const SLUG = 'bulcom-stripe';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 62 );
		add_action( 'admin_post_bulcom_stripe_save', array( $this, 'save' ) );
		add_action( 'wp_ajax_bulcom_stripe_test', array( $this, 'ajax_test' ) );
		add_action( 'wp_ajax_bulcom_stripe_reveal', array( $this, 'ajax_reveal' ) );
	}

	/** AJAX: return a saved secret so the merchant can see it behind the eye button. */
	public function ajax_reveal(): void {
		check_ajax_referer( 'bulcom_stripe_reveal' );
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'bulcommerce' ) ), 403 );
		}
		$field   = sanitize_key( wp_unslash( $_POST['field'] ?? '' ) );
		$allowed = array( 'test_secret_key', 'secret_key', 'test_webhook_secret', 'webhook_secret' );
		if ( ! in_array( $field, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown field.', 'bulcommerce' ) ), 400 );
		}
		wp_send_json_success( array( 'value' => (string) StripeSettings::get( $field ) ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Card payments (Stripe)', 'bulcommerce' ), __( 'Card payments (Stripe)', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	public static function url(): string {
		return AdminApp::url( self::SLUG );
	}

	/** Save the form into the gateway's option, keeping secrets that were left blank. */
	public function save(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_stripe_save' );
		$existing = StripeSettings::all();
		$post     = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized below.
		$text     = static fn( string $key ): string => trim( sanitize_text_field( (string) ( $post[ $key ] ?? '' ) ) );
		// A secret left blank keeps the stored one, so it need never be shown again.
		$secret   = static fn( string $key ) => '' === $text( $key ) ? (string) $existing[ $key ] : $text( $key );

		$values = array_merge(
			$existing,
			array(
				'enabled'              => Settings::ticked( $post['enabled'] ?? '' ) ? 'yes' : 'no',
				'testmode'             => Settings::ticked( $post['testmode'] ?? '' ) ? 'yes' : 'no',
				'title'                => $text( 'title' ),
				'description'          => trim( sanitize_textarea_field( (string) ( $post['description'] ?? '' ) ) ),
				'test_publishable_key' => $text( 'test_publishable_key' ),
				'test_secret_key'      => $secret( 'test_secret_key' ),
				'test_webhook_secret'  => $secret( 'test_webhook_secret' ),
				'publishable_key'      => $text( 'publishable_key' ),
				'secret_key'           => $secret( 'secret_key' ),
				'webhook_secret'       => $secret( 'webhook_secret' ),
				'saved_cards'          => Settings::ticked( $post['saved_cards'] ?? '' ) ? 'yes' : 'no',
				'payment_request'      => Settings::ticked( $post['payment_request'] ?? '' ) ? 'yes' : 'no',
				'link'                 => Settings::ticked( $post['link'] ?? '' ) ? 'yes' : 'no',
				'statement_descriptor' => $text( 'statement_descriptor' ),
			)
		);
		update_option( StripeSettings::OPTION, $values );

		if ( 'yes' === $values['enabled'] && ! StripeSettings::ready() ) {
			AdminApp::notice( 'error', __( 'Enter your Stripe keys for the current mode, then it can take payments.', 'bulcommerce' ) );
		} else {
			AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/** AJAX: check the keys against Stripe and report ok / invalid / unreachable. */
	public function ajax_test(): void {
		check_ajax_referer( 'bulcom_stripe_test' );
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'bulcommerce' ) ), 403 );
		}
		$key = trim( sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) );
		if ( '' === $key ) {
			$key = StripeSettings::secret_key(); // the field kept its saved value
		}
		if ( '' === $key ) {
			wp_send_json_success( array( 'status' => 'invalid', 'message' => __( 'Enter your secret key first.', 'bulcommerce' ) ) );
		}
		try {
			$account = StripeClient::for_key( $key )->account();
			$live    = ! empty( $account['charges_enabled'] ) ? __( 'ready to take payments', 'bulcommerce' ) : __( 'connected, but not yet activated for live charges', 'bulcommerce' );
			wp_send_json_success(
				array(
					'status'  => 'ok',
					/* translators: 1: account name or id, 2: account state */
					'message' => sprintf( __( 'Connected to Stripe: %1$s (%2$s).', 'bulcommerce' ), (string) ( $account['settings']['dashboard']['display_name'] ?? $account['id'] ?? '' ), $live ),
				)
			);
		} catch ( StripeError $e ) {
			$status = StripeError::CONFIG === $e->kind ? 'invalid' : ( StripeError::TRANSPORT === $e->kind ? 'unreachable' : 'invalid' );
			wp_send_json_success( array( 'status' => $status, 'message' => $e->getMessage() ) );
		}
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$s       = StripeSettings::all();
		$webhook = StripeWebhook::url();
		AdminApp::open( self::SLUG );
		?>
		<p style="margin:0 0 12px"><a href="<?php echo esc_url( AdminApp::url( \BulCommerce\Admin\AddonsPage::SLUG ) ); ?>">← <?php esc_html_e( 'Add-ons', 'bulcommerce' ); ?></a></p>
		<section class="bulcom-card">
			<h2 style="display:flex;align-items:center;gap:9px;font-size:17px">
				<span class="bulcom-addon__icon" aria-hidden="true"><?php echo Icon::svg( 'card', 19 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<?php esc_html_e( 'Card payments (Stripe)', 'bulcommerce' ); ?>
				<span class="bulcom-badge" style="background:#fef3c7;color:#92400e"><?php esc_html_e( 'Beta', 'bulcommerce' ); ?></span>
				<span class="bulcom-badge<?php echo StripeSettings::ready() ? ' bulcom-badge--green' : ''; ?>" style="margin-left:auto"><?php echo esc_html( StripeSettings::ready() ? __( 'On', 'bulcommerce' ) : __( 'Off', 'bulcommerce' ) ); ?></span>
			</h2>
			<p class="bulcom-muted" style="margin:4px 0 14px"><?php esc_html_e( 'Take card payments, Apple Pay, Google Pay and local methods through Stripe, on the classic and the block checkout. 3-D Secure is handled automatically.', 'bulcommerce' ); ?></p>
			<div class="notice notice-warning inline" style="margin:0 0 14px"><p><?php esc_html_e( 'This feature is in beta. Test it thoroughly with Stripe test keys before taking real payments, and please report anything that looks off.', 'bulcommerce' ); ?></p></div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-stripe-settings bulcom-form-settings">
				<?php wp_nonce_field( 'bulcom_stripe_save' ); ?>
				<input type="hidden" name="action" value="bulcom_stripe_save">

				<div class="bulcom-toggles">
					<label class="bulcom-toggle">
						<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Accept card payments', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Shows the card method at the checkout once your keys are in.', 'bulcommerce' ); ?></span></span>
						<input type="checkbox" class="bulcom-switch" name="enabled" value="1" <?php checked( 'yes', $s['enabled'] ); ?>>
					</label>
					<label class="bulcom-toggle">
						<span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Test mode', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Use your Stripe test keys - no real charge. Turn off to take real payments.', 'bulcommerce' ); ?></span></span>
						<input type="checkbox" class="bulcom-switch" name="testmode" value="1" <?php checked( 'yes', $s['testmode'] ); ?>>
					</label>
				</div>

				<div class="bulcom-fields" style="margin-top:14px">
					<div class="bulcom-field"><label for="bulcom-stripe-title"><?php esc_html_e( 'Title at the checkout', 'bulcommerce' ); ?></label><input type="text" id="bulcom-stripe-title" name="title" value="<?php echo esc_attr( '' !== $s['title'] ? $s['title'] : __( 'Credit or debit card', 'bulcommerce' ) ); ?>"></div>
					<div class="bulcom-field"><label for="bulcom-stripe-desc"><?php esc_html_e( 'Description at the checkout', 'bulcommerce' ); ?></label><input type="text" id="bulcom-stripe-desc" name="description" value="<?php echo esc_attr( $s['description'] ); ?>"></div>
				</div>

				<div class="bulcom-stripe-keys">
					<?php $this->keys_block( 'test', __( 'Test keys', 'bulcommerce' ), 'pk_test_…', 'sk_test_…', $s ); ?>
					<?php $this->keys_block( 'live', __( 'Live keys', 'bulcommerce' ), 'pk_live_…', 'sk_live_…', $s ); ?>
				</div>

				<section class="bulcom-subcard" style="margin-top:14px">
					<h3><?php esc_html_e( 'Webhook', 'bulcommerce' ); ?></h3>
					<p class="bulcom-muted" style="margin:0 0 8px"><?php esc_html_e( 'In your Stripe Dashboard add a webhook endpoint to the address below, subscribe it to payment_intent.succeeded, payment_intent.payment_failed, charge.refunded and charge.dispute.created, then paste its signing secret into the matching mode above.', 'bulcommerce' ); ?></p>
					<code style="display:block;padding:8px 10px;background:#f6f7f9;border-radius:6px;word-break:break-all"><?php echo esc_html( $webhook ); ?></code>
				</section>

				<section class="bulcom-subcard" style="margin-top:14px">
					<h3><?php esc_html_e( 'Options', 'bulcommerce' ); ?></h3>
					<div class="bulcom-toggles">
						<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Saved cards', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Let logged-in customers save a card for faster checkout. Cards are stored at Stripe, never on your site.', 'bulcommerce' ); ?></span></span><input type="checkbox" class="bulcom-switch" name="saved_cards" value="1" <?php checked( 'yes', $s['saved_cards'] ); ?>></label>
						<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Wallets and local methods', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Offer Apple Pay, Google Pay and eligible local methods.', 'bulcommerce' ); ?></span></span><input type="checkbox" class="bulcom-switch" name="payment_request" value="1" <?php checked( 'yes', $s['payment_request'] ); ?>></label>
						<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Stripe Link and wallets', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'On: Stripe\'s full payment field with Link\'s one-click "save your info" sign-up and eligible local methods. Off: a plain card field (number, expiry, CVC) with no Link form. Apple Pay and Google Pay are controlled by the Wallets toggle above, either way.', 'bulcommerce' ); ?></span></span><input type="checkbox" class="bulcom-switch" name="link" value="1" <?php checked( 'yes', $s['link'] ); ?>></label>
					</div>
					<div class="bulcom-field" style="margin-top:12px;max-width:320px"><label for="bulcom-stripe-descriptor"><?php esc_html_e( 'Statement descriptor', 'bulcommerce' ); ?></label><input type="text" id="bulcom-stripe-descriptor" name="statement_descriptor" value="<?php echo esc_attr( $s['statement_descriptor'] ); ?>" maxlength="22" placeholder="<?php esc_attr_e( 'e.g. MY SHOP', 'bulcommerce' ); ?>"><span class="bulcom-muted"><?php esc_html_e( 'What appears on the buyer\'s card statement (up to 22 characters). Empty = your Stripe default.', 'bulcommerce' ); ?></span></div>
				</section>

				<div class="bulcom-savebar" style="gap:10px">
					<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
					<button type="button" class="bulcom-btn bulcom-btn--soft" id="bulcom-stripe-test"><?php esc_html_e( 'Test connection', 'bulcommerce' ); ?></button>
					<span id="bulcom-stripe-test-result" style="display:inline-flex;align-items:center;gap:7px"></span>
				</div>
			</form>
		</section>
		<?php
		$this->test_script();
		$this->reveal_script();
		AdminApp::close();
	}

	/** The eye button next to a saved secret: fetch and show it, or hide it again. */
	private function reveal_script(): void {
		?>
		<script>
		( function () {
			document.querySelectorAll( '.bulcom-eye' ).forEach( function ( btn ) {
				var input = btn.parentNode.querySelector( 'input[data-bulcom-stripe-reveal]' );
				if ( ! input ) { return; }
				var revealed = null; // the value fetched from the server, to restore "leave empty to keep" on hide
				btn.addEventListener( 'click', function () {
					if ( 'password' !== input.type ) {
						// Hide again: if it still holds exactly the fetched secret (untouched), clear it so an
						// unchanged save keeps the stored key; otherwise keep what the merchant typed.
						if ( null !== revealed && input.value === revealed ) { input.value = ''; }
						input.type = 'password';
						return;
					}
					if ( '' !== input.value ) { input.type = 'text'; return; } // a freshly typed key: just show it
					var body = new URLSearchParams();
					body.append( 'action', 'bulcom_stripe_reveal' );
					body.append( '_wpnonce', input.getAttribute( 'data-bulcom-stripe-reveal-nonce' ) );
					body.append( 'field', input.getAttribute( 'data-bulcom-stripe-reveal' ) );
					fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
						.then( function ( r ) { return r.json(); } )
						.then( function ( res ) {
							if ( res && res.success && res.data && res.data.value ) {
								revealed = res.data.value;
								input.value = revealed;
								input.type = 'text';
							}
						} );
				} );
			} );
		} )();
		</script>
		<?php
	}

	/** One mode's key fields (publishable shown, secret and webhook secret kept when left blank). */
	private function keys_block( string $mode, string $title, string $pk_hint, string $sk_hint, array $s ): void {
		$pub    = 'test' === $mode ? 'test_publishable_key' : 'publishable_key';
		$sec    = 'test' === $mode ? 'test_secret_key' : 'secret_key';
		$hook   = 'test' === $mode ? 'test_webhook_secret' : 'webhook_secret';
		$saved  = static fn( string $key ): string => '' !== (string) $s[ $key ] ? __( 'saved - leave empty to keep', 'bulcommerce' ) : '';
		?>
		<section class="bulcom-subcard">
			<h3><?php echo esc_html( $title ); ?></h3>
			<div class="bulcom-fields">
				<div class="bulcom-field"><label><?php esc_html_e( 'Publishable key', 'bulcommerce' ); ?></label><input type="text" name="<?php echo esc_attr( $pub ); ?>" value="<?php echo esc_attr( $s[ $pub ] ); ?>" placeholder="<?php echo esc_attr( $pk_hint ); ?>"></div>
				<div class="bulcom-field"><label><?php esc_html_e( 'Secret key', 'bulcommerce' ); ?></label>
					<span style="position:relative;display:block">
						<input type="password" name="<?php echo esc_attr( $sec ); ?>" value="" placeholder="<?php echo esc_attr( '' !== (string) $s[ $sec ] ? $saved( $sec ) : $sk_hint ); ?>" autocomplete="off" style="width:100%;padding-right:38px" data-bulcom-stripe-reveal="<?php echo esc_attr( $sec ); ?>" data-bulcom-stripe-reveal-nonce="<?php echo esc_attr( wp_create_nonce( 'bulcom_stripe_reveal' ) ); ?>">
						<button type="button" class="bulcom-eye" aria-label="<?php esc_attr_e( 'Show the secret key', 'bulcommerce' ); ?>" title="<?php esc_attr_e( 'Show the secret key', 'bulcommerce' ); ?>" style="position:absolute;right:6px;top:50%;transform:translateY(-50%);background:none;border:0;cursor:pointer;padding:4px;line-height:0;color:#646970">
							<?php echo \BulCommerce\Admin\Icon::svg( 'eye', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?>
						</button>
					</span>
				</div>
				<div class="bulcom-field bulcom-field--wide"><label><?php esc_html_e( 'Webhook signing secret', 'bulcommerce' ); ?></label><input type="password" name="<?php echo esc_attr( $hook ); ?>" value="" placeholder="<?php echo esc_attr( '' !== (string) $s[ $hook ] ? $saved( $hook ) : 'whsec_…' ); ?>" autocomplete="off"></div>
			</div>
		</section>
		<?php
	}

	private function test_script(): void {
		$nonce = wp_create_nonce( 'bulcom_stripe_test' );
		?>
		<script>
		( function () {
			var btn = document.getElementById( 'bulcom-stripe-test' );
			var out = document.getElementById( 'bulcom-stripe-test-result' );
			if ( ! btn ) { return; }
			btn.addEventListener( 'click', function () {
				var testmode = document.querySelector( 'input[name="testmode"]' ).checked;
				var field = document.querySelector( 'input[name="' + ( testmode ? 'test_secret_key' : 'secret_key' ) + '"]' );
				out.textContent = <?php echo wp_json_encode( __( 'Checking…', 'bulcommerce' ) ); ?>;
				out.style.color = '#6b7280';
				var body = new URLSearchParams();
				body.append( 'action', 'bulcom_stripe_test' );
				body.append( '_ajax_nonce', <?php echo wp_json_encode( $nonce ); ?> );
				body.append( 'key', field ? field.value : '' );
				fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( res ) {
						var d = res && res.data ? res.data : {};
						var colors = { ok: '#1e8e3e', invalid: '#d63638', unreachable: '#d9910d' };
						out.style.color = colors[ d.status ] || '#d63638';
						out.textContent = ( d.status === 'ok' ? '✓ ' : '• ' ) + ( d.message || '' );
					} )
					.catch( function () {
						out.style.color = '#d63638';
						out.textContent = <?php echo wp_json_encode( __( 'The check could not be run.', 'bulcommerce' ) ); ?>;
					} );
			} );
		} )();
		</script>
		<?php
	}
}

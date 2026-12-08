<?php

defined( 'ABSPATH' ) || exit;

/**
 * The Affiliate Area: the [meow_affiliate_area] shortcode, where affiliates see their link, numbers, sales and
 * payouts, and where visitors apply when applications are open. Applying needs a WordPress account.
 */
class Meow_MWAFF_Area {

	private $core;
	private $notice = '';

	public function __construct( $core ) {
		$this->core = $core;
		add_shortcode( 'meow_affiliate_area', array( $this, 'render' ) );
		add_action( 'template_redirect', array( $this, 'handle_forms' ) );
	}

	public function handle_forms() {
		if ( ! is_user_logged_in() || empty( $_POST['mwaff_form'] ) || empty( $_POST['_wpnonce'] ) ) {
			return;
		}
		$form = sanitize_key( wp_unslash( $_POST['mwaff_form'] ) );
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'mwaff_' . $form ) ) {
			return;
		}
		$db        = $this->core->db;
		$user      = wp_get_current_user();
		$affiliate = $db->get_affiliate_by_user( $user->ID );
		$email     = isset( $_POST['payment_email'] ) ? sanitize_email( wp_unslash( $_POST['payment_email'] ) ) : '';

		if ( 'apply' === $form && ! $affiliate && $this->core->get_option( 'applications' ) ) {
			if ( $this->core->get_option( 'terms_page' ) && empty( $_POST['terms'] ) ) {
				$this->notice = __( 'Please accept the terms to apply.', 'meow-affiliates' );
				return;
			}
			$affiliate_id = $db->insert_affiliate( array(
				'user_id'       => $user->ID,
				'status'        => $this->core->get_option( 'approve' ) ? 'pending' : 'active',
				'payment_email' => $email ? $email : $user->user_email,
				'website'       => isset( $_POST['website'] ) ? esc_url_raw( wp_unslash( $_POST['website'] ) ) : '',
				'promotion'     => isset( $_POST['promotion'] ) ? sanitize_textarea_field( wp_unslash( $_POST['promotion'] ) ) : '',
			) );
			if ( $affiliate_id ) {
				do_action( 'mwaff_application', $affiliate_id );
			}
		} elseif ( 'settings' === $form && $affiliate ) {
			$db->update_affiliate( $affiliate->id, array(
				'payment_email' => $email ? $email : $affiliate->payment_email,
				'notify'        => empty( $_POST['notify'] ) ? 0 : 1,
			) );
		} else {
			return;
		}
		// Back to the same page with a plain GET, so a reload does not post the form again.
		wp_safe_redirect( add_query_arg( 'mwaff_saved', 1, wp_get_referer() ? wp_get_referer() : $this->core->area_url() ) );
		exit;
	}

	public function render() {
		wp_enqueue_style( 'mwaff-area', MWAFF_URL . 'app/area.css', array(), MWAFF_VERSION );
		ob_start();
		echo '<div class="mwaff-area">';
		if ( $this->notice ) {
			echo '<p class="mwaff-notice">' . esc_html( $this->notice ) . '</p>';
		}
		if ( ! is_user_logged_in() ) {
			$this->render_login();
		} else {
			$affiliate = $this->core->db->get_affiliate_by_user( get_current_user_id() );
			if ( ! $affiliate ) {
				$this->render_application();
			} elseif ( 'pending' === $affiliate->status ) {
				echo '<p class="mwaff-notice">' . esc_html__( 'Thank you! We received your application and will be in touch soon.', 'meow-affiliates' ) . '</p>';
			} elseif ( 'rejected' === $affiliate->status ) {
				echo '<p class="mwaff-notice">' . esc_html__( 'We are sorry, your application was not accepted.', 'meow-affiliates' ) . '</p>';
			} else {
				$this->render_dashboard( $affiliate );
			}
		}
		echo '</div>';
		return ob_get_clean();
	}

	private function render_login() {
		$open = $this->core->get_option( 'applications' );
		echo '<p>' . esc_html( $open ? __( 'Log in to see your affiliate numbers, or to apply to our affiliate program.', 'meow-affiliates' ) : __( 'Log in to see your affiliate numbers.', 'meow-affiliates' ) ) . '</p>';
		wp_login_form( array( 'redirect' => get_permalink() ) );
		if ( $open && get_option( 'users_can_register' ) ) {
			echo '<p><a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'No account yet? Create one first.', 'meow-affiliates' ) . '</a></p>';
		}
	}

	private function render_application() {
		if ( ! $this->core->get_option( 'applications' ) ) {
			echo '<p class="mwaff-notice">' . esc_html__( 'Our affiliate program is by invitation. Contact us if you would like to join.', 'meow-affiliates' ) . '</p>';
			return;
		}
		$user  = wp_get_current_user();
		$terms = (int) $this->core->get_option( 'terms_page' );
		?>
		<form method="post" class="mwaff-form">
			<?php wp_nonce_field( 'mwaff_apply' ); ?>
			<input type="hidden" name="mwaff_form" value="apply">
			<h3><?php esc_html_e( 'Become an affiliate', 'meow-affiliates' ); ?></h3>
			<p><label for="mwaff-website"><?php esc_html_e( 'Your website', 'meow-affiliates' ); ?></label>
				<input type="url" id="mwaff-website" name="website" value="<?php echo esc_attr( $user->user_url ); ?>"></p>
			<p><label for="mwaff-promotion"><?php esc_html_e( 'How will you promote us?', 'meow-affiliates' ); ?></label>
				<textarea id="mwaff-promotion" name="promotion" rows="4" required></textarea></p>
			<p><label for="mwaff-payment-email"><?php esc_html_e( 'Email to pay you (PayPal or similar)', 'meow-affiliates' ); ?></label>
				<input type="email" id="mwaff-payment-email" name="payment_email" value="<?php echo esc_attr( $user->user_email ); ?>" required></p>
			<?php if ( $terms ) : ?>
				<p><label class="mwaff-check"><input type="checkbox" name="terms" value="1" required>
					<?php
					/* translators: %s: link to the terms page. */
					echo wp_kses_post( sprintf( __( 'I agree to the %s.', 'meow-affiliates' ), '<a href="' . esc_url( get_permalink( $terms ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $terms ) ) . '</a>' ) );
					?>
				</label></p>
			<?php endif; ?>
			<p><button type="submit"><?php esc_html_e( 'Apply', 'meow-affiliates' ); ?></button></p>
		</form>
		<?php
	}

	private function render_dashboard( $affiliate ) {
		global $wpdb;
		$core    = $this->core;
		$id      = (int) $affiliate->id;
		$money   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(IF(status = 'unpaid', amount, 0)) unpaid, SUM(IF(status = 'paid', amount, 0)) paid, SUM(status IN ('unpaid', 'paid')) sales FROM %i WHERE affiliate_id = %d", $wpdb->mwaff_referrals, $id ) );
		$sales   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE affiliate_id = %d ORDER BY created DESC LIMIT 20", $wpdb->mwaff_referrals, $id ) );
		$payouts = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE affiliate_id = %d ORDER BY created DESC LIMIT 20", $wpdb->mwaff_payouts, $id ) );
		$visits  = (int) $affiliate->visits;
		$labels  = array( 'pending' => __( 'Pending', 'meow-affiliates' ), 'unpaid' => __( 'Not paid yet', 'meow-affiliates' ), 'paid' => __( 'Paid', 'meow-affiliates' ), 'rejected' => __( 'Rejected', 'meow-affiliates' ) );

		if ( 'paused' === $affiliate->status ) {
			echo '<p class="mwaff-notice">' . esc_html__( 'Your affiliate account is paused: your link does not earn commissions at the moment.', 'meow-affiliates' ) . '</p>';
		}
		?>
		<div class="mwaff-link">
			<label for="mwaff-url"><?php esc_html_e( 'Your link', 'meow-affiliates' ); ?></label>
			<input type="text" id="mwaff-url" readonly value="<?php echo esc_attr( $core->referral_url( $id ) ); ?>">
			<p>
				<?php
				/* translators: 1: the URL parameter with the affiliate's ID, like ?ref=12. 2: their commission rate, like 20%. */
				echo esc_html( sprintf( __( 'Add %1$s to the address of any page of this site to link to it. You earn %2$s on what your visitors buy.', 'meow-affiliates' ), '?' . $core->tracking->variable() . '=' . $id, $core->rate_label( $affiliate ) ) );
				?>
			</p>
		</div>
		<div class="mwaff-stats">
			<div><strong><?php echo esc_html( number_format_i18n( $visits ) ); ?></strong><span><?php esc_html_e( 'Visits', 'meow-affiliates' ); ?></span></div>
			<div><strong><?php echo esc_html( number_format_i18n( (int) $money->sales ) ); ?></strong><span><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></span></div>
			<div><strong><?php echo esc_html( $core->money( $money->unpaid ) ); ?></strong><span><?php esc_html_e( 'Not paid yet', 'meow-affiliates' ); ?></span></div>
			<div><strong><?php echo esc_html( $core->money( $money->paid ) ); ?></strong><span><?php esc_html_e( 'Paid so far', 'meow-affiliates' ); ?></span></div>
		</div>

		<h3><?php esc_html_e( 'Latest sales', 'meow-affiliates' ); ?></h3>
		<?php if ( ! $sales ) : ?>
			<p class="mwaff-empty"><?php esc_html_e( 'No sale yet.', 'meow-affiliates' ); ?></p>
		<?php else : ?>
		<table class="mwaff-table">
			<thead><tr><th><?php esc_html_e( 'Date', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'What', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Commission', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Status', 'meow-affiliates' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $sales as $sale ) : ?>
				<tr><td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $sale->created ) ); ?></td><td><?php echo esc_html( wp_trim_words( $sale->description, 10 ) ); ?></td><td class="num"><?php echo esc_html( $core->money( $sale->amount ) ); ?></td><td><span class="mwaff-status is-<?php echo esc_attr( $sale->status ); ?>"><?php echo esc_html( isset( $labels[ $sale->status ] ) ? $labels[ $sale->status ] : $sale->status ); ?></span></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Payouts', 'meow-affiliates' ); ?></h3>
		<?php if ( ! $payouts ) : ?>
			<p class="mwaff-empty"><?php esc_html_e( 'No payout yet.', 'meow-affiliates' ); ?></p>
		<?php else : ?>
		<table class="mwaff-table">
			<thead><tr><th><?php esc_html_e( 'Date', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Paid with', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Amount', 'meow-affiliates' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $payouts as $payout ) : ?>
				<tr><td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $payout->created ) ); ?></td><td><?php echo esc_html( number_format_i18n( (int) $payout->sales ) ); ?></td><td><?php echo esc_html( $payout->method ); ?></td><td class="num"><?php echo esc_html( $core->money( $payout->amount ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>

		<form method="post" class="mwaff-form">
			<?php wp_nonce_field( 'mwaff_settings' ); ?>
			<input type="hidden" name="mwaff_form" value="settings">
			<h3><?php esc_html_e( 'Your settings', 'meow-affiliates' ); ?></h3>
			<p><label for="mwaff-payment-email"><?php esc_html_e( 'Email to pay you (PayPal or similar)', 'meow-affiliates' ); ?></label>
				<input type="email" id="mwaff-payment-email" name="payment_email" value="<?php echo esc_attr( $core->db->email_of( $affiliate ) ); ?>" required></p>
			<p><label class="mwaff-check"><input type="checkbox" name="notify" value="1" <?php checked( (bool) $affiliate->notify ); ?>> <?php esc_html_e( 'Email me when I earn a commission', 'meow-affiliates' ); ?></label></p>
			<p><button type="submit"><?php esc_html_e( 'Save', 'meow-affiliates' ); ?></button></p>
		</form>
		<?php
	}
}

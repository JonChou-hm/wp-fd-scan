<?php
/**
 * Swish onboarding popup html
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$company_name        = get_option( 'wetail_swish_company_name' );
$organization_number = get_option( 'wetail_swish_organization_number' );
$email_contact       = get_option( 'wetail_swish_email_contact' );
$phone_contact       = get_option( 'wetail_swish_phone_contact' );
// Get payment settings
$payment_settings    = get_option( 'woocommerce_wetail_swish_settings' );
$northmill_client_id = $payment_settings[ 'northmill_client_id' ] ?? '';
$merchant_id         = $payment_settings[ 'merchant_id' ] ?? '';

?>

<div id="wetail-swish-onboarding-popup" class="wetail-swish-popup">
	<div class="wetail-swish-popup__inner">
		<div class="wetail-swish-popup__scroll">
			<div class="wetail-swish-popup__northmill-iframe"></div>
			<div class="wetail-swish-popup__content">
				<img src="<?php echo esc_url( URL . '/assets/images/swish/swish-onboarding.svg' ) ?>" alt="Swish"
				     class="wetail-swish-popup__logo">

				<h2 class="wetail-swish-popup__title"><?php _e( 'Onboarding Swish Payments', 'wetail-payments-swish' ); ?></h2>
				<p class="wetail-swish-popup__subtitle"><?php _e( 'Get your free license from Wetail to activate your Swish plugin.', 'wetail-payments-swish' ); ?></p>

				<form class="wetail-swish-popup__form wetail-swish-popup__form--onboarding" novalidate>
					<p class="wetail-swish-popup__field">
						<label class="wetail-swish-popup__label"
						       for="company_name"><?php _e( 'Company name', 'wetail-payments-swish' ); ?></label>
						<input class="wetail-swish-popup__input" type="text" id="company_name"
						       value="<?php echo esc_html( $company_name ); ?>" name="company_name" required>
						<span class="wetail-swish-popup__error-msg"></span>
					</p>
					<p class="wetail-swish-popup__field">
						<label class="wetail-swish-popup__label"
						       for="organization_number"><?php _e( 'Organization number', 'wetail-payments-swish' ); ?></label>
						<input class="wetail-swish-popup__input" type="text" id="organization_number" value="<?php echo esc_html( $organization_number ); ?>" required
						       name="organization_number">
						<span class="wetail-swish-popup__error-msg"></span>
					</p>
					<p class="wetail-swish-popup__field">
						<label class="wetail-swish-popup__label"
						       for="email_contact"><?php _e( 'Email contact person', 'wetail-payments-swish' ); ?></label>
						<input class="wetail-swish-popup__input" type="email" id="email_contact" value="<?php echo esc_html( $email_contact ); ?>" name="email_contact"
						       required>
						<small
							class="wetail-swish-popup__help"><?php _e( 'We might have to contact you for technical reasons', 'wetail-payments-swish' ); ?></small>
						<span class="wetail-swish-popup__error-msg"></span>
					</p>
					<p class="wetail-swish-popup__field">
						<label class="wetail-swish-popup__label"
						       for="phone_contact"><?php _e( 'Phone contact person', 'wetail-payments-swish' ); ?></label>
						<input class="wetail-swish-popup__input" type="tel" id="phone_contact" name="phone_contact" value="<?php echo esc_html( $phone_contact ); ?>"
						       required>
						<small
							class="wetail-swish-popup__help"><?php _e( 'We might have to contact you for technical reasons', 'wetail-payments-swish' ); ?></small>
						<span class="wetail-swish-popup__error-msg"></span>
					</p>
					<p class="wetail-swish-popup__field wetail-swish-popup__field--radio">
						<label>
							<input class="wetail-swish-popup__radio" type="radio" name="northmill_account" value="need"
							       checked>
							<?php _e( 'I need a Northmill account for the lowest Swish rates.', 'wetail-payments-swish' ); ?>
						</label>
						<label>
							<input class="wetail-swish-popup__radio" type="radio" name="northmill_account"
							       value="already_have">
							<?php _e( 'I already have a Northmill account', 'wetail-payments-swish' ); ?>
						</label>
					</p>
					<p class="wetail-swish-popup__actions">
						<button type="submit" class="button button-primary wetail-swish-popup__submit">
							<?php _e( 'Next step 1/2', 'wetail-payments-swish' ); ?>
							<span class="wetail-swish-popup__spinner">
								<span class="spin"></span>
							</span>
						</button>
					</p>
				</form>
				<form class="wetail-swish-popup__form wetail-swish-popup__form--northmill" novalidate>
					<p class="wetail-swish-popup__field" >
						<label class="wetail-swish-popup__label"
						       for="northmill_client_id"><?php _e( 'Northmill Swish contract ID', 'wetail-payments-swish' ); ?>
							<span tabindex="0"
							      title="<?php _e( 'The contract ID starts with B2B and is referred to as application ID in your welcome email. You can log in to the Northmill portal and download the Swish contract under Documents. The filename of the downloaded contract is your contract ID!', 'wetail-payments-swish' ); ?>"
							      class="wetail-swish-popup__tooltip wetail-tooltip"></span>
						</label>
						<input class="wetail-swish-popup__input" type="text" id="northmill_client_id" value="<?php echo esc_html( $northmill_client_id ); ?>"
						       name="northmill_client_id" required>
						<span class="wetail-swish-popup__error-msg"></span>
					</p>
					<p class="wetail-swish-popup__field">
						<label class="wetail-swish-popup__label"
						       for="merchant_id"><?php _e( 'Swish number', 'wetail-payments-swish' ); ?></label>
						<input class="wetail-swish-popup__input" type="text" id="merchant_id" value="<?php echo esc_html( $merchant_id ); ?>"
						       name="merchant_id" required>
						<span class="wetail-swish-popup__error-msg"></span>
					</p>
					<p class="wetail-swish-popup__actions">
						<button type="submit" class="button button-primary wetail-swish-popup__submit">
							<?php _e( 'Complete setup', 'wetail-payments-swish' ); ?>
							<span class="wetail-swish-popup__spinner">
								<span class="spin"></span>
							</span>
						</button>
					</p>
					<a style="display: none"
					   hidden="hidden"
					   target="_blank"
					   id="wetail_northmill_url"
					   aria-hidden="true"
					   href="<?php echo esc_url( Wetail_Payments_Swish_Admin::get_nortnmill_ref_url() ) ?>">Northmill url</a>
				</form>
			</div>
		</div>
	</div>
	<div class="wetail-swish-popup__footer">
		<div class="wetail-swish-popup__footer-left">
			<img src="<?php echo esc_url( URL . '/assets/images/logos/wetail.svg' ) ?>" alt="Wetail"
			     class="wetail-swish-popup__footer-logo">
			<span
				class="wetail-swish-popup__footer-text"><?php _e( 'in collaboration with', 'wetail-payments-swish' ); ?></span>
			<img src="<?php echo esc_url( URL . '/assets/images/logos/northmill-bank.svg' ) ?>" alt="Northmill Bank"
			     class="wetail-swish-popup__footer-logo">
		</div>
		<button id="wetail-swish-popup-close" class="wetail-swish-popup__close-btn">
			<?php _e( 'Close', 'wetail-payments-swish' ); ?>
		</button>
	</div>
</div>

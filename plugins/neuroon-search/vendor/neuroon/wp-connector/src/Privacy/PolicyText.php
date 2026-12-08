<?php

namespace Neuroon\Connector\Privacy;

defined( 'ABSPATH' ) || exit;

final class PolicyText {
	public function boot(): void {
		add_action( 'admin_init', array( $this, 'add' ), 10, 0 );
	}

	public function add(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( __( 'Neuroon', 'neuroon-connector' ), wp_kses_post( wpautop( implode( "\n\n", $this->paragraphs() ) ) ) );
	}

	public function paragraphs(): array {
		return array(
			__( 'When the store owner accepts sharing store data with Neuroon, this site sends Neuroon, which acts as a processor on the store owner\'s behalf, the data of orders (number, totals, discount, shipping and taxes, currency, date, payment method and status, billing and shipping countries, coupon codes, the campaign tags WooCommerce records, each order line with its product, quantity and amount, customer number, billing email and the anonymous visitor identifier when the visitor cookie exists), of refunds (number, amount, currency and date), of sign-ins (customer number, account email and the anonymous visitor identifier when the visitor cookie exists) and, once a day, the numbers of the orders it sent. Neuroon uses it to measure the results of searches and campaigns and, if the store has contracted Neuroon Mail, to send the messages the store owner configures.', 'neuroon-connector' ),
			__( 'The plugin sets two first-party cookies for 180 days, only if the store owner accepted the sharing and, when the site has a consent banner, the visitor allowed statistics: neuroon_vid, a random anonymous visitor identifier that links the searches of one browser, and neuroon_vid_at, the moment it was issued. They are deleted when the visitor withdraws the statistics consent or the store owner turns the sharing off.', 'neuroon-connector' ),
			__( 'Privacy requests made through WordPress (export and erasure of personal data) are relayed to Neuroon in the same request, and the receipt is shown in the confirmation.', 'neuroon-connector' ),
			__( 'If the store has contracted Neuroon Mail, customers of the store can receive the messages the store owner configures, and every message carries an unsubscribe link.', 'neuroon-connector' ),
			__( 'Past orders (the last 24 months, with their original dates) are sent only if the store owner asks for it from the Neuroon screen, slowly and with the option to pause or cancel the import.', 'neuroon-connector' ),
		);
	}
}

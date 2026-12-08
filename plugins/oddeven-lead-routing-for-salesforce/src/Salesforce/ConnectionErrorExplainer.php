<?php
/**
 * Turns a failed connection test into an instruction.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Says which specific thing is wrong with a connection, and what to do about it.
 *
 * Every one of these was earned. Connecting a real org for the first time took most of
 * a session and produced four distinct failures, none of which said anything useful:
 * Salesforce reports a username that does not resolve as "Enter a valid execution
 * user", and reports a flow enabled in only one of two places as `invalid_grant`.
 * Someone reading either of those goes looking in the wrong place.
 *
 * So the mapping is from what Salesforce said to *the next thing to click*, and the
 * order matters -- the more specific `error_description` is checked before the broader
 * error code, because "no client credentials user enabled" identifies one missing
 * field while `invalid_grant` covers half a dozen causes.
 *
 * Returns a headline and a body. The headline names the fault, the body names the fix.
 */
final class ConnectionErrorExplainer {

	/**
	 * Explain a failed verification.
	 *
	 * @param Result $failure Failed result from an auth provider.
	 * @return array{title: string, detail: string, local: bool}
	 */
	public static function explain( Result $failure ): array {
		$code        = $failure->get_error_code();
		$context     = $failure->get_context();
		$description = isset( $context['error_description'] ) && is_string( $context['error_description'] )
			? strtolower( $context['error_description'] )
			: '';

		// Refusals we make ourselves, before or despite Salesforce. Attributing these to
		// Salesforce would send somebody to check an org that was never asked, and for
		// session_missing and state_mismatch it was never even contacted. The product
		// rule is not to claim what we cannot know; claiming it of a third party is worse.
		$ours = array(
			'session_missing'          => __( 'This sign-in could not be matched to this browser.', 'oddeven-lead-routing-for-salesforce' ),
			'state_mismatch'           => __( 'This sign-in could not be matched to the one that started.', 'oddeven-lead-routing-for-salesforce' ),
			'redirect_not_allowed'     => __( 'That return address is not one Oddeven Lead Routing accepts.', 'oddeven-lead-routing-for-salesforce' ),
			'authorization_incomplete' => __( 'Salesforce returned without completing the sign-in.', 'oddeven-lead-routing-for-salesforce' ),
			'wrong_org'                => __( 'That sign-in was for a different Salesforce org.', 'oddeven-lead-routing-for-salesforce' ),
			'connection_unsaved'       => __( 'This connection has not been saved yet.', 'oddeven-lead-routing-for-salesforce' ),
		);

		if ( isset( $ours[ $code ] ) ) {
			return array(
				'title'  => __( 'Oddeven Lead Routing refused this sign-in.', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => $ours[ $code ],
				'local'  => true,
			);
		}

		// Checked first: it names one missing setting, where the code below covers many.
		if ( false !== strpos( $description, 'no client credentials user' ) ) {
			return array(
				'local'  => false,
				'title'  => __( 'The app has no Run As user.', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'In Salesforce: Setup → External Client App Manager → your app → Policies → Edit → OAuth Policies. Set "Run As" to a user allowed to create the records you want. It takes the Salesforce username, which usually ends in something like .integration — not the email address, even though they often look identical.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( false !== strpos( $description, 'user hasn' ) || false !== strpos( $description, 'not approved' ) ) {
			return array(
				'local'  => false,
				'title'  => __( 'The Run As user is not permitted to use this app.', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'On the Policies tab of the app, "Permitted Users" is set to admin-approved. Add the profile of that user, or a permission set they hold, to the app -- and check the permission set is actually assigned to them, which is a separate step.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		switch ( $code ) {
			case 'auth_invalid_client':
				return array(
					'local'  => false,
					'title'  => __( 'Salesforce did not recognise the consumer key or secret.', 'oddeven-lead-routing-for-salesforce' ),
					'detail' => __( 'Copy both again from Setup → External Client App Manager → your app → Settings → OAuth Settings → Consumer Key and Secret. Check there is no trailing space, and that the app belongs to the org this connection points at.', 'oddeven-lead-routing-for-salesforce' ),
				);

			case 'auth_flow_not_enabled':
				return array(
					'local'  => false,
					'title'  => __( 'The client credentials flow is not fully enabled.', 'oddeven-lead-routing-for-salesforce' ),
					'detail' => __( 'It has to be switched on in BOTH places, and being enabled in only one is the commonest cause of this: Settings → OAuth Settings → Enable Client Credentials Flow, and Policies → OAuth Policies → Enable Client Credentials Flow. Save each, reload the page to confirm it stuck, then wait a few minutes — Salesforce caches app changes, so an immediate retry can still fail.', 'oddeven-lead-routing-for-salesforce' ),
				);

			case 'connection_incomplete':
				return array(
					'local'  => false,
					'title'  => __( 'This connection is missing something it needs.', 'oddeven-lead-routing-for-salesforce' ),
					'detail' => __( 'The Salesforce address, the consumer key and the consumer secret all have to be filled in before a connection can be tested.', 'oddeven-lead-routing-for-salesforce' ),
				);

			case 'invalid_url':
				return array(
					'local'  => false,
					'title'  => __( 'That Salesforce address cannot be used.', 'oddeven-lead-routing-for-salesforce' ),
					'detail' => __( 'It should be your My Domain address, the one in the browser when you are signed in — https://yourcompany.my.salesforce.com. Not login.salesforce.com, and not the Lightning address ending .lightning.force.com.', 'oddeven-lead-routing-for-salesforce' ),
				);

			case 'http_transport_error':
				return array(
					'local'  => false,
					'title'  => __( 'Salesforce could not be reached from this site.', 'oddeven-lead-routing-for-salesforce' ),
					'detail' => __( 'The address may be wrong, or this server may not be allowed to make outbound connections. Check the address first; if it is right, your host will know whether outbound HTTPS is blocked.', 'oddeven-lead-routing-for-salesforce' ),
				);

			case 'auth_response_malformed':
				return array(
					'local'  => false,
					'title'  => __( 'Salesforce replied with something unexpected.', 'oddeven-lead-routing-for-salesforce' ),
					'detail' => __( 'This usually means the address points at something that is not a Salesforce org. Check the My Domain address.', 'oddeven-lead-routing-for-salesforce' ),
				);
		}

		return array(
			'local'  => false,
			'title'  => __( 'Salesforce refused the connection.', 'oddeven-lead-routing-for-salesforce' ),
			'detail' => '' !== $failure->get_error_message()
				? $failure->get_error_message()
				: __( 'No further detail was given.', 'oddeven-lead-routing-for-salesforce' ),
		);
	}
}

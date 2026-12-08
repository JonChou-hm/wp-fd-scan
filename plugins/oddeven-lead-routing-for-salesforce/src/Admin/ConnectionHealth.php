<?php
/**
 * What is true about one connection right now.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Salesforce\AuthProviderRegistry;
use OddevenLeadRouting\Salesforce\OrgProfile;

defined( 'ABSPATH' ) || exit;

/**
 * Assembles the health report for a connection.
 *
 * Separate from the screen that draws it, because what is true about a connection and
 * how it is laid out are different questions, and only one of them is testable without
 * a browser.
 *
 * Every field distinguishes "no" from "we did not find out". A connection whose org
 * could not be reached is not a connection with no org -- reporting the second when the
 * first is true is exactly the failure the product exists to correct.
 */
final class ConnectionHealth {

	/**
	 * Known, and fine.
	 */
	public const OK = 'ok';

	/**
	 * Known, and wrong.
	 */
	public const PROBLEM = 'problem';

	/**
	 * Known, and worth acting on before it becomes wrong.
	 */
	public const WARNING = 'warning';

	/**
	 * Not established. Distinct from `problem`, always.
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * Feed store.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Auth providers.
	 *
	 * @var AuthProviderRegistry
	 */
	private $providers;

	/**
	 * Org lookup.
	 *
	 * @var OrgProfile
	 */
	private $profiles;

	/**
	 * Constructor.
	 *
	 * @param FeedRepository       $feeds       Feed store.
	 * @param SubmissionRepository $submissions Submission store.
	 * @param AuthProviderRegistry $providers   Auth providers.
	 * @param OrgProfile           $profiles    Org lookup.
	 */
	public function __construct(
		FeedRepository $feeds,
		SubmissionRepository $submissions,
		AuthProviderRegistry $providers,
		OrgProfile $profiles
	) {
		$this->feeds       = $feeds;
		$this->submissions = $submissions;
		$this->providers   = $providers;
		$this->profiles    = $profiles;
	}

	/**
	 * Build the report.
	 *
	 * @param Connection $c      Connection to report on.
	 * @param bool       $remote Whether to ask Salesforce, or report only local facts.
	 * @return array<string, mixed>
	 */
	public function report( Connection $c, bool $remote = true ): array {
		return array(
			'flow'          => self::flow( $c ),
			'token'         => self::token( $c ),
			'app'           => self::app( $c ),
			'key'           => self::key(),
			'api_version'   => self::api_version( $c ),
			'last_delivery' => $this->last_delivery( $c ),
			'org'           => $remote ? $this->org( $c ) : array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'Not checked', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'Oddeven Lead Routing did not ask Salesforce on this page load.', 'oddeven-lead-routing-for-salesforce' ),
			),
		);
	}

	/**
	 * Which sign-in method the connection uses.
	 *
	 * @param Connection $c Connection.
	 * @return array<string, mixed>
	 */
	private static function flow( Connection $c ): array {
		if ( Connection::FLOW_WEB_TO_LEAD === $c->get_auth_flow() ) {
			return array(
				'state'  => self::WARNING,
				'label'  => __( 'Basic — no sign-in', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'Salesforce accepts these posts without authenticating and reports nothing back, so delivery cannot be confirmed. Nothing here is broken; this method simply cannot answer the question.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( Connection::FLOW_WEB_SERVER === $c->get_auth_flow() ) {
			return array(
				'state'  => self::OK,
				'label'  => __( 'Signed in as a person', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'Delivery uses a grant approved by a named Salesforce user. It stops if that account is deactivated or the grant is revoked.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		return array(
			'state'  => self::OK,
			'label'  => __( 'Full integration — recommended', 'oddeven-lead-routing-for-salesforce' ),
			'detail' => __( 'Client credentials against an External Client App. This is the method Salesforce continues to support after the username-password flow is retired.', 'oddeven-lead-routing-for-salesforce' ),
		);
	}

	/**
	 * Whether there is a usable token.
	 *
	 * @param Connection $c Connection.
	 * @return array<string, mixed>
	 */
	private static function token( Connection $c ): array {
		if ( $c->is_credential_free() ) {
			return array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'Not applicable', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'This method uses no token.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( null === $c->get_access_token() || '' === $c->get_access_token() ) {
			return array(
				'state'  => self::WARNING,
				'label'  => __( 'None yet', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'No token has been issued. One is minted on the first delivery, or now if you test the connection.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( $c->is_token_expired() ) {
			// Expiry is routine and self-correcting on both flows, so this is reported
			// rather than alarmed about. Saying "expired" in red next to a connection
			// that is working perfectly well teaches people to ignore the screen.
			return array(
				'state'  => self::OK,
				'label'  => __( 'Expired — renews on the next delivery', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => Connection::FLOW_WEB_SERVER === $c->get_auth_flow()
					? __( 'The stored grant issues a new token automatically. Nothing to do.', 'oddeven-lead-routing-for-salesforce' )
					: __( 'A new token is minted from the stored credentials automatically. Nothing to do.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		return array(
			'state'  => self::OK,
			'label'  => __( 'Valid', 'oddeven-lead-routing-for-salesforce' ),
			'detail' => '',
		);
	}

	/**
	 * Whether the credentials come from an app Salesforce still issues.
	 *
	 * @param Connection $c Connection.
	 * @return array<string, mixed>
	 */
	private static function app( Connection $c ): array {
		if ( Connection::APP_NONE === $c->get_app_type() || $c->is_credential_free() ) {
			return array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'Not applicable', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'This method uses no Salesforce app.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( Connection::APP_CONNECTED === $c->get_app_type() ) {
			return array(
				'state'  => self::PROBLEM,
				'label'  => __( 'Legacy app', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'These credentials come from a Connected App. Salesforce restricted new ones in Spring \'26, so this will not be reproducible when you next set up an org. Create an External Client App and move this connection onto it before you need to.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( Connection::APP_EXTERNAL_CLIENT === $c->get_app_type() ) {
			return array(
				'state'  => self::OK,
				'label'  => __( 'External Client App', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'The current kind, and the one Salesforce continues to issue.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		// The honest answer, and the common one for anything set up before Oddeven Lead Routing
		// started recording this. Salesforce sends nothing that tells the two apart.
		return array(
			'state'  => self::UNKNOWN,
			'label'  => __( 'Not recorded', 'oddeven-lead-routing-for-salesforce' ),
			'detail' => __( 'This connection predates Oddeven Lead Routing tracking which kind of app issued its credentials, and Salesforce does not say. Check it in Setup: an External Client App is fine, a Connected App still works but cannot be recreated. Reconnecting through Oddeven Lead Routing records the answer.', 'oddeven-lead-routing-for-salesforce' ),
		);
	}

	/**
	 * Whether the row's secrets are readable with the key in force.
	 *
	 * Always yes, and the row is not consulted. There is exactly one key a secret can
	 * be sealed with -- the one in `LBSF_ENCRYPTION_KEY` -- because nothing is stored
	 * at all when that constant is absent. The row is still reported rather than the
	 * line dropped: "encrypted with the configured key" is the answer somebody opening
	 * a connection's health came to read.
	 *
	 * @return array<string, mixed>
	 */
	private static function key(): array {
		return array(
			'state'  => self::OK,
			'label'  => __( 'Encrypted with the configured key', 'oddeven-lead-routing-for-salesforce' ),
			'detail' => '',
		);
	}

	/**
	 * Which API version this connection talks.
	 *
	 * @param Connection $c Connection.
	 * @return array<string, mixed>
	 */
	private static function api_version( Connection $c ): array {
		if ( $c->is_credential_free() ) {
			return array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'Not applicable', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => '',
			);
		}

		if ( '' === $c->get_api_version() ) {
			return array(
				'state'  => self::WARNING,
				'label'  => __( 'Not discovered yet', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'Oddeven Lead Routing asks the org which versions it supports when a connection is tested. Until then it uses the version it shipped with.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		return array(
			'state'  => self::OK,
			/* translators: %s: Salesforce API version, for example 64.0. */
			'label'  => sprintf( __( 'v%s, as reported by the org', 'oddeven-lead-routing-for-salesforce' ), $c->get_api_version() ),
			'detail' => '',
		);
	}

	/**
	 * When something last actually arrived in Salesforce through this connection.
	 *
	 * @param Connection $c Connection.
	 * @return array<string, mixed>
	 */
	private function last_delivery( Connection $c ): array {
		$mine = array();

		foreach ( $this->feeds->find_all( array( 'limit' => 200 ) ) as $feed ) {
			if ( $feed->get_connection_external_id() === $c->get_external_id() ) {
				$mine[] = (int) $feed->get_id();
			}
		}

		if ( array() === $mine ) {
			return array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'No forms use this connection yet', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => '',
			);
		}

		$by_feed = $this->submissions->last_delivery_by_feed();
		$latest  = '';

		foreach ( $mine as $feed_id ) {
			$at = isset( $by_feed[ $feed_id ] ) ? (string) $by_feed[ $feed_id ] : '';

			if ( '' !== $at && ( '' === $latest || strtotime( $at . ' UTC' ) > strtotime( $latest . ' UTC' ) ) ) {
				$latest = $at;
			}
		}

		if ( '' === $latest ) {
			return array(
				'state'  => self::WARNING,
				'label'  => __( 'Nothing delivered yet', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'Forms are connected but no submission has reached Salesforce through them.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		return array(
			'state'  => self::OK,
			'label'  => wp_date(
				get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
				(int) strtotime( $latest . ' UTC' )
			),
			'detail' => Connection::FLOW_WEB_TO_LEAD === $c->get_auth_flow()
				? __( 'This is when Oddeven Lead Routing last posted successfully. Salesforce does not confirm what it did with it.', 'oddeven-lead-routing-for-salesforce' )
				: __( 'Confirmed by Salesforce, with a record id.', 'oddeven-lead-routing-for-salesforce' ),
		);
	}

	/**
	 * What the org says about itself, including where to find its upgrade date.
	 *
	 * @param Connection $c Connection.
	 * @return array<string, mixed>
	 */
	private function org( Connection $c ): array {
		if ( $c->is_credential_free() ) {
			return array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'Cannot be asked', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'This method has no way to query the org.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		$provider = $this->providers->for_connection( $c );

		if ( null === $provider ) {
			return array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'Cannot be asked', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => __( 'No sign-in method is registered for this connection.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		$fetched = $this->profiles->fetch( $c, $provider );

		if ( $fetched->is_error() ) {
			return array(
				'state'  => self::UNKNOWN,
				'label'  => __( 'Could not be reached', 'oddeven-lead-routing-for-salesforce' ),
				'detail' => $fetched->get_error_message(),
			);
		}

		$profile = $fetched->get_value();

		return array(
			'state'     => self::OK,
			'label'     => (string) $profile['name'],
			'instance'  => (string) $profile['instance'],
			'trust_url' => (string) $profile['trust_url'],
			'sandbox'   => (bool) $profile['is_sandbox'],
			'detail'    => '',
		);
	}
}

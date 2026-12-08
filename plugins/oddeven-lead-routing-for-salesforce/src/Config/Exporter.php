<?php
/**
 * Configuration export.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Config;

use OddevenLeadRouting\Adapters\CustomFormRegistry;
use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\Security\EncryptionException;
use OddevenLeadRouting\Security\PortableSecret;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the connections and feeds on this site into versionable JSON.
 *
 * The audience is a consultant running the same integration across a dozen client
 * orgs, and the point is that the file goes in git. So it is ordered, it is stable
 * between runs when nothing changed, and it carries no row ids -- an auto-increment id
 * means nothing on the site it lands on, and a diff full of them is a diff nobody
 * reads.
 *
 * Secrets are excluded by default and that default is not a formality: a file that
 * usually contains a client secret is a file people stop being careful with. With
 * `$passphrase` supplied they are sealed under it via {@see PortableSecret} rather
 * than under the site key, which the destination does not have and must not.
 *
 * Access tokens are never exported under any option. They are short-lived, they are
 * bound to the org that issued them, and the destination mints its own.
 */
final class Exporter {

	/**
	 * Format identifier written into every export.
	 */
	public const FORMAT = 'oddeven-lead-routing/config';

	/**
	 * Format version. Bumped when a reader would misinterpret an older file.
	 */
	public const VERSION = 1;

	/**
	 * Connection store.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Feed store.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Declared custom forms.
	 *
	 * @var CustomFormRegistry
	 */
	private $custom_forms;

	/**
	 * Constructor.
	 *
	 * @param ConnectionRepository $connections  Connection store.
	 * @param FeedRepository       $feeds        Feed store.
	 * @param CustomFormRegistry   $custom_forms Declared custom forms.
	 */
	public function __construct( ConnectionRepository $connections, FeedRepository $feeds, CustomFormRegistry $custom_forms ) {
		$this->connections  = $connections;
		$this->feeds        = $feeds;
		$this->custom_forms = $custom_forms;
	}

	/**
	 * Build the export.
	 *
	 * @param string|null $passphrase Seal secrets under this, or null to omit them.
	 * @return Result Success value is the export as a nested array.
	 */
	public function export( ?string $passphrase = null ): Result {
		$connections = array();

		foreach ( $this->connections->find_all( array( 'limit' => 500 ) ) as $connection ) {
			$exported = $this->connection( $connection, $passphrase );

			if ( $exported->is_error() ) {
				return $exported;
			}

			$connections[] = $exported->get_value();
		}

		$feeds = array();

		foreach ( $this->feeds->find_all( array( 'limit' => 500 ) ) as $feed ) {
			$feeds[] = self::feed( $feed );
		}

		// Sorted by portable id so two exports of the same configuration produce the
		// same bytes. Row order is an implementation detail of the database and a diff
		// that moves when nothing changed is a diff people learn to skip.
		usort(
			$connections,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['external_id'], (string) $b['external_id'] );
			}
		);

		usort(
			$feeds,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['external_id'], (string) $b['external_id'] );
			}
		);

		// Custom form declarations travel with the feeds that point at them. A feed
		// arriving without one leaves the mapping editor offering no fields at all,
		// because a hand built form has no plugin to ask -- so the declaration is not
		// a nicety here, it is the only description of the form that exists.
		$custom_forms = array();

		foreach ( $this->custom_forms->all() as $form_id => $form ) {
			// Keyed `external_id` like everything else in the file. For a custom form
			// the portable id and the real id are the same string -- it is what the
			// site's own do_action call passes and what a feed's source_form_id
			// references -- but the file has one word for "the id that travels".
			$custom_forms[] = array(
				'external_id' => $form_id,
				'label'       => $form['label'],
				'fields'      => $form['fields'],
			);
		}

		return Result::ok(
			array(
				'format'       => self::FORMAT,
				'version'      => self::VERSION,
				'has_secrets'  => null !== $passphrase,
				'connections'  => $connections,
				'feeds'        => $feeds,
				'custom_forms' => $custom_forms,
			)
		);
	}

	/**
	 * One connection, without anything the destination should mint for itself.
	 *
	 * @param Connection  $c          Connection.
	 * @param string|null $passphrase Seal secrets under this, or null to omit them.
	 * @return Result Success value is the connection as an array.
	 */
	private function connection( Connection $c, ?string $passphrase ): Result {
		$row = array(
			'external_id'  => $c->get_external_id(),
			'label'        => $c->get_label(),
			'environment'  => $c->get_environment(),
			'instance_url' => $c->get_instance_url(),
			'api_version'  => $c->get_api_version(),
			'auth_flow'    => $c->get_auth_flow(),
			'app_type'     => $c->get_app_type(),
			'client_id'    => $c->get_client_id(),
			'org_id'       => (string) $c->get_org_id(),
			'notify_email' => (string) $c->get_notify_email(),
		);

		if ( null === $passphrase ) {
			return Result::ok( $row );
		}

		// find_all() does not decrypt, so the secret has to be fetched deliberately.
		// That distinction is load bearing and has caught this codebase before.
		$id = $c->get_id();

		if ( null === $id ) {
			return Result::ok( $row );
		}

		$loaded = $this->connections->get( $id );

		if ( $loaded->is_error() ) {
			return $loaded;
		}

		$full = $loaded->get_value();

		if ( ! $full instanceof Connection || '' === $full->get_client_secret() ) {
			return Result::ok( $row );
		}

		try {
			$row['client_secret_sealed'] = PortableSecret::seal( $full->get_client_secret(), $passphrase );
		} catch ( EncryptionException $e ) {
			return Result::fail(
				$e->getMessage(),
				__( 'The client secret could not be sealed for export, so nothing was written.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		return Result::ok( $row );
	}

	/**
	 * One feed.
	 *
	 * @param Feed $feed Feed.
	 * @return array<string, mixed>
	 */
	private static function feed( Feed $feed ): array {
		return array(
			'external_id'            => $feed->get_external_id(),
			'name'                   => $feed->get_name(),
			'source'                 => $feed->get_source(),
			'source_form_id'         => $feed->get_source_form_id(),
			'connection_external_id' => (string) $feed->get_connection_external_id(),
			'transport'              => $feed->get_transport(),
			'sobject'                => (string) $feed->get_sobject(),
			'org_id'                 => (string) $feed->get_org_id(),
			'mapping'                => $feed->get_mapping(),
			'conditions'             => $feed->get_conditions(),
			'options'                => $feed->get_options(),
			'is_active'              => $feed->is_active(),
		);
	}

	/**
	 * Render an export as the JSON that goes in the file.
	 *
	 * Pretty-printed and with slashes left alone, because the reader is a person
	 * looking at a diff.
	 *
	 * @param array<string, mixed> $export Export payload.
	 * @return string
	 */
	public static function to_json( array $export ): string {
		return (string) wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}

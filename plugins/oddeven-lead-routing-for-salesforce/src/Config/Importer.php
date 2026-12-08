<?php
/**
 * Configuration import.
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
 * Applies an exported configuration to this site.
 *
 * Three properties, all of them load bearing for the deploy-across-environments case
 * this exists to serve:
 *
 * - **Idempotent.** Matching is by portable id, so importing the same file twice makes
 *   the same site. Matching by name would make renaming a feed create a duplicate on
 *   the next deploy, which is the failure mode that makes people stop trusting the
 *   tool.
 * - **Dry run first.** `plan()` returns exactly what `apply()` would do, computed the
 *   same way, so the preview cannot drift from the action. A preview produced by
 *   different code from the thing it previews is a lie waiting to happen.
 * - **Connection references can be remapped.** The same feed JSON deploys to dev,
 *   staging and production by pointing its connection reference at whatever that
 *   environment calls its org.
 *
 * Imported feeds arrive **inactive and in test mode** unless the caller says
 * otherwise, for the reason the CSV importer already established: a config file
 * landing on a live site must not start sending before somebody has looked at it.
 */
final class Importer {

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
	 * Read and validate a file's contents.
	 *
	 * @param string $json Raw file contents.
	 * @return Result Success value is the decoded export.
	 */
	public function parse( string $json ): Result {
		$decoded = json_decode( $json, true );

		if ( ! is_array( $decoded ) ) {
			return Result::fail(
				'config_not_json',
				__( 'That file is not valid JSON, so nothing was read from it.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( ! isset( $decoded['format'] ) || Exporter::FORMAT !== $decoded['format'] ) {
			return Result::fail(
				'config_not_oddeven-lead-routing',
				__( 'That file is JSON but not a Oddeven Lead Routing configuration export.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$version = isset( $decoded['version'] ) ? (int) $decoded['version'] : 0;

		if ( $version > Exporter::VERSION ) {
			return Result::fail(
				'config_too_new',
				sprintf(
					/* translators: 1: file format version, 2: supported version. */
					__( 'That file is version %1$d and this Oddeven Lead Routing understands up to version %2$d. Update the plugin before importing it.', 'oddeven-lead-routing-for-salesforce' ),
					$version,
					Exporter::VERSION
				)
			);
		}

		return Result::ok(
			array(
				'connections'  => isset( $decoded['connections'] ) && is_array( $decoded['connections'] ) ? $decoded['connections'] : array(),
				'feeds'        => isset( $decoded['feeds'] ) && is_array( $decoded['feeds'] ) ? $decoded['feeds'] : array(),
				// Absent in files written before custom forms existed, which import
				// exactly as they always did.
				'custom_forms' => isset( $decoded['custom_forms'] ) && is_array( $decoded['custom_forms'] ) ? $decoded['custom_forms'] : array(),
				'has_secrets'  => ! empty( $decoded['has_secrets'] ),
			)
		);
	}

	/**
	 * Work out what importing would do, without doing it.
	 *
	 * @param array<string, mixed>  $export  Parsed export.
	 * @param array<string, string> $remap   Connection id remapping, from => to.
	 * @return Result Success value is a plan: a list of actions with reasons.
	 */
	public function plan( array $export, array $remap = array() ): Result {
		$existing_connections = $this->connections_by_external_id();
		$existing_feeds       = $this->feeds_by_external_id();

		$plan     = array();
		$problems = array();

		foreach ( self::rows( $export, 'connections' ) as $row ) {
			$external_id = isset( $row['external_id'] ) ? (string) $row['external_id'] : '';

			if ( '' === $external_id ) {
				$problems[] = __( 'A connection in the file has no portable id, so it cannot be matched or created.', 'oddeven-lead-routing-for-salesforce' );

				continue;
			}

			$plan[] = array(
				'kind'   => 'connection',
				'id'     => $external_id,
				'label'  => isset( $row['label'] ) ? (string) $row['label'] : $external_id,
				'action' => isset( $existing_connections[ $external_id ] ) ? 'update' : 'create',
			);
		}

		foreach ( self::rows( $export, 'feeds' ) as $row ) {
			$external_id = isset( $row['external_id'] ) ? (string) $row['external_id'] : '';

			if ( '' === $external_id ) {
				$problems[] = __( 'A feed in the file has no portable id, so it cannot be matched or created.', 'oddeven-lead-routing-for-salesforce' );

				continue;
			}

			$wanted = self::remapped( isset( $row['connection_external_id'] ) ? (string) $row['connection_external_id'] : '', $remap );

			$entry = array(
				'kind'   => 'feed',
				'id'     => $external_id,
				'label'  => isset( $row['name'] ) ? (string) $row['name'] : $external_id,
				'action' => isset( $existing_feeds[ $external_id ] ) ? 'update' : 'create',
			);

			// A feed naming a connection that will not exist here is a warning and not
			// a refusal: the administrator may be about to create it, and blocking the
			// whole import over one dangling reference is worse than importing a feed
			// that is inactive anyway.
			if ( '' !== $wanted && ! isset( $existing_connections[ $wanted ] ) && ! self::in_export( $export, $wanted ) ) {
				$entry['warning'] = sprintf(
					/* translators: %s: connection portable id. */
					__( 'names a Salesforce connection (%s) that does not exist here and is not in the file', 'oddeven-lead-routing-for-salesforce' ),
					$wanted
				);
			}

			$plan[] = $entry;
		}

		$declared = $this->custom_forms->all();

		foreach ( self::rows( $export, 'custom_forms' ) as $row ) {
			$form_id = (string) $row['external_id'];

			if ( ! CustomFormRegistry::is_valid_key( $form_id ) ) {
				$problems[] = __( 'A custom form in the file has no usable id, so it cannot be matched or created.', 'oddeven-lead-routing-for-salesforce' );

				continue;
			}

			$plan[] = array(
				'kind'   => 'custom_form',
				'id'     => $form_id,
				'label'  => isset( $row['label'] ) && '' !== (string) $row['label'] ? (string) $row['label'] : $form_id,
				'action' => isset( $declared[ $form_id ] ) ? 'update' : 'create',
			);
		}

		return Result::ok(
			array(
				'actions'  => $plan,
				'problems' => $problems,
			)
		);
	}

	/**
	 * Apply an export to this site.
	 *
	 * @param array<string, mixed>  $export     Parsed export.
	 * @param array<string, string> $remap      Connection id remapping, from => to.
	 * @param string|null           $passphrase Passphrase for sealed secrets.
	 * @param bool                  $activate   Import feeds live rather than inactive.
	 * @return Result Success value is a summary of what was written.
	 */
	public function apply( array $export, array $remap = array(), ?string $passphrase = null, bool $activate = false ): Result {
		$planned = $this->plan( $export, $remap );

		if ( $planned->is_error() ) {
			return $planned;
		}

		$plan = $planned->get_value();

		// A partial import leaves a site in a state nobody described, so a problem
		// refuses the whole file rather than writing the good half of it.
		if ( array() !== $plan['problems'] ) {
			return Result::fail(
				'config_invalid',
				implode( ' ', $plan['problems'] )
			);
		}

		$existing_connections = $this->connections_by_external_id();
		$existing_feeds       = $this->feeds_by_external_id();

		$written = array(
			'connections'  => 0,
			'feeds'        => 0,
			'custom_forms' => 0,
		);

		// Before the feeds, so a feed that lands on a custom form finds the form
		// already described rather than being the thing that describes it.
		foreach ( self::rows( $export, 'custom_forms' ) as $row ) {
			$fields = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();

			$saved = $this->custom_forms->save(
				(string) $row['external_id'],
				isset( $row['label'] ) ? (string) $row['label'] : '',
				$fields
			);

			if ( $saved->is_error() ) {
				return $saved;
			}

			++$written['custom_forms'];
		}

		foreach ( self::rows( $export, 'connections' ) as $row ) {
			$saved = $this->save_connection( $row, $existing_connections, $passphrase );

			if ( $saved->is_error() ) {
				return $saved;
			}

			++$written['connections'];
		}

		foreach ( self::rows( $export, 'feeds' ) as $row ) {
			$saved = $this->save_feed( $row, $existing_feeds, $remap, $activate );

			if ( $saved->is_error() ) {
				return $saved;
			}

			++$written['feeds'];
		}

		return Result::ok( $written );
	}

	/**
	 * Write one connection.
	 *
	 * @param array<string, mixed>      $row        Exported connection.
	 * @param array<string, Connection> $existing   Connections already here.
	 * @param string|null               $passphrase Passphrase for sealed secrets.
	 * @return Result
	 */
	private function save_connection( array $row, array $existing, ?string $passphrase ): Result {
		$external_id = (string) $row['external_id'];
		$current     = $existing[ $external_id ] ?? null;

		$attributes = array(
			'external_id'  => $external_id,
			'label'        => isset( $row['label'] ) ? (string) $row['label'] : '',
			'environment'  => isset( $row['environment'] ) ? (string) $row['environment'] : Connection::ENVIRONMENT_PRODUCTION,
			'instance_url' => isset( $row['instance_url'] ) ? (string) $row['instance_url'] : '',
			'api_version'  => isset( $row['api_version'] ) ? (string) $row['api_version'] : '',
			'auth_flow'    => isset( $row['auth_flow'] ) ? (string) $row['auth_flow'] : Connection::FLOW_CLIENT_CREDENTIALS,
			'app_type'     => isset( $row['app_type'] ) ? (string) $row['app_type'] : Connection::APP_UNKNOWN,
			'client_id'    => isset( $row['client_id'] ) ? (string) $row['client_id'] : '',
			'org_id'       => isset( $row['org_id'] ) ? (string) $row['org_id'] : '',
			'notify_email' => isset( $row['notify_email'] ) ? (string) $row['notify_email'] : '',
			'status'       => Connection::STATUS_UNVERIFIED,
		);

		if ( null !== $current ) {
			$attributes['id']         = $current->get_id();
			$attributes['created_at'] = $current->get_created_at();

			// An import must not silently blank a working secret. The file either
			// carries one or it does not; where it does not, what is here stays.
			$stored = $this->connections->get( (int) $current->get_id() );

			if ( $stored->is_ok() && $stored->get_value() instanceof Connection ) {
				$attributes['client_secret'] = $stored->get_value()->get_client_secret();
			}
		}

		if ( isset( $row['client_secret_sealed'] ) && is_string( $row['client_secret_sealed'] ) ) {
			if ( null === $passphrase ) {
				return Result::fail(
					'config_passphrase_required',
					__( 'This file carries sealed Salesforce secrets and no passphrase was supplied, so nothing was imported.', 'oddeven-lead-routing-for-salesforce' )
				);
			}

			try {
				$attributes['client_secret'] = PortableSecret::open( (string) $row['client_secret_sealed'], $passphrase );
			} catch ( EncryptionException $e ) {
				return Result::fail(
					'config_passphrase_wrong',
					__( 'The sealed secrets in this file could not be opened with that passphrase, so nothing was imported.', 'oddeven-lead-routing-for-salesforce' )
				);
			}
		}

		return $this->connections->save( new Connection( $attributes ) );
	}

	/**
	 * Write one feed.
	 *
	 * @param array<string, mixed>  $row      Exported feed.
	 * @param array<string, Feed>   $existing Feeds already here.
	 * @param array<string, string> $remap    Connection id remapping.
	 * @param bool                  $activate Import live rather than inactive.
	 * @return Result
	 */
	private function save_feed( array $row, array $existing, array $remap, bool $activate ): Result {
		$external_id = (string) $row['external_id'];
		$current     = $existing[ $external_id ] ?? null;

		$options = isset( $row['options'] ) && is_array( $row['options'] ) ? $row['options'] : array();

		if ( ! $activate ) {
			$options['test_mode'] = true;
		}

		$attributes = array(
			'external_id'            => $external_id,
			'name'                   => isset( $row['name'] ) ? (string) $row['name'] : '',
			'source'                 => isset( $row['source'] ) ? (string) $row['source'] : '',
			'source_form_id'         => isset( $row['source_form_id'] ) ? (string) $row['source_form_id'] : '',
			'connection_external_id' => self::remapped(
				isset( $row['connection_external_id'] ) ? (string) $row['connection_external_id'] : '',
				$remap
			),
			'transport'              => isset( $row['transport'] ) ? (string) $row['transport'] : Feed::TRANSPORT_REST,
			'sobject'                => isset( $row['sobject'] ) ? (string) $row['sobject'] : '',
			'org_id'                 => isset( $row['org_id'] ) ? (string) $row['org_id'] : '',
			'mapping'                => isset( $row['mapping'] ) && is_array( $row['mapping'] ) ? $row['mapping'] : array(),
			'conditions'             => isset( $row['conditions'] ) && is_array( $row['conditions'] ) ? $row['conditions'] : array(),
			'options'                => $options,
			'is_active'              => $activate && ! empty( $row['is_active'] ),
		);

		if ( null !== $current ) {
			$attributes['id']         = $current->get_id();
			$attributes['created_at'] = $current->get_created_at();
		}

		return $this->feeds->save( new Feed( $attributes ) );
	}

	/**
	 * Connections on this site, keyed by portable id.
	 *
	 * @return array<string, Connection>
	 */
	private function connections_by_external_id(): array {
		$by_id = array();

		foreach ( $this->connections->find_all( array( 'limit' => 500 ) ) as $connection ) {
			$by_id[ $connection->get_external_id() ] = $connection;
		}

		return $by_id;
	}

	/**
	 * Feeds on this site, keyed by portable id.
	 *
	 * @return array<string, Feed>
	 */
	private function feeds_by_external_id(): array {
		$by_id = array();

		foreach ( $this->feeds->find_all( array( 'limit' => 500 ) ) as $feed ) {
			if ( '' !== $feed->get_external_id() ) {
				$by_id[ $feed->get_external_id() ] = $feed;
			}
		}

		return $by_id;
	}

	/**
	 * Rows of one kind from an export.
	 *
	 * @param array<string, mixed> $export Parsed export.
	 * @param string               $kind   `connections` or `feeds`.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( array $export, string $kind ): array {
		$rows = isset( $export[ $kind ] ) && is_array( $export[ $kind ] ) ? $export[ $kind ] : array();
		$out  = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['external_id'] ) && '' !== (string) $row['external_id'] ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * Apply the connection remapping to one reference.
	 *
	 * @param string                $reference Connection portable id from the file.
	 * @param array<string, string> $remap     Remapping, from => to.
	 * @return string
	 */
	private static function remapped( string $reference, array $remap ): string {
		return isset( $remap[ $reference ] ) ? (string) $remap[ $reference ] : $reference;
	}

	/**
	 * Whether the file itself will create a given connection.
	 *
	 * @param array<string, mixed> $export      Parsed export.
	 * @param string               $external_id Connection portable id.
	 * @return bool
	 */
	private static function in_export( array $export, string $external_id ): bool {
		foreach ( self::rows( $export, 'connections' ) as $row ) {
			if ( (string) $row['external_id'] === $external_id ) {
				return true;
			}
		}

		return false;
	}
}

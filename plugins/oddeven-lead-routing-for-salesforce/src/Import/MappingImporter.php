<?php
/**
 * Turns a parsed mapping file into feeds.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Import;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\Salesforce\TransportRegistry;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves a parsed mapping file against this site, and writes the feeds.
 *
 * Split from {@see MappingCsv} because parsing a file and reconciling it with a
 * particular WordPress install are different jobs with different failure modes. A
 * file can be perfectly well formed and still name a connection that does not exist
 * here, or a form plugin that is not installed.
 *
 * Two rules govern everything below, and both exist because this runs against a live
 * site during a cutover:
 *
 * - **Preview before writing.** {@see self::plan()} resolves everything and reports
 *   what would happen without touching the database. Nothing is written until
 *   {@see self::import()} is called with a plan the administrator has seen.
 * - **Imported feeds arrive switched off, and in Test Mode.** Inactive because
 *   activation is a decision; in Test Mode because the first thing anyone should do
 *   with an imported mapping is watch what it *would* send. A feed that started
 *   delivering the moment it was imported would make an import an irreversible act.
 */
final class MappingImporter {

	/**
	 * Feed store.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Connection store.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Transports that exist on this install.
	 *
	 * @var TransportRegistry
	 */
	private $transports;

	/**
	 * Form adapter ids registered on this install.
	 *
	 * @var array<int, string>
	 */
	private $adapter_ids;

	/**
	 * Constructor.
	 *
	 * @param FeedRepository       $feeds       Feed store.
	 * @param ConnectionRepository $connections Connection store.
	 * @param TransportRegistry    $transports  Transport registry.
	 * @param array<int, string>   $adapter_ids Registered form adapter ids.
	 */
	public function __construct(
		FeedRepository $feeds,
		ConnectionRepository $connections,
		TransportRegistry $transports,
		array $adapter_ids
	) {
		$this->feeds       = $feeds;
		$this->connections = $connections;
		$this->transports  = $transports;
		$this->adapter_ids = $adapter_ids;
	}

	/**
	 * Work out what importing this file would do, without doing it.
	 *
	 * @param MappingCsv $parsed Parsed file.
	 * @return array<string, mixed> Plan with `feeds`, `problems` and `warnings`.
	 */
	public function plan( MappingCsv $parsed ): array {
		$plan = array(
			'feeds'    => array(),
			'problems' => $parsed->get_problems(),
			'warnings' => array(),
			'rows'     => $parsed->get_row_count(),
			'mappings' => $parsed->get_mapping_count(),
		);

		$existing = array();

		foreach ( $this->feeds->find_all() as $feed ) {
			$existing[ strtolower( $feed->get_name() ) ] = (int) $feed->get_id();
		}

		foreach ( $parsed->get_feeds() as $name => $definition ) {
			$entry = array(
				'name'       => (string) $name,
				'sobject'    => (string) ( $definition['sobject'] ?? '' ),
				'transport'  => (string) ( $definition['transport'] ?? '' ),
				'form'       => (string) ( $definition['source'] ?? '' ) . ' #' . (string) ( $definition['source_form_id'] ?? '' ),
				'mappings'   => count( is_array( $definition['mapping'] ?? null ) ? $definition['mapping'] : array() ),
				'connection' => (string) ( $definition['connection_external_id'] ?? '' ),
				'action'     => isset( $existing[ strtolower( (string) $name ) ] ) ? 'replace' : 'create',
			);

			$plan['warnings'] = array_merge( $plan['warnings'], $this->check( $definition, (string) $name ) );
			$plan['feeds'][]  = $entry;
		}

		return $plan;
	}

	/**
	 * Write the feeds.
	 *
	 * Refuses outright if the file had any parse problem. A partial import during a
	 * cutover leaves a site in a state nobody described, and the administrator would
	 * have to work out which half arrived.
	 *
	 * @param MappingCsv $parsed Parsed file.
	 * @return Result Success value is an array of imported feed names.
	 */
	public function import( MappingCsv $parsed ): Result {
		if ( ! $parsed->is_importable() ) {
			return Result::fail(
				'import_not_clean',
				__( 'This file has problems that must be fixed first. Nothing was imported.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'problems' => $parsed->get_problems() )
			);
		}

		$existing = array();

		foreach ( $this->feeds->find_all() as $feed ) {
			$existing[ strtolower( $feed->get_name() ) ] = $feed;
		}

		$imported = array();

		foreach ( $parsed->get_feeds() as $name => $definition ) {
			$attributes = array(
				'name'                   => (string) $name,
				'source'                 => (string) ( $definition['source'] ?? '' ),
				'source_form_id'         => (string) ( $definition['source_form_id'] ?? '' ),
				'connection_external_id' => $this->resolve_connection( (string) ( $definition['connection_external_id'] ?? '' ) ),
				'transport'              => (string) ( $definition['transport'] ?? Feed::TRANSPORT_REST ),
				'sobject'                => (string) ( $definition['sobject'] ?? '' ),
				'org_id'                 => (string) ( $definition['org_id'] ?? '' ),
				'mapping'                => is_array( $definition['mapping'] ?? null ) ? $definition['mapping'] : array(),
				'conditions'             => array(),

				// Both deliberate. See the class docblock: an import must not be an
				// irreversible act, and the first thing to do with an imported mapping
				// is watch what it would send.
				'is_active'              => false,
				'options'                => array( 'test_mode' => true ),
			);

			$previous = $existing[ strtolower( (string) $name ) ] ?? null;

			if ( $previous instanceof Feed ) {
				$attributes['id']         = $previous->get_id();
				$attributes['created_at'] = $previous->get_created_at();
			}

			$saved = $this->feeds->save( new Feed( $attributes ) );

			if ( $saved->is_error() ) {
				return Result::fail(
					$saved->get_error_code(),
					sprintf(
						/* translators: 1: feed name, 2: error message. */
						__( 'Feed "%1$s" could not be saved: %2$s', 'oddeven-lead-routing-for-salesforce' ),
						(string) $name,
						$saved->get_error_message()
					),
					array( 'imported' => $imported )
				);
			}

			$imported[] = (string) $name;
		}

		return Result::ok( $imported );
	}

	/**
	 * Everything about a feed that this install cannot satisfy.
	 *
	 * Warnings rather than problems: they describe a feed that will import and then
	 * not work, which the administrator may be about to fix. Refusing would block an
	 * import done deliberately ahead of creating the connection.
	 *
	 * @param array<string, mixed> $definition Feed definition.
	 * @param string               $name       Feed name.
	 * @return array<int, string>
	 */
	private function check( array $definition, string $name ): array {
		$warnings  = array();
		$transport = (string) ( $definition['transport'] ?? '' );
		$adapter   = (string) ( $definition['source'] ?? '' );
		$label     = (string) ( $definition['connection_external_id'] ?? '' );

		if ( ! in_array( $transport, $this->transports->ids(), true ) ) {
			$warnings[] = sprintf(
				/* translators: 1: feed name, 2: transport id, 3: comma separated list. */
				__( '"%1$s" asks for delivery method "%2$s", which this site does not have. Available: %3$s.', 'oddeven-lead-routing-for-salesforce' ),
				$name,
				$transport,
				implode( ', ', $this->transports->ids() )
			);
		}

		if ( '' !== $adapter && ! in_array( $adapter, $this->adapter_ids, true ) ) {
			$available = array() !== $this->adapter_ids
				? implode( ', ', $this->adapter_ids )
				: __( 'none', 'oddeven-lead-routing-for-salesforce' );

			$warnings[] = sprintf(
				/* translators: 1: feed name, 2: form plugin id, 3: comma separated list. */
				__( '"%1$s" is bound to form plugin "%2$s", which is not active here. Available: %3$s.', 'oddeven-lead-routing-for-salesforce' ),
				$name,
				$adapter,
				$available
			);
		}

		if ( Feed::TRANSPORT_REST === $transport && '' === $this->resolve_connection( $label ) ) {
			$warnings[] = sprintf(
				/* translators: 1: feed name, 2: connection label from the file. */
				__( '"%1$s" names connection "%2$s", which does not exist here. Create it and set it on the feed before going live.', 'oddeven-lead-routing-for-salesforce' ),
				$name,
				'' !== $label ? $label : __( '(blank)', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( Feed::TRANSPORT_REST === $transport && $this->connection_is_web_to_lead_only( $this->resolve_connection( $label ) ) ) {
			$warnings[] = sprintf(
				/* translators: 1: feed name, 2: connection label. */
				__( '"%1$s" uses Confirmed delivery through "%2$s", which was set up for Web-to-Lead and has no Salesforce sign-in. Every submission would fail. Change the transport to web_to_lead, or use a connection with client credentials.', 'oddeven-lead-routing-for-salesforce' ),
				$name,
				$label
			);
		}

		if ( Feed::TRANSPORT_WEB_TO_LEAD === $transport && '' === $this->resolve_connection( $label ) ) {
			$warnings[] = sprintf(
				/* translators: %s: feed name. */
				__( '"%s" uses Web-to-Lead but names no connection that exists here. The org id lives on the connection; add a Web-to-Lead connection and set it on the feed before going live.', 'oddeven-lead-routing-for-salesforce' ),
				$name
			);
		}

		if ( Feed::TRANSPORT_WEB_TO_LEAD === $transport && '' === (string) ( $definition['org_id'] ?? '' ) && '' === $this->resolve_connection( $label ) ) {
			$warnings[] = sprintf(
				/* translators: %s: feed name. */
				__( '"%s" uses Web-to-Lead but has no org id, which Web-to-Lead requires.', 'oddeven-lead-routing-for-salesforce' ),
				$name
			);
		}

		return $warnings;
	}

	/**
	 * Whether a connection carries no credentials, so cannot serve Confirmed delivery.
	 *
	 * @param string $external_id Resolved external id, possibly empty.
	 * @return bool False when empty or not found; those are other warnings' business.
	 */
	private function connection_is_web_to_lead_only( string $external_id ): bool {
		if ( '' === $external_id ) {
			return false;
		}

		foreach ( $this->connections->find_all() as $connection ) {
			if ( $connection->get_external_id() === $external_id ) {
				return $connection->is_credential_free();
			}
		}

		return false;
	}

	/**
	 * Turn a connection reference in the file into a stored external id.
	 *
	 * The file names connections by label, because a portable id means nothing to
	 * whoever is filling in a spreadsheet. An external id is accepted too, so a file
	 * exported from another Oddeven Lead Routing install imports without editing.
	 *
	 * @param string $reference Label or external id.
	 * @return string External id, empty when nothing matches.
	 */
	private function resolve_connection( string $reference ): string {
		$reference = trim( $reference );

		if ( '' === $reference ) {
			return '';
		}

		foreach ( $this->connections->find_all() as $connection ) {
			if ( 0 === strcasecmp( $connection->get_external_id(), $reference ) ) {
				return $connection->get_external_id();
			}
		}

		foreach ( $this->connections->find_all() as $connection ) {
			if ( 0 === strcasecmp( $connection->get_label(), $reference ) ) {
				return $connection->get_external_id();
			}
		}

		return '';
	}
}

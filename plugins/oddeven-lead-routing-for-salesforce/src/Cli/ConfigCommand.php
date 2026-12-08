<?php
/**
 * Configuration export and import WP-CLI commands.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Cli;

use OddevenLeadRouting\Config\Exporter;
use OddevenLeadRouting\Config\Importer;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Config as code: export the whole configuration, put it in git, deploy it elsewhere.
 *
 * Everything here is scriptable. `--format=json` on every read, an exit code that
 * means something, and no prompt that a CI job could hang on -- a passphrase comes
 * from `--passphrase` or from an environment variable, never from a terminal read.
 */
final class ConfigCommand {

	/**
	 * Environment variable consulted for the passphrase.
	 *
	 * Preferred over `--passphrase`, which lands in shell history and in the process
	 * list where any other user on the box can read it.
	 */
	public const PASSPHRASE_ENV = 'LBSF_EXPORT_PASSPHRASE';

	/**
	 * Exporter.
	 *
	 * @var Exporter
	 */
	private $exporter;

	/**
	 * Importer.
	 *
	 * @var Importer
	 */
	private $importer;

	/**
	 * Constructor.
	 *
	 * @param Exporter $exporter Exporter.
	 * @param Importer $importer Importer.
	 */
	public function __construct( Exporter $exporter, Importer $importer ) {
		$this->exporter = $exporter;
		$this->importer = $importer;
	}

	/**
	 * Export every connection and feed as versionable JSON.
	 *
	 * ## OPTIONS
	 *
	 * [--with-secrets]
	 * : Include client secrets, sealed under a passphrase.
	 *
	 * [--passphrase=<passphrase>]
	 * : Passphrase to seal secrets under. Prefer LBSF_EXPORT_PASSPHRASE, which does not land in shell history.
	 *
	 * ## EXAMPLES
	 *
	 *     # Print the configuration, without secrets.
	 *     $ wp oddeven-lead-routing config:export
	 *
	 *     # Commit it. The plugin writes no files; your shell decides where this lands.
	 *     $ wp oddeven-lead-routing config:export > config/oddeven-lead-routing.json
	 *
	 *     # Carry the secrets too.
	 *     $ LBSF_EXPORT_PASSPHRASE='…' wp oddeven-lead-routing config:export --with-secrets > x.json
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function export( array $args, array $assoc_args ): void {
		unset( $args );

		$passphrase = null;

		if ( isset( $assoc_args['with-secrets'] ) ) {
			$passphrase = self::passphrase( $assoc_args );

			if ( null === $passphrase ) {
				WP_CLI::error(
					'--with-secrets needs a passphrase. Set ' . self::PASSPHRASE_ENV . ' or pass --passphrase.'
				);
			}
		}

		$exported = $this->exporter->export( $passphrase );

		if ( $exported->is_error() ) {
			WP_CLI::error( $exported->get_error_message() );
		}

		// Written to standard output, never to a path. An earlier version took
		// --file=<path> and wrote there, which let the command put a file anywhere the
		// web user could reach -- the WordPress Plugin Directory raised it on
		// 2026-09-01 and was right to. Redirection gives an operator the same result
		// without the plugin ever choosing a location, and it is what WP-CLI's own
		// output-producing commands expect.
		WP_CLI::line( Exporter::to_json( $exported->get_value() ) );
	}

	/**
	 * Import a configuration export.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to a file produced by config:export.
	 *
	 * [--dry-run]
	 * : Report what would change and write nothing.
	 *
	 * [--activate]
	 * : Import feeds live. Without this they arrive inactive and in test mode.
	 *
	 * [--map-connection=<mapping>]
	 * : Point feeds at a different connection, as from:to. Comma separate several.
	 *
	 * [--passphrase=<passphrase>]
	 * : Passphrase for sealed secrets. Prefer LBSF_EXPORT_PASSPHRASE.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # See what it would do.
	 *     $ wp oddeven-lead-routing config:import config/oddeven-lead-routing.json --dry-run
	 *
	 *     # Deploy to staging, pointing feeds at the sandbox org.
	 *     $ wp oddeven-lead-routing config:import config/oddeven-lead-routing.json --map-connection=prod-uuid:sandbox-uuid
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function import( array $args, array $assoc_args ): void {
		$path = $args[0] ?? '';

		if ( '' === $path || ! is_readable( $path ) ) {
			WP_CLI::error( sprintf( 'Cannot read %s.', '' === $path ? '(no file given)' : $path ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local path the operator named on the command line, not a remote URL. WP-CLI reads operator-specified files this way itself.
		$json = file_get_contents( $path );

		if ( ! is_string( $json ) ) {
			WP_CLI::error( sprintf( 'Cannot read %s.', $path ) );
		}

		$parsed = $this->importer->parse( $json );

		if ( $parsed->is_error() ) {
			WP_CLI::error( $parsed->get_error_message() );
		}

		$export = $parsed->get_value();
		$remap  = self::remapping( $assoc_args );
		$format = $assoc_args['format'] ?? 'table';

		$planned = $this->importer->plan( $export, $remap );

		if ( $planned->is_error() ) {
			WP_CLI::error( $planned->get_error_message() );
		}

		$plan = $planned->get_value();

		if ( isset( $assoc_args['dry-run'] ) ) {
			self::report_plan( $plan, $format );

			return;
		}

		$applied = $this->importer->apply(
			$export,
			$remap,
			self::passphrase( $assoc_args ),
			isset( $assoc_args['activate'] )
		);

		if ( $applied->is_error() ) {
			WP_CLI::error( $applied->get_error_message() );
		}

		$written = $applied->get_value();

		if ( 'json' === $format ) {
			WP_CLI::line( (string) wp_json_encode( $written ) );

			return;
		}

		WP_CLI::success(
			sprintf(
				'Imported %1$d connection(s) and %2$d feed(s).%3$s',
				$written['connections'],
				$written['feeds'],
				isset( $assoc_args['activate'] ) ? '' : ' Feeds are inactive and in test mode.'
			)
		);
	}

	/**
	 * Print a dry-run plan.
	 *
	 * @param array<string, mixed> $plan   Plan from the importer.
	 * @param string               $format Output format.
	 * @return void
	 */
	private static function report_plan( array $plan, string $format ): void {
		if ( 'json' === $format ) {
			WP_CLI::line( (string) wp_json_encode( $plan ) );

			return;
		}

		if ( array() === $plan['actions'] ) {
			WP_CLI::line( 'Nothing to import.' );

			return;
		}

		$rows = array();

		foreach ( $plan['actions'] as $action ) {
			$rows[] = array(
				'action'  => $action['action'],
				'kind'    => $action['kind'],
				'name'    => $action['label'],
				'id'      => $action['id'],
				'warning' => isset( $action['warning'] ) ? (string) $action['warning'] : '',
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'action', 'kind', 'name', 'id', 'warning' ) );

		foreach ( $plan['problems'] as $problem ) {
			WP_CLI::warning( $problem );
		}

		WP_CLI::line( 'Nothing was written. Re-run without --dry-run to apply.' );
	}

	/**
	 * The passphrase, preferring the environment over the command line.
	 *
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return string|null
	 */
	private static function passphrase( array $assoc_args ): ?string {
		$from_env = getenv( self::PASSPHRASE_ENV );

		if ( is_string( $from_env ) && '' !== $from_env ) {
			return $from_env;
		}

		if ( isset( $assoc_args['passphrase'] ) && '' !== $assoc_args['passphrase'] ) {
			return (string) $assoc_args['passphrase'];
		}

		return null;
	}

	/**
	 * Parse `--map-connection=a:b,c:d` into a remapping.
	 *
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return array<string, string>
	 */
	private static function remapping( array $assoc_args ): array {
		$raw = isset( $assoc_args['map-connection'] ) ? (string) $assoc_args['map-connection'] : '';

		if ( '' === $raw ) {
			return array();
		}

		$remap = array();

		foreach ( explode( ',', $raw ) as $pair ) {
			$halves = explode( ':', trim( $pair ), 2 );

			if ( 2 === count( $halves ) && '' !== $halves[0] && '' !== $halves[1] ) {
				$remap[ $halves[0] ] = $halves[1];
			}
		}

		return $remap;
	}
}

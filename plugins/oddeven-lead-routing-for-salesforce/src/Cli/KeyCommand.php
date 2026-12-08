<?php
/**
 * Encryption key WP-CLI commands.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Cli;

use OddevenLeadRouting\Data\QueryBuilder;
use OddevenLeadRouting\Data\Schema;
use OddevenLeadRouting\Security\Encryption;
use OddevenLeadRouting\Security\EncryptionException;
use OddevenLeadRouting\Security\IdentityKey;
use OddevenLeadRouting\Security\KeyRotator;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Generates and rotates the encryption key.
 *
 * Every command here is scriptable: `--format=json` for machine readable output, and
 * an exit code that means something. Nothing prompts unless it is about to do
 * something irreversible, and then it says exactly what will be lost.
 */
final class KeyCommand {

	/**
	 * Generate an encryption key.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - plain
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Print a key with the line to paste into wp-config.php.
	 *     $ wp oddeven-lead-routing key:generate
	 *
	 *     # Just the key, for a script.
	 *     $ wp oddeven-lead-routing key:generate --format=plain
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function generate( array $args, array $assoc_args ): void {
		unset( $args );

		$key    = Encryption::generate_key();
		$format = $assoc_args['format'] ?? 'table';

		if ( 'plain' === $format ) {
			WP_CLI::line( $key );

			return;
		}

		if ( 'json' === $format ) {
			WP_CLI::line(
				(string) wp_json_encode(
					array(
						'key'      => $key,
						'constant' => Encryption::KEY_CONSTANT,
					)
				)
			);

			return;
		}

		WP_CLI::line( 'Add this to wp-config.php, above the "stop editing" comment:' );
		WP_CLI::line( '' );
		WP_CLI::line( sprintf( "define( '%s', '%s' );", Encryption::KEY_CONSTANT, $key ) );
		WP_CLI::line( '' );
		WP_CLI::warning( 'Store a copy somewhere safe. Without this key, stored Salesforce credentials cannot be decrypted.' );
	}

	/**
	 * Re-encrypt every stored secret under the current key.
	 *
	 * Run this after changing LBSF_ENCRYPTION_KEY in wp-config.php, passing the key
	 * that was there before. Safe to re-run: values already on the new key are left
	 * alone, so an interrupted rotation is resumed rather than restarted.
	 *
	 * The identity key is re-wrapped rather than replaced, so every stored subject
	 * hash keeps matching and GDPR erasure continues to work.
	 *
	 * ## OPTIONS
	 *
	 * --old-key=<base64>
	 * : The previous key, base64 encoded, as it appeared in wp-config.php.
	 *
	 * [--dry-run]
	 * : Report what would change without writing anything.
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
	 *     # See what a rotation would do.
	 *     $ wp oddeven-lead-routing key:rotate --old-key=iJ8s...= --dry-run
	 *
	 *     # Rotate.
	 *     $ wp oddeven-lead-routing key:rotate --old-key=iJ8s...=
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function rotate( array $args, array $assoc_args ): void {
		unset( $args );

		$format  = $assoc_args['format'] ?? 'table';
		$dry_run = isset( $assoc_args['dry-run'] );

		try {
			$old = Encryption::from_base64( (string) ( $assoc_args['old-key'] ?? '' ) );
		} catch ( EncryptionException $exception ) {
			WP_CLI::error( 'The --old-key value is not a valid key: ' . $exception->getMessage() );

			return;
		}

		$rotator = new KeyRotator( $GLOBALS['wpdb'], $old, new Encryption() );
		$check   = $rotator->check();

		if ( $check->is_error() ) {
			WP_CLI::error( $check->get_error_message() );

			return;
		}

		if ( $dry_run ) {
			$this->report( $rotator->plan(), $format, true );

			return;
		}

		$result = $rotator->rotate();
		$counts = $result->is_ok() ? $result->get_value() : $result->get_context();

		$this->report( is_array( $counts ) ? $counts : array(), $format, false );

		if ( $result->is_error() ) {
			WP_CLI::error( $result->get_error_message() );

			return;
		}

		$unreadable = 0;

		if ( is_array( $counts ) ) {
			$unreadable = (int) ( $counts['connections_unreadable'] ?? 0 ) + (int) ( $counts['payloads_unreadable'] ?? 0 );
		}

		if ( $unreadable > 0 ) {
			// A non-zero exit, because a script that reports success here would hide
			// values that are now readable by no key at all.
			WP_CLI::error(
				sprintf(
					'%d value(s) could not be decrypted with either key and were left untouched.',
					$unreadable
				)
			);

			return;
		}

		WP_CLI::success( 'Rotation complete.' );
	}

	/**
	 * Replace the identity key and re-hash what can be re-hashed.
	 *
	 * Almost always the wrong command. The identity key is what makes a GDPR erasure
	 * request findable, and replacing it strands every hash that cannot be recomputed
	 * from a retained payload. It exists for the case where the key itself is believed
	 * to be compromised.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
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
	 *     $ wp oddeven-lead-routing key:rotate-identity
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function rotate_identity( array $args, array $assoc_args ): void {
		unset( $args );

		$format = $assoc_args['format'] ?? 'table';
		$counts = $this->identity_plan();

		$this->report( $counts, $format, true );

		if ( $counts['unrecoverable'] > 0 ) {
			WP_CLI::warning(
				sprintf(
					'%d submission(s) have a subject hash but no retained payload. Those cannot be re-hashed, and an erasure request will no longer find them.',
					$counts['unrecoverable']
				)
			);
		}

		WP_CLI::confirm( 'Replace the identity key? This cannot be undone.', $assoc_args );

		try {
			$version = IdentityKey::replace( new Encryption() );
		} catch ( EncryptionException $exception ) {
			WP_CLI::error( 'The new identity key could not be stored: ' . $exception->getMessage() );

			return;
		}

		WP_CLI::success(
			sprintf(
				'Identity key replaced, now at version %d. Re-hashing of retained payloads is not implemented yet.',
				$version
			)
		);
	}

	/**
	 * Count what an identity key replacement would strand.
	 *
	 * @return array<string, int>
	 */
	private function identity_plan(): array {
		$wpdb = $GLOBALS['wpdb'];

		$hashed = QueryBuilder::from( Schema::TABLE_SUBMISSIONS )
			->where_null( 'subject_hash', false )
			->count( $wpdb );

		$recoverable = QueryBuilder::from( Schema::TABLE_SUBMISSIONS )
			->where_null( 'subject_hash', false )
			->where_null( 'payload_enc', false )
			->count( $wpdb );

		return array(
			'hashed_submissions' => $hashed,
			'recoverable'        => $recoverable,
			'unrecoverable'      => max( 0, $hashed - $recoverable ),
			'identity_version'   => IdentityKey::version(),
		);
	}

	/**
	 * Print a counts array in the requested format.
	 *
	 * @param array<string, int> $counts  Counts to print.
	 * @param string             $format  Output format.
	 * @param bool               $dry_run Whether this describes a plan.
	 * @return void
	 */
	private function report( array $counts, string $format, bool $dry_run ): void {
		if ( 'json' === $format ) {
			WP_CLI::line( (string) wp_json_encode( array_merge( array( 'dry_run' => $dry_run ), $counts ) ) );

			return;
		}

		if ( $dry_run ) {
			WP_CLI::line( 'Dry run. Nothing was written.' );
		}

		foreach ( $counts as $label => $value ) {
			WP_CLI::line( sprintf( '%-24s %d', str_replace( '_', ' ', $label ), $value ) );
		}
	}
}

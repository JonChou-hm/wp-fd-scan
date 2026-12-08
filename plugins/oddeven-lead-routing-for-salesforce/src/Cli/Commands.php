<?php
/**
 * WP-CLI command registration.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Cli;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Registers every `wp oddeven-lead-routing …` command.
 *
 * Command names carry a colon (`key:generate`) rather than a space, matching the
 * documented surface. WP-CLI splits invocations on spaces, so a literal colon in the
 * subcommand name resolves exactly as written.
 *
 * Registration is guarded on WP_CLI existing, so nothing here loads during a web
 * request.
 */
final class Commands {

	/**
	 * Register the commands, if WP-CLI is running.
	 *
	 * The key commands construct their own collaborators because they must work when
	 * the plugin's container cannot be built -- a broken encryption key is exactly when
	 * `key:rotate` is needed. Everything else takes its dependencies from the caller.
	 *
	 * @param ConfigCommand|null $config Config export and import commands.
	 * @param OrgCommand|null    $org    Connection, feed, submission and health commands.
	 * @return void
	 */
	public static function register( ?ConfigCommand $config = null, ?OrgCommand $org = null ): void {
		if ( ! defined( 'WP_CLI' ) || ! constant( 'WP_CLI' ) || ! class_exists( 'WP_CLI' ) ) {
			return;
		}

		$key = new KeyCommand();

		WP_CLI::add_command(
			'oddeven-lead-routing key:generate',
			array( $key, 'generate' ),
			array(
				'shortdesc' => 'Generates an encryption key for LBSF_ENCRYPTION_KEY.',
			)
		);

		WP_CLI::add_command(
			'oddeven-lead-routing key:rotate',
			array( $key, 'rotate' ),
			array(
				'shortdesc' => 'Re-encrypts every stored secret under the current key.',
			)
		);

		WP_CLI::add_command(
			'oddeven-lead-routing key:rotate-identity',
			array( $key, 'rotate_identity' ),
			array(
				'shortdesc' => 'Replaces the identity key used for GDPR erasure lookups.',
			)
		);

		if ( null !== $config ) {
			WP_CLI::add_command(
				'oddeven-lead-routing config:export',
				array( $config, 'export' ),
				array(
					'shortdesc' => 'Exports every connection and feed as versionable JSON.',
				)
			);

			WP_CLI::add_command(
				'oddeven-lead-routing config:import',
				array( $config, 'import' ),
				array(
					'shortdesc' => 'Imports a configuration export, with a dry run and connection remapping.',
				)
			);

			// feed:export and feed:import are the names the brief documented, and they
			// are the same command: a feed is not portable without the connection it
			// references, so exporting one without the other would produce a file that
			// cannot be imported anywhere. Two names, one implementation, rather than a
			// second half-format that only works when you already have the first.
			WP_CLI::add_command(
				'oddeven-lead-routing feed:export',
				array( $config, 'export' ),
				array(
					'shortdesc' => 'Alias of config:export. Feeds travel with their connections.',
				)
			);

			WP_CLI::add_command(
				'oddeven-lead-routing feed:import',
				array( $config, 'import' ),
				array(
					'shortdesc' => 'Alias of config:import.',
				)
			);
		}

		if ( null !== $org ) {
			WP_CLI::add_command(
				'oddeven-lead-routing connection:list',
				array( $org, 'connection_list' ),
				array(
					'shortdesc' => 'Lists Salesforce connections.',
				)
			);

			WP_CLI::add_command(
				'oddeven-lead-routing connection:test',
				array( $org, 'connection_test' ),
				array(
					'shortdesc' => 'Checks a connection against Salesforce. Exits non-zero when it fails.',
				)
			);

			WP_CLI::add_command(
				'oddeven-lead-routing feed:list',
				array( $org, 'feed_list' ),
				array(
					'shortdesc' => 'Lists connected forms.',
				)
			);

			WP_CLI::add_command(
				'oddeven-lead-routing submission:list',
				array( $org, 'submission_list' ),
				array(
					'shortdesc' => 'Lists submissions and their delivery state.',
				)
			);

			WP_CLI::add_command(
				'oddeven-lead-routing submission:retry',
				array( $org, 'submission_retry' ),
				array(
					'shortdesc' => 'Puts failed or dead submissions back on the queue.',
				)
			);

			WP_CLI::add_command(
				'oddeven-lead-routing health',
				array( $org, 'health' ),
				array(
					'shortdesc' => 'Reports whether the integration is well. Exits non-zero if not.',
				)
			);
		}
	}
}

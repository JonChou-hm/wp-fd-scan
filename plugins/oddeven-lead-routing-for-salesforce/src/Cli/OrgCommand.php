<?php
/**
 * Connection, feed, submission and health WP-CLI commands.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Cli;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Queue\Scheduler;
use OddevenLeadRouting\Salesforce\AuthProviderRegistry;
use OddevenLeadRouting\Security\Encryption;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * The read-and-operate half of the CLI: what is configured, what is stuck, is it well.
 *
 * The audience is an agency running this across many sites, so nothing here needs a
 * browser and nothing here prompts. Every read takes `--format=json`, and a command
 * that finds a problem exits non-zero -- which is what makes `wp oddeven-lead-routing health`
 * usable as a monitoring check rather than something a person has to read.
 */
final class OrgCommand {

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
	 * Queue.
	 *
	 * @var Scheduler
	 */
	private $scheduler;

	/**
	 * Encryption service.
	 *
	 * @var Encryption
	 */
	private $encryption;

	/**
	 * Constructor.
	 *
	 * @param ConnectionRepository $connections Connection store.
	 * @param FeedRepository       $feeds       Feed store.
	 * @param SubmissionRepository $submissions Submission store.
	 * @param AuthProviderRegistry $providers   Auth providers.
	 * @param Scheduler            $scheduler   Queue.
	 * @param Encryption           $encryption  Encryption service.
	 */
	public function __construct(
		ConnectionRepository $connections,
		FeedRepository $feeds,
		SubmissionRepository $submissions,
		AuthProviderRegistry $providers,
		Scheduler $scheduler,
		Encryption $encryption
	) {
		$this->connections = $connections;
		$this->feeds       = $feeds;
		$this->submissions = $submissions;
		$this->providers   = $providers;
		$this->scheduler   = $scheduler;
		$this->encryption  = $encryption;
	}

	/**
	 * List Salesforce connections.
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
	 *   - csv
	 *   - count
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function connection_list( array $args, array $assoc_args ): void {
		unset( $args );

		$rows = array();

		foreach ( $this->connections->find_all( array( 'limit' => 500 ) ) as $connection ) {
			$rows[] = array(
				'id'          => (string) $connection->get_external_id(),
				'label'       => $connection->get_label(),
				'environment' => $connection->get_environment(),
				'method'      => $connection->get_auth_flow(),
				'status'      => $connection->get_status(),
				'instance'    => $connection->get_instance_url(),
			);
		}

		WP_CLI\Utils\format_items(
			$assoc_args['format'] ?? 'table',
			$rows,
			array( 'id', 'label', 'environment', 'method', 'status', 'instance' )
		);
	}

	/**
	 * Test a connection against Salesforce.
	 *
	 * Exits non-zero when the connection does not work, so a deploy script can stop.
	 *
	 * ## OPTIONS
	 *
	 * <connection>
	 * : Portable connection id, as shown by connection:list.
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
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function connection_test( array $args, array $assoc_args ): void {
		$external_id = $args[0] ?? '';

		$loaded = $this->connections->get_by_external_id( (string) $external_id );

		if ( $loaded->is_error() ) {
			WP_CLI::error( sprintf( 'No connection with id %s.', (string) $external_id ) );
		}

		$connection = $loaded->get_value();

		if ( ! $connection instanceof Connection ) {
			WP_CLI::error( sprintf( 'No connection with id %s.', (string) $external_id ) );
		}

		if ( $connection->is_credential_free() ) {
			WP_CLI::warning( 'This connection signs in to nothing, so there is nothing to test. Salesforce accepts its posts without authenticating and confirms none of them.' );

			return;
		}

		$provider = $this->providers->for_connection( $connection );

		if ( null === $provider ) {
			WP_CLI::error( sprintf( 'No sign-in method is registered for %s.', $connection->get_auth_flow() ) );
		}

		$verified = $provider->verify( $connection );

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::line(
				(string) wp_json_encode(
					array(
						'ok'      => $verified->is_ok(),
						'code'    => $verified->is_ok() ? '' : $verified->get_error_code(),
						'message' => $verified->is_ok() ? '' : $verified->get_error_message(),
					)
				)
			);
		}

		if ( $verified->is_error() ) {
			WP_CLI::error( $verified->get_error_message() );
		}

		WP_CLI::success( sprintf( 'Salesforce accepted %s.', $connection->get_label() ) );
	}

	/**
	 * List connected forms.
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
	 *   - csv
	 *   - count
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function feed_list( array $args, array $assoc_args ): void {
		unset( $args );

		$rows = array();

		foreach ( $this->feeds->find_all( array( 'limit' => 500 ) ) as $feed ) {
			$rows[] = array(
				'id'         => $feed->get_external_id(),
				'name'       => $feed->get_name(),
				'form'       => $feed->get_source() . ':' . $feed->get_source_form_id(),
				'sends_to'   => (string) $feed->get_sobject(),
				'transport'  => $feed->get_transport(),
				'active'     => $feed->is_active() ? 'yes' : 'no',
				'test_mode'  => $feed->is_test_mode() ? 'yes' : 'no',
				'connection' => (string) $feed->get_connection_external_id(),
			);
		}

		WP_CLI\Utils\format_items(
			$assoc_args['format'] ?? 'table',
			$rows,
			array( 'id', 'name', 'form', 'sends_to', 'transport', 'active', 'test_mode', 'connection' )
		);
	}

	/**
	 * List submissions.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Only submissions in this state.
	 *
	 * [--limit=<limit>]
	 * : How many to return.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - count
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function submission_list( array $args, array $assoc_args ): void {
		unset( $args );

		$found = $this->submissions->find_all(
			array(
				'status' => isset( $assoc_args['status'] ) ? (string) $assoc_args['status'] : '',
				'limit'  => isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 20,
			)
		);

		$rows = array();

		foreach ( $found as $row ) {
			$rows[] = array(
				'uuid'     => isset( $row['uuid'] ) ? (string) $row['uuid'] : '',
				'status'   => isset( $row['status'] ) ? (string) $row['status'] : '',
				'feed'     => isset( $row['feed_id'] ) ? (string) $row['feed_id'] : '',
				'attempts' => isset( $row['attempts'] ) ? (string) $row['attempts'] : '0',
				'error'    => isset( $row['error_code'] ) ? (string) $row['error_code'] : '',
				'created'  => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
			);
		}

		WP_CLI\Utils\format_items(
			$assoc_args['format'] ?? 'table',
			$rows,
			array( 'uuid', 'status', 'feed', 'attempts', 'error', 'created' )
		);
	}

	/**
	 * Put failed or dead submissions back on the queue.
	 *
	 * ## OPTIONS
	 *
	 * [<uuid>...]
	 * : Submissions to retry. Omit to retry everything in --status.
	 *
	 * [--status=<status>]
	 * : Retry every submission in this state instead of naming them.
	 * ---
	 * options:
	 *   - failed
	 *   - dead
	 * ---
	 *
	 * [--limit=<limit>]
	 * : Cap how many are requeued in one run.
	 * ---
	 * default: 100
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function submission_retry( array $args, array $assoc_args ): void {
		if ( ! $this->scheduler->is_available() ) {
			WP_CLI::error( 'Action Scheduler is not available, so nothing can be queued. Requeueing without it would mark rows pending that nothing will ever pick up.' );
		}

		$uuids = $args;

		if ( array() === $uuids ) {
			$status = isset( $assoc_args['status'] ) ? (string) $assoc_args['status'] : '';

			if ( '' === $status ) {
				WP_CLI::error( 'Name at least one submission, or pass --status=failed or --status=dead.' );
			}

			foreach ( $this->submissions->find_all(
				array(
					'status' => $status,
					'limit'  => isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 100,
				)
			) as $row ) {
				if ( isset( $row['uuid'] ) ) {
					$uuids[] = (string) $row['uuid'];
				}
			}
		}

		$requeued = 0;

		foreach ( $uuids as $uuid ) {
			$row = $this->submissions->find_by_uuid( (string) $uuid );

			if ( null === $row || ! isset( $row['id'] ) ) {
				WP_CLI::warning( sprintf( 'No submission %s.', (string) $uuid ) );

				continue;
			}

			if ( $this->submissions->requeue( (int) $row['id'] )->is_error() ) {
				WP_CLI::warning( sprintf( 'Could not requeue %s.', (string) $uuid ) );

				continue;
			}

			$this->scheduler->enqueue( (string) $uuid );
			++$requeued;
		}

		WP_CLI::success( sprintf( 'Requeued %d submission(s).', $requeued ) );
	}

	/**
	 * Report whether this site's Salesforce integration is well.
	 *
	 * Exits non-zero on anything actively wrong, so it works as a monitoring check.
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
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function health( array $args, array $assoc_args ): void {
		unset( $args );

		$counts   = $this->submissions->count_by_status();
		$problems = array();

		if ( ! $this->encryption->is_available() ) {
			$problems[] = 'Encryption is unavailable: LBSF_ENCRYPTION_KEY is missing from wp-config.php or not usable, so nothing can be saved or sent.';
		}

		if ( ! $this->scheduler->is_available() ) {
			$problems[] = 'Action Scheduler is not available, so nothing will be delivered.';
		}

		foreach ( $this->scheduler->recurring_status() as $hook => $state ) {
			if ( Scheduler::RECURRING_OK !== $state ) {
				$problems[] = sprintf( 'The scheduled action %1$s is %2$s.', (string) $hook, (string) $state );
			}
		}

		$dead = isset( $counts['dead'] ) ? (int) $counts['dead'] : 0;

		if ( $dead > 0 ) {
			$problems[] = sprintf( '%d submission(s) are dead-lettered and will not be retried without help.', $dead );
		}

		$report = array(
			'ok'          => array() === $problems,
			'connections' => $this->connections->count(),
			'feeds'       => $this->feeds->count(),
			'pending'     => isset( $counts['pending'] ) ? (int) $counts['pending'] : 0,
			'failed'      => isset( $counts['failed'] ) ? (int) $counts['failed'] : 0,
			'dead'        => $dead,
			'problems'    => $problems,
		);

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::line( (string) wp_json_encode( $report ) );
		} else {
			WP_CLI\Utils\format_items(
				'table',
				array(
					array(
						'connections' => (string) $report['connections'],
						'feeds'       => (string) $report['feeds'],
						'pending'     => (string) $report['pending'],
						'failed'      => (string) $report['failed'],
						'dead'        => (string) $report['dead'],
					),
				),
				array( 'connections', 'feeds', 'pending', 'failed', 'dead' )
			);

			foreach ( $problems as $problem ) {
				WP_CLI::warning( $problem );
			}
		}

		if ( array() !== $problems ) {
			WP_CLI::halt( 1 );
		}

		WP_CLI::success( 'Nothing is wrong.' );
	}
}

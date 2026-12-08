<?php
/**
 * Site Health integration.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Queue\Scheduler;
use OddevenLeadRouting\Security\Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * Reports encryption key problems through WordPress core's Site Health.
 *
 * This is the WordPress-native home for "your configuration is unsafe". It costs the
 * administrator nothing until they go looking, which is exactly why it can afford to
 * be permanent when a global admin notice cannot: Site Health does not interrupt, so
 * reporting a real problem there forever is not nagging.
 *
 * It is also where a site owner's checklist already points them, and where a managed
 * host's monitoring reads from.
 */
final class SiteHealth {

	/**
	 * Identifier of the encryption key test.
	 */
	public const TEST_ENCRYPTION_KEY = 'lbsf_encryption_key';

	/**
	 * Identifier of the scheduled actions test.
	 */
	public const TEST_SCHEDULED_ACTIONS = 'lbsf_scheduled_actions';

	/**
	 * Encryption service, queried for its key state.
	 *
	 * @var Encryption
	 */
	private $encryption;

	/**
	 * Queue wrapper, queried for scheduled work.
	 *
	 * @var Scheduler
	 */
	private $scheduler;

	/**
	 * Constructor.
	 *
	 * @param Encryption $encryption Encryption service.
	 * @param Scheduler  $scheduler  Queue wrapper.
	 */
	public function __construct( Encryption $encryption, Scheduler $scheduler ) {
		$this->encryption = $encryption;
		$this->scheduler  = $scheduler;
	}

	/**
	 * Register the test with Site Health.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
	}

	/**
	 * Add the encryption key test to the direct test list.
	 *
	 * @param array<string, array<string, mixed>> $tests Registered tests.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_tests( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}

		$tests['direct'][ self::TEST_ENCRYPTION_KEY ] = array(
			'label' => __( 'Oddeven Lead Routing credential encryption', 'oddeven-lead-routing-for-salesforce' ),
			'test'  => array( $this, 'run_encryption_key_test' ),
		);

		$tests['direct'][ self::TEST_SCHEDULED_ACTIONS ] = array(
			'label' => __( 'Oddeven Lead Routing background work', 'oddeven-lead-routing-for-salesforce' ),
			'test'  => array( $this, 'run_scheduled_actions_test' ),
		);

		return $tests;
	}

	/**
	 * Evaluate the encryption key configuration.
	 *
	 * @return array<string, mixed> A Site Health test result.
	 */
	public function run_encryption_key_test(): array {
		$result = array(
			'label'       => __( 'Salesforce credentials are encrypted with a dedicated key', 'oddeven-lead-routing-for-salesforce' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'oddeven-lead-routing-for-salesforce' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Oddeven Lead Routing is encrypting stored Salesforce credentials with the key defined in wp-config.php.', 'oddeven-lead-routing-for-salesforce' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST_ENCRYPTION_KEY,
		);

		if ( ! $this->encryption->is_available() ) {
			$result['status']         = 'critical';
			$result['label']          = __( 'Oddeven Lead Routing cannot encrypt Salesforce credentials', 'oddeven-lead-routing-for-salesforce' );
			$result['badge']['color'] = 'red';

			$result['description'] = '<p>' . esc_html( $this->unavailable_description() ) . '</p>';
			$result['actions']     = $this->key_instructions();

			return $result;
		}

		return $result;
	}

	/**
	 * Evaluate the recurring work this plugin depends on.
	 *
	 * The invariant this defends is a runtime one, and that is the whole point of
	 * putting it here. Static analysis can prove a scheduled hook has a handler -- the
	 * `scheduled-hook-has-handler` posture rule does exactly that -- but it cannot
	 * prove the scheduling call is ever reached, and it certainly cannot see that a
	 * site's cron stopped firing three weeks ago. Both failures look identical from
	 * the outside: background work silently not happening.
	 *
	 * Driven from {@see Scheduler::RECURRING}, so a scheduler added later is covered
	 * without this method changing.
	 *
	 * @return array<string, mixed> A Site Health test result.
	 */
	public function run_scheduled_actions_test(): array {
		$result = array(
			'label'       => __( 'Oddeven Lead Routing background work is scheduled and running', 'oddeven-lead-routing-for-salesforce' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Performance', 'oddeven-lead-routing-for-salesforce' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Every recurring Oddeven Lead Routing task is scheduled with a future run time.', 'oddeven-lead-routing-for-salesforce' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST_SCHEDULED_ACTIONS,
		);

		if ( ! $this->scheduler->is_available() ) {
			$result['status']         = 'critical';
			$result['badge']['color'] = 'red';
			$result['label']          = __( 'Oddeven Lead Routing cannot queue background work', 'oddeven-lead-routing-for-salesforce' );
			$result['description']    = '<p>' . esc_html__( 'Action Scheduler is not available, so form submissions cannot be delivered to Salesforce and retention cannot run. Submissions are still being recorded, and will be sent once this is fixed.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

			return $result;
		}

		$missing = array();
		$overdue = array();

		// Named $reported rather than $state: the timing-safe-compare posture rule
		// treats a variable called $state as an OAuth state to be compared with
		// hash_equals(), and it is right to. This one is a status enum, and the rule
		// should not have to know the difference.
		foreach ( $this->scheduler->recurring_status() as $hook => $reported ) {
			if ( Scheduler::RECURRING_MISSING === $reported ) {
				$missing[] = (string) $hook;
			} elseif ( Scheduler::RECURRING_OVERDUE === $reported ) {
				$overdue[] = (string) $hook;
			}
		}

		if ( array() !== $missing ) {
			$result['status']         = 'critical';
			$result['badge']['color'] = 'red';
			$result['label']          = __( 'Oddeven Lead Routing background work is not scheduled', 'oddeven-lead-routing-for-salesforce' );

			$result['description'] = '<p>' . sprintf(
				/* translators: %s: comma separated list of hook names. */
				esc_html__( 'These recurring tasks should exist and do not: %s. Retention will not run, so old submissions and stored payloads will not be cleared.', 'oddeven-lead-routing-for-salesforce' ),
				'<code>' . esc_html( implode( '</code>, <code>', $missing ) ) . '</code>'
			) . '</p>';

			$result['actions'] = '<p>' . esc_html__( 'Deactivating and reactivating Oddeven Lead Routing reschedules them.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

			return $result;
		}

		if ( array() !== $overdue ) {
			$result['status']         = 'critical';
			$result['badge']['color'] = 'red';
			$result['label']          = __( 'Oddeven Lead Routing background work is overdue', 'oddeven-lead-routing-for-salesforce' );

			$result['description'] = '<p>' . sprintf(
				/* translators: %s: comma separated list of hook names. */
				esc_html__( 'These tasks are scheduled but have not run on time: %s. Action Scheduler runs on WP-Cron, so the usual cause is that WP-Cron is disabled or that nothing is triggering it. While this persists, form submissions are also not reaching Salesforce.', 'oddeven-lead-routing-for-salesforce' ),
				'<code>' . esc_html( implode( '</code>, <code>', $overdue ) ) . '</code>'
			) . '</p>';

			$result['actions'] = '<p>' . esc_html__( 'Check whether DISABLE_WP_CRON is defined in wp-config.php, and if it is, that a real cron job calls wp-cron.php.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

			return $result;
		}

		return $result;
	}

	/**
	 * Explain precisely why no key is available.
	 *
	 * @return string
	 */
	private function unavailable_description(): string {
		switch ( $this->encryption->get_key_error() ) {
			case 'sodium_unavailable':
				return __( 'The PHP sodium extension is not installed on this server. Oddeven Lead Routing will not store Salesforce credentials without it.', 'oddeven-lead-routing-for-salesforce' );

			case 'malformed':
				return __( 'LBSF_ENCRYPTION_KEY is defined in wp-config.php but is not valid base64, so it cannot be used. Replace it with a generated key rather than editing it by hand.', 'oddeven-lead-routing-for-salesforce' );

			case 'wrong_length':
				return __( 'LBSF_ENCRYPTION_KEY is valid base64 but does not decode to exactly 32 bytes. Oddeven Lead Routing does not stretch short keys to length, because that would silently accept a weak one.', 'oddeven-lead-routing-for-salesforce' );

			default:
				return __( 'LBSF_ENCRYPTION_KEY is not defined in wp-config.php. Oddeven Lead Routing stores no Salesforce credential until it is, and never substitutes a key of its own: borrowing one from WordPress would strand every stored secret the day that value changed.', 'oddeven-lead-routing-for-salesforce' );
		}
	}

	/**
	 * Instructions for generating and installing a key.
	 *
	 * @return string
	 */
	private function key_instructions(): string {
		return '<p>' . esc_html__( 'Click Generate a key on the Oddeven Lead Routing dashboard, which adds it to wp-config.php for you when that file is writable, or use WP-CLI:', 'oddeven-lead-routing-for-salesforce' ) . '</p>'
			. '<p><code>wp oddeven-lead-routing key:generate</code></p>'
			. '<p>' . esc_html__( 'Then add it to wp-config.php:', 'oddeven-lead-routing-for-salesforce' ) . '</p>'
			. "<p><code>define( 'LBSF_ENCRYPTION_KEY', '…' );</code></p>";
	}
}

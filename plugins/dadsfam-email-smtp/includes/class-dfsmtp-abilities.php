<?php
/**
 * DadsFam SMTP — WordPress Abilities API integration.
 *
 * Registers the plugin's operations as WordPress "abilities" (WP 6.9+). This is
 * what lets an AI assistant connected through an MCP plugin — such as WPVibe —
 * discover and run DadsFam SMTP actions on the site: read settings and stats,
 * check deliverability, send a test email, change the configuration and so on.
 *
 * Each ability is a thin wrapper around DFSMTP_Operations. Registration is fully
 * gated behind function_exists( 'wp_register_ability' ), so on WordPress versions
 * without the Abilities API the plugin behaves exactly as before — nothing is
 * registered and nothing breaks.
 *
 * Every ability requires the `manage_options` capability, and read abilities
 * never expose the stored SMTP password.
 *
 * @package DadsFam_Email_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers DadsFam SMTP abilities and their category.
 */
class DFSMTP_Abilities {

	const CATEGORY = 'dadsfam-smtp';

	/**
	 * Hook registration onto the correct Abilities API actions. Using any other
	 * hook (init, plugins_loaded) is silently discarded by the API, so these two
	 * specific actions are required.
	 */
	public static function init(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return; // Abilities API not available (WordPress < 6.9). Nothing to do.
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the category all DadsFam SMTP abilities belong to. Categories
	 * must exist before any ability references them.
	 */
	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'DadsFam SMTP', 'dadsfam-email-smtp' ),
				'description' => __( 'Read stats and settings, check deliverability, send test emails and manage email delivery.', 'dadsfam-email-smtp' ),
			)
		);
	}

	/**
	 * Common permission gate: administrators only.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register one ability with the shared defaults applied.
	 *
	 * @param string $name Ability suffix (without namespace).
	 * @param array  $args Ability arguments (label, description, callbacks, schema, hints).
	 */
	private static function add( string $name, array $args ): void {
		$readonly    = ! empty( $args['_readonly'] );
		$destructive = ! empty( $args['_destructive'] );
		$idempotent  = ! empty( $args['_idempotent'] );
		$instr       = $args['_instructions'] ?? '';
		unset( $args['_readonly'], $args['_destructive'], $args['_idempotent'], $args['_instructions'] );

		$defaults = array(
			'category'            => self::CATEGORY,
			'permission_callback' => array( __CLASS__, 'can_manage' ),
			'output_schema'       => array( 'type' => 'object' ),
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'     => $readonly,
					'destructive'  => $destructive,
					'idempotent'   => $idempotent,
					'instructions' => $instr,
				),
			),
		);

		wp_register_ability( 'dadsfam-smtp/' . $name, array_merge( $defaults, $args ) );
	}

	/**
	 * Register every DadsFam SMTP ability.
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		self::add(
			'get-settings',
			array(
				'label'            => __( 'Get SMTP settings', 'dadsfam-email-smtp' ),
				'description'      => __( 'Return the current DadsFam SMTP configuration. The password is never included; only whether one is stored.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::get_settings(),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'update-settings',
			array(
				'label'            => __( 'Update SMTP settings', 'dadsfam-email-smtp' ),
				'description'      => __( 'Change one or more SMTP settings (host, port, encryption, from address, provider, logging, and so on). Only the fields you pass are changed. A password, if supplied, is encrypted before storage.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'provider'           => array( 'type' => 'string' ),
						'host'               => array( 'type' => 'string' ),
						'port'               => array( 'type' => 'integer' ),
						'encryption'         => array(
							'type' => 'string',
							'enum' => array( 'tls', 'ssl', 'none' ),
						),
						'auth'               => array( 'type' => 'boolean' ),
						'username'           => array( 'type' => 'string' ),
						'password'           => array( 'type' => 'string' ),
						'from_name'          => array( 'type' => 'string' ),
						'from_email'         => array( 'type' => 'string' ),
						'reply_to'           => array( 'type' => 'string' ),
						'return_path'        => array( 'type' => 'string' ),
						'log_enabled'        => array( 'type' => 'boolean' ),
						'log_retention_days' => array( 'type' => 'integer' ),
						'failure_alert'      => array( 'type' => 'boolean' ),
						'dkim_selector'      => array( 'type' => 'string' ),
					),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::update_settings( is_array( $input ) ? $input : array() ),
				'_idempotent'      => true,
				'_instructions'    => 'Confirm the values with the user before writing, especially host, from_email and password.',
			)
		);

		self::add(
			'list-providers',
			array(
				'label'            => __( 'List SMTP providers', 'dadsfam-email-smtp' ),
				'description'      => __( 'List the built-in provider presets (Gmail, Outlook, SendGrid, Brevo, SES, and so on) with their host and port.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::list_providers(),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'send-test-email',
			array(
				'label'            => __( 'Send test email', 'dadsfam-email-smtp' ),
				'description'      => __( 'Send a diagnostic test email through the configured SMTP account and return the result plus the SMTP conversation log.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'to' => array(
							'type'        => 'string',
							'description' => 'Recipient address. Defaults to the site admin email if omitted.',
						),
					),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::send_test( is_array( $input ) ? $input : array() ),
				'_instructions'    => 'This actually sends an email. Confirm the recipient with the user first.',
			)
		);

		self::add(
			'test-connection',
			array(
				'label'            => __( 'Test SMTP connection', 'dadsfam-email-smtp' ),
				'description'      => __( 'Check whether the configured SMTP host and port answer and, when encryption is set, show a certificate that is valid for the host, without signing in or sending any mail.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::test_connection(),
				'_readonly'        => true,
			)
		);

		self::add(
			'check-dns',
			array(
				'label'            => __( 'Check email DNS', 'dadsfam-email-smtp' ),
				'description'      => __( 'Check the sending domain for SPF, DKIM, DMARC and MX records and report which pass.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'dkim_selector' => array(
							'type'        => 'string',
							'description' => 'Optional DKIM selector to test. Defaults to the saved selector.',
						),
					),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::check_dns( is_array( $input ) ? $input : array() ),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'deliverability-score',
			array(
				'label'            => __( 'Get deliverability score', 'dadsfam-email-smtp' ),
				'description'      => __( 'Return the 0–100 deliverability score, combining SMTP configuration, SPF/DKIM/DMARC records and send success rate.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::deliverability_score(),
				'_readonly'        => true,
			)
		);

		self::add(
			'get-stats',
			array(
				'label'            => __( 'Get email stats', 'dadsfam-email-smtp' ),
				'description'      => __( 'Return sending statistics: totals for today and the last 7 days, a per-day breakdown, and per-provider totals.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::get_stats(),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'get-logs',
			array(
				'label'            => __( 'Get email logs', 'dadsfam-email-smtp' ),
				'description'      => __( 'Return recent email log entries (metadata only, never the message body). Supports paging and filtering by search text or status.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'per_page' => array( 'type' => 'integer' ),
						'page'     => array( 'type' => 'integer' ),
						'search'   => array( 'type' => 'string' ),
						'status'   => array(
							'type' => 'string',
							'enum' => array( 'sent', 'failed', 'blocked', 'suppressed', 'deferred' ),
						),
					),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::get_logs( is_array( $input ) ? $input : array() ),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'delete-log',
			array(
				'label'            => __( 'Delete a log entry', 'dadsfam-email-smtp' ),
				'description'      => __( 'Delete a single email log entry by its id.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array( 'type' => 'integer' ),
					),
					'required'   => array( 'id' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::delete_log( is_array( $input ) ? $input : array() ),
				'_destructive'     => true,
			)
		);

		self::add(
			'clear-logs',
			array(
				'label'            => __( 'Clear all email logs', 'dadsfam-email-smtp' ),
				'description'      => __( 'Delete every email log entry. This is irreversible. Emails DadsFam AI is holding back from a flood are kept until they are sent or deleted.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::clear_logs(),
				'_destructive'     => true,
				'_instructions'    => 'This permanently deletes all email logs. Ask the user to confirm before running.',
			)
		);

		self::add(
			'get-log-entry',
			array(
				'label'            => __( 'Get one log entry', 'dadsfam-email-smtp' ),
				'description'      => __( 'The full delivery record for one email: who it went to, which provider carried it, and the exact error if it failed. The stored message body and raw headers are never returned.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'The log entry id, as shown by get-logs.',
						),
					),
					'required'   => array( 'id' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::get_log_entry( is_array( $input ) ? $input : array() ),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'get-retry-queue',
			array(
				'label'            => __( 'List emails waiting to be retried', 'dadsfam-email-smtp' ),
				'description'      => __( 'Failed emails that are still eligible for another attempt, with the error that stopped each one. Retrying is a PRO feature; on a free site this shows what would be retried.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'limit'       => array(
							'type'        => 'integer',
							'description' => 'How many to return, up to 100. Defaults to 20.',
						),
						'max_retries' => array(
							'type'        => 'integer',
							'description' => 'Attempt ceiling to count against. Defaults to 3.',
						),
					),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::get_retry_queue( is_array( $input ) ? $input : array() ),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'export-settings',
			array(
				'label'            => __( 'Export the mail configuration', 'dadsfam-email-smtp' ),
				'description'      => __( 'Return this site\'s mail configuration in a form that can be applied to another site. The password is never included, and with PRO active the connections and routing rules come too, also without their passwords.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::export_settings(),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'import-settings',
			array(
				'label'            => __( 'Apply a mail configuration', 'dadsfam-email-smtp' ),
				'description'      => __( 'Apply a configuration produced by export-settings, so a fleet of sites can be set up the same way. Passwords are never carried across — the receiving site supplies its own before it can send.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => array(
							'type'        => 'object',
							'description' => 'The settings block from an export.',
						),
					),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Operations::import_settings( is_array( $input ) ? $input : array() ),
				'_idempotent'      => true,
				'_instructions'    => 'Say what will change on this site before applying it, and remind the owner that the password still has to be set here afterwards or sending will fail.',
			)
		);

		self::add(
			'get-system-report',
			array(
				'label'            => __( 'Get the support report', 'dadsfam-email-smtp' ),
				'description'      => __( 'Versions, the current mail configuration, the deliverability score with its SPF, DKIM and DMARC checks, and recent sending statistics in one call. This is what to gather before reporting a mail problem.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => DFSMTP_Operations::get_system_report(),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		if ( class_exists( 'DFSMTP_Brain' ) && ! DFSMTP_Brain::disabled() ) {
			self::register_brain_abilities();
		}

		/**
		 * Fires after the free SMTP abilities are registered, so the PRO add-on
		 * can register its own abilities in the same category.
		 */
		do_action( 'dfsmtp_register_abilities', self::CATEGORY );
	}

	/**
	 * DadsFam AI's abilities (2.2.0): what an AI assistant needs to answer
	 * "is email working on this site, and if not, why?" and to fix it.
	 */
	private static function register_brain_abilities(): void {
		self::add(
			'brain-status',
			array(
				'label'            => __( 'Is email working? (DadsFam AI)', 'dadsfam-email-smtp' ),
				'description'      => __( 'The one-sentence answer to "is this site\'s email working?", the 0–100 email health score, what needs a person (most urgent first), how many fixes are ready, the mode DadsFam AI runs in, and when it last checked. Start here.', 'dadsfam-email-smtp' ),
				'execute_callback' => static function () {
					$snap = DFSMTP_Brain::snapshot();
					return array(
						'status'   => $snap['status'],
						'findings' => $snap['findings'],
						'fixes'    => count( $snap['fixes'] ),
						'mode'     => $snap['settings']['mode'],
						'totals'   => $snap['pulse']['totals'] ?? array(),
						'learned'  => ! empty( $snap['pulse']['learned'] ),
						'checked'  => $snap['state'],
					);
				},
				'_readonly'        => true,
			)
		);

		self::add(
			'ask',
			array(
				'label'            => __( 'Ask DadsFam AI about email', 'dadsfam-email-smtp' ),
				'description'      => __( 'Ask a question about this site\'s email in plain words ("did sarah@example.com get her receipt?", "why did emails fail this week?", "what does 535 mean?", "is my SPF right?"). Answered from the site\'s own log, settings and checks. Returns the answer, detail cards and the actions a person could take; asking never changes anything.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'question' => array(
							'type'        => 'string',
							'description' => 'The question, as a person would ask it.',
						),
					),
					'required'   => array( 'question' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Brain_Ask::answer( sanitize_textarea_field( (string) ( is_array( $input ) ? ( $input['question'] ?? '' ) : '' ) ) ),
				'_readonly'        => true,
			)
		);

		self::add(
			'run-doctor',
			array(
				'label'            => __( 'Check everything (DadsFam AI Doctor)', 'dadsfam-email-smtp' ),
				'description'      => __( 'Run the full examination now: settings, another mail plugin taking over, staging mode, a real sign-in to the mail server (nothing is sent), its certificate, encryption, the From address, SPF evaluated against how the site really sends, DKIM (found by itself), DMARC, MX, logging, scheduled tasks and the log table. Takes 10–40 seconds. Returns every check with plain-English detail, steps and any DNS record to add.', 'dadsfam-email-smtp' ),
				'execute_callback' => static function () {
					$exam = DFSMTP_Brain::examine_now();
					return array(
						'counts' => $exam['counts'],
						'checks' => $exam['checks'],
						'probe'  => $exam['probe'],
						'fixes'  => DFSMTP_Brain::fixes(),
					);
				},
			)
		);

		self::add(
			'explain-error',
			array(
				'label'            => __( 'Explain a mail error', 'dadsfam-email-smtp' ),
				'description'      => __( 'Explain what a mail server meant: paste the error text or just a code (535, 550 5.1.1, 5.7.8). Returns what went wrong in plain English, why, the steps to fix it, and whether sending again can work (later, after a fix, or never). Knows the wording of Gmail, Microsoft 365, SendGrid, Amazon SES, Mailgun, Brevo, Postmark, Zoho, Yahoo and cPanel hosting.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'error' => array(
							'type'        => 'string',
							'description' => 'The error text or code.',
						),
					),
					'required'   => array( 'error' ),
				),
				'execute_callback' => static function ( $input ) {
					$error = sanitize_textarea_field( (string) ( is_array( $input ) ? ( $input['error'] ?? '' ) : '' ) );
					$code  = DFSMTP_Brain_Errors::explain_code( $error );
					return ! empty( $code ) ? $code : DFSMTP_Brain_Errors::read( $error );
				},
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'list-fixes',
			array(
				'label'            => __( 'List the fixes DadsFam AI has ready', 'dadsfam-email-smtp' ),
				'description'      => __( 'Repairs DadsFam AI has prepared from its last checks: what is wrong, what the fix does, and whether it is safe (proven before it changes anything). Apply one with apply-fix.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => array( 'fixes' => DFSMTP_Brain::fixes() ),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'apply-fix',
			array(
				'label'            => __( 'Apply a DadsFam AI fix', 'dadsfam-email-smtp' ),
				'description'      => __( 'Apply one prepared fix by its id (from list-fixes). Connection fixes switch only to a server, port and encryption that has just signed in with the site\'s own password. Returns what changed; every change goes in the diary and can be undone with undo-change.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'string',
							'description' => 'The fix id from list-fixes.',
						),
					),
					'required'   => array( 'id' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Brain::apply_fix( preg_replace( '/[^a-f0-9]/', '', (string) ( is_array( $input ) ? ( $input['id'] ?? '' ) : '' ) ), 'ability' ),
				'_instructions'    => 'Tell the user what the fix changes before applying it.',
			)
		);

		self::add(
			'undo-change',
			array(
				'label'            => __( 'Undo a change DadsFam AI made', 'dadsfam-email-smtp' ),
				'description'      => __( 'Put back what one diary entry changed (ids from get-diary). A setting someone has changed by hand since is left alone.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'entry' => array(
							'type'        => 'integer',
							'description' => 'The diary entry id.',
						),
					),
					'required'   => array( 'entry' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Brain::undo( absint( is_array( $input ) ? ( $input['entry'] ?? 0 ) : 0 ), 'ability' ),
			)
		);

		self::add(
			'set-brain-mode',
			array(
				'label'            => __( 'Set how DadsFam AI works', 'dadsfam-email-smtp' ),
				'description'      => __( '"ask": prepare and explain fixes, change nothing until a person applies one. "autopilot": also apply the safe fixes by itself, watch them and put back any that make things worse. "off": pause all checking.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'mode' => array(
							'type' => 'string',
							'enum' => array( 'ask', 'autopilot', 'off' ),
						),
					),
					'required'   => array( 'mode' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Brain::update_settings( array( 'mode' => sanitize_key( (string) ( is_array( $input ) ? ( $input['mode'] ?? '' ) : '' ) ) ) ),
				'_idempotent'      => true,
				'_instructions'    => 'Only switch to autopilot when the site owner has asked for it.',
			)
		);

		self::add(
			'get-diary',
			array(
				'label'            => __( 'What DadsFam AI has changed', 'dadsfam-email-smtp' ),
				'description'      => __( 'The diary, newest first: every change DadsFam AI made (by itself on Autopilot, or because someone applied a fix), what each one replaced, and whether it was undone.', 'dadsfam-email-smtp' ),
				'execute_callback' => static fn() => array( 'diary' => array_slice( array_reverse( DFSMTP_Brain::diary() ), 0, 50 ) ),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'get-streams',
			array(
				'label'            => __( 'What the site sends (DadsFam AI)', 'dadsfam-email-smtp' ),
				'description'      => __( 'What DadsFam AI has learned from the last 4 weeks: each kind of email the site sends (order receipts, password resets, each form plugin…), how many, how regularly, the latest failures, the hour-by-hour rhythm, and anything unusual (a kind gone quiet, a surge, a failure spike, a slow server).', 'dadsfam-email-smtp' ),
				'execute_callback' => static function () {
					$p = DFSMTP_Brain_Pulse::snapshot();
					return array(
						'learned'   => ! empty( $p['learned'] ),
						'days'      => (int) ( $p['days'] ?? 0 ),
						'totals'    => $p['totals'] ?? array(),
						'streams'   => $p['streams'] ?? array(),
						'anomalies' => $p['anomalies'] ?? array(),
						'hours'     => $p['hours'] ?? array(),
						'latency'   => $p['latency'] ?? array(),
						'bounces'   => $p['bounces'] ?? array(),
						'typos'     => $p['typos'] ?? array(),
					);
				},
				'_readonly'        => true,
			)
		);

		self::add(
			'find-email',
			array(
				'label'            => __( 'Find an email in the log', 'dadsfam-email-smtp' ),
				'description'      => __( 'Look up what happened to email for someone or something: an address, a domain, a person\'s name (matched against users and recent customers too), an order number (with WooCommerce, the customer\'s own emails for that order), or words from the subject. Returns each email with its status and, for failures, the reason in plain English.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array(
							'type'        => 'string',
							'description' => 'Address, domain, name, "order 1234", or subject words.',
						),
						'days'  => array(
							'type'        => 'integer',
							'description' => 'How far back to look. Defaults to 30; 0 searches the whole log.',
						),
					),
					'required'   => array( 'query' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Brain_Answers::search(
					sanitize_text_field( (string) ( is_array( $input ) ? ( $input['query'] ?? '' ) : '' ) ),
					absint( is_array( $input ) ? ( $input['days'] ?? 30 ) : 30 )
				),
				'_readonly'        => true,
				'_idempotent'      => true,
			)
		);

		self::add(
			'resend-email',
			array(
				'label'            => __( 'Send a logged email again', 'dadsfam-email-smtp' ),
				'description'      => __( 'Send one email from the log again, to the same people, with the same Reply-To. A failed email that goes through is marked sent, so it is never retried twice. Returns whether it went and, if not, why.', 'dadsfam-email-smtp' ),
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'The log entry id (from find-email or get-logs).',
						),
					),
					'required'   => array( 'id' ),
				),
				'execute_callback' => static fn( $input ) => DFSMTP_Mailer::instance()->resend_logged( absint( is_array( $input ) ? ( $input['id'] ?? 0 ) : 0 ) ),
				'_instructions'    => 'This sends a real email. Confirm with the user first.',
			)
		);
	}
}

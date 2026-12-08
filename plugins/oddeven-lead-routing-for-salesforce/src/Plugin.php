<?php
/**
 * Plugin container and bootstrap.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting;

// Above the imports rather than below them, which is where every other file in this
// plugin puts it. This file's import list is forty-odd lines long, and the WordPress
// Plugin Check only looks at the top of a file for this guard -- so a guard sitting
// after the imports reads to the reviewer's tooling as no guard at all.
defined( 'ABSPATH' ) || exit;

use OddevenLeadRouting\Adapters\Cf7Adapter;
use OddevenLeadRouting\Adapters\CustomFormAdapter;
use OddevenLeadRouting\Adapters\CustomFormRegistry;
use OddevenLeadRouting\Adapters\FormidableAdapter;
use OddevenLeadRouting\Admin\CustomFormsPage;
use OddevenLeadRouting\Admin\Notices;
use OddevenLeadRouting\Admin\SettingsPage;
use OddevenLeadRouting\Admin\SiteHealth;
use OddevenLeadRouting\Admin\ActivityPage;
use OddevenLeadRouting\Admin\ConnectionHealth;
use OddevenLeadRouting\Admin\ConnectionsPage;
use OddevenLeadRouting\Admin\FeedsPage;
use OddevenLeadRouting\Admin\FormsPage;
use OddevenLeadRouting\Admin\DashboardWidget;
use OddevenLeadRouting\Admin\DeadLetterAlert;
use OddevenLeadRouting\Admin\IncumbentDetector;
use OddevenLeadRouting\Admin\KeyOffer;
use OddevenLeadRouting\Admin\LiveFormPanel;
use OddevenLeadRouting\Admin\DashboardPage;
use OddevenLeadRouting\Cli\Commands;
use OddevenLeadRouting\Cli\ConfigCommand;
use OddevenLeadRouting\Cli\OrgCommand;
use OddevenLeadRouting\Config\Exporter;
use OddevenLeadRouting\Config\Importer;
use OddevenLeadRouting\Contracts\FormAdapterInterface;
use OddevenLeadRouting\Pipeline\Intake;
use OddevenLeadRouting\Privacy\PersonalData;
use OddevenLeadRouting\Queue\Dispatcher;
use OddevenLeadRouting\Queue\Retention;
use OddevenLeadRouting\Queue\Scheduler;
use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\LogRepository;
use OddevenLeadRouting\Data\Migrations;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\Http\Client;
use OddevenLeadRouting\Mapping\MappingEngine;
use OddevenLeadRouting\Salesforce\ApiVersionDiscovery;
use OddevenLeadRouting\Salesforce\ObjectDescriber;
use OddevenLeadRouting\Salesforce\AuthProviderRegistry;
use OddevenLeadRouting\Salesforce\AuthorizationCodeFlow;
use OddevenLeadRouting\Salesforce\AuthorizationSession;
use OddevenLeadRouting\Salesforce\ClientCredentialsProvider;
use OddevenLeadRouting\Salesforce\OrgProfile;
use OddevenLeadRouting\Salesforce\RestTransport;
use OddevenLeadRouting\Salesforce\TransportRegistry;
use OddevenLeadRouting\Salesforce\WebServerProvider;
use OddevenLeadRouting\Salesforce\WebToLeadTransport;
use OddevenLeadRouting\Security\Encryption;
use OddevenLeadRouting\Support\Logger;
use wpdb;

/**
 * Wires the plugin together and holds its long lived services.
 *
 * Deliberately a small hand written container rather than a dependency injection
 * library: the object graph is shallow, and a runtime dependency beyond Action
 * Scheduler is not permitted.
 *
 * Services are created lazily, so a request that never touches the database never
 * builds a repository.
 */
final class Plugin {

	/**
	 * Option holding the minimum level written to the logs table.
	 */
	public const OPTION_LOG_LEVEL = 'lbsf_log_level';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Absolute path of the main plugin file.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Encryption service.
	 *
	 * @var Encryption|null
	 */
	private $encryption = null;

	/**
	 * Connection repository.
	 *
	 * @var ConnectionRepository|null
	 */
	private $connections = null;

	/**
	 * Feed repository.
	 *
	 * @var FeedRepository|null
	 */
	private $feeds = null;

	/**
	 * Submission repository.
	 *
	 * @var SubmissionRepository|null
	 */
	private $submissions = null;

	/**
	 * Log repository.
	 *
	 * @var LogRepository|null
	 */
	private $logs = null;

	/**
	 * Logger.
	 *
	 * @var Logger|null
	 */
	private $logger = null;

	/**
	 * Admin notices.
	 *
	 * @var Notices|null
	 */
	private $notices = null;

	/**
	 * Key generation offer, shared by the status region and the dashboard.
	 *
	 * @var KeyOffer|null
	 */
	private $key_offer = null;

	/**
	 * Site Health integration.
	 *
	 * @var SiteHealth|null
	 */
	private $site_health = null;

	/**
	 * Submissions queue screen.
	 *
	 * @var DashboardPage|null
	 */
	private $dashboard_page = null;

	/**
	 * Connections screen.
	 *
	 * @var ConnectionsPage|null
	 */
	private $connections_page = null;

	/**
	 * Feeds screen.
	 *
	 * @var FeedsPage|null
	 */
	private $feeds_page = null;

	/**
	 * Registered form adapters, keyed by source id.
	 *
	 * @var array<string, FormAdapterInterface>|null
	 */
	private $adapters = null;

	/**
	 * Custom forms screen.
	 *
	 * @var CustomFormsPage|null
	 */
	private $custom_forms_page = null;

	/**
	 * Declared custom forms and the field keys they have submitted.
	 *
	 * @var CustomFormRegistry|null
	 */
	private $custom_forms = null;

	/**
	 * HTTP client.
	 *
	 * @var Client|null
	 */
	private $http = null;

	/**
	 * Field mapper.
	 *
	 * @var MappingEngine|null
	 */
	private $mapper = null;

	/**
	 * Auth provider registry.
	 *
	 * @var AuthProviderRegistry|null
	 */
	private $auth_providers = null;

	/**
	 * Browser half of the web server OAuth flow.
	 *
	 * @var AuthorizationCodeFlow|null
	 */
	private $oauth_flow = null;

	/**
	 * Transport registry.
	 *
	 * @var TransportRegistry|null
	 */
	private $transports = null;

	/**
	 * Queue.
	 *
	 * @var Scheduler|null
	 */
	private $scheduler = null;

	/**
	 * Pipeline entry point.
	 *
	 * @var Intake|null
	 */
	private $intake = null;

	/**
	 * Queue worker.
	 *
	 * @var Dispatcher|null
	 */
	private $dispatcher = null;

	/**
	 * Retention sweep.
	 *
	 * @var Retention|null
	 */
	private $retention = null;

	/**
	 * Dead-letter alerting.
	 *
	 * @var DeadLetterAlert|null
	 */
	private $dead_letter_alert = null;

	/**
	 * Dashboard widget.
	 *
	 * @var DashboardWidget|null
	 */
	private $dashboard_widget = null;

	/**
	 * Settings screen.
	 *
	 * @var SettingsPage|null
	 */
	private $settings_page = null;

	/**
	 * Activity screen.
	 *
	 * @var ActivityPage|null
	 */
	private $activity_page = null;

	/**
	 * Forms screen.
	 *
	 * @var FormsPage|null
	 */
	private $forms_page = null;

	/**
	 * Salesforce object metadata.
	 *
	 * @var ObjectDescriber|null
	 */
	private $describer = null;

	/**
	 * Constructor.
	 *
	 * @param string $file    Absolute path of the main plugin file.
	 * @param string $version Plugin version.
	 */
	private function __construct( string $file, string $version ) {
		$this->file    = $file;
		$this->version = $version;
	}

	/**
	 * Shared instance.
	 *
	 * The first call must pass the plugin file and version; later calls ignore their
	 * arguments and return the existing instance.
	 *
	 * @param string $file    Absolute path of the main plugin file.
	 * @param string $version Plugin version.
	 * @return self
	 */
	public static function instance( string $file = '', string $version = '' ): self {
		if ( null === self::$instance ) {
			self::$instance = new self( $file, $version );
		}

		return self::$instance;
	}

	/**
	 * Register the plugin's hooks.
	 *
	 * Idempotent: calling it twice registers nothing twice.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Only WP-CLI can run a command, so nothing else should pay to load them.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Commands::register(
				new ConfigCommand(
					new Exporter( $this->connections(), $this->feeds(), $this->custom_forms() ),
					new Importer( $this->connections(), $this->feeds(), $this->custom_forms() )
				),
				new OrgCommand(
					$this->connections(),
					$this->feeds(),
					$this->submissions(),
					$this->auth_providers(),
					$this->scheduler(),
					$this->encryption()
				)
			);
		}

		// These three listen on hooks that fire in the queue worker, which can be any
		// request, so they cannot hide behind is_admin(). They are registered as
		// closures rather than by asking the container for the service, because
		// building the dispatcher builds the transports, the auth providers and the
		// HTTP client -- roughly a dozen classes that a visitor loading a page can
		// never use. Resolving on the hook keeps that cost with the work that needs it.
		add_action(
			Scheduler::HOOK_DISPATCH,
			function ( $uuid ): void {
				$this->dispatcher()->handle( $uuid );
			}
		);

		add_action(
			Scheduler::HOOK_RETENTION,
			function (): void {
				$this->retention()->sweep();
			}
		);

		add_action(
			'lbsf_submission_dead',
			function ( $id, $code = '' ): void {
				$this->dead_letter_alert()->record( $id, $code );
			},
			10,
			2
		);

		$this->register_adapters();

		// Core's privacy tools run their exporters from an admin-ajax request and their
		// erasers from wp-cron, so this cannot sit behind is_admin() -- a cron-driven
		// erasure would silently skip our data and report itself complete.
		( new PersonalData( $this->submissions(), $this->feeds() ) )->register();

		if ( is_admin() ) {
			$this->notices()->register();
			$this->site_health()->register();
			$this->dashboard_widget()->register();

			// Order matters here, and only for the screens. Every one of these hooks
			// admin_menu at the same priority, so they run in registration order, and
			// a submenu registered before its parent attaches to a menu that does not
			// exist yet -- which WordPress answers with "you are not allowed to access
			// this page" rather than anything resembling the actual problem.
			// DashboardPage owns the top level menu, so it goes first. The rest follow
			// in the order they appear in the menu, because every one of them hooks
			// admin_menu at the same priority and WordPress renders them in the order
			// they registered. FeedsPage sits among them despite having no menu entry
			// of its own -- it is the form editor, reached from Forms.
			$this->dashboard_page()->register();
			$this->forms_page()->register();
			$this->feeds_page()->register();
			$this->custom_forms_page()->register();
			$this->activity_page()->register();
			$this->connections_page()->register();
			$this->settings_page()->register();

			// A plugin updated by file copy never fires the activation hook, so the
			// migration is also checked here. It is single-flight and returns
			// immediately once the recorded version matches the code.
			add_action(
				'admin_init',
				function (): void {
					Migrations::maybe_run();

					// Same reasoning as the migration above: a plugin updated by file
					// copy never fires the activation hook, so a site upgrading into
					// this version would keep a registered handler and no scheduled
					// sweep. ensure_retention_sweep() returns immediately once the
					// action exists.
					$this->scheduler()->ensure_retention_sweep();

					// And the capabilities, for the same reason plus a worse one: the
					// bootstrap's guard clauses return above register_activation_hook(),
					// so activating on a host without sodium marks the plugin active
					// having granted nobody anything. Enable sodium afterwards and the
					// tables appear here while the administrator is told they lack
					// permission to view their own screens. Idempotent, and writes
					// nothing once the roles already hold the capabilities.
					Activator::ensure_baseline();
				}
			);
		}

		/**
		 * Fires once the plugin's services are available.
		 *
		 * Form adapters and transports register on this hook.
		 *
		 * @param Plugin $plugin The plugin container.
		 */
		do_action( 'lbsf_booted', $this );
	}

	/**
	 * Absolute path of the main plugin file.
	 *
	 * @return string
	 */
	public function get_file(): string {
		return $this->file;
	}

	/**
	 * Plugin version.
	 *
	 * @return string
	 */
	public function get_version(): string {
		return $this->version;
	}

	/**
	 * Absolute path of the plugin directory, with a trailing slash.
	 *
	 * @return string
	 */
	public function get_dir(): string {
		return plugin_dir_path( $this->file );
	}

	/**
	 * Public url of the plugin directory, with a trailing slash.
	 *
	 * @return string
	 */
	public function get_url(): string {
		return plugin_dir_url( $this->file );
	}

	/**
	 * Encryption service.
	 *
	 * @return Encryption
	 */
	public function encryption(): Encryption {
		if ( null === $this->encryption ) {
			$this->encryption = new Encryption();
		}

		return $this->encryption;
	}

	/**
	 * Connection repository.
	 *
	 * @return ConnectionRepository
	 */
	public function connections(): ConnectionRepository {
		if ( null === $this->connections ) {
			$this->connections = new ConnectionRepository( self::db(), $this->encryption() );
		}

		return $this->connections;
	}

	/**
	 * Feed repository.
	 *
	 * @return FeedRepository
	 */
	public function feeds(): FeedRepository {
		if ( null === $this->feeds ) {
			$this->feeds = new FeedRepository( self::db() );
		}

		return $this->feeds;
	}

	/**
	 * Submission repository.
	 *
	 * @return SubmissionRepository
	 */
	public function submissions(): SubmissionRepository {
		if ( null === $this->submissions ) {
			$this->submissions = new SubmissionRepository( self::db(), $this->encryption() );
		}

		return $this->submissions;
	}

	/**
	 * Log repository.
	 *
	 * @return LogRepository
	 */
	public function logs(): LogRepository {
		if ( null === $this->logs ) {
			$this->logs = new LogRepository( self::db() );
		}

		return $this->logs;
	}

	/**
	 * Logger.
	 *
	 * @return Logger
	 */
	public function logger(): Logger {
		if ( null === $this->logger ) {
			$level = get_option( self::OPTION_LOG_LEVEL, Logger::LEVEL_INFO );

			$this->logger = new Logger( $this->logs(), is_string( $level ) ? $level : Logger::LEVEL_INFO );
		}

		return $this->logger;
	}

	/**
	 * Admin notices.
	 *
	 * @return Notices
	 */
	public function notices(): Notices {
		if ( null === $this->notices ) {
			$this->notices = new Notices( $this->encryption(), $this->key_offer() );
		}

		return $this->notices;
	}

	/**
	 * The offer to generate an encryption key from the admin.
	 *
	 * @return KeyOffer
	 */
	public function key_offer(): KeyOffer {
		if ( null === $this->key_offer ) {
			$this->key_offer = new KeyOffer( $this->encryption() );
		}

		return $this->key_offer;
	}

	/**
	 * Queue.
	 *
	 * @return Scheduler
	 */
	public function scheduler(): Scheduler {
		if ( null === $this->scheduler ) {
			$this->scheduler = new Scheduler();
		}

		return $this->scheduler;
	}

	/**
	 * Pipeline entry point, used by every form adapter.
	 *
	 * @return Intake
	 */
	public function intake(): Intake {
		if ( null === $this->intake ) {
			$this->intake = new Intake(
				$this->submissions(),
				$this->feeds(),
				$this->mapper(),
				$this->encryption(),
				$this->scheduler(),
				$this->logger()
			);
		}

		return $this->intake;
	}

	/**
	 * Queue worker.
	 *
	 * @return Dispatcher
	 */
	public function dispatcher(): Dispatcher {
		if ( null === $this->dispatcher ) {
			$this->dispatcher = new Dispatcher(
				$this->submissions(),
				$this->feeds(),
				$this->connections(),
				$this->transports(),
				$this->scheduler(),
				$this->logger()
			);
		}

		return $this->dispatcher;
	}

	/**
	 * Retention sweep.
	 *
	 * @return Retention
	 */
	public function retention(): Retention {
		if ( null === $this->retention ) {
			$this->retention = new Retention(
				$this->submissions(),
				$this->logs(),
				$this->logger()
			);
		}

		return $this->retention;
	}

	/**
	 * Dead-letter email alerting.
	 *
	 * @return DeadLetterAlert
	 */
	public function dead_letter_alert(): DeadLetterAlert {
		if ( null === $this->dead_letter_alert ) {
			$this->dead_letter_alert = new DeadLetterAlert( $this->submissions() );
		}

		return $this->dead_letter_alert;
	}

	/**
	 * Salesforce object metadata.
	 *
	 * @return ObjectDescriber
	 */
	public function describer(): ObjectDescriber {
		if ( null === $this->describer ) {
			$this->describer = new ObjectDescriber( $this->http(), $this->connections(), $this->auth_providers() );
		}

		return $this->describer;
	}

	/**
	 * Declared custom forms and the field keys they have submitted.
	 *
	 * Shared between the adapter, which writes observed keys, and the screen, which
	 * reads them. One instance so both see the same option in the same request.
	 *
	 * @return CustomFormRegistry
	 */
	public function custom_forms(): CustomFormRegistry {
		if ( null === $this->custom_forms ) {
			$this->custom_forms = new CustomFormRegistry();
		}

		return $this->custom_forms;
	}

	/**
	 * Custom forms screen.
	 *
	 * @return CustomFormsPage
	 */
	public function custom_forms_page(): CustomFormsPage {
		if ( null === $this->custom_forms_page ) {
			$this->custom_forms_page = new CustomFormsPage( $this->custom_forms() );
		}

		return $this->custom_forms_page;
	}

	/**
	 * Forms screen.
	 *
	 * @return FormsPage
	 */
	public function forms_page(): FormsPage {
		if ( null === $this->forms_page ) {
			$this->forms_page = new FormsPage(
				$this->feeds(),
				$this->submissions(),
				$this->connections(),
				$this->adapters(),
				new IncumbentDetector()
			);
		}

		return $this->forms_page;
	}

	/**
	 * Activity screen.
	 *
	 * @return ActivityPage
	 */
	public function activity_page(): ActivityPage {
		if ( null === $this->activity_page ) {
			$this->activity_page = new ActivityPage(
				$this->submissions(),
				$this->feeds(),
				$this->connections(),
				$this->adapters(),
				$this->scheduler()
			);
		}

		return $this->activity_page;
	}

	/**
	 * Settings screen.
	 *
	 * @return SettingsPage
	 */
	public function settings_page(): SettingsPage {
		if ( null === $this->settings_page ) {
			$this->settings_page = new SettingsPage( $this->dead_letter_alert() );
		}

		return $this->settings_page;
	}

	/**
	 * Dashboard delivery summary.
	 *
	 * @return DashboardWidget
	 */
	public function dashboard_widget(): DashboardWidget {
		if ( null === $this->dashboard_widget ) {
			$this->dashboard_widget = new DashboardWidget( $this->submissions() );
		}

		return $this->dashboard_widget;
	}

	/**
	 * HTTP client.
	 *
	 * The only object in the plugin that touches the network.
	 *
	 * @return Client
	 */
	public function http(): Client {
		if ( null === $this->http ) {
			$this->http = new Client();
		}

		return $this->http;
	}

	/**
	 * Field mapper.
	 *
	 * @return MappingEngine
	 */
	public function mapper(): MappingEngine {
		if ( null === $this->mapper ) {
			$this->mapper = new MappingEngine();
		}

		return $this->mapper;
	}

	/**
	 * Auth providers, keyed by OAuth flow.
	 *
	 * The web server flow with PKCE registers here when it lands, and nothing else
	 * changes: transports resolve a provider through this registry and never learn
	 * which flow answered.
	 *
	 * @return AuthProviderRegistry
	 */
	public function auth_providers(): AuthProviderRegistry {
		if ( null === $this->auth_providers ) {
			$registry = new AuthProviderRegistry();
			$registry->add( new ClientCredentialsProvider( $this->http(), $this->connections() ) );
			$registry->add( new WebServerProvider( $this->http(), $this->connections() ) );

			/**
			 * Fires so additional OAuth flows can register themselves.
			 *
			 * @param AuthProviderRegistry $registry Provider registry.
			 */
			do_action( 'lbsf_register_auth_providers', $registry );

			$this->auth_providers = $registry;
		}

		return $this->auth_providers;
	}

	/**
	 * The consent round trip for the web server OAuth flow.
	 *
	 * Deliberately not part of the auth registry. The registry answers the pipeline's
	 * question -- give me a token for this connection -- which must work unattended.
	 * This needs a browser, a redirect and a cookie, and is only ever reached from an
	 * administrator's own screen.
	 *
	 * @return AuthorizationCodeFlow
	 */
	public function oauth_flow(): AuthorizationCodeFlow {
		if ( null === $this->oauth_flow ) {
			$this->oauth_flow = new AuthorizationCodeFlow(
				$this->http(),
				$this->connections(),
				new AuthorizationSession( $this->encryption() )
			);
		}

		return $this->oauth_flow;
	}

	/**
	 * Transports, keyed by feed transport id.
	 *
	 * @return TransportRegistry
	 */
	public function transports(): TransportRegistry {
		if ( null === $this->transports ) {
			$registry = new TransportRegistry();
			$registry->add(
				RestTransport::ID,
				new RestTransport( $this->http(), $this->connections(), $this->auth_providers(), $this->mapper() )
			);
			$registry->add(
				WebToLeadTransport::ID,
				new WebToLeadTransport( $this->http(), $this->mapper(), $this->connections() )
			);

			/**
			 * Fires so additional transports can register themselves.
			 *
			 * @param TransportRegistry $registry Transport registry.
			 */
			do_action( 'lbsf_register_transports', $registry );

			$this->transports = $registry;
		}

		return $this->transports;
	}

	/**
	 * Connections screen.
	 *
	 * @return ConnectionsPage
	 */
	public function connections_page(): ConnectionsPage {
		if ( null === $this->connections_page ) {
			$this->connections_page = new ConnectionsPage(
				$this->connections(),
				$this->auth_providers(),
				new ApiVersionDiscovery( $this->http() ),
				$this->logger(),
				$this->oauth_flow(),
				new ConnectionHealth(
					$this->feeds(),
					$this->submissions(),
					$this->auth_providers(),
					new OrgProfile( $this->http() )
				)
			);
		}

		return $this->connections_page;
	}

	/**
	 * Feeds screen.
	 *
	 * @return FeedsPage
	 */
	public function feeds_page(): FeedsPage {
		if ( null === $this->feeds_page ) {
			$this->feeds_page = new FeedsPage( $this->feeds(), $this->connections(), $this->transports(), $this->adapters(), new IncumbentDetector(), $this->describer(), new LiveFormPanel( $this->http(), $this->connections() ) );
		}

		return $this->feeds_page;
	}

	/**
	 * Registered form adapters, keyed by source id.
	 *
	 * Built once and reused, so the feed editor lists exactly the sources that are
	 * actually hooked up rather than a hardcoded menu.
	 *
	 * @return array<string, FormAdapterInterface>
	 */
	public function adapters(): array {
		if ( null === $this->adapters ) {
			$adapters = array(
				new Cf7Adapter( $this->intake(), $this->logger() ),
				new CustomFormAdapter( $this->intake(), $this->logger(), $this->custom_forms() ),
				new FormidableAdapter( $this->intake(), $this->logger() ),
			);

			/**
			 * Filters the registered form adapters.
			 *
			 * @param array<int, FormAdapterInterface> $adapters Adapters.
			 * @param Plugin                           $plugin   Container.
			 */
			$adapters = apply_filters( 'lbsf_form_adapters', $adapters, $this );
			$keyed    = array();

			foreach ( $adapters as $adapter ) {
				if ( $adapter instanceof FormAdapterInterface ) {
					$keyed[ $adapter->get_source_id() ] = $adapter;
				}
			}

			$this->adapters = $keyed;
		}

		return $this->adapters;
	}

	/**
	 * Submissions queue screen.
	 *
	 * @return DashboardPage
	 */
	public function dashboard_page(): DashboardPage {
		if ( null === $this->dashboard_page ) {
			$this->dashboard_page = new DashboardPage(
				$this->submissions(),
				$this->feeds(),
				$this->connections(),
				$this->encryption(),
				$this->adapters(),
				$this->notices(),
				$this->key_offer()
			);
		}

		return $this->dashboard_page;
	}

	/**
	 * Site Health integration.
	 *
	 * @return SiteHealth
	 */
	public function site_health(): SiteHealth {
		if ( null === $this->site_health ) {
			$this->site_health = new SiteHealth( $this->encryption(), $this->scheduler() );
		}

		return $this->site_health;
	}

	/**
	 * Hook every form adapter into its host plugin.
	 *
	 * Each adapter decides for itself whether its host plugin is present, so a site
	 * without Contact Form 7 simply registers nothing.
	 *
	 * @return void
	 */
	private function register_adapters(): void {
		foreach ( $this->adapters() as $adapter ) {
			$adapter->register();
		}
	}

	/**
	 * WordPress database handle.
	 *
	 * @return wpdb
	 */
	private static function db(): wpdb {
		global $wpdb;

		return $wpdb;
	}
}

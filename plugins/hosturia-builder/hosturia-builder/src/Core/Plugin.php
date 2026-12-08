<?php
/**
 * Plugin bootstrap and service wiring.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Admin\EditLinks;
use Hosturia\Builder\Admin\EditorPage;
use Hosturia\Builder\Admin\SchemaNotice;
use Hosturia\Builder\Admin\SettingsPage;
use Hosturia\Builder\Admin\ToolsPage;
use Hosturia\Builder\Cli\MakeWidgetCommand;
use Hosturia\Builder\Cache\CacheInvalidator;
use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\MenuRepository;
use Hosturia\Builder\Data\SchemaManager;
use Hosturia\Builder\Data\SettingsRepository;
use Hosturia\Builder\Document\DocumentValidator;
use Hosturia\Builder\Frontend\CanvasMode;
use Hosturia\Builder\Frontend\PageController;
use Hosturia\Builder\Performance\FrontendOptimizer;
use Hosturia\Builder\Rendering\Renderer;
use Hosturia\Builder\Rendering\ScriptOutput;
use Hosturia\Builder\Rendering\StyleOutput;
use Hosturia\Builder\Rest\DocumentsController;
use Hosturia\Builder\Rest\EditorSettingsController;
use Hosturia\Builder\Dynamic\DynamicTagRegistry;
use Hosturia\Builder\Dynamic\TagResolver;
use Hosturia\Builder\Woo\WooIntegration;
use Hosturia\Builder\Seo\PlainContent;
use Hosturia\Builder\Integration\PolylangIntegration;
use Hosturia\Builder\ThemeBuilder\PreviewTargets;
use Hosturia\Builder\Rest\LibraryController;
use Hosturia\Builder\Library\Importer;
use Hosturia\Builder\Library\LocalLibrary;
use Hosturia\Builder\Styling\ClassNameValidator;
use Hosturia\Builder\Styling\ClassCollector;
use Hosturia\Builder\Styling\ClassResolver;
use Hosturia\Builder\Styling\DocumentCssGenerator;
use Hosturia\Builder\Styling\DocumentStyleWriter;
use Hosturia\Builder\Styling\UtilityIndex;
use Hosturia\Builder\Styling\CssStore;
use Hosturia\Builder\Styling\StyleFreshness;
use Hosturia\Builder\Styling\StyleTokens;
use Hosturia\Builder\Widgets\ControlSanitizer;
use Hosturia\Builder\Widgets\DefinitionValidator;
use Hosturia\Builder\Widgets\JsonWidgetLoader;
use Hosturia\Builder\Widgets\TemplateEngine;
use Hosturia\Builder\Forms\FormHandler;
use Hosturia\Builder\Frontend\ColorScheme;
use Hosturia\Builder\Forms\SubmissionPostType;
use Hosturia\Builder\Forms\SubmissionPrivacy;
use Hosturia\Builder\Rest\FormController;

/**
 * Wires services and registers hooks. Only cheap objects are created on
 * every request; the widget registry, validator and renderer are built
 * on first use.
 */
final class Plugin {

	/**
	 * The container.
	 *
	 * @var ServiceContainer|null
	 */
	private static ?ServiceContainer $container = null;

	/**
	 * Whether boot() already ran in this request.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		$container = self::build_container();

		// Without its tables the plugin stays off: no container for add-ons and themes, no "loaded" action.
		if ( ! self::register_hooks( $container ) ) {
			return;
		}
		self::$container = $container;

		/**
		 * Fires when Hosturia Builder is ready. Add-ons hook in here.
		 *
		 * @param ServiceContainer $container Services.
		 */
		do_action( 'hosturia_builder/loaded', self::$container );
	}

	/**
	 * The container (for add-ons).
	 */
	public static function container(): ?ServiceContainer {
		return self::$container;
	}

	/**
	 * Register all services.
	 */
	private static function build_container(): ServiceContainer {
		$c = new ServiceContainer();

		$c->set( SettingsRepository::class, static fn() => new SettingsRepository() );
		$c->set( UploadsDirectory::class, static fn() => new UploadsDirectory() );
		$c->set( LoggerInterface::class, static fn( $c ) => new Logger( $c->get( SettingsRepository::class ) ) );
		$c->set( SchemaManager::class, static fn( $c ) => new SchemaManager( $c->get( LoggerInterface::class ) ) );
		$c->set( DocumentRepository::class, static fn() => new DocumentRepository() );
		$c->set( TemplateEngine::class, static fn() => new TemplateEngine() );
		$c->set( ClassNameValidator::class, static fn() => new ClassNameValidator() );
		$c->set( UtilityIndex::class, static fn() => new UtilityIndex( HOSTURIA_BUILDER_PATH . 'assets/build/utility-index.php' ) );
		$c->set( ClassResolver::class, static fn( $c ) => new ClassResolver( $c->get( UtilityIndex::class ) ) );
		$c->set( ClassCollector::class, static fn( $c ) => new ClassCollector( $c->get( UtilityIndex::class ), static fn() => $c->get( ComponentRegistry::class ) ) );
		$c->set( DocumentCssGenerator::class, static fn( $c ) => new DocumentCssGenerator( $c->get( ClassCollector::class ), $c->get( ClassResolver::class ), $c->get( UtilityIndex::class ) ) );
		$c->set(
			DocumentStyleWriter::class,
			static fn( $c ) => new DocumentStyleWriter(
				$c->get( DocumentRepository::class ),
				$c->get( DocumentCssGenerator::class ),
				$c->get( CssStore::class ),
				static fn() => $c->get( StyleFreshness::class ),
				$c->get( LoggerInterface::class )
			)
		);
		$c->set( CssStore::class, static fn( $c ) => new CssStore( $c->get( UploadsDirectory::class ) ) );
		$c->set( StyleTokens::class, static fn( $c ) => new StyleTokens( $c->get( SettingsRepository::class ) ) );
		$c->set( CacheInvalidator::class, static fn( $c ) => new CacheInvalidator( $c->get( DocumentRepository::class ) ) );
		$c->set( FrontendOptimizer::class, static fn( $c ) => new FrontendOptimizer( $c->get( SettingsRepository::class ) ) );
		$c->set(
			ScriptOutput::class,
			static fn( $c ) => new ScriptOutput(
				static fn(): array => array_values( array_unique( array_filter( array_map( 'trim', explode( ',', implode( ',', array_map( static fn( $w ): string => $w->get_script(), $c->get( ComponentRegistry::class )->all() ) ) ) ) ) ) )
			)
		);
		$c->set(
			StyleOutput::class,
			static fn( $c ) => new StyleOutput(
				$c->get( SettingsRepository::class ),
				$c->get( CssStore::class ),
				$c->get( StyleTokens::class ),
				$c->get( ScriptOutput::class ),
				static fn( int $post_id ) => $c->get( DocumentRepository::class )->find( $post_id )
			)
		);
		ThemeBuilderModule::services( $c );

		$c->set( ControlSanitizer::class, static fn( $c ) => new ControlSanitizer( $c->get( ClassNameValidator::class ) ) );
		$c->set(
			DefinitionValidator::class,
			static fn( $c ) => new DefinitionValidator( $c->get( ClassNameValidator::class ), $c->get( ControlSanitizer::class ), $c->get( TemplateEngine::class ) )
		);

		$c->set(
			ComponentRegistry::class,
			static function ( $c ) {
				$registry = new ComponentRegistry(
					$c->get( TemplateEngine::class ),
					$c->get( LoggerInterface::class ),
					new JsonWidgetLoader( $c->get( DefinitionValidator::class ), $c->get( LoggerInterface::class ) )
				);
				$registry->boot();
				return $registry;
			}
		);

		$c->set(
			DocumentValidator::class,
			static fn( $c ) => new DocumentValidator(
				$c->get( ComponentRegistry::class ),
				$c->get( ControlSanitizer::class ),
				$c->get( ClassNameValidator::class ),
				$c->get( LoggerInterface::class )
			)
		);

		$c->set( StyleFreshness::class, static fn( $c ) => new StyleFreshness( $c->get( ComponentRegistry::class ), $c->get( DocumentRepository::class ) ) );

		$c->set(
			Renderer::class,
			static fn( $c ) => new Renderer( $c->get( ComponentRegistry::class ), $c->get( TemplateEngine::class ), $c->get( LoggerInterface::class ), static fn() => $c->get( TagResolver::class ) )
		);
		$c->set( DynamicTagRegistry::class, static fn() => new DynamicTagRegistry() );
		$c->set( TagResolver::class, static fn( $c ) => new TagResolver( $c->get( DynamicTagRegistry::class ), $c->get( ControlSanitizer::class ) ) );

		return $c;
	}

	/**
	 * Register hooks for the current request type.
	 *
	 * @param ServiceContainer $c Container.
	 * @return bool False when the database tables are missing (nothing was registered but the notice).
	 */
	private static function register_hooks( ServiceContainer $c ): bool {
		/** Tables. @var SchemaManager $schema */
		$schema    = $c->get( SchemaManager::class );
		$installed = is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ? $schema->maybe_upgrade() : $schema->is_installed();

		// Without its tables the plugin stays off (nothing queries a missing table) and says why.
		if ( ! $installed ) {
			if ( is_admin() ) {
				( new SchemaNotice() )->register();
			}
			return false;
		}

		add_action(
			'rest_api_init',
			static function () use ( $c ): void {
				( new DocumentsController(
					static fn() => $c->get( DocumentValidator::class ),
					$c->get( DocumentRepository::class ),
					static fn() => $c->get( DocumentStyleWriter::class ),
					$c->get( CacheInvalidator::class ),
					$c->get( LoggerInterface::class )
				) )->register_routes();
			}
		);

		add_action(
			'rest_api_init',
			static fn() => ( new EditorSettingsController( $c->get( SettingsRepository::class ), $c->get( StyleTokens::class ) ) )->register_routes()
		);

		add_action(
			'rest_api_init',
			static fn() => ( new LibraryController(
				static fn() => new LocalLibrary(),
				static fn() => new Importer( $c->get( DocumentValidator::class ), $c->get( LoggerInterface::class ) )
			) )->register_routes()
		);

		// Form widget: REST route (with JavaScript), admin-post (without), saved submissions.
		$forms = static fn(): FormHandler => new FormHandler( $c->get( DocumentRepository::class ), $c->get( LoggerInterface::class ) );
		add_action( 'rest_api_init', static fn() => ( new FormController( $forms ) )->register_routes() );
		( new SubmissionPostType() )->register();
		if ( is_admin() ) {
			$forms()->register();
			( new SubmissionPrivacy() )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'hosturia-builder', new MakeWidgetCommand() );
			\WP_CLI::add_command( 'hosturia-builder css', new \Hosturia\Builder\Cli\CssCommand( static fn() => $c->get( DocumentStyleWriter::class ), static fn() => $c->get( DocumentRepository::class ) ) );
		}

		add_action( 'deleted_post', static fn( int $post_id ) => self::delete_document( $c, $post_id ) );

		\Hosturia\Builder\Rendering\AllowedHtml::register();
		( new \Hosturia\Builder\Styling\StyleRegenerationQueue( static fn() => $c->get( DocumentStyleWriter::class ), $c->get( UtilityIndex::class ) ) )->register();
		ThemeBuilderModule::hooks( $c );
		DynamicModule::hooks();
		( new WooIntegration() )->register();
		( new PlainContent( static fn() => $c->get( Renderer::class ) ) )->register();
		( new PolylangIntegration( $c->get( DocumentRepository::class ), static fn( $document ): array => $c->get( StyleFreshness::class )->assets_for( $document ) ) )->register();

		if ( is_admin() ) {
			( new EditorPage(
				static fn() => $c->get( ComponentRegistry::class ),
				$c->get( DocumentRepository::class ),
				$c->get( StyleTokens::class ),
				$c->get( CanvasMode::class ),
				new MenuRepository(),
				static fn( \WP_Post $post ): ?array => $c->get( PreviewTargets::class )->for_template( $post ),
				static fn(): array => $c->get( DynamicTagRegistry::class )->to_array()
			) )->register();
			( new EditLinks() )->register();
			( new SettingsPage( $c->get( SettingsRepository::class ), $c->get( StyleTokens::class ) ) )->register();
			( new ToolsPage( static fn() => $c->get( DocumentStyleWriter::class ) ) )->register();
			return true;
		}

		( new EditLinks() )->register();
		\Hosturia\Builder\Seo\StructuredData::register();
		( new ColorScheme( $c->get( StyleTokens::class ), $c->get( StyleOutput::class ) ) )->register();
		( new PageController(
			$c->get( DocumentRepository::class ),
			$c->get( StyleOutput::class ),
			$c->get( FrontendOptimizer::class ),
			$c->get( CanvasMode::class ),
			static fn() => $c->get( Renderer::class )
		) )->register();

		return true;
	}

	/**
	 * Remove a deleted post's document and CSS file.
	 *
	 * @param ServiceContainer $c       Container.
	 * @param int              $post_id Post id.
	 */
	private static function delete_document( ServiceContainer $c, int $post_id ): void {
		$c->get( DocumentRepository::class )->delete( $post_id );
		$c->get( CssStore::class )->delete( $post_id );
	}
}

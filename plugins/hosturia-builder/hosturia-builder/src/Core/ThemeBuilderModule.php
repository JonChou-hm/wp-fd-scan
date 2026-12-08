<?php
/**
 * Wiring of the Theme Builder (templates, conditions, locations).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Admin\ThemeBuilderPage;
use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Frontend\CanvasMode;
use Hosturia\Builder\Integration\AdapterFactory;
use Hosturia\Builder\Integration\BlockThemeAdapter;
use Hosturia\Builder\Integration\ClassicThemeAdapter;
use Hosturia\Builder\Integration\MarhabaThemeAdapter;
use Hosturia\Builder\Rendering\Renderer;
use Hosturia\Builder\Rendering\StyleOutput;
use Hosturia\Builder\Rest\ConditionsController;
use Hosturia\Builder\Rest\TemplatesController;
use Hosturia\Builder\ThemeBuilder\Conditions\ConditionEngine;
use Hosturia\Builder\ThemeBuilder\Conditions\ConditionRegistry;
use Hosturia\Builder\ThemeBuilder\Conditions\SpecificityResolver;
use Hosturia\Builder\ThemeBuilder\ContentTemplateLoader;
use Hosturia\Builder\Transfer\TemplateTransfer;
use Hosturia\Builder\Transfer\SiteTransfer;
use Hosturia\Builder\Rest\TransferController;
use Hosturia\Builder\Library\Importer;
use Hosturia\Builder\Styling\DocumentStyleWriter;
use Hosturia\Builder\Styling\StyleTokens;
use Hosturia\Builder\Data\SettingsRepository;
use Hosturia\Builder\ThemeBuilder\LocationRenderer;
use Hosturia\Builder\ThemeBuilder\PreviewTargets;
use Hosturia\Builder\Rest\PreviewController;
use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Document\DocumentValidator;
use Hosturia\Builder\Dynamic\TagResolver;
use Hosturia\Builder\ThemeBuilder\PageOverrides;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use Hosturia\Builder\ThemeBuilder\TemplateResolver;
use Hosturia\Builder\ThemeBuilder\TemplateSettings;
use Hosturia\Builder\ThemeBuilder\TemplateTypeRegistry;

/**
 * Keeps Plugin small: everything the Theme Builder needs is registered here.
 */
final class ThemeBuilderModule {

	/**
	 * Register services.
	 *
	 * @param ServiceContainer $c Container.
	 */
	public static function services( ServiceContainer $c ): void {
		$c->set( TemplateTypeRegistry::class, static fn() => new TemplateTypeRegistry() );
		$c->set( ConditionRegistry::class, static fn() => new ConditionRegistry() );
		$c->set( TemplateRepository::class, static fn( $c ) => new TemplateRepository( $c->get( ConditionRegistry::class ) ) );
		$c->set( TemplateSettings::class, static fn( $c ) => new TemplateSettings( $c->get( TemplateTypeRegistry::class ), $c->get( ConditionRegistry::class ) ) );
		$c->set( PageOverrides::class, static fn( $c ) => new PageOverrides( $c->get( TemplateTypeRegistry::class ) ) );
		$c->set( CanvasMode::class, static fn( $c ) => new CanvasMode( $c->get( TemplateRepository::class ), $c->get( TemplateTypeRegistry::class ) ) );
		$c->set(
			SpecificityResolver::class,
			static fn( $c ) => new SpecificityResolver( new ConditionEngine( $c->get( ConditionRegistry::class ) ) )
		);
		$c->set(
			TemplateResolver::class,
			static fn( $c ) => new TemplateResolver(
				$c->get( TemplateTypeRegistry::class ),
				$c->get( TemplateRepository::class ),
				$c->get( SpecificityResolver::class ),
				$c->get( PageOverrides::class ),
				$c->get( DocumentRepository::class ),
				$c->get( StyleOutput::class ),
				$c->get( CanvasMode::class ),
				$c->get( LoggerInterface::class )
			)
		);
		$c->set(
			LocationRenderer::class,
			static fn( $c ) => new LocationRenderer(
				$c->get( TemplateResolver::class ),
				$c->get( TemplateTypeRegistry::class ),
				$c->get( DocumentRepository::class ),
				static fn() => $c->get( Renderer::class )
			)
		);
		$c->set( PreviewTargets::class, static fn( $c ) => new PreviewTargets( $c->get( CanvasMode::class ), $c->get( TemplateRepository::class ), $c->get( TemplateTypeRegistry::class ) ) );
		$c->set( ContentTemplateLoader::class, static fn( $c ) => new ContentTemplateLoader( $c->get( TemplateResolver::class ), $c->get( LocationRenderer::class ) ) );
		$c->set(
			AdapterFactory::class,
			static fn( $c ) => new AdapterFactory(
				array(
					new MarhabaThemeAdapter(),
					new BlockThemeAdapter( $c->get( LocationRenderer::class ) ),
					new ClassicThemeAdapter( $c->get( LocationRenderer::class ) ),
				)
			)
		);
	}

	/**
	 * Register hooks.
	 *
	 * @param ServiceContainer $c Container.
	 */
	public static function hooks( ServiceContainer $c ): void {
		( new TemplatePostType() )->register();

		// Keep the conditions index in step with template status changes.
		$sync = static function ( int $post_id ) use ( $c ): void {
			if ( get_post_type( $post_id ) === TemplatePostType::name() ) {
				$c->get( TemplateRepository::class )->sync( $post_id );
			}
		};
		add_action( 'save_post_' . TemplatePostType::name(), $sync );
		add_action( 'transition_post_status', static fn( string $new_status, string $old_status, \WP_Post $post ) => $sync( $post->ID ), 10, 3 );
		add_action(
			'before_delete_post',
			static function ( int $post_id ) use ( $c ): void {
				if ( get_post_type( $post_id ) === TemplatePostType::name() ) {
					$c->get( TemplateRepository::class )->forget( $post_id );
				}
			}
		);

		add_action(
			'rest_api_init',
			static function () use ( $c ): void {
				( new TemplatesController( $c->get( TemplateRepository::class ), $c->get( TemplateSettings::class ), $c->get( DocumentRepository::class ) ) )->register_routes();
				( new ConditionsController() )->register_routes();
				$designs = static fn() => new TemplateTransfer(
					$c->get( TemplateRepository::class ),
					$c->get( TemplateSettings::class ),
					$c->get( DocumentRepository::class ),
					static fn() => new Importer( $c->get( DocumentValidator::class ), $c->get( LoggerInterface::class ) ),
					static fn() => $c->get( DocumentStyleWriter::class )
				);
				( new TransferController(
					$designs,
					static fn() => new SiteTransfer(
						$designs(),
						$c->get( DocumentRepository::class ),
						$c->get( TemplateRepository::class ),
						$c->get( SettingsRepository::class ),
						$c->get( StyleTokens::class )
					)
				) )->register_routes();
				( new PreviewController(
					static fn() => $c->get( ComponentRegistry::class ),
					static fn() => $c->get( DocumentValidator::class ),
					static fn() => $c->get( TagResolver::class ),
					$c->get( PreviewTargets::class )
				) )->register_routes();
			}
		);

		if ( is_admin() ) {
			$c->get( PageOverrides::class )->register_admin();
			( new ThemeBuilderPage(
				static fn(): array => array(
					$c->get( TemplateRepository::class ),
					$c->get( TemplateTypeRegistry::class ),
					$c->get( ConditionRegistry::class ),
					$c->get( AdapterFactory::class ),
				)
			) )->register();
			return;
		}

		$c->get( TemplateResolver::class )->register();
		$c->get( ContentTemplateLoader::class )->register();
		add_action(
			'wp',
			static function () use ( $c ): void {
				$c->get( AdapterFactory::class )->for_current_theme()?->register();
			},
			6
		);
	}
}

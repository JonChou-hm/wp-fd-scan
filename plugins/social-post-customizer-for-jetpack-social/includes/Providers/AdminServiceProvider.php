<?php
/**
 * Admin Service Provider
 *
 * Registers all admin-related services.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Providers;
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use JetpackSocialPostCustomizer\Contracts\ServiceProviderInterface;
use JetpackSocialPostCustomizer\Core\ServiceContainer;
use JetpackSocialPostCustomizer\Admin\Tools\LanguageBuilderAction;
/*
|--------------------------------------------------------------------------
| Admin Pages
|--------------------------------------------------------------------------
*/
use JetpackSocialPostCustomizer\Admin\Menu;
use JetpackSocialPostCustomizer\Admin\Dashboard;
use JetpackSocialPostCustomizer\Admin\SettingsPage;
use JetpackSocialPostCustomizer\Admin\Preview\PreviewPage;
use JetpackSocialPostCustomizer\Admin\Preview\PreviewAssets;
use JetpackSocialPostCustomizer\Admin\LogsPage;
use JetpackSocialPostCustomizer\Admin\Logs\LogsController;
use JetpackSocialPostCustomizer\Admin\Logs\LogsRenderer;
use JetpackSocialPostCustomizer\Admin\ToolsPage;
use JetpackSocialPostCustomizer\Admin\Assets;
use JetpackSocialPostCustomizer\Admin\Ajax;
use JetpackSocialPostCustomizer\Admin\PostPreviewLink;
use JetpackSocialPostCustomizer\Admin\PremiumSalesBanner;

/*
|--------------------------------------------------------------------------
| Preview
|--------------------------------------------------------------------------
*/
use JetpackSocialPostCustomizer\Admin\Preview\PreviewController;
use JetpackSocialPostCustomizer\Admin\Preview\PreviewRenderer;
use JetpackSocialPostCustomizer\Admin\Preview\PreviewAnalyzer;
use JetpackSocialPostCustomizer\Admin\Preview\PreviewAjax;

/*
|--------------------------------------------------------------------------
| Tools
|--------------------------------------------------------------------------
*/
use JetpackSocialPostCustomizer\Admin\Tools\ToolsController;
use JetpackSocialPostCustomizer\Admin\Tools\ToolsRenderer;
use JetpackSocialPostCustomizer\Admin\Tools\ToolsAssets;

/*
|--------------------------------------------------------------------------
| Help
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Repositories
|--------------------------------------------------------------------------
*/
use JetpackSocialPostCustomizer\Repositories\OptionRepository;
use JetpackSocialPostCustomizer\Repositories\LogRepository;

/*
|--------------------------------------------------------------------------
| Services
|--------------------------------------------------------------------------
*/
use JetpackSocialPostCustomizer\Services\Builder;
use JetpackSocialPostCustomizer\Services\HashtagManager;
use JetpackSocialPostCustomizer\Services\Logger;
use JetpackSocialPostCustomizer\Services\MessageBuilder;
use JetpackSocialPostCustomizer\Services\PostContextBuilder;
use JetpackSocialPostCustomizer\Services\PreviewEngine;
use JetpackSocialPostCustomizer\Services\TemplateEngine;

defined( 'ABSPATH' ) || exit;

/**
 * Registers all admin services.
 */
final class AdminServiceProvider implements ServiceProviderInterface {
  
  /**
     * Register services.
     */
  public function register(
  ServiceContainer $container
  ): void {
    
    /*
        |--------------------------------------------------------------------------
        | Preview
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    PreviewAnalyzer::class,
    static fn() => new PreviewAnalyzer()
    );
    
    $container->singleton(
    PreviewRenderer::class,
    static fn() => new PreviewRenderer()
    );
    
    $container->singleton(
    PreviewController::class,
    static fn( ServiceContainer $c ) => new PreviewController(
    $c->get(MessageBuilder::class),
    $c->get(PostContextBuilder::class),
    $c->get(HashtagManager::class),
    $c->get(TemplateEngine::class),
    $c->get( PreviewAnalyzer::class ),
    $c->get( OptionRepository::class )
    )
    );

    $container->singleton(
    PreviewAjax::class,
    static fn( ServiceContainer $c ) => new PreviewAjax(
    $c->get( PreviewController::class )
    )
    );

    $container->singleton(
    PreviewPage::class,
    static fn( ServiceContainer $c ) => new PreviewPage(
    $c->get( PreviewController::class ),
    $c->get( PreviewRenderer::class ),
    $c->get( MessageBuilder::class ),
    $c->get( OptionRepository::class )
    )
    );

    $container->singleton(
    PreviewAssets::class,
    static fn() => new PreviewAssets()
    );
    
    /*
        |--------------------------------------------------------------------------
        | Logs
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    LogsController::class,
    static fn(ServiceContainer $c) => new LogsController(
    $c->get(LogRepository::class)
    )
    );
    
    $container->singleton(
    LogsRenderer::class,
    static fn() => new LogsRenderer()
    );
    
    $container->singleton(
    LogsPage::class,
    static fn(ServiceContainer $c) => new LogsPage(
    $c->get(LogsController::class),
    $c->get(LogsRenderer::class)
    )
    );
    
    /*
        |--------------------------------------------------------------------------
        | Tools
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    ToolsRenderer::class,
    static fn() => new ToolsRenderer()
    );
    
    $container->singleton(
    ToolsController::class,
    static fn() => new ToolsController()
    );
    
    $container->singleton(
    ToolsAssets::class,
    static fn() => new ToolsAssets()
    );
    
    

$container->singleton(
    ToolsPage::class,
    static fn(ServiceContainer $c) => new ToolsPage(
    $c->get(ToolsController::class),
    $c->get(ToolsRenderer::class),
    $c->get(ToolsAssets::class)
    )
    );
    
    $container->singleton(
    LanguageBuilderAction::class,
    static fn() => new LanguageBuilderAction()
    );
    /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    Dashboard::class,
    static fn() => new Dashboard()
    );

    $container->singleton(
    PremiumSalesBanner::class,
    static fn() => new PremiumSalesBanner()
    );

    /*
        |--------------------------------------------------------------------------
        | Settings
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    SettingsPage::class,
    static fn( ServiceContainer $c ) => new SettingsPage(
    $c->get( OptionRepository::class )
    )
    );
    
    /*
        |--------------------------------------------------------------------------
        | Assets
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    Assets::class,
    static fn() => new Assets()
    );
    
    /*
        |--------------------------------------------------------------------------
        | AJAX
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    Ajax::class,
    static fn( ServiceContainer $c ) => new Ajax(
    $c->get( PreviewEngine::class ),
    $c->get( Builder::class ),
    $c->get( Logger::class )
    )
    );
    
    $container->singleton(
    PostPreviewLink::class,
    static fn() => new PostPreviewLink()
    );
    /*
        |--------------------------------------------------------------------------
        | Menu
        |--------------------------------------------------------------------------
        */
    
    $container->singleton(
    Menu::class,
    static fn( ServiceContainer $c ) => new Menu(
    $c->get( Dashboard::class ),
    $c->get( SettingsPage::class ),
    $c->get( PreviewPage::class ),
    $c->get( LogsPage::class ),
    $c->get( ToolsPage::class )
    )
    );
  }
  
  /**
     * Boot services.
     */
  public function boot(
  ServiceContainer $container
  ): void {
    $container->get( PremiumSalesBanner::class );
    
    $container
    ->get(Ajax::class)
    ->register();
    
    $container
    ->get(Menu::class)
    ->register();


    $container
    ->get(PostPreviewLink::class)
    ->register();

    $container
    ->get(PreviewAssets::class)
    ->register();

    $container
    ->get(PreviewAjax::class)
    ->register();

    $container
    ->get(ToolsAssets::class)
    ->register();

    // Register the Language Builder form handlers. Registering the service
    // in the container alone does not attach its admin-post hooks.
    $container
    ->get(LanguageBuilderAction::class)
    ->register();
  }
}

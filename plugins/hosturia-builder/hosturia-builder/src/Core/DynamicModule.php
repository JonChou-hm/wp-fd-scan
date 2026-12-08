<?php
/**
 * Dynamic site building: content templates, dynamic tags, loops, popups and
 * WooCommerce templates.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Components\Site\ArchivePosts;
use Hosturia\Builder\Components\Site\LoopGrid;
use Hosturia\Builder\Components\Site\PostContent;
use Hosturia\Builder\Dynamic\Tags\AcfTags;
use Hosturia\Builder\Dynamic\Tags\MetaBoxTags;
use Hosturia\Builder\Dynamic\Tags\TagLibrary;
use Hosturia\Builder\Loop\LoopController;
use Hosturia\Builder\Loop\LoopQueryBuilder;
use Hosturia\Builder\Loop\LoopRenderer;
use Hosturia\Builder\Popup\Popups;
use Hosturia\Builder\ThemeBuilder\DynamicTemplateTypes;
use Hosturia\Builder\Woo\WooTags;
use Hosturia\Builder\Woo\WooTemplates;

/**
 * Wires the dynamic features: Single / Archive / Search / 404 / Loop item /
 * product / popup templates, the dynamic tags (site, post, author, archive,
 * custom fields, ACF, Meta Box, WooCommerce), the Post content, Archive posts
 * and Loop grid widgets with their "Load more" route.
 */
final class DynamicModule {

	/**
	 * Register the module's hooks.
	 */
	public static function hooks(): void {
		( new DynamicTemplateTypes() )->register();
		( new TagLibrary() )->register();
		( new AcfTags() )->register();
		( new MetaBoxTags() )->register();
		( new WooTemplates() )->register();
		( new WooTags() )->register();
		( new Popups() )->register();
		add_action( 'hosturia_builder/components/register', array( self::class, 'widgets' ) );
		add_action( 'rest_api_init', static fn() => ( new LoopController( new LoopQueryBuilder(), new LoopRenderer() ) )->register_routes() );
	}

	/**
	 * Register the dynamic widgets.
	 *
	 * @param ComponentRegistry $registry Widget registry.
	 */
	public static function widgets( ComponentRegistry $registry ): void {
		$registry->add( new PostContent() );
		$registry->add( new ArchivePosts() );
		$registry->add( new LoopGrid( new LoopQueryBuilder(), new LoopRenderer() ) );
	}
}

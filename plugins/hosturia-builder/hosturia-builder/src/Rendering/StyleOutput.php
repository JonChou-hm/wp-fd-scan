<?php
/**
 * Prints the CSS of every builder document on the current page.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

use Hosturia\Builder\Data\SettingsRepository;
use Hosturia\Builder\Document\DocumentRecord;
use Hosturia\Builder\Styling\CssStore;
use Hosturia\Builder\Styling\StyleTokens;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the page content, headers and footers: the shared stylesheet
 * (hb-base.css: theme variables, reset, keyframes) is linked once and cached
 * for the whole site, design tokens are printed once, and each document's
 * CSS is inlined when small, otherwise linked as its own cacheable file.
 */
final class StyleOutput {

	public const TOKENS_HANDLE = 'hosturia-builder-tokens';

	public const BASE_HANDLE = 'hosturia-builder-base';

	/**
	 * Documents queued for output.
	 *
	 * @var array<int, DocumentRecord>
	 */
	private array $queue = array();

	/**
	 * Whether the wp_enqueue_scripts hook is registered.
	 *
	 * @var bool
	 */
	private bool $hooked = false;

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings  Settings.
	 * @param CssStore           $css_store CSS files.
	 * @param StyleTokens        $tokens    Design tokens.
	 * @param ScriptOutput       $scripts   Widget scripts (queued with their document).
	 * @param \Closure|null      $find      fn( int $post_id ): ?DocumentRecord — loads documents a page depends on.
	 */
	public function __construct(
		private readonly SettingsRepository $settings,
		private readonly CssStore $css_store,
		private readonly StyleTokens $tokens,
		private readonly ScriptOutput $scripts,
		private readonly ?\Closure $find = null
	) {}

	/**
	 * Editor canvas: tokens plus every widget script, since any widget can be added.
	 */
	public function add_canvas(): void {
		$this->scripts->add_all();
		$this->add( null );
	}

	/**
	 * Queue a document's CSS (tokens are added automatically).
	 *
	 * @param DocumentRecord|null $record Document; null queues only the tokens.
	 */
	public function add( ?DocumentRecord $record ): void {
		if ( null !== $record && ! isset( $this->queue[ $record->post_id ] ) ) {
			$this->queue[ $record->post_id ] = $record;
			$this->scripts->add( $record->scripts );

			// Documents shown inside this one (loop items): their CSS and scripts too.
			foreach ( null === $this->find ? array() : $record->depends as $post_id ) {
				$dependency = ( $this->find )( (int) $post_id );
				if ( null !== $dependency ) {
					$this->add( $dependency );
				}
			}
		}

		if ( ! $this->hooked ) {
			$this->hooked = true;
			if ( did_action( 'wp_enqueue_scripts' ) ) {
				$this->enqueue();
			} else {
				add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
			}
		}
	}

	/**
	 * Enqueue tokens and queued documents.
	 */
	public function enqueue(): void {
		if ( ! wp_style_is( self::TOKENS_HANDLE, 'registered' ) ) {
			wp_register_style( self::BASE_HANDLE, HOSTURIA_BUILDER_URL . 'assets/build/hb-base.css', array(), HOSTURIA_BUILDER_VERSION );
			wp_register_style( self::TOKENS_HANDLE, false, array( self::BASE_HANDLE ), HOSTURIA_BUILDER_VERSION );
			wp_enqueue_style( self::TOKENS_HANDLE );
			wp_add_inline_style( self::TOKENS_HANDLE, $this->tokens->to_css() );
		}

		$limit = (int) $this->settings->get( 'inline_css_max_bytes' );

		foreach ( $this->queue as $record ) {
			if ( '' === $record->css ) {
				continue;
			}

			if ( strlen( $record->css ) <= $limit || ! $this->css_store->exists( $record->post_id, $record->css_hash ) ) {
				wp_add_inline_style( self::TOKENS_HANDLE, $record->css );
				continue;
			}

			// The hash in the file name is the version, so no ?ver= is added.
			// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			wp_enqueue_style( 'hosturia-builder-document-' . $record->post_id, $this->css_store->url( $record->post_id, $record->css_hash ), array( self::TOKENS_HANDLE ), null );
		}

		$this->queue = array();
		$this->scripts->enqueue();
	}
}

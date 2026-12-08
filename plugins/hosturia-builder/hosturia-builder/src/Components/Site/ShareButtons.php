<?php
/**
 * Share buttons widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Links that share the current page on X, Facebook, WhatsApp, Telegram or by
 * email, plus "Copy link" (share.js). Plain links: nothing loads from these
 * networks and nothing is sent until a visitor clicks. Drawn by PHP with the
 * address and title of the page being shown (also in templates and loops).
 */
final class ShareButtons extends AbstractWidget {

	// Networks: setting id => [ icon, label, share address with {url} and {title} ].
	private const NETWORKS = array(
		'x'        => array( 'brand-x', 'X', 'https://x.com/intent/post?url={url}&text={title}' ),
		'facebook' => array( 'brand-facebook', 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u={url}' ),
		'whatsapp' => array( 'brand-whatsapp', 'WhatsApp', 'https://wa.me/?text={title}%20{url}' ),
		'telegram' => array( 'brand-telegram', 'Telegram', 'https://t.me/share/url?url={url}&text={title}' ),
		'email'    => array( 'mail', '', 'mailto:?subject={title}&body={url}' ),
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'share-buttons';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Share buttons', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'share-2';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'site';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'share', 'social', 'whatsapp', 'facebook', 'x', 'copy link' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-share' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'share';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_dynamic(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'networks', __( 'Share on', 'hosturia-builder' ) );
		foreach ( self::NETWORKS as $id => list( , $label ) ) {
			$c->control( $id, 'toggle', '' === $label ? __( 'Email', 'hosturia-builder' ) : $label, array( 'default' => true ) );
		}
		$c->control( 'copy', 'toggle', __( 'Copy link', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'labels', 'toggle', __( 'Show the names', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'title', 'text', __( 'Text before the buttons', 'hosturia-builder' ), array( 'default' => __( 'Share:', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'align',
				'select',
				__( 'Alignment', 'hosturia-builder' ),
				array(
					'default' => 'start',
					'options' => array(
						'start'  => __( 'Start', 'hosturia-builder' ),
						'center' => __( 'Center', 'hosturia-builder' ),
						'end'    => __( 'End', 'hosturia-builder' ),
					),
					'classes' => 'justify-{value}',
				)
			);
	}

	/**
	 * Editor preview: the same buttons with this page's address unknown.
	 */
	public function get_template(): string {
		$buttons = '';
		foreach ( self::NETWORKS as $id => list( $icon, $label ) ) {
			$name     = '' === $label ? __( 'Email', 'hosturia-builder' ) : $label;
			$buttons .= '{{#if ' . $id . '}}<a href="#">' . IconLibrary::svg( $icon ) . '<span data-label>' . esc_html( $name ) . '</span></a>{{/if}}';
		}
		$buttons .= '{{#if copy}}<button type="button">' . IconLibrary::svg( 'copy' ) . '<span data-label>' . esc_html__( 'Copy link', 'hosturia-builder' ) . '</span></button>{{/if}}';

		return '<div {{@attrs}} data-labels="{{ labels | attr }}">{{#if title}}<span class="tw:font-semibold">{{ title }}</span>{{/if}}' . $buttons . '</div>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$url   = self::current_url();
		$title = wp_strip_all_tags( wp_get_document_title() );
		$html  = '' === (string) ( $data['title'] ?? '' ) ? '' : '<span class="tw:font-semibold">' . esc_html( (string) $data['title'] ) . '</span>';

		foreach ( self::NETWORKS as $id => list( $icon, $label, $pattern ) ) {
			if ( empty( $data[ $id ] ) ) {
				continue;
			}
			$name = '' === $label ? __( 'Email', 'hosturia-builder' ) : $label;
			$href = str_replace( array( '{url}', '{title}' ), array( rawurlencode( $url ), rawurlencode( $title ) ), $pattern );
			/* translators: %s: network name, for example "Facebook". */
			$aria  = sprintf( __( 'Share on %s', 'hosturia-builder' ), $name );
			$html .= '<a href="' . esc_url( $href, array( 'https', 'mailto' ) ) . '"' . ( 'email' === $id ? '' : ' target="_blank" rel="noopener nofollow"' ) . ' aria-label="' . esc_attr( $aria ) . '">'
				. IconLibrary::svg( $icon ) . '<span data-label>' . esc_html( $name ) . '</span></a>';
		}

		if ( ! empty( $data['copy'] ) ) {
			$html .= '<button type="button" data-hb-share-copy="' . esc_url( $url ) . '" data-done="' . esc_attr__( 'Link copied', 'hosturia-builder' ) . '" hidden>'
				. IconLibrary::svg( 'copy' ) . '<span data-label>' . esc_html__( 'Copy link', 'hosturia-builder' ) . '</span></button>';
		}

		$attributes['data-labels'] = empty( $data['labels'] ) ? '0' : '1';

		return '<div ' . HtmlAttributes::build( $attributes ) . '>' . $html . '</div>';
	}

	/**
	 * Address of the page being shown.
	 */
	private static function current_url(): string {
		if ( is_singular() ) {
			return (string) get_permalink();
		}

		return ( is_front_page() || ( is_home() && ! get_query_var( 'paged' ) ) ) ? home_url( '/' ) : (string) get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) );
	}
}

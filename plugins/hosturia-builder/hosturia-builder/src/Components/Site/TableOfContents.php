<?php
/**
 * Table of contents widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A list of links to the page's headings (h2, or h2 and h3), built by
 * toc.js (tiny, only on pages with the widget), which also gives headings
 * without an id one (Arabic headings too). Works for builder pages and for
 * post content shown by a template. Hidden when the page has no headings.
 */
final class TableOfContents extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'table-of-contents';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Table of contents', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'list-tree';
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
		return array( 'table of contents', 'toc', 'contents', 'headings', 'index', 'blog' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-toc' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'toc';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'toc', __( 'Contents', 'hosturia-builder' ) )
			->control( 'title', 'text', __( 'Title', 'hosturia-builder' ), array( 'default' => __( 'On this page', 'hosturia-builder' ) ) )
			->control(
				'levels',
				'select',
				__( 'Headings', 'hosturia-builder' ),
				array(
					'default' => 'h2h3',
					'options' => array(
						'h2'   => __( 'Main headings (H2)', 'hosturia-builder' ),
						'h2h3' => __( 'Main headings and subheadings (H2, H3)', 'hosturia-builder' ),
					),
				)
			)
			->control( 'numbered', 'toggle', __( 'Numbered list', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'open', 'toggle', __( 'Open at first', 'hosturia-builder' ), array( 'default' => true ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'background',
				'color',
				__( 'Background', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'bg-{value}',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<nav {{@attrs}} data-hb-toc data-levels="{{ levels | attr }}" data-numbered="{{ numbered | attr }}" aria-label="{{ title | attr }}">'
			. '<details{{#if open}} open{{/if}}><summary>{{ title }}</summary><div data-list></div></details></nav>';
	}
}

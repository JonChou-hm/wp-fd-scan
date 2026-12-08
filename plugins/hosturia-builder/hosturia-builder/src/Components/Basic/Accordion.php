<?php
/**
 * Accordion widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Basic;

use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Seo\StructuredData;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * FAQ / accordion built on native <details>: works with no JavaScript,
 * with the keyboard and with screen readers.
 */
final class Accordion extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'accordion';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Accordion', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'accordion';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'faq', 'toggle', 'questions' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'items', __( 'Items', 'hosturia-builder' ) )
			->control(
				'items',
				'repeater',
				__( 'Items', 'hosturia-builder' ),
				array(
					'fields'  => array(
						array(
							'id'    => 'title',
							'type'  => 'text',
							'label' => __( 'Title', 'hosturia-builder' ),
						),
						array(
							'id'    => 'content',
							'type'  => 'richtext',
							'label' => __( 'Content', 'hosturia-builder' ),
						),
						array(
							'id'    => 'open',
							'type'  => 'toggle',
							'label' => __( 'Open by default', 'hosturia-builder' ),
						),
					),
					'default' => array(
						array(
							'title'   => __( 'What is included?', 'hosturia-builder' ),
							'content' => '<p>' . __( 'Write the answer here.', 'hosturia-builder' ) . '</p>',
							'open'    => true,
						),
						array(
							'title'   => __( 'How do I start?', 'hosturia-builder' ),
							'content' => '<p>' . __( 'Write the answer here.', 'hosturia-builder' ) . '</p>',
						),
					),
				)
			)
			->control( 'exclusive', 'toggle', __( 'Only one open at a time', 'hosturia-builder' ) )
			->control( 'faq_schema', 'toggle', __( 'FAQ rich results in Google (structured data)', 'hosturia-builder' ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'title_color',
				'color',
				__( 'Title color', 'hosturia-builder' ),
				array(
					'classes' => 'text-{value}',
					'target'  => 'title',
				)
			)
			->control(
				'line_color',
				'color',
				__( 'Line color', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'border-{value}',
					'target'  => 'item',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#each items}}<details class="tw:group tw:border-b {{@class:item}}"{{#if exclusive}} name="hb-acc-{{ _node | attr }}"{{/if}}{{#if open}} open{{/if}}>'
			. '<summary class="tw:flex tw:cursor-pointer tw:list-none tw:items-center tw:justify-between tw:gap-4 tw:py-4 tw:text-lg tw:font-semibold tw:[&::-webkit-details-marker]:hidden {{@class:title}}">'
			. '<span>{{ title }}</span><span class="tw:text-2xl tw:leading-none tw:transition-transform tw:group-open:rotate-45" aria-hidden="true">+</span></summary>'
			. '<div class="tw:space-y-3 tw:pb-4 tw:leading-relaxed">{{ content | html }}</div></details>{{/each}}</div>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * With FAQ rich results on, the page must render every time so the
	 * structured data is printed (cached HTML would skip it).
	 *
	 * @param array<string, mixed> $settings Node settings.
	 */
	public function is_dynamic_for( array $settings ): bool {
		return ! empty( $settings['faq_schema'] );
	}

	/**
	 * {@inheritDoc} With "FAQ rich results" on, the questions and answers are
	 * also collected as FAQPage structured data (printed once in the footer).
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$html = parent::render( $data, $attributes, $children, $context, $targets );
		if ( empty( $data['faq_schema'] ) ) {
			return $html;
		}

		$questions = array();
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			$question = trim( wp_strip_all_tags( (string) ( $item['title'] ?? '' ) ) );
			$answer   = trim( wp_strip_all_tags( (string) ( $item['content'] ?? '' ) ) );
			if ( '' !== $question && '' !== $answer ) {
				$questions[] = array(
					'@type'          => 'Question',
					'name'           => $question,
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $answer,
					),
				);
			}
		}
		if ( array() === $questions ) {
			return $html;
		}

		StructuredData::add(
			array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $questions,
			)
		);

		return $html;
	}
}

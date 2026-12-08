<?php
/**
 * Alert widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A notice box (info, success, warning, danger). It can be dismissed with no
 * JavaScript: the close button is a checkbox that hides the box.
 */
final class Alert extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'alert';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Alert', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'info';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'general';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'notice', 'message', 'warning' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:flex', 'tw:items-start', 'tw:gap-3', 'tw:rounded-lg', 'tw:border-s-4', 'tw:p-4', 'tw:has-checked:hidden' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Alert', 'hosturia-builder' ) )
			->control(
				'type',
				'select',
				__( 'Type', 'hosturia-builder' ),
				array(
					'default'   => 'info',
					'options'   => array(
						'info'    => __( 'Info', 'hosturia-builder' ),
						'success' => __( 'Success', 'hosturia-builder' ),
						'warning' => __( 'Warning', 'hosturia-builder' ),
						'danger'  => __( 'Danger', 'hosturia-builder' ),
					),
					'class_map' => array(
						'info'    => 'bg-sky-50 text-sky-900 border-sky-500',
						'success' => 'bg-emerald-50 text-emerald-900 border-emerald-500',
						'warning' => 'bg-amber-50 text-amber-900 border-amber-500',
						'danger'  => 'bg-red-50 text-red-900 border-red-500',
					),
				)
			)
			->control( 'icon', 'icon', __( 'Icon', 'hosturia-builder' ), array( 'default' => 'info' ) )
			->control(
				'title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array(
					'default' => __( 'Good to know', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control(
				'text',
				'textarea',
				__( 'Text', 'hosturia-builder' ),
				array( 'default' => __( 'Write the message of this notice here.', 'hosturia-builder' ) )
			)
			->control( 'dismissible', 'toggle', __( 'Can be closed', 'hosturia-builder' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}} role="note">{{#if icon}}<span class="tw:mt-0.5 tw:inline-flex tw:shrink-0 tw:text-xl">{{ icon | icon }}</span>{{/if}}'
					. '<div class="tw:min-w-0 tw:flex-1">{{#if title}}<p class="tw:m-0 tw:font-semibold">{{ title }}</p>{{/if}}{{#if text}}<p class="tw:m-0 tw:mt-1">{{ text }}</p>{{/if}}</div>'
					. '{{#if dismissible}}<input type="checkbox" class="tw:sr-only" id="hb-alert-{{ _node | attr }}"><label for="hb-alert-{{ _node | attr }}" class="tw:cursor-pointer tw:text-xl tw:leading-none tw:opacity-70 tw:hover:opacity-100" title="' . esc_attr__( 'Close', 'hosturia-builder' ) . '"><span aria-hidden="true">&#10005;</span><span class="tw:sr-only">' . esc_html__( 'Close', 'hosturia-builder' ) . '</span></label>{{/if}}</div>';
	}
}

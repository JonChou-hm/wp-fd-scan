<?php
/**
 * Countdown widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Counts down to a date in the site's time zone. Uses one tiny deferred
 * script (loaded only on pages with a countdown); without it the date is shown.
 */
final class Countdown extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'countdown';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Countdown', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'timer';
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
		return array( 'timer', 'launch', 'offer', 'date' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:flex', 'tw:flex-wrap', 'tw:justify-center', 'tw:gap-3' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Countdown', 'hosturia-builder' ) )
			->control( 'due', 'datetime', __( 'Due date', 'hosturia-builder' ), array( 'default' => gmdate( 'Y-m-d\\TH:i', time() + 7 * DAY_IN_SECONDS ) ) )
			->control( 'label_days', 'text', __( 'Days label', 'hosturia-builder' ), array( 'default' => __( 'Days', 'hosturia-builder' ) ) )
			->control( 'label_hours', 'text', __( 'Hours label', 'hosturia-builder' ), array( 'default' => __( 'Hours', 'hosturia-builder' ) ) )
			->control( 'label_minutes', 'text', __( 'Minutes label', 'hosturia-builder' ), array( 'default' => __( 'Minutes', 'hosturia-builder' ) ) )
			->control( 'label_seconds', 'text', __( 'Seconds label', 'hosturia-builder' ), array( 'default' => __( 'Seconds', 'hosturia-builder' ) ) )
			->control( 'expired', 'text', __( 'Message when finished', 'hosturia-builder' ), array( 'default' => __( 'The offer has ended.', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Boxes', 'hosturia-builder' ) )
			->control(
				'box_background',
				'color',
				__( 'Box color', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'bg-{value}',
					'target'  => 'box',
				)
			);
		CommonControls::text( $c, 'number', __( 'Number', 'hosturia-builder' ), 'primary' );
		CommonControls::text( $c, 'label', __( 'Label', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}} data-hb-countdown="{{ due_at | attr }}" role="timer">'
					. '{{#each units}}<div class="tw:flex tw:min-w-20 tw:flex-col tw:items-center tw:rounded-xl tw:p-4 {{@class:box}}"><span class="tw:text-4xl tw:font-bold tw:tabular-nums {{@class:number}}" data-unit="{{ unit | attr }}">00</span><span class="tw:text-sm {{@class:label}}">{{ label }}</span></div>{{/each}}'
					. '<p class="tw:m-0 tw:hidden tw:w-full tw:text-center" data-expired>{{ expired }}</p></div>';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'countdown';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return 'countdown';
	}

	/**
	 * Add the due time with the site's UTC offset and the unit list.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$due = (string) ( $data['due'] ?? '' );
		try {
			$data['due_at'] = '' === $due ? '' : ( new \DateTimeImmutable( $due, wp_timezone() ) )->format( DATE_ATOM );
		} catch ( \Exception $e ) {
			$data['due_at'] = '';
		}

		$data['units'] = array();
		foreach ( array( 'days', 'hours', 'minutes', 'seconds' ) as $unit ) {
			$data['units'][] = array(
				'unit'  => $unit,
				'label' => (string) ( $data[ 'label_' . $unit ] ?? '' ),
			);
		}

		return $data;
	}
}

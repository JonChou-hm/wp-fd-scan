<?php
/**
 * Business hours widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Opening hours per day, with today highlighted and an "Open now / Closed
 * now" badge computed in the site's time zone (drawn by PHP; the page is
 * never served from the HTML cache, so the badge is always current). Day
 * names come from WordPress in the site's language.
 */
final class BusinessHours extends AbstractWidget {

	// Weekday keys in ISO order (1 = Monday ... 7 = Sunday).
	private const DAYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'business-hours';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Business hours', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'calendar-clock';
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
		return array( 'hours', 'opening', 'schedule', 'open now', 'times', 'shop' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-hours' );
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
			->section( 'hours', __( 'Hours', 'hosturia-builder' ) );

		foreach ( self::DAYS as $index => $day ) {
			$weekend = $index >= 5;
			$c->control( $day . '_closed', 'toggle', $this->day_name( $index + 1 ) . ': ' . __( 'closed', 'hosturia-builder' ), array( 'default' => 6 === $index ) )
				->control( $day . '_open', 'text', $this->day_name( $index + 1 ) . ': ' . __( 'opens (HH:MM)', 'hosturia-builder' ), array( 'default' => $weekend ? '10:00' : '09:00' ) )
				->control( $day . '_close', 'text', $this->day_name( $index + 1 ) . ': ' . __( 'closes (HH:MM)', 'hosturia-builder' ), array( 'default' => $weekend ? '14:00' : '18:00' ) );
		}

		$c->section( 'texts', __( 'Texts', 'hosturia-builder' ) )
			->control( 'show_status', 'toggle', __( 'Show "Open now / Closed now"', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'closed_text', 'text', __( 'Text for closed days', 'hosturia-builder' ), array( 'default' => __( 'Closed', 'hosturia-builder' ) ) );
	}

	/**
	 * Editor preview: the days with their hours (the badge is shown on the page).
	 */
	public function get_template(): string {
		$rows = '';
		foreach ( self::DAYS as $index => $day ) {
			$rows .= '<li><span>' . esc_html( $this->day_name( $index + 1 ) ) . '</span><span>{{#if ' . $day . '_closed}}{{ closed_text }}{{else}}<bdi>{{ ' . $day . '_open }} – {{ ' . $day . '_close }}</bdi>{{/if}}</span></li>';
		}

		return '<div {{@attrs}}><ul>' . $rows . '</ul></div>';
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
		$now   = new \DateTimeImmutable( 'now', wp_timezone() );
		$today = (int) $now->format( 'N' );
		$open  = false;
		$rows  = '';

		foreach ( self::DAYS as $index => $day ) {
			$closed = ! empty( $data[ $day . '_closed' ] );
			$from   = self::time( $data[ $day . '_open' ] ?? '' );
			$to     = self::time( $data[ $day . '_close' ] ?? '' );
			$shut   = $closed || '' === $from || '' === $to;
			$hours  = $shut ? esc_html( (string) ( $data['closed_text'] ?? '' ) ) : '<bdi>' . esc_html( $from . ' – ' . $to ) . '</bdi>';
			$is_day = $index + 1 === $today;

			if ( $is_day && ! $closed && '' !== $from && '' !== $to ) {
				$minute = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
				$start  = self::minutes( $from );
				$end    = self::minutes( $to );
				// Hours past midnight (22:00 – 02:00) wrap around.
				$open = $start <= $end ? $minute >= $start && $minute < $end : $minute >= $start || $minute < $end;
			}

			$rows .= '<li' . ( $is_day ? ' data-today aria-current="date"' : '' ) . '><span>' . esc_html( $this->day_name( $index + 1 ) ) . '</span><span>'
				. $hours . '</span></li>';
		}

		$status = empty( $data['show_status'] ) ? '' : '<p data-status="' . ( $open ? 'open' : 'closed' ) . '">'
			. esc_html( $open ? __( 'Open now', 'hosturia-builder' ) : __( 'Closed now', 'hosturia-builder' ) ) . '</p>';

		return '<div ' . HtmlAttributes::build( $attributes ) . '>' . $status . '<ul>' . $rows . '</ul></div>';
	}

	/**
	 * A time as HH:MM, or '' when it is not one.
	 *
	 * @param mixed $value Value.
	 */
	private static function time( mixed $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		return 1 === preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $value ) ? str_pad( $value, 5, '0', STR_PAD_LEFT ) : '';
	}

	/**
	 * Minutes since midnight of HH:MM.
	 *
	 * @param string $time Time.
	 */
	private static function minutes( string $time ): int {
		list( $hours, $minutes ) = array_map( 'intval', explode( ':', $time ) );

		return $hours * 60 + $minutes;
	}

	/**
	 * Name of a weekday in the site's language (1 = Monday).
	 *
	 * @param int $day ISO weekday.
	 */
	private function day_name( int $day ): string {
		global $wp_locale;

		return $wp_locale instanceof \WP_Locale ? $wp_locale->get_weekday( $day % 7 ) : gmdate( 'l', strtotime( 'Monday +' . ( $day - 1 ) . ' days' ) );
	}
}

<?php
/**
 * Shared Elementor style controls used by more than one widget.
 *
 * @package Zeventra
 */

namespace Zeventra\Elementor\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;

/**
 * Registers repeated button and meta-icon controls so widgets stay consistent.
 */
class Widget_Styles {

	/**
	 * Responsive size control for an icon inside a read-more or book-now button.
	 *
	 * @param \Elementor\Widget_Base $widget          Widget instance.
	 * @param string                 $control_id      Control ID. Desktop value is stored on this key.
	 * @param array                  $button_selectors Selectors for the button or its wrapper. Each must contain .eb-btn-icon.
	 * @return void
	 */
	public static function register_button_icon_size( $widget, $control_id, $button_selectors ) {
		$button_selectors = (array) $button_selectors;
		$selectors        = array();

		foreach ( $button_selectors as $selector ) {
			$icon = '{{WRAPPER}} ' . $selector . ' .eb-btn-icon';
			$svg  = '{{WRAPPER}} ' . $selector . ' .eb-btn-icon svg';

			$selectors[ $icon . ', ' . $icon . ' i' ] = 'font-size: {{SIZE}}{{UNIT}};';
			$selectors[ $svg ]                        = 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};';
		}

		$widget->add_responsive_control(
			$control_id,
			array(
				'label'      => esc_html__( 'Button Icon Size', 'zeventra' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px'  => array(
						'min' => 6,
						'max' => 80,
					),
					'em'  => array(
						'min'  => 0.4,
						'max'  => 4,
						'step' => 0.1,
					),
					'rem' => array(
						'min'  => 0.4,
						'max'  => 4,
						'step' => 0.1,
					),
				),
				'selectors'  => $selectors,
			)
		);
	}

	/**
	 * Content controls for event meta icons. Location keeps its existing switcher.
	 *
	 * @param \Elementor\Widget_Base $widget Widget instance.
	 * @return void
	 */
	public static function register_meta_icon_content( $widget ) {
		$widget->add_control(
			'location_icon',
			array(
				'label'       => esc_html__( 'Location Icon', 'zeventra' ),
				'type'        => Controls_Manager::ICONS,
				'skin'        => 'inline',
				'label_block' => false,
				'condition'   => array(
					'show_location_icon' => 'yes',
				),
			)
		);

		$items = array(
			'show_event_time_icon'       => array(
				'label'    => esc_html__( 'Show Event Time Icon', 'zeventra' ),
				'icon_id'  => 'event_time_icon',
				'icon_lbl' => esc_html__( 'Event Time Icon', 'zeventra' ),
			),
			'show_event_price_icon'      => array(
				'label'    => esc_html__( 'Show Event Price Icon', 'zeventra' ),
				'icon_id'  => 'event_price_icon',
				'icon_lbl' => esc_html__( 'Event Price Icon', 'zeventra' ),
			),
			'show_available_tickets_icon' => array(
				'label'    => esc_html__( 'Show Available Tickets Icon', 'zeventra' ),
				'icon_id'  => 'available_tickets_icon',
				'icon_lbl' => esc_html__( 'Available Tickets Icon', 'zeventra' ),
			),
		);

		foreach ( $items as $switch_id => $item ) {
			$widget->add_control(
				$switch_id,
				array(
					'label'        => $item['label'],
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => esc_html__( 'Yes', 'zeventra' ),
					'label_off'    => esc_html__( 'No', 'zeventra' ),
					'return_value' => 'yes',
					'default'      => 'yes',
				)
			);
			$widget->add_control(
				$item['icon_id'],
				array(
					'label'       => $item['icon_lbl'],
					'type'        => Controls_Manager::ICONS,
					'skin'        => 'inline',
					'label_block' => false,
					'condition'   => array(
						$switch_id => 'yes',
					),
				)
			);
		}
	}

	/**
	 * Independent color and size for meta icons. Unset values inherit the parent typography.
	 *
	 * @param \Elementor\Widget_Base $widget Widget instance.
	 * @return void
	 */
	public static function register_meta_icon_style( $widget ) {
		$widget->start_controls_section(
			'meta_icons_style',
			array(
				'label' => esc_html__( 'Meta Icons', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$items = array(
			'event_time'        => array(
				'label'     => esc_html__( 'Event Time Icon', 'zeventra' ),
				'selector'  => '{{WRAPPER}} .eb-event-time .eb-meta-icon',
				'condition' => 'show_event_time_icon',
			),
			'event_price'       => array(
				'label'     => esc_html__( 'Event Price Icon', 'zeventra' ),
				'selector'  => '{{WRAPPER}} .eb-event-price .eb-meta-icon',
				'condition' => 'show_event_price_icon',
			),
			'available_tickets' => array(
				'label'     => esc_html__( 'Available Tickets Icon', 'zeventra' ),
				'selector'  => '{{WRAPPER}} .eb-available-tickets .eb-meta-icon',
				'condition' => 'show_available_tickets_icon',
			),
		);

		foreach ( $items as $id => $item ) {
			$widget->add_control(
				$id . '_icon_color',
				array(
					'label'     => sprintf(
						/* translators: %s: meta item name. */
						esc_html__( '%s Color', 'zeventra' ),
						$item['label']
					),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						$item['selector']           => 'color: {{VALUE}};',
						$item['selector'] . ' svg'  => 'fill: {{VALUE}};',
					),
					'condition' => array(
						$item['condition'] => 'yes',
					),
				)
			);
			$widget->add_responsive_control(
				$id . '_icon_size',
				array(
					'label'      => sprintf(
						/* translators: %s: meta item name. */
						esc_html__( '%s Size', 'zeventra' ),
						$item['label']
					),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', 'em', 'rem' ),
					'range'      => array(
						'px'  => array(
							'min' => 8,
							'max' => 64,
						),
						'em'  => array(
							'min'  => 0.5,
							'max'  => 4,
							'step' => 0.1,
						),
						'rem' => array(
							'min'  => 0.5,
							'max'  => 4,
							'step' => 0.1,
						),
					),
					'selectors'  => array(
						$item['selector']          => 'font-size: {{SIZE}}{{UNIT}};',
						$item['selector'] . ' svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
					),
					'condition'  => array(
						$item['condition'] => 'yes',
					),
				)
			);
		}

		$widget->end_controls_section();
	}
}

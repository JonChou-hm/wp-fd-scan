<?php
/**
 * One Time schedule fields.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summary.
 *
 * @return array<int, array<string, mixed>>
 */
function wpext_dealpulse_schedule_one_time_fields() {
	$h = 'WPEXT_Dealpulse_Deal_Fields_Helper';

	return array(
		$h::help(
			__( 'Need Help with setting Deal Schedule', 'dealpulse' ),
			'https://wpextender.dev/dealpulse/doc/campaigns/campaign-schedule/'
		),
		array(
			'id'      => 'start_mode',
			'type'    => 'radio',
			'label'   => __( 'Start Time', 'dealpulse' ),
			'default' => 'fixed',
			'options' => array(
				array(
					'value' => 'fixed',
					'label' => __( 'Specific date & time', 'dealpulse' ),
				),
				array(
					'value' => 'relative',
					'label' => __( 'Start after delay', 'dealpulse' ),
				),
			),
		),
		array(
			'id'         => 'relative_start',
			'type'       => 'relative_start',
			'label'      => __( 'Delay', 'dealpulse' ),
			'store'      => false,
			'depends_on' => array(
				array(
					'field' => 'start_mode',
					'value' => 'relative',
				),
			),
		),
		array(
			'id'         => 'start_offset_preset',
			'type'       => 'text',
			'default'    => '1',
			'depends_on' => array(
				array(
					'field' => '_wpext_dealpulse_hidden',
					'value' => '1',
				),
			),
		),
		array(
			'id'         => 'start_offset_hours',
			'type'       => 'number',
			'default'    => 0,
			'depends_on' => array(
				array(
					'field' => '_wpext_dealpulse_hidden',
					'value' => '1',
				),
			),
		),
		array(
			'id'         => 'start_offset_minutes',
			'type'       => 'number',
			'default'    => 0,
			'depends_on' => array(
				array(
					'field' => '_wpext_dealpulse_hidden',
					'value' => '1',
				),
			),
		),
		$h::col(
			2,
			$h::row(
				'start_datetime',
				array(
					'id'         => 'start_date',
					'type'       => 'date',
					'label'      => __( 'Start Date & Time', 'dealpulse' ),
					'default'    => '',
					'required'   => true,
					'depends_on' => array(
						array(
							'field' => 'start_mode',
							'value' => 'fixed',
						),
					),
				)
			)
		),
		$h::col(
			2,
			$h::row(
				'start_datetime',
				array(
					'id'         => 'start_time',
					'type'       => 'time',
					'label'      => '',
					'default'    => '',
					'depends_on' => array(
						array(
							'field' => 'start_mode',
							'value' => 'fixed',
						),
					),
				)
			)
		),
		$h::col(
			2,
			$h::row(
				'end_datetime',
				array(
					'id'       => 'end_date',
					'type'     => 'date',
					'label'    => __( 'End Date & Time', 'dealpulse' ),
					'default'  => '',
					'required' => true,
				)
			)
		),
		$h::col(
			2,
			$h::row(
				'end_datetime',
				array(
					'id'      => 'end_time',
					'type'    => 'time',
					'label'   => '',
					'default' => '',
				)
			)
		),
	);
}

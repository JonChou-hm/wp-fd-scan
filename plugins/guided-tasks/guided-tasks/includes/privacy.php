<?php
/**
 * WordPress personal-data exports and erasure.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $exporters ) {
		$exporters['guided-tasks'] = array(
			'exporter_friendly_name' => 'Clientleaf Guided Tasks',
			'callback'               => static function ( $email ) {
				$user = get_user_by( 'email', $email );
				$run = $user ? get_user_meta( $user->ID, user_key( 'run' ), true ) : null;
				$rows = array();
				if ( is_array( $run ) ) {
					$rows[] = array(
						'group_id'    => 'guided-tasks',
						'group_label' => 'Clientleaf Guided Tasks',
						'item_id'     => 'progress-' . $user->ID,
						'data'        => array(
							array(
								'name'  => 'Guide',
								'value' => get_the_title( $run['guide'] ),
							),
							array(
								'name'  => 'Progress',
								'value' => $run['status'],
							),
							array(
								'name'  => 'Step position',
								'value' => (string) $run['index'],
							),
						),
					);
				}
				return array(
					'data' => $rows,
					'done' => true,
				);
			},
		);
		return $exporters;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $erasers ) {
		$erasers['guided-tasks'] = array(
			'eraser_friendly_name' => 'Clientleaf Guided Tasks',
			'callback'             => static function ( $email ) {
				$user = get_user_by( 'email', $email );
				$run = $user ? get_user_meta( $user->ID, user_key( 'run' ), true ) : false;
				if ( is_array( $run ) ) {
					clear_proof( $run['token'] );
					delete_user_meta( $user->ID, user_key( 'run' ) );
				}
				return array(
					'items_removed'  => (bool) $run,
					'items_retained' => false,
					'messages'       => array(),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}
);

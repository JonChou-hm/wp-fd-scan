<?php
/**
 * Starter: website audit.
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

$recapkit_items = static function ( array $labels ) {
	return array_map(
		static function ( $label ) {
			return array( 'label' => $label );
		},
		$labels
	);
};

return array(
	'name'        => __( 'Website audit', 'recapkit' ),
	'description' => __( 'Findings, scores against targets and what to fix first.', 'recapkit' ),
	'cover'       => __( 'Website Audit', 'recapkit' ),
	'sections'    => array(
		array(
			'title'  => __( 'Summary', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'callout',
					'label'  => __( 'Key finding', 'recapkit' ),
					'config' => array(
						'tone'        => 'warning',
						'placeholder' => __( 'The biggest issue, and why it matters.', 'recapkit' ),
					),
				),
				array(
					'type'   => 'metrics',
					'label'  => __( 'Scores', 'recapkit' ),
					'config' => array(
						'before'  => __( 'Now', 'recapkit' ),
						'after'   => __( 'Target', 'recapkit' ),
						'metrics' => array(
							array(
								'label'  => __( 'Performance', 'recapkit' ),
								'unit'   => '',
								'better' => 'up',
							),
							array(
								'label'  => __( 'Accessibility', 'recapkit' ),
								'unit'   => '',
								'better' => 'up',
							),
							array(
								'label'  => __( 'Search engine basics', 'recapkit' ),
								'unit'   => '',
								'better' => 'up',
							),
							array(
								'label'  => __( 'Page weight', 'recapkit' ),
								'unit'   => 'MB',
								'better' => 'down',
							),
						),
					),
				),
			),
		),
		array(
			'title'  => __( 'Findings', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'table',
					'label'  => __( 'Findings', 'recapkit' ),
					'config' => array( 'columns' => $recapkit_items( array( __( 'Area', 'recapkit' ), __( 'Finding', 'recapkit' ), __( 'Priority', 'recapkit' ), __( 'Recommendation', 'recapkit' ) ) ) ),
				),
				array(
					'type'   => 'checklist',
					'label'  => __( 'Checks', 'recapkit' ),
					'config' => array(
						'notes' => true,
						'items' => $recapkit_items(
							array(
								__( 'Secure connection (HTTPS) everywhere', 'recapkit' ),
								__( 'Works well on phones', 'recapkit' ),
								__( 'Images sized and compressed', 'recapkit' ),
								__( 'Software up to date', 'recapkit' ),
								__( 'Backups in place', 'recapkit' ),
								__( 'Readable text contrast', 'recapkit' ),
							)
						),
					),
				),
			),
		),
		array(
			'title'  => __( 'Screenshots', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'images',
					'label'  => __( 'Screenshots', 'recapkit' ),
					'config' => array( 'columns' => 2 ),
				),
			),
		),
		array(
			'title'  => __( 'Next steps', 'recapkit' ),
			'blocks' => array(
				array(
					'type'  => 'text',
					'label' => __( 'Plan', 'recapkit' ),
				),
			),
		),
	),
);

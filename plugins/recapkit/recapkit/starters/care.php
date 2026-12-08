<?php
/**
 * Starter: monthly website care report.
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
	'name'        => __( 'Monthly website care', 'recapkit' ),
	'description' => __( 'What was updated, checked and improved this month, with the numbers.', 'recapkit' ),
	'cover'       => __( 'Website Care Report', 'recapkit' ),
	'sections'    => array(
		array(
			'title'  => __( 'This month at a glance', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'callout',
					'label'  => __( 'Highlight', 'recapkit' ),
					'help'   => __( 'One or two sentences the client should read even if they read nothing else.', 'recapkit' ),
					'config' => array(
						'tone'        => 'success',
						'placeholder' => __( 'Everything is up to date and the site is 18% faster than last month.', 'recapkit' ),
					),
				),
				array(
					'type'   => 'facts',
					'label'  => __( 'Plan details', 'recapkit' ),
					'config' => array( 'rows' => $recapkit_items( array( __( 'Care plan', 'recapkit' ), __( 'Hours used', 'recapkit' ), __( 'Next review', 'recapkit' ) ) ) ),
				),
				array(
					'type'  => 'text',
					'label' => __( 'Summary', 'recapkit' ),
				),
			),
		),
		array(
			'title'  => __( 'Updates and maintenance', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'checklist',
					'label'  => __( 'Routine checks', 'recapkit' ),
					'config' => array(
						'notes' => true,
						'items' => $recapkit_items(
							array(
								__( 'WordPress updated', 'recapkit' ),
								__( 'Plugins updated', 'recapkit' ),
								__( 'Theme updated', 'recapkit' ),
								__( 'Backups checked and restorable', 'recapkit' ),
								__( 'Uptime monitored', 'recapkit' ),
								__( 'Security scan run', 'recapkit' ),
								__( 'Forms tested', 'recapkit' ),
								__( 'Broken links checked', 'recapkit' ),
							)
						),
					),
				),
				array(
					'type'   => 'table',
					'label'  => __( 'Updates applied', 'recapkit' ),
					'config' => array( 'columns' => $recapkit_items( array( __( 'Name', 'recapkit' ), __( 'From', 'recapkit' ), __( 'To', 'recapkit' ) ) ) ),
				),
			),
		),
		array(
			'title'  => __( 'Performance', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'metrics',
					'label'  => __( 'Compared with last month', 'recapkit' ),
					'config' => array(
						'before'  => __( 'Last month', 'recapkit' ),
						'after'   => __( 'This month', 'recapkit' ),
						'metrics' => array(
							array(
								'label'  => __( 'Uptime', 'recapkit' ),
								'unit'   => '%',
								'better' => 'up',
							),
							array(
								'label'  => __( 'Page load time', 'recapkit' ),
								'unit'   => 's',
								'better' => 'down',
							),
							array(
								'label'  => __( 'Performance score', 'recapkit' ),
								'unit'   => '',
								'better' => 'up',
							),
							array(
								'label'  => __( 'Visitors', 'recapkit' ),
								'unit'   => '',
								'better' => 'up',
							),
						),
					),
				),
			),
		),
		array(
			'title'  => __( 'Work done', 'recapkit' ),
			'blocks' => array(
				array(
					'type'   => 'table',
					'label'  => __( 'Tasks', 'recapkit' ),
					'config' => array( 'columns' => $recapkit_items( array( __( 'Date', 'recapkit' ), __( 'Task', 'recapkit' ), __( 'Time', 'recapkit' ) ) ) ),
				),
			),
		),
		array(
			'title'  => __( 'Recommendations', 'recapkit' ),
			'blocks' => array(
				array(
					'type'  => 'text',
					'label' => __( 'What we suggest next', 'recapkit' ),
				),
				array(
					'type'  => 'links',
					'label' => __( 'Helpful links', 'recapkit' ),
				),
			),
		),
	),
);

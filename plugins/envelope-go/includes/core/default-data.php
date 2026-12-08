<?php defined( 'WPINC' ) || exit;

/**
 * Default Plugin Settings Structure.
 *
 * This file defines the complete structure of the plugin's default settings,
 * including option names, default values, field types, visibility, and tab assignments.
 * Used by the XML for Google Merchant Center plugin through the ENGO_Data class to initialize 
 * and manage plugin settings.
 *
 * The array `$data_arr` contains all public and private options, grouped logically
 * into tabs for the admin interface. Private options are used internally (e.g., status,
 * timestamps), while public ones are displayed in the settings form.
 *
 * @since      0.1.0
 * @version    0.9.0 (01-12-2026)
 * @package    ENGO
 * @subpackage ENGO/includes/core
 * 
 * @param $registered_image_sizes  Get registered image sizes.
 */

$args = [
	'post_type' => 'engo_email_template',
	'posts_per_page' => -1,
	'post_status' => 'publish'
];
$query = new WP_Query( $args );
// Формируем итоговый массив
$email_templates_arr = [];
if ( $query->have_posts() ) {
	while ( $query->have_posts() ) {
		$query->the_post();
		$email_templates_arr[] = [
			'value' => get_the_ID(),
			'text' => get_the_title()
		];
	}
}
wp_reset_postdata();

/** 
 * @var array $data_arr The resulting array of settings; returned implicitly via include. 
 */
$data_arr = [
	[  // date when the plugin settings were saved
		'opt_name' => 'engo_date_save_set',
		'def_val' => '1', // timestamp format
		'mark' => 'private',
		'type' => 'auto',
		'tab' => 'none'
	],
	[ // дата начала рассылки
		'opt_name' => 'engo_date_mailing_start',
		'def_val' => '-', // 'Y-m-d H:i
		'mark' => 'private',
		'type' => 'auto',
		'tab' => 'none'
	],
	[ // дата завершения рассылки
		'opt_name' => 'engo_date_mailing_end',
		'def_val' => '-', // 'Y-m-d H:i
		'mark' => 'private',
		'type' => 'auto',
		'tab' => 'none'
	],
	// ------------------- ОСНОВНЫЕ НАСТРОЙКИ -------------------
	[
		'opt_name' => 'engo_mailing_status',
		'def_val' => 'enabled',
		'mark' => 'private',
		'type' => 'select',
		'tab' => 'none',
		'data' => [
			'has_next' => true,
			'table_location' => 'th-td',
			'label' => __( 'Mailing status', 'envelope-go' ),
			'desc' => '',
			'woo_attr' => false,
			'key_value_arr' => [
				// [ 'value' => 'disabled', 'text' => __( 'Disabled', 'envelope-go' ) ],
				[ 'value' => 'enabled', 'text' => __( 'Ready to start', 'envelope-go' ) ],
				[ 'value' => 'in_progress', 'text' => __( 'Mailing in progress', 'envelope-go' ) ],
				[ 'value' => 'paused', 'text' => __( 'Paused', 'envelope-go' ) ],
				[ 'value' => 'completed', 'text' => __( 'Completed', 'envelope-go' ) ],
				[ 'value' => 'failed', 'text' => __( 'Failed', 'envelope-go' ) ]
			]
		]
	],
	[
		'opt_name' => 'engo_cron_start_time',
		'def_val' => 'now',
		'mark' => 'public',
		'type' => 'select',
		'tab' => 'main_tab',
		'data' => [
			'has_next' => false,
			'table_location' => 'th-td',
			'label' => __( 'Starting mailing at the specified time', 'envelope-go' ),
			'desc' => sprintf( '%s',
				__( 'The time at which the mailing should start', 'envelope-go' )
			),
			'woo_attr' => false,
			'key_value_arr' => [
				[ 'value' => 'now', 'text' => __( 'Now', 'envelope-go' ) ],
				[ 'value' => '1am', 'text' => '01-00' ],
				[ 'value' => '2am', 'text' => '02-00' ],
				[ 'value' => '3am', 'text' => '03-00' ],
				[ 'value' => '4am', 'text' => '04-00' ],
				[ 'value' => '5am', 'text' => '05-00' ],
				[ 'value' => '6am', 'text' => '06-00' ],
				[ 'value' => '7am', 'text' => '07-00' ],
				[ 'value' => '8am', 'text' => '08-00' ],
				[ 'value' => '9am', 'text' => '09-00' ],
				[ 'value' => '10am', 'text' => '10-00' ],
				[ 'value' => '11am', 'text' => '11-00' ],
				[ 'value' => '12pm', 'text' => '12-00' ],
				[ 'value' => '1pm', 'text' => '13-00' ],
				[ 'value' => '2pm', 'text' => '14-00' ],
				[ 'value' => '3pm', 'text' => '15-00' ],
				[ 'value' => '4pm', 'text' => '16-00' ],
				[ 'value' => '5pm', 'text' => '17-00' ],
				[ 'value' => '6pm', 'text' => '18-00' ],
				[ 'value' => '7pm', 'text' => '19-00' ],
				[ 'value' => '8pm', 'text' => '20-00' ],
				[ 'value' => '9pm', 'text' => '21-00' ],
				[ 'value' => '10pm', 'text' => '22-00' ],
				[ 'value' => '11pm', 'text' => '23-00' ],
				[ 'value' => '12am', 'text' => '00-00' ]
			]
		]
	],
	[
		'opt_name' => 'engo_assignment',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'main_tab',
		'data' => [
			'label' => __( 'Assignment', 'envelope-go' ),
			'desc' => __( 'Not used in mailing. Inner note for your convenience', 'envelope-go' ),
			'placeholder' => __( 'For customer', 'envelope-go' ),
			'tr_class' => 'engo_tr'
		]
	],
	[
		'opt_name' => 'engo_mailing_rules',
		'def_val' => 'one_time_email',
		'mark' => 'public',
		'type' => 'select',
		'tab' => 'main_tab',
		'data' => [
			'label' => __( 'Mailing rules', 'envelope-go' ),
			'desc' => '',
			'woo_attr' => false,
			'key_value_arr' => [
				[
					'value' => 'one_time_email',
					'text' => __( 'One-time email', 'envelope-go' )
				],
				[
					'value' => 'email_series',
					'text' => __( 'Email series', 'envelope-go' )
				],
				[
					'value' => 'post_purchase_automated_email',
					'text' => __( 'Post-purchase automated email', 'envelope-go' )
				]
			]
		]
	],
	[
		'opt_name' => 'engo_sender_name',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'main_tab',
		'data' => [
			'label' => __( 'Sender Name', 'envelope-go' ),
			'desc' => sprintf( '%s.<br/>%s: <code>%s</code>',
				__(
					'The name that will appear in the "From" field for your recipients (e.g., "My Store")',
					'envelope-go'
				),
				__( 'Default value', 'envelope-go' ),
				get_bloginfo( 'name' )
			),
			'placeholder' => '',
			'tr_class' => 'engo_tr'
		]
	],
	[
		'opt_name' => 'engo_sender_email',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'main_tab',
		'data' => [
			'label' => __( 'Sender Email Address', 'envelope-go' ),
			'desc' => sprintf( '%s.<br/>%s: <code>%s</code>',
				__(
					'The email address that will be used to send messages. We recommend using a verified business email to avoid spam filters',
					'envelope-go'
				),
				__( 'Default value', 'envelope-go' ),
				'no-reply@' . $_SERVER['HTTP_HOST']
			),
			'placeholder' => 'my_email@site.ru',
			'tr_class' => 'engo_tr'
		]
	],
	[
		'opt_name' => 'engo_reply_to_email',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'main_tab',
		'data' => [
			'label' => __( 'Reply-To address', 'envelope-go' ),
			'desc' => sprintf( '%s.<br/>%s: <code>%s</code>',
				__(
					'The address to which replies from recipients will be sent (when they press "Reply")',
					'envelope-go'
				),
				__( 'Default value', 'envelope-go' ),
				__( 'same as sender email', 'envelope-go' )
			),
			'placeholder' => 'support@site.ru',
			'tr_class' => 'engo_tr'
		]
	],
	[
		'opt_name' => 'engo_emails_per_minute_limit',
		'def_val' => '10',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'main_tab',
		'data' => [
			'label' => __( 'Max emails per minute', 'envelope-go' ),
			'desc' => sprintf( '%s. %s',
				__( 'The maximum number of emails that can be sent per minute', 'envelope-go' ),
				__(
					'This limit helps control the sending speed and prevents your emails from being blocked or marked as spam',
					'envelope-go'
				)
			),
			'placeholder' => '',
			'tr_class' => 'engo_tr'
		]
	],
	// ------------------- НАСТРОЙКИ МАЙЛИНГА -------------------
	[
		'opt_name' => 'engo_recipients',
		'def_val' => 'all_subscribers_and_subscribers',
		'mark' => 'public',
		'type' => 'select',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'label' => __( 'Email recipients', 'envelope-go' ),
			'desc' => '',
			'woo_attr' => false,
			'key_value_arr' => [
				[
					'value' => 'all_subscribers_and_subscribers',
					'text' => sprintf( '%s & %s',
						__( 'All subscribers', 'envelope-go' ),
						__( 'All customers', 'envelope-go' )
					)
				],
				[
					'value' => 'all_subscribers',
					'text' => __( 'All subscribers', 'envelope-go' )
				],
				[
					'value' => 'all_customers',
					'text' => __( 'All customers', 'envelope-go' )
				]
				// [
				//	'value' => 'all_customers_last_30_days',
				//	'text' => __( 'All customers last 30 days', 'envelope-go' )
				// ]
			],
			'block_name' => 'email_recipients',
			'block_name_for_desc' => __( 'Email recipients', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_products_ids',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'label' => __( 'Buyers of products', 'envelope-go' ),
			'desc' => __( 'List the product IDs separated by commas', 'envelope-go' ),
			'placeholder' => '15, 267, 289',
			'tr_class' => 'engo_tr',
			'block_name' => 'email_recipients',
			'block_name_for_desc' => __( 'Email recipients', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_exclude_emails',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'label' => __( 'Exclude emails / domains', 'envelope-go' ),
			'desc' => __(
				'Enter emails or domains to skip sending. Examples: test@gmail.com or gmail.com, yandex.ru. Separate with commas',
				'envelope-go'
			),
			'placeholder' => 'test@gmail.com, gmail.com',
			'tr_class' => 'engo_tr',
			'block_name' => 'email_recipients',
			'block_name_for_desc' => __( 'Email recipients', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_email_template',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'select',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'has_next' => false,
			'table_location' => 'th-td',
			'label' => __( 'Email Template', 'envelope-go' ),
			'desc' => sprintf( '%s',
				__( 'Select the email template to send', 'envelope-go' )
			),
			'woo_attr' => false,
			'key_value_arr' => $email_templates_arr,
			'block_name' => 'email_template',
			'block_name_for_desc' => __( 'Email Template', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_email_delay',
		'def_val' => '0',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'has_next' => false,
			'table_location' => 'th-td',
			'label' => __( 'Delay in days', 'envelope-go' ),
			'desc' => '',
			'placeholder' => '',
			'block_name' => 'email_template',
			'block_name_for_desc' => __( 'Email Template', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_trigger_type',
		'def_val' => 'product_id',
		'mark' => 'public',
		'type' => 'select',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'has_next' => false,
			'table_location' => 'th-td',
			'label' => __( 'Trigger type', 'envelope-go' ),
			'desc' => '',
			'woo_attr' => false,
			'key_value_arr' => [
				[ 'value' => 'product_id_in_order', 'text' => __( 'Product ID in order', 'envelope-go' ) ]
			],
			'block_name' => 'email_trigger',
			'block_name_for_desc' => __( 'Email trigger', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_trigger_value',
		'def_val' => '',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'label' => __( 'Trigger value', 'envelope-go' ),
			'desc' => '',
			'placeholder' => '',
			'tr_class' => 'engo_tr',
			'block_name' => 'email_trigger',
			'block_name_for_desc' => __( 'Email trigger', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_skip_if_purchased',
		'def_val' => 'yes',
		'mark' => 'public',
		'type' => 'select',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'has_next' => false,
			'table_location' => 'th-td',
			'label' => __( 'Skip sending if product was purchased recently', 'envelope-go' ),
			'desc' => __(
				'The email will not be sent if the recipient bought any product from the list within the period below, counted from the moment of sending',
				'envelope-go'
			),
			'key_value_arr' => [
				[ 'value' => 'yes', 'text' => __( 'Yes', 'envelope-go' ) ],
				[ 'value' => 'no', 'text' => __( 'No', 'envelope-go' ) ]
			],
			'block_name' => 'email_trigger',
			'block_name_for_desc' => __( 'Email trigger', 'envelope-go' )
		]
	],
	[
		'opt_name' => 'engo_skip_period_days',
		'def_val' => '365',
		'mark' => 'public',
		'type' => 'text',
		'tab' => 'mailing_rules_tab',
		'data' => [
			'has_next' => false,
			'table_location' => 'th-td',
			'label' => __( 'Look-back period, days', 'envelope-go' ),
			'placeholder' => '365',
			'tr_class' => 'engo_tr',
			'block_name' => 'email_trigger',
			'block_name_for_desc' => __( 'Email trigger', 'envelope-go' )
		]
	]
];

for ( $i = 1; $i < 6; $i++ ) {

	$arr = [
		[
			'opt_name' => 'engo_email_template_status_' . $i,
			'def_val' => 'disabled',
			'mark' => 'public',
			'type' => 'select',
			'tab' => 'mailing_rules_tab',
			'data' => [
				'has_next' => false,
				'table_location' => 'th-td',
				'label' => __( 'Email template status', 'envelope-go' ),
				'desc' => '',
				'woo_attr' => false,
				'key_value_arr' => [
					[ 'value' => 'disabled', 'text' => __( 'Disabled', 'envelope-go' ) ],
					[ 'value' => 'enabled', 'text' => __( 'Enabled', 'envelope-go' ) ]
				],
				'block_name' => 'email_template_series_' . $i,
				'block_name_for_desc' => sprintf( '%s %s', __( 'Email', 'envelope-go' ), $i )
			]
		],
		[
			'opt_name' => 'engo_email_template_' . $i,
			'def_val' => '',
			'mark' => 'public',
			'type' => 'select',
			'tab' => 'mailing_rules_tab',
			'data' => [
				'has_next' => false,
				'table_location' => 'th-td',
				'label' => __( 'Email Template', 'envelope-go' ),
				'desc' => sprintf( '%s',
					__( 'Select the email template to send', 'envelope-go' )
				),
				'woo_attr' => false,
				'key_value_arr' => $email_templates_arr,
				'block_name' => 'email_template_series_' . $i,
				'block_name_for_desc' => sprintf( '%s %s', __( 'Email', 'envelope-go' ), $i )
			]
		],
		[
			'opt_name' => 'engo_email_delay_' . $i,
			'def_val' => '0',
			'mark' => 'public',
			'type' => 'text',
			'tab' => 'mailing_rules_tab',
			'data' => [
				'has_next' => false,
				'table_location' => 'th-td',
				'label' => __( 'Delay in days', 'envelope-go' ),
				'desc' => '',
				'placeholder' => '',
				'block_name' => 'email_template_series_' . $i,
				'block_name_for_desc' => sprintf( '%s %s', __( 'Email', 'envelope-go' ), $i )
			]
		]
	];

	$data_arr = array_merge( $data_arr, $arr );

}

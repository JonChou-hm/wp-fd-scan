<?php 
/*
 * Plugin Name: EventMobi Registration
 * Plugin URI: https://www.eventmobi.com
 * Description: The EventMobi Registration plugin allows you to seamlessly and quickly embed EventMobi registration sites into your WordPress site.
 * Author: EventMobi
 * Author URI: https://github.com/EventMobi
 * Version: 1.0.0
 * Requires at least: 5.6
 * Tested up to: 6.4.2
 * Text Domain: eventmobi-registration
 * Copyright (c) 2023 EventMobi
 *
*/
define('EVENTMOBI_BASE_URL', plugin_dir_url(__FILE__));
class EventmobiRegistration {
	private $eventmobi_options;
	public function __construct() {
		add_action( 'admin_menu', array($this, 'eventmobi_add_plugin_page'));
		add_action( 'admin_init', array( $this, 'eventmobi_page_init' ) );
		add_action( 'admin_enqueue_scripts', array($this,'eventmobi_enqueue_admin_style'));
		add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this,'eventmobi_registration_add_documentation_link'));
		add_filter( 'plugin_row_meta', array($this, 'plugin_row_meta' ), 10, 2 );
		/*shortcode*/
		add_shortcode('eventmobi-reg', array($this,'eventmobi_generated_shortcode'));		
	}


	function eventmobi_registration_add_documentation_link($links) {
	    // Add the documentation link to the existing links.
	    $documentation_link = '<a href="'.home_url().'/wp-admin/admin.php?page=eventmobi-api">' . esc_attr( esc_html__( 'Settings', 'eventmobi-registration' ) ) . '</a>';
	    $links[] = $documentation_link;

	    return $links;
	}

	// Hook into the 'plugin_action_links_PLUGIN_FILE' filter.
	
	public function plugin_row_meta( $plugin_meta, $plugin_file ) {
			$row_meta = [
				'docs' => '<a href="https://help.eventmobi.com/" aria-label="' . esc_attr( esc_html__( 'View Documentation', 'eventmobi-registration' ) ) . '" target="_blank">' . esc_html__( 'Documentation', 'eventmobi-registration' ) . '</a>',
			];

			$plugin_meta = array_merge( $plugin_meta, $row_meta );

		return $plugin_meta;
	}


	function eventmobi_generated_shortcode($atts) {
	    // Set default attributes and merge with user-provided attributes
	    $atts = shortcode_atts(array(
	        'eventcode' => '',
	        'color' => '',
	        'textcolor' => '',
	        'text' => '',
	    ), $atts);

	    // Validate and sanitize attributes
	    $eventcode =  esc_attr(sanitize_text_field($atts['eventcode']));
	    $buttoncolor = sanitize_text_field($atts['color']);
	    $buttontextcolor = sanitize_text_field($atts['textcolor']);
	    $buttontext = esc_attr(sanitize_text_field($atts['text']));

	    // Store the base URL in an array
	    $base_url = 'https://register.eventmobi.com';

	    $css = "
	    <style>
		  .eventmobi-embed-button {
		    background-color: ".$buttoncolor." !important;
		    color: ".$buttontextcolor." !important;
		    border: none !important;
		    padding: 10px 20px !important;
		    border-radius: 5px !important;
		    cursor: pointer !important;
		  }
		</style>
		";
		$params = array(
		    'url' => "$base_url/$eventcode?embed=true"
		);

		// Use http_build_query to encode the parameters
		$query_string = http_build_query($params);

	    // Prepare URL parameters as an associative array
	    // Generate the script tag
	    $scriptTag ="<a href=\"$base_url/$eventcode\" target=\"_blank\" rel=\"noreferrer\" id=\"eventmobi-embed-button\" style=\"background-color: $buttoncolor; color: $buttontextcolor;\">$buttontext</a><script id=\"embed-script\" src=\"$base_url/embed.js?$query_string\"></script>";
	    $output = '<div class="eventmobi-script">' . $css . $scriptTag . '</div>';
        
   
	    return $output;
	}

    public function calling_eventmobi_api()
    {

    	$eventmobi_option_name = get_option('eventmobi_option_name');
        $eventmobi_api_key = isset($eventmobi_option_name['eventmobi_api_key']) ? esc_attr($eventmobi_option_name['eventmobi_api_key']) : '';

        $complete_url = 'https://uapi.eventmobi.com/events/?feature_enabled=is_registration_v2_enabled';
        if ($eventmobi_api_key) {
            $args = array(
                'method' => 'GET',
                'timeout' => 45,
                'sslverify' => false,
                'headers' => array(
                	'Accept' => 'application/vnd.eventmobi+json; version=3',
                    'Authorization' => 'Bearer ' . $eventmobi_api_key 
                )

            );
            $request = wp_remote_get($complete_url, $args);

            if (is_wp_error($request) || wp_remote_retrieve_response_code($request) != 200) {
                error_log(print_r($request, true));
            }
            $response = wp_remote_retrieve_body($request);
            return $response;

        } else {
            return false;
        }

    }
    
	public function eventmobi_add_plugin_page()
    {
        add_menu_page(
            'EventMobi Registration', // page_title
            'EventMobi Registration', // menu_title
            'manage_options', // capability
            'eventmobi-api', // menu_slug
            array($this, 'eventmobi_create_admin_page'), // function
            ''.EVENTMOBI_BASE_URL.'/admin-assets/image/EventMobi-icon.png', // icon_url
            null // position
        );
    }

    public function eventmobi_create_admin_page()
	{
        $this->eventmobi_options = get_option( 'eventmobi_option_name' );
    ?>
        <div class="wrap">
            <?php settings_errors();
            ?>

            <form method="post" action="options.php">
                <?php
                settings_fields('eventmobi_option_group');
                do_settings_sections('eventmobi-admin');
                submit_button();
                ?>
            </form>
        </div>
    <?php 
	}

   	public function eventmobi_page_init() {
	    register_setting(
	        'eventmobi_option_group', // option_group
	        'eventmobi_option_name', // option_name
	        array( $this, 'eventmobi_sanitize' ) // sanitize_callback
	    );

	    add_settings_section(
	        'eventmobi_setting_section', // id
	        'EventMobi Registration', // title
	        array( $this, 'eventmobi_section_info' ), // callback
	        'eventmobi-admin' // page
	    );

	    add_settings_field(
	        'eventmobi_api_selection', // id
	        'Settings', // title
	        array($this, 'eventmobi_api_selection_callback'), // callback
	        'eventmobi-admin', // page
	        'eventmobi_setting_section' // section
	    );

	    add_settings_field(
	        'eventmobi_api_key', // id
	        '', // title
	        array($this, 'eventmobi_api_key_callback'), // callback
	        'eventmobi-admin', // page
	        'eventmobi_setting_section' // section
	    );

	}

	public function eventmobi_sanitize($input)
    {
        $sanitary_values = array();
        if (isset($input['api_selection'])) {
            $sanitary_values['api_selection'] = sanitize_text_field($input['api_selection']);
        }

        if (isset($input['eventmobi_api_key'])) {
            $sanitary_values['eventmobi_api_key'] = sanitize_text_field($input['eventmobi_api_key']);
        }

        return $sanitary_values;
    }

	public function eventmobi_section_info() {
        // Section description or content
    }

	public function eventmobi_api_selection_callback() {
	    if($this->eventmobi_options['api_selection'])
		{
	    	$api_selection = isset($this->eventmobi_options['api_selection']) ? sanitize_text_field($this->eventmobi_options['api_selection']) : '';
		}
		else
		{
	    	$api_selection = 'with_api';
		}
		echo '<div class="eventmobi-api-content">';
		echo '<p>Embed EventMobi Registration easily with the graphical editor or a shortcode. In your editor, you can create a new EventMobi Registration block and enter your short code and button details.</p>';
		echo '<p>You can also connect the plugin directly to your EventMobi account and choose the event you want to connect to from a list.</p>';
		echo '<p>If you prefer using the code editor, this plugin also allows you to use a shortcode.</p>';
		echo '<p><strong>Shortcode Example:</strong><br><span id="cust-clipboard-withapi">[eventmobi-reg eventcode="youreventcode" color="#F0F0F0" text="Register now" textcolor="#000000"]</span>&nbsp<a href="javascript:void(0);" id="cust-click-withapi"><img class="cust-copy-icon" src="'.EVENTMOBI_BASE_URL.'/admin-assets/image/copy_icon.png"></a></p>';
		echo '<p>&nbsp</p>';
	    echo '<label><input type="radio" name="eventmobi_option_name[api_selection]" value="with_api" ' . checked($api_selection, 'with_api', false) . '> ' . __( 'Connect to EventMobi', 'eventmobi-registration' ) . '</label>&nbsp';
	    echo '<label><input type="radio" name="eventmobi_option_name[api_selection]" value="without_api" ' . checked($api_selection, 'without_api', false) . '> ' . __( 'Enter shortcode manually', 'eventmobi-registration' ) . '</label>&nbsp';
	    echo '</div>';
	}

	public function eventmobi_api_key_callback() {

	    echo '<div id="eventmobi-api-key-container">';
	    echo '<p>To find or create your EventMobi API key, <a href="https://experience.eventmobi.com/" target="_blank">click here</a> or read this <a href="https://help.eventmobi.com/en/knowledge" target="_blank">support article</a>.</p>';
	    echo '<h2>Your EventMobi API Key</h2>';
	    printf('<input class="regular-text" type="password" id="eventmobi_api_key" name="eventmobi_option_name[eventmobi_api_key]" id="eventmobi_api_key" placeholder="%s" value="%s"> <a href="javascript:void(0);"><img class="toggle-password cust-eye-slash cust-eye-icon" id="toggle-password" src="'.EVENTMOBI_BASE_URL.'/admin-assets/image/eye_slash_icon.png"></a>', __('API Key', 'eventmobi-registration'),
	        isset($this->eventmobi_options['eventmobi_api_key']) ? esc_attr(sanitize_text_field($this->eventmobi_options['eventmobi_api_key'])) : '');
	    echo '</div>';
	}


	public function eventmobi_enqueue_admin_style() {
        $eventmobi_option_name = get_option('eventmobi_option_name');
        $api_selection = isset($eventmobi_option_name['api_selection']) ? esc_attr($eventmobi_option_name['api_selection']) : '';
        $eventmobi_api_key = isset($eventmobi_option_name['eventmobi_api_key']) ? esc_attr($eventmobi_option_name['eventmobi_api_key']) : '';
        $logo_image = EVENTMOBI_BASE_URL . "/admin-assets/image/EventMobi-logo.png";
        $icon_image = EVENTMOBI_BASE_URL . "/admin-assets/image/EventMobi-icon.png";

        $get_states = $this->calling_eventmobi_api();
		$data= json_decode($get_states);
		$eventCodes = array(); // Initialize an empty array to store the "code" values
		
		if (!empty($data->data)) {
		    foreach ($data->data as $event) {
		        if (isset($event->code)) {
		            $eventCodes[] = esc_attr(sanitize_text_field($event->code)); // Add the "code" to the array
		        }
		    }
		}

		$eye_slash_icon = EVENTMOBI_BASE_URL . "/admin-assets/image/eye_slash_icon.png";
        $eye_icon = EVENTMOBI_BASE_URL . "/admin-assets/image/eye_icon.png";

        wp_enqueue_script('admin-eventmobi-custom-js', plugins_url('/admin-assets/js/admin-custom.js', __FILE__), array('jquery'), time());
        wp_enqueue_script('admin-eventmobi-block-js', plugins_url('/admin-assets/js/block.js', __FILE__), array('wp-blocks', 'wp-components', 'wp-editor'), time());
        wp_localize_script(
		    'admin-eventmobi-custom-js', 
		    'eyedata', 
		    array(
		        'eye_slash_icon' => $eye_slash_icon,
		        'eye_icon' => $eye_icon
		    )
		);

        wp_enqueue_style('eventmobi-editor-style', plugins_url('/admin-assets/css/editor-style.css', __FILE__), array('wp-edit-blocks'), time());
        wp_localize_script(
		    'admin-eventmobi-block-js', 
		    'eventmobiData', 
		    array(
		        'apiSelection' => $api_selection,
		        'logo_image' => $logo_image,
		        'icon_image' => $icon_image,
		        'logo_image_alt' => __('EventMobi Logo', 'eventmobi-registration'),
		        'apieventcodes' => $eventCodes,
		        'textDomain' => 'eventmobi-registration',
		        'EventCodeHeading' => __('Choose your registration', 'eventmobi-registration'),
		        'EventCodePlaceholder' => __('Enter Event Code', 'eventmobi-registration'),
		        'SelectEventCode' => __('Select Your Event', 'eventmobi-registration'),
		        'ButtonColor' => __('Button Color', 'eventmobi-registration'),
		        'ButtonTextColor' => __('Button Text Color', 'eventmobi-registration'),
		        'ButtonText' => __('Button Text', 'eventmobi-registration'),
		        'ButtonNote' => __('Note: Simply copy the generated shortcode and paste it into your desired shortcode block!', 'eventmobi-registration')
		    )
		);
	}

}

$eventmobi = new EventmobiRegistration();
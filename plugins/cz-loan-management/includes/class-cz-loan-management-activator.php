<?php

/**
 * Fired during plugin activation
 *
 * @link       https://www.contriverz.com/
 * @since      1.0.0
 *
 * @package    Cz_Loan_Management
 * @subpackage Cz_Loan_Management/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Cz_Loan_Management
 * @subpackage Cz_Loan_Management/includes
 * @author     Team Contriverz <admin@contriverz.com>
 */
class Cz_Loan_Management_Activator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {

	/** Add tables into databse for loan management **/
		global $wpdb;

		$tblname = 'cz_loan_management';
		$wp_track_table = $wpdb->prefix . "$tblname";
		$table2  = 'cz_loan_management_currencies';
		$wp_track_table2 = $wpdb->prefix . "$table2";

		/**Check to see if the table exists already, if not, then create it**/

		if($wpdb->get_var( "show tables like '$wp_track_table'" ) != $wp_track_table) 
		{ 

		$sql  = "CREATE TABLE `". $wp_track_table ."` ( ";
		$sql .= " `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, ";
		$sql .= " `loan_period` int(50) NOT NULL, "; 
		$sql .= " `loan_percentage` double NOT NULL,";
		$sql .= " `status` varchar(10) NOT NULL,"; 
		$sql .= "  `created` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"; 
		$sql .= ") ENGINE=InnoDB DEFAULT CHARSET=latin1;";
		$sql .= "INSERT INTO " .$wpdb->prefix."cz_loan_management (`id`, `loan_period`, `loan_percentage`, `status`) VALUES
		                (1, '6', '4', 'Y'),
		                (2, '9', '6', 'Y'),
		                (3, '12', '9', 'Y'),
		                (4, '18', '12', 'Y'),
		                (5, '24', '15', 'Y'),
		                (6, '36', '18', 'Y')";
		require_once( ABSPATH . '/wp-admin/includes/upgrade.php' );
		dbDelta($sql);
		}
		if($wpdb->get_var( "show tables like '$wp_track_table2'" ) != $wp_track_table2){
		$sql2  = "CREATE TABLE `". $wp_track_table2 ."` ( ";
		$sql2 .= " `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY, ";
		$sql2 .= " `country_name` varchar(100) NOT NULL, "; 
		$sql2 .= " `currency` varchar(50) NOT NULL,";
		$sql2 .= " `status` varchar(10) NOT NULL,"; 
		$sql2 .= "  `created` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"; 
		$sql2 .= ") ENGINE=InnoDB DEFAULT CHARSET=latin1;";
		$sql2 .= "INSERT INTO " .$wpdb->prefix."cz_loan_management_currencies (`country_name`, `currency`, `status`) VALUES
		            ('United States America', 'USD', 'Y'),('Euro', 'EUR', 'Y'),('United Kingdom Pounds', 'GBP', 'Y'),
		            ('Algeria Dinars', 'DZD', 'Y'), ('Argentina Pesos', 'ARP', 'Y'),('Australia Dollars', 'AUD', 'Y'),
		            ('Austria Schillings', 'ATS', 'Y'),('Bahamas Dollars', 'BSD', 'Y'),('Barbados Dollars', 'BBD', 'Y'),
		            ('Belgium Francs', 'BEF', 'Y'),('Bermuda Dollars', 'BMD', 'Y'),('Brazil Real', 'BRR', 'Y'),
		            ('Bulgaria Lev', 'BGL', 'Y'),('Canada Dollars', 'CAD', 'Y'),('Chile Pesos', 'CLP', 'Y'),
		            ('China Yuan Renmimbi', 'CNY', 'Y'),('Cyprus Pounds', 'CYP', 'Y'),('Czech Republic Koruna', 'CSK', 'Y'),
		            ('Denmark Kroner', 'DKK', 'Y'),('Dutch Guilders', 'NLG', 'Y'),('Eastern Caribbean Dollars', 'XCD', 'Y'),
		            ('Egypt Pounds', 'EGP', 'Y'), ('Fiji Dollars', 'FJD', 'Y'),('Finland Markka', 'FIM', 'Y'),
		            ('France Francs', 'FRF', 'Y'),('Germany Deutsche Marks', 'DEM', 'Y'),('Gold Ounces', 'XAU', 'Y'),
		            ('Greece Drachmas', 'GRD', 'Y'),('Hong Kong Dollars', 'HKD', 'Y'),('Hungary Forint', 'HUF', 'Y'),
		            ('Iceland Krona', 'ISK', 'Y'),('India Rupees', 'INR', 'Y'),('Indonesia Rupiah', 'IDR', 'Y'),
		            ('Ireland Punt', 'IEP', 'Y'),('Israel New Shekels', 'ILS', 'Y'),('Italy Lira', 'ITL', 'Y'),
		            ('Jamaica Dollars', 'JMD', 'Y'),('Japan Yen', 'JPY', 'Y'),('Jordan Dinar', 'JOD', 'Y'),
		            ('Korea (South) Won', 'KRW', 'Y'),('Lebanon Pounds', 'LBP', 'Y'),('Luxembourg Francs', 'LUF', 'Y'),
		            ('Malaysia Ringgit', 'MYR', 'Y'), ('Mexico Pesos', 'MXP', 'Y'), ('Netherlands Guilders', 'NLG', 'Y'),
		            ('New Zealand Dollars', 'NZD', 'Y'),('Norway Kroner', 'NOK', 'Y'),('Pakistan Rupees', 'PKR', 'Y'),
		            ('Palladium Ounces', 'XPD', 'Y'),('Philippines Pesos', 'PHP','Y'),('Platinum Ounces', 'XPT','Y'),
		            ('Poland Zloty', 'PLZ','Y'),('Portugal Escudo', 'PTE','Y'),('Romania Leu','ROL','Y'),
		            ('Russia Rubles', 'RUR','Y'),('Saudi Arabia Riyal', 'SAR','Y'),('Silver Ounces', 'XAG','Y'),
		            ('Singapore Dollars', 'SGD','Y'),('Slovakia Koruna', 'SKK','Y'),('South Africa Rand', 'ZAR','Y'),
		            ('South Korea Won', 'KRW','Y'), ('Spain Pesetas', 'ESP','Y'),('Special Drawing Right (IMF)', 'XDR','Y'),
		            ('Sweden Krona', 'SEK','Y'),('Switzerland Francs', 'CHF','Y'),('Taiwan Dollars', 'TWD','Y'),
		            ('Thailand Baht', 'THB','Y'),('Trinidad and Tobago Dollars', 'TTD', 'Y'),('Venezuela Bolivar', 'VEB', 'Y'),
		            ('Zambia Kwacha', 'ZMK', 'Y'),('Sudan Dinar', 'SDD','Y')";
		require_once( ABSPATH . '/wp-admin/includes/upgrade.php' );
		dbDelta($sql2);
	    }
	    Cz_Loan_Management_Activator::Cz_loan_management_create_pages_for_frontend();
	}

	/** Start Function For Creating Frontend Pages**/
	public static function  Cz_loan_management_create_pages_for_frontend()
	{
	    $pages = apply_filters(
	        'czlm_create_pages',
	        array(
	            /** Array For Creating Register Page **/
	            'register-customer'=> array(
	                'name'=> _x( 'cz-register', 'Page slug', 'cz-loan-management' ),
	                'title'=> _x( 'Register', 'Page title', 'cz-loan-management' ),
	                'content' => '<!-- wp:shortcode -->[' . apply_filters( 'cz_loan_management_register_shortcode_tag', 'cz_loan_management_register' ) . ']<!-- /wp:shortcode -->',
	            ),
	             /** Array For Creating Login Page **/
	            'login-customer'=> array(
	                'name'=> _x( 'cz-login', 'Page slug', 'cz-loan-management' ),
	                'title'=> _x( 'Login', 'Page title', 'cz-loan-management' ),
	                'content' => '<!-- wp:shortcode -->[' . apply_filters( 'cz_loan_management_login_shortcode_tag', 'cz_loan_management_login' ) . ']<!-- /wp:shortcode -->',
	            ),
	             /** Array For Creating Profile Page **/
	            'profile-customer'=> array(
	                'name'=> _x( 'cz-profile', 'Page slug', 'cz-loan-management' ),
	                'title'=> _x( 'Profile', 'Page title', 'cz-loan-management' ),
	                'content' => '<!-- wp:shortcode -->[' . apply_filters( 'cz_loan_management_profile_shortcode_tag', 'cz_loan_management_profile' ) . ']<!-- /wp:shortcode -->',
	            ),
	             /** Array For Creating Profile Page **/
	            'loan-customer'=> array(
	                'name'=> _x( 'cz-new-loan', 'Page slug', 'cz-loan-management' ),
	                'title'=> _x( 'Loan', 'Page title', 'cz-loan-management' ),
	                'content' => '<!-- wp:shortcode -->[' . apply_filters( 'cz_loan_management_new_loan_shortcode_tag', 'cz_loan_management_new_loan' ) . ']<!-- /wp:shortcode -->',
	            ),
	        )
	    );
	    /** Call CZLM_create_pages Function In Loop For Creating Pages **/
	    foreach ( $pages as $key => $page ) {
	        Cz_Loan_Management_Activator::Cz_loan_management_create_pages( sanitize_text_field( $page['name'] ), 'cz-loan-management-' . $key , $page['title'], $page['content'], ! empty( $page['parent'] ) ? get_page_ID( $page['parent'] ) : '' );
	    }
	    /** Loop Close **/
	}
	/** Close Function For Creating Frontend Pages**/

	/** Start Create Pages Function **/
	public static function Cz_loan_management_create_pages( $slug, $option = '', $page_title = '', $page_content = '', $post_parent = 0 )
	{
		global $wpdb;
		$page    = 'page';
		$trash   = 'trash';
		$closed  = 'closed';
		$publish = 'publish';
		$pending = 'pending';
		$future  = 'future';
		$auto_draft = 'auto-draft';
		$option_value = get_option( $option );

		if( $option_value > 0 ) {
				$page_object = get_post( $option_value );

				if( $page_object && 'page' === $page_object->post_type && ! in_array( $page_object->post_status, array( 'pending', 'trash', 'future', 'auto-draft' ), true ) ) {
					// Valid page is already in place.
					return $page_object->ID;
				}
			}

			if( strlen( $page_content ) > 0 ) {
				// Search for an existing page with the specified page content (typically a shortcode).
				$shortcode = str_replace( array( '<!-- czlm_shortcodes -->', '<!-- /czlm_shortcodes -->' ), '', $page_content );
				$valid_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type= $page AND post_status NOT IN ( $pending , $trash, $future, 'auto-draft' ) AND post_content LIKE %s LIMIT 1;", "%{$shortcode}%" ) );
			}else{
				// Search for an existing page with the specified page slug.
				$valid_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type=$page AND post_status NOT IN ( $pending, $trash, $future, $auto_draft )AND post_name = %s LIMIT 1;", $slug ) );
			}

			$valid_page_found = apply_filters( 'czlm_create_page_id', $valid_page_found, $slug, $page_content );

			if( $valid_page_found ) {
				if( $option ) {
					update_option( $option, $valid_page_found );
				}
				return $valid_page_found;
			}

			// Search for a matching valid trashed page.
			if( strlen( $page_content ) > 0 ) {
				// Search for an existing page with the specified page content (typically a shortcode).
				$trashed_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type=$page AND post_status = $trash AND post_content LIKE %s LIMIT 1;", "%{$page_content}%" ) );
			}else{
				// Search for an existing page with the specified page slug.
				$trashed_page_found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type=$page AND post_status = $trash AND post_name = %s LIMIT 1;", $slug ) );
			}

			if( $trashed_page_found ) {
				$page_id = $trashed_page_found;
				$page_data = array(
					'ID'=> $page_id,
					'post_status' => 'publish',
				);
				wp_update_post( $page_data );
			}else{
				$page_data = array(
					'post_status'=> $publish,
					'post_type'=> $page,
					'post_author'=> 1,
					'post_name'=> $slug,
					'post_title' => $page_title,
					'post_content' => $page_content,
					'post_parent'=> $post_parent,
					'comment_status' => $closed,
				);
				$page_id = wp_insert_post( $page_data );
			}

			if( $option ) {
				$f = update_option( $option, $page_id );
			}
		 /** Return Page Id After Create Page **/
		 return $page_id;
	}
	/** Close Create Pages Function **/
}

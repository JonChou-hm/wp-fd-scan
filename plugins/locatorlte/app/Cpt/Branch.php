<?php 

require_once( $pluginUrl . $vendorPath . '/Layer/easycpt.php' );

use Particles\Layer\EasyCPT;

class Branch extends EasyCPT{
	protected $plural = 'Branches';

	function __construct(){
		parent::__construct();

		add_action( 'wp_enqueue_scripts', array( $this,  'enqueStyles' ) );
		add_action( 'wp_enqueue_scripts', array( $this,  'enqueScripts' ) );		

		$this->shortcode();

		add_action( 'wp_ajax_filter_location' , array( $this, 'filter_location' ) );
		add_action( 'wp_ajax_nopriv_filter_location' , array( $this, 'filter_location' ) );

	}

	function shortcode(){
		add_shortcode('locatorlte', function($args){
		global $wpdb;

			$cities = get_terms( array(
			    'taxonomy' => 'locatorcity',
			    'hide_empty' => false,
			));
	    
			ob_start();
		    include( dirname( __DIR__ ) . '/Views/shortcode/locator.view.php');
		    $view = ob_get_contents();
		    ob_clean();
		    

		    return $view;


		});
	}

	function enqueStyles(){
			wp_enqueue_style( 'jquery-ui-autocomp-locator-css', '//code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css');
		    wp_enqueue_style( 'locatorlte-styles', 
		    	plugins_url( 'assets/',  dirname( dirname( __FILE__ ) )  ) . '/css/locatorstyles.css', array()  );
	}	

	function enqueScripts(){
			
		wp_enqueue_script( 'jquery-ui-autocomplete' );
		    wp_enqueue_script( 'locatorlte-handlebars', 
		    	plugins_url( 'assets/',  dirname( dirname( __FILE__ ) )  ) . '/js/handlebars.js', array( 'jquery' )  );
	}

	function filter_location(){




		if( $_POST['ltepost'] ){

			$nonce = sanitize_text_field( sanitize_key( $_POST['nonce'] ) );	

			if( wp_verify_nonce(  $nonce , 'locatorlte-search' ) ){

				$tax_query = array('relation' => 'AND');
		
				if( isset( $_POST['city'] ) && $_POST['city'] != 0 ):
					$tax_query[] =  array(
				            'taxonomy' => 'locatorcity',
				            'field'    => 'term_id',
				            'terms'    => $_POST['city']
				        );
				endif;	

				$args = array(
				    'post_type' => 'branch',
				    's' => sanitize_title_for_query( $_POST['query'] ),
				    'tax_query' => $tax_query,
				);

				$query = new \WP_Query( $args );

				$data = array();
				$index = 0;

				if( $query->have_posts() ):
					while( $query->have_posts() ):
						$query->the_post();
						$temp = array();

						$metas = get_post_meta( get_the_ID() );

						$temp['index'] = $index;
						$temp['value'] = get_the_title();
						$temp['title'] = get_the_title();
						$temp['desc'] = get_the_content();
						$temp['contact'] = $metas['contact'];
						


						$temp['meta'] = array(

							'lat' => $metas['lat'],
							'long' => $metas['long'],
							'addFields' => json_decode( $metas['addFields'][0] ),
							'pointer' => ( isset( $metas['custom_pointer'] ) ) ?  $metas['custom_pointer'] : $metas['pointer'],
							'code' => $metas['code'],
							'short_address' => $metas['short_address'],
							'short_desc' => $metas['short_desc']

						);

						$data[] = $temp; 
						$index++;

					endwhile;	
				endif;	




				echo json_encode( $data );

				die();
				wp_die();
			}

		}
	}

}


<?php

if(!class_exists('DPC_Admin_Metaboxes')){
	class DPC_Admin_Metaboxes extends DPC_Admin_Settings {
	
	
		protected $title = '';
	
		protected $slug = '';
	
		protected $post_types = array();
	
		protected $post_id = 0;
	
		protected $context = '';
	
		protected $priority = '';
	  
	
	  	public function __construct( $title = '', $slug = '', $post_types = array( 'post' ), $context = 'advanced', $priority = 'default' ) {
				
			if( $slug == '' || $context == '' || $priority == '' )  {
				return null;
			}
		
			if( $title == '' ) {
				$this->title = ucfirst( $slug );
			}
		
			if( empty( $post_types ) ) {
				return null;
			}
		
			$this->title = $title; 
			$this->slug = $slug;
			$this->post_types = $post_types;
			$this->settings_id = $this->slug; 
			$this->context = $context;
			$this->priority = $priority;
		
			add_action( 'add_meta_boxes', array( $this, 'register' ) );
			add_action( 'save_post', array( $this, 'save_meta_settings' ) );
		}
		
		public function register( $post_type ) {
			if ( in_array( $post_type, $this->post_types ) ) {
				add_meta_box( $this->slug, $this->title, array( $this, 'render' ), $post_type, $this->context, $this->priority );
			}
		}
		
		public function render( $post ) {
			$this->post_id = $post->ID;
			$this->init_settings(); 
		
			wp_nonce_field( 'metabox_' . $this->slug, 'metabox_' . $this->slug . '_nonce' );
			echo '<table class="form-table">';
			  $this->render_fields( 'general' ); 
			echo '</table>';
		}
		
		 /**
		 * Get the settings from the database
		 * @return void 
		 */
		public function init_settings() {
			
			$post_id = $this->post_id;
			if ('' !== get_post_meta( $post_id, $this->settings_id, true ) ) {
				$this->settings = (array) get_post_meta( $post_id, $this->settings_id, true );
			}
			//$this->settings = (array) get_post_meta( $post_id, $this->settings_id, true );
		 
			foreach ( $this->fields as $tab_key => $tab ) {
				
				foreach ( $tab as $name => $field ) {
					
					if( isset( $this->settings[ $name ] ) ) {
						$this->fields[ $tab_key ][ $name ]['default'] = $this->settings[ $name ];
					}	
				
				}
			}
		}
		
		public function save_meta_settings( $post_id ) {
			
			
			// Check if our nonce is set.
			if ( ! isset( $_POST['metabox_' . $this->slug . '_nonce'] ) ) {
				return $post_id;
			}
			
			$nonce = $_POST['metabox_' . $this->slug . '_nonce'];
			
			// Verify that the nonce is valid.
			if ( ! wp_verify_nonce( $nonce, 'metabox_' . $this->slug ) ) {
				return $post_id;
			}
			
			/*
			* If this is an autosave, our form has not been submitted,
			* so we don't want to do anything.
			*/
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return $post_id;
			}
			
			// Check the user's permissions.
			if ( 'page' == $_POST['post_type'] ) {
				if ( ! current_user_can( 'edit_page', $post_id ) ) {
				  return $post_id;
				}
			} else {
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
				  return $post_id;
				}
			}
		    
			$this->post_id = $post_id;
			$this->save_settings();
			
			//die();
		}
	
		/**
		 * Save settings from POST
		 * @return [type] [description]
		 */
		public function save_settings(){
					
		 	$this->posted_data = $_POST;
		 	if( empty( $this->settings ) ) {
		 		$this->init_settings();
		 	}
			
		 	foreach ($this->fields as $tab => $tab_data ) {
		 		foreach ($tab_data as $name => $field) {
		 			$this->settings[ $name ] = $this->{ 'validate_' . $field['type'] }( $name );	 					
		 		}
		 	}
			
			if ( get_post_meta( $this->post_id, $this->settings_id, false ) ) {
				update_post_meta( $this->post_id, $this->settings_id, $this->settings );
			} else {
				add_post_meta( $this->post_id, $this->settings_id, $this->settings );
			}
	
			
		}
		
	}	
}
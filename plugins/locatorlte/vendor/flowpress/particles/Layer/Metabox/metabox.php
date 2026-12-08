<?php 

namespace Particles\Layer\Metabox;

require_once( $pluginUrl . $vendorPath . '/Layer/Metabox/MetaInterface.php' );

require_once( $pluginUrl . $vendorPath . '/Layer/Form/Form.php' );

require_once( $pluginUrl . $vendorPath . '/Layer/Form/Input.php' );

require_once( $pluginUrl . $vendorPath . '/Layer/Utilities/Utility.php' );


use  Particles\Layer\Metabox\MetaInterface;
use  Particles\Layer\Form\Form;
use  Particles\Layer\Form\Input;
use Particles\Layer\Utilities\Utility;

if( !class_exists( 'Particles\Layer\Metabox\Metabox' ) ):
class Metabox implements MetaInterface{

	protected $post_type = 'post';

	protected $title = 'MetaBox';

	protected $priority = 'high';

	protected $context = 'normal';

	protected $fields = 'meta_box_id';

	protected $nonce = 'nonce';  // Nonce field name

	protected $action = 'action';

	protected $args = [];

	protected $view = null;

	protected $ext = 'php';

	protected $contentDirectory = null;

	protected $pluginDirectory = null;


	function __construct( $args=array(), $file ){
		$this->args = $args;

		if( !is_array( $this->fields ) ):
			$this->nonce = $this->fields . $this->nonce;
			$this->action = $this->fields . $this->action;
		else:
			$this->nonce = $this->fields[0] . $this->nonce;
			$this->action = $this->fields[0] . $this->action;
		endif;
        
		$this->contentDirectory = Utility::contentDirectory( $file );
		$this->pluginDirectory = Utility::pluginDirectory( $file );

		add_action( 'add_meta_boxes',  array( $this , 'register')  );
		add_action( 'save_post',  array( $this , 'save')  );
		add_action('post_edit_form_tag', array( $this ,'add_post_enctype' ) );
	}



	function getPost_type(){
		return $this->post_type;
	}

	function getTitle(){
		return $this->title;
	}

	function getPriority(){
		return $this->priority;
	}

	function getContext(){
		return $this->context;
	}

	function getFields(){
		return $this->fields;
	}

	function getView(){
		return $this->view;
	}

	function getExt(){
		return $this->rxt;
	}

	function setPost_type( $post_type ){
		$this->post_type = $post_type;
		return $this;
	}

	function setTitle( $title ){
		$this->title = $title;
		return $this;
	}

	function setPriority( $priority ){
		$this->priority = $priority;
		return $this;
	}

	function setContext( $context ){
		$this->context = $context;
		return $this;
	}

	function setFields( $fields ){
		$this->fields = $fields;
		return $this;
	}

	function setView( $view ){
		$this->view = $view;
		return $this;
	}

	function setExt( $rxt ){
		$this->rxt = $rxt;
		return $this;
	}


	function add_post_enctype() {
	    echo ' enctype="multipart/form-data"';
	}

	function display( $post ){

		( isset( $this->args ) ) ? extract( $this->args ) : '';
		( isset( $this->hasAttachment ) && $this->hasAttachment ) ? Form::makeMultipart() : '';

		if( !is_array( $this->fields ) ):
			${$this->fields} = get_post_meta( $post->ID, $this->fields, true );
		else:
			foreach ($this->fields as $value) {
				${$value} = get_post_meta( $post->ID,  $value, true );
				${$value} = ${$value} . '';
				if( Input::isJSON( ${$value} ) ){
					${$value} = Input::decodeJSON( ${$value} ); 
				}
				
			}
		endif;

		wp_nonce_field( $this->action , $this->nonce );


		$viewPath = ABSPATH . $this->contentDirectory . '/plugins/'. $this->pluginDirectory .'/app/Views/'. $this->view .'.' . $this->ext;	
        
			ob_start();
			include( $viewPath );
			$view = ob_get_contents();
			ob_end_clean();

			echo $view;
	}

	function save( $post_id ){
        $nonce_value   = isset( $_POST[ $this->nonce ] ) ? $_POST[ $this->nonce ] : '';



        // Check if nonce is set.
        if ( ! isset( $nonce_value ) ) {
            return;
        }
 
        // Check if nonce is valid.
        if ( ! wp_verify_nonce( $nonce_value, $this->action ) ) {
            return;
        }
 
        // Check if user has permissions to save data.
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
 	
        // Check if not an autosave.
        if ( wp_is_post_autosave( $post_id ) ) {
            return;
        }

        // Check if not a revision.
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }

        if( !is_array( $this->fields ) ):

	        $meta = sanitize_text_field( $_POST[ $this->fields ] );
	    	update_post_meta( $post_id, $this->fields , $meta );

	    else:
	    	foreach ($this->fields as $field):

	    		if( isset( $_POST[ $field ] ) ):

	    			if( is_array( $_POST[ $field ] ) ):
	    				$meta = json_encode( $_POST[ $field ] );
	    			else:

	    				$meta = sanitize_text_field( $_POST[ $field ] );
	    	
	    			endif;	
	    			
	        	elseif( isset( $_FILES[ $field ] ) && !is_null( $_FILES[ $field ] ) && !empty( $_FILES[ $field ] && $_FILES[ $field ]["name"] != '' ) ):

	        		if( $_FILES[ $field ]['size'] ):
		        		$meta = Form::upload( $_FILES , $field )["url"];
		        	endif;

		        else:

		        	$meta = null;	

        		endif;

        		if( isset( $meta ) && !is_null( $meta ) && !empty( $meta ) )
	        		update_post_meta( $post_id, $field , $meta );

	    	endforeach;
	    endif;

	}

	function register(){
		if( !is_array( $this->fields ) )
			$name = $this->fields;
		else
			$name = $this->fields[0];

		add_meta_box( $name , __( $this->title , 'textdomain' ), array( $this, 'display'), $this->post_type, $this->context, $this->priority );	

	}

}
endif;
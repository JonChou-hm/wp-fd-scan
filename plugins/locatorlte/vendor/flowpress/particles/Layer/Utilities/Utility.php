<?php 
namespace Particles\Layer\Utilities;

require_once('Pattern.php');

use Particles\Layer\Utilities\Pattern;

if( !class_exists('Particles\Layer\Utilities\Utility') ):
class Utility{


	static function contentDirectory( $file = null ){
		if( is_null( $file ) ):
			$partials = explode('/', content_url());
			return $partials[ sizeof( $partials ) - 1 ];
		else:
			$partials = explode('\\', ABSPATH);
			return self::contentFolder( $partials[ sizeof( $partials ) - 1 ], $file );
		endif;	
	}

	static function contentFolder( $siteFolder, $file ){
	    $contentPartials = explode('/', content_url());
		return $contentPartials[ ( sizeof( $contentPartials ) - 1 ) ];
	}

	static function pluginDirectory( $file = null ){
        $matches = explode( Utility::contentDirectory(), $file )[1];

        $matches = str_replace( '\\', '/', $matches );

        $matches = explode( '/' , $matches );

		return $matches[2];
	}

	public static function sanitize($data){
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }

    public static function addSettingsPage( $action, $pageTitle, $menuTitle, $access, $unique, $callback){
        add_action( $action, function() use( $pageTitle, $menuTitle, $access, $unique, $callback ){
            add_options_page( $pageTitle, $menuTitle, $access, $unique, $callback);
        });

    }


    public static function insertPost($type, $your_title, $your_content){
        $post_id = wp_insert_post(array (
            'post_type' => $type,
            'post_title' => $your_title,
            'post_content' => $your_content,
            'post_status' => 'publish',
            'comment_status' => 'closed',   // if you prefer
            'ping_status' => 'closed',      // if you prefer
        ));
        return $post_id;
    }

    public static function addPostMeta($post_id, $key, $value){
        add_post_meta($post_id, $key, $value);
    }

}
endif;


 ?>
<?php

/**
 * Created by PhpStorm.
 * User: TALHA
 * Date: 8/26/2017
 * Time: 10:29 AM
 */
namespace Particles\Layer;
class TSLHelper
{
    function __construct(){
    }

    public static function addSettingsPage($action, $pageTitle, $menuTitle, $access, $unique, $callback){
        add_action($action, function() use($pageTitle, $menuTitle, $access, $unique, $callback){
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

    public static function addPostMetaArray($post_id, $key, $value){
        serialize( $value );
        add_post_meta($post_id, $key, $value);
    }

    public static function sanitizeField($data){
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }

}
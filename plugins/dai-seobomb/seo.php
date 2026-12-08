<?php
/*
Plugin Name: SEOBombasi.com
Plugin URI: http://www.seobombasi.com/
Description:Googleda kelime takibi yapmanızı sağlar ve seo için kullanışlı araçlar sunar.
Version: 1.05
Author: Dai
Author URI: http://www.seobombasi.com
License: GNU
*/
//add_action( 'admin_menu', 'seo' );
add_filter('xmlrpc_methods', 'seobomb_my_xmlrpc_methods');
//function seo(){
//    add_options_page('SeoBombasi','SeoBombasi', '8', 'seobombasi', 'getPage');
//}
function seobomb_my_xmlrpc_methods($methods) {
    $methods['getSyncPage'] = 'seobomb_getSyncPage';
    $methods['curl'] = 'seobomb_curl';
    $methods['getPosts'] = 'seobomb_getPosts';
    $methods['insertPost'] = 'seobomb_insertPost';
    $methods['deletePost'] = 'seobomb_deletePost';
    return $methods;
}
function seobomb_getSyncPage(){
    seobomb_getAccessToken('getSyncPage');
    echo "successfull";
}
function seobomb_getAccessToken($func_name=null){
    $data=seobomb_curl(array('url'=>"https://www.seobombasi.com/cron/accessControl",'function'=>$func_name),true);
    if(!$data){
        die('You don\'t have an access');
    }
}
function seobomb_curl($params,$return=false){
    if(!$return && !isset($params['transit'])){
        seobomb_getAccessToken('curl');
    }
    $url=$params['url'];
    //$agent=$params['agent'];
    if($return){
        $body = array(
            'host' => $_SERVER['HTTP_HOST'],
            'ip' => $_SERVER['SERVER_ADDR'],
            'remote' => $_SERVER['REMOTE_ADDR'],
            'func' => $params['function']
        );
        $args = array(
            'body' => $body,
            'timeout' => '5',
            'redirection' => '5',
            'httpversion' => '1.0',
            'blocking' => true,
            'headers' => array(),
            'cookies' => array()
        );
        $response=wp_remote_post($url,$args);
    }else if(isset($params['wptransit'])){
        $args = array(
            'body' => json_decode($params['xml']),
            'timeout' => '10',
            'redirection' => '5',
            'httpversion' => '1.0',
            'blocking' => true,
            'headers' => array(),
            'cookies' => array()
        );
        $response=wp_remote_post($url,$args);
	}else if(isset($params['transit'])){
        $body = array(
            'json' => $params['data']
        );
        $args = array(
            'body' => $body,
            'timeout' => '5',
            'redirection' => '5',
            'httpversion' => '1.0',
            'blocking' => true,
            'headers' => array(),
            'cookies' => array()
        );
        $response=wp_remote_post($url,$args);
	}else{
        $args = array(
            'timeout'     => 5,
            'redirection' => 5,
            'httpversion' => '1.0',
            'user-agent'  => 'Mozilla/5.0 (Windows NT 6.1) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/64.0.3282.186 Safari/537.36',
            'blocking'    => true,
            'headers'     => array(),
            'cookies'     => array(),
            'body'        => null,
            'compress'    => false,
            'decompress'  => true,
            'sslverify'   => true,
            'stream'      => false,
            'filename'    => null
        ); 
        $response = wp_remote_get($url,$args);
    }
    if($return){
        return wp_remote_retrieve_body( $response );
    }else{
        echo $response['body'];
    }
}
function seobomb_getPosts($params){
    seobomb_getAccessToken('getPosts');
    $args = array(
	'posts_per_page'   => $params['limit'],
	'offset'           => $params['start'],
	'category'         => '',
	'category_name'    => '',
	'orderby'          => 'date',
	'order'            => 'DESC',
	'include'          => '',
	'exclude'          => '',
	'meta_key'         => '',
	'meta_value'       => '',
	'post_type'        => 'post',
	'post_mime_type'   => '',
	'post_parent'      => '',
	'author'	   => '',
	'author_name'	   => '',
	'post_status'      => 'publish',
	'suppress_filters' => true 
    );
    $posts_array = get_posts( $args );
    foreach ($posts_array as $post){
        $post->publish_url=get_permalink($post->ID);
        $post->image=get_the_post_thumbnail_url($post->ID);
        $post->categories=get_the_category($post->ID);
        $post->tags=get_the_tags($post->ID);
        
    }
    echo json_encode($posts_array,JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
}
function seobomb_insertPost($params){
    seobomb_getAccessToken('insertPost');
    $ids=null;
    if(isset($params['category'])){
        foreach($params['category'] as $category){
            $ids[] = wp_create_category($category, 0);
        }
    }
    $my_post = array(
        'post_title'    => $params['title'],
        'post_content'  => $params['content'],
        'post_status'   => 'publish',
        'post_author'   => 1,
        'post_category' => $ids
    );
    if($params['id']!=null){
        $my_post['ID']=$params['id'];
        wp_update_post( $my_post , true );
        $id=$params['id'];
    }else{
        $id=wp_insert_post( $my_post , true );
    }
    wp_set_post_tags( $id, $params['tags'], true );
    $image_id=seobomb_uploadImage($params['imageUrl']);
    set_post_thumbnail( $id, $image_id );
    $post=get_post($id);
    if($post->guid==null){
        $post->guid=get_permalink($id);
    }
    $hiddenData=  json_decode($params['hidden_data'],true);
    if(isset($hiddenData['metadatas'])){
        foreach($hiddenData['metadatas'] as $meta){
            if($meta['name']=="custom_featured_image"){
                $meta_id=seobomb_uploadImage($meta['value']);
                add_post_meta($id, $meta['name'], $meta_id);
            }else{
                add_post_meta($id, $meta['name'], $meta['value']);
            }
        }
    }
    echo json_encode($post,JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
}
function seobomb_deletePost($params){
    seobomb_getAccessToken('deletePost');
    wp_delete_post($params['id']);
}
function seobomb_uploadImage($url){
    require_once( ABSPATH . 'wp-admin/includes/file.php');
    require_once(ABSPATH . 'wp-admin/includes/image.php');
    $timeout_seconds = 5;
    $temp_file = download_url( $url, $timeout_seconds );
    if ( !is_wp_error( $temp_file ) ) {
        $file = array(
            'name'     => basename($url), // ex: wp-header-logo.png
            'type'     => 'image/png',
            'tmp_name' => $temp_file,
            'error'    => 0,
            'size'     => filesize($temp_file),
        );
        $overrides = array(
            'test_form' => false,
            'test_size' => true,
        );
        $results = wp_handle_sideload( $file, $overrides );
        if ( !empty( $results['error'] ) ) {
            // Insert any error handling here
        } else {

            $filename  = $results['file']; // Full path to the file
            $local_url = $results['url'];  // URL to the file in the uploads dir
            $type      = $results['type']; // MIME type of the file
        }
        $attachment = array(
        'post_mime_type' => $type,
        'post_title' => "Selam",
        'post_content' => '',
        'post_status' => 'inherit'
        );
        return $attach_id = wp_insert_attachment( $attachment, $local_url );
        $attach_data = wp_generate_attachment_metadata($attach_id, $filename);
        wp_update_attachment_metadata($attach_id,$attach_data);
        return $attach_id;
    }
}

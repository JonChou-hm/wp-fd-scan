<?php

$youtube_link = esc_url_raw($_POST['youtube']);
parse_str( parse_url( $youtube_link, PHP_URL_QUERY ), $video_id );
$video_id= $video_id['v'];
$tags = get_meta_tags($youtube_link);
$title=$tags['title'];
$img= "http://img.youtube.com/vi/".$video_id."/sddefault.jpg";

global $wpdb;
$table = $wpdb->prefix . "fvadd_videos";
$data = array( 
    'img'    => esc_attr(esc_url_raw($img)),
    'title' => esc_attr($title),
    'author'       => get_current_user(), 
    'createdate'     => current_time( 'mysql' ),
    'type'      => '0',
    'type2'      => '0',
    'type3'      => '1',
    'url'      => esc_attr(esc_url_raw($youtube_link)),
    'source'      => 'youtube',
    'video_id'      => esc_attr($video_id)
);
$wpdb->insert($table,$data);
$succesMesaj = 'Your video was uploaded successfully, <a href="admin.php?page=fvadd"> show videos</a>';
require_once plugin_dir_path( dirname(__FILE__)) . 'partials/add-new-floating-video.php';
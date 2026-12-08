<?php

$videoid = sanitize_key($_POST['vimeo']);

$hash =  maybe_unserialize(wp_remote_fopen("http://vimeo.com/api/v2/video/$videoid.json"));
$hash = json_decode($hash);

$title = $hash[0]->title;  
$img = $hash[0]->thumbnail_medium;
$url = $hash[0]->url;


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
    'url'      => esc_attr(esc_url_raw($url)),
    'source'      => 'vimeo',
    'video_id'      => esc_attr($videoid)
);
$wpdb->insert($table,$data);
$succesMesaj = 'Your video was uploaded successfully, <a href="admin.php?page=fvadd"> show videos </a>';
require_once plugin_dir_path( dirname(__FILE__)) . 'partials/add-new-floating-video.php';
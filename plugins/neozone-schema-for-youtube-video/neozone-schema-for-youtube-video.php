<?php
/**
 * Plugin Name: Neozone – Schema for YouTube Video
 * Description: Automatically generates a VideoObject schema as soon as a YouTube link is detected in an article.
 * Version: 1.0.1
 * Author: Alexandre Bonazzi
 * Author URI: https://www.neozone.org
 * Text Domain: neozone-schema-for-youtube-video
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Tested up to: 6.5
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'wp_head', 'neozone_schema_for_youtube_video' );

function neozone_schema_for_youtube_video() {

    if ( ! is_single() ) {
        return;
    }

    global $post;

    if ( ! $post ) {
        return;
    }

    $content = $post->post_content;

    preg_match(
        '#(https?://)?(www\.)?(youtube\.com/(watch\?v=|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})#',
        $content,
        $matches
    );

    if ( empty( $matches[5] ) ) {
        return;
    }

    $video_id = sanitize_text_field( $matches[5] );

    $video_url  = 'https://www.youtube.com/watch?v=' . $video_id;
    $embed_url  = 'https://www.youtube.com/embed/' . $video_id;
    $thumbnail  = 'https://img.youtube.com/vi/' . $video_id . '/hqdefault.jpg';

    $schema = [
        "@context" => "https://schema.org",
        "@type" => "VideoObject",
        "name" => get_the_title( $post ),
        "description" => wp_strip_all_tags( get_the_excerpt( $post ) ),
        "thumbnailUrl" => [ $thumbnail ],
        "uploadDate" => get_the_date( 'c', $post ),
        "contentUrl" => $video_url,
        "embedUrl" => $embed_url,
        "publisher" => [
            "@type" => "Organization",
            "name" => get_bloginfo( 'name' ),
            "logo" => [
                "@type" => "ImageObject",
                "url" => get_site_icon_url()
            ]
        ]
    ];

    echo "\n<script type='application/ld+json'>\n"
        . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT )
        . "\n</script>\n";
}
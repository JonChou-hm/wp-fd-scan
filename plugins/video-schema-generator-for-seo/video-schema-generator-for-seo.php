<?php
/**
 * Plugin Name: Video Schema Generator for SEO
 * Plugin URI: https://coderitsolution.com
 * Description: Automatically generates schema.org structured data (JSON-LD) for embedded YouTube videos to boost SEO and enhance rich search results.
 * Version: 1.5.2
 * Author: Coder IT Solution
 * Author URI: https://ashik.me
 * License: GPL2+
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Text Domain: video-schema-generator-for-seo
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class CITS_VSG_Schema {

    private $options;

    public function __construct() {
        $this->options = get_option( 'cits_vsg_options', [] );

        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_filter( 'the_content', [ $this, 'add_schema_to_content' ] );
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), [ $this, 'settings_link' ] );
    }

    public function set_default_options() {
        $default = [
            'api_key' => '',
            'name' => 1,
            'description' => 1,
            'thumbnailUrl' => 1,
            'duration' => 1,
            'uploadDate' => 1,
            'contentUrl' => 1,
            'embedUrl' => 1,
        ];
        if ( empty( get_option( 'cits_vsg_options' ) ) ) {
            update_option( 'cits_vsg_options', $default );
        }
    }

    public function settings_link( $links ) {
        $link = '<a href="options-general.php?page=cits-vsg-settings">' . __( 'Settings', 'video-schema-generator-for-seo' ) . '</a>';
        array_unshift( $links, $link );
        return $links;
    }

    public function add_admin_menu() {
        add_options_page(
            'Video Schema Settings',
            'Video Schema for SEO',
            'manage_options',
            'cits-vsg-settings',
            [ $this, 'settings_page' ]
        );
    }

    public function register_settings() {
        register_setting( 'cits_vsg_group', 'cits_vsg_options', [ $this, 'sanitize_options' ] );
        add_settings_section( 'main_section', 'Main Settings', null, 'cits-vsg-settings' );

        add_settings_field( 'api_key', 'YouTube API Key', [ $this, 'render_api_key_field' ], 'cits-vsg-settings', 'main_section' );

        foreach ( [ 'name', 'description', 'thumbnailUrl', 'duration', 'uploadDate', 'contentUrl', 'embedUrl' ] as $field ) {
            add_settings_field(
                $field,
                'Include ' . ucfirst( $field ) . ' in Schema',
                [ $this, 'render_checkbox' ],
                'cits-vsg-settings',
                'main_section',
                [ 'field' => $field ]
            );
        }
    }

    public function sanitize_options( $input ) {
        $defaults = [
            'api_key' => '',
            'name' => 0, 'description' => 0, 'thumbnailUrl' => 0,
            'duration' => 0, 'uploadDate' => 0, 'contentUrl' => 0, 'embedUrl' => 0
        ];
        $output = array_merge( $defaults, $input );

        $output['api_key'] = sanitize_text_field( $output['api_key'] );
        foreach ( $defaults as $key => $val ) {
            if ( $key !== 'api_key' ) {
                $output[ $key ] = isset( $input[ $key ] ) ? 1 : 0;
            }
        }
        return $output;
    }

    public function render_api_key_field() {
        $key = isset( $this->options['api_key'] ) ? esc_attr( $this->options['api_key'] ) : '';
        $status = $this->validate_api_key( $key );
        echo '<input type="password" name="cits_vsg_options[api_key]" value="' . esc_attr( $key ) . '" class="regular-text" style="width:300px;">';

        if ( $status === 'connected' ) {
            echo '<span style="color:green; font-weight:bold; margin-left:10px;">Connected</span>';
        } elseif ( $status === 'error' ) {
            echo '<span style="color:red; font-weight:bold; margin-left:10px;">Invalid API Key</span>';
        } else {
            echo '<span style="color:orange; font-weight:bold; margin-left:10px;">Pending</span>';
        }

        echo '<p class="description"><a href="https://developers.google.com/youtube/registering_an_application" target="_blank">How to create a YouTube API Key</a></p>';
    }

    private function validate_api_key( $key ) {
        if ( empty( $key ) ) return 'error';
        $url = "https://www.googleapis.com/youtube/v3/videos?id=Ks-_Mh1QhMc&key={$key}&part=snippet";
        $res = wp_remote_get( $url );
        if ( is_wp_error( $res ) ) return 'error';

        $body = json_decode( wp_remote_retrieve_body( $res ), true );
        return ( isset( $body['items'][0] ) ) ? 'connected' : 'error';
    }

    public function render_checkbox( $args ) {
        $field = $args['field'];
        $val = isset( $this->options[ $field ] ) ? $this->options[ $field ] : 1;
        echo '<input type="checkbox" name="cits_vsg_options[' . esc_attr( $field ) . ']" value="1" ' . checked( $val, 1, false ) . '>';
    }

    public function settings_page() {
        echo '<div class="wrap"><h1>Video Schema for SEO</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields( 'cits_vsg_group' );
        do_settings_sections( 'cits-vsg-settings' );
        submit_button();
        echo '</form></div>';
    }

    private function get_video_data( $id ) {
        $cache = 'cits_vsg_' . $id;
        if ( $data = get_transient( $cache ) ) return $data;

        $key = $this->options['api_key'] ?? '';
        if ( empty( $key ) ) return false;

        $url = "https://www.googleapis.com/youtube/v3/videos?id={$id}&key={$key}&part=snippet,contentDetails";
        $res = wp_remote_get( $url );
        if ( is_wp_error( $res ) ) return false;

        $json = json_decode( wp_remote_retrieve_body( $res ), true );
        if ( empty( $json['items'][0] ) ) return false;

        $item = $json['items'][0];
        $video = [
            'name' => $item['snippet']['title'],
            'description' => $item['snippet']['description'],
            'thumbnailUrl' => $item['snippet']['thumbnails']['high']['url'],
            'duration' => $item['contentDetails']['duration'],
            'uploadDate' => wp_date( 'c', strtotime( $item['snippet']['publishedAt'] ) ),
            'contentUrl' => "https://www.youtube.com/watch?v={$id}",
            'embedUrl' => "https://www.youtube.com/embed/{$id}"
        ];

        set_transient( $cache, $video, DAY_IN_SECONDS );
        return $video;
    }

    public function add_schema_to_content( $content ) {
        $pattern = '/<iframe.*?src="https:\/\/www\.youtube\.com\/embed\/([a-zA-Z0-9_-]+)(\?[^"]*)?".*?<\/iframe>/i';
        preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER );

        $videos = []; $pos = 1;

        foreach ( $matches as $match ) {
            $id = $match[1];
            $data = $this->get_video_data( $id );
            if ( $data ) {
                $item = [ "@type" => "ListItem", "position" => $pos++, "item" => [ "@type" => "VideoObject" ] ];
                foreach ( $data as $k => $v ) {
                    if ( ! empty( $this->options[ $k ] ) ) {
                        $item['item'][ $k ] = $v;
                    }
                }
                $videos[] = $item;
            }
        }

        if ( ! empty( $videos ) ) {
            $schema = [
                "@context" => "https://schema.org",
                "@type" => "ItemList",
                "itemListElement" => $videos,
            ];
            $content .= '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) . '</script>';
        }

        return $content;
    }
}

new CITS_VSG_Schema();

register_activation_hook( __FILE__, function() {
    ( new CITS_VSG_Schema() )->set_default_options();
});

<?php
/**
 * Class for handling a single Course
 */

 if ( ! defined( 'ABSPATH' ) ) { return; }

/**
 * Post Type
 */
abstract class EDDC_Post_Type {

    /**
     * ID of the Course
     *
     * @var integer
     */
    protected $id;

    /**
     * Post Object
     *
     * @var WP_Post
     */
    protected $post;

    /**
     * Constructor
     *
     * @param integer|WP_Post $post
     * @param boolean         $get_post
     */
    public function __construct( $post, $get_post = false ) {

        if ( is_a( $post, 'WP_Post' ) ) {
            $this->post = $post;
            $this->id   = $post->ID;
        } elseif ( is_numeric( $post ) ) {
            $this->id = $post;
            if ( $get_post ) {
                $this->post = get_post( $post );
            }
        }

    }

    /**
     * Get the post object.
     *
     * @return WP_Post
     */
    public function get_post() {
        if ( ! $this->post ) {
            $this->post = get_post( $this->get_id() );
        }

        return $this->post;
    }

    /**
     * Return the ID.
     *
     * @return void
     */
    public function get_id() {
        return $this->id;
    }

    /**
     * Get the Permalink
     *
     * @return void
     */
    public function get_permalink() {
        return get_permalink( $this->get_post() );
    }

    /**
     * Return the slug 
     *
     * @return string
     */
    public function get_slug() {
        $post = $this->get_post();
        if ( ! $post ) { return ''; }
        return $post->post_name;
    }

    /**
     * Get post meta
     *
     * @param string  $meta_key
     * @param boolean $single
     * @return void
     */
    public function get_meta( $meta_key, $single = true ) {
        return get_post_meta( $this->get_id(), $meta_key, $single );
    }

    /**
     * Update post meta
     *
     * @param string $meta_key
     * @param string $value
     * @return void
     */
    public function update_meta( $meta_key, $value ) {
        return update_post_meta( $this->get_id(), $meta_key, $value );
    }

    /**
     * Update post meta
     *
     * @param string $meta_key
     * @param mixed  $value
     * @return void
     */
    public function delete_meta( $meta_key, $value = '' ) {
        return delete_post_meta( $this->get_id(), $meta_key, $value );
    }
 }
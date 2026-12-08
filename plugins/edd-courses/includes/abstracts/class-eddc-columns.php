<?php
/**
 * Abstract Class for managing Post Type Columns
 */

if ( ! defined( 'ABSPATH' ) ) {
    return;
}

abstract class EDDC_Columns {

    /**
     * Post Type for which we are changing the columns
     *
     * @var string
     */
    protected $post_type = '';

    /**
     * Taxonomy for which we are changing the columns
     *
     * @var string
     */
    protected $taxonomy = '';

    /**
     * Columns to be added
     *
     * @var array
     */
    protected $include_columns = array();

    /**
     * Columns to be removed.
     *
     * @var array
     */
    protected $exclude_columns = array();

    /**
     * Column Filters
     *
     * @var array
     */
    protected $column_filters = false;

    /**
     * Constructor
     */
    public function __construct() {
        if ( $this->post_type ) {
            add_filter( 'manage_' . $this->post_type . '_posts_columns', array( $this, 'manage_columns' ) );
            add_filter( 'manage_' . $this->post_type . '_posts_custom_column', array( $this, 'column_content' ), 20, 2 );
        }

        if ( $this->taxonomy ) {
            add_filter( 'manage_edit-' . $this->taxonomy . '_columns', array( $this, 'manage_columns' ) );
            add_filter( 'manage_' . $this->taxonomy . '_custom_column', array( $this, 'column_term_content' ), 20, 3 );
        }

        if ( $this->column_filters ) {
            add_action( 'restrict_manage_posts', array( $this, 'add_column_filters' ) );
            add_action( 'parse_query', array( $this, 'parse_column_filter' ) );
        }
    }

    /**
     * Parse Query
     *
     * @param WP_Query $query
     * @return void
     */
    public function parse_column_filter( $query ) {
        global $pagenow;

        if ( ! is_admin() ) {
            return;
        }

        if ( ! $pagenow || 'edit.php' !== $pagenow ) {
            return;
        }

        if ( ! isset( $_GET['post_type'] ) || $this->post_type !== $_GET['post_type'] ) {
            return;
        }

        if ( $this->post_type !== $query->query['post_type'] ) {
            return;
        }

        $this->parse_filters( $query );
    }

    /**
     * Add Column Filters
     *
     * @param string $post_type
     * @return void
     */
    public function add_column_filters( $post_type ) {
        if ( $this->post_type !== $post_type ) { return; }

        $this->column_filters();
    }

    /**
     * Render the column filters
     *
     * @return void
     */
    public function column_filters() {}
    
    /**
     * Add Filters to the Query
     *
     * @param WP_Query $query
     * @return void
     */
    public function parse_filters( $query ) {}

    /**
     * Manage Columns
     *
     * @param array $columns
     * @return void
     */
    public function manage_columns( $columns ) {
        if ( $this->include_columns ) {
            foreach( $this->include_columns as $key => $title ) {
                $columns[ $key ] = $title;
            }
        }

        if ( $this->exclude_columns ) {
            foreach( $this->exclude_columns as $key ) {
                unset( $columns[ $key ] );
            }
        }

        return $columns;
    }

    /**
     * Show the column content.
     *
     * @param string $column
     * @param integer $post_id
     * @return void
     */
    public function column_content( $column, $post_id ) {
        if( method_exists( $this, 'column_' . $column ) ) {
            $this->{ 'column_' . $column }( $post_id );
        }
    }

    /**
     * Show the column content.
     *
     * @param string $content
     * @param string $column
     * @param integer $term_id
     * @return void
     */
    public function column_term_content( $content, $column, $term_id ) {
        if( method_exists( $this, 'column_term_' . $column ) ) {
            return $this->{ 'column_term_' . $column }( $term_id, $content );
        }
    }

}
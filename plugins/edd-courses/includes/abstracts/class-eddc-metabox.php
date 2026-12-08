<?php
/**
 * Class to define the metaboxes
 */

 class EDDC_Metabox {

    /**
     * Metaboxes
     */
    public function __construct() {
        add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
    }

    /**
     * Adding metaboxes
     *
     * @return void
     */
    public function add_meta_boxes() {}

    /**
     * Including a view where the data can be available through $data
     *
     * @param string $file Path to the file related to admin/views/metaboxes/.
     * @param array $data
     * @return void
     */
    public static function view( $file, $data = array() ) {
        include_once EDDC_PLUGIN_DIR . '/includes/admin/views/metaboxes/' . $file;
    }
 }
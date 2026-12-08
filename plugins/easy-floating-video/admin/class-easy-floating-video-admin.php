<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wpbacking.com/
 * @since      1.0.0
 *
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/admin
 * @author     WP Backing <support@wpbacking.com>
 */
class Easy_Floating_Video_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of this plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Easy_Floating_Video_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Easy_Floating_Video_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		if(isset($_GET['page']))
		{
			if($_GET['page']=="fvadd" || $_GET['page']=="fvadd-new" || $_GET['page']=="fvadd-shortcode" )
			{
				wp_enqueue_style( "bootstrap", plugin_dir_url( __FILE__ ) . '/css/bootstrap.min.css', array(), $this->version, 'all' );
				wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/easy-floating-video-admin.css', array(), $this->version, 'all' );
			}
		}

	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Easy_Floating_Video_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Easy_Floating_Video_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		if(isset($_GET['page']))
		{
			if($_GET['page']=="fvadd" || $_GET['page']=="fvadd-new" || $_GET['page']=="fvadd-shortcode")
			{
				wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/easy-floating-video-admin.js', array( 'jquery' ), $this->version, false );

			    wp_enqueue_script( 'boot3', plugin_dir_url( __FILE__ ) . 'js/bootstrap.min.js', array( 'jquery' ),'',true );
			}
		}

	}

}




if( ! class_exists( 'WP_List_Table' ) ) {
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}

class fvadd_list_table extends WP_List_Table
{

      function __construct()
    {
        global $status, $page;

        parent::__construct(array(
            'singular'  => 'wp_list_event',
            'plural'    => 'wp_list_events',
            'ajax'      => false
        ));
    }

    /**
     * Prepare the items for the table to process
     *
     * @return Void
     */
    public function prepare_items()
    {
        $columns = $this->get_columns();
        $hidden = $this->get_hidden_columns();
        $sortable = $this->get_sortable_columns();
        $this->process_bulk_action();
        $data = $this->table_data();
        usort( $data, array( &$this, 'sort_data' ) );

        $perPage = 10;
        $currentPage = $this->get_pagenum();
        $totalItems = count($data);

        $this->set_pagination_args( array(
            'total_items' => $totalItems,
            'per_page'    => $perPage
        ) );

        $data = array_slice($data,(($currentPage-1)*$perPage),$perPage);

        $this->_column_headers = array($columns, $hidden, $sortable);
        $this->items = $data;
    }

    /**
     * Override the parent columns method. Defines the columns to use in your listing table
     *
     * @return Array
     */
    public function get_columns()
    {
        $columns = array(
      'cb'        => '<input type="checkbox" />',
			'img' => esc_html(__( 'İmage', 'floating-video-fvadd' )),
			'title' => esc_html(__( 'Title', 'floating-video-fvadd' )),
			'author' => esc_html(__( 'Author', 'floating-video-fvadd' )),
			'createdate' => esc_html(__( 'Date', 'floating-video-fvadd' )),
			'type' => esc_html(__( 'Front', 'floating-video-fvadd' )),
			'type2' => esc_html(__( 'List', 'floating-video-fvadd' )),
			'type3' => esc_html(__( 'Galery', 'floating-video-fvadd' )),
        );

        return $columns;
    }

    /**
     * Define which columns are hidden
     *
     * @return Array
     */
    public function get_hidden_columns()
    {
        return array();
    }

    /**
     * Define the sortable columns
     *
     * @return Array
     */
    public function get_sortable_columns()
    {
        return array(
            'createdate' => array('createdate', false),
            'type' => array('type', false),
            'type2' => array('type2', false)
        );
    }

    function get_bulk_actions()
    {
        $actions = array(
            'delete'    => 'Delete'
        );

        return $actions;
    }

     function process_bulk_action()
    {
        global $wpdb;

        if ('delete' === $this->current_action()) {
            foreach ($_GET['bulk-delete'] as $event) {
                $wpdb->delete($wpdb->prefix.'fvadd_videos', array('id' => sanitize_key($event)));
            }
        }
    }



    public function no_items() {
         esc_html( _e( 'No videos avaliable.', 'floating-video-fvadd' ));
        }

    /**
     * Get the table data
     *
     * @return Array
     */
    private function table_data()
    {
        global $wpdb;
        $sql = "SELECT * FROM {$wpdb->prefix}fvadd_videos";
        $datas = $wpdb->get_results($sql, 'ARRAY_A' );
        return $datas;
    }

    function column_img($item){
        return sprintf('<img src="%s">', esc_url_raw($item['img']));
    }

    function column_type( $item ) {

        $activetype ="";
        if($item['type']==1)
        {
            $activetype = "activetype";
        }
         return sprintf(
            '<a href="admin.php?page=%s&type=1&id=%s"> <i class="%s dashicons dashicons-yes-alt"></i> </a>', 
            sanitize_key($_REQUEST['page']),
            sanitize_key($item['id']),
            sanitize_key($activetype)
        );  

    }
    function column_type2( $item ) {

         $activetype ="";
        if($item['type2']==1)
        {
            $activetype = "activetype";
        }
         return sprintf(
            '<a href="admin.php?page=%s&type=2&id=%s"> <i class="%s dashicons dashicons-yes-alt"></i> </a>', 
            sanitize_key($_REQUEST['page']),
            sanitize_key($item['id']),
            sanitize_key($activetype)
        );  

    }
    function column_type3( $item ) {
        $activetype ="";
        if($item['type3']==1)
        {
            $activetype = "activetype";
        }
         return sprintf(
            '<a href="admin.php?page=%s&type=3&id=%s"> <i class="%s dashicons dashicons-yes-alt"></i> </a>', 
            sanitize_key($_REQUEST['page']),
            sanitize_key($item['id']),
            sanitize_key($activetype)
        );  

    }

    function column_cb($item) {
        return sprintf(
            '<input type="checkbox" name="bulk-delete[]" value="%s" />', sanitize_key($item['id'])
        );    
    }

    /**
     * Define what data to show on each column of the table
     *
     * @param  Array $item        Data
     * @param  String $column_name - Current column name
     *
     * @return Mixed
     */
    public function column_default( $item, $column_name )
    {
        switch( $column_name ) {
            case 'id':
            case 'img':
            case 'title':
            case 'author':
            case 'createdate':
            case 'type':
            case 'type2':
            case 'type3':
                return $item[ $column_name ];

            default:
                return print_r( $item, true ) ;
        }
    }



    /**
     * Allows you to sort the data by the variables set in the $_GET
     *
     * @return Mixed
     */
    private function sort_data( $a, $b )
    {
        // Set defaults
        $orderby = 'createdate';
        $order = 'desc';

        // If orderby is set, use this as the sort column
        if(!empty($_GET['orderby']))
        {
            $orderby = sanitize_key($_GET['orderby']);
        }

        // If order is set use this as the order
        if(!empty($_GET['order']))
        {
            $order = sanitize_key($_GET['order']);
        }


        $result = strcmp( $a[$orderby], $b[$orderby] );

        if($order === 'asc')
        {
            return $result;
        }

        return -$result;
    }
}

<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Notifications_List_Table extends WP_List_Table {
	 private $notification_view_page = '?page=cz-loan-management-view-notification';
    private $post_type = 'notifications';
    private $post_status = 'publish';
    private $notification_for_meta_key = 'notification_for';

    function __construct() {
        parent::__construct( array(
            'singular' => 'notification',
            'plural' => 'notifications',
            'ajax' => false
        ) );
    }
     public function get_columns() {
        $columns = array(
            'cb' => '<input type="checkbox" />',
            'title' => 'Name',
            'date' => 'Date',
            'user' => 'User'
        );
        return $columns;
    }
   
    /*function prepare_items() {
        global $wpdb;

        $userId = get_current_user_id();

        $query = "SELECT * FROM {$wpdb->prefix}posts p ";
        $query .= "JOIN {$wpdb->prefix}postmeta pm ON pm.post_id = p.ID ";
        $query .= "WHERE p.post_type = '$this->post_type' ";
        $query .= "AND p.post_status = '$this->post_status' ";
        $query .= "AND pm.meta_key   = '$this->notification_for_meta_key' ";
        $query .= "AND pm.meta_value = $userId";
        $query1 = "SELECT count(*) FROM {$wpdb->prefix}posts p ";
        $query1 .= "JOIN {$wpdb->prefix}postmeta pm ON pm.post_id = p.ID ";
        $query1 .= "WHERE p.post_type = '$this->post_type' ";
        $query1 .= "AND p.post_status = '$this->post_status' ";
        $query1 .= "AND pm.meta_key = '$this->notification_for_meta_key' ";
        $query1 .= "AND pm.meta_value = $userId";

        $args = array(
            $this->post_type,
            $this->post_status,
            $this->notification_for_meta_key,
            $userId
        );

        // Search
        $search = isset( $_REQUEST['s'] ) ? sanitize_text_field( $_REQUEST['s'] ) : '';
        if ( $search ) {
            $query .= "AND p.post_title LIKE %s ";
            $args[] = '%' . $wpdb->esc_like( $search ) . '%';
        }

        // Pagination
        $per_page = 10;
        $total_items = $wpdb->get_var( $wpdb->prepare( $query1, $args ) );
        $paged = $this->get_pagenum();
        $total_pages = ceil( $total_items / $per_page );
        $offset = ( $paged - 1 ) * $per_page;
        $query .= " ORDER BY p.ID DESC LIMIT $offset, $per_page";
        $args[] = $offset;
        $args[] = $per_page;
        $notificationsfUsers = $wpdb->get_results( $wpdb->prepare( $query, $args ), ARRAY_A );
        $this->set_pagination_args( array(
            'total_items' => $total_items,
            'total_pages' => $total_pages,
            'per_page' => $per_page
        ) );

        $this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

        $this->items = $notificationsfUsers;
    }*/
    function prepare_items() {
    global $wpdb;

    $userId = get_current_user_id();

    $query = "SELECT * FROM {$wpdb->prefix}posts p ";
    $query .= "JOIN {$wpdb->prefix}postmeta pm ON pm.post_id = p.ID ";
    $query .= "WHERE p.post_type = %s ";
    $query .= "AND p.post_status = %s ";
    $query .= "AND pm.meta_key   = %s ";
    $query .= "AND pm.meta_value = %d";
    
    $query1 = "SELECT count(*) FROM {$wpdb->prefix}posts p ";
    $query1 .= "JOIN {$wpdb->prefix}postmeta pm ON pm.post_id = p.ID ";
    $query1 .= "WHERE p.post_type = %s ";
    $query1 .= "AND p.post_status = %s ";
    $query1 .= "AND pm.meta_key = %s ";
    $query1 .= "AND pm.meta_value = %d";

    // Search
    $search = isset( $_REQUEST['s'] ) ? sanitize_text_field( $_REQUEST['s'] ) : '';
    $args = array(
        $this->post_type,
        $this->post_status,
        $this->notification_for_meta_key,
        $userId
    );

    if ( $search ) {
        $query .= " AND p.post_title LIKE %s ";
        $args[] = '%' . $wpdb->esc_like( $search ) . '%';
    }

    // Pagination
    $per_page = 10;
    $total_items = $wpdb->get_var( $wpdb->prepare( $query1, $args ) );
    $paged = $this->get_pagenum();
    $total_pages = ceil( $total_items / $per_page );
    $offset = ( $paged - 1 ) * $per_page;

    $query .= " ORDER BY p.ID DESC LIMIT %d, %d";
    $args[] = $offset;
    $args[] = $per_page;
    $notificationsfUsers = $wpdb->get_results( $wpdb->prepare( $query, $args ), ARRAY_A );

    $this->set_pagination_args( array(
        'total_items' => $total_items,
        'total_pages' => $total_pages,
        'per_page' => $per_page
    ) );

    $this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

    $this->items = $notificationsfUsers;
}


    function column_title( $item ) {
        $notification_id 	= base64_encode( $item['ID'] );
        $notification_title = ucfirst( $item['post_title'] );
        $link  = $this->notification_view_page . '&notification-is=' . $notification_id;
        $title = '<a href="' . $link . '" class="row-title">' . implode( ' ', array_slice( explode( ' ', $notification_title ), 0, 10 ) ) . '..Read More</a>';
        return $title;
    }

    function column_date( $item ) {
        return get_the_time( 'Y-m-d', $item['ID'] );
    }

	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'name':
				$notification_id 	= base64_encode( $item['ID'] );
				$notification_title = ucfirst( $item['post_title'] );
				$notification_title = implode( ' ', array_slice( explode( ' ', $notification_title ), 0, 10 ) ) . '..Read More';
				$link = $this->notification_view_page . '&notification-is=' . $notification_id;
				return '<a class="row-title" href="' . $link . '">' . $notification_title . '</a>';
			case 'date':
				return get_the_time( 'Y-m-d', $item['ID'] );
			case 'user':
				$notify_create_user = get_user_meta( $item['post_author'], 'czlm_fullname', false );
				return $notify_create_user[0];
			default:
				return print_r( $item, true ); // Show the whole array for troubleshooting purposes
		}
	}
}

class CZ_Admin_Notifications_Class {
	public static function Cz_Admin_Notifications_function() {

		$notifications_table = new CZ_Admin_Notifications_List_Table();

		$notifications_table->prepare_items();
		?>
		<br/><h4 class="wp-heading-inline">Notifications</h4>
		<hr/>
		<?php
		ob_start();
		$notifications_table->display();
		$notifications_page = ob_get_clean();

		return $notifications_page;
	}
}

<?php
/**
 * @package GDA Projects and Hot Properties
 * @version 2.0
 */
/*
Plugin Name: GDA Projects and Hot Properties
Plugin URI: http://xpertsol.org/gda-projects/
Description: Management for Gwadar Development Authority Approved projects and For Displaying Hot Properties and their Rates.
Version: 2.0
Author: Xpert Solution
Author URI: http://xpertsol.org/
*/

add_action('admin_menu', 'gwadar_gdap_gda_projects');
register_activation_hook( __FILE__, 'gwadar_gdap_ss_install' );
add_action( 'plugins_loaded', 'gwadar_gdap_myplugin_update_db_check' );
add_shortcode( 'gda_project' , 'gwadar_gdap_gda_project_shortcode' );
add_shortcode( 'gda_project_page' , 'gwadar_gdap_gda_project_page' );
add_shortcode( 'gda_property' , 'gwadar_gdap_gda_property_shortcode' );
add_shortcode( 'gda_property_page' , 'gwadar_gdap_gda_property_page' );
add_action( 'widgets_init', 'gwadar_gdap_register_ss_widget' );

// register Foo_Widget widget
function gwadar_gdap_register_ss_widget() {
    register_widget( 'gwadar_gdap_gda_projects_widget' );
}

global $ss_db_version;
$ss_db_version = '1.0';

function gwadar_gdap_ss_install() {
	global $wpdb;
	global $ss_db_version;

	$table_name = $wpdb->prefix . 'gdaprojects';
	
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE $table_name (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		project_name text NOT NULL,
		type_scheme text NOT NULL,
		area_acre text NOT NULL,
		location text NOT NULL,
		director text NOT NULL,
		noc_no tinytext NOT NULL,
		noc_date tinytext NOT NULL,
		address text NOT NULL,
		status text NOT NULL,
		UNIQUE KEY id (id)
	) $charset_collate;";



	$table_name1 = $wpdb->prefix . 'project_types';
	
	$sql1 = "CREATE TABLE $table_name1 (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		type_name text NOT NULL,
		UNIQUE KEY id (id)
	) $charset_collate;";


	$table_name2 = $wpdb->prefix . 'hot_properties';
	
	$sql2 = "CREATE TABLE $table_name2 (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		location text NOT NULL,
		type mediumint(9) NOT NULL,
		unit_v mediumint(9) NOT NULL,
		unit_s mediumint(9) NOT NULL,
		start_rate text NOT NULL,
		end_rate text NOT NULL,
		update_dt text NOT NULL,
		UNIQUE KEY id (id)
	) $charset_collate;";

	$table_name3 = $wpdb->prefix . 'unit_property';
	
	$sql3 = "CREATE TABLE $table_name3 (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		name text NOT NULL,
		UNIQUE KEY id (id)
	) $charset_collate;";




	require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
	dbDelta( $sql );
	dbDelta( $sql1 );
	dbDelta( $sql2 );
	dbDelta( $sql3 );

	add_option( 'ss_db_version', $ss_db_version );
	
	

    $the_page_title = 'GDA Project Detail';
    $the_page_name = 'gda-project-detail';

    $the_page = get_page_by_title( $the_page_title );

    if ( ! $the_page ) {

        // Create post object
        $_p = array();
        $_p['post_title'] = $the_page_title;
        $_p['post_content'] = "[gda_project_page]";
        $_p['post_status'] = 'publish';
        $_p['post_type'] = 'page';
        $_p['comment_status'] = 'closed';
        $_p['ping_status'] = 'closed';
        $_p['post_category'] = array(1); // the default 'Uncatrgorised'

        // Insert the post into the database
        $the_page_id = wp_insert_post( $_p );

    }
    else {
        // the plugin may have been previously active and the page may just be trashed...

        $the_page_id = $the_page->ID;

        //make sure the page is not trashed...
        $the_page->post_status = 'publish';
        $the_page_id = wp_update_post( $the_page );

    }

    delete_option( 'gwadar_gdap_page_id' );
    add_option( 'gwadar_gdap_page_id', $the_page_id );
	
	
	$the_page_title1 = 'All GDA Project ';
    $the_page_name1 = 'all-gda-projects';

    $the_page1 = get_page_by_title( $the_page_title1 );

    if ( ! $the_page1 ) {

        // Create post object
        $_q = array();
        $_q['post_title'] = $the_page_title1;
        $_q['post_content'] = "[gda_project]";
        $_q['post_status'] = 'publish';
        $_q['post_type'] = 'page';
        $_q['comment_status'] = 'closed';
        $_q['ping_status'] = 'closed';
        $_q['post_category'] = array(1); // the default 'Uncatrgorised'

        // Insert the post into the database
        $the_page_id1 = wp_insert_post( $_q );

    }
    else {
        // the plugin may have been previously active and the page may just be trashed...

        $the_page_id1 = $the_page1->ID;

        //make sure the page is not trashed...
        $the_page1->post_status = 'publish';
        $the_page_id1 = wp_update_post( $the_page1 );

    }

    delete_option( 'gwadar_gdap_page_id' );
    add_option( 'gwadar_gdap_page_id', $the_page_id1 );





	$the_page_title2 = 'All Hot Properties ';
    $the_page_name2 = 'all-hot-properties';

    $the_page2 = get_page_by_title( $the_page_title2 );

    if ( ! $the_page2 ) {

        // Create post object
        $_r = array();
        $_r['post_title'] = $the_page_title2;
        $_r['post_content'] = "[gda_property]";
        $_r['post_status'] = 'publish';
        $_r['post_type'] = 'page';
        $_r['comment_status'] = 'closed';
        $_r['ping_status'] = 'closed';
        $_r['post_category'] = array(1); // the default 'Uncatrgorised'

        // Insert the post into the database
        $the_page_id1 = wp_insert_post( $_r );

    }
    else {
        // the plugin may have been previously active and the page may just be trashed...

        $the_page_id2 = $the_page2->ID;

        //make sure the page is not trashed...
        $the_page2->post_status = 'publish';
        $the_page_id1 = wp_update_post( $the_page2 );

    }

    delete_option( 'gwadar_gdap_page_id' );
    add_option( 'gwadar_gdap_page_id', $the_page_id2 );



    $the_page_title3 = 'Hot Property Detail';
    $the_page_name3 = 'hot-property-detail';

    $the_page = get_page_by_title( $the_page_title3 );

    if ( ! $the_page3 ) {

        // Create post object
        $_s = array();
        $_s['post_title'] = $the_page_title3;
        $_s['post_content'] = "[gda_property_page]";
        $_s['post_status'] = 'publish';
        $_s['post_type'] = 'page';
        $_s['comment_status'] = 'closed';
        $_s['ping_status'] = 'closed';
        $_s['post_category'] = array(1); // the default 'Uncatrgorised'

        // Insert the post into the database
        $the_page_id3 = wp_insert_post( $_s );

    }
    else {
        // the plugin may have been previously active and the page may just be trashed...

        $the_page_id3 = $the_page3->ID;

        //make sure the page is not trashed...
        $the_page3->post_status = 'publish';
        $the_page_id3 = wp_update_post( $the_page3 );

    }

    delete_option( 'gwadar_gdap_page_id' );
    add_option( 'gwadar_gdap_page_id', $the_page_id3 );




	
}



function gwadar_gdap_myplugin_update_db_check() {
    global $ss_db_version;
    if ( get_site_option( 'ss_db_version' ) != $ss_db_version ) {
        gwadar_gdap_ss_install();
    }
}


function gwadar_gdap_gda_projects(){
	
		add_menu_page( 'GDA Projects', 'GDA Projects', 'manage_options', 'all-projects', 'gwadar_gdap_gda_all_projects');
		
		add_submenu_page ( 'all-projects', 'Add Project', 'Add Project', 'manage_options', 'add-project', 'gwadar_gdap_add_project' );
		add_submenu_page ( 'all-projects', 'Project Types', 'Project Types', 'manage_options', 'project-types', 'project_types_manage' );
		
		add_submenu_page ( 'all-projects', 'About', 'About', 'manage_options', 'about-plugin', 'gwadar_gdap_about_plugin' );
		
		
		add_menu_page( 'Hot Properties & Rates', 'Hot Properties & Rates', 'manage_options', 'hot-rates', 'hot_property_rates');
		
		add_submenu_page ( 'hot-rates', 'Add Property', 'Add Property', 'manage_options', 'add-property', 'gwadar_gdap_add_property' );
		
		
		add_submenu_page ( 'hot-rates', 'Property Unit Types', 'Property Unit Types', 'manage_options', 'unit-types', 'property_unit_types' );
		
		
		add_submenu_page ( 'hot-rates', 'About', 'About', 'manage_options', 'about-plugin-hot', 'gwadar_gdap_about_plugin_hot' );


}



function hot_property_rates(){

		$capability = 'manage_options';
	current_user_can( $capability );


global $wpdb;


if($_REQUEST['delete'] == 1 )
{
 
$wpdb->delete( $wpdb->prefix . "hot_properties", array( 'id' => $_REQUEST['id'] ) );
$msg = 'Hot Property Deleted Successfully.';

}


if($_GET['action'] == 'edit_property')
{
	
	gwadar_gdap_add_property( $_GET['id'] );
	exit;	
}

if($_GET['action'] == 'save_property')
{
	


$location = sanitize_text_field($_POST['location']);
$type = sanitize_text_field($_POST['type']);
$unit_s = sanitize_text_field($_POST['unit_s']);
$unit_v = sanitize_text_field($_POST['unit_v']);
$start_rate = sanitize_text_field($_POST['start_rate']);
$end_rate = sanitize_text_field($_POST['end_rate']);
date_default_timezone_set('Asia/Karachi');
$update = date('d/m/y - g:i a');

  
 $wpdb->update( 
	$wpdb->prefix . 'hot_properties', 
	array( 
		'location' => $location, 
		'type' => $type, 
		'unit_v' => $unit_v, 
		'unit_s' => $unit_s, 
		'start_rate' => $start_rate, 
		'end_rate' => $end_rate, 
		'update_dt' => $update
		),
			array( 'ID' => $_GET['id'] ) 
);



$msg = 'Property Saved Successfully.';

?>
<script>

window.location = '?page=hot-rates';

</script>

<?php

}


	?>
    <style>
    <?php

include 'style.css';
?>
</style>


<h1>All Hot Properties<h1>
<h2 align="center"><?php echo $msg; ?></h2>
<table> 

<tr>
<th>id</th><th>Location</th><th>Type of Scheme</th><th>Unit</th><th>Start Rate</th><th>End Rate</th><th>Updated On</th><th>Action</th>
</tr>

<?php

$properties = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . "hot_properties"
);

if(empty($properties[0]) )
{
	echo '<h3 align="center">No Properties Added.</h3>';
	
}

foreach ( $properties as $property ) 
{

	$location = esc_attr($property->location);
 	$type = esc_attr($property->type);
	$unit_v = esc_attr($property->unit_v);
	$unit_s = esc_attr($property->unit_s);
	$start_rate = esc_attr($property->start_rate);
	$end_rate = esc_attr($property->end_rate);
	$update_dt = esc_attr($property->update_dt);
	$id = $property->id;
	

		
	$delete = '<a href="?page=hot-rates&id='.$id.'&delete=1" onclick="return delete_confirm();">Delete</a>';
	$edit = '<a href="?page=hot-rates&id='.$id.'&action=edit_property" >Edit</a>';

	$action = $edit.' | '.$delete;
	


	$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = esc_attr($types->type_name);


	$units = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'unit_property where id='.$unit_v
	);

	$unit_v = esc_attr($units->name);


	 

?>
<tr>
<td><?php echo $id; ?></td><td><?php echo $location; ?></td><td><?php echo $type; ?></td><td><?php echo $unit_s.' '.$unit_v; ?></td><td><?php echo $start_rate; ?></td><td><?php echo $end_rate; ?></td><td><?php echo $update_dt; ?></td><td><?php echo $action; ?></td>
</tr>
<?php
}
?>
</table>

</p>



<?php
	
	
}




// add property start


function gwadar_gdap_add_property( $property_id )
{
	
		if ( !is_admin( ) )  {
		wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
	}

global $wpdb;
if($_GET['action'] == 'add_property')
{
	


$location = sanitize_text_field($_POST['location']);
$type = sanitize_text_field($_POST['type']);
$unit_s = sanitize_text_field($_POST['unit_s']);
$unit_v = sanitize_text_field($_POST['unit_v']);
$start_rate = sanitize_text_field($_POST['start_rate']);
$end_rate = sanitize_text_field($_POST['end_rate']);
date_default_timezone_set('Asia/Karachi');
$update = date('d/m/y - g:i a');

  
 $wpdb->insert( 
	$wpdb->prefix . 'hot_properties', 
	array( 
		'location' => $location, 
		'type' => $type, 
		'unit_v' => $unit_v, 
		'unit_s' => $unit_s, 
		'start_rate' => $start_rate, 
		'end_rate' => $end_rate, 
		'update_dt' => $update
		)
);

$msg = 'Property Added Successfully.';

}





if(!empty($property_id) && $_GET['action'] == 'edit_property')
{
	$property = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . "hot_properties where id=".$property_id
);



	$location = esc_attr($property->location);
	$typez = esc_attr($property->type);
	$unit_s = esc_attr($property->unit_s);
	$unit_v = esc_attr($property->unit_v);
	$start_rate = esc_attr($property->start_rate);
	$end_rate = esc_attr($property->end_rate);
	$update = esc_attr($property->update_dt);
	$id = $peroperty->id;


	
}
?>

    <style>
    <?php

include 'style.css';
?>
</style>





<h1> <?php if($_GET['page'] == 'add-property' ){ echo 'Add Hot Property'; } if($_GET['action'] == 'edit_property'){ echo 'Edit Hot Property'; } ?>  </h1>
<form id="propertyform" action="<?php if($_GET['page'] == 'add-property' ){ echo '?page=add-property&action=add_property'; } if($_GET['action'] == 'edit_property'){ echo '?page=hot-rates&id='.$_GET['id'].'&&action=save_property'; } ?>" method="post" >
<h2><?php echo $msg; ?></h2>
<table>
<tr>
<td>Location:</td> <td>    <script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyD1_uDsIj9BYO3Y1lOMN6Q_BN1NMcoG7vk&libraries=places&callback=initAutocomplete"
        async defer>
        </script>
		<script>
                <?php require 'scripts.js'; ?>        
        </script>


<div id="locationField">
      <input id="autocomplete" name="location" placeholder="Enter your address"
             onFocus="geolocate()" type="text" required="required" value="<?php echo $location; ?>" ></input>
    </div>
</td>
</tr>
<tr>
<td>Type:</td> <td><select name="type">

<?php

			$types = $wpdb->get_results( 
				"
				SELECT * 
				FROM ".$wpdb->prefix . "project_types"
			);

				foreach ( $types as $type ) 
				{
				
				$name_type = esc_attr($type->type_name);
				$id_type = $type->id;
				?>
				<option value="<?php echo $id_type; ?>" <?php if($typez == $id_type) { echo 'selected'; } ?>><?php echo $name_type; ?></option>

				<?php
				}

?>

</select></td>
</tr>

<tr>
<td>Unit:</td> <td><input type="text" name="unit_s" value="<?php echo $unit_s; ?>"  />
<select name="unit_v">
<?php

			$units = $wpdb->get_results( 
				"
				SELECT * 
				FROM ".$wpdb->prefix . "unit_property"
			);

				foreach ( $units as $unit ) 
				{
				
				$name_unit = esc_attr($unit->name);
				$id_unit = $unit->id;
				?>
				<option value="<?php echo $id_unit; ?>" <?php if($unit_v == $id_unit) { echo 'selected'; } ?>><?php echo $name_unit; ?></option>

				<?php
				}

?>
</select>



</td>
</tr>


<tr>
<td>Start Rate:</td> <td><input type="text" name="start_rate"  value="<?php echo $start_rate; ?>" /></td>
</tr>


<tr>
<td>End Rate:</td> <td><input type="text" name="end_rate"  value="<?php echo $end_rate; ?>" /></td>
</tr>


<tr>
<td></td> <td><button type="button"  onclick="submitform();"> <?php if ($_GET['page'] == 'add-property'  ){ echo 'Add Property'; } if ($_GET['action'] == 'edit_property' ){ echo 'Edit Property'; } ?></button> <button type="reset" >Reset</button></td>
</tr>


</table>
</form>
<br />
<br />

<?php

}




function gwadar_gdap_gda_project_page() {
		$capability = 'manage_options';
	current_user_can( $capability );

global $wpdb;

	?>
<style>
<?php include 'frontend.css'; ?>
</style>


<?php

	$id = $_GET['id'];
	
	if(!empty($id))
	{
		$project = $wpdb->get_row( 
		"
		SELECT * 
		FROM ".$wpdb->prefix . "gdaprojects where id=".$id
		);
	
	}
	
	$name = esc_attr($project->project_name);
	$type = esc_attr($project->type_scheme);
	$area = esc_attr($project->area_acre);
	$loc = esc_attr($project->location);
	$director = esc_attr($project->director);
	$noc_d = esc_attr($project->noc_date);
	$noc_n = esc_attr($project->noc_no);
	$addr = esc_attr($project->address);
	$status = esc_attr($project->status);
	$id = $project->id;

	$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = $types->type_name;



?>
<div id="single_project">
<h1>GDA Project </h1>

<h5 align="right"><a href="<?php echo home_url(); ?>/all-gda-project">View all Projects</a></h5>
<table> 

<tr>
<td>Project Name</td><td> <?php echo $name; ?></td>
</tr>

<tr>
<td>Type of Scheme</td><td> <?php echo $type; ?></td>
</tr>

<tr>
<td>Area in Acre</td><td> <?php echo $area; ?></td>
</tr>

<tr>
<td>Location (Mouza)</td><td> <?php echo $loc; ?></td>
</tr>

<tr>
<td>N.O.C Date</td><td> <?php echo $noc_d; ?></td>
</tr>

<tr>
<td>N.O.C No.</td><td> <?php echo $noc_n; ?></td>
</tr>

<tr>
<td>Director / Owner</td><td> <?php echo $director; ?></td>
</tr>

<tr>
<td>Address</td><td> <?php echo $addr; ?></td>
</tr>

<tr>
<td>Status</td><td> <?php echo $status; ?></td>
</tr>

</table>
</div>

<?php

	
}







function project_types_manage(){
		if ( !is_admin( ) )  {
		wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
	}

		$capability = 'manage_options';
	current_user_can( $capability );

global $wpdb;

		if (empty($_GET['action']))
		{	
		
		?>
        
        <h3><a href="?page=project-types&action=add-type">Add New</a></h3>
        <script>
		<?php include 'scripts.js'; ?>
		
		</script>
		
		<?php
		
		
		if($_REQUEST['delete'] == 1 )
		{
		 
		$wpdb->delete( $wpdb->prefix . "project_types", array( 'id' => $_REQUEST['id'] ) );
		$msg = 'Project Deleted Successfully.';
		
		}
		
			$types = $wpdb->get_results( 
				"
				SELECT * 
				FROM ".$wpdb->prefix . "project_types"
			);

			if(empty($types[0]) )
			{
				echo '<h3 align="center">No project types.</h3>';
				
			}
			else
			{
			
			?>
            
            <style>
            <?php
            
            include 'style.css';
            ?>
            </style>
			<h1>All Types<h1>
			<h2 align="center"><?php echo $msg; ?></h2>
			<table> 
			
			<tr>
			<th>id</th><th>Type Name</th><th>Action</th>
			</tr>			
			<?php
				foreach ( $types as $type ) 
				{
				
				$name = esc_attr($type->type_name);
				$id = $type->id;
				
				$delete = '<a href="?page=project-types&id='.$id.'&delete=1" onclick="return delete_confirm();">Delete</a>';
				
				$action = $delete;
				
				
				?>
				<tr>
				<td><?php echo $id; ?></td><td><?php echo $name; ?></td><td><?php echo $action; ?></td>
				</tr>
				<?php
				}
			?>
			</table>
			
			</p>
			
			
			
			<?php
			

			
				
			}
		}
		if($_GET['action'] == 'add-type' )
		{
			if(!empty($_POST['name']))
			{
			
			$name = sanitize_text_field($_POST['name']);			
			
			$wpdb->insert( 
			$wpdb->prefix . 'project_types', 
			array( 
			'type_name' => $name
			)
			);
			
			$msg = 'Type Added Successfully.';
			}
			?>
			<style>
            <?php
            
            include 'style.css';
            ?>
            </style>
            <h1>Add new type</h1>
            
            <form action="?page=project-types&action=add-type" method="post" >
            <h2><?php echo $msg; ?></h2>
            <table>
            <tr>
            <td>Type Name:</td> <td><input type="text" name="name" required="required"/></td>
            </tr>
            <tr>
            <td></td> <td><button type="submit" > Add Type</button> <button type="reset" >Reset</button></td>
            </tr>
            
            
            </table>
            </form>
            


			
            
            <?php
			
		}


}



// start unit types
function property_unit_types(){
		if ( !is_admin( ) )  {
		wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
	}
		$capability = 'manage_options';
	current_user_can( $capability );


global $wpdb;

		if (empty($_GET['action']))
		{	
		
		?>
        
        <h3><a href="?page=unit-types&action=add-type">Add New</a></h3>
        <script>
		<?php include 'scripts.js'; ?>
		
		</script>
		
		<?php
		
		
		if($_REQUEST['delete'] == 1 )
		{
		 
		$wpdb->delete( $wpdb->prefix . "unit_property", array( 'id' => $_REQUEST['id'] ) );
		$msg = 'Unit Deleted Successfully.';
		
		}
		
			$types = $wpdb->get_results( 
				"
				SELECT * 
				FROM ".$wpdb->prefix . "unit_property"
			);

			if(empty($types[0]) )
			{
				echo '<h3 align="center">No unit types.</h3>';
				
			}
			else
			{
			
			?>
            
            <style>
            <?php
            
            include 'style.css';
            ?>
            </style>
			<h1>All Units<h1>
			<h2 align="center"><?php echo $msg; ?></h2>
			<table> 
			
			<tr>
			<th>id</th><th>Type Name</th><th>Action</th>
			</tr>			
			<?php
				foreach ( $types as $type ) 
				{
				
				esc_attr($name = $type->name);
				$id = $type->id;
				
				$delete = '<a href="?page=unit-types&id='.$id.'&delete=1" onclick="return delete_confirm();">Delete</a>';
				
				$action = $delete;
				
				
				?>
				<tr>
				<td><?php echo $id; ?></td><td><?php echo $name; ?></td><td><?php echo $action; ?></td>
				</tr>
				<?php
				}
			?>
			</table>
			
			</p>
			
			
			
			<?php
			

			
				
			}
		}
		if($_GET['action'] == 'add-type' )
		{
			if(!empty($_POST['name']))
			{
			
			$name = sanitize_text_field($_POST['name']);			
			
			$wpdb->insert( 
			$wpdb->prefix . 'unit_property', 
			array( 
			'name' => $name
			)
			);
			
			$msg = 'Unit Added Successfully.';
			}
			?>
			<style>
            <?php
            
            include 'style.css';
            ?>
            </style>
            <h1>Add New Unit</h1>
            
            <form action="?page=unit-types&action=add-type" method="post" >
            <h2><?php echo $msg; ?></h2>
            <table>
            <tr>
            <td>Unit Name:</td> <td><input type="text" name="name" required="required"/></td>
            </tr>
            <tr>
            <td></td> <td><button type="submit" > Add Unit</button> <button type="reset" >Reset</button></td>
            </tr>
            
            
            </table>
            </form>
            


			
            
            <?php
			
		}


}










function gwadar_gdap_gda_all_projects(){
	if ( !is_admin( ) )  {
		wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
	}
	
			$capability = 'manage_options';
	current_user_can( $capability );

	global $wpdb;

?>
<script>
<?php include 'scripts.js'; ?>

</script>

<?php


if($_REQUEST['delete'] == 1 )
{
 
$wpdb->delete( $wpdb->prefix . "gdaprojects", array( 'id' => $_REQUEST['id'] ) );
$msg = 'Project Deleted Successfully.';

}




if($_GET['action'] == 'edit_project')
{
	
	gwadar_gdap_add_project( $_GET['id'] );
	exit;	
}

if($_GET['action'] == 'save_project')
{
	


$name = sanitize_text_field($_POST['name']);
$type = sanitize_text_field($_POST['type']);
$area = sanitize_text_field($_POST['area']);
$loc = sanitize_text_field($_POST['location']);
$director = sanitize_text_field($_POST['director']);
$noc_d = sanitize_text_field($_POST['noc_date']);
$noc_n = sanitize_text_field($_POST['noc_no']);
$addr = sanitize_text_field($_POST['address']);
$status = sanitize_text_field($_POST['status']);

  
 $wpdb->update( 
	$wpdb->prefix . 'gdaprojects', 
	array( 
		'project_name' => $name, 
		'type_scheme' => $type, 
		'area_acre' => $area, 
		'location' => $loc, 
		'director' => $director, 
		'noc_no' => $noc_n, 
		'noc_date' => $noc_d, 
		'address' => $addr, 
		'status' => $status 
		),
			array( 'ID' => $_GET['id'] ) 
);



$msg = 'Project Saved Successfully.';

?>
<script>

window.location = '?page=all-projects';

</script>

<?php

}

	?>
    <style>
    <?php

include 'style.css';
?>
</style>


<h1>All GDA Projects<h1>
<h2 align="center"><?php echo $msg; ?></h2>
<table> 

<tr>
<th>id</th><th>Project Name</th><th>Type of Scheme</th><th>Status</th><th>Action</th>
</tr>

<?php







$projects = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . "gdaprojects"
);

if(empty($projects[0]) )
{
	echo '<h3 align="center">No Projects Added.</h3>';
	
}

foreach ( $projects as $project ) 
{

	$name = esc_attr($project->project_name);
 	$type = esc_attr($project->type_scheme);
	$status = esc_attr($project->status);
	$id = $project->id;
	

		
	$delete = '<a href="?page=all-projects&id='.$id.'&delete=1" onclick="return delete_confirm();">Delete</a>';
	$edit = '<a href="?page=all-projects&id='.$id.'&action=edit_project" >Edit</a>';

	$action = $edit.' | '.$delete;
	


	$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = $types->type_name;
	 

?>
<tr>
<td><?php echo $id; ?></td><td><?php echo $name; ?></td><td><?php echo $type; ?></td><td><?php echo $status; ?></td><td><?php echo $action; ?></td>
</tr>
<?php
}
?>
</table>

</p>



<?php


}


function gwadar_gdap_add_project( $project_id )
{
	
		if ( !is_admin( ) )  {
		wp_die( __( 'You do not have sufficient permissions to access this page.' ) );
	}


		$capability = 'manage_options';
	current_user_can( $capability );


global $wpdb;
if($_GET['action'] == 'add_project')
{
	


$name = sanitize_text_field($_POST['name']);
$type = sanitize_text_field($_POST['type']);
$area = sanitize_text_field($_POST['area']);
$loc = sanitize_text_field($_POST['location']);
$director = sanitize_text_field($_POST['director']);
$noc_d = sanitize_text_field($_POST['noc_date']);
$noc_n = sanitize_text_field($_POST['noc_no']);
$addr = sanitize_text_field($_POST['address']);
$status = sanitize_text_field($_POST['status']);

  
 $wpdb->insert( 
	$wpdb->prefix . 'gdaprojects', 
	array( 
		'project_name' => $name, 
		'type_scheme' => $type, 
		'area_acre' => $area, 
		'location' => $loc, 
		'director' => $director, 
		'noc_no' => $noc_n, 
		'noc_date' => $noc_d, 
		'address' => $addr, 
		'status' => $status 
		)
);

$msg = 'Project Added Successfully.';

}





if(!empty($project_id) && $_GET['action'] == 'edit_project')
{
	$project = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . "gdaprojects where id=".$project_id
);



	 $name = esc_attr($project->project_name);
	$typez = esc_attr($project->type_scheme);
	$area = esc_attr($project->area_acre);
	$loc = esc_attr($project->location);
	$director = esc_attr($project->director);
	$noc_d = esc_attr($project->noc_date);
	$noc_n = esc_attr($project->noc_no);
	$addr = esc_attr($project->address);
	$status = esc_attr($project->status);
	$id = $project->id;


	
}
?>

    <style>
    <?php

include 'style.css';
?>
</style>





<h1> <?php if($_GET['page'] == 'add-project' ){ echo 'Add GDA Project'; } if($_GET['action'] == 'edit_project'){ echo 'Edit GDA Project'; } ?>  </h1>
<form action="<?php if($_GET['page'] == 'add-project' ){ echo '?page=add-project&action=add_project'; } if($_GET['action'] == 'edit_project'){ echo '?page=all-projects&id='.$_GET['id'].'&&action=save_project'; } ?>" method="post" >
<h2><?php echo $msg; ?></h2>
<table>
<tr>
<td>Project Name:</td> <td><input type="text" name="name" value="<?php echo $name; ?>"  required="required"/></td>
</tr>
<tr>
<td>Type:</td> <td><select name="type">

<?php

			$types = $wpdb->get_results( 
				"
				SELECT * 
				FROM ".$wpdb->prefix . "project_types"
			);

				foreach ( $types as $type ) 
				{
				
				$name_type = esc_attr($type->type_name);
				$id_type = $type->id;
				?>
				<option value="<?php echo $id_type; ?>" <?php if($typez == $id_type) { echo 'selected'; } ?>><?php echo $name_type; ?></option>

				<?php
				}

?>

</select></td>
</tr>

<tr>
<td>Area (In Acre):</td> <td><input type="text" name="area" value="<?php echo $area; ?>"  /></td>
</tr>


<tr>
<td>Location (Mouza):</td> <td><input type="text" name="location"  value="<?php echo $loc; ?>" /></td>
</tr>


<tr>
<td>Director / Owner:</td> <td><input type="text" name="director"  value="<?php echo $director; ?>" /></td>
</tr>


<tr>
<td>N.O.C Date:</td> <td><input type="date" name="noc_date" value="<?php echo $noc_d; ?>" /></td>
</tr>


<tr>
<td>N.O.C No.:</td> <td><input type="text" name="noc_no" value="<?php echo $noc_n; ?>" /></td>
</tr>


<tr>
<td>Address / Contact:</td> <td> <textarea cols="40" rows="10" name="address"><?php echo $addr; ?></textarea></td>
</tr>

<tr>
<td>Status:</td> <td><input type="text" name="status" value="<?php echo $status; ?>" /></td>
</tr>


<tr>
<td></td> <td><button type="submit" > <?php if ($_GET['page'] == 'add-project'  ){ echo 'Add Project'; } if ($_GET['action'] == 'edit_project' ){ echo 'Edit Project'; } ?></button> <button type="reset" >Reset</button></td>
</tr>


</table>
</form>
<br />
<br />

<?php

}




function gwadar_gdap_gda_project_shortcode($atts)
{
	
	$a = shortcode_atts( array(
        'id' => 'id',
		'type' => 'type',
		'status' => 'status'
    ), $atts );

global $wpdb;


?>
<style>
<?php include 'frontend.css'; ?>
</style>


<?php

if(!empty($atts['id']))
{
	$project = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . "gdaprojects where id=".$atts['id']
);

}



if(empty($atts['id']))
{

if(!empty($atts['type']) && !empty($atts['status']))
{
	$projects = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'gdaprojects where status="'.$a['status'].'" and type_scheme="'.$a['type'].'"'
);
}

if(empty($atts['type']))
{
	$projects = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'gdaprojects where status="'.$a['status'].'"'
);

}	

if(empty($atts['status']))
{
	$projects = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'gdaprojects where type_scheme="'.$a['type'].'"'
);

if(empty($atts['type']) && empty($atts['status']))
{
	$projects = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'gdaprojects'
);
}


}	





?>
    

<div id="all-gda-projects">
<h1>All GDA Projects<h1>
<h2 align="center"><?php echo $msg; ?></h2>
<table> 

<tr>
<th>Project Name</th><th>Type of Scheme</th><th>Area in Acre</th><th>Location (Mouza)</th><th>Director / Owner</th><th>N.O.C Date</th><th>N.O.C No.</th><th>Address / Contact</th><th>Status</th>
 </tr>


<?php



foreach ( $projects as $project ) 
{

	$name = esc_attr($project->project_name);
	$type = esc_attr($project->type_scheme);
	$area = esc_attr($project->area_acre);
	$loc = esc_attr($project->location);
	$director = esc_attr($project->director);
	$noc_d = esc_attr($project->noc_date);
	$noc_n = esc_attr($project->noc_no);
	$addr = esc_attr($project->address);
	$status = esc_attr($project->status);
	$id = $project->id;


	$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = esc_attr($types->type_name);


?>
<tr>
<td><a href="<?php echo home_url(); ?>/gda-project-detail?id=<?php echo $id; ?>"><?php echo $name; ?></a></td><td><?php echo $type; ?></td><td><?php echo $area; ?></td><td><?php echo $loc; ?></td><td><?php echo $director; ?></td><td><?php echo $noc_d; ?></td><td><?php echo $noc_n; ?></td><td><?php echo $addr; ?></td><td><?php echo $status; ?></td>
</tr>
<?php
}
?>
</table>

</div>

<?php
}


if(!empty($atts['id']))
{
	$name = esc_attr($project->project_name);
	$type = esc_attr($project->type_scheme);
	$area = esc_attr($project->area_acre);
	$loc = esc_attr($project->location);
	$director = esc_attr($project->director);
	$noc_d = esc_attr($project->noc_date);
	$noc_n = esc_attr($project->noc_no);
	$addr = esc_attr($project->address);
	$status = esc_attr($project->status);
	$id = $project->id;
	
	
		$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = esc_attr($types->type_name);

?>
<div id="single_project">
<h1>GDA Project</h1>

<table> 

<tr>
<td>Project Name</td><td> <?php echo $name; ?></td>
</tr>

<tr>
<td>Type of Scheme</td><td> <?php echo $type; ?></td>
</tr>

<tr>
<td>Area in Acre</td><td> <?php echo $area; ?></td>
</tr>

<tr>
<td>Location (Mouza)</td><td> <?php echo $loc; ?></td>
</tr>

<tr>
<td>N.O.C Date</td><td> <?php echo $noc_d; ?></td>
</tr>

<tr>
<td>N.O.C No.</td><td> <?php echo $noc_n; ?></td>
</tr>

<tr>
<td>Director / Owner</td><td> <?php echo $director; ?></td>
</tr>

<tr>
<td>Address</td><td> <?php echo $addr; ?></td>
</tr>

<tr>
<td>Status</td><td> <?php echo $status; ?></td>
</tr>

</table>
</div>

<?php

}
	
}
	
	
	
	/**
 * Adds Foo_Widget widget.
 */
class gwadar_gdap_gda_projects_widget extends WP_Widget {

	/**
	 * Register widget with WordPress.
	 */
	function __construct() {
		parent::__construct(
			'gda_projects', // Base ID
			__( 'GDA Projects', 'title' ), // Name
			array( 'description' => __( 'Display GDA projects in Sidebars.', 'desc' ), ) // Args
		);
	}

	/**
	 * Front-end display of widget.
	 *
	 * @see WP_Widget::widget()
	 *
	 * @param array $args     Widget arguments.
	 * @param array $instance Saved values from database.
	 */
	public function widget( $args, $instance ) {
		echo $args['before_widget'];
		if ( ! empty( $instance['title'] ) ) {
			echo $args['before_title'] . apply_filters( 'widget_title', $instance['title'] ). $args['after_title'];
		}
	
		
		$atts['num'] .= $instance['num'];
		$atts['sort'] .= $instance['sort'];

		gwadar_gdap_gda_project_widget($atts);
		echo $args['after_widget'];
	}

	/**
	 * Back-end widget form.
	 *
	 * @see WP_Widget::form()
	 *
	 * @param array $instance Previously saved values from database.
	 */
	public function form( $instance ) {
		$title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'GDA Project', 'text_domain' );
		$num = ! empty( $instance['num'] ) ? $instance['num'] : __( '5', 'text_domain' );
		$sort = ! empty( $instance['sort'] ) ? $instance['sort'] : __( 'latest', 'text_domain' );

		?>
		<p>
		<label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php _e( 'Title:' ); ?></label> 
		<input class="widefat" id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">

		<label for="<?php echo $this->get_field_id( 'num' ); ?>"><?php _e( 'Number of Projects:' ); ?></label> 
		<input class="widefat" id="<?php echo $this->get_field_id( 'num' ); ?>" name="<?php echo $this->get_field_name( 'num' ); ?>" type="text" value="<?php echo esc_attr( $num ); ?>">


		<label for="<?php echo $this->get_field_id( 'sort' ); ?>"><?php _e( 'Sort By (latest OR oldest):' ); ?></label> 
		<input class="widefat" id="<?php echo $this->get_field_id( 'sort' ); ?>" name="<?php echo $this->get_field_name( 'sort' ); ?>" type="text" value="<?php echo esc_attr( $sort ); ?>">


		</p>
		<?php 
	}

	/**
	 * Sanitize widget form values as they are saved.
	 *
	 * @see WP_Widget::update()
	 *
	 * @param array $new_instance Values just sent to be saved.
	 * @param array $old_instance Previously saved values from database.
	 *
	 * @return array Updated safe values to be saved.
	 */
	public function update( $new_instance, $old_instance ) {
		$instance = array();
		$instance['title'] = ( ! empty( $new_instance['title'] ) ) ? strip_tags( $new_instance['title'] ) : '';
		$instance['num'] = ( ! empty( $new_instance['num'] ) ) ? strip_tags( $new_instance['num'] ) : '';
		$instance['sort'] = ( ! empty( $new_instance['sort'] ) ) ? strip_tags( $new_instance['sort'] ) : '';
		return $instance;
	}

} // class Foo_Widget

function gwadar_gdap_gda_project_widget($atts)
{
	$a = shortcode_atts( array(
        'num' => 'num',
		'sort' => 'sort'
    ), $atts );

global $wpdb;


if(isset($atts['sort']) == 'oldest')
{
$sorting = 'ASC'; 	
}
else
{
$sorting = 'DESC'; 	
	
}

if(empty($atts['num']))
{
	$numb_records = 5;
	
}
else
{
	

$numb_records = $atts['num'];

}



$projects = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'gdaprojects order by id '. $sorting.' limit '.$numb_records
);


foreach($projects as $project)
{
	$name = esc_attr($project->project_name);
	$id = $project->id;


	?>
    
    <h4> <a href="<?php echo home_url(); ?>/gda-project-detail?id=<?php echo $id; ?>"><?php echo $name; ?></a></h4>
    
    <?php
		
}

?>
<h5 align="right"> <a href="<?php echo home_url(); ?>/all-gda-project">View all Projects</a></h5>
<?php
	
}



function gwadar_gdap_gda_property_shortcode($atts)
{
	
	$a = shortcode_atts( array(
        'id' => 'id',
		'type' => 'type',
		'limit' => 'limit'
    ), $atts );

global $wpdb;


?>
<style>
<?php include 'frontend.css'; ?>
</style>


<?php

if(!empty($atts['id']))
{
	$property = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . "hot_properties where id=".$atts['id']
);

}



if(empty($atts['id']) && empty($atts['limit']) )
{

if(!empty($atts['type']))
{
	$properties = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'hot_properties where type="'.$a['type'].'" order by update_dt DESC'
);
}



if(empty($atts['type']))
{
	$properties = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'hot_properties order by update_dt DESC'
);
}


}	


if(empty($atts['id']) && !empty($atts['limit']) )
{

if(!empty($atts['type']))
{
	$properties = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'hot_properties where type="'.$a['type'].'" order by update_dt DESC limit '.$atts['limit']
);
}



if(empty($atts['type']))
{
	$properties = $wpdb->get_results( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'hot_properties order by update_dt DESC limit '.$atts['limit']
);
}

}	

?>
    

<div id="all-gda-projects">
<h1>All Hot Properties<h1>
<h2 align="center"><?php echo $msg; ?></h2>
<table> 

<tr>
<th>Location</th><th>Type of Scheme</th><th>Unit</th><th>Start Rate</th><th>End Rate</th><th>Updated On</th><th>Action</th>
 </tr>


<?php

foreach ( $properties as $property ) 
{

	$location = esc_attr($property->location);
 	$type = esc_attr($property->type);
	$unit_v = esc_attr($property->unit_v);
	$unit_s = esc_attr($property->unit_s);
	$start_rate = esc_attr($property->start_rate);
	$end_rate = esc_attr($property->end_rate);
	$update_dt = esc_attr($property->update_dt);
	$id = $property->id;


	$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = $types->type_name;
	
		$units = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'unit_property where id='.$unit_v
	);

	$unit_v = $units->name;



?>
<tr>
<td><?php echo $location; ?></td><td><?php echo $type; ?></td><td><?php echo $unit_s.' '.$unit_v; ?></td><td><?php echo $start_rate.' PKR'; ?></td><td><?php echo $end_rate.' PKR'; ?></td><td><?php echo $update_dt; ?></td><td><a href="<?php echo home_url(); ?>/hot-property-detail?id=<?php echo $id; ?>">View</a></td>

</tr>
<?php
}
?>
</table>

</div>
<?php







if(!empty($atts['id']))
{
	$location = esc_attr($property->location);
 	$type = esc_attr($property->type);
	$unit_v = esc_attr($property->unit_v);
	$unit_s = esc_attr($property->unit_s);
	$start_rate = esc_attr($property->start_rate);
	$end_rate = esc_attr($property->end_rate);
	$update_dt = esc_attr($property->update_dt);
	$id = $property->id;
	
	
		$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = $types->type_name;
	
		$units = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'unit_property where id='.$unit_v
	);

	$unit_v = $units->name;


?>
<div id="single_project">
<h1>Hot Property</h1>

<table> 

<tr>
<td>Location</td><td> <?php echo $location; ?></td>
</tr>

<tr>
<td>Type of Scheme</td><td> <?php echo $type; ?></td>
</tr>

<tr>
<td>Area </td><td> <?php echo $unit_s.' '.$unit_v ; ?></td>
</tr>

<tr>
<td>Start Rate</td><td> <?php echo $start_rate.' PKR'; ?></td>
</tr>

<tr>
<td>End Rate</td><td> <?php echo $end_rate.' PKR'; ?></td>
</tr>

<tr>
<td>Last Updated On	</td><td> <?php echo $update_dt; ?></td>
</tr>

</table>
</div>

<?php

}
	
}	
function gwadar_gdap_gda_property_page() {

global $wpdb;

	?>
<style>
<?php include 'frontend.css'; ?>
</style>


<?php

	$id = $_GET['id'];
	
	if(!empty($id))
	{
		$property = $wpdb->get_row( 
		"
		SELECT * 
		FROM ".$wpdb->prefix . "hot_properties where id=".$id
		);
	
	}
	
	$location = esc_attr($property->location);
 	$type = esc_attr($property->type);
	$unit_v = esc_attr($property->unit_v);
	$unit_s = esc_attr($property->unit_s);
	$start_rate = esc_attr($property->start_rate);
	$end_rate = esc_attr($property->end_rate);
	$update_dt = esc_attr($property->update_dt);
	$id = $property->id;
	
	
		$types = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'project_types where id='.$type
	);

	$type = esc_attr($types->type_name);
	
		$units = $wpdb->get_row( 
	"
	SELECT * 
	FROM ".$wpdb->prefix . 'unit_property where id='.$unit_v
	);

	$unit_v = esc_attr($units->name);


?>
<div id="single_project">
<h1>Hot Property</h1>

<h5 align="right"><a href="<?php echo home_url(); ?>/all-hot-properties">View all Properties</a></h5>

<table> 

<tr>
<td>Location</td><td> <?php echo $location; ?></td>
</tr>

<tr>
<td>Type of Scheme</td><td> <?php echo $type; ?></td>
</tr>

<tr>
<td>Area </td><td> <?php echo $unit_s.' '.$unit_v; ?></td>
</tr>

<tr>
<td>Start Rate</td><td> <?php echo $start_rate.' PKR'; ?></td>
</tr>

<tr>
<td>End Rate</td><td> <?php echo $end_rate.' PKR'; ?></td>
</tr>

<tr>
<td>Last Updated On	</td><td> <?php echo $update_dt; ?></td>
</tr>

</table>
</div>

<?php

	
}








function gwadar_gdap_about_plugin()
{
	?>
    <h1>About GDA Projects</h1>
    For any queries contact us @ support@xpertsol.org<br />
 We would appreciate if you report any bugs or send us improvement suggestions.
<br />
    
    <h2>How to Use ?</h2>
    <p>
    <h2>GDA Approved Projects</h2>
    1. You can add a shortcode [gda_project]: supports three attributes id, type, status <br />
    e.g <br />
    - [gda_project] : It shows all the projects. <br />
    - [gda_project id=1] : It shows the specific project against ID. <br />
	- [gda_project type=2] : Use any Project Type ID.  It will show the speccific type of projects.<br />
	- [gda_project status=Suspended] : It shows all the suspended projects. You can use all status (Case Sensitive) you mentioned while saving the projects. <br />
	- You can also use type and status attritube together.
   <br />
    - You can also add a widget from Appearence > Widgets to add widget in any sidebar. <br />
	- Widget support number of projects and sorting from latest to oldest or the other way around.
    </p>
    <br />


    <?php
	
	
}



function gwadar_gdap_about_plugin_hot()
{
	?>
    <h1>About Hot Properties and Rates</h1>
    For any queries contact us @ support@xpertsol.org<br />
 We would appreciate if you report any bugs or send us improvement suggestions.
<br />
    
    <h2>How to Use ?</h2>
    <p>
    <h2>Hot Properties and Rates</h2>
    1. You can add a shortcode [gda_property]: supports three attributes id, type, limit <br />
    e.g <br />
    - [gda_property] : It shows all the hot properties. <br />
    - [gda_property id=1] : It shows the specific hot property against ID. <br />
	- [gda_property type=2] : Use any Project Type ID. It will show the speccific type of hot properties. <br />
	- [gda_property limit=2] : It shows only two hot properties. You can set any number according to your need. <br />
	- You can also use type and limit attritube together.
    </p>

    <?php
	
	
}
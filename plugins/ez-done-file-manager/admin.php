<?php
/*
Author: MS / Marius Schmitz / FD Frank Duran
Author URI: https://ez-done.com
*/

defined('ABSPATH') or die("");
if (is_admin()) {
ini_set('post_max_size', '500048576M');
ini_set('upload_max_filesize', '500048576M');

class ezdoneAdmin {
	const PLUGIN_NAME = 'EZdoneFileManager';
public function __construct() {
    add_action('admin_menu', array($this, 'ezdone_adminMenuInit'));
    wp_enqueue_script('EZ_loader', plugins_url('/js/basic.min.js',__FILE__) , array('jquery'), '1.0', true);
    wp_register_style('treecss', plugins_url('/css/tree.css', __FILE__) );
    wp_enqueue_style('treecss');
    ezdone_set_js_var();
    wp_enqueue_script('media_file_manager', plugins_url('/js/basicc.min.js',__FILE__) , array('jquery'), '1.0', true);
    wp_enqueue_script('tree', plugins_url('/js/tree.min.js', __FILE__) , array('jquery'), '1.0', true);
    wp_enqueue_script('spsmodal', plugins_url('/js/smpmodal.min.js',__FILE__) , array('jquery'), '1.0', true);
    wp_enqueue_script( 'jquery-effects-core' );
    wp_enqueue_script( 'jquery-ui-dialog' ); 
    wp_enqueue_style( 'wp-jquery-ui-dialog' );
} 
        
public function ezdone_adminMenuInit() {
  add_menu_page(self::PLUGIN_NAME, 'EZ-done File manager', 'manage_options', self::PLUGIN_NAME .'_asdedit',  array($this, 'ezdone_adminOptions'),  plugins_url('/assets/',__FILE__).'thumbnail-filemanager.png');
}       
   
    public function ezdone_adminOptions() {
                ?>
<div style='background-color: #FFF;padding:10px;'>
		<img style="max-width: 200px;height: auto;" src="<?php echo plugins_url('/assets/EZ_done_Logo.png',__FILE__)?>" ><h1>
              <?php echo "EZ-done BV (c) 2018 EZ-done File Manager" ?></h1><p>
                <button id='open-dialog' class="open-dialog ez_done_noInsert"><?php _e( 'Start EZ-done File Manager', 'ezdonefilemanager' );?></button> </br></br>   
                <p>Get acquainted with the EZ-done File Manager and organize your own Media Library.<br>
                It is integrated in WordPress and can be used within most plug-ins and themes.<br>
                The EZ-done File Manager is free for you to download via the WordPress Repository and to discover how easy it is to organize your files.<br>
                With free version you will only get security updates. </br>If you want more functionalities and features you can purchase lifetime updates for your EZ-done File Manager for just one-off price of  <strong>€7.95.</strong>  </br></br><h2>Make it easy, get it done, get your lifetime updates NOW!</h2>
                </br>
                </br><strong style="font-size: 20px;"><a href="https://ez-done.com/product/filemanager/" target="_blanck"> Order here for just <strong>€7.95</strong> the lifetime updates with future features for your EZ-done File Manager:</br> 
                </br></br><img style="max-width: 300px;height: auto;" src="<?php echo plugins_url('/assets/EZ-done-Filemanager.png',__FILE__)?>" ></a></strong>
                  <h2>Just for You, lifetime updates for EZ-done File Manager</h2>
                  Not only will you receive security updates, but also new features, like extended functions and different color themes. Follow us on social media and keep up to date for future updates.
                    <ul> 
                     <li> - Security updates</li>
                     <li> - New features added each update</li>
                     <li> - Add file to your WordPress Media Library </li>
                     <li> - Multiple color themes added</li>
                    </ul> 
                </div>             
                 
 <?php 
    }

public function editOptions() {}
}

add_action( 'wp_ajax_nopriv_post_ezdone_file_manager', 'post_ezdone_file_manager' );
add_action( 'wp_ajax_post_ezdone_file_manager', 'post_ezdone_file_manager' );
}

function ezdone_set_js_var() {
  $translation_array = array( 'plugin_directory_uri' => plugins_url('/assets',__FILE__));
  wp_localize_script( 'jquery', 'ezdone_data', $translation_array );
}
add_action('wp_enqueue_scripts','ezdone_set_js_var');

function ezdone_remove_dir($dir) {
    foreach(glob($dir . '/*') as $file) {
        if(is_dir($file))
            ezdone_remove_dir($file);
        else
            unlink($file);
    }
    rmdir($dir);
}

function ezdone_scan_dir()
{
$upload_dir   = wp_upload_dir();    
$file_dir = $upload_dir['basedir'] . '/assets/images'; 
 if(!file_exists($file_dir))
     wp_mkdir_p($file_dir);
} 

function ezdone_get_filelist($dir, $recurse, $depth) 
{
$MSiteLOC=get_site_url();
$MSiteMARK=getenv("DOCUMENT_ROOT");
$dir=str_ireplace(WP_CONTENT_DIR,'../wp-content',$dir);

  if ($MSiteLOC)
  {   
  $invisibleFileNames = array(".", "..", ".htaccess", ".htpasswd", ".php", ".min.js",".tpl",".cgi",".css");
  $retval = array();
  if(substr($dir, -1) != "/") $dir .= "/"; 
  $d = @dir($dir) ;
 while(false !== ($entry = $d->read())) {
 if($entry[0] == ".") continue;
 if(is_dir("$dir$entry")) {
     $extension = strtolower (end(explode('.', $entry)));
         if(!in_array('.'.$extension, $invisibleFileNames)) {
         $Mydir=str_ireplace($MSiteMARK,'',$dir);
         $Mydir=str_replace('../../','..',$Mydir);
         $Mydir=str_replace('....','..',$Mydir);
         $retval[] = array($entry,"$Mydir$entry/",  filetype("$dir$entry"), 0, filemtime("$dir$entry"),$extension,'0',$MSiteLOC,0,'closed', $Mydir);
         }  
 if($recurse && is_readable("$dir$entry/")) 
      { 
 if($depth === false) 
     { 
     $retval = array_merge($retval, ezdone_get_filelist("$dir$entry/", true)); 
     } 
     elseif($depth > 0) 
         { 
         $retval = array_merge($retval, ezdone_get_filelist("$dir$entry/", true, $depth-1)); 
         } 
         } 
         } 
         elseif(is_readable("$dir$entry"))
  {
     $extension = strtolower (end(explode('.', $entry)));
         if(!in_array('.'.$extension, $invisibleFileNames)) {
         $Mydir=str_ireplace($MSiteMARK,'',$dir);
         $Mydir=str_replace('../../','..',$Mydir);
         $Mydir=str_replace('....','..',$Mydir);
         $newdir=str_replace('../../','',$dir).$entry;
   $retval[] = array( $entry,"$newdir", mime_content_type("$dir$entry"), filesize("$dir$entry"), filemtime("$dir$entry"),$extension,'1',$MSiteLOC, 0,'closed', $Mydir);   
           }
  }    
  }
 $d->close(); 
 return $retval;
  }
 else return '';
}

function ezdone_load_loaderscript($hook) {
$handle = 'EZ_loader';
$list = 'enqueued';
if (wp_script_is( $handle, $list )) {
    return;    
}
else    
{ 
    wp_enqueue_script('EZ_loader', plugins_url('/js/basic.min.js',__FILE__) , array('jquery'), '1.0', true);
}    
}
add_action( 'admin_enqueue_scripts', 'ezdone_load_loaderscript' );

function ezdone_include_filemanager_js_file() {
    global $post;    
    wp_register_style('treecss', plugins_url('/css/tree.css', __FILE__) );
    wp_enqueue_style('treecss');
    wp_enqueue_script('media_file_manager', plugins_url('/js/basicc.min.js',__FILE__) , array('jquery'), '1.0', true);
    wp_enqueue_script('tree', plugins_url('/js/tree.min.js', __FILE__) , array('jquery'), '1.0', true);
    wp_enqueue_script('spsmodal', plugins_url('/js/smpmodal.min.js',__FILE__) , array('jquery'), '1.0', true);
    wp_enqueue_script( 'jquery-effects-core' );
    wp_enqueue_script( 'jquery-ui-dialog' ); 
    wp_enqueue_style( 'wp-jquery-ui-dialog' );
    wp_localize_script('media_file_manager', 'my_script_vars', array('EZ_done_postID' => $post->ID));
}
add_action('wp_enqueue_media', 'ezdone_include_filemanager_js_file');

function add_my_media_button() {
    
    echo '<a style="display:none;" href="#" id="open-dialog" class="button open-dialog">EZ-done file manager</a>';
}
add_action('media_buttons', 'add_my_media_button');

function ezdone_media_upload_tabs_filter($tabs) {
        $newtab = array('ell_insert_gmap_tab' => __('EZ-done File Manager','insertgmap'));
        return array_merge($tabs,$newtab);
}
add_filter('media_upload_tabs', 'ezdone_media_upload_tabs_filter');

function ezdone_media_upload_ell_gmap_tab() {
                global $post; 
                wp_register_style('treecss', plugins_url('/css/tree.css', __FILE__) );
                wp_enqueue_style('treecss');
                wp_enqueue_script('media_file_manager', plugins_url('/js/basicc.min.js',__FILE__) , array('jquery'), '1.0', true);
                wp_enqueue_script( 'jquery-effects-core' );
                wp_enqueue_script( 'jquery-ui-dialog' ); 
                wp_enqueue_style( 'wp-jquery-ui-dialog' );
                wp_enqueue_script('tree', plugins_url('/js/tree.min.js',__FILE__) , array('jquery'), '1.0', true);
                wp_enqueue_script('spsmodal', plugins_url('/js/smpmodal.min.js',__FILE__) , array('jquery'), '1.0', true);
                wp_localize_script('media_file_manager', 'my_script_vars', array('EZ_done_postID' => '397'));

    return wp_iframe('ezdone_media_upload_ell_gmap_form', $errors );
}
add_action('media_upload_ell_insert_gmap_tab', 'ezdone_media_upload_ell_gmap_tab');

function ezdone_media_upload_ell_gmap_form() {
    ?>
    <h2>Loading directories, please WAIT.</h2>
    <div  style="z-index:9999999;display:none;overflow:hidden;width:100%;" id="myFormContainer2" title="<?php _e( 'EZ-done FileManager tool', 'ezdonefilemanager' )?>">
    <script>
    jQuery(document).ready(function(jQuery) {    
    ASDShowFileDialog(1,0,0);
    }); 
    </script>
<?php
}

function ezdone_get_attachment_id_from_url($image_url) {
    global $wpdb;
    $site_url=get_site_url();
    $image_url =  str_replace('..',$site_url, $image_url);
    $attachment = $wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE $wpdb->posts.guid='$image_url'" )); 
    return $attachment[0]; 
}

function post_ezdone_file_manager() {
        if (is_admin())
        {
    $Myinfo = intval($_REQUEST['file_man_id']);
    
if ($Myinfo==9)
{
$filename=filter_input(INPUT_GET, 'Fullfilename', FILTER_SANITIZE_STRING);
$parent_post_id = intval($_REQUEST['postlink']);
$filetype = wp_check_filetype( basename( $filename ), null );
$wp_upload_dir = wp_upload_dir();
$site_url=get_site_url();
$filename =  str_replace('..',$site_url, $filename);
$attachment = array(
	'guid'           => $filename, 
	'post_mime_type' => $filetype['type'],
	'post_title'     => preg_replace( '/\.[^.]+$/', '', basename( $filename ) ),
	'post_content'   => '',
	'post_status'    => 'inherit'
);

if (ezdone_get_attachment_id_from_url($filename))
{
$attach_id = ezdone_get_attachment_id_from_url( $filename );
set_post_thumbnail( $parent_post_id, $attach_id );    
}        
else{
$attach_id = wp_insert_attachment( $attachment, $filename, $parent_post_id );
$attach_data = wp_generate_attachment_metadata( $attach_id, $filename );
wp_update_attachment_metadata( $attach_id, $attach_data );
set_post_thumbnail( $parent_post_id, $attach_id );
}
die();    
}    

if ($Myinfo==10)
{
$filename=filter_input(INPUT_GET, 'Fullfilename', FILTER_SANITIZE_STRING);
$parent_post_id = intval($_REQUEST['postlink']);
$filetype = wp_check_filetype( basename( $filename ), null );
$wp_upload_dir = wp_upload_dir();
$site_url=get_site_url();
$filename =  str_replace('..',$site_url, $filename);
$attachment = array(
	'guid'           => $filename, 
	'post_mime_type' => $filetype['type'],
	'post_title'     => preg_replace( '/\.[^.]+$/', '', basename( $filename ) ),
	'post_content'   => '',
	'post_status'    => 'inherit'
);

if (ezdone_get_attachment_id_from_url($filename))
{
$attach_id = ezdone_get_attachment_id_from_url( $filename );
set_post_thumbnail( $parent_post_id, $attach_id );    
}        
else{
$attach_id = wp_insert_attachment( $attachment, $filename, $parent_post_id );
$attach_data = wp_generate_attachment_metadata( $attach_id, $filename );
wp_update_attachment_metadata( $attach_id, $attach_data );
set_post_thumbnail( $parent_post_id, $attach_id );
}
die();    
}    
    
if($Myinfo==4)// get dir
{   
ezdone_scan_dir();
$upload_dir   = wp_upload_dir();
$Dirname=$upload_dir['basedir'];
$result =ezdone_get_filelist($Dirname, true, 30);
$ToReturn=json_encode($result);
echo $ToReturn;
die();
} 

if($Myinfo==5) // create dir (only in upload/assets)
{   
$ASD_key=filter_input(INPUT_GET, 'dirloc', FILTER_SANITIZE_SPECIAL_CHARS);
$ASD_dir=filter_input(INPUT_GET, 'dirname', FILTER_SANITIZE_SPECIAL_CHARS);
$upload_dir   = wp_upload_dir();
$Dirname=$upload_dir['basedir'] . '/'.$ASD_key.$ASD_dir;

if( ! file_exists( $Dirname ))
{
wp_mkdir_p($Dirname);
} 
else echo "-1";    
die();
}

if($Myinfo==6) // delete dir (only in assets)
{ 
$sourceDir=filter_input(INPUT_GET, 'dirloc', FILTER_SANITIZE_SPECIAL_CHARS);
$ASD_dir=filter_input(INPUT_GET, 'dirname', FILTER_SANITIZE_SPECIAL_CHARS);
$upload_dir   = wp_upload_dir();
$Dirname=$upload_dir['basedir'] . '/'.$ASD_dir;
 if( file_exists( $Dirname ))
 {
  ezdone_remove_dir($Dirname);
  echo $sourceDir;
 } 
 else echo '-1';
 die();
}

if($Myinfo==7) // delete file (only in assets)
{   
$ASD_dir=filter_input(INPUT_GET, 'dirname', FILTER_SANITIZE_SPECIAL_CHARS);
$upload_dir   = wp_upload_dir();
$Filename=$upload_dir['basedir'] . '/'.$ASD_dir;
 if( file_exists( $Filename ))
 {
  $fh = fopen($Filename, 'r');
  if ($fh) {
  fclose($fh);
  unlink($Filename);
  }
  else
  {   
      echo '-1';
  }
 }
  else
  {   
      echo '-1';
  }
  die();
 }

if($Myinfo==8) // upload files (only in assets)
{   
$allowedExtensions = array("txt","doc","docx","zip","arj","tar","tgz","gz","pdf","flv","jpg","jpeg","gif","png","ico","mp4","webm","ogg","3gp","ogv"); 
$MDP_target = filter_var($_REQUEST['ftarget'], FILTER_SANITIZE_STRING);

$upload_dir   = wp_upload_dir();
$AddDir=$upload_dir['basedir'] ."/".$MDP_target;
$ExtraDir=$upload_dir['baseurl'] ."/".$MDP_target;
$ExtraDir=str_ireplace('..','',$ExtraDir);
$upload_dir   = wp_upload_dir();
$Dirname=$upload_dir['baseurl'];
$ExtraDir=str_ireplace($Dirname,'/wp-content/uploads',$ExtraDir);
$max_file_size = 500048576; 

for( $i = 0; $i < count( $_FILES ); $i++ ) {
if($_FILES["file"]["size"]<$max_file_size)
{
$Fstart=$_REQUEST['fileno'];

if (in_array(end(explode(".",strtolower(sanitize_file_name($_FILES[ 'file' ]['name'])))),$allowedExtensions))
{       
  $_FILES[ 'file' ]['name']= str_replace(' ', '_', sanitize_file_name($_FILES[ 'file' ]['name']));    
  $DirFNname=$AddDir . sanitize_file_name($_FILES[ 'file' ]['name']);
  $fh = fopen($DirFNname, 'r');
  if ($fh) {
            fclose($fh);    
            echo "<div id=\"error".$Fstart."\">Status: ".sanitize_file_name($_FILES[ 'file' ]['name'])." (Error: file allready on server.) </div>";    
           }     
 else { 
	$tmp_filepath = $_FILES[ 'file' ]['tmp_name'];
	if ( $tmp_filepath != "" ) 
                {
		$target = $AddDir . sanitize_file_name($_FILES[ 'file' ]['name']);
		if( move_uploaded_file( $tmp_filepath, $target) ) {
   		echo "<div id=\"fileinfo".$Fstart."\" asdfilename=\"".sanitize_file_name($_FILES[ 'file' ]['name'])."\" asdloc=\"$ExtraDir\" >Uploaded - " . sanitize_file_name($_FILES[ 'file' ]['name']) . "</div>";
		}
	        } 
                else {
		      echo "<div id=\"error".$Fstart."\">Status: ". display_error( $_FILES[ 'file' ]['error'] ) .  "</div>";
	             }
      }            
}
else
               echo "<div id=\"error".$Fstart."\">Status: ".sanitize_file_name($_FILES[ 'file' ]['name'])." (Error: not allowed file type.) </div>";    
}
else
                echo( "<div id=\"error".$Fstart."\">Status: ".sanitize_file_name($_FILES[ 'file' ]['name'])." (Error: file to BIG.) </div>");    
}
die();
}
}
else
{    
die();
}
}
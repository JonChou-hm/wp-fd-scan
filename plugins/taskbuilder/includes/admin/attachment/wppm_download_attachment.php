<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;
global $wpdb;
global $wp_filesystem;
if ( ! function_exists( 'WP_Filesystem' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}
WP_Filesystem();
$upload_dir   = wp_upload_dir();
$attach_id = (int) $attach_id;
$attachment = $wpdb->get_row(
    $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}wppm_attachments WHERE id = %d",
        $attach_id
    )
);
if ( ! $attachment ) {
    wp_die( esc_html__( 'Invalid attachment.', 'taskbuilder' ) );
}

if ( ! is_user_logged_in() ) {
    // Links in emails are often opened while logged out: log in first, then come back here.
    $wppm_download_args = array();
    foreach ( array( 'wppm_attachment', 'tid', 'tac', 'pid', 'pac' ) as $wppm_key ) {
        if ( isset( $_GET[ $wppm_key ] ) ) {
            $wppm_download_args[ $wppm_key ] = rawurlencode( sanitize_text_field( wp_unslash( $_GET[ $wppm_key ] ) ) );
        }
    }
    $wppm_download_link = add_query_arg( $wppm_download_args, home_url( '/' ) );
    wp_safe_redirect( wp_login_url( $wppm_download_link ) );
    exit;
}
if ( ! current_user_can( 'read' ) ) {
    wp_die( esc_html__( 'Unauthorized access.', 'taskbuilder' ) );
}

$date_created = $attachment->date_created;
$timestamp = strtotime( $attachment->date_created );
if ( ! $timestamp ) {
    wp_die( esc_html__( 'Invalid file date.', 'taskbuilder' ) );
}
$time  = strtotime($date_created);
$month = wp_date("m",$time);
$year  = wp_date("Y",$time);
$findStr = ".txt";
$filepath = "";
$attachment_name = sanitize_file_name($attachment->name);
$attach_file_name = sanitize_file_name($attachment->file_name);
$filepath = $attachment->file_path;
//$file_contents = $wp_filesystem->get_contents( $filepath );
while ( ob_get_level() ) {
    ob_end_clean();
}
$filepath = wp_normalize_path($attachment->file_path);
$base_dir = wp_normalize_path(trailingslashit($upload_dir['basedir']) . 'wppm/');

if (
    empty($filepath) ||
    !file_exists($filepath) ||
    strpos($filepath, $base_dir) !== 0
) {
    wp_die(esc_html__('File not found.', 'taskbuilder'));
}
$file_contents = $wp_filesystem->get_contents($filepath);
//Turn off output buffering
if (ob_get_level()) ob_end_clean();
if( !file_exists($filepath)) return;
  $mime_type = wp_check_filetype($filepath);
  $content_type = ! empty( $mime_type['type'] )
    ? $mime_type['type']
    : 'application/octet-stream';
  header('Content-Type: ' . $content_type);
// Check whether attachment is of image type
if($attachment->is_image){
  if(ob_get_length() > 0) {
    ob_clean();
  }
  //readfile( $filepath );
  echo $file_contents;
  exit;
}
header('Content-Description: File Transfer');
header('Cache-Control: public');
header("Content-Transfer-Encoding: binary");
header("Content-Disposition: attachment;filename=".($attach_file_name));
header('Content-Length: '.filesize($filepath));
if (ob_get_length()) ob_clean();
flush();
//readfile($filepath);
echo $file_contents;   
exit;
?>

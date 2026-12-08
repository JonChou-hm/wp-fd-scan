<?php
/**
 * Plugin Name: Prajesh FAQ Organizer
 * Description: Choose, arrange and reuse FAQs on each page through a visual selector and one shortcode.
 * Version: 0.2.9
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Prajesh Ganatra
 * Author URI: https://www.prajeshganatra.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Domain Path: /languages
 * Text Domain: prajesh-faq-organizer
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/cache-awareness.php';
final class PGFAQ_Plugin {
 const TYPE = 'pgfaq_item';
 const META = '_pgfaq_selection';
 public static function init() {
  add_action( 'init', array( __CLASS__, 'register' ) );
  add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
  add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
  add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
  add_action( 'deleted_post', array( __CLASS__, 'invalidate' ) );
  add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
  add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
  add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_assets' ) );
  add_action( 'wp_ajax_pgfaq_search', array( __CLASS__, 'search' ) );
  add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
  add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
  add_shortcode( 'pg_faqs', array( __CLASS__, 'render' ) );
 }
 public static function register() {
  register_post_type( self::TYPE, array(
   'labels' => array( 'name' => __( 'FAQs', 'prajesh-faq-organizer' ), 'singular_name' => __( 'FAQ', 'prajesh-faq-organizer' ), 'add_new_item' => __( 'Add FAQ', 'prajesh-faq-organizer' ), 'edit_item' => __( 'Edit FAQ', 'prajesh-faq-organizer' ) ),
   'public' => false, 'show_ui' => true, 'show_in_rest' => true, 'menu_icon' => 'dashicons-editor-help',
   'supports' => array( 'title', 'editor', 'revisions' ), 'map_meta_cap' => true,
  ) );
  register_taxonomy( 'pgfaq_category', self::TYPE, array( 'label' => __( 'FAQ categories', 'prajesh-faq-organizer' ), 'public' => false, 'show_ui' => true, 'show_in_rest' => true, 'hierarchical' => true ) );
 }
 public static function hosts() {
  return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', self::TYPE ) ) );
 }
 public static function menu() {
  add_submenu_page( 'edit.php?post_type=' . self::TYPE, __( 'FAQ library', 'prajesh-faq-organizer' ), __( 'Visual library', 'prajesh-faq-organizer' ), 'edit_posts', 'pgfaq-library', array( __CLASS__, 'library' ) );
  // Make the visual library the first FAQ destination while keeping native editing screens.
  global $submenu;
  $parent = 'edit.php?post_type=' . self::TYPE;
  if ( isset( $submenu[ $parent ] ) ) {
   foreach ( $submenu[ $parent ] as $key => $item ) {
    if ( 'pgfaq-library' === $item[2] ) { unset( $submenu[ $parent ][ $key ] ); array_unshift( $submenu[ $parent ], $item ); break; }
   }
  }
 }
 public static function config( $id ) {
  $v = get_post_meta( $id, self::META, true );
  return array( 'all' => ! is_array( $v ) || ! empty( $v['all'] ), 'ids' => is_array( $v ) ? array_values( array_unique( array_map( 'absint', $v['ids'] ?? array() ) ) ) : array() );
 }
 public static function boxes() {
  foreach ( self::hosts() as $type ) {
   add_meta_box( 'pgfaq-page', __( 'FAQs for this page', 'prajesh-faq-organizer' ), array( __CLASS__, 'box' ), $type, 'normal', 'default', array( '__block_editor_compatible_meta_box' => true ) );
  }
  add_meta_box( 'pgfaq-usage', __( 'Where this FAQ appears', 'prajesh-faq-organizer' ), array( __CLASS__, 'usage_box' ), self::TYPE, 'normal' );
 }
 public static function box( $post ) {
  wp_nonce_field( 'pgfaq_save', 'pgfaq_nonce' );
  $config = self::config( $post->ID );
  $config['postId'] = $post->ID;
  $config['selected'] = array();
  foreach ( $config['ids'] as $id ) {
   $p = get_post( $id );
   $config['selected'][] = array( 'id' => $id, 'title' => $p && self::TYPE === $p->post_type ? $p->post_title : __( 'Missing FAQ', 'prajesh-faq-organizer' ), 'status' => $p ? $p->post_status : 'missing', 'available' => $p && self::TYPE === $p->post_type && 'publish' === $p->post_status && '' === $p->post_password );
  }
  echo '<div class="pgfaq-root" data-mode="selector" data-config="' . esc_attr( wp_json_encode( $config ) ) . '"></div>';
  echo '<noscript>' . esc_html__( 'Enable JavaScript to configure FAQs. Existing selections will be retained.', 'prajesh-faq-organizer' ) . '</noscript>';
 }
 public static function invalidate() { delete_transient( 'pgfaq_usage_v1' ); }
 public static function save( $id, $post ) {
  if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) { return; }
  self::invalidate();
  if ( ! in_array( $post->post_type, self::hosts(), true ) || ! current_user_can( 'edit_post', $id ) ) { return; }
  if ( ! isset( $_POST['pgfaq_nonce'], $_POST['pgfaq_present'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pgfaq_nonce'] ) ), 'pgfaq_save' ) ) { return; }
  $raw = isset( $_POST['pgfaq_ids'] ) && is_string( $_POST['pgfaq_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['pgfaq_ids'] ) ) : '';
  $ids = array_values( array_filter( array_unique( array_map( 'absint', explode( ',', $raw ) ) ), function ( $faq ) { return self::TYPE === get_post_type( $faq ) && current_user_can( 'edit_post', $faq ); } ) );
  update_post_meta( $id, self::META, array( 'all' => isset( $_POST['pgfaq_all'] ) && '1' === $_POST['pgfaq_all'], 'ids' => $ids ) );
 }
 public static function has_placement( $content ) {
  if ( ! has_shortcode( $content, 'pg_faqs' ) ) { return false; }
  preg_match_all( '/' . get_shortcode_regex( array( 'pg_faqs' ) ) . '/s', $content, $matches, PREG_SET_ORDER );
  foreach ( $matches as $m ) { if ( '[' !== $m[1] && ']' !== $m[6] ) { return true; } }
  return false;
 }
 public static function usages() {
  $cached = get_transient( 'pgfaq_usage_v1' );
  if ( is_array( $cached ) ) { return $cached; }
  $rows = array(); $page = 1;
  do {
   $q = new WP_Query( array( 'post_type' => self::hosts(), 'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ), 'posts_per_page' => 100, 'paged' => $page, 'orderby' => 'ID', 'order' => 'ASC' ) );
   foreach ( $q->posts as $p ) {
    if ( ! self::has_placement( $p->post_content ) ) { continue; }
    // Explicit source shortcodes are indexed against the source page's settings.
    preg_match_all( '/' . get_shortcode_regex( array( 'pg_faqs' ) ) . '/s', $p->post_content, $matches, PREG_SET_ORDER );
    foreach ( $matches as $m ) {
     if ( '[' === $m[1] || ']' === $m[6] ) { continue; }
     $a = shortcode_parse_atts( $m[3] );
     $source = is_array( $a ) && ! empty( $a['source'] ) ? absint( $a['source'] ) : $p->ID;
     if ( ! $source || ! in_array( get_post_type( $source ), self::hosts(), true ) ) { continue; }
     $key = $p->ID . ':' . $source;
     $rows[ $key ] = array( 'id' => $p->ID, 'source' => $source, 'title' => $p->post_title, 'status' => $p->post_status, 'config' => self::config( $source ) );
    }
   }
   ++$page;
  } while ( $page <= $q->max_num_pages );
  $rows = array_values( $rows ); set_transient( 'pgfaq_usage_v1', $rows, HOUR_IN_SECONDS ); return $rows;
 }
 public static function used( $faq ) {
  $result = array();
  foreach ( self::usages() as $row ) {
   if ( ! current_user_can( 'edit_post', $row['id'] ) ) { continue; }
   $position = array_search( $faq, $row['config']['ids'], true );
   if ( $row['config']['all'] || false !== $position ) {
    /* translators: %d: FAQ position in this page's selection. */
    $row['reason'] = $row['config']['all'] ? __( 'Show all', 'prajesh-faq-organizer' ) : sprintf( __( 'Selected · position %d', 'prajesh-faq-organizer' ), $position + 1 );
    $result[ $row['id'] ] = $row;
   }
  }
  return array_values( $result );
 }
 public static function usage_box( $post ) {
  $rows = self::used( $post->ID );
  PGFAQ_Cache_Awareness::usage_notice( $post );
  echo '<p>' . esc_html__( 'Tracks our shortcode in saved post/page content. Builder fields, widgets, patterns and templates are not indexed in this version. Draft pages are listed separately from published pages.', 'prajesh-faq-organizer' ) . '</p>';
  if ( 'publish' !== $post->post_status || $post->post_password ) { echo '<p><strong>' . esc_html__( 'This FAQ is not publicly available. Listed placements are configured references only.', 'prajesh-faq-organizer' ) . '</strong></p>'; }
  if ( ! $rows ) { echo '<p>' . esc_html__( 'No saved placements found.', 'prajesh-faq-organizer' ) . '</p>'; return; }
  echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'prajesh-faq-organizer' ) . '</th><th>' . esc_html__( 'Status', 'prajesh-faq-organizer' ) . '</th><th>' . esc_html__( 'Placement', 'prajesh-faq-organizer' ) . '</th><th>' . esc_html__( 'Cache review', 'prajesh-faq-organizer' ) . '</th></tr></thead><tbody>';
  foreach ( $rows as $r ) {
   echo '<tr><td><a href="' . esc_url( get_edit_post_link( $r['id'], 'raw' ) ) . '">' . esc_html( $r['title'] ) . '</a>';
   if ( 'publish' === $r['status'] ) { echo ' · <a href="' . esc_url( get_permalink( $r['id'] ) ) . '">' . esc_html__( 'View', 'prajesh-faq-organizer' ) . '</a>'; }
   echo '</td><td>' . esc_html( $r['status'] ) . '</td><td>' . esc_html( $r['reason'] ) . '</td><td>' . esc_html( 'publish' === $r['status'] ? __( 'Not verified — check logged-out page', 'prajesh-faq-organizer' ) : __( 'Not a published page', 'prajesh-faq-organizer' ) ) . '</td></tr>';
  }
  echo '</tbody></table>';
 }
 public static function columns( $cols ) { $cols['pgfaq_usage'] = __( 'Used on', 'prajesh-faq-organizer' ); return $cols; }
 public static function column( $column, $id ) {
  if ( 'pgfaq_usage' !== $column ) { return; }
  $rows = self::used( $id );
  /* translators: %d: Number of pages referencing this FAQ. */
  echo '<a href="' . esc_url( get_edit_post_link( $id, 'raw' ) . '#pgfaq-usage' ) . '">' . esc_html( sprintf( _n( '%d page', '%d pages', count( $rows ), 'prajesh-faq-organizer' ), count( $rows ) ) ) . '</a>';
 }
 public static function body_class( $classes ) {
  $screen = get_current_screen();
  return $screen && false !== strpos( $screen->id, 'pgfaq-library' ) ? $classes . ' pgfaq-library-screen' : $classes;
 }
 public static function assets( $hook ) {
  $screen = get_current_screen();
  $library = false !== strpos( $hook, 'pgfaq-library' );
  if ( ! $screen || ( ! $library && self::TYPE !== $screen->post_type && ! in_array( $screen->post_type, self::hosts(), true ) ) ) { return; }
  if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && false === strpos( $hook, 'pgfaq-library' ) ) { return; }
  wp_enqueue_style( 'wp-components' );
  wp_enqueue_style( 'dashicons' );
  wp_enqueue_style( 'pgfaq-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), '0.2.9' );
  wp_enqueue_script( 'pgfaq-admin', plugins_url( 'assets/admin.js', __FILE__ ), array( 'wp-element', 'wp-components', 'wp-i18n', 'wp-data' ), '0.2.9', true );
  wp_localize_script( 'pgfaq-admin', 'pgfaqBoot', array( 'logo' => plugins_url( 'assets/pg-logo.svg', __FILE__ ), 'version' => '0.2.9', 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'pgfaq_search' ), 'addUrl' => admin_url( 'post-new.php?post_type=' . self::TYPE ), 'editBase' => admin_url( 'post.php' ), 'tableUrl' => admin_url( 'edit.php?post_type=' . self::TYPE ), 'categoryUrl' => admin_url( 'edit-tags.php?taxonomy=pgfaq_category&post_type=' . self::TYPE ) ) );
  wp_set_script_translations( 'pgfaq-admin', 'prajesh-faq-organizer' );
 }
 public static function library() {
  echo '<div class="wrap pgfaq-wrap"><div class="pgfaq-root" data-mode="library" data-config="{}"></div></div>';
 }
 public static function search() {
  check_ajax_referer( 'pgfaq_search', 'nonce' );
  if ( ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => __( 'Permission denied.', 'prajesh-faq-organizer' ) ), 403 ); }
  $library = isset( $_GET['library'] ) && '1' === $_GET['library'];
  $term = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
  $page = isset( $_GET['page'] ) ? max( 1, absint( $_GET['page'] ) ) : 1;
  $q = new WP_Query( array( 'post_type' => self::TYPE, 'post_status' => $library ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : 'publish', 'has_password' => false, 's' => $term, 'posts_per_page' => 20, 'paged' => $page, 'orderby' => 'title', 'order' => 'ASC' ) );
  $items = array();
  foreach ( $q->posts as $p ) {
   if ( ! current_user_can( 'edit_post', $p->ID ) ) { continue; }
   $usage = $library ? self::used( $p->ID ) : array();
   $items[] = array( 'id' => $p->ID, 'title' => $p->post_title, 'excerpt' => wp_trim_words( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ), 35 ), 'status' => $p->post_status, 'available' => 'publish' === $p->post_status, 'usage' => count( $usage ), 'pages' => array_map( function ( $r ) { return array( 'id' => $r['id'], 'title' => $r['title'], 'status' => $r['status'], 'reason' => $r['reason'], 'view' => 'publish' === $r['status'] ? get_permalink( $r['id'] ) : '', 'edit' => get_edit_post_link( $r['id'], 'raw' ) ); }, $usage ), 'edit' => get_edit_post_link( $p->ID, 'raw' ) );
  }
  $extra = array();
  if ( $library ) {
   $counts = wp_count_posts( self::TYPE, 'readable' );
   $placements = array();
   foreach ( self::usages() as $row ) {
    if ( ! current_user_can( 'edit_post', $row['id'] ) ) { continue; }
    $placements[ $row['id'] ] = array( 'id' => $row['id'], 'title' => $row['title'], 'status' => $row['status'], 'all' => $row['config']['all'], 'count' => count( $row['config']['ids'] ), 'edit' => get_edit_post_link( $row['id'], 'raw' ) );
   }
   $total = 0;
   foreach ( array( 'publish', 'draft', 'pending', 'future', 'private' ) as $status ) { $total += (int) ( $counts->$status ?? 0 ); }
   $extra = array( 'stats' => array( 'total' => $total, 'published' => (int) $counts->publish, 'drafts' => (int) $counts->draft, 'placements' => count( $placements ) ), 'placements' => array_values( $placements ) );
  }
  wp_send_json_success( array_merge( array( 'items' => $items, 'pages' => (int) $q->max_num_pages, 'total' => (int) $q->found_posts ), $extra ) );
 }
 public static function frontend_assets() {
  wp_enqueue_script_module( 'prajesh-faq-organizer/view', plugins_url( 'assets/view.js', __FILE__ ), array( '@wordpress/interactivity' ), '0.2.9' );
  // Small scoped stylesheet also covers shortcodes rendered by supported template calls.
  wp_enqueue_style( 'pgfaq-front', plugins_url( 'assets/frontend.css', __FILE__ ), array(), '0.2.9' );
 }
 public static function render( $atts ) {
  static $instance = 0;
  $atts = shortcode_atts( array( 'source' => 0, 'layout' => 'accordion' ), $atts, 'pg_faqs' );
  $id = absint( $atts['source'] );
  if ( ! empty( $atts['source'] ) && ! $id ) { return ''; }
  if ( ! $id ) { $id = in_the_loop() ? get_the_ID() : ( is_singular() ? get_queried_object_id() : 0 ); }
  if ( $atts['source'] && ( ! in_array( get_post_type( $id ), self::hosts(), true ) || 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) ) { return ''; }
  $config = $id ? self::config( $id ) : array( 'all' => true, 'ids' => array() );
  if ( ! $config['all'] && ! $config['ids'] ) { return ''; }
  $args = array( 'post_type' => self::TYPE, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 100, 'paged' => 1, 'orderby' => array( 'title' => 'ASC', 'ID' => 'ASC' ) );
  if ( ! $config['all'] ) { $args['post__in'] = $config['ids']; $args['orderby'] = 'post__in'; }
  $html = ''; ++$instance;
  do {
   $q = new WP_Query( $args );
   foreach ( $q->posts as $p ) {
    // Render safe rich content without executing answer shortcodes (avoids recursive FAQ inclusion).
    $answer = wpautop( wp_kses_post( $p->post_content ) );
    $key = 'pgfaq-' . $instance . '-' . $p->ID;
    if ( 'list' === $atts['layout'] ) {
     $html .= '<article class="pgfaq-item" id="' . esc_attr( $key ) . '"><h3>' . esc_html( $p->post_title ) . '</h3><div class="pgfaq-answer">' . $answer . '</div></article>';
    } else {
     $html .= '<details class="pgfaq-item" id="' . esc_attr( $key ) . '" data-wp-interactive="prajesh-faq-organizer" data-wp-context="' . esc_attr( wp_json_encode( array( 'isOpen' => false ) ) ) . '" data-wp-bind--open="context.isOpen"><summary data-wp-on--click="actions.toggle" data-wp-bind--aria-expanded="context.isOpen" aria-controls="' . esc_attr( $key . '-answer' ) . '">' . esc_html( $p->post_title ) . '</summary><div class="pgfaq-answer" id="' . esc_attr( $key . '-answer' ) . '">' . $answer . '</div></details>';
    }
   }
   ++$args['paged'];
  } while ( $args['paged'] <= $q->max_num_pages );
  return $html ? wp_interactivity_process_directives( '<div class="pgfaq-front">' . $html . '</div>' ) : '';
 }
}
PGFAQ_Plugin::init();

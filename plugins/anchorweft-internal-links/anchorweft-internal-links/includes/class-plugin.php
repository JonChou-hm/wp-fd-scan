<?php
/**
 * Directory edition: saved internal link rules, preview, apply and rollback.
 *
 * @package SoftForWPAnchorWeft
 */

namespace SoftForWP\AnchorWeft\Directory;

if ( ! defined( 'ABSPATH' ) ) {
 exit;
}

final class Plugin {
 const RULE_TYPE = 'sfaw_internal_rule';
 const HISTORY_TYPE = 'sfaw_link_history';
 const PAGE = 'anchorweft-internal-links';
 const PREVIEW_SIZE = 20;
 const PRO_COMPARISON_URL = 'https://softforwp.com/pricing/';

 public static function register() {
  add_action( 'init', array( __CLASS__, 'register_types' ) );
  add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
  add_action( 'admin_post_sfaw_write', array( __CLASS__, 'handle' ) );
 }

 public static function register_types() {
  foreach ( array( self::RULE_TYPE, self::HISTORY_TYPE ) as $type ) {
   register_post_type(
    $type,
    array(
     'public' => false,
     'show_ui' => false,
     'show_in_rest' => false,
     'rewrite' => false,
     'query_var' => false,
     'can_export' => false,
     'delete_with_user' => false,
     'supports' => array( 'title', 'custom-fields' ),
    )
   );
  }
 }

 public static function add_menu() {
  add_menu_page(
   __( 'AnchorWeft Internal Links', 'anchorweft-internal-links' ),
   __( 'AnchorWeft', 'anchorweft-internal-links' ),
   'manage_options',
   self::PAGE,
   array( __CLASS__, 'render' ),
   'dashicons-admin-links'
  );
 }

 /**
  * Give site administrators shortcuts to the plugin screen and edition comparison.
  *
  * @param string[] $links Existing plugin actions.
  * @return string[] Plugin actions.
  */
 public static function plugin_links( $links ) {
  if ( ! current_user_can( 'manage_options' ) ) {
   return $links;
  }
  return array_merge(
   array(
    'sfaw_open' => '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Open AnchorWeft', 'anchorweft-internal-links' ) . '</a>',
    'sfaw_pro'  => '<a href="' . esc_url( self::PRO_COMPARISON_URL ) . '"><strong>' . esc_html__( 'Get AnchorWeft Pro', 'anchorweft-internal-links' ) . '</strong></a>',
   ),
   $links,
  );
 }

 private static function page_url( array $args = array() ) {
  return add_query_arg( $args + array( 'page' => self::PAGE ), admin_url( 'admin.php' ) );
 }

 private static function allowed() {
  if ( ! current_user_can( 'manage_options' ) ) {
   wp_die( esc_html__( 'You do not have permission to manage link rules.', 'anchorweft-internal-links' ), '', array( 'response' => 403 ) );
  }
 }

 private static function rule( $id ) {
  $post = $id ? get_post( $id ) : null;
  if ( ! $post || self::RULE_TYPE !== $post->post_type || 'private' !== $post->post_status ) {
   return null;
  }
  $rule = get_post_meta( $id, '_sfaw_rule', true );
  if ( ! is_array( $rule ) || ! isset( $rule['anchor'], $rule['url'], $rule['category'], $rule['case_sensitive'] ) ) {
   return null;
  }
  return $rule + array( 'id' => $id, 'name' => $post->post_title );
 }

 private static function site_host( $url ) {
  $parts = wp_parse_url( $url );
  if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
   return '';
  }
  $scheme = strtolower( $parts['scheme'] );
  if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
   return '';
  }
  $port = (int) ( $parts['port'] ?? 0 );
  if ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) {
   $port = 0;
  }
  return strtolower( $parts['host'] ) . ':' . $port;
 }

 private static function internal_url( $url ) {
  $url = esc_url_raw( $url, array( 'http', 'https' ) );
  $host = self::site_host( $url );
  return '' !== $host && self::site_host( home_url( '/' ) ) === $host ? $url : '';
 }

 private static function target_key( $url ) {
  if ( '' === self::site_host( $url ) ) {
   return '';
  }
  $path = rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
  return self::site_host( $url ) . $path . '?' . (string) wp_parse_url( $url, PHP_URL_QUERY );
 }

 private static function proposed( $post, array $rule ) {
  if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) || 'publish' !== $post->post_status
   || '' !== $post->post_password || ! current_user_can( 'edit_post', $post->ID ) ) {
   return null;
  }
  if ( $rule['category'] && ! has_category( (int) $rule['category'], $post ) ) {
   return null;
  }
  $target = self::target_key( $rule['url'] );
  if ( '' === self::internal_url( $rule['url'] ) || $target === self::target_key( get_permalink( $post ) )
   || (int) $post->ID === (int) url_to_postid( $rule['url'] ) ) {
   return null;
  }
  $base = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
  preg_match_all( '~<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', $post->post_content, $tags );
  foreach ( $tags[0] as $tag ) {
   if ( ! preg_match( '~\s+href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $href, PREG_UNMATCHED_AS_NULL ) ) {
    continue;
   }
   $url = html_entity_decode( $href[1] ?? $href[2] ?? $href[3] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
   if ( 0 === strpos( $url, '//' ) ) {
    $url = 'https:' . $url;
   } elseif ( '/' === substr( $url, 0, 1 ) ) {
    $home = wp_parse_url( home_url( '/' ) );
    $url = $home['scheme'] . '://' . $base . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $url;
   }
   if ( $target === self::target_key( $url ) ) {
    return null;
   }
  }
  $proposed = Link_Inserter::insert( $post->post_content, $rule['anchor'], $rule['url'], (bool) $rule['case_sensitive'] );
  return $proposed !== $post->post_content ? $proposed : null;
 }

 private static function fingerprint( $content, $rule ) {
  return hash( 'sha256', serialize( array( $content, $rule ) ) );
 }

 private static function finish( $result, array $args = array() ) {
  wp_safe_redirect( self::page_url( array( 'sfaw_notice' => $result ) + $args ) );
  exit;
 }

 public static function handle() {
  self::allowed();
  check_admin_referer( 'sfaw_write' );
  $operation = isset( $_POST['sfaw_operation'] ) && is_string( $_POST['sfaw_operation'] )
   ? sanitize_key( wp_unslash( $_POST['sfaw_operation'] ) ) : '';
  $id = isset( $_POST['sfaw_rule'] ) && is_string( $_POST['sfaw_rule'] ) ? absint( wp_unslash( $_POST['sfaw_rule'] ) ) : 0;

  switch ( $operation ) {
   case 'save':
    self::save_rule( $id );
    break;
   case 'remove':
    if ( self::rule( $id ) && wp_delete_post( $id, true ) ) {
     self::finish( 'removed' );
    }
    break;
   case 'apply':
    self::apply_rule( $id );
    break;
   case 'undo':
    $history_id = isset( $_POST['sfaw_history'] ) && is_string( $_POST['sfaw_history'] ) ? absint( wp_unslash( $_POST['sfaw_history'] ) ) : 0;
    self::undo( $history_id );
    break;
  }
  self::finish( 'invalid' );
 }

 private static function save_rule( $id ) {
  if ( $id && ! self::rule( $id ) ) {
   self::finish( 'invalid' );
  }
  // Verified by the admin-post handler before dispatch.
  // phpcs:disable WordPress.Security.NonceVerification.Missing
  $name = isset( $_POST['sfaw_name'] ) && is_string( $_POST['sfaw_name'] ) ? sanitize_text_field( wp_unslash( $_POST['sfaw_name'] ) ) : '';
  $anchor = isset( $_POST['sfaw_anchor'] ) && is_string( $_POST['sfaw_anchor'] ) ? sanitize_text_field( wp_unslash( $_POST['sfaw_anchor'] ) ) : '';
  $url = isset( $_POST['sfaw_url'] ) && is_string( $_POST['sfaw_url'] ) ? self::internal_url( esc_url_raw( wp_unslash( $_POST['sfaw_url'] ) ) ) : '';
  $category = isset( $_POST['sfaw_category'] ) && is_string( $_POST['sfaw_category'] ) ? absint( wp_unslash( $_POST['sfaw_category'] ) ) : 0;
  $case_sensitive = isset( $_POST['sfaw_case'] ) && is_string( $_POST['sfaw_case'] ) && '1' === sanitize_key( wp_unslash( $_POST['sfaw_case'] ) );
  // phpcs:enable WordPress.Security.NonceVerification.Missing
  if ( '' === $name || '' === $anchor || '' === $url || strlen( $anchor ) > 900 || ( $category && ! term_exists( $category, 'category' ) ) ) {
   self::finish( 'invalid', array( 'sfaw_edit' => $id ) );
  }
  $data = array( 'anchor' => $anchor, 'url' => $url, 'category' => $category, 'case_sensitive' => $case_sensitive );
  $new_id = wp_insert_post( wp_slash( array(
   'ID' => $id,
   'post_type' => self::RULE_TYPE,
   'post_status' => 'private',
   'post_title' => $name,
   'meta_input' => array( '_sfaw_rule' => $data ),
  ) ), true );

  self::finish( $new_id && ! is_wp_error( $new_id ) ? 'saved' : 'invalid' );
 }

 private static function apply_rule( $id ) {
  $rule = self::rule( $id );
  if ( ! $rule ) {
   self::finish( 'invalid' );
  }

  // Verified by the admin-post handler. Each token is subsequently checked for exact shape, capability and freshness.
  // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strictly validated each item below.
  $tokens = isset( $_POST['sfaw_items'] ) && is_array( $_POST['sfaw_items'] ) ? wp_unslash( $_POST['sfaw_items'] ) : array();
  $changed = 0;
  $skipped = 0;
  $seen = array();
  foreach ( array_slice( $tokens, 0, self::PREVIEW_SIZE ) as $token ) {
   if ( ! is_string( $token ) || ! preg_match( '/^([1-9][0-9]*):([0-9a-f]{64})$/D', $token, $parts ) ) {
    ++$skipped;
    continue;
   }
   $post_id = (int) $parts[1];
   if ( isset( $seen[ $post_id ] ) ) {
    continue;
   }
   $seen[ $post_id ] = true;
   $post = get_post( $post_id );
   $content = self::proposed( $post, $rule );
   if ( null === $content || ! hash_equals( self::fingerprint( $post->post_content, $rule ), $parts[2] ) ) {
    ++$skipped;
    continue;
   }
   if ( self::apply_one( $post, $content ) ) {
    ++$changed;
   } else {
    ++$skipped;
   }
  }

  self::finish( 'applied', array( 'sfaw_done' => $changed, 'sfaw_skipped' => $skipped, 'sfaw_preview' => $id ) );
 }

 private static function apply_one( $post, $content ) {
  $history = wp_insert_post( wp_slash( array(
   'post_type' => self::HISTORY_TYPE,
   'post_status' => 'private',
   'post_title' => $post->post_title,
  ) ), true );
  if ( ! $history || is_wp_error( $history ) ) {
   return false;
  }
  $state = array( 'post_id' => $post->ID, 'before' => $post->post_content, 'after' => hash( 'sha256', $content ), 'undone' => false );
  if ( ! add_post_meta( $history, '_sfaw_history', wp_slash( $state ), true ) ) {
   wp_delete_post( $history, true );
   return false;
  }
  if ( $post->post_content !== get_post_field( 'post_content', $post->ID, 'raw' ) ) {
   wp_delete_post( $history, true );
   return false;
  }
  $updated = wp_update_post( array( 'ID' => $post->ID, 'post_content' => wp_slash( $content ) ), true );
  $actual = get_post_field( 'post_content', $post->ID, 'raw' );
  if ( $post->post_content === $actual ) {
   wp_delete_post( $history, true );
   return false;
  }
  if ( ! is_wp_error( $updated ) && $updated && $actual === $content ) {
   return true;
  }
  // Keep the backup, but do not promise an exact rollback if a site filter changed the result.
  $state['unverified'] = true;
  update_post_meta( $history, '_sfaw_history', wp_slash( $state ) );
  return false;
 }

 private static function undo( $id ) {
  $history = $id ? get_post( $id ) : null;
  $state = $history && self::HISTORY_TYPE === $history->post_type ? get_post_meta( $id, '_sfaw_history', true ) : null;
  if ( ! is_array( $state ) || ! empty( $state['undone'] ) || ! empty( $state['unverified'] ) ) {
   self::finish( 'invalid' );
  }
  $post_id = absint( $state['post_id'] );
  $post = get_post( $post_id );
  if ( ! $post || ! current_user_can( 'edit_post', $post_id ) || ! hash_equals( $state['after'], hash( 'sha256', $post->post_content ) ) ) {
   self::finish( 'undo_changed' );
  }
  $updated = wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $state['before'] ) ), true );
  if ( is_wp_error( $updated ) || ! $updated || get_post_field( 'post_content', $post_id, 'raw' ) !== $state['before'] ) {
   self::finish( 'invalid' );
  }
  $state['undone'] = true;
  update_post_meta( $id, '_sfaw_history', wp_slash( $state ) );
  self::finish( 'undone' );
 }

 public static function render() {
  self::allowed();
  // All GET values below are read-only view selectors; write handlers have their own nonce.
  // phpcs:disable WordPress.Security.NonceVerification.Recommended
  $edit = isset( $_GET['sfaw_edit'] ) && is_string( $_GET['sfaw_edit'] ) ? self::rule( absint( wp_unslash( $_GET['sfaw_edit'] ) ) ) : null;
  $preview = isset( $_GET['sfaw_preview'] ) && is_string( $_GET['sfaw_preview'] ) ? self::rule( absint( wp_unslash( $_GET['sfaw_preview'] ) ) ) : null;
  $page = isset( $_GET['sfaw_paged'] ) && is_string( $_GET['sfaw_paged'] ) ? max( 1, absint( wp_unslash( $_GET['sfaw_paged'] ) ) ) : 1;
  $history_page = isset( $_GET['sfaw_history_page'] ) && is_string( $_GET['sfaw_history_page'] ) ? max( 1, absint( wp_unslash( $_GET['sfaw_history_page'] ) ) ) : 1;
  $rules_page = isset( $_GET['sfaw_rules_page'] ) && is_string( $_GET['sfaw_rules_page'] ) ? max( 1, absint( wp_unslash( $_GET['sfaw_rules_page'] ) ) ) : 1;
  // phpcs:enable WordPress.Security.NonceVerification.Recommended
  ?>
  <div class="wrap">
   <h1><?php esc_html_e( 'AnchorWeft Internal Links', 'anchorweft-internal-links' ); ?></h1>
   <p><?php esc_html_e( 'Save a link rule below, then use Check & Preview in Saved Links. Select the posts or pages you want to update and click Apply selected links.', 'anchorweft-internal-links' ); ?></p>
   <?php self::notice(); ?>
   <?php self::pro_overview(); ?>
   <?php self::rule_form( $edit ); ?>
   <?php self::rule_list( $rules_page ); ?>
   <?php
   if ( $preview ) {
    self::preview( $preview, $page );
   }
   self::history( $history_page );
   ?>
  </div>
  <?php
 }

 /**
  * Explain the separate Pro edition on this admin screen only.
  */
 private static function pro_overview() {
  $features = array(
   __( 'Orphan Pages', 'anchorweft-internal-links' )                  => __( 'Scan by category for content without inbound content links and prepare suggested anchors.', 'anchorweft-internal-links' ),
   __( 'External link rules', 'anchorweft-internal-links' )           => __( 'Create rules that link to URLs outside your site.', 'anchorweft-internal-links' ),
   __( 'Multiple anchor and URL pairs', 'anchorweft-internal-links' ) => __( 'Manage several anchor phrases and their destinations in one rule.', 'anchorweft-internal-links' ),
   __( 'Multiple categories', 'anchorweft-internal-links' )           => __( 'Target several source categories with a single rule.', 'anchorweft-internal-links' ),
   __( 'Scheduled posts', 'anchorweft-internal-links' )               => __( 'Include scheduled posts when working with link rules.', 'anchorweft-internal-links' ),
   __( 'Quick Apply', 'anchorweft-internal-links' )                   => __( 'Apply saved rules using a shorter workflow.', 'anchorweft-internal-links' ),
   __( 'Duplicate rules', 'anchorweft-internal-links' )               => __( 'Reuse an existing rule as the starting point for a new one.', 'anchorweft-internal-links' ),
  );
  ?>
  <details>
   <summary><strong><?php esc_html_e( 'Explore AnchorWeft Pro', 'anchorweft-internal-links' ); ?></strong> <?php esc_html_e( '— Orphan Pages, external links, and more', 'anchorweft-internal-links' ); ?></summary>
   <p><?php esc_html_e( 'The features below are available in the separate AnchorWeft Pro edition from SoftForWP. The free edition on this site does not require a license.', 'anchorweft-internal-links' ); ?></p>
   <ul class="ul-disc">
    <?php foreach ( $features as $feature => $description ) : ?>
     <li><strong><?php echo esc_html( $feature ); ?></strong> — <?php echo esc_html( $description ); ?></li>
    <?php endforeach; ?>
   </ul>
   <p><a class="button" href="<?php echo esc_url( self::PRO_COMPARISON_URL ); ?>"><?php esc_html_e( 'Compare Free and Pro on SoftForWP', 'anchorweft-internal-links' ); ?></a></p>
  </details>
  <?php
 }

 private static function notice() {
  // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only messages after redirect.
  $key = isset( $_GET['sfaw_notice'] ) && is_string( $_GET['sfaw_notice'] ) ? sanitize_key( wp_unslash( $_GET['sfaw_notice'] ) ) : '';
  $changed = isset( $_GET['sfaw_done'] ) && is_string( $_GET['sfaw_done'] ) ? absint( wp_unslash( $_GET['sfaw_done'] ) ) : 0;
  $skipped = isset( $_GET['sfaw_skipped'] ) && is_string( $_GET['sfaw_skipped'] ) ? absint( wp_unslash( $_GET['sfaw_skipped'] ) ) : 0;
  // phpcs:enable WordPress.Security.NonceVerification.Recommended
  $messages = array(
   'saved' => __( 'Link rule saved. Check and preview it before applying.', 'anchorweft-internal-links' ),
   'removed' => __( 'Rule removed. Existing links and history were not changed.', 'anchorweft-internal-links' ),
   'undone' => __( 'The original content was restored.', 'anchorweft-internal-links' ),
   'undo_changed' => __( 'Undo was skipped because the post changed after the link was applied or is no longer editable.', 'anchorweft-internal-links' ),
   'invalid' => __( 'The request could not be completed. Check the rule and use an internal URL on this site.', 'anchorweft-internal-links' ),
   /* translators: 1: updated post count, 2: skipped post count. */
   'applied' => sprintf( __( 'Posts updated: %1$s. Posts skipped: %2$s.', 'anchorweft-internal-links' ), number_format_i18n( $changed ), number_format_i18n( $skipped ) ),
  );
  if ( isset( $messages[ $key ] ) ) {
   ?>
   <div class="notice <?php echo esc_attr( in_array( $key, array( 'invalid', 'undo_changed' ), true ) ? 'notice-warning' : 'notice-info' ); ?> inline"><p><?php echo esc_html( $messages[ $key ] ); ?></p></div>
   <?php
  }
 }

 private static function form_start( $operation, $id = 0 ) {
  ?>
  <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
   <input type="hidden" name="action" value="sfaw_write">
   <input type="hidden" name="sfaw_operation" value="<?php echo esc_attr( $operation ); ?>">
   <input type="hidden" name="sfaw_rule" value="<?php echo esc_attr( (string) $id ); ?>">
   <?php wp_nonce_field( 'sfaw_write', '_wpnonce', false ); ?>
  <?php
 }

 private static function rule_form( $rule ) {
  $rule = $rule ?? array( 'id' => 0, 'name' => '', 'anchor' => '', 'url' => '', 'category' => 0, 'case_sensitive' => false );
  ?>
  <h2><?php echo $rule['id'] ? esc_html__( 'Edit Link', 'anchorweft-internal-links' ) : esc_html__( 'Add Link', 'anchorweft-internal-links' ); ?></h2>
  <?php self::form_start( 'save', $rule['id'] ); ?>
   <table class="form-table">
    <tr><th scope="row"><label for="sfaw-name"><?php esc_html_e( 'Rule name', 'anchorweft-internal-links' ); ?></label></th><td><input id="sfaw-name" name="sfaw_name" class="regular-text" type="text" maxlength="190" required value="<?php echo esc_attr( $rule['name'] ); ?>"></td></tr>
    <tr><th scope="row"><label for="sfaw-anchor"><?php esc_html_e( 'Anchor text', 'anchorweft-internal-links' ); ?></label></th><td><input id="sfaw-anchor" name="sfaw_anchor" class="regular-text" type="text" maxlength="225" required value="<?php echo esc_attr( $rule['anchor'] ); ?>"></td></tr>
    <tr><th scope="row"><label for="sfaw-url"><?php esc_html_e( 'Destination URL', 'anchorweft-internal-links' ); ?></label></th><td><input id="sfaw-url" name="sfaw_url" class="regular-text" type="url" required value="<?php echo esc_attr( $rule['url'] ); ?>">
     <p class="description"><?php esc_html_e( 'Use the full URL of a destination on this site.', 'anchorweft-internal-links' ); ?></p></td></tr>
    <tr><th scope="row"><label for="sfaw-category"><?php esc_html_e( 'Source category', 'anchorweft-internal-links' ); ?></label></th><td>
     <?php wp_dropdown_categories( array(
      'name' => 'sfaw_category',
      'id' => 'sfaw-category',
      'hide_empty' => false,
      'hierarchical' => true,
      'selected' => $rule['category'],
      'show_option_all' => __( 'All categories and pages', 'anchorweft-internal-links' ),
     ) ); ?>
    </td></tr>
    <tr><th scope="row"><?php esc_html_e( 'Match options', 'anchorweft-internal-links' ); ?></th><td><label><input type="checkbox" name="sfaw_case" value="1" <?php checked( $rule['case_sensitive'] ); ?>> <?php esc_html_e( 'Match case exactly', 'anchorweft-internal-links' ); ?></label></td></tr>
   </table>
   <?php submit_button( __( 'Save Link', 'anchorweft-internal-links' ) ); ?>
  </form>
  <?php
 }

 private static function pagination( $current, $last, $key, array $context = array() ) {
  if ( $last <= 1 ) {
   return;
  }
  ?>
  <p class="tablenav-pages">
   <?php if ( $current > 1 ) : ?>
    <a class="button" href="<?php echo esc_url( self::page_url( $context + array( $key => $current - 1 ) ) ); ?>"><?php esc_html_e( 'Previous', 'anchorweft-internal-links' ); ?></a>
   <?php endif; ?>
   <?php
   /* translators: 1: current page number; 2: total page count. */
   echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'anchorweft-internal-links' ), number_format_i18n( $current ), number_format_i18n( $last ) ) );
   ?>
   <?php if ( $current < $last ) : ?>
    <a class="button" href="<?php echo esc_url( self::page_url( $context + array( $key => $current + 1 ) ) ); ?>"><?php esc_html_e( 'Next', 'anchorweft-internal-links' ); ?></a>
   <?php endif; ?>
  </p>
  <?php
 }

 private static function rule_list( $page ) {
  $query = new \WP_Query( array( 'post_type' => self::RULE_TYPE, 'post_status' => 'private', 'posts_per_page' => 20, 'paged' => $page ) );
  ?>
  <h2><?php esc_html_e( 'Saved Links', 'anchorweft-internal-links' ); ?></h2>
  <?php if ( ! $query->posts ) : ?>
   <p><?php esc_html_e( 'Nothing saved yet.', 'anchorweft-internal-links' ); ?></p>
  <?php else : ?>
   <table class="widefat striped">
    <thead><tr><th scope="col"><?php esc_html_e( 'Rule', 'anchorweft-internal-links' ); ?></th><th scope="col"><?php esc_html_e( 'Anchor and destination', 'anchorweft-internal-links' ); ?></th><th scope="col"><?php esc_html_e( 'Actions', 'anchorweft-internal-links' ); ?></th></tr></thead>
    <tbody>
    <?php foreach ( $query->posts as $record ) :
     $rule = self::rule( $record->ID );
     if ( ! $rule ) {
      continue;
     }
     ?>
     <tr>
      <td><?php echo esc_html( $rule['name'] ); ?></td>
      <td><?php echo esc_html( $rule['anchor'] ); ?><br><?php echo esc_html( $rule['url'] ); ?></td>
      <td><a class="button" href="<?php echo esc_url( self::page_url( array( 'sfaw_preview' => $rule['id'] ) ) . '#sfaw-preview' ); ?>"><?php esc_html_e( 'Check & Preview', 'anchorweft-internal-links' ); ?></a>
       <a class="button" href="<?php echo esc_url( self::page_url( array( 'sfaw_edit' => $rule['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'anchorweft-internal-links' ); ?></a>
       <?php self::form_start( 'remove', $rule['id'] ); ?>
        <?php submit_button( __( 'Remove rule', 'anchorweft-internal-links' ), 'delete small', 'submit', false ); ?>
       </form>
      </td>
     </tr>
    <?php endforeach; ?>
    </tbody>
   </table>
  <?php endif; ?>
  <?php self::pagination( $page, $query->max_num_pages, 'sfaw_rules_page' ); ?>
  <?php
 }

 private static function preview( $rule, $page ) {
  $criteria = array(
   'post_type' => array( 'post', 'page' ),
   'post_status' => 'publish',
   'has_password' => false,
   'posts_per_page' => self::PREVIEW_SIZE,
   'paged' => $page,
   'orderby' => 'ID',
   'order' => 'ASC',
   'update_post_meta_cache' => false,
  );
  if ( $rule['category'] ) {
   $criteria['category__in'] = array( (int) $rule['category'] );
  }
  $query = new \WP_Query( $criteria );
  $count = 0;
  ?>
  <h2 id="sfaw-preview"><?php esc_html_e( 'Preview', 'anchorweft-internal-links' ); ?></h2>
  <p><?php echo esc_html( $rule['name'] . ' · ' . $rule['anchor'] . ' → ' . $rule['url'] ); ?></p>
  <p><?php esc_html_e( 'Only selected matches on this page will be updated. The first eligible occurrence is linked.', 'anchorweft-internal-links' ); ?></p>
  <?php self::form_start( 'apply', $rule['id'] ); ?>
   <ul>
   <?php foreach ( $query->posts as $source ) :
    $changes = self::proposed( $source, $rule );
    if ( null === $changes ) {
     continue;
    }
    $count++;
    $token = $source->ID . ':' . self::fingerprint( $source->post_content, $rule );
    ?>
    <li><label><input type="checkbox" name="sfaw_items[]" value="<?php echo esc_attr( $token ); ?>"> <?php echo esc_html( $source->post_title ); ?></label></li>
   <?php endforeach; ?>
   </ul>
   <?php if ( $count ) : ?>
    <?php submit_button( __( 'Apply selected links', 'anchorweft-internal-links' ) ); ?>
   <?php else : ?>
    <p><?php esc_html_e( 'No matching posts or pages on this preview page.', 'anchorweft-internal-links' ); ?></p>
   <?php endif; ?>
  </form>
  <?php self::pagination( $page, $query->max_num_pages, 'sfaw_paged', array( 'sfaw_preview' => $rule['id'] ) ); ?>
  <?php
 }

 private static function history( $page ) {
  $query = new \WP_Query( array( 'post_type' => self::HISTORY_TYPE, 'post_status' => 'private', 'posts_per_page' => 20, 'paged' => $page ) );
  ?>
  <h2><?php esc_html_e( 'History & Rollback', 'anchorweft-internal-links' ); ?></h2>
  <?php if ( ! $query->posts ) : ?>
   <p><?php esc_html_e( 'No links have been applied yet.', 'anchorweft-internal-links' ); ?></p>
  <?php else : ?>
   <table class="widefat striped">
    <thead><tr><th scope="col"><?php esc_html_e( 'Content', 'anchorweft-internal-links' ); ?></th><th scope="col"><?php esc_html_e( 'Date', 'anchorweft-internal-links' ); ?></th><th scope="col"><?php esc_html_e( 'Rollback', 'anchorweft-internal-links' ); ?></th></tr></thead>
    <tbody>
     <?php foreach ( $query->posts as $record ) :
      $data = get_post_meta( $record->ID, '_sfaw_history', true );
      if ( ! is_array( $data ) ) {
       continue;
      }
      ?>
      <tr><td><?php echo esc_html( $record->post_title ); ?></td><td><?php echo esc_html( get_the_date( '', $record ) ); ?></td><td>
       <?php if ( ! empty( $data['undone'] ) ) : ?>
        <?php esc_html_e( 'Restored', 'anchorweft-internal-links' ); ?>
       <?php elseif ( ! empty( $data['unverified'] ) ) : ?>
        <?php esc_html_e( 'Content modified by site filters', 'anchorweft-internal-links' ); ?>
       <?php else : ?>
        <?php self::form_start( 'undo' ); ?>
         <input type="hidden" name="sfaw_history" value="<?php echo esc_attr( (string) $record->ID ); ?>">
         <?php submit_button( __( 'Undo link', 'anchorweft-internal-links' ), 'secondary small', 'submit', false ); ?>
        </form>
       <?php endif; ?>
      </td></tr>
     <?php endforeach; ?>
    </tbody>
   </table>
  <?php endif; ?>
  <?php self::pagination( $page, $query->max_num_pages, 'sfaw_history_page' ); ?>
  <?php
 }
}

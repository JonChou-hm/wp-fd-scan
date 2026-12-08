<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

	global $epn_data, $epn_all_plugins, $epn_plugins_activated;

	$wp_theme_installed = wp_get_theme();
	$theme_name         = $wp_theme_installed->get_stylesheet();
	$epn_notice         = '';

	// Save the settings.
	if ( isset( $_POST['epn_settings'] ) && is_array( $_POST['epn_settings'] ) ) {

		if (
				isset( $_POST['epn-nonce'] )
			&&
				wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['epn-nonce'] ) ), 'epn-basic' )
			&&
				current_user_can( 'manage_options' )
		) {

			$epn_posted = wp_unslash( $_POST['epn_settings'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by epn_sanitize_settings().

			if ( ! isset( $epn_posted['enable_post_titles'] ) ) { // an unchecked checkbox is not submitted
				$epn_posted['enable_post_titles'] = '0';
			}

			update_option( 'epn_settings', epn_sanitize_settings( $epn_posted ) );

			$epn_notice = 'saved';

		} else {

			$epn_notice = 'error';

		}

	}

	// Disconnect the mobile app sessions.
	if ( isset( $_POST['epn_revoke_sessions'] ) ) {

		if (
				isset( $_POST['epn-revoke-nonce'] )
			&&
				wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['epn-revoke-nonce'] ) ), 'epn-revoke' )
			&&
				current_user_can( 'manage_options' )
		) {

			EPN_QR_Code_Settings::revoke_sessions();

			$epn_notice = 'revoked';

		} else {

			$epn_notice = 'error';

		}

	}

	$epn_sessions = EPN_QR_Code_Settings::sessions_count();

?>

<div class="wrap epn_settings_div">

<?php if ( 'saved' === $epn_notice ) { ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'endless-posts-navigation' ); ?></p></div>
<?php } elseif ( 'revoked' === $epn_notice ) { ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All the mobile app sessions have been disconnected.', 'endless-posts-navigation' ); ?></p></div>
<?php } elseif ( 'error' === $epn_notice ) { ?>
	<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'The request could not be verified. Please reload the page and try again.', 'endless-posts-navigation' ); ?></p></div>
<?php } ?>

<div class="icon32" id="icon-options-general"><br></div><h2 class="epn_heading"><?php echo esc_html( $epn_data['Name'] ) . ' (' . esc_html( $epn_data['Version'] ) . ')'; ?> - <?php esc_html_e( 'Settings', 'endless-posts-navigation' ); ?> <span style="float:right; color:orange; font-size:12px; margin:0 20px 0 0;"><?php echo esc_html( $theme_name ); ?></span></h2>

<?php EPN_QR_Code_Settings::ab_io_display(); ?>

<h3><?php esc_html_e( 'Use the following codes for the files', 'endless-posts-navigation' ); ?>:</h3>

<ol>

<li>single.php</li>

<li>content-page.php</li>

<li><?php esc_html_e( 'and any custom post page you have...', 'endless-posts-navigation' ); ?></li>

</ol>

<p><?php esc_html_e( 'Note: It automatically sense the post type where it is implemented and provide the endless navigation from the same taxonomy/category.', 'endless-posts-navigation' ); ?> <?php esc_html_e( "You don't need to worry about its order.", 'endless-posts-navigation' ); ?> <?php esc_html_e( 'It automatically manage alphabetical order for next and previous navigation.', 'endless-posts-navigation' ); ?> </p>

<form action="" method="post">

<div class="epn_input">

<input type="text" name="epn_settings[prev_text]" maxlength="100" value="<?php echo esc_attr( epn_get( 'prev_text' ) ); ?>" placeholder="<?php esc_attr_e( 'Previous', 'endless-posts-navigation' ); ?>" />

<label for="enable_post_titles"><input value="1" <?php checked( epn_get( 'enable_post_titles' ) == 1 ); ?> id="enable_post_titles" type="checkbox" name="epn_settings[enable_post_titles]" /><?php esc_html_e( 'Click here to enable post titles instead of "previous" & "next".', 'endless-posts-navigation' ); ?></label>

<input type="text" class="next_text" name="epn_settings[next_text]" maxlength="100" value="<?php echo esc_attr( epn_get( 'next_text' ) ); ?>" placeholder="<?php esc_attr_e( 'Next', 'endless-posts-navigation' ); ?>" />

</div>

<div class="epn_input">

<label style="font-weight:bold;"><?php esc_html_e( 'Sort Order By', 'endless-posts-navigation' ); ?>:</label>

<label for="epn_sort_order_title"><input value="title" <?php checked( epn_get( 'epn_sort_order' ) != 'menu_order' ); ?> id="epn_sort_order_title" type="radio" name="epn_settings[epn_sort_order]" /><?php esc_html_e( 'Post Title', 'endless-posts-navigation' ); ?></label>
<label for="epn_sort_order_menu_order"><input value="menu_order" <?php checked( epn_get( 'epn_sort_order' ) == 'menu_order' ); ?> id="epn_sort_order_menu_order" type="radio" name="epn_settings[epn_sort_order]" /><?php esc_html_e( 'Menu Order', 'endless-posts-navigation' ); ?> <?php if ( array_key_exists( 'wp-sort-order/index.php', (array) $epn_all_plugins ) && in_array( 'wp-sort-order/index.php', (array) $epn_plugins_activated, true ) ) { ?><small>(<a href="<?php echo esc_url( admin_url( 'options-general.php?page=wpso-settings' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Sort Order Settings', 'endless-posts-navigation' ); ?></a>)</small><?php } else { ?><small>(<a href="<?php echo esc_url( admin_url( 'plugin-install.php?s=wp-sort-order-fahad&tab=search&type=term' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Install Sort Order Plugin?', 'endless-posts-navigation' ); ?></a>)</small><?php } ?></label>

</div>

<div class="epn_submit">

<input type="hidden" name="epn-nonce" value="<?php echo esc_attr( wp_create_nonce( 'epn-basic' ) ); ?>" />
<input type="submit" value="<?php esc_attr_e( 'Save Changes', 'endless-posts-navigation' ); ?>" />

</div><br />

<ul class="epn_vt">

<li><a href="https://www.youtube.com/embed/gcFlcKJG5aU" target="_blank" rel="noopener"><?php echo esc_html( __( 'Video', 'endless-posts-navigation' ) . ' ' . __( 'Tutorial', 'endless-posts-navigation' ) ); ?> #1</a></li>

<li><a href="https://www.youtube.com/embed/iDB2ZRQ5Brs" target="_blank" rel="noopener"><?php echo esc_html( __( 'Video', 'endless-posts-navigation' ) . ' ' . __( 'Tutorial', 'endless-posts-navigation' ) ); ?> #2</a></li>

</ul>

</form>

<div class="epn_app_sessions">

<form action="" method="post">

<p>
<strong><?php esc_html_e( 'Mobile app', 'endless-posts-navigation' ); ?>:</strong>
<?php
	/* translators: %d: number of mobile app sessions connected to this site */
	echo esc_html( sprintf( _n( '%d connected session.', '%d connected sessions.', $epn_sessions, 'endless-posts-navigation' ), $epn_sessions ) );
?>
<input type="hidden" name="epn-revoke-nonce" value="<?php echo esc_attr( wp_create_nonce( 'epn-revoke' ) ); ?>" />
<input type="submit" class="button" name="epn_revoke_sessions" value="<?php esc_attr_e( 'Disconnect all sessions', 'endless-posts-navigation' ); ?>" <?php disabled( 0 === $epn_sessions ); ?> />
</p>

</form>

</div>

<ol class="epn_methods">

<li>

<span><?php esc_html_e( 'Method-1', 'endless-posts-navigation' ); ?> (single.php or single-custom-post-type.php)</span>

<code>&lt;?php epn_prev_post_link(true); ?&gt;<br />
<center>Or</center><br />
<small>&lt;?php epn_prev_post_link(true, 'Previous', true); ?&gt; //FOR WITHIN SAME CATEGORY</small><br />
<center>Or</center><br />
<small>&lt;?php epn_prev_post_link(true, 'Previous', false); ?&gt; //WITHOUT SAME CATEGORY CONDITION</small>

</code>

<div class="epn_plus">+</div>

<code>&lt;?php epn_next_post_link(true); ?&gt;<br />
<center>Or</center><br />
<small>&lt;?php epn_next_post_link(true, 'Next', true); ?&gt;//FOR WITHIN SAME CATEGORY</small><br />
<center>Or</center><br />
<small>&lt;?php epn_next_post_link(true, 'Next', false); ?&gt; //WITHOUT SAME CATEGORY CONDITION</small>

</code>

</li>

<li>

<span><?php esc_html_e( 'Method-2', 'endless-posts-navigation' ); ?> (single.php or single-custom-post-type.php)</span>

<code style="text-align:left">

&lt;div class=&quot;epn_nav&quot;&gt;<br />

&lt;div class=&quot;epn_left&quot;&gt;<br />

&lt;?php epn_prev_post_link(true); ?&gt; <br />

&lt;/div&gt;&lt;div class=&quot;epn_right&quot;&gt;<br />

&lt;?php epn_next_post_link(true); ?&gt;  &lt;/div&gt;<br />

&lt;/div&gt;

</code>

</li>

<li>
<span><?php esc_html_e( 'Method-3', 'endless-posts-navigation' ); ?> (functions.php)</span><br />
<code style="text-align:left;">
add_filter('the_content', 'epn_the_content');<br />
  function epn_the_content($content=''){<br />
  global $post;<br />
  <br />
  if(is_object($post)){// &amp;&amp; $post-&gt;post_type=='custom-post-type'<br />
  $content .= '&lt;div class=&quot;epn_nav&quot;&gt;<br />
  &lt;div class=&quot;epn_left&quot;&gt;'.epn_prev_post_link(false).'&lt;/div&gt;<br />
  &lt;div class=&quot;epn_right&quot;&gt;'.epn_next_post_link(false).'&lt;/div&gt;<br />
  &lt;/div&gt;';<br />  }else{<br />  <br />  }<br />
  return $content;<br />
  }<br />
</code>
</li>

<li>
<span><?php esc_html_e( 'Method-4', 'endless-posts-navigation' ); ?> (<?php esc_html_e( 'shortcodes: block themes, page builders and widgets', 'endless-posts-navigation' ); ?>)</span><br />
<code style="text-align:left;">
[epn_nav]<br />
<small>//<?php esc_html_e( 'previous and next links together', 'endless-posts-navigation' ); ?></small><br />
[epn_prev] [epn_next]<br />
<small>//<?php esc_html_e( 'separate links', 'endless-posts-navigation' ); ?></small><br />
[epn_nav within_cat=&quot;no&quot;]<br />
<small>//<?php esc_html_e( 'without the same category condition', 'endless-posts-navigation' ); ?></small><br />
[epn_prev text=&quot;Older&quot;] [epn_next text=&quot;Newer&quot;]
</code>
</li>

</ol>

</div>

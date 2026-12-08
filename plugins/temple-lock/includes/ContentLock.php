<?php

/**
 * @package Temple
 * 
 * Content Lock functionality to force swap the content HTML of the posts, pages, custom post types and products.
 *
 * Functions:
 * 1. meta_box_markup() - To create a checkbox in post edit screen, reused in add_content_locker_meta_box() function 
 * 2. save_custom_meta_box() - To save and retrieve value of the checkboxes
 * 3. add_content_locker_meta_box() - Creation of settings meta box
 * 4. content_lock() - Functionality to lock the content on the frontend
 *
 */

namespace Inc;

use Inc\BaseController;

class ContentLock extends BaseController
{

	public function register()
	{
		add_action('init', array($this, 'check_auth_token'));
		add_action('save_post', array($this, 'save_custom_meta_box'), 10, 2);
		add_action('add_meta_boxes', array($this, 'add_content_locker_meta_box'));
		add_filter('the_excerpt', array($this, 'content_lock'));
		add_filter('the_content', array($this, 'content_lock'));
	}

	function check_auth_token()
	{
		if(!session_id()) {
			session_start();
		}
		if (isset($_GET['temple_key'])) {
			$_SESSION['temple_key'] = $_GET['temple_key'];
			$stripped_uri = preg_replace('/(\?|&)temple_key=[a-z0-9]+/i', '', $_SERVER['REQUEST_URI']);
			wp_redirect($stripped_uri);
			exit;
		}
	}

	public function meta_box_markup($post)
	{
		/** Check Temple API token is set */
		$temple_token = get_option('temple_bearer_token');
		if (empty($temple_token)) {
			?>
				<div style="margin-top: 15px">
					Please set your Temple API token <a href="<?php echo get_admin_url(null, 'admin.php?page=temple') ?>">here</a> to activate the plugin.
				</div>
			<?php return;
		}
		
		$temple_tiers = get_option('temple_tiers');
		$temple_lock_enabled = get_post_meta($post->ID, 'temple_lock_enabled', true);
		$temple_lock_tier = get_post_meta($post->ID, 'temple_lock_tier', true);

		wp_nonce_field(basename(__FILE__), "checkbox_nonce");
		?>

		<!-- Content Lock Checkbox -->
		<p class="meta-options" style="margin-top: 15px">
			<label for="temple_lock_enabled">
				<input type="checkbox" name="temple_lock_enabled" id="temple_lock_enabled" value="true" <?php if ($temple_lock_enabled) { echo "checked"; }  ?> />
				<?php _e('Lock this page behind a tier') ?>
			</label>
			</br></br>
			<label for="temple_lock_tier">
				<?php _e('Selected tier:') ?>
				
				<select id="temple_lock_tier" name="temple_lock_tier">
					<?php foreach ($temple_tiers as $tier) : ?>
						<option value="<?php echo $tier["id"] ?>" <?php if ($temple_lock_tier == $tier["id"]) { echo "selected"; } ?>><?php echo $tier["name"] ?></option>
					<?php endforeach ?>
				</select>
			</label>
		</p>
<?php
	}

	public function save_custom_meta_box($post_id)
	{
		// Checks save status
		$is_autosave = wp_is_post_autosave($post_id);
		$is_revision = wp_is_post_revision($post_id);
		$is_valid_nonce = (isset($_POST['checkbox_nonce']) && wp_verify_nonce($_POST['checkbox_nonce'], basename(__FILE__))) ? 'true' : 'false';

		// Exits script depending on save status
		if ($is_autosave || $is_revision || !$is_valid_nonce) {
			return;
		}

		// Checks for input and saves
		if (isset($_POST['temple_lock_enabled'])) {
			update_post_meta($post_id, 'temple_lock_enabled', 'true');
		} else {
			update_post_meta($post_id, 'temple_lock_enabled', '');
		}
		if (isset($_POST['temple_lock_tier'])) {
			update_post_meta($post_id, 'temple_lock_tier', sanitize_text_field($_POST['temple_lock_tier']));
		}
	}

	public function add_content_locker_meta_box()
	{
		$post_types = get_post_types();
		foreach ($post_types as $post_type) {
			add_meta_box('checkbox-meta-box', __('Temple', 'checkbox-meta'), array($this, 'meta_box_markup'), $post_types, 'side', 'default', null);
		}
	}

	public function content_lock($content)
	{
		global $post;
		
		if ($post->ID) {
			$temple_lock_enabled = get_post_meta($post->ID, 'temple_lock_enabled', true);
			$temple_lock_tier = get_post_meta($post->ID, 'temple_lock_tier', true);
			$tiers = $this->temple_tiers();
			$lock_tier = $temple_lock_enabled && array_key_exists($temple_lock_tier, $tiers) ? $tiers[$temple_lock_tier] : null;

			if ($lock_tier) {
				$unlocked = $this->temple_tier_is_unlocked($lock_tier['id']);
				
				if (!$unlocked) {
					return '
					<div style="margin 10px auto;">
						<p>To see this content you need access to <strong>' . esc_html($lock_tier["user"]["display_name"]) . '</strong>&rsquo;s <strong>' . esc_html($lock_tier["name"]) . '</strong> tier.</p>
						<a style="text-decoration: none; background: #1a1a1a; border-radius: 15px; color: white; display: inline-block; margin: auto; padding: 8px 16px; font-size: 1rem; font-weight: 700; margin-top: 25px;" href="' . esc_url($lock_tier["gateway_url"]) . urlencode(home_url(add_query_arg(NULL, NULL))) . '">Unlock with Temple</a>
					</div>';
				}
			}
		}
		return $content;
	}
}

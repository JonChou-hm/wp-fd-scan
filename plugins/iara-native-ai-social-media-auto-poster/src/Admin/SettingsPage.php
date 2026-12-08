<?php
/**
 * Settings and queue administration screen.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Admin;

use IaraNativeAISocialMediaAutoPoster\AI\Models;
use IaraNativeAISocialMediaAutoPoster\AI\ArtStyles;
use IaraNativeAISocialMediaAutoPoster\Auth\ConnectionStore;
use IaraNativeAISocialMediaAutoPoster\Auth\OAuthController;
use IaraNativeAISocialMediaAutoPoster\Content\PostContext;
use IaraNativeAISocialMediaAutoPoster\Queue\Repository;
use IaraNativeAISocialMediaAutoPoster\Support\Crypto;
use IaraNativeAISocialMediaAutoPoster\Support\Diagnostics;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SettingsPage {
	/** Register admin hooks. */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'settings' ) );
	}

	/** Add the settings page. */
	public function menu() {
		add_options_page(
			__( 'Iara Native AI Social Media Auto Poster', 'iara-native-ai-social-media-auto-poster' ),
			__( 'Iara Native AI Social Media Auto Poster', 'iara-native-ai-social-media-auto-poster' ),
			'manage_options',
			'iara-native-ai-social-media-auto-poster',
			array( $this, 'render' )
		);
	}

	/** Register plugin settings. */
	public function settings() {
		register_setting(
			'inaismap_settings_group',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings and preserve stored secrets when their fields are blank.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$current  = Settings::all();
		$defaults = Settings::defaults();
		$output   = $defaults;
		$networks = array_keys( Settings::networks() );

		$output['enabled_networks'] = array_values(
			array_intersect(
				$networks,
				array_map( 'sanitize_key', array_filter( isset( $input['enabled_networks'] ) ? (array) $input['enabled_networks'] : array(), 'is_string' ) )
			)
		);

		$post_types = array();
		foreach ( isset( $input['post_types'] ) ? (array) $input['post_types'] : array() as $post_type ) {
			if ( ! is_string( $post_type ) ) {
				continue;
			}
			$post_type = sanitize_key( $post_type );
			if ( PostContext::is_eligible_post_type( $post_type ) ) {
				$post_types[] = $post_type;
			}
		}
		$output['post_types']                   = array_values( array_unique( $post_types ) );
		$output['publish_updates']              = ! empty( $input['publish_updates'] );
		$output['delete_data_on_uninstall']     = ! empty( $input['delete_data_on_uninstall'] );
		$output['max_attempts']                 = max( 1, min( 10, isset( $input['max_attempts'] ) ? absint( $input['max_attempts'] ) : 5 ) );
		$output['global_hashtags']              = sanitize_text_field( isset( $input['global_hashtags'] ) ? $input['global_hashtags'] : '' );
		$output['share_utm_enabled']            = ! empty( $input['share_utm_enabled'] );
		$output['share_utm_overwrite']          = ! empty( $input['share_utm_overwrite'] );
		$campaign = isset( $input['share_utm_campaign'] ) && is_string( $input['share_utm_campaign'] ) ? sanitize_title( wp_unslash( $input['share_utm_campaign'] ) ) : 'wordpress';
		$output['share_utm_campaign']           = '' !== $campaign ? substr( $campaign, 0, 80 ) : 'wordpress';
		$output['meta_app_id']                  = sanitize_text_field( isset( $input['meta_app_id'] ) ? $input['meta_app_id'] : '' );
		$output['x_client_id']                 = sanitize_text_field( isset( $input['x_client_id'] ) ? $input['x_client_id'] : '' );
		$output['threads_app_id']               = sanitize_text_field( isset( $input['threads_app_id'] ) ? $input['threads_app_id'] : '' );
		$output['meta_page_id']                 = $this->sanitize_resource( 'meta', 'meta_page_id', $input, $current );
		$output['instagram_user_id']            = $this->sanitize_named_resource( 'meta', 'instagram_resources', 'instagram_user_id', $input, $current );
		$output['instagram_fallback_image_url'] = esc_url_raw( isset( $input['instagram_fallback_image_url'] ) ? $input['instagram_fallback_image_url'] : '' );
		$output['threads_user_id']              = $this->sanitize_resource( 'threads', 'threads_user_id', $input, $current );
		$output['linkedin_client_id']           = sanitize_text_field( isset( $input['linkedin_client_id'] ) ? $input['linkedin_client_id'] : '' );
		$output['pinterest_app_id']             = sanitize_text_field( isset( $input['pinterest_app_id'] ) ? $input['pinterest_app_id'] : '' );
		$output['bluesky_handle']               = sanitize_text_field( isset( $input['bluesky_handle'] ) ? $input['bluesky_handle'] : '' );
		$output['bluesky_service_url']          = esc_url_raw( isset( $input['bluesky_service_url'] ) ? $input['bluesky_service_url'] : 'https://bsky.social' );
		$output['tumblr_consumer_key']          = sanitize_text_field( isset( $input['tumblr_consumer_key'] ) ? $input['tumblr_consumer_key'] : '' );
		$output['ai_enabled']                   = ! empty( $input['ai_enabled'] );
		$output['ai_image_enabled']             = ! empty( $input['ai_image_enabled'] );
		$art_style = isset( $input['ai_art_style'] ) && is_string( $input['ai_art_style'] ) ? sanitize_key( wp_unslash( $input['ai_art_style'] ) ) : (string) $current['ai_art_style'];
		$output['ai_art_style']                 = ArtStyles::is_valid( $art_style ) ? $art_style : 'auto';
		$output['ai_art_style_custom']          = ArtStyles::sanitize_custom( isset( $input['ai_art_style_custom'] ) ? $input['ai_art_style_custom'] : $current['ai_art_style_custom'] );
		$output['ai_brand_enabled']             = ! empty( $input['ai_brand_enabled'] );
		$output['ai_brand_font']                = in_array( isset( $input['ai_brand_font'] ) ? $input['ai_brand_font'] : '', array( 'sans-serif', 'serif', 'monospace', 'humanist-sans', 'geometric-sans', 'montserrat', 'poppins', 'inter', 'roboto', 'arial', 'georgia' ), true ) ? $input['ai_brand_font'] : 'sans-serif';
		foreach ( array( 'ai_brand_background', 'ai_brand_text', 'ai_brand_accent', 'ai_brand_extra' ) as $color_key ) {
			$color = isset( $input[ $color_key ] ) ? sanitize_hex_color( wp_unslash( $input[ $color_key ] ) ) : '';
			$output[ $color_key ] = $color ? $color : ( 'ai_brand_extra' === $color_key ? $current['ai_brand_extra'] : $defaults[ $color_key ] );
		}

		$output['meta_graph_version'] = isset( $current['meta_graph_version'] ) ? (string) $current['meta_graph_version'] : 'v26.0';
		$output['linkedin_version']   = isset( $current['linkedin_version'] ) ? (string) $current['linkedin_version'] : '202608';

		$output['linkedin_author_urn'] = $this->sanitize_resource( 'linkedin', 'linkedin_author_urn', $input, $current );
		$output['x_user_id']           = $this->sanitize_resource( 'x', 'x_user_id', $input, $current );
		$output['pinterest_board_id']  = $this->sanitize_resource( 'pinterest', 'pinterest_board_id', $input, $current );
		$output['tumblr_blog_identifier'] = $this->sanitize_resource( 'tumblr', 'tumblr_blog_identifier', $input, $current );

		$text_model = sanitize_text_field( isset( $input['ai_text_model'] ) ? $input['ai_text_model'] : '' );
		$image_model = sanitize_text_field( isset( $input['ai_image_model'] ) ? $input['ai_image_model'] : '' );
		$output['ai_text_model']  = Models::is_allowed_text( $text_model ) || ( '' !== $text_model && $text_model === (string) $current['ai_text_model'] ) ? $text_model : '';
		$output['ai_image_model'] = Models::is_allowed_image( $image_model ) || ( '' !== $image_model && $image_model === (string) $current['ai_image_model'] ) ? $image_model : '';

		foreach ( $networks as $network ) {
			$key = $network . '_template';
			$output[ $key ] = sanitize_textarea_field( isset( $input[ $key ] ) ? wp_unslash( $input[ $key ] ) : $defaults[ $key ] );
		}

		foreach ( Settings::secret_keys() as $secret_key ) {
			$plain = isset( $input[ $secret_key ] ) ? trim( (string) wp_unslash( $input[ $secret_key ] ) ) : '';
			if ( '' === $plain ) {
				$output[ $secret_key ] = isset( $current[ $secret_key ] ) ? $current[ $secret_key ] : '';
				continue;
			}
			if ( ! Crypto::available() ) {
				add_settings_error( Settings::OPTION, 'inaismap_crypto', __( 'This server cannot encrypt credentials because neither Sodium nor OpenSSL is available. Existing credentials were preserved.', 'iara-native-ai-social-media-auto-poster' ), 'error' );
				$output[ $secret_key ] = isset( $current[ $secret_key ] ) ? $current[ $secret_key ] : '';
				continue;
			}
			$encrypted = Crypto::encrypt( $plain );
			$output[ $secret_key ] = '' !== $encrypted ? $encrypted : ( isset( $current[ $secret_key ] ) ? $current[ $secret_key ] : '' );
		}

		return $output;
	}

	/** @param string $network Network. @param string $key Setting key. @param array $input Input. @param array $current Current. @return string */
	private function sanitize_resource( $network, $key, $input, $current ) {
		$value     = sanitize_text_field( isset( $input[ $key ] ) ? $input[ $key ] : '' );
		$resources = ConnectionStore::get( $network );
		$resources = isset( $resources['resources'] ) && is_array( $resources['resources'] ) ? $resources['resources'] : array();
		if ( '' === $value || isset( $resources[ $value ] ) ) {
			return $value;
		}
		return isset( $current[ $key ] ) ? sanitize_text_field( $current[ $key ] ) : '';
	}

	/** @param string $network Network. @param string $resource_key Resource map key. @param string $key Setting key. @param array $input Input. @param array $current Current. @return string */
	private function sanitize_named_resource( $network, $resource_key, $key, $input, $current ) {
		$value      = sanitize_text_field( isset( $input[ $key ] ) ? $input[ $key ] : '' );
		$connection = ConnectionStore::get( $network );
		$resources  = isset( $connection[ $resource_key ] ) && is_array( $connection[ $resource_key ] ) ? $connection[ $resource_key ] : array();
		if ( '' === $value || isset( $resources[ $value ] ) ) {
			return $value;
		}
		return isset( $current[ $key ] ) ? sanitize_text_field( $current[ $key ] ) : '';
	}

	/** Render the settings screen. */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = Settings::all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Iara Native AI Social Media Auto Poster', 'iara-native-ai-social-media-auto-poster' ); ?></h1>
			<?php settings_errors( Settings::OPTION ); ?>
			<?php $this->notice(); ?>
			<?php $this->warnings( $s ); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'inaismap_settings_group' ); ?>
				<?php $this->publishing_section( $s ); ?>
				<?php $this->meta_section( $s ); ?>
				<?php $this->linkedin_section( $s ); ?>
				<?php $this->x_section( $s ); ?>
				<?php $this->pinterest_section( $s ); ?>
				<?php $this->bluesky_section( $s ); ?>
				<?php $this->tumblr_section( $s ); ?>
				<?php $this->ai_section( $s ); ?>
				<?php $this->templates_section( $s ); ?>
				<?php $this->privacy_section( $s ); ?>
				<?php submit_button(); ?>
			</form>

			<?php $this->queue_section(); ?>
			<?php $this->review_section(); ?>
		</div>
		<?php
	}

	/** @param array $s Settings. */
	private function publishing_section( $s ) {
		?>
		<h2><?php esc_html_e( 'Publishing', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<table class="form-table" role="presentation"><tbody>
		<tr><th scope="row"><?php esc_html_e( 'Networks', 'iara-native-ai-social-media-auto-poster' ); ?></th><td>
		<?php foreach ( Settings::networks() as $key => $label ) : ?>
			<label style="display:inline-block;margin:0 18px 8px 0"><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[enabled_networks][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $s['enabled_networks'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'Only checked networks receive jobs when an eligible post is published.', 'iara-native-ai-social-media-auto-poster' ); ?></p></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Post types', 'iara-native-ai-social-media-auto-poster' ); ?></th><td>
		<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) : if ( ! PostContext::is_eligible_post_type( $type->name ) ) { continue; } ?>
			<label style="display:inline-block;margin:0 18px 8px 0"><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $type->labels->singular_name ); ?></label>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'Choose the public WordPress content types that may be automatically queued.', 'iara-native-ai-social-media-auto-poster' ); ?></p></td></tr>
		<?php $this->checkbox_row( __( 'Publish updates', 'iara-native-ai-social-media-auto-poster' ), 'publish_updates', ! empty( $s['publish_updates'] ), __( 'Create a new network job when an already-published post is edited. Leave disabled to publish only the first published version.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<?php $this->text_row( __( 'Global hashtags', 'iara-native-ai-social-media-auto-poster' ), 'global_hashtags', $s['global_hashtags'], '#WordPress #News', __( 'Optional extra hashtags for {hashtags}. Enter hashtags separated by spaces; categories and tags are added automatically.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<?php $this->checkbox_row( __( 'UTM de compartilhamento', 'iara-native-ai-social-media-auto-poster' ), 'share_utm_enabled', ! empty( $s['share_utm_enabled'] ), __( 'Opt in to UTM campaign links for clickable destinations. Instagram captions remain unchanged. Pinterest tracks the Pin destination link, not the caption.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<?php $this->text_row( __( 'UTM campaign', 'iara-native-ai-social-media-auto-poster' ), 'share_utm_campaign', $s['share_utm_campaign'], 'wordpress', __( 'Stable campaign slug shared across enabled networks (utm_campaign). Sources use the network name and medium=social.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<?php $this->checkbox_row( __( 'Replace existing UTM parameters', 'iara-native-ai-social-media-auto-poster' ), 'share_utm_overwrite', ! empty( $s['share_utm_overwrite'] ), __( 'Leave unchecked to preserve existing campaign parameters on article links. Checking replaces only utm_source, utm_medium and utm_campaign in the outgoing share URL.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<?php $this->number_row( __( 'Maximum attempts', 'iara-native-ai-social-media-auto-poster' ), 'max_attempts', $s['max_attempts'], 1, 10, __( 'Failed jobs retry with exponential backoff up to this number of attempts.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		</tbody></table>
		<?php
	}

	/** @param array $s Settings. */
	private function meta_section( $s ) {
		$meta_connection    = ConnectionStore::get( 'meta' );
		$pages              = isset( $meta_connection['resources'] ) && is_array( $meta_connection['resources'] ) ? $meta_connection['resources'] : array();
		$instagram_accounts = isset( $meta_connection['instagram_resources'] ) && is_array( $meta_connection['instagram_resources'] ) ? $meta_connection['instagram_resources'] : array();
		$threads_connection = ConnectionStore::get( 'threads' );
		$threads_accounts   = isset( $threads_connection['resources'] ) && is_array( $threads_connection['resources'] ) ? $threads_connection['resources'] : array();
		$app_domain         = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$meta_basic_url     = $this->meta_app_url( (string) $s['meta_app_id'], 'settings/basic/' );
		$meta_login_url     = $this->meta_app_url( (string) $s['meta_app_id'], 'fb-login/settings/' );
		$meta_permissions_url = $this->meta_app_url( (string) $s['meta_app_id'], 'app-review/permissions/' );
		$threads_basic_url    = $this->meta_app_url( (string) $s['threads_app_id'], 'settings/basic/' );
		$threads_settings_url = $this->meta_app_url( (string) $s['threads_app_id'], 'threads-api/settings/' );
		$threads_roles_url    = $this->meta_app_url( (string) $s['threads_app_id'], 'roles/roles/' );
		?>
		<h2><?php esc_html_e( 'Meta: Facebook, Instagram and Threads', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<h3><?php esc_html_e( 'Shared Meta app configuration — Facebook and Instagram', 'iara-native-ai-social-media-auto-poster' ); ?></h3>
		<?php $this->setup_details( __( 'Configure shared Meta app settings', 'iara-native-ai-social-media-auto-poster' ), array( array( __( 'Create or open your Meta app and add the site domain in App settings → Basic.', 'iara-native-ai-social-media-auto-poster' ), $meta_basic_url ), array( __( 'Set the exact OAuth redirect URL in Facebook Login → Settings.', 'iara-native-ai-social-media-auto-poster' ), $meta_login_url ), array( __( 'Save your Meta app credentials before authorizing Facebook and Instagram.', 'iara-native-ai-social-media-auto-poster' ) ) ), 'https://developers.facebook.com/docs/facebook-login/' ); ?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->readonly_row( __( 'App Domain', 'iara-native-ai-social-media-auto-poster' ), $app_domain, __( 'Meta app → App settings → Basic → App Domains: add this exact host.', 'iara-native-ai-social-media-auto-poster' ), $meta_basic_url ); ?>
		<?php $this->readonly_row( __( 'Facebook/Instagram OAuth callback', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url(), __( 'Meta app → Facebook Login → Settings → Valid OAuth Redirect URIs: add this exact URL.', 'iara-native-ai-social-media-auto-poster' ), $meta_login_url ); ?>
		<?php $this->text_row( __( 'Meta App ID', 'iara-native-ai-social-media-auto-poster' ), 'meta_app_id', $s['meta_app_id'], '', __( 'Meta app → App settings → Basic → App ID.', 'iara-native-ai-social-media-auto-poster' ), $meta_basic_url ); ?>
		<?php $this->secret_row( __( 'Meta App Secret', 'iara-native-ai-social-media-auto-poster' ), 'meta_app_secret', $s['meta_app_secret'], __( 'Meta app → App settings → Basic → App Secret.', 'iara-native-ai-social-media-auto-poster' ), $meta_basic_url ); ?>
		</tbody></table>
		<h3><?php esc_html_e( 'Facebook — Page publishing', 'iara-native-ai-social-media-auto-poster' ); ?></h3>
		<?php
		$this->setup_details(
			__( 'Configure Facebook', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'If the Page is managed through a Meta Business Portfolio and does not appear after the normal connection, enable business_management in App Review → Permissions and Features and use Authorize Business Portfolio access below.', 'iara-native-ai-social-media-auto-poster' ), $meta_permissions_url, __( 'Open Permissions and Features', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Save the settings, click Connect with Facebook + Instagram, authorize the requested permissions, then choose the Facebook Page below.', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'If no Page is listed after authorization, open Facebook Business Integrations, edit this app and grant access to the required Pages; then return here and click Refresh destinations.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.facebook.com/settings?tab=business_tools', __( 'Open Facebook Business Integrations', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://developers.facebook.com/docs/facebook-login/'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->resource_row( __( 'Facebook Page', 'iara-native-ai-social-media-auto-poster' ), 'meta_page_id', $s['meta_page_id'], $pages, __( 'Connect Facebook + Instagram, then choose the Page that will publish. All Pages returned for the authorized account are listed here.', 'iara-native-ai-social-media-auto-poster' ), '' ); ?>
		</tbody></table>
		<?php $this->oauth_controls( 'meta', __( 'Facebook + Instagram', 'iara-native-ai-social-media-auto-poster' ), $meta_connection ); ?>
		<h3><?php esc_html_e( 'Instagram — professional account', 'iara-native-ai-social-media-auto-poster' ); ?></h3>
		<?php
		$this->setup_details(
			__( 'Configure Instagram', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'Use an Instagram professional account linked to a Facebook Page managed by the same Facebook account.', 'iara-native-ai-social-media-auto-poster' ), 'https://business.facebook.com/settings/instagram-account-v2s/', __( 'Open Meta Business Settings → Instagram accounts', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'In the Meta app, confirm access to pages_show_list, pages_read_engagement, pages_manage_posts, instagram_basic and instagram_content_publish.', 'iara-native-ai-social-media-auto-poster' ), $meta_permissions_url, __( 'Open App Review → Permissions and Features', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Connect with Facebook + Instagram. Iara Native AI Social Media Auto Poster discovers professional Instagram accounts linked to the returned Pages; select the destination below.', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://developers.facebook.com/docs/instagram-platform/instagram-api-with-facebook-login/'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->resource_row( __( 'Instagram professional account', 'iara-native-ai-social-media-auto-poster' ), 'instagram_user_id', $s['instagram_user_id'], $instagram_accounts, __( 'Connect Facebook + Instagram, then choose the professional Instagram account linked to one of the discovered Facebook Pages.', 'iara-native-ai-social-media-auto-poster' ), '' ); ?>
		<?php $this->text_row( __( 'Instagram fallback image URL', 'iara-native-ai-social-media-auto-poster' ), 'instagram_fallback_image_url', $s['instagram_fallback_image_url'], 'https://example.com/default-social.jpg', __( 'Optional public HTTPS image used when the post has no featured or AI-generated image.', 'iara-native-ai-social-media-auto-poster' ), '' ); ?>
		</tbody></table>
		<h3><?php esc_html_e( 'Threads — separate app credentials', 'iara-native-ai-social-media-auto-poster' ); ?></h3>
		<?php
		$this->setup_details(
			__( 'Configure Threads', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'Open the Meta app that has the Threads API use case and copy the Threads App ID and Threads App Secret into the fields below.', 'iara-native-ai-social-media-auto-poster' ), $threads_basic_url, __( 'Open Threads app settings', 'iara-native-ai-social-media-auto-poster' ) ),
				array( sprintf( /* translators: %s: OAuth callback URL */ __( 'In Threads API → Settings, add %s to Redirect Callback URLs.', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url() ), $threads_settings_url, __( 'Open Threads API → Settings', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'While the app is in testing, add the exact Threads account as a Threads Tester in App roles. “Ready for testing” on the permission does not add a tester automatically.', 'iara-native-ai-social-media-auto-poster' ), $threads_roles_url, __( 'Open App roles → Roles', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Sign in to that same Threads account, open Website permissions → Invites, and accept the app invitation. The tester must no longer be pending before OAuth can grant threads_basic.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.threads.com/settings/account/website_permissions', __( 'Open Threads Website permissions', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Then return here and click Connect with Threads. Iara Native AI Social Media Auto Poster validates threads_basic and threads_content_publish before marking the account as connected.', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://developers.facebook.com/docs/threads/get-started/'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->readonly_row( __( 'Threads OAuth callback', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url(), __( 'Threads API → Settings → Redirect Callback URLs: add this exact URL.', 'iara-native-ai-social-media-auto-poster' ), $threads_settings_url ); ?>
		<?php $this->text_row( __( 'Threads App ID', 'iara-native-ai-social-media-auto-poster' ), 'threads_app_id', $s['threads_app_id'], '', __( 'Threads API → Settings → Threads App ID.', 'iara-native-ai-social-media-auto-poster' ), $threads_settings_url ); ?>
		<?php $this->secret_row( __( 'Threads App Secret', 'iara-native-ai-social-media-auto-poster' ), 'threads_app_secret', $s['threads_app_secret'], __( 'Threads API → Settings → Threads App Secret.', 'iara-native-ai-social-media-auto-poster' ), $threads_settings_url ); ?>
		<?php $this->resource_row( __( 'Threads account', 'iara-native-ai-social-media-auto-poster' ), 'threads_user_id', $s['threads_user_id'], $threads_accounts, __( 'Connect Threads separately, then choose the authorized Threads account.', 'iara-native-ai-social-media-auto-poster' ), '' ); ?>
		</tbody></table>
		<?php $this->oauth_controls( 'threads', __( 'Threads', 'iara-native-ai-social-media-auto-poster' ), $threads_connection ); ?>
		<?php
		$meta_business_connect = wp_nonce_url( admin_url( 'admin-post.php?action=inaismap_oauth_connect&network=meta_business' ), 'inaismap_oauth_connect_meta_business' );
		$meta_authorized    = ! empty( $meta_connection['access_token'] );
		$facebook_connected = $meta_authorized && ! empty( $pages );
		$instagram_connected= $meta_authorized && ! empty( $instagram_accounts );
		$threads_connected  = ConnectionStore::connected( 'threads' );
		?>
		<h3><?php esc_html_e( 'Connection status', 'iara-native-ai-social-media-auto-poster' ); ?></h3>
		<ul>
			<li><strong><?php esc_html_e( 'Facebook', 'iara-native-ai-social-media-auto-poster' ); ?>:</strong> <?php echo $facebook_connected ? esc_html__( 'Connected', 'iara-native-ai-social-media-auto-poster' ) : ( $meta_authorized ? esc_html__( 'Authorized, but no manageable Page was discovered', 'iara-native-ai-social-media-auto-poster' ) : esc_html__( 'Not connected', 'iara-native-ai-social-media-auto-poster' ) ); ?></li>
			<li><strong><?php esc_html_e( 'Instagram', 'iara-native-ai-social-media-auto-poster' ); ?>:</strong> <?php echo $instagram_connected ? esc_html__( 'Connected', 'iara-native-ai-social-media-auto-poster' ) : ( $meta_authorized ? esc_html__( 'Authorized, but no linked professional account was discovered', 'iara-native-ai-social-media-auto-poster' ) : esc_html__( 'Not connected', 'iara-native-ai-social-media-auto-poster' ) ); ?></li>
			<li><strong><?php esc_html_e( 'Threads', 'iara-native-ai-social-media-auto-poster' ); ?>:</strong> <?php echo $threads_connected ? esc_html__( 'Connected', 'iara-native-ai-social-media-auto-poster' ) : esc_html__( 'Not connected', 'iara-native-ai-social-media-auto-poster' ); ?></li>
		</ul>
		<?php if ( $meta_authorized ) : ?>
			<?php
			$granted  = isset( $meta_connection['granted_scopes'] ) && is_array( $meta_connection['granted_scopes'] ) ? $meta_connection['granted_scopes'] : array();
			$declined = isset( $meta_connection['declined_scopes'] ) && is_array( $meta_connection['declined_scopes'] ) ? $meta_connection['declined_scopes'] : array();
			?>
			<details style="max-width:900px;margin:8px 0 12px">
				<summary><strong><?php esc_html_e( 'Meta connection diagnostics', 'iara-native-ai-social-media-auto-poster' ); ?></strong></summary>
				<div style="margin:8px 0 0 18px">
					<?php if ( ! empty( $meta_connection['account_name'] ) ) : ?><p><?php echo esc_html( sprintf( /* translators: %s: Facebook account name. */ __( 'Authorized Facebook account: %s', 'iara-native-ai-social-media-auto-poster' ), (string) $meta_connection['account_name'] ) ); ?></p><?php endif; ?>
					<p><strong><?php esc_html_e( 'Granted permissions:', 'iara-native-ai-social-media-auto-poster' ); ?></strong> <?php echo esc_html( empty( $granted ) ? __( 'None reported by Meta', 'iara-native-ai-social-media-auto-poster' ) : implode( ' · ', $granted ) ); ?></p>
					<?php if ( ! empty( $declined ) ) : ?><p><strong><?php esc_html_e( 'Not granted:', 'iara-native-ai-social-media-auto-poster' ); ?></strong> <?php echo esc_html( implode( ' · ', $declined ) ); ?></p><?php endif; ?>
					<?php if ( empty( $pages ) ) : ?>
						<?php
						$granular_page_ids = isset( $meta_connection['granular_page_ids'] ) && is_array( $meta_connection['granular_page_ids'] ) ? $meta_connection['granular_page_ids'] : array();
						$businesses        = isset( $meta_connection['businesses'] ) && is_array( $meta_connection['businesses'] ) ? $meta_connection['businesses'] : array();
						$business_page_ids = isset( $meta_connection['business_page_ids'] ) && is_array( $meta_connection['business_page_ids'] ) ? $meta_connection['business_page_ids'] : array();
						?>
						<p><?php echo esc_html( sprintf( /* translators: 1: Page targets, 2: Business Portfolios, 3: Business Page assets. */ __( 'Direct Page targets: %1$d · Business Portfolios discovered: %2$d · Page assets found in portfolios: %3$d.', 'iara-native-ai-social-media-auto-poster' ), count( $granular_page_ids ), count( $businesses ), count( $business_page_ids ) ) ); ?></p>
						<?php if ( ! in_array( 'business_management', $granted, true ) ) : ?>
							<p><?php esc_html_e( 'Business Portfolio discovery is not authorized. Enable business_management for this Meta app, then click Authorize Business Portfolio access so the new permission is included in the token.', 'iara-native-ai-social-media-auto-poster' ); ?> <a href="<?php echo esc_url( $meta_permissions_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Permissions and Features', 'iara-native-ai-social-media-auto-poster' ); ?></a></p>
						<?php elseif ( ! empty( $business_page_ids ) ) : ?>
							<p><?php esc_html_e( 'Meta returned Page assets from a Business Portfolio, but none yielded a usable Page Access Token for this user. In Business Settings, give the authorized Facebook profile permission to create content on the Page, then reconnect.', 'iara-native-ai-social-media-auto-poster' ); ?> <a href="https://business.facebook.com/settings/pages/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Business Settings → Pages', 'iara-native-ai-social-media-auto-poster' ); ?></a></p>
						<?php else : ?>
							<p><a href="https://www.facebook.com/settings?tab=business_tools" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Review this app in Facebook Business Integrations', 'iara-native-ai-social-media-auto-poster' ); ?></a></p>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( ! empty( $pages ) && empty( $instagram_accounts ) ) : ?><p><?php esc_html_e( 'Pages were found, but no linked professional Instagram account was returned. Link the Instagram Business/Creator account to the publishing Page and refresh destinations.', 'iara-native-ai-social-media-auto-poster' ); ?> <a href="https://business.facebook.com/settings/instagram-account-v2s/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Meta Business Settings → Instagram accounts', 'iara-native-ai-social-media-auto-poster' ); ?></a></p><?php endif; ?>
				</div>
			</details>
		<?php endif; ?>

		<?php if ( $meta_authorized && empty( $pages ) ) : ?>
			<p><a class="button" href="<?php echo esc_url( $meta_business_connect ); ?>"><?php esc_html_e( 'Authorize Business Portfolio access', 'iara-native-ai-social-media-auto-poster' ); ?></a> <span class="description"><?php esc_html_e( 'Use this when the Page is assigned through Meta Business Suite/Business Portfolio and the normal Page list is empty. The app must have business_management available.', 'iara-native-ai-social-media-auto-poster' ); ?></span></p>
		<?php endif; ?>

		<?php
	}

	/** @param array $s Settings. */
	private function linkedin_section( $s ) {
		$connection = ConnectionStore::get( 'linkedin' );
		$resources  = isset( $connection['resources'] ) && is_array( $connection['resources'] ) ? $connection['resources'] : array();
		?>
		<h2><?php esc_html_e( 'LinkedIn', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<?php
		$this->setup_details(
			__( 'Configure LinkedIn', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'Create or open a LinkedIn developer app associated with your organization.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.linkedin.com/developers/apps', __( 'Open LinkedIn Developer Apps', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Open the app → Products and request Community Management API access.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.linkedin.com/developers/apps', __( 'Open app Products', 'iara-native-ai-social-media-auto-poster' ) ),
				array( sprintf( /* translators: %s: OAuth callback URL */ __( 'Open the app → Auth, copy Client ID and Client Secret below, and add %s to Authorized redirect URLs.', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url() ), 'https://www.linkedin.com/developers/apps', __( 'Open app Auth settings', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Save, click Connect with LinkedIn, authorize the app, then choose one of the administered Pages discovered below.', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://learn.microsoft.com/en-us/linkedin/shared/authentication/authorization-code-flow'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->readonly_row( __( 'OAuth callback URL', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url(), __( 'LinkedIn Developer Portal → your app → Auth → Authorized redirect URLs: add this exact URL.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.linkedin.com/developers/apps' ); ?>
		<?php $this->readonly_row( __( 'Required LinkedIn access', 'iara-native-ai-social-media-auto-poster' ), 'Community Management API · rw_organization_admin · w_organization_social', __( 'LinkedIn Developer Portal → your app → Products: enable or request Community Management API before connecting.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.linkedin.com/developers/apps' ); ?>
		<?php $this->text_row( __( 'LinkedIn Client ID', 'iara-native-ai-social-media-auto-poster' ), 'linkedin_client_id', $s['linkedin_client_id'], '', __( 'LinkedIn Developer Portal → your app → Auth → Client ID.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.linkedin.com/developers/apps' ); ?>
		<?php $this->secret_row( __( 'LinkedIn Client Secret', 'iara-native-ai-social-media-auto-poster' ), 'linkedin_client_secret', $s['linkedin_client_secret'], __( 'LinkedIn Developer Portal → your app → Auth → Client Secret.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.linkedin.com/developers/apps' ); ?>
		<?php $this->resource_row( __( 'LinkedIn Page', 'iara-native-ai-social-media-auto-poster' ), 'linkedin_author_urn', $s['linkedin_author_urn'], $resources, __( 'After connection, select an organization Page administered by the authorized LinkedIn account.', 'iara-native-ai-social-media-auto-poster' ), '' ); ?>
		</tbody></table>
		<?php $this->oauth_controls( 'linkedin', __( 'LinkedIn', 'iara-native-ai-social-media-auto-poster' ), $connection ); ?>
		<?php
	}

	/** @param array $s Settings. */
	private function x_section( $s ) {
		$connection = ConnectionStore::get( 'x' );
		$resources  = isset( $connection['resources'] ) && is_array( $connection['resources'] ) ? $connection['resources'] : array();
		?>
		<h2><?php esc_html_e( 'X (formerly Twitter)', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<?php
		$this->setup_details(
			__( 'Configure X API', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'Create an X developer application (Web App, Automated App or Bot) with Read and Write permissions, and enable OAuth 2.0.', 'iara-native-ai-social-media-auto-poster' ), 'https://console.x.com/', __( 'Open X Developer Console', 'iara-native-ai-social-media-auto-poster' ) ),
				array( sprintf( /* translators: %s: exact callback URL. */ __( 'Add %s as an exact OAuth 2.0 callback / redirect URL. Copy the OAuth 2.0 Client ID and Client Secret, not the API key and API secret.', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url() ) ),
				array( __( 'Save the credentials, connect X, authorize tweet.read, tweet.write, users.read, media.write and offline.access, and choose the verified publishing account. Your X developer plan must permit paid or metered API write operations.', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://docs.x.com/fundamentals/authentication/oauth-2-0/authorization-code'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->readonly_row( __( 'OAuth 2.0 callback URL', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url(), __( 'Register this exact HTTPS redirect URL in the X app.', 'iara-native-ai-social-media-auto-poster' ), 'https://console.x.com/' ); ?>
		<?php $this->text_row( __( 'X OAuth 2.0 Client ID', 'iara-native-ai-social-media-auto-poster' ), 'x_client_id', $s['x_client_id'], '', __( 'Use the OAuth 2.0 Client ID, not the API Key.', 'iara-native-ai-social-media-auto-poster' ), 'https://console.x.com/' ); ?>
		<?php $this->secret_row( __( 'X OAuth 2.0 Client Secret', 'iara-native-ai-social-media-auto-poster' ), 'x_client_secret', $s['x_client_secret'], __( 'Use a confidential Web App / Automated App client. The Client Secret is encrypted at rest.', 'iara-native-ai-social-media-auto-poster' ), 'https://console.x.com/' ); ?>
		<?php $this->resource_row( __( 'X account', 'iara-native-ai-social-media-auto-poster' ), 'x_user_id', $s['x_user_id'], $resources, __( 'The authenticated X account is discovered automatically. Only authorized accounts can publish.', 'iara-native-ai-social-media-auto-poster' ), 'https://docs.x.com/x-api/users/get-me' ); ?>
		</tbody></table>
		<?php $this->oauth_controls( 'x', __( 'X', 'iara-native-ai-social-media-auto-poster' ), $connection ); ?>
		<?php
	}

	/** @param array $s Settings. */
	private function pinterest_section( $s ) {
		$connection = ConnectionStore::get( 'pinterest' );
		$resources  = isset( $connection['resources'] ) && is_array( $connection['resources'] ) ? $connection['resources'] : array();
		?>
		<h2><?php esc_html_e( 'Pinterest', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<?php
		$this->setup_details(
			__( 'Configure Pinterest', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'Open My apps, create or manage your Pinterest app, and obtain the App ID and App Secret.', 'iara-native-ai-social-media-auto-poster' ), 'https://developers.pinterest.com/apps/', __( 'Open Pinterest My apps', 'iara-native-ai-social-media-auto-poster' ) ),
				array( sprintf( /* translators: %s: OAuth callback URL */ __( 'In the app → Configure → Redirect URIs, add %s exactly.', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url() ), 'https://developers.pinterest.com/apps/', __( 'Open app configuration', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Save and connect Pinterest to authorize boards:read, boards:write, pins:read and pins:write. If Pinterest was connected before these scopes were requested, click Reconnect Pinterest to grant the missing permission; Refresh destinations does not change token scopes. Then select your publishing board.', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://developers.pinterest.com/docs/getting-started/connect-app/'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->readonly_row( __( 'OAuth callback URL', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url(), __( 'Add this exact URL to the Pinterest app redirect URI list before connecting.', 'iara-native-ai-social-media-auto-poster' ), 'https://developers.pinterest.com/apps/' ); ?>
		<?php $this->text_row( __( 'Pinterest App ID', 'iara-native-ai-social-media-auto-poster' ), 'pinterest_app_id', $s['pinterest_app_id'], '', __( 'Copy App ID from your Pinterest developer app.', 'iara-native-ai-social-media-auto-poster' ), 'https://developers.pinterest.com/apps/' ); ?>
		<?php $this->secret_row( __( 'Pinterest App Secret', 'iara-native-ai-social-media-auto-poster' ), 'pinterest_app_secret', $s['pinterest_app_secret'], __( 'Copy App Secret from the same Pinterest app; it is stored encrypted.', 'iara-native-ai-social-media-auto-poster' ), 'https://developers.pinterest.com/apps/' ); ?>
		<?php $this->resource_row( __( 'Pinterest board', 'iara-native-ai-social-media-auto-poster' ), 'pinterest_board_id', $s['pinterest_board_id'], $resources, __( 'Connect Pinterest first; Iara Native AI Social Media Auto Poster lists boards returned by the API so you can choose the publishing destination.', 'iara-native-ai-social-media-auto-poster' ), 'https://developers.pinterest.com/docs/api/v5/boards-list/' ); ?>
		</tbody></table>
		<?php $this->oauth_controls( 'pinterest', __( 'Pinterest', 'iara-native-ai-social-media-auto-poster' ), $connection ); ?>
		<?php
	}

	/** @param array $s Settings. */
	private function bluesky_section( $s ) {
		?>
		<h2><?php esc_html_e( 'Bluesky', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<?php
		$this->setup_details(
			__( 'Configure Bluesky', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'Copy the publishing account handle from Bluesky account settings and enter it below.', 'iara-native-ai-social-media-auto-poster' ), 'https://bsky.app/settings/account', __( 'Open Bluesky account settings', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Create a dedicated App Password and paste it below. Do not use the normal account password.', 'iara-native-ai-social-media-auto-poster' ), 'https://bsky.app/settings/app-passwords', __( 'Create an App Password', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Keep https://bsky.social as the service URL unless the account is hosted on another AT Protocol PDS, then save the settings.', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://docs.bsky.app/docs/tutorials/creating-a-post'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->text_row( __( 'Bluesky handle', 'iara-native-ai-social-media-auto-poster' ), 'bluesky_handle', $s['bluesky_handle'], 'example.bsky.social', __( 'Enter the handle of the Bluesky account that will publish.', 'iara-native-ai-social-media-auto-poster' ), 'https://bsky.app/settings/account' ); ?>
		<?php $this->secret_row( __( 'Bluesky App Password', 'iara-native-ai-social-media-auto-poster' ), 'bluesky_app_password', $s['bluesky_app_password'], __( 'Create an App Password in Bluesky Settings; do not enter your normal account password.', 'iara-native-ai-social-media-auto-poster' ), 'https://bsky.app/settings/app-passwords' ); ?>
		<?php $this->text_row( __( 'Bluesky service URL', 'iara-native-ai-social-media-auto-poster' ), 'bluesky_service_url', $s['bluesky_service_url'], 'https://bsky.social', __( 'Most users should keep https://bsky.social. Change this only when the account uses another AT Protocol Personal Data Server.', 'iara-native-ai-social-media-auto-poster' ), 'https://docs.bsky.app/docs/advanced-guides/federation-architecture' ); ?>
		</tbody></table>
		<?php
	}

	/** @param array $s Settings. */
	private function tumblr_section( $s ) {
		$connection = ConnectionStore::get( 'tumblr' );
		$resources  = isset( $connection['resources'] ) && is_array( $connection['resources'] ) ? $connection['resources'] : array();
		?>
		<h2><?php esc_html_e( 'Tumblr', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<?php
		$this->setup_details(
			__( 'Configure Tumblr', 'iara-native-ai-social-media-auto-poster' ),
			array(
				array( __( 'Open Tumblr Applications and register or edit the application used by this site.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.tumblr.com/oauth/apps', __( 'Open Tumblr Applications', 'iara-native-ai-social-media-auto-poster' ) ),
				array( sprintf( /* translators: %s: OAuth callback URL */ __( 'Set its OAuth2 redirect URL to %s and copy the OAuth Consumer Key and Secret into the fields below.', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url() ), 'https://www.tumblr.com/oauth/apps', __( 'Open application settings', 'iara-native-ai-social-media-auto-poster' ) ),
				array( __( 'Save, click Connect with Tumblr, authorize write access, then choose the blog that will publish.', 'iara-native-ai-social-media-auto-poster' ) ),
			),
			'https://github.com/tumblr/docs/blob/master/api.md#oauth2-authorization'
		);
		?>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->readonly_row( __( 'OAuth callback URL', 'iara-native-ai-social-media-auto-poster' ), OAuthController::callback_url(), __( 'Register this exact callback URL in the Tumblr OAuth app.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.tumblr.com/oauth/apps' ); ?>
		<?php $this->text_row( __( 'Tumblr OAuth consumer key', 'iara-native-ai-social-media-auto-poster' ), 'tumblr_consumer_key', $s['tumblr_consumer_key'], '', __( 'Copy the OAuth consumer key/client ID from your Tumblr application.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.tumblr.com/oauth/apps' ); ?>
		<?php $this->secret_row( __( 'Tumblr consumer secret', 'iara-native-ai-social-media-auto-poster' ), 'tumblr_consumer_secret', $s['tumblr_consumer_secret'], __( 'Copy the Tumblr application secret. It is encrypted at rest.', 'iara-native-ai-social-media-auto-poster' ), 'https://www.tumblr.com/oauth/apps' ); ?>
		<?php $this->resource_row( __( 'Tumblr blog', 'iara-native-ai-social-media-auto-poster' ), 'tumblr_blog_identifier', $s['tumblr_blog_identifier'], $resources, __( 'Connect Tumblr first; then select one of the blogs for which the authorized user can publish.', 'iara-native-ai-social-media-auto-poster' ), 'https://github.com/tumblr/docs/blob/master/api.md' ); ?>
		</tbody></table>
		<?php $this->oauth_controls( 'tumblr', __( 'Tumblr', 'iara-native-ai-social-media-auto-poster' ), $connection ); ?>
		<?php
	}

	/** @param array $s Settings. */
	private function ai_section( $s ) {
		$connectors_url = admin_url( 'options-general.php?page=connectors' );
		$general_url    = admin_url( 'options-general.php' );
		$site_locale    = (string) get_option( 'WPLANG', '' );
		if ( '' === $site_locale ) {
			$site_locale = function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
		}
		?>
		<h2><?php esc_html_e( 'AI through WordPress Connectors', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<p><?php echo wp_kses_post( sprintf( /* translators: %1$s: connector settings URL, %2$s: WordPress AI Client docs URL. */ __( 'Iara Native AI Social Media Auto Poster never stores OpenAI, Google or Anthropic API keys and does not call those provider APIs directly. Configure providers in <a href="%1$s">Settings → Connectors</a>. The plugin then uses the provider-agnostic WordPress AI Client. See the <a href="%2$s" target="_blank" rel="noopener noreferrer">official WordPress AI Client documentation</a>.', 'iara-native-ai-social-media-auto-poster' ), esc_url( $connectors_url ), 'https://make.wordpress.org/core/2026/03/24/introducing-the-ai-client-in-wordpress-7-0/' ) ); ?></p>
		<p><?php echo wp_kses_post( sprintf( /* translators: %1$s: WordPress locale, %2$s: General Settings URL. */ __( 'AI-generated text and all visible text in generated infographics use the site language <strong>%1$s</strong>, configured in <a href="%2$s">Settings → General → Site Language</a>.', 'iara-native-ai-social-media-auto-poster' ), esc_html( str_replace( '_', '-', $site_locale ) ), esc_url( $general_url ) ) ); ?></p>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->checkbox_row( __( 'AI-generated copy', 'iara-native-ai-social-media-auto-poster' ), 'ai_enabled', ! empty( $s['ai_enabled'] ), __( 'When enabled, one source-grounded description is generated and reused across networks whenever the complete post fits. Character-limited networks fall back to the WordPress excerpt after reserving room for the link/CTA and taxonomy hashtags. Templates are used only as the last-resort fallback.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<tr><th scope="row"><label for="inaismap-ai-text-model"><?php esc_html_e( 'Preferred text model', 'iara-native-ai-social-media-auto-poster' ); ?></label></th><td>
		<select id="inaismap-ai-text-model" name="<?php echo esc_attr( Settings::OPTION ); ?>[ai_text_model]">
		<option value=""><?php esc_html_e( 'Automatic — let WordPress choose a compatible model', 'iara-native-ai-social-media-auto-poster' ); ?></option>
		<?php $this->model_options( Models::text_groups(), (string) $s['ai_text_model'] ); ?>
		<?php if ( '' !== (string) $s['ai_text_model'] && ! Models::is_allowed_text( (string) $s['ai_text_model'] ) ) : ?><option value="<?php echo esc_attr( $s['ai_text_model'] ); ?>" selected><?php echo esc_html( sprintf( /* translators: %s: previously saved model identifier */ __( 'Previously selected: %s', 'iara-native-ai-social-media-auto-poster' ), $s['ai_text_model'] ) ); ?></option><?php endif; ?>
		</select>
		<p class="description"><?php esc_html_e( 'This is a model preference, not a direct API binding. WordPress may fall back to another compatible connected model.', 'iara-native-ai-social-media-auto-poster' ); ?></p></td></tr>
		<?php $this->checkbox_row( __( 'AI-generated infographic image', 'iara-native-ai-social-media-auto-poster' ), 'ai_image_enabled', ! empty( $s['ai_image_enabled'] ), __( 'Generate one square illustrative infographic per post version and reuse it across supported networks. This can be enabled independently from AI-generated copy and requires an image-capable Connector.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<tr><th scope="row"><label for="inaismap-ai-image-model"><?php esc_html_e( 'Preferred image model', 'iara-native-ai-social-media-auto-poster' ); ?></label></th><td>
		<select id="inaismap-ai-image-model" name="<?php echo esc_attr( Settings::OPTION ); ?>[ai_image_model]">
		<option value=""><?php esc_html_e( 'Automatic — let WordPress choose a compatible image model', 'iara-native-ai-social-media-auto-poster' ); ?></option>
		<?php $this->model_options( Models::image_groups(), (string) $s['ai_image_model'] ); ?>
		<?php if ( '' !== (string) $s['ai_image_model'] && ! Models::is_allowed_image( (string) $s['ai_image_model'] ) ) : ?><option value="<?php echo esc_attr( $s['ai_image_model'] ); ?>" selected><?php echo esc_html( sprintf( /* translators: %s: previously saved model identifier */ __( 'Previously selected: %s', 'iara-native-ai-social-media-auto-poster' ), $s['ai_image_model'] ) ); ?></option><?php endif; ?>
		</select>
		<p class="description"><?php esc_html_e( 'OpenAI and Google currently expose image-generation models in this curated list. Anthropic is intentionally absent because its current Claude models accept images as input but do not generate image output.', 'iara-native-ai-social-media-auto-poster' ); ?></p></td></tr>
		</tbody></table>
		<h3><?php esc_html_e( 'Artistic style — AI-generated images only', 'iara-native-ai-social-media-auto-poster' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Choose an aesthetic style for newly generated artwork. Automatic preserves the existing editorial look. This setting changes only the visual style instruction: it never changes the image model, generation method, square format, accuracy rules or your brand palette.', 'iara-native-ai-social-media-auto-poster' ); ?></p>
		<table class="form-table" role="presentation"><tbody>
		<tr><th scope="row"><label for="inaismap-ai-art-style"><?php esc_html_e( 'Artwork style', 'iara-native-ai-social-media-auto-poster' ); ?></label></th><td>
		<select id="inaismap-ai-art-style" name="<?php echo esc_attr( Settings::OPTION ); ?>[ai_art_style]">
		<option value="auto" <?php selected( $s['ai_art_style'], 'auto' ); ?>><?php esc_html_e( 'Automatic — existing editorial style', 'iara-native-ai-social-media-auto-poster' ); ?></option>
		<?php foreach ( ArtStyles::groups() as $group_label => $options ) : ?>
		<optgroup label="<?php echo esc_attr( $group_label ); ?>">
		<?php foreach ( $options as $style_key => $style_label ) : ?>
		<option value="<?php echo esc_attr( $style_key ); ?>" <?php selected( $s['ai_art_style'], $style_key ); ?>><?php echo esc_html( $style_label ); ?></option>
		<?php endforeach; ?>
		</optgroup>
		<?php endforeach; ?>
		<option value="other" <?php selected( $s['ai_art_style'], 'other' ); ?>><?php esc_html_e( 'Other — specify your own style', 'iara-native-ai-social-media-auto-poster' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Examples: Anime, Cartoonish, watercolor, pixel art, Art Deco, photorealistic, technical drawing and dozens more. Styles affect only generated images, not existing attachments.', 'iara-native-ai-social-media-auto-poster' ); ?></p></td></tr>
		<tr><th scope="row"><label for="inaismap-ai-art-style-custom"><?php esc_html_e( 'Other style description', 'iara-native-ai-social-media-auto-poster' ); ?></label></th><td>
		<input type="text" id="inaismap-ai-art-style-custom" class="regular-text" maxlength="200" name="<?php echo esc_attr( Settings::OPTION ); ?>[ai_art_style_custom]" value="<?php echo esc_attr( $s['ai_art_style_custom'] ); ?>" aria-describedby="inaismap-ai-art-style-custom-help" placeholder="<?php esc_attr_e( 'e.g. hand-cut felt collage with stitched edges', 'iara-native-ai-social-media-auto-poster' ); ?>">
		<p id="inaismap-ai-art-style-custom-help" class="description"><?php esc_html_e( 'Used only when Artwork style is set to Other; describe the visual medium or artistic appearance in up to 200 characters. Leave Automatic selected to preserve existing artwork behavior. The selected brand colors, if enabled, always take priority.', 'iara-native-ai-social-media-auto-poster' ); ?></p></td></tr>
		</tbody></table>
		<h3><?php esc_html_e( 'Visual brand guide — AI-generated images only', 'iara-native-ai-social-media-auto-poster' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Optional palette-first instructions for NEW AI-generated images: the canvas, lettering, primary accent and extra color have explicit roles. Existing images and website styles remain unchanged. AI renderers may approximate typefaces and HEX values; review generated art before publishing.', 'iara-native-ai-social-media-auto-poster' ); ?></p>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->checkbox_row( __( 'Use visual brand guide', 'iara-native-ai-social-media-auto-poster' ), 'ai_brand_enabled', ! empty( $s['ai_brand_enabled'] ), __( 'Include the site palette and typography direction in AI image generation.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		<tr><th scope="row"><label for="inaismap-ai-brand-font"><?php esc_html_e( 'Font family', 'iara-native-ai-social-media-auto-poster' ); ?></label></th><td>
		<select id="inaismap-ai-brand-font" name="<?php echo esc_attr( Settings::OPTION ); ?>[ai_brand_font]">
		<?php foreach ( array( 'sans-serif' => __( 'Sans serif', 'iara-native-ai-social-media-auto-poster' ), 'humanist-sans' => __( 'Humanist sans serif', 'iara-native-ai-social-media-auto-poster' ), 'geometric-sans' => __( 'Geometric sans serif', 'iara-native-ai-social-media-auto-poster' ), 'serif' => __( 'Serif', 'iara-native-ai-social-media-auto-poster' ), 'monospace' => __( 'Monospace', 'iara-native-ai-social-media-auto-poster' ), 'montserrat' => 'Montserrat', 'poppins' => 'Poppins', 'inter' => 'Inter', 'roboto' => 'Roboto', 'arial' => 'Arial', 'georgia' => 'Georgia' ) as $font => $font_label ) : ?>
		<option value="<?php echo esc_attr( $font ); ?>" <?php selected( $s['ai_brand_font'], $font ); ?>><?php echo esc_html( $font_label ); ?></option>
		<?php endforeach; ?>
		</select></td></tr>
		<?php foreach ( array( 'ai_brand_background' => __( 'Background color', 'iara-native-ai-social-media-auto-poster' ), 'ai_brand_text' => __( 'Text color', 'iara-native-ai-social-media-auto-poster' ), 'ai_brand_accent' => __( 'Accent color', 'iara-native-ai-social-media-auto-poster' ), 'ai_brand_extra' => __( 'Extra color', 'iara-native-ai-social-media-auto-poster' ) ) as $key => $label ) : ?>
		<tr><th scope="row"><label for="inaismap-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input type="color" id="inaismap-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $s[ $key ] ); ?>"> <code><?php echo esc_html( $s[ $key ] ); ?></code><?php if ( 'ai_brand_extra' === $key ) : ?><p class="description"><?php esc_html_e( 'Secondary illustration color; initially matches the saved accent color on existing installations until customized.', 'iara-native-ai-social-media-auto-poster' ); ?></p><?php endif; ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}

	/** @param array $s Settings. */
	private function templates_section( $s ) {
		?>
		<h2><?php esc_html_e( 'Per-network templates — deterministic fallback', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<p><?php esc_html_e( 'Templates are used when AI is disabled or only as the last-resort fallback when AI/source-based copy cannot be prepared safely. Available placeholders:', 'iara-native-ai-social-media-auto-poster' ); ?></p>
		<p><code>{title}</code> <code>{excerpt}</code> <code>{content}</code> <code>{paragraph}</code> <code>{url}</code> <code>{site}</code> <code>{domain}</code> <code>{category}</code> <code>{tags}</code> <code>{hashtags}</code></p>
		<table class="form-table" role="presentation"><tbody>
		<?php foreach ( Settings::networks() as $network => $label ) : $key = $network . '_template'; ?>
		<tr><th scope="row"><label for="inaismap-template-<?php echo esc_attr( $network ); ?>"><?php echo esc_html( $label ); ?></label></th><td>
		<textarea id="inaismap-template-<?php echo esc_attr( $network ); ?>" class="large-text code" rows="7" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( (string) $s[ $key ] ); ?></textarea>
		<p class="description"><?php echo esc_html( sprintf( /* translators: %s: social network name */ __( 'Fallback text for %s. Put {category}, {tags} or {hashtags} where you want normalized hashtags to appear; placing them at the end is recommended.', 'iara-native-ai-social-media-auto-poster' ), $label ) ); ?></p></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}

	/** @param array $s Settings. */
	private function privacy_section( $s ) {
		?>
		<h2><?php esc_html_e( 'Data lifecycle', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<table class="form-table" role="presentation"><tbody>
		<?php $this->checkbox_row( __( 'Delete plugin data on uninstall', 'iara-native-ai-social-media-auto-poster' ), 'delete_data_on_uninstall', ! empty( $s['delete_data_on_uninstall'] ), __( 'When checked, uninstall removes plugin settings, OAuth connections, queue rows, cached AI-copy metadata and generated-image tracking metadata. Generated Media Library attachments remain WordPress content.', 'iara-native-ai-social-media-auto-poster' ) ); ?>
		</tbody></table>
		<?php
	}

	/** Queue diagnostics and controls. */
	private function queue_section() {
		$run_url = wp_nonce_url( admin_url( 'admin-post.php?action=inaismap_run_queue' ), 'inaismap_run_queue' );
		$jobs    = ( new Repository() )->recent( 50 );
		?>
		<hr><h2><?php esc_html_e( 'Publishing queue', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
		<p><?php esc_html_e( 'Success confirms publication by a network, not visits, clicks or GA4 conversions. UTM traffic appears only in your separately configured analytics property when visitors actually arrive.', 'iara-native-ai-social-media-auto-poster' ); ?></p>
		<p><?php esc_html_e( 'Uncertain means a request might have been accepted without confirmation. Verify it directly on the destination before manually requeuing. Such jobs are never automatically retried.', 'iara-native-ai-social-media-auto-poster' ); ?></p>
		<p><a class="button button-secondary" href="<?php echo esc_url( $run_url ); ?>"><?php esc_html_e( 'Schedule queue processing', 'iara-native-ai-social-media-auto-poster' ); ?></a></p>
		<p class="description"><?php esc_html_e( 'Background web cron processes one destination per run to limit PHP worker occupation. On resource-constrained or high-traffic servers, use a system cron with WP-CLI and disable request-triggered WP-Cron to isolate social publishing from the web PHP-FPM pool.', 'iara-native-ai-social-media-auto-poster' ); ?></p>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'ID', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Post', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Network', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Status', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Attempts', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Last activity (site time)', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Remote ID', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Reason / next retry', 'iara-native-ai-social-media-auto-poster' ); ?></th><th><?php esc_html_e( 'Action', 'iara-native-ai-social-media-auto-poster' ); ?></th></tr></thead><tbody>
		<?php if ( empty( $jobs ) ) : ?>
		<tr><td colspan="9"><?php esc_html_e( 'No publishing jobs yet.', 'iara-native-ai-social-media-auto-poster' ); ?></td></tr>
		<?php else : foreach ( $jobs as $job ) : ?>
		<?php $last = isset( $job['updated_gmt'] ) ? get_date_from_gmt( $job['updated_gmt'], 'Y-m-d H:i:s' ) : ''; ?>
		<tr><td><?php echo esc_html( (string) $job['id'] ); ?></td><td><a href="<?php echo esc_url( get_edit_post_link( (int) $job['post_id'], 'url' ) ?: '#' ); ?>"><?php echo esc_html( get_the_title( (int) $job['post_id'] ) ?: '#' . (int) $job['post_id'] ); ?></a></td><td><?php echo esc_html( ucfirst( (string) $job['network'] ) ); ?></td><td><?php echo esc_html( (string) $job['status'] ); ?></td><td><?php echo esc_html( (string) $job['attempts'] ); ?></td><td><?php echo esc_html( $last ); ?></td><td><?php echo esc_html( isset( $job['remote_id'] ) ? (string) $job['remote_id'] : '' ); ?></td><td><?php echo esc_html( Diagnostics::stored( isset( $job['last_error'] ) ? $job['last_error'] : '' ) ); ?>
		<?php if ( 'retry' === $job['status'] && ! empty( $job['next_attempt_gmt'] ) ) : ?><small><?php echo esc_html( sprintf( /* translators: %s: next attempt local time. */ __( 'Next attempt: %s', 'iara-native-ai-social-media-auto-poster' ), get_date_from_gmt( $job['next_attempt_gmt'], 'Y-m-d H:i:s' ) ) ); ?></small><?php endif; ?></td><td>
		<?php if ( in_array( $job['status'], array( 'failed', 'retry' ), true ) ) : $retry = wp_nonce_url( admin_url( 'admin-post.php?action=inaismap_retry_job&job_id=' . absint( $job['id'] ) ), 'inaismap_retry_job_' . absint( $job['id'] ) ); ?><a href="<?php echo esc_url( $retry ); ?>"><?php esc_html_e( 'Retry now', 'iara-native-ai-social-media-auto-poster' ); ?></a><?php endif; ?>
		<?php if ( 'uncertain' === $job['status'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="inaismap_retry_job"><input type="hidden" name="job_id" value="<?php echo esc_attr( (string) absint( $job['id'] ) ); ?>">
		<?php wp_nonce_field( 'inaismap_retry_job_' . absint( $job['id'] ) ); ?>
		<label><input type="checkbox" name="inaismap_reviewed" value="1" required> <?php esc_html_e( 'I checked the network and verified no duplicate publication.', 'iara-native-ai-social-media-auto-poster' ); ?></label>
		<?php submit_button( __( 'Requeue after review', 'iara-native-ai-social-media-auto-poster' ), 'secondary small', 'submit', false ); ?>
		</form>
		<?php endif; ?></td></tr>
		<?php endforeach; endif; ?>
		</tbody></table>
		<?php
	}

	/** @param string $network Network. @param string $label Label. @param array $connection Connection. */
	private function oauth_controls( $network, $label, $connection ) {
		$connected = 'threads' === $network ? ConnectionStore::connected( 'threads' ) : ! empty( $connection['access_token'] );
		$ready     = $this->oauth_ready( $network );
		$connect    = wp_nonce_url( admin_url( 'admin-post.php?action=inaismap_oauth_connect&network=' . rawurlencode( $network ) ), 'inaismap_oauth_connect_' . $network );
		$disconnect = wp_nonce_url( admin_url( 'admin-post.php?action=inaismap_oauth_disconnect&network=' . rawurlencode( $network ) ), 'inaismap_oauth_disconnect_' . $network );
		$refresh    = wp_nonce_url( admin_url( 'admin-post.php?action=inaismap_oauth_refresh&network=' . rawurlencode( $network ) ), 'inaismap_oauth_refresh_' . $network );
		?>
		<p><strong><?php echo esc_html( $label ); ?>:</strong> <?php echo $connected ? esc_html__( 'Connected', 'iara-native-ai-social-media-auto-poster' ) : esc_html__( 'Not connected', 'iara-native-ai-social-media-auto-poster' ); ?>
</p>
		<p><?php if ( ! $ready ) : ?><span class="button disabled" aria-disabled="true"><?php echo esc_html( sprintf( /* translators: %s: network */ __( 'Connect with %s', 'iara-native-ai-social-media-auto-poster' ), $label ) ); ?></span> <span class="description"><?php esc_html_e( 'Save the required app ID/client ID and secret first.', 'iara-native-ai-social-media-auto-poster' ); ?></span><?php elseif ( $connected ) : ?><a class="button" href="<?php echo esc_url( $connect ); ?>"><?php echo esc_html( sprintf( /* translators: %s: network */ __( 'Reconnect %s', 'iara-native-ai-social-media-auto-poster' ), $label ) ); ?></a> <a class="button" href="<?php echo esc_url( $refresh ); ?>"><?php esc_html_e( 'Refresh destinations', 'iara-native-ai-social-media-auto-poster' ); ?></a> <a class="button-link-delete" href="<?php echo esc_url( $disconnect ); ?>"><?php esc_html_e( 'Disconnect', 'iara-native-ai-social-media-auto-poster' ); ?></a><?php else : ?><a class="button button-secondary" href="<?php echo esc_url( $connect ); ?>"><?php echo esc_html( sprintf( /* translators: %s: network */ __( 'Connect with %s', 'iara-native-ai-social-media-auto-poster' ), $label ) ); ?></a><?php endif; ?></p>
		<?php
	}

	/** @param string $network Network key. @return bool */
	private function oauth_ready( $network ) {
		$s = Settings::all();
		switch ( $network ) {
			case 'meta':
				return '' !== trim( (string) $s['meta_app_id'] ) && '' !== trim( Settings::secret( 'meta_app_secret' ) );
			case 'threads':
				return '' !== trim( (string) $s['threads_app_id'] ) && '' !== trim( Settings::secret( 'threads_app_secret' ) );
			case 'x':
				return '' !== trim( (string) $s['x_client_id'] ) && '' !== trim( Settings::secret( 'x_client_secret' ) );
			case 'linkedin':
				return '' !== trim( (string) $s['linkedin_client_id'] ) && '' !== trim( Settings::secret( 'linkedin_client_secret' ) );
			case 'pinterest':
				return '' !== trim( (string) $s['pinterest_app_id'] ) && '' !== trim( Settings::secret( 'pinterest_app_secret' ) );
			case 'tumblr':
				return '' !== trim( (string) $s['tumblr_consumer_key'] ) && '' !== trim( Settings::secret( 'tumblr_consumer_secret' ) );
		}
		return false;
	}

	/** Invite constructive, optional feedback without conditioning any functionality on a review. */
	private function review_section() {
		?>
		<div class="inaismap-review" style="max-width:920px;border-top:1px solid #c3c4c7;margin-top:24px;padding-top:12px">
			<h2><?php esc_html_e( 'Help improve Iara Native AI Social Media Auto Poster', 'iara-native-ai-social-media-auto-poster' ); ?></h2>
			<p><?php esc_html_e( 'If this plugin has helped your publishing workflow, an honest review — including what could improve — helps other site owners decide and helps the project team prioritize maintenance and future improvements. Reviews are entirely optional and do not affect functionality or support.', 'iara-native-ai-social-media-auto-poster' ); ?></p>
			<p><a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/iara-native-ai-social-media-auto-poster/reviews/#new-post' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Write an honest review on WordPress.org', 'iara-native-ai-social-media-auto-poster' ); ?></a></p>
		</div>
		<?php
	}

	/** @param array $s Settings. */
	private function warnings( $s ) {
		if ( 0 !== stripos( OAuthController::callback_url(), 'https://' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'OAuth providers generally require HTTPS redirect URLs. Configure HTTPS for wp-admin before connecting LinkedIn, Pinterest or Tumblr.', 'iara-native-ai-social-media-auto-poster' ) . '</p></div>';
		}
		if ( ! empty( $s['ai_brand_enabled'] ) && $this->contrast_ratio( (string) $s['ai_brand_background'], (string) $s['ai_brand_text'] ) < 4.5 ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The AI brand guide uses text/background colors with low contrast. For readable graphics, aim for a contrast ratio of at least 4.5:1.', 'iara-native-ai-social-media-auto-poster' ) . '</p></div>';
		}
		if ( ! empty( $s['ai_enabled'] ) && ! function_exists( 'wp_ai_client_prompt' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'AI is enabled, but the WordPress AI Client is unavailable. Iara Native AI Social Media Auto Poster will use templates until the AI Client/Connectors capability is available.', 'iara-native-ai-social-media-auto-poster' ) . '</p></div>';
		}
	}

	/** Relative WCAG sRGB contrast for preview guidance; never overrides brand choices. */
	private function contrast_ratio( $background, $foreground ) {
		$light = array();
		foreach ( array( $background, $foreground ) as $hex ) {
			if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $hex ) ) { return 21.0; }
			$components = array();
			foreach ( array( 1, 3, 5 ) as $offset ) {
				$value = hexdec( substr( $hex, $offset, 2 ) ) / 255;
				$components[] = $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
			}
			$light[] = 0.2126 * $components[0] + 0.7152 * $components[1] + 0.0722 * $components[2];
		}
		return ( max( $light ) + 0.05 ) / ( min( $light ) + 0.05 );
	}

	/** Show redirect notices. */
	private function notice() {
		$notice = isset( $_GET['inaismap_notice'] ) ? sanitize_key( wp_unslash( $_GET['inaismap_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only feedback selector.
		$message = isset( $_GET['inaismap_message'] ) ? sanitize_text_field( wp_unslash( $_GET['inaismap_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only escaped feedback.
		$map = array(
			'queue-run'          => array( 'success', __( 'Queue processing was scheduled. Progress appears in the table as background jobs finish.', 'iara-native-ai-social-media-auto-poster' ) ),
			'retried'            => array( 'success', __( 'The job was returned to the queue.', 'iara-native-ai-social-media-auto-poster' ) ),
			'oauth-connected'       => array( 'success', __( 'The social account was connected and available publishing resources were discovered.', 'iara-native-ai-social-media-auto-poster' ) ),
			'destinations-refreshed'=> array( 'success', __( 'Publishing destinations were refreshed.', 'iara-native-ai-social-media-auto-poster' ) ),
			'oauth-warning'         => array( 'warning', '' !== $message ? $message : __( 'The account was authorized, but one or more publishing destinations could not be discovered.', 'iara-native-ai-social-media-auto-poster' ) ),
			'oauth-disconnected'    => array( 'success', __( 'The social account was disconnected.', 'iara-native-ai-social-media-auto-poster' ) ),
			'oauth-error'           => array( 'error', '' !== $message ? $message : __( 'The social authorization could not be completed.', 'iara-native-ai-social-media-auto-poster' ) ),
		);
		if ( isset( $map[ $notice ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $map[ $notice ][0] ) . ' is-dismissible"><p>' . esc_html( $map[ $notice ][1] ) . '</p></div>';
		}
	}

	/** @param array $groups Model groups. @param string $selected Selected model. */
	private function model_options( $groups, $selected ) {
		foreach ( $groups as $provider => $models ) {
			echo '<optgroup label="' . esc_attr( $provider ) . '">';
			foreach ( $models as $id => $label ) {
				echo '<option value="' . esc_attr( $id ) . '" ' . selected( $selected, $id, false ) . '>' . esc_html( $label . ' — ' . $id ) . '</option>';
			}
			echo '</optgroup>';
		}
	}

	/** @param string $label Label. @param string $key Key. @param mixed $value Value. @param string $placeholder Placeholder. @param string $help Help. @param string $url Docs. */
	private function text_row( $label, $key, $value, $placeholder = '', $help = '', $url = '' ) {
		?><tr><th scope="row"><label for="inaismap-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input id="inaismap-<?php echo esc_attr( $key ); ?>" class="regular-text" type="text" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php $this->help( $help, $url ); ?></td></tr><?php
	}

	/** @param string $label Label. @param string $key Key. @param mixed $stored Stored. @param string $help Help. @param string $url Docs. */
	private function secret_row( $label, $key, $stored, $help, $url ) {
		$placeholder = '' !== (string) $stored ? __( 'Saved — leave blank to keep', 'iara-native-ai-social-media-auto-poster' ) : '';
		?><tr><th scope="row"><label for="inaismap-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input id="inaismap-<?php echo esc_attr( $key ); ?>" class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="" placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php $this->help( $help, $url ); ?></td></tr><?php
	}

	/** @param string $label Label. @param string $value Value. @param string $help Help. @param string $url Docs. */
	private function readonly_row( $label, $value, $help, $url ) {
		?><tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><input class="large-text code" type="text" readonly value="<?php echo esc_attr( $value ); ?>"><?php $this->help( $help, $url ); ?></td></tr><?php
	}

	/** @param string $label Label. @param string $key Key. @param string $selected Selected. @param array $resources Resources. @param string $help Help. @param string $url Docs. */
	private function resource_row( $label, $key, $selected, $resources, $help, $url ) {
		$empty_label = empty( $resources ) ? __( '— No destinations discovered —', 'iara-native-ai-social-media-auto-poster' ) : __( '— Select a destination —', 'iara-native-ai-social-media-auto-poster' );
		?><tr><th scope="row"><label for="inaismap-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><select id="inaismap-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"><option value=""><?php echo esc_html( $empty_label ); ?></option><?php foreach ( $resources as $id => $name ) : ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $selected, $id ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?></select><?php $this->help( $help, $url ); ?></td></tr><?php
	}

	/** @param string $label Label. @param string $key Key. @param mixed $value Value. @param array $resources Suggested values. @param string $placeholder Placeholder. @param string $help Help. @param string $url Docs. */
	private function datalist_row( $label, $key, $value, $resources, $placeholder, $help, $url ) {
		$list_id = 'inaismap-list-' . sanitize_html_class( $key );
		?><tr><th scope="row"><label for="inaismap-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input id="inaismap-<?php echo esc_attr( $key ); ?>" class="regular-text" type="text" list="<?php echo esc_attr( $list_id ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>"><datalist id="<?php echo esc_attr( $list_id ); ?>"><?php foreach ( $resources as $id => $name ) : ?><option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $name ); ?></option><?php endforeach; ?></datalist><?php $this->help( $help, $url ); ?></td></tr><?php
	}

	/** @param string $label Label. @param string $key Key. @param bool $checked Checked. @param string $help Help. */
	private function checkbox_row( $label, $key, $checked, $help ) {
		?><tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?>> <?php echo esc_html( $help ); ?></label></td></tr><?php
	}

	/** @param string $label Label. @param string $key Key. @param int $value Value. @param int $min Min. @param int $max Max. @param string $help Help. */
	private function number_row( $label, $key, $value, $min, $max, $help ) {
		?><tr><th scope="row"><label for="inaismap-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input id="inaismap-<?php echo esc_attr( $key ); ?>" type="number" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $value ); ?>"><p class="description"><?php echo esc_html( $help ); ?></p></td></tr><?php
	}

	/**
	 * Render concise, collapsible setup instructions for a network.
	 *
	 * @param string $summary  Details summary.
	 * @param array  $steps    Setup steps. Each item is array( text, url?, link_label? ).
	 * @param string $docs_url Official documentation URL.
	 */
	private function setup_details( $summary, $steps, $docs_url ) {
		?>
		<details class="inaismap-setup-details" style="max-width:900px;margin:8px 0 14px">
			<summary><strong><?php echo esc_html( $summary ); ?></strong></summary>
			<ol style="margin:10px 0 8px 24px">
				<?php foreach ( $steps as $step ) : ?>
					<li style="margin-bottom:6px">
						<?php if ( ! empty( $step[1] ) ) : ?>
							<a href="<?php echo esc_url( $step[1] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( isset( $step[0] ) ? $step[0] : '' ); ?></a>
						<?php else : ?>
							<?php echo esc_html( isset( $step[0] ) ? $step[0] : '' ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( '' !== $docs_url ) : ?>
				<p style="margin:8px 0 0"><a href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Official documentation', 'iara-native-ai-social-media-auto-poster' ); ?></a></p>
			<?php endif; ?>
		</details>
		<?php
	}

	/**
	 * Build a direct Meta developer-dashboard URL when the App ID is known.
	 *
	 * @param string $app_id App ID.
	 * @param string $path   Dashboard path.
	 * @return string
	 */
	private function meta_app_url( $app_id, $path ) {
		$app_id = preg_replace( '/[^0-9]/', '', (string) $app_id );
		if ( '' === $app_id ) {
			return 'https://developers.facebook.com/apps/';
		}
		return 'https://developers.facebook.com/apps/' . rawurlencode( $app_id ) . '/' . ltrim( $path, '/' );
	}

	/** @param string $help Help. @param string $url URL. */
	private function help( $help, $url ) {
		if ( '' === $help && '' === $url ) {
			return;
		}
		if ( '' !== $url && '' !== $help ) {
			echo '<p class="description"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $help ) . '</a>';
		} else {
			echo '<p class="description">' . esc_html( $help );
		}
		echo '</p>';
	}
}

<?php

class Aec_Admin_Page_Settings
{
	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string $plugin_name The string used to uniquely identify this plugin.
	 */
	private $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string $version The current version of the plugin.
	 */
	private $version;

	/**
	 * The current extranet metabox properties.
	 *
	 * @since    1.3
	 * @access   protected
	 * @var      array $extranet_domain The current version of the plugin.
	 */
	private $extranet_domain;
	/**
	 * The current settings of the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      array $settings The current settings of the plugin.
	 */
	private $settings;

	const META_NAME = 'arc_extranet_domain';
	const NONCE_KEY = Aec_Admin_Page_Settings::META_NAME . '_nonce';
	const NONCE_ACTION = Aec_Admin_Page_Settings::META_NAME . '_do_nonce';

	public function __construct( $plugin_name, $version, $settings )
	{
		$this->plugin_name = $plugin_name;
		$this->version = $version;
		$this->settings = $settings;
	}

	/**
	 * Initialize extranet metabox
	 *
	 * @since     1.3
	 */
	public function init_extranet_domain( $domains )
	{
		$options = array_map( function ( $value ) {
			return [ 'option' => $value['kiosque_url'], 'text' => $value['kiosque_url'] ];
		}, $domains );

		$this->extranet_domain['options'] = array_filter( $options, function ( $option ) {
			return $option['option'] != "";
		} );

	}

	/**
	 * Add extranet metabox
	 *
	 * @since     1.3
	 */
	public function add_extranet_metabox()
	{
		$domains = $this->fetch_parent_domain();
		if( $domains )
		{
			$this->init_extranet_domain( $domains );
			if( count( $this->extranet_domain['options'] ) > 0 )
			{
				add_meta_box( 'extranet_domain_metabox', 'Extranet Domain', array( $this, 'extranet_box_html' ), 'page', 'side' );
			}
		}
	}

	/**
	 * Extranet metabox content
	 *
	 * @param $post
	 */
	public function extranet_box_html( $post )
	{
		$value = get_post_meta( $post->ID, Aec_Admin_Page_Settings::META_NAME, true );

		wp_nonce_field( Aec_Admin_Page_Settings::NONCE_ACTION, Aec_Admin_Page_Settings::NONCE_KEY );

		?>
        <label for="extranet_domain_field">
            <strong>
                <?php echo esc_html( AEC()->t( 'Select the domain to use' ) ) ?>
            </strong>
        </label>
        <select name="<?php echo esc_attr( Aec_Admin_Page_Settings::META_NAME ) ?>" id="extranet_domain_field" class="postbox">
            <option value="">
                <?php echo esc_html( AEC()->t( 'Default domain' ) ) ?>
                (<?php echo esc_html( AEC()->get_client_extranet_domain() ) ?>)
            </option>
			<?php foreach( $this->extranet_domain['options'] as $option ) : ?>
                <option value="<?php echo esc_attr( $option['option'] ) ?>" <?php echo $value === $option['option'] ? ' selected' : '' ?>>
					<?php echo esc_html( $option['text'] ) ?>
                </option>
			<?php endforeach; ?>
        </select>
		<?php
	}

	/**
	 * Extranet metabox save / update
	 *
	 * @param $postID
	 * @return mixed
	 */
	public function extranet_domain_on_save( $postID )
	{
		$submitted_nonce = isset( $_POST[Aec_Admin_Page_Settings::NONCE_KEY] ) ? sanitize_text_field( wp_unslash( $_POST[Aec_Admin_Page_Settings::NONCE_KEY] ) ) : null;
		$submitted_post_id = isset( $_POST['ID'] ) ? sanitize_text_field( wp_unslash( $_POST['ID'] ) ) : null;
		$is_nonce_valid = $submitted_nonce && wp_verify_nonce( $submitted_nonce, Aec_Admin_Page_Settings::NONCE_ACTION );
		$is_post_valid = $submitted_post_id && $submitted_post_id == $postID;
		$is_doing_autosave = defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE;

		if( !$is_nonce_valid || !$is_post_valid || $is_doing_autosave )
		{
			return $postID;
		}

		$old = get_post_meta( $postID, Aec_Admin_Page_Settings::META_NAME, true );
		$new = isset( $_POST[Aec_Admin_Page_Settings::META_NAME] ) ? sanitize_text_field( wp_unslash( $_POST[Aec_Admin_Page_Settings::META_NAME] ) ) : null;

        if( !$old && $new )
        {
            add_post_meta( $postID, Aec_Admin_Page_Settings::META_NAME, $new, true );
        }
        elseif( $old && $new )
        {
            update_post_meta( $postID, Aec_Admin_Page_Settings::META_NAME, $new, $old );
        }
        elseif( $old && !$new )
        {
            $this->extranet_domain_on_delete( $postID );
        }

		return $postID;
	}


	/**
	 * Extranet metabox delete
	 *
	 * @param $postID
	 * @return mixed
	 */
	public function extranet_domain_on_delete( $postID )
	{
		delete_post_meta( $postID, Aec_Admin_Page_Settings::META_NAME );
		return $postID;
	}


	private function fetch_parent_domain()
	{
		$response = wp_remote_get( $this->settings['app_url'] . '/api/private/wp-editor/v1/establishments?returnParent=true', array( 'headers' => array( 'api_key' => $this->settings['api_key'] ) ) );

		if( !is_wp_error( $response ) && !empty($response['body']) )
		{
			$body = json_decode( $response['body'], true );
			if( array_key_exists( 'message', $body ) )
			{
				return null;
			}
			else
			{
				return $body;
			}
		}
		else
		{
			return null;
		}

	}
}

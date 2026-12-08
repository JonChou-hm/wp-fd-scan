<?php
/**
 * Registry of built-in and custom networks.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Networks {

	/** @var Settings */
	private $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Built-in networks. `kind`: link (share URL), copy, print, native, mastodon.
	 * Colors are accessible shades for white text (≥ 4.5:1).
	 */
	public static function builtin() {
		$n = array(
			'facebook'  => array( 'name' => 'Facebook', 'glyph' => 'f', 'color' => '#1464d0', 'label' => __( 'Share', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://www.facebook.com/sharer/sharer.php?u={url}' ),
			'x'         => array( 'name' => 'X', 'glyph' => 'X', 'color' => '#000000', 'label' => __( 'Post', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://x.com/intent/post?url={url}&text={title}' ),
			'linkedin'  => array( 'name' => 'LinkedIn', 'glyph' => 'in', 'color' => '#0a66c2', 'label' => __( 'Share', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://www.linkedin.com/sharing/share-offsite/?url={url}' ),
			'whatsapp'  => array( 'name' => 'WhatsApp', 'glyph' => 'WA', 'color' => '#075e54', 'label' => __( 'Send', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://api.whatsapp.com/send?text={title}%20{url}', 'opens' => 'tab' ),
			'pinterest' => array( 'name' => 'Pinterest', 'glyph' => 'P', 'color' => '#bd081c', 'label' => __( 'Save', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://pinterest.com/pin/create/button/?url={url}&media={image}&description={title}' ),
			'reddit'    => array( 'name' => 'Reddit', 'glyph' => 'r/', 'color' => '#c23b00', 'label' => __( 'Share', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://www.reddit.com/submit?url={url}&title={title}' ),
			'telegram'  => array( 'name' => 'Telegram', 'glyph' => 'TG', 'color' => '#1a7fb5', 'label' => __( 'Send', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://t.me/share/url?url={url}&text={title}' ),
			'threads'   => array( 'name' => 'Threads', 'glyph' => '@', 'color' => '#000000', 'label' => __( 'Post', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://www.threads.net/intent/post?text={title}%20{url}', 'note' => __( 'New', 'brigade-social-share' ) ),
			'bluesky'   => array( 'name' => 'Bluesky', 'glyph' => 'BS', 'color' => '#0062c4', 'label' => __( 'Post', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'https://bsky.app/intent/compose?text={title}%20{url}', 'note' => __( 'New', 'brigade-social-share' ) ),
			'mastodon'  => array( 'name' => 'Mastodon', 'glyph' => 'M', 'color' => '#563acc', 'label' => __( 'Post', 'brigade-social-share' ), 'kind' => 'mastodon', 'url' => '/share?text={title}%20{url}', 'note' => __( 'New', 'brigade-social-share' ) ),
			'email'     => array( 'name' => __( 'Email', 'brigade-social-share' ), 'glyph' => '✉', 'color' => '#4b5563', 'label' => __( 'Email', 'brigade-social-share' ), 'kind' => 'link', 'url' => 'mailto:?subject={title}&body={url}', 'opens' => 'same' ),
			'copy'      => array( 'name' => __( 'Copy link', 'brigade-social-share' ), 'glyph' => '⧉', 'color' => '#232439', 'label' => __( 'Copy link', 'brigade-social-share' ), 'kind' => 'copy', 'url' => '' ),
			'print'     => array( 'name' => __( 'Print', 'brigade-social-share' ), 'glyph' => '⎙', 'color' => '#4b5563', 'label' => __( 'Print', 'brigade-social-share' ), 'kind' => 'print', 'url' => '' ),
			'native'    => array( 'name' => __( 'Native share', 'brigade-social-share' ), 'glyph' => '↗', 'color' => '#232439', 'label' => __( 'More', 'brigade-social-share' ), 'kind' => 'native', 'url' => '', 'note' => __( 'Mobile', 'brigade-social-share' ) ),
		);
		foreach ( $n as $id => $net ) {
			$n[ $id ] = wp_parse_args(
				$net,
				array( 'id' => $id, 'opens' => 'popup', 'note' => '', 'custom' => false, 'icon' => null )
			);
		}
		return $n;
	}

	/**
	 * All networks keyed by id (built-in + custom), filterable.
	 */
	public function all() {
		$all = self::builtin();
		foreach ( (array) $this->settings->value( 'custom_networks', array() ) as $c ) {
			$all[ $c['id'] ] = array(
				'id'     => $c['id'],
				'name'   => $c['name'],
				'glyph'  => $c['icon']['letters'],
				'icon'   => $c['icon'],
				'color'  => $c['keep_original'] ? $c['color'] : Color::accessible( $c['color'] ),
				'label'  => $c['label'],
				'kind'   => 'link',
				'url'    => $c['url'],
				'opens'  => $c['opens'],
				'note'   => '',
				'custom' => true,
			);
		}
		/**
		 * Filter the network registry.
		 *
		 * @param array $all Networks keyed by id.
		 */
		return apply_filters( 'brigade_share_networks', $all );
	}

	public function get( $id ) {
		$all = $this->all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	public function exists( $id ) {
		return null !== $this->get( $id );
	}

	/**
	 * Build the share URL for a network from a template, encoding every placeholder.
	 *
	 * @param string $template URL template with {url} {title} {excerpt} {image}.
	 * @param array  $data     Raw values.
	 * @return string
	 */
	public static function build_url( $template, array $data ) {
		$map = array();
		foreach ( array( 'url', 'title', 'excerpt', 'image' ) as $key ) {
			$map[ '{' . $key . '}' ] = rawurlencode( isset( $data[ $key ] ) ? (string) $data[ $key ] : '' );
		}
		return strtr( $template, $map );
	}
}

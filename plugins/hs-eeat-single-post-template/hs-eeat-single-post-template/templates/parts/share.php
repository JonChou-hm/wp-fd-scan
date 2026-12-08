<?php
/**
 * Share buttons: plain share links (no scripts from the networks) and a
 * copy-link button.
 *
 * Override: copy to <theme>/hs-eeat-single-post-template/parts/share.php.
 *
 * @package HelloSatya\EEATPostTemplate
 *
 * @var array $args { @type array $data Data::for_post(). @type string $context "sidebar" or "inline". }
 */

use HelloSatya\EEATPostTemplate\Frontend\Frontend;

defined( 'ABSPATH' ) || exit;

$eeat_pt_url   = rawurlencode( (string) $args['data']['url'] );
$eeat_pt_title = rawurlencode( wp_specialchars_decode( wp_strip_all_tags( (string) $args['data']['title'] ), ENT_QUOTES ) );

$eeat_pt_networks = array(
	'x'        => array(
		'label' => __( 'Share on X', 'hs-eeat-single-post-template' ),
		'url'   => 'https://x.com/intent/post?url=' . $eeat_pt_url . '&text=' . $eeat_pt_title,
	),
	'linkedin' => array(
		'label' => __( 'Share on LinkedIn', 'hs-eeat-single-post-template' ),
		'url'   => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $eeat_pt_url,
	),
	'facebook' => array(
		'label' => __( 'Share on Facebook', 'hs-eeat-single-post-template' ),
		'url'   => 'https://www.facebook.com/sharer/sharer.php?u=' . $eeat_pt_url,
	),
	'whatsapp' => array(
		'label' => __( 'Share on WhatsApp', 'hs-eeat-single-post-template' ),
		'url'   => 'https://wa.me/?text=' . $eeat_pt_title . '%20' . $eeat_pt_url,
	),
	'mail'     => array(
		'label' => __( 'Share by email', 'hs-eeat-single-post-template' ),
		'url'   => 'mailto:?subject=' . $eeat_pt_title . '&body=' . $eeat_pt_url,
	),
);

/**
 * Filters the share buttons: service name (an icon of the core Social Icon block) => label and link.
 *
 * @param array $networks Share buttons.
 * @param array $data     Data::for_post().
 */
$eeat_pt_networks = (array) apply_filters( 'eeat_pt_share_networks', $eeat_pt_networks, $args['data'] );
?>
<div class="eeat-pt-share eeat-pt-share--<?php echo esc_attr( $args['context'] ); ?>">
	<p class="eeat-pt-sidebar__title"><?php esc_html_e( 'Share this post', 'hs-eeat-single-post-template' ); ?></p>
	<ul class="eeat-pt-share__list">
		<?php foreach ( $eeat_pt_networks as $eeat_pt_service => $eeat_pt_network ) : ?>
			<li>
				<a class="eeat-pt-icon-button eeat-pt-icon-button--<?php echo esc_attr( $eeat_pt_service ); ?>" href="<?php echo esc_url( $eeat_pt_network['url'], array( 'https', 'mailto' ) ); ?>" target="_blank" rel="noopener nofollow" title="<?php echo esc_attr( $eeat_pt_network['label'] ); ?>">
					<?php echo wp_kses( Frontend::icon( (string) $eeat_pt_service ), Frontend::allowed_html() ); ?>
					<span class="screen-reader-text"><?php echo esc_html( $eeat_pt_network['label'] ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
		<li>
			<button type="button" class="eeat-pt-icon-button eeat-pt-share__copy" data-url="<?php echo esc_url( $args['data']['url'] ); ?>" title="<?php esc_attr_e( 'Copy link', 'hs-eeat-single-post-template' ); ?>">
				<?php echo wp_kses( Frontend::icon( 'chain' ), Frontend::allowed_html() ); ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Copy link', 'hs-eeat-single-post-template' ); ?></span>
			</button>
		</li>
	</ul>
	<p class="eeat-pt-share__status" role="status" aria-live="polite"></p>
</div>

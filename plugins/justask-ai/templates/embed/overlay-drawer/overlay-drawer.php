<?php
/**
 * Open button for the Overlay Drawer embed template.
 *
 * @var array $args
 */

use ChatmanDesign\JustAskWP\{Admin, Core, TemplateQueue};

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

TemplateQueue::add( 'embed/overlay-drawer/overlay-drawer-snippet' );
$open_button_class_attr = $args['class'] . ' justask-overlay-drawer-open-button';

$side       = $args['side'] ?? Admin::get_option( 'float_button_side', 'app_settings' );
$side_class = ! empty( $side ) ? "justask-overlay-drawer-open-button--float-{$side}" : '';
if ( $args['float'] ) {
	$open_button_class_attr .= " justask-overlay-drawer-open-button--float $side_class";
}
$primary_color = Admin::get_option( 'primary_color', 'app_settings' );
$design        = Admin::get_option( 'float_button_design', 'app_settings' );

if ( ! empty( $primary_color ) ) {
	$open_button_class_attr .= ' justask-overlay-drawer-open-button--primary-color';
}

?>
<button class="<?php echo \esc_attr( $open_button_class_attr ); ?>" aria-label="<?php echo \esc_attr( $args['label'] ); ?>">
	<?php
	$logo_file = \ChatmanDesign\JustAskWP\BASE_PATH . '/assets/JustAskWP_logo-widget-ondark.svg';
	switch ( $design['mode'] ) {
		case 'logo':
			require $logo_file;
			break;
		case 'text':
			echo esc_html( $design['text'] );
			break;
		case 'image':
			$image_id = attachment_url_to_postid( $design['image_url'] );
			if ( is_int( $image_id ) ) {
				echo wp_get_attachment_image( $image_id, 'medium' );
			} else {
				echo '<img src="' . esc_attr( $design['image_url'], ENT_QUOTES, 'UTF-8' ) . '" alt="Start Chat">';
			}
			break;
		default:
			Core::log( 'Invalid floating button design mode.' );
			require $logo_file;
	}
	?>
</button>

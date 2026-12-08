
<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$banner_image = get_option( 'ssp_banner_image', '' );
$banner_url   = get_option( 'ssp_banner_url', '' );

if ( empty( $banner_image ) || empty( $banner_url ) ) {
	return;
}
?>

<div class="ssp-popup-wrap">
 <div class="ssp-popup-container">
  <button class="ssp-popup-close" aria-label="Close popup">
   ×
  </button>
  <div class="ssp-popup-banner">
<a
	class="ssp-popup-link"
	href="<?php echo esc_url( $banner_url ); ?>"
	target="_blank"
	rel="noopener noreferrer"
>

	<img
		class="ssp-popup-image"
		src="<?php echo esc_url( $banner_image ); ?>"
		alt=""
	>

</a>
  </div>
 </div>
</div>
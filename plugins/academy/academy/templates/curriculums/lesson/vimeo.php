<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="academy-lessons-content__video">
	<div class="plyr__video-embed" id="academy_video_player">
		<iframe
			src="<?php echo esc_url( \Academy\Helper::vimeo_id_from_url( $url ) ? \Academy\Helper::vimeo_player_url( $url ) : 'https://player.vimeo.com/video/' ); ?>"
			allowfullscreen
			allowtransparency
			allow="autoplay"
		></iframe>
	</div>
</div>

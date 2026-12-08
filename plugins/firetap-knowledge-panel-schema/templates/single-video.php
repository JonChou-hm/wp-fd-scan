<?php
/**
 * Standalone single template for indexed video pages.
 *
 * @package FiretapKnowledgePanelSchema
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$manager          = class_exists( 'KPSP_Video_Manager' ) ? KPSP_Video_Manager::boot() : null;
$data             = $manager ? $manager->get_video_template_data( get_the_ID() ) : array();
$title            = isset( $data['title'] ) ? $data['title'] : get_the_title();
$desc             = isset( $data['description'] ) ? $data['description'] : '';
$upload           = isset( $data['upload_date'] ) ? $data['upload_date'] : '';
$duration         = isset( $data['duration'] ) ? $data['duration'] : '';
$embed            = isset( $data['embed_url'] ) ? $data['embed_url'] : '';
$content_url      = isset( $data['content_url'] ) ? $data['content_url'] : '';
$thumb            = isset( $data['thumbnail'] ) ? $data['thumbnail'] : '';
$transcript       = isset( $data['transcript'] ) ? $data['transcript'] : '';
$faqs             = isset( $data['faqs'] ) && is_array( $data['faqs'] ) ? array_values( array_filter( $data['faqs'] ) ) : array();
$faq_shortcode    = isset( $data['faq_shortcode'] ) ? trim( (string) $data['faq_shortcode'] ) : '';
$content          = isset( $data['content'] ) ? $data['content'] : apply_filters( 'the_content', get_post_field( 'post_content', get_the_ID() ) );
$content_plain    = trim( wp_strip_all_tags( (string) $content ) );
$layout           = isset( $data['layout'] ) && is_array( $data['layout'] ) ? $data['layout'] : array();
$style            = isset( $data['style'] ) && is_array( $data['style'] ) ? $data['style'] : array();
$title_position   = isset( $layout['title_position'] ) ? $layout['title_position'] : 'hero_above';
$desc_position    = isset( $layout['description_position'] ) ? $layout['description_position'] : 'below_player';
$trans_position   = isset( $layout['transcript_position'] ) ? $layout['transcript_position'] : 'sidebar';
$faq_position     = isset( $layout['faq_position'] ) ? $layout['faq_position'] : 'below_content';
$has_player       = (bool) ( $embed || $content_url );
$hero_has_aside   = (bool) ( $thumb || 'hero_side' === $title_position || 'hero_side' === $desc_position );
$sidebar_enabled  = (bool) ( $transcript && 'sidebar' === $trans_position );
$videos_url       = get_post_type_archive_link( 'kpsp_video' );
$style_defaults   = array(
	'title_color'      => '#020617',
	'title_size'       => 'clamp(34px,5vw,68px)',
	'title_font_family'=> '"Avenir Next","Segoe UI",sans-serif',
	'title_weight'     => '800',
	'body_color'       => '#475569',
	'body_size'        => '17px',
	'body_font_family' => '"Avenir Next","Segoe UI",sans-serif',
	'body_line_height' => '1.8',
	'accent_color'     => '#1d4ed8',
	'page_background'  => '#f8fafc',
	'panel_background' => '#ffffff',
	'meta_background'  => '#eff6ff',
	'border_color'     => '#cbd5e1',
	'border_radius'    => '28px',
	'player_radius'    => '32px',
	'panel_shadow'     => '0 18px 48px rgba(15,23,42,.08)',
	'shell_width'      => '1240px',
	'title_gap'        => '18px',
	'section_gap'      => '18px',
	'hero_gap'         => '28px',
	'content_gap'      => '28px',
	'back_button_text' => 'Back to Videos',
	'back_button_link' => '',
);
$style            = wp_parse_args( $style, $style_defaults );
$back_url         = ! empty( $style['back_button_link'] ) ? $style['back_button_link'] : ( $videos_url ? $videos_url : home_url( '/' ) );
$back_text        = ! empty( $style['back_button_text'] ) ? $style['back_button_text'] : __( 'Back to Videos', 'firetap-knowledge-panel-schema' );

$render_title = static function( $class = '' ) use ( $title ) {
	if ( ! $title ) {
		return;
	}
	printf( '<h1 class="kpsp-video-title %1$s">%2$s</h1>', esc_attr( $class ), esc_html( $title ) );
};

$render_description = static function( $class = '' ) use ( $desc ) {
	if ( ! $desc ) {
		return;
	}
	$description_html = do_shortcode( wp_kses_post( shortcode_unautop( wpautop( $desc ) ) ) );
	?>
	<section class="kpsp-video-panel kpsp-video-description-panel <?php echo esc_attr( $class ); ?>">
		<h2><?php esc_html_e( 'About This Video', 'firetap-knowledge-panel-schema' ); ?></h2>
		<div class="kpsp-video-description-copy"><?php echo $description_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	</section>
	<?php
};

$render_transcript = static function( $accordion = false, $class = '' ) use ( $transcript ) {
	if ( ! $transcript ) {
		return;
	}
	$transcript_html = do_shortcode( wp_kses_post( shortcode_unautop( wpautop( $transcript ) ) ) );
	?>
	<section class="kpsp-video-panel kpsp-video-transcript-panel <?php echo esc_attr( $class ); ?>">
		<?php if ( $accordion ) : ?>
			<details>
				<summary><?php esc_html_e( 'Transcript', 'firetap-knowledge-panel-schema' ); ?></summary>
				<div class="kpsp-video-transcript-body"><?php echo $transcript_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</details>
		<?php else : ?>
			<h2><?php esc_html_e( 'Transcript', 'firetap-knowledge-panel-schema' ); ?></h2>
			<div class="kpsp-video-transcript-body"><?php echo $transcript_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
	</section>
	<?php
};

$render_faqs = static function( $class = '' ) use ( $faqs ) {
	if ( empty( $faqs ) ) {
		return;
	}
	?>
	<section class="kpsp-video-panel kpsp-video-faq-panel <?php echo esc_attr( $class ); ?>">
		<h2><?php esc_html_e( 'Frequently Asked Questions', 'firetap-knowledge-panel-schema' ); ?></h2>
		<div class="kpsp-video-faq-list">
			<?php foreach ( $faqs as $faq ) : ?>
				<?php if ( empty( $faq['question'] ) || empty( $faq['answer'] ) ) { continue; } ?>
				<div class="kpsp-video-faq-item">
					<button type="button" class="kpsp-video-faq-question">
						<span><?php echo esc_html( $faq['question'] ); ?></span>
						<span class="kpsp-video-faq-toggle">+</span>
					</button>
					<div class="kpsp-video-faq-answer"><?php echo wp_kses_post( wpautop( $faq['answer'] ) ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
};

$render_faq_shortcode = static function( $class = '' ) use ( $faq_shortcode ) {
	if ( '' === $faq_shortcode ) {
		return;
	}
	$faq_shortcode_html = do_shortcode( wp_kses_post( $faq_shortcode ) );
	if ( '' === trim( wp_strip_all_tags( $faq_shortcode_html ) ) ) {
		return;
	}
	?>
	<section class="kpsp-video-panel kpsp-video-shortcode-faq-panel <?php echo esc_attr( $class ); ?>">
		<?php echo $faq_shortcode_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</section>
	<?php
};
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo esc_html( wp_get_document_title() ); ?></title>
	<?php wp_head(); ?>
	<style>
		body.kpsp-video-page{margin:0;background:radial-gradient(circle at top left,<?php echo esc_attr( $style['meta_background'] ); ?>,<?php echo esc_attr( $style['page_background'] ); ?> 34%,#ffffff 72%);color:#0f172a;font-family:<?php echo esc_attr( $style['body_font_family'] ); ?>}
		.kpsp-video-shell{max-width:<?php echo esc_attr( $style['shell_width'] ); ?>;margin:0 auto;padding:38px 20px 84px}
		.kpsp-video-nav{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:18px}
		.kpsp-video-back{display:inline-flex;align-items:center;gap:10px;padding:12px 18px;border-radius:999px;border:1px solid <?php echo esc_attr( $style['border_color'] ); ?>;background:<?php echo esc_attr( $style['panel_background'] ); ?>;color:<?php echo esc_attr( $style['accent_color'] ); ?>;text-decoration:none;font-weight:700;box-shadow:<?php echo esc_attr( $style['panel_shadow'] ); ?>}
		.kpsp-video-back:hover{transform:translateY(-1px)}
		.kpsp-video-back__arrow{font-size:18px;line-height:1}
		.kpsp-video-banner{display:flex;justify-content:flex-end;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:18px}
		.kpsp-video-meta li{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:999px;border:1px solid <?php echo esc_attr( $style['border_color'] ); ?>;background:<?php echo esc_attr( $style['meta_background'] ); ?>;backdrop-filter:blur(12px);font-weight:700;font-size:13px;color:<?php echo esc_attr( $style['accent_color'] ); ?>}
		.kpsp-video-meta{display:flex;flex-wrap:wrap;gap:10px;margin:0;padding:0;list-style:none}
		.kpsp-video-title{margin:0;font-size:<?php echo esc_attr( $style['title_size'] ); ?>;line-height:.98;letter-spacing:-.03em;color:<?php echo esc_attr( $style['title_color'] ); ?>;font-family:<?php echo esc_attr( $style['title_font_family'] ); ?>;font-weight:<?php echo esc_attr( $style['title_weight'] ); ?>}
		.kpsp-video-title.is-overlay{position:absolute;left:28px;right:28px;bottom:22px;z-index:2;color:#fff;font-size:min(<?php echo esc_attr( $style['title_size'] ); ?>,clamp(30px,4vw,54px));text-shadow:0 10px 34px rgba(15,23,42,.52)}
		.kpsp-video-hero{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,.8fr);gap:<?php echo esc_attr( $style['hero_gap'] ); ?>;align-items:start}
		.kpsp-video-hero.no-aside{grid-template-columns:minmax(0,1fr)}
		.kpsp-video-stage{position:relative}
		.kpsp-video-player{position:relative;overflow:hidden;border-radius:<?php echo esc_attr( $style['player_radius'] ); ?>;background:#020617;aspect-ratio:16/9;box-shadow:0 28px 80px rgba(15,23,42,.20)}
		.kpsp-video-player:before{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(15,23,42,.08),rgba(15,23,42,.28));pointer-events:none}
		.kpsp-video-player iframe,.kpsp-video-player video{width:100%;height:100%;border:0;display:block}
		.kpsp-video-player__empty{display:flex;align-items:center;justify-content:center;height:100%;padding:24px;color:#cbd5e1;text-align:center}
		.kpsp-video-panel{background:<?php echo esc_attr( $style['panel_background'] ); ?>;border:1px solid <?php echo esc_attr( $style['border_color'] ); ?>;border-radius:<?php echo esc_attr( $style['border_radius'] ); ?>;padding:24px 26px;box-shadow:<?php echo esc_attr( $style['panel_shadow'] ); ?>;backdrop-filter:blur(12px)}
		.kpsp-video-panel h2{margin:0 0 12px;font-size:22px;line-height:1.1}
		.kpsp-video-description-copy,.kpsp-video-content,.kpsp-video-transcript-body{font-size:<?php echo esc_attr( $style['body_size'] ); ?>;line-height:<?php echo esc_attr( $style['body_line_height'] ); ?>;color:<?php echo esc_attr( $style['body_color'] ); ?>;font-family:<?php echo esc_attr( $style['body_font_family'] ); ?>}
		.kpsp-video-description-copy p:first-child,.kpsp-video-content > :first-child{margin-top:0}
		.kpsp-video-stage-below,.kpsp-video-main-flow > *, .kpsp-video-side-flow > *{margin-top:<?php echo esc_attr( $style['section_gap'] ); ?>}
		.kpsp-video-stage-below > :first-child,.kpsp-video-main-flow > :first-child,.kpsp-video-side-flow > :first-child{margin-top:0}
		.kpsp-video-thumb img{display:block;width:100%;border-radius:22px}
		.kpsp-video-content-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,320px);gap:<?php echo esc_attr( $style['content_gap'] ); ?>;margin-top:<?php echo esc_attr( $style['content_gap'] ); ?>}
		.kpsp-video-content-grid.no-sidebar{grid-template-columns:minmax(0,1fr)}
		.kpsp-video-transcript-panel details summary{cursor:pointer;list-style:none;font-size:22px;font-weight:700}
		.kpsp-video-transcript-panel details summary::-webkit-details-marker{display:none}
		.kpsp-video-panel.is-accent{background:linear-gradient(180deg,<?php echo esc_attr( $style['meta_background'] ); ?>,<?php echo esc_attr( $style['panel_background'] ); ?>)}
		.kpsp-video-main-flow > .kpsp-video-faq-panel,.kpsp-video-side-flow > .kpsp-video-faq-panel,.kpsp-video-stage-below > .kpsp-video-faq-panel{margin-top:<?php echo esc_attr( $style['section_gap'] ); ?>}
		.kpsp-video-title + .kpsp-video-hero,.kpsp-video-banner + .kpsp-video-title{margin-top:<?php echo esc_attr( $style['title_gap'] ); ?>}
		.kpsp-video-faq-list{display:grid;gap:14px}
		.kpsp-video-faq-item{border:1px solid rgba(37,99,235,.12);border-radius:18px;overflow:hidden;background:rgba(255,255,255,.8)}
		.kpsp-video-faq-question{display:flex;justify-content:space-between;align-items:center;gap:16px;width:100%;border:0;background:transparent;padding:20px;color:<?php echo esc_attr( $style['title_color'] ); ?>;font-size:18px;font-weight:700;text-align:left;cursor:pointer}
		.kpsp-video-faq-answer{display:none;padding:0 20px 20px;color:<?php echo esc_attr( $style['body_color'] ); ?>;font-size:<?php echo esc_attr( $style['body_size'] ); ?>;line-height:<?php echo esc_attr( $style['body_line_height'] ); ?>}
		.kpsp-video-faq-toggle{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:999px;background:rgba(37,99,235,.1);color:<?php echo esc_attr( $style['accent_color'] ); ?>;font-size:20px;font-weight:700;flex-shrink:0}
		@media (max-width:980px){
			.kpsp-video-hero,.kpsp-video-content-grid{grid-template-columns:1fr}
			.kpsp-video-title.is-overlay{left:18px;right:18px;bottom:18px}
		}
	</style>
	</head>
<body <?php body_class( 'kpsp-video-page' ); ?>>
<?php wp_body_open(); ?>
<div class="kpsp-video-shell">
	<div class="kpsp-video-nav">
		<a class="kpsp-video-back" href="<?php echo esc_url( $back_url ); ?>">
			<span class="kpsp-video-back__arrow">&larr;</span>
			<span><?php echo esc_html( $back_text ); ?></span>
		</a>
	</div>
	<div class="kpsp-video-banner">
		<ul class="kpsp-video-meta">
			<?php if ( $upload ) : ?><li><?php echo esc_html( sprintf( __( 'Published: %s', 'firetap-knowledge-panel-schema' ), wp_date( get_option( 'date_format' ), strtotime( $upload ) ) ) ); ?></li><?php endif; ?>
			<?php if ( $duration ) : ?><li><?php echo esc_html( sprintf( __( 'Duration: %s', 'firetap-knowledge-panel-schema' ), $duration ) ); ?></li><?php endif; ?>
		</ul>
	</div>

	<?php if ( 'hero_above' === $title_position ) : $render_title(); endif; ?>

	<div class="kpsp-video-hero <?php echo $hero_has_aside ? '' : 'no-aside'; ?>">
		<div class="kpsp-video-stage">
			<div class="kpsp-video-player">
				<?php if ( $embed ) : ?>
					<iframe src="<?php echo esc_url( $embed ); ?>" allowfullscreen loading="lazy"></iframe>
				<?php elseif ( $content_url ) : ?>
					<video controls preload="metadata" src="<?php echo esc_url( $content_url ); ?>"></video>
				<?php else : ?>
					<div class="kpsp-video-player__empty"><?php esc_html_e( 'Video preview not available yet. Add an embed URL or hosted file to display the player.', 'firetap-knowledge-panel-schema' ); ?></div>
				<?php endif; ?>
				<?php if ( 'hero_overlay' === $title_position ) : $render_title( 'is-overlay' ); endif; ?>
			</div>
			<div class="kpsp-video-stage-below">
				<?php if ( 'below_player' === $title_position ) : $render_title(); endif; ?>
				<?php if ( $desc && 'below_player' === $desc_position ) : $render_description( 'is-accent' ); endif; ?>
				<?php if ( $transcript && 'below_description' === $trans_position && 'below_player' === $desc_position ) : $render_transcript( false ); endif; ?>
				<?php if ( '' !== $faq_shortcode && 'below_player' === $faq_position ) : $render_faq_shortcode(); endif; ?>
			</div>
		</div>

		<?php if ( $hero_has_aside ) : ?>
			<aside class="kpsp-video-side-flow">
				<?php if ( $thumb ) : ?>
					<div class="kpsp-video-panel kpsp-video-thumb"><img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $title ); ?>" /></div>
				<?php endif; ?>
				<?php if ( 'hero_side' === $title_position ) : $render_title(); endif; ?>
				<?php if ( $desc && 'hero_side' === $desc_position ) : $render_description(); endif; ?>
				<?php if ( $transcript && 'below_description' === $trans_position && 'hero_side' === $desc_position ) : $render_transcript( false ); endif; ?>
				<?php if ( '' !== $faq_shortcode && 'hero_side' === $faq_position ) : $render_faq_shortcode(); endif; ?>
			</aside>
		<?php endif; ?>
	</div>

	<?php if ( $desc && 'summary_block' === $desc_position ) : $render_description( 'is-accent' ); endif; ?>
	<?php if ( $transcript && 'below_description' === $trans_position && 'summary_block' === $desc_position ) : $render_transcript( false ); endif; ?>

	<div class="kpsp-video-content-grid <?php echo $sidebar_enabled ? '' : 'no-sidebar'; ?>">
		<div class="kpsp-video-main-flow">
			<?php if ( 'body_top' === $title_position ) : $render_title(); endif; ?>
			<?php if ( $desc && 'body_top' === $desc_position ) : $render_description(); endif; ?>
			<?php if ( $transcript && 'below_description' === $trans_position && 'body_top' === $desc_position ) : $render_transcript( false ); endif; ?>

			<?php if ( $content_plain ) : ?>
				<section class="kpsp-video-panel kpsp-video-content">
					<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</section>
			<?php endif; ?>

			<?php if ( $desc && 'body_bottom' === $desc_position ) : $render_description(); endif; ?>
			<?php if ( $transcript && 'below_description' === $trans_position && 'body_bottom' === $desc_position ) : $render_transcript( false ); endif; ?>
			<?php if ( $transcript && 'accordion' === $trans_position ) : $render_transcript( true ); endif; ?>
			<?php if ( $transcript && 'below_content' === $trans_position ) : $render_transcript( false ); endif; ?>
			<?php if ( '' !== $faq_shortcode && 'below_content' === $faq_position ) : $render_faq_shortcode(); endif; ?>
			<?php if ( ! empty( $faqs ) ) : $render_faqs(); endif; ?>
		</div>

		<?php if ( $sidebar_enabled ) : ?>
			<aside class="kpsp-video-side-flow">
				<?php $render_transcript( false ); ?>
				<?php if ( '' !== $faq_shortcode && 'sidebar' === $faq_position ) : $render_faq_shortcode(); endif; ?>
			</aside>
		<?php endif; ?>
	</div>
	<div class="kpsp-video-nav" style="margin-top: <?php echo esc_attr( $style['content_gap'] ); ?>;">
		<a class="kpsp-video-back" href="<?php echo esc_url( $back_url ); ?>">
			<span class="kpsp-video-back__arrow">&larr;</span>
			<span><?php echo esc_html( $back_text ); ?></span>
		</a>
	</div>
</div>
<script>
jQuery(function($){
	$('.kpsp-video-faq-panel').on('click','.kpsp-video-faq-question',function(){
		var item=$(this).closest('.kpsp-video-faq-item');
		var answer=item.find('.kpsp-video-faq-answer');
		var icon=$(this).find('.kpsp-video-faq-toggle');
		if(answer.is(':visible')){
			answer.slideUp(180);
			icon.text('+');
		}else{
			item.closest('.kpsp-video-faq-list').find('.kpsp-video-faq-answer').slideUp(180);
			item.closest('.kpsp-video-faq-list').find('.kpsp-video-faq-toggle').text('+');
			answer.slideDown(180);
			icon.text('-');
		}
	});
});
</script>
<?php wp_footer(); ?>
</body>
</html>


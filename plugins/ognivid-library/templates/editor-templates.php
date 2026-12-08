<?php
/**
 * OGNIVID Library modal markup (printed in the Elementor editor footer).
 *
 * @package OgnividLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<script type="text/template" id="tmpl-ognivid-lib-modal">
	<div class="ognivid-lib" role="dialog" aria-modal="true" aria-label="OGNIVID Library">
		<div class="ognivid-lib__dialog">
			<header class="ognivid-lib__header">
				<div class="ognivid-lib__brand" data-view="list">
					<img class="ognivid-lib__logo" src="<?php echo esc_url( OGNIVID_LIB_URL . 'assets/ognivid-logo.png' ); ?>" width="28" height="28" alt="" aria-hidden="true">
					<span class="ognivid-lib__title">OGNIVID Library</span>
				</div>
				<button type="button" class="ognivid-lib__back" data-view="preview" data-action="back">
					<i class="eicon-chevron-left" aria-hidden="true"></i><span></span>
				</button>
				<nav class="ognivid-lib__tabs" data-view="list"></nav>
				<div class="ognivid-lib__tools">
					<a class="ognivid-lib__open-preview elementor-button" data-view="preview" target="_blank" rel="noopener"></a>
					<button type="button" class="ognivid-lib__insert-preview elementor-button e-primary" data-view="preview" data-action="insert-preview"></button>
					<button type="button" class="ognivid-lib__icon-btn" data-view="list" data-action="sync"><i class="eicon-sync" aria-hidden="true"></i></button>
					<button type="button" class="ognivid-lib__icon-btn" data-action="close" aria-label="<?php esc_attr_e( 'Close', 'ognivid-library' ); ?>"><i class="eicon-close" aria-hidden="true"></i></button>
				</div>
			</header>
			<div class="ognivid-lib__notice" hidden></div>
			<div class="ognivid-lib__toolbar" data-view="list">
				<label class="ognivid-lib__search">
					<i class="eicon-search" aria-hidden="true"></i>
					<input type="search" autocomplete="off">
				</label>
				<span class="ognivid-lib__count"></span>
			</div>
			<main class="ognivid-lib__body">
				<div class="ognivid-lib__grid" data-view="list"></div>
				<div class="ognivid-lib__preview" data-view="preview">
					<img class="ognivid-lib__preview-img" alt="">
					<p class="ognivid-lib__preview-note"></p>
				</div>
				<div class="ognivid-lib__loading" hidden>
					<div class="elementor-loader-wrapper"><div class="elementor-loader"><div class="elementor-loader-boxes">
						<div class="elementor-loader-box"></div><div class="elementor-loader-box"></div><div class="elementor-loader-box"></div><div class="elementor-loader-box"></div>
					</div></div><div class="elementor-loading-title"></div></div>
				</div>
			</main>
		</div>
	</div>
</script>

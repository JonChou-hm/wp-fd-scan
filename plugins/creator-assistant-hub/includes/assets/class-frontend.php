<?php
/**
 * Frontend Assets.
 *
 * @package CreatorAssistantHub
 */

namespace CreatorAssistantHub\Assets;

use CreatorAssistantHub\Assets;
use CreatorAssistantHub\Plugin;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles front-end asset registration and lazy enqueueing based on HTML tag presence.
 */
class Frontend extends Assets {

	/**
	 * Conditionally enqueues resources based on the presence of a specific HTML tag in the post-content or block content.
	 *
	 * For block themes, it registers a filter on 'render_block'. For classic themes, it registers a filter on 'the_content'.
	 * If the specified tag is detected in the processed content, the provided resource handles are enqueued.
	 *
	 * @param string $tag The HTML tag name to search for in the content (e.g., 'img', 'video').
	 * @param array  $handles An array of resource handles to enqueue when the specified tag is found.
	 *
	 * @return void
	 */
	public static function enqueue_if_tag_exists( string $tag, array $handles ): void {
		// register_tag_hooks() branches on wp_is_block_theme(), which is only reliable
		// once the theme is set up. Callers register on plugins_loaded (earlier), so run
		// it on init — the hooks it registers (render_block / template_redirect) fire
		// later in the request, so deferring to init does not change behaviour.
		Plugin::run_at_init(
			static function () use ( $tag, $handles ): void {
				self::register_tag_hooks( $tag, $handles );
			}
		);
	}

	/**
	 * Registers the theme-appropriate hooks that enqueue $handles once $tag is found.
	 *
	 * Block themes: a self-removing 'render_block' filter. Classic themes: a full-page
	 * output buffer processed on 'shutdown' so the assets can still reach the <head>.
	 *
	 * @param string $tag     The HTML tag name to look for in the rendered output.
	 * @param array  $handles Script/style handles to enqueue when the tag is present.
	 *
	 * @return void
	 */
	private static function register_tag_hooks( string $tag, array $handles ): void {
		if ( wp_is_block_theme() ) {
			add_filter(
				'render_block',
				$callback = function ( $html ) use ( $tag, $handles, &$callback ) {
					$p = new WP_HTML_Tag_Processor( $html );

					if ( $p->next_tag( array( 'tag_name' => $tag ) ) ) {
						self::enqueue( $handles );
						remove_filter( 'render_block', $callback, PHP_INT_MAX );
					}

					return $html;
				},
				PHP_INT_MAX
			);

			return;
		}

		// For classic themes the tag may be injected via loop_start or other hooks
		// that bypass the_content, so the_content detection would miss it. Moreover,
		// the_content fires after wp_head, so wp_enqueue_style() there would be too
		// late to reach the <head>. Instead we buffer the full page output and inject
		// the <link>/<script> tags directly into the HTML once the tag is detected.
		//
		// We use ob_start() WITHOUT a callback because PHP forbids calling ob_start()
		// inside an ob display handler (fatal: "Cannot use output buffering in output
		// buffering display handlers"). The buffer is processed in the shutdown hook,
		// where we are in a normal execution context and can call ob_start() freely
		// to capture wp_print_styles() / wp_print_scripts() output.
		add_action(
			'template_redirect',
			function () use ( $tag, $handles ): void {
				// Store the current nesting level so the shutdown handler knows
				// exactly which buffer is ours and can flush any inner buffers
				// (opened by other plugins after us) into it before reading.
				$level = ob_get_level();
				ob_start();

				// Priority 0 — must run before wp_ob_end_flush_all (priority 1),
				// which flushes every active buffer and would make ob_get_clean()
				// return false if we ran later.
				add_action(
					'shutdown',
					function () use ( $tag, $handles, $level ): void {
						// Flush any inner buffers opened after ours so their content
						// lands in our buffer before we read it.
						while ( ob_get_level() > $level + 1 ) {
							ob_end_flush();
						}

						// If something already flushed our buffer, there is nothing to do.
						if ( ob_get_level() <= $level ) {
							return;
						}

						$html = ob_get_clean();

						if ( false === $html ) {
							return;
						}

						$p = new WP_HTML_Tag_Processor( $html );

						if ( ! $p->next_tag( array( 'tag_name' => $tag ) ) ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full page HTML, already escaped at point of generation.
							echo $html;
							return;
						}

						// Capture <link> tags for CSS handles and their deps.
						// wp_print_styles() skips handles already printed in wp_head (tracked in $done).
						ob_start();
						wp_print_styles( $handles );
						$styles = (string) ob_get_clean();

						// Capture <script> tags for JS handles, deps, and inline data.
						// wp_print_scripts() skips handles already printed in wp_head / wp_footer.
						ob_start();
						wp_print_scripts( $handles );
						$scripts = (string) ob_get_clean();

						if ( $styles ) {
							$html = (string) preg_replace( '#</head>#i', $styles . '</head>', $html, 1 );
						}

						if ( $scripts ) {
							$html = (string) preg_replace( '#</body>#i', $scripts . '</body>', $html, 1 );
						}

						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full page HTML, already escaped at point of generation.
						echo $html;
					},
					0
				);
			}
		);
	}
}

<?php
/**
 * Reusable collapsible section shell for admin settings pages.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type string $id           Unique id for this accordion instance.
 *     @type string $title        Header title.
 *     @type string $description  Optional header description. Empty string to omit.
 *     @type string $badge        Optional badge text next to the title. Empty string to omit.
 *     @type bool   $default_open Whether the section starts expanded.
 *     @type string $content      Pre-rendered, already-escaped body markup.
 *     @type bool   $trusted      Optional. True when $content was built only by plugin code that escapes
 *                                every value; it is then printed as is instead of being sanitized again.
 * }
 */

defined('ABSPATH') || exit;

$kufs_is_open = ! empty($args['default_open']);
?>
<section class="kufs-accordion<?php echo $kufs_is_open ? '' : ' is-collapsed'; ?>" data-kufs-accordion>
	<button
		type="button"
		class="kufs-accordion__toggle"
		data-kufs-accordion-toggle
		aria-expanded="<?php echo $kufs_is_open ? 'true' : 'false'; ?>"
		aria-controls="<?php echo esc_attr($args['id']); ?>-content"
	>
		<span>
			<span class="kufs-accordion__title-row">
				<span class="kufs-accordion__title"><?php echo esc_html($args['title']); ?></span>
				<?php if (! empty($args['badge'])) : ?>
					<span class="kufs-pill-outline"><?php echo esc_html($args['badge']); ?></span>
				<?php endif; ?>
			</span>
			<?php if (! empty($args['description'])) : ?>
				<small class="kufs-accordion__description"><?php echo esc_html($args['description']); ?></small>
			<?php endif; ?>
		</span>
		<span class="dashicons dashicons-arrow-up-alt2 kufs-accordion__chevron" aria-hidden="true"></span>
	</button>
	<div
		class="kufs-accordion__content"
		id="<?php echo esc_attr($args['id']); ?>-content"
		data-kufs-accordion-content
		<?php echo $kufs_is_open ? '' : 'hidden'; ?>
	>
		<?php
		if (! empty($args['trusted'])) {
			// Built by the plugin's own escaped templates; sanitizing again only costs time on large editors.
			echo $args['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when rendered, see $trusted.
		} else {
			echo wp_kses($args['content'], kufs_get_allowed_html());
		}
		?>
	</div>
</section>

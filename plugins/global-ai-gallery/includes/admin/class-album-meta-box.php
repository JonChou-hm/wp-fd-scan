<?php
namespace GrowthAIWPGallery\Admin;

use GrowthAIWPGallery\CPT\Album;
use GrowthAIWPGallery\CPT\Gallery;

defined('ABSPATH') || exit;

final class Album_Meta_Box {

    public const META_KEY = '_gawpg_album_galleries';

    public function __construct() {
        add_action('add_meta_boxes', [$this, 'register']);
        add_action('save_post_' . Album::POST_TYPE, [$this, 'save'], 10, 2);
    }

    public function register(): void {
        add_meta_box(
            'gawpg_album_galleries',
            __('Galerias incluídas', 'global-ai-gallery'),
            [$this, 'render'],
            Album::POST_TYPE,
            'normal',
            'high'
        );
    }

    public function render(\WP_Post $post): void {
        wp_nonce_field('gawpg_save_album', 'gawpg_album_nonce');

        $entries = get_post_meta($post->ID, self::META_KEY, true);
        $entries = is_array($entries) ? $entries : [];
        $galleries = get_posts([
            'post_type'      => Gallery::POST_TYPE,
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'post_status'    => 'publish',
        ]);
        ?>
        <p>
            <?php esc_html_e('Adiciona galerias ao álbum e arrasta para reordenar. Cada cartão usa a primeira imagem da galeria como capa e abre num lightbox ao clicar.', 'global-ai-gallery'); ?>
        </p>
        <select id="gawpg-album-picker" style="min-width: 280px;">
            <option value=""><?php esc_html_e('— Adicionar galeria —', 'global-ai-gallery'); ?></option>
            <?php foreach ($galleries as $g): ?>
                <option value="<?php echo esc_attr($g->ID); ?>"><?php echo esc_html($g->post_title); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="button" id="gawpg-album-add">
            <?php esc_html_e('Adicionar ao álbum', 'global-ai-gallery'); ?>
        </button>

        <ul id="gawpg-album-list" class="gawpg-album-list" data-entries="<?php echo esc_attr(wp_json_encode($entries)); ?>" style="margin-top: 12px;"></ul>

        <input type="hidden" name="gawpg_album_galleries" id="gawpg_album_galleries_input"
               value="<?php echo esc_attr(wp_json_encode($entries)); ?>">
        <?php
        // Behaviour lives in assets/js/src/admin-gallery.js (enqueued in
        // class-admin.php) — no inline JS, per wp.org guidelines.
    }

    public function save(int $post_id, \WP_Post $post): void {
        if (!isset($_POST['gawpg_album_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gawpg_album_nonce'])), 'gawpg_save_album')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        // $_POST['gawpg_album_galleries'] is a JSON-encoded array. Decode the
        // raw (unslashed) payload and sanitise field-by-field after decode —
        // pre-sanitising the encoded JSON can corrupt it and lose the album.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per-field after json_decode below.
        $raw = isset($_POST['gawpg_album_galleries']) ? wp_unslash($_POST['gawpg_album_galleries']) : '';
        $entries = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($entries)) {
            return;
        }
        $sanitized = [];

        foreach ((array) $entries as $entry) {
            if (empty($entry['gallery_id'])) continue;
            $gallery_id = absint($entry['gallery_id']);
            if (!$gallery_id || get_post_type($gallery_id) !== Gallery::POST_TYPE) continue;

            // Free stores only the ordered list of galleries. Per-gallery
            // overrides (cover, title/description) are an extension point —
            // see the gawpg_album_cover / gawpg_render_album_layout filters.
            $sanitized[] = [
                'gallery_id' => $gallery_id,
            ];
        }

        update_post_meta($post_id, self::META_KEY, $sanitized);
    }
}

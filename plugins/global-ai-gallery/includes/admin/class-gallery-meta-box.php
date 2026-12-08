<?php
namespace GrowthAIWPGallery\Admin;

use GrowthAIWPGallery\CPT\Gallery;
use GrowthAIWPGallery\API\Video_Resolver;

defined('ABSPATH') || exit;

final class Gallery_Meta_Box {

    public const META_KEY = '_gawpg_items';

    public function __construct() {
        add_action('add_meta_boxes', [$this, 'register']);
        add_action('save_post_' . Gallery::POST_TYPE, [$this, 'save'], 10, 2);
    }

    public function register(): void {
        add_meta_box(
            'gawpg_items',
            __('Itens da galeria', 'global-ai-gallery'),
            [$this, 'render'],
            Gallery::POST_TYPE,
            'normal',
            'high'
        );
    }

    public function render(\WP_Post $post): void {
        wp_nonce_field('gawpg_save_items', 'gawpg_items_nonce');
        $items = get_post_meta($post->ID, self::META_KEY, true);
        $items = is_array($items) ? $items : [];
        ?>
        <div class="gawpg-items" data-items="<?php echo esc_attr(wp_json_encode($items)); ?>">
            <div class="gawpg-items__list"></div>
            <div class="gawpg-items__actions">
                <button type="button" class="button button-primary gawpg-add-images">
                    <?php esc_html_e('Adicionar imagens', 'global-ai-gallery'); ?>
                </button>
                <button type="button" class="button gawpg-add-youtube">
                    <?php esc_html_e('Adicionar YouTube', 'global-ai-gallery'); ?>
                </button>
                <?php
                /**
                 * Pro extension point: print additional "Add X" buttons
                 * (Vimeo, self-hosted, iframe) next to the YouTube button.
                 * Pro is responsible for echoing valid <button> markup and
                 * for wiring up the click handlers in JS.
                 */
                do_action('gawpg_admin_item_buttons');
                ?>
            </div>
            <p class="gawpg-items__hint">
                <?php esc_html_e('💡 Podes selecionar várias imagens de uma vez: segura Cmd (⌘) ou Ctrl enquanto clicas, ou Shift para selecionar um intervalo. Depois carrega "Adicionar selecionadas".', 'global-ai-gallery'); ?>
            </p>
            <input type="hidden" name="gawpg_items" id="gawpg_items_input" value="<?php echo esc_attr(wp_json_encode($items)); ?>">
        </div>
        <?php
    }

    public function save(int $post_id, \WP_Post $post): void {
        if (!isset($_POST['gawpg_items_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gawpg_items_nonce'])), 'gawpg_save_items')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        // $_POST['gawpg_items'] is a JSON-encoded array. It must be decoded
        // RAW (unslashed only) and sanitised field-by-field after decode (see
        // foreach below) — running sanitize_textarea_field() over the encoded
        // payload corrupts it (a '<' in a caption HTML-encodes the rest of the
        // JSON, %xx octets are stripped from URLs) and made json_decode fail.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per-field after json_decode below.
        $raw = isset($_POST['gawpg_items']) ? wp_unslash($_POST['gawpg_items']) : '';
        $items = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($items)) {
            // Never delete on a malformed payload — a decode failure here
            // used to wipe the whole gallery. Keep the stored items intact.
            return;
        }

        $sanitized = [];
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['type'])) continue;
            $type = sanitize_key($item['type']);
            $entry = ['type' => $type];

            if ($type === 'image') {
                $entry['attachment_id'] = absint($item['attachment_id'] ?? 0);
                if (!$entry['attachment_id']) continue;
            } elseif ($type === 'youtube') {
                $url = esc_url_raw($item['url'] ?? '');
                $parsed = Video_Resolver::parse($url);
                if (!$parsed) continue;
                $entry['url'] = $url;
                $entry['video_id'] = $parsed['id'];
            } else {
                // Pro extension point: allows the Pro plugin to handle extra
                // item types (vimeo, selfhosted, iframe). Filter must return
                // the sanitized $entry array or null to drop the item.
                $extended = apply_filters('gawpg_meta_box_sanitize_item', null, $type, $item, $entry);
                if (!is_array($extended)) continue;
                $entry = $extended;
            }
            $entry['caption'] = sanitize_text_field($item['caption'] ?? '');
            $entry['alt']     = sanitize_text_field($item['alt'] ?? '');
            $sanitized[] = $entry;
        }

        update_post_meta($post_id, self::META_KEY, $sanitized);
    }
}

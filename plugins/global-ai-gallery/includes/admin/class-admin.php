<?php
namespace GrowthAIWPGallery\Admin;

use GrowthAIWPGallery\CPT\Gallery;
use GrowthAIWPGallery\CPT\Album;

defined('ABSPATH') || exit;

final class Admin {

    private const PLUGIN_SCREENS = [
        'edit-gawpg_gallery',                // listing pages
        'gawpg_gallery',                     // edit/new pages
        'edit-gawpg_album',
        'gawpg_album',
        'edit-gawpg_category',               // taxonomy pages
        'edit-gawpg_tag',
        'gawpg_gallery_page_gawpg-settings', // settings submenu
    ];

    public function __construct() {
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_filter('admin_body_class', [$this, 'maybe_add_body_class']);
        add_action('in_admin_header', [$this, 'maybe_render_banner']);
        add_action('add_meta_boxes', [$this, 'cleanup_meta_boxes'], 999);
        add_action('add_meta_boxes', [$this, 'customize_excerpt_meta_box'], 5);
        add_filter('enter_title_here', [$this, 'custom_title_placeholder'], 10, 2);
        add_filter('manage_edit-gawpg_gallery_columns', [$this, 'list_columns']);
        add_filter('manage_edit-gawpg_album_columns', [$this, 'list_columns']);
        add_action('manage_gawpg_gallery_posts_custom_column', [$this, 'render_list_column'], 10, 2);
        add_action('manage_gawpg_album_posts_custom_column', [$this, 'render_list_column'], 10, 2);

        new Gallery_Meta_Box();
        new Album_Meta_Box();
        new Settings_Page();
    }

    public function is_plugin_screen(): bool {
        $screen = get_current_screen();
        if (!$screen) return false;
        return in_array($screen->id, self::PLUGIN_SCREENS, true) ||
               in_array($screen->post_type ?? '', [Gallery::POST_TYPE, Album::POST_TYPE], true);
    }

    public function maybe_add_body_class(string $classes): string {
        if ($this->is_plugin_screen()) {
            $classes .= ' gawpg-admin';
        }
        return $classes;
    }

    public function enqueue(string $hook): void {
        if (!$this->is_plugin_screen()) return;

        // No remote fonts: the readme promises "no CDN calls" and a Google
        // Fonts request from wp-admin is a GDPR/wp.org-review liability.
        // admin.css falls back to the system sans stack.
        wp_enqueue_style(
            'gawpg-admin',
            GAWPG_PLUGIN_URL . 'assets/css/admin.css',
            [],
            GAWPG_VERSION
        );

        // JS only on Gallery/Album edit pages where the meta-box is rendered
        $screen = get_current_screen();
        if ($screen && in_array($screen->post_type ?? '', [Gallery::POST_TYPE, Album::POST_TYPE], true)) {
            wp_enqueue_media();
            wp_enqueue_script(
                'gawpg-admin',
                GAWPG_PLUGIN_URL . 'assets/js/src/admin-gallery.js',
                ['jquery', 'jquery-ui-sortable', 'wp-i18n'],
                GAWPG_VERSION,
                true
            );
            wp_localize_script('gawpg-admin', 'gawpgAdmin', [
                'nonce'   => wp_create_nonce('gawpg_admin'),
                'strings' => [
                    'addImages'    => __('Adicionar imagens', 'global-ai-gallery'),
                    'addYouTube'   => __('Adicionar YouTube', 'global-ai-gallery'),
                    'remove'       => __('Remover', 'global-ai-gallery'),
                    'youtubeUrl'   => __('Cola o URL YouTube:', 'global-ai-gallery'),
                    'invalidYtUrl' => __('URL YouTube inválido.', 'global-ai-gallery'),
                    'caption'      => __('Legenda', 'global-ai-gallery'),
                    'useSelected'  => __('Adicionar selecionadas', 'global-ai-gallery'),
                ],
            ]);
        }
    }

    /**
     * Strip the default WP meta-boxes that don't apply to galleries/albums.
     */
    public function cleanup_meta_boxes(): void {
        foreach ([Gallery::POST_TYPE, Album::POST_TYPE] as $post_type) {
            // Slug
            remove_meta_box('slugdiv', $post_type, 'normal');
            // Comments / discussion
            remove_meta_box('commentstatusdiv', $post_type, 'normal');
            remove_meta_box('commentsdiv', $post_type, 'normal');
            // Custom fields
            remove_meta_box('postcustom', $post_type, 'normal');
            // Trackbacks
            remove_meta_box('trackbacksdiv', $post_type, 'normal');
            // Author (we don't need it visible — auto-assigned)
            remove_meta_box('authordiv', $post_type, 'normal');
            // Post format
            remove_meta_box('formatdiv', $post_type, 'side');
            // Excerpt — kept visible (replaced with branded meta-box via customize_excerpt_meta_box())
        }
    }

    /**
     * Replace the generic "Add title" placeholder with something gallery-specific.
     */
    public function custom_title_placeholder(string $placeholder, \WP_Post $post): string {
        if ($post->post_type === Gallery::POST_TYPE) {
            return __('Nome da galeria…', 'global-ai-gallery');
        }
        if ($post->post_type === Album::POST_TYPE) {
            return __('Nome do álbum…', 'global-ai-gallery');
        }
        return $placeholder;
    }

    /**
     * Custom columns on the list table — show item count for galleries
     * and gallery count for albums.
     */
    public function list_columns(array $columns): array {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new['gawpg_count'] = __('Itens', 'global-ai-gallery');
            }
        }
        return $new;
    }

    public function render_list_column(string $column, int $post_id): void {
        if ($column !== 'gawpg_count') return;
        $type = get_post_type($post_id);
        if ($type === Gallery::POST_TYPE) {
            $items = (array) get_post_meta($post_id, Gallery_Meta_Box::META_KEY, true);
            printf(
                '<span style="display:inline-flex;align-items:center;gap:6px;background:rgba(0,196,240,0.12);color:#4B10CC;padding:2px 10px;border-radius:99px;font-size:12px;font-weight:600;">&#128247; %d</span>',
                count($items)
            );
        } elseif ($type === Album::POST_TYPE) {
            $entries = (array) get_post_meta($post_id, Album_Meta_Box::META_KEY, true);
            printf(
                '<span style="display:inline-flex;align-items:center;gap:6px;background:rgba(75,16,204,0.12);color:#4B10CC;padding:2px 10px;border-radius:99px;font-size:12px;font-weight:600;">&#8862; %d</span>',
                count($entries)
            );
        }
    }

    public function customize_excerpt_meta_box(): void {
        foreach ([Gallery::POST_TYPE, Album::POST_TYPE] as $post_type) {
            remove_meta_box('postexcerpt', $post_type, 'normal');
            add_meta_box(
                'gawpg_description',
                __('Descrição', 'global-ai-gallery'),
                [$this, 'render_excerpt_meta_box'],
                $post_type,
                'normal',
                'high'
            );
        }
    }

    public function render_excerpt_meta_box(\WP_Post $post): void {
        ?>
        <p style="margin-top: 0; color: #6b7280; font-size: 13px;">
            <?php esc_html_e('Texto curto que aparece sob o título da galeria/álbum no frontend (visível com o toggle "Mostrar descrição" do widget).', 'global-ai-gallery'); ?>
        </p>
        <textarea
            name="excerpt"
            id="excerpt"
            rows="3"
            cols="40"
            style="width: 100%; font-size: 14px; line-height: 1.5; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 8px;"
            placeholder="<?php esc_attr_e('Ex: Reportagem completa do dia, do mero detalhe ao melhor momento.', 'global-ai-gallery'); ?>"
        ><?php echo esc_textarea($post->post_excerpt); ?></textarea>
        <?php
    }

    public function maybe_render_banner(): void {
        if (!$this->is_plugin_screen()) return;

        $logo_url = GAWPG_PLUGIN_URL . 'assets/images/logo.png';
        $base     = 'edit.php?post_type=' . Gallery::POST_TYPE;
        $screen   = get_current_screen();
        $current_id = $screen ? $screen->id : '';

        $nav_items = [
            [
                'label'  => __('Galerias', 'global-ai-gallery'),
                'href'   => admin_url($base),
                'active' => in_array($current_id, ['edit-gawpg_gallery', 'gawpg_gallery'], true),
            ],
            [
                'label'  => __('Álbuns', 'global-ai-gallery'),
                'href'   => admin_url('edit.php?post_type=' . Album::POST_TYPE),
                'active' => in_array($current_id, ['edit-gawpg_album', 'gawpg_album'], true),
            ],
            [
                'label'  => __('Configurações', 'global-ai-gallery'),
                'href'   => admin_url($base . '&page=gawpg-settings'),
                'active' => $current_id === 'gawpg_gallery_page_gawpg-settings',
            ],
        ];
        ?>
        <div class="gawpg-banner" role="banner">
            <div class="gawpg-banner__inner">
                <div class="gawpg-banner__brand">
                    <img class="gawpg-banner__logo" src="<?php echo esc_url($logo_url); ?>" alt="Global AI">
                    <div>
                        <h1 class="gawpg-banner__title">
                            <?php esc_html_e('Global AI Gallery', 'global-ai-gallery'); ?>
                            <span class="gawpg-banner__version">
                                <span class="gawpg-banner__version-dot"></span>v<?php echo esc_html(GAWPG_VERSION); ?>
                            </span>
                        </h1>
                    </div>
                </div>
                <nav class="gawpg-banner__nav" aria-label="<?php esc_attr_e('Navegação do plugin', 'global-ai-gallery'); ?>">
                    <?php foreach ($nav_items as $item) : ?>
                        <a href="<?php echo esc_url($item['href']); ?>"
                           class="<?php echo $item['active'] ? 'active' : ''; ?>">
                            <?php echo esc_html($item['label']); ?>
                        </a>
                    <?php endforeach; ?>
                    <a href="https://globalai.software/plugin-global-ai-gallery" target="_blank" rel="noopener noreferrer" class="is-pro">
                        &#10022; <?php esc_html_e('Pro', 'global-ai-gallery'); ?>
                    </a>
                </nav>
            </div>
        </div>
        <?php
    }
}

<?php
/**
 * Taxonomy Meta Box Class
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class Taxonomy_Meta_Box
{
    /** @var array|null */
    private $google_taxonomy = null;

    public function __construct()
    {
        add_action('init', [$this, 'register_hooks'], 99);
        add_action('admin_footer', [$this, 'render_js']);
    }

    public function register_hooks()
    {
        $taxonomies = get_taxonomies(['public' => true], 'names');
        $exclude    = ['post_format'];
        $taxonomies = array_diff($taxonomies, $exclude);

        foreach ($taxonomies as $tax) {
            add_action("{$tax}_edit_form_fields", [$this, 'edit_term_fields'], 10, 2);
            add_action("created_{$tax}", [$this, 'save_term_meta']);
            add_action("edited_{$tax}",  [$this, 'save_term_meta']);
        }
    }

    // =========================================================================
    // RENDER
    // =========================================================================

    public function edit_term_fields($term)
    {
        $term_id   = $term->term_id;
        $title     = get_term_meta($term_id, '_ruxoseo_title', true)
                  ?: get_term_meta($term_id, '_ruxoseo_cat_title', true);
        $desc      = get_term_meta($term_id, '_ruxoseo_desc', true)
                  ?: get_term_meta($term_id, '_ruxoseo_cat_desc', true);
        $canonical = get_term_meta($term_id, '_ruxoseo_canonical', true);
        $noindex   = get_term_meta($term_id, '_ruxoseo_noindex', true);
        $keyword   = get_term_meta($term_id, '_ruxoseo_focus_keyword', true)
                  ?: get_term_meta($term_id, '_ruxoseo_cat_keyword', true);

        // Google Taxonomy (doar pe product_cat)
        $is_product_cat = ($term->taxonomy === 'product_cat');
        $google_cat_id  = get_term_meta($term_id, '_ruxoseo_google_cat_id', true);
        $gcat_taxonomy  = $is_product_cat ? $this->get_google_taxonomy() : [];
        $display_gcat   = '';
        if ($google_cat_id && isset($gcat_taxonomy[$google_cat_id])) {
            $display_gcat = $google_cat_id . ' - ' . $gcat_taxonomy[$google_cat_id];
        }

        // Preview values
        $site_name     = get_bloginfo('name');
        $term_url      = get_term_link($term);
        $term_url      = is_wp_error($term_url) ? home_url('/') : $term_url;
        $site_url_disp = rtrim(str_replace(['https://', 'http://'], '', $term_url), '/');
        $preview_title = $title ?: ($term->name . ' | ' . $site_name);
        $preview_desc  = $desc  ?: wp_trim_words(wp_strip_all_tags(term_description($term_id)), 25, '...');

        wp_nonce_field('ruxoseo_save_term_meta', 'ruxoseo_term_nonce');
        ?>
        <tr class="form-field term-ruxoseo-wrap">
            <td colspan="2" style="padding:0;">
            <div id="ruxoseo-tax-box" style="
                background:#fff;
                border:1px solid #dcdcde;
                border-radius:4px;
                padding:20px 24px;
                margin:16px 0;
                font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;
            ">
                <!-- Header -->
                <h3 style="margin:0 0 18px;font-size:14px;font-weight:600;color:#1d2327;display:flex;align-items:center;gap:8px;">
                    <span style="background:#1a73e8;color:#fff;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:700;letter-spacing:.5px;">M</span>
                    <?php echo esc_html__('Ruxo SEO — Archive SEO', 'ruxoseo'); ?>
                </h3>

                <!-- Google Preview -->
                <div style="margin-bottom:20px;">
                    <p style="font-size:11px;color:#777;margin:0 0 8px;text-transform:uppercase;letter-spacing:.5px;font-weight:600;">Previzualizare Google</p>
                    <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:16px 20px;max-width:600px;">
                        <div style="font-size:12px;color:#4d5156;margin-bottom:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            <?php echo esc_html($site_name); ?> ›
                            <span id="mseo_preview_url"><?php echo esc_html($site_url_disp); ?></span>
                        </div>
                        <div id="mseo_preview_title" style="font-size:20px;color:#1a0dab;margin-bottom:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-family:arial,sans-serif;">
                            <?php echo esc_html($preview_title); ?>
                        </div>
                        <div id="mseo_preview_desc" style="font-size:14px;color:#4d5156;line-height:1.58;font-family:arial,sans-serif;">
                            <?php echo esc_html($preview_desc ?: 'Meta description va apărea aici...'); ?>
                        </div>
                    </div>
                </div>

                <!-- Fields -->
                <table style="width:100%;border-collapse:collapse;margin-bottom:16px;">

                    <!-- SEO Title -->
                    <tr>
                        <td style="width:145px;padding:8px 0;vertical-align:middle;">
                            <label for="ruxoseo_title" style="font-size:13px;font-weight:600;color:#1d2327;">SEO Title</label>
                        </td>
                        <td style="padding:8px 0;">
                            <div style="position:relative;">
                                <input type="text"
                                       id="ruxoseo_title"
                                       name="ruxoseo_title"
                                       value="<?php echo esc_attr($title); ?>"
                                       placeholder="<?php echo esc_attr($term->name . ' | ' . $site_name); ?>"
                                       maxlength="70"
                                       style="width:100%;padding:8px 50px 8px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;box-sizing:border-box;">
                                <span id="mseo_title_count" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);font-size:11px;color:#777;"><?php echo esc_html(strlen($title)); ?>/60</span>
                            </div>
                            <p style="font-size:12px;color:#777;margin:4px 0 0;">Optim: 50-60 caractere.</p>
                        </td>
                    </tr>

                    <!-- Meta Description -->
                    <tr>
                        <td style="padding:8px 0;vertical-align:top;padding-top:14px;">
                            <label for="ruxoseo_desc" style="font-size:13px;font-weight:600;color:#1d2327;">Meta Description</label>
                        </td>
                        <td style="padding:8px 0;">
                            <div style="position:relative;">
                                <textarea id="ruxoseo_desc"
                                          name="ruxoseo_desc"
                                          rows="3"
                                          maxlength="170"
                                          placeholder="The description that appears in Google..."
                                          style="width:100%;padding:8px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;box-sizing:border-box;resize:vertical;"><?php echo esc_textarea($desc); ?></textarea>
                                <span id="mseo_desc_count" style="position:absolute;right:10px;bottom:8px;font-size:11px;color:#777;"><?php echo esc_html(strlen($desc)); ?>/155</span>
                            </div>
                            <p style="font-size:12px;color:#777;margin:4px 0 0;">Optim: 140-155 caractere.</p>
                        </td>
                    </tr>

                    <!-- Focus Keyword -->
                    <tr>
                        <td style="padding:8px 0;vertical-align:middle;">
                            <label for="ruxoseo_focus_keyword" style="font-size:13px;font-weight:600;color:#1d2327;"><?php echo esc_html__('Keyword', 'ruxoseo'); ?></label>
                        </td>
                        <td style="padding:8px 0;">
                            <input type="text"
                                   id="ruxoseo_focus_keyword"
                                   name="ruxoseo_focus_keyword"
                                   value="<?php echo esc_attr($keyword); ?>"
                                   placeholder="e.g. carp hooks, fishing reels..."
                                   style="width:100%;padding:8px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;box-sizing:border-box;">
                        </td>
                    </tr>

                    <!-- Canonical -->
                    <tr>
                        <td style="padding:8px 0;vertical-align:middle;">
                            <label for="ruxoseo_canonical" style="font-size:13px;font-weight:600;color:#1d2327;">Canonical URL</label>
                        </td>
                        <td style="padding:8px 0;">
                            <input type="text"
                                   id="ruxoseo_canonical"
                                   name="ruxoseo_canonical"
                                   value="<?php echo esc_attr($canonical); ?>"
                                   placeholder="Leave empty for the default URL"
                                   style="width:100%;padding:8px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;box-sizing:border-box;">
                        </td>
                    </tr>

                    <!-- NoIndex -->
                    <tr>
                        <td style="padding:8px 0;vertical-align:middle;">
                            <label style="font-size:13px;font-weight:600;color:#1d2327;">Indexare</label>
                        </td>
                        <td style="padding:8px 0;">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="ruxoseo_noindex" id="ruxoseo_noindex" value="1" <?php checked($noindex, '1'); ?>>
                                <span style="font-size:13px;color:#1d2327;"><strong>NoIndex</strong> <?php echo esc_html__('— hide this archive from Google', 'ruxoseo'); ?></span>
                            </label>
                        </td>
                    </tr>

                    <?php if ($is_product_cat): ?>
                    <!-- Google Product Category (doar WooCommerce) -->
                    <tr>
                        <td style="padding:8px 0;vertical-align:middle;">
                            <label for="ruxoseo_google_cat" style="font-size:13px;font-weight:600;color:#1d2327;">Google Category</label>
                        </td>
                        <td style="padding:8px 0;">
                            <input type="text"
                                   id="ruxoseo_google_cat"
                                   name="ruxoseo_google_cat"
                                   value="<?php echo esc_attr($display_gcat); ?>"
                                   list="mseo_taxonomy_list"
                                   placeholder="Search in Google Product Taxonomy..."
                                   style="width:100%;padding:8px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:13px;box-sizing:border-box;">
                            <datalist id="mseo_taxonomy_list">
                                <?php foreach ($gcat_taxonomy as $id => $path): ?>
                                    <option value="<?php echo esc_attr($id . ' - ' . $path); ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                            <p style="font-size:12px;color:#777;margin:4px 0 0;">Pentru Google Merchant Center.</p>
                        </td>
                    </tr>
                    <?php endif; ?>

                </table>

                <!-- AI Generate Button (doar product_cat) -->
                <?php if ($is_product_cat): ?>
                <div style="display:flex;align-items:center;gap:12px;padding-top:4px;border-top:1px solid #f0f0f0;margin-top:4px;">
                    <button type="button"
                            id="ruxoseo_generate_cat"
                            data-term-id="<?php echo (int) $term_id; ?>"
                            style="background:#1a73e8;color:#fff;border:none;padding:9px 18px;border-radius:4px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>
                        </svg>
                        <?php echo esc_html__('Generate SEO with AI', 'ruxoseo'); ?>
                    </button>
                    <span class="spinner" id="ruxoseo_cat_spinner" style="float:none;"></span>
                    <span id="ruxoseo_cat_status" style="font-size:13px;color:#555;"></span>
                </div>
                <?php endif; ?>

            </div>
            </td>
        </tr>
        <?php
    }

    // =========================================================================
    // SAVE
    // =========================================================================

    public function save_term_meta($term_id)
    {
        if (
            !isset($_POST['ruxoseo_term_nonce']) ||
            !wp_verify_nonce(sanitize_key(wp_unslash($_POST['ruxoseo_term_nonce'])), 'ruxoseo_save_term_meta')
        ) {
            return;
        }

        if (!current_user_can('edit_term', $term_id)) {
            return;
        }

        if (isset($_POST['ruxoseo_title'])) {
            $val = sanitize_text_field(wp_unslash($_POST['ruxoseo_title']));
            update_term_meta($term_id, '_ruxoseo_title', $val);
            update_term_meta($term_id, '_ruxoseo_cat_title', $val); // backward compat
        }

        if (isset($_POST['ruxoseo_desc'])) {
            $val = sanitize_textarea_field(wp_unslash($_POST['ruxoseo_desc']));
            update_term_meta($term_id, '_ruxoseo_desc', $val);
            update_term_meta($term_id, '_ruxoseo_cat_desc', $val);
        }

        if (isset($_POST['ruxoseo_focus_keyword'])) {
            update_term_meta($term_id, '_ruxoseo_focus_keyword', sanitize_text_field(wp_unslash($_POST['ruxoseo_focus_keyword'])));
        }

        if (isset($_POST['ruxoseo_canonical'])) {
            update_term_meta($term_id, '_ruxoseo_canonical', esc_url_raw(wp_unslash($_POST['ruxoseo_canonical'])));
        }

        $noindex = isset($_POST['ruxoseo_noindex']) ? '1' : '0';
        update_term_meta($term_id, '_ruxoseo_noindex', $noindex);

        if (isset($_POST['ruxoseo_google_cat'])) {
            $val = sanitize_text_field(wp_unslash($_POST['ruxoseo_google_cat']));
            $id  = '';
            if (preg_match('/^(\d+)\s-\s/', $val, $m)) {
                $id = $m[1];
            } elseif (is_numeric($val)) {
                $id = $val;
            }
            update_term_meta($term_id, '_ruxoseo_google_cat_id', $id);
        }
    }

    // =========================================================================
    // JS
    // =========================================================================

    public function render_js()
    {
        $screen = get_current_screen();
        if (!$screen || $screen->base !== 'term') {
            return;
        }

        wp_enqueue_script('jquery');
        wp_add_inline_script('jquery', '
        (function($) {
            // ── Live preview ────────────────────────────────────────────────
            function mseoUpdate() {
                var titleEl = document.getElementById("ruxoseo_title");
                var descEl  = document.getElementById("ruxoseo_desc");
                if (!titleEl) return;

                var pvTitle = document.getElementById("mseo_preview_title");
                var pvDesc  = document.getElementById("mseo_preview_desc");
                if (pvTitle) pvTitle.textContent = titleEl.value.trim() || titleEl.placeholder || "";
                if (pvDesc && descEl)  pvDesc.textContent  = descEl.value.trim()  || "Meta description va apărea aici...";

                // Counter title
                var tCount = document.getElementById("mseo_title_count");
                if (tCount) {
                    var tLen = titleEl.value.length;
                    tCount.textContent = tLen + "/60";
                    tCount.style.color = tLen > 60 ? "#d63638" : tLen > 50 ? "#dba617" : "#777";
                }
                // Counter desc
                var dCount = document.getElementById("mseo_desc_count");
                if (dCount && descEl) {
                    var dLen = descEl.value.length;
                    dCount.textContent = dLen + "/155";
                    dCount.style.color = dLen > 155 ? "#d63638" : dLen > 140 ? "#dba617" : "#777";
                }
            }

            var t = document.getElementById("ruxoseo_title");
            var d = document.getElementById("ruxoseo_desc");
            if (t) t.addEventListener("input", mseoUpdate);
            if (d) d.addEventListener("input", mseoUpdate);

            // ── Generare AI ──────────────────────────────────────────────────
            $(document).on("click", "#ruxoseo_generate_cat", function(e) {
                e.preventDefault();
                var btn    = $(this);
                var status = $("#ruxoseo_cat_status");
                var termId = btn.data("term-id") || 0;

                if (!termId) {
                    var p = new URLSearchParams(window.location.search);
                    if (p.has("tag_ID")) termId = p.get("tag_ID");
                }

                btn.prop("disabled", true).css("opacity", "0.7");
                $("#ruxoseo_cat_spinner").addClass("is-active");
                status.text("Se generează...").css("color", "#555");

                $.post(ajaxurl, {
                    action:  "ruxoseo_generate_category",
                    nonce:   "' . esc_js(wp_create_nonce('ruxoseo_generate')) . '",
                    term_id: termId
                }, function(r) {
                    if (r.success) {
                        var d = r.data;
                        if (d.title)         { $("#ruxoseo_title").val(d.title); }
                        if (d.description)   { $("#ruxoseo_desc").val(d.description); }
                        if (d.focus_keyword) { $("#ruxoseo_focus_keyword").val(d.focus_keyword); }
                        if (d.google_taxonomy_id && d.google_taxonomy_path) {
                            $("#ruxoseo_google_cat").val(d.google_taxonomy_id + " - " + d.google_taxonomy_path);
                        }
                        mseoUpdate();
                        status.text("✅ Generat! Apasă Actualizează pentru a salva.").css("color", "#00a32a");
                    } else {
                        status.text("❌ " + (r.data || "Eroare")).css("color", "#d63638");
                    }
                }).fail(function() {
                    status.text("❌ Eroare de conexiune.").css("color", "#d63638");
                }).always(function() {
                    btn.prop("disabled", false).css("opacity", "1");
                    $("#ruxoseo_cat_spinner").removeClass("is-active");
                });
            });
        })(jQuery);
        ');
    }

    // =========================================================================
    // Google Taxonomy
    // =========================================================================

    private function get_google_taxonomy(): array
    {
        if ($this->google_taxonomy === null) {
            $file = dirname(dirname(__FILE__)) . '/assets/structs/google_taxonomy.json';
            $this->google_taxonomy = file_exists($file)
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- Reading a bundled local JSON data file.
                ? (json_decode(file_get_contents($file), true) ?: [])
                : [];
        }
        return $this->google_taxonomy;
    }
}

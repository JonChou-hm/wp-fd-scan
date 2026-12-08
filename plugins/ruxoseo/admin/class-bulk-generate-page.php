<?php
/**
 * Bulk AI Metadata Generator Page Class
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Bulk AI Metadata Generator class
 */
class Bulk_Generate_Page
{
    /**
     * Render page content
     */
    public function render()
    {
        // Enqueue jQuery and standard scripts if not present
        wp_enqueue_script('jquery');

        // Fetch posts lacking metadata
        // Read-only pagination parameter for the admin listing; no state change.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
        $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $posts_per_page = 20;

        $args = [
            'post_type' => ['post', 'page', 'product'],
            'post_status' => 'publish',
            'posts_per_page' => $posts_per_page,
            'paged' => $paged,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Meta query required to find posts missing SEO metadata; runs in admin context only.
            'meta_query' => [
                'relation' => 'OR',
                [
                    'key' => '_ruxoseo_title',
                    'compare' => 'NOT EXISTS'
                ],
                [
                    'key' => '_ruxoseo_title',
                    'value' => ''
                ],
                [
                    'key' => '_ruxoseo_desc',
                    'compare' => 'NOT EXISTS'
                ],
                [
                    'key' => '_ruxoseo_desc',
                    'value' => ''
                ]
            ]
        ];

        $query = new \WP_Query($args);
        $total_posts = $query->found_posts;
        $total_pages = $query->max_num_pages;

        // Generate nonce
        $nonce = wp_create_nonce('ruxoseo_bulk_nonce');
        ?>
        <div class="wrap ruxoseo-bulk-page">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:15px; margin-bottom:20px;">
                <h1 style="margin:0;">🏭 Ruxo SEO — Bulk AI Metadata Generator</h1>
                <span style="background: #2271b1; color:#fff; padding:4px 10px; border-radius:12px; font-size:12px; font-weight:600;">
                    <?php
                    /* translators: %d = number of items without complete SEO */
                    printf(esc_html__('%d items without complete SEO', 'ruxoseo'), (int) $total_posts); ?>
                </span>
            </div>
            
            <p class="description" style="margin-bottom:20px; font-size:14px; max-width:800px;">
                Această pagină îți permite să selectezi paginile, articolele sau produsele care nu au titlu sau descriere SEO și să le generezi automat în masă cu Inteligența Artificială (OpenAI sau Gemini), economisind ore întregi de muncă manuală.
            </p>

            <div class="ruxoseo-bulk-tools" style="background:#fff; border:1px solid #c3c4c7; border-radius:8px; padding:20px; margin-bottom:25px; box-shadow:0 1px 3px rgba(0,0,0,0.05); max-width:1000px;">
                <h3 style="margin-top:0; font-size:15px; font-weight:600; border-bottom:1px solid #eee; padding-bottom:10px;"><?php echo esc_html__("⚙️ Bulk AI Generation Options", "ruxoseo"); ?></h3>
                
                <div style="display:flex; flex-wrap:wrap; gap:25px; margin-bottom:20px; align-items:flex-start;">
                    <!-- Choose Tone -->
                    <div style="flex:1; min-width:200px;">
                        <label for="bulk-tone" style="display:block; font-weight:600; margin-bottom:8px; font-size:13px;"><?php echo esc_html__("Generation Tone:", "ruxoseo"); ?></label>
                        <select id="bulk-tone" style="width:100%; height:32px;">
                            <option value="professional">Profesional & Informativ</option>
                            <option value="friendly">Prietenos & Apropiat</option>
                            <option value="luxury"><?php echo esc_html__("Luxury & Elegance", "ruxoseo"); ?></option>
                            <option value="sales"><?php echo esc_html__("Urgent & Sale (FOMO)", "ruxoseo"); ?></option>
                            <option value="educational"><?php echo esc_html__("Educational & Expert", "ruxoseo"); ?></option>
                        </select>
                    </div>

                    <!-- Fields to Generate -->
                    <div style="flex:1; min-width:200px;">
                        <label style="display:block; font-weight:600; margin-bottom:8px; font-size:13px;"><?php echo esc_html__("Fields to Generate:", "ruxoseo"); ?></label>
                        <label style="display:flex; align-items:center; gap:6px; margin-bottom:6px; font-size:13px; cursor:pointer;">
                            <input type="checkbox" name="bulk-fields" value="title" checked>
                            Titlu SEO
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; margin-bottom:6px; font-size:13px; cursor:pointer;">
                            <input type="checkbox" name="bulk-fields" value="description" checked>
                            Meta Descriere
                        </label>
                        <label style="display:flex; align-items:center; gap:6px; font-size:13px; cursor:pointer;">
                            <input type="checkbox" name="bulk-fields" value="keyword">
                            Cuvânt Cheie Focus (automat bazat pe titlu)
                        </label>
                    </div>

                    <!-- Action Trigger -->
                    <div style="flex:1; min-width:200px; display:flex; flex-direction:column; justify-content:center; align-items:flex-start;">
                        <span style="display:block; font-weight:600; margin-bottom:8px; font-size:13px; visibility:hidden;"><?php echo esc_html__("Action", "ruxoseo"); ?></span>
                        <button type="button" id="btn-start-bulk" class="button button-primary button-large" style="height:36px; line-height:34px; font-weight:600; padding:0 20px;">
                            🚀 Pornire Generare AI
                        </button>
                    </div>
                </div>

                <!-- Progress container -->
                <div id="bulk-progress-container" style="display:none; border-top:1px solid #eee; padding-top:15px; margin-top:15px;">
                    <div style="display:flex; justify-content:space-between; margin-bottom:8px; font-size:13px; font-weight:600;">
                        <span id="bulk-progress-status"><?php echo esc_html__("Preparing the processing queue...", "ruxoseo"); ?></span>
                        <span id="bulk-progress-percent">0%</span>
                    </div>
                    <div style="background:#eee; height:12px; border-radius:6px; overflow:hidden; margin-bottom:10px; border:1px solid #c3c4c7;">
                        <div id="bulk-progress-bar" style="background:#00a32a; width:0%; height:100%; transition:width 0.2s ease;"></div>
                    </div>
                    <span id="bulk-progress-counter" style="font-size:12px; color:#646970;">Procesat: 0 / 0 elemente</span>
                </div>
            </div>

            <!-- List Table -->
            <div style="background:#fff; border:1px solid #c3c4c7; border-radius:8px; padding:20px; box-shadow:0 1px 3px rgba(0,0,0,0.05); max-width:1000px;">
                <?php if ($query->have_posts()): ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
                        <div>
                            <button type="button" class="button button-secondary" id="btn-select-all"><?php echo esc_html__("Select All on Page", "ruxoseo"); ?></button>
                            <button type="button" class="button button-secondary" id="btn-deselect-all" style="margin-left:5px;"><?php echo esc_html__("Deselect All", "ruxoseo"); ?></button>
                        </div>
                        <div class="tablenav-pages" style="margin:0;">
                            <?php
                            echo wp_kses_post(paginate_links([
                                'base' => add_query_arg('paged', '%#%'),
                                'format' => '',
                                'prev_text' => __('&laquo; Previous', 'ruxoseo'),
                                'next_text' => __('Next &raquo;', 'ruxoseo'),
                                'total' => $total_pages,
                                'current' => $paged
                            ]));
                            ?>
                        </div>
                    </div>

                    <table class="wp-list-table widefat striped fixed table-view-list" style="width:100%;">
                        <thead>
                            <tr>
                                <th style="width: 40px; text-align:center; padding:10px;"><input type="checkbox" id="cb-select-all-header"></th>
                                <th style="width: 80px; padding:10px;">ID</th>
                                <th style="padding:10px;">Titlu Articol / Produs</th>
                                <th style="width: 120px; padding:10px;">Tip</th>
                                <th style="width: 250px; padding:10px;">Status Date SEO</th>
                                <th style="width: 180px; padding:10px; text-align:center;">Rezultat</th>
                            </tr>
                        </thead>
                        <tbody id="bulk-posts-tbody">
                            <?php
                            while ($query->have_posts()):
                                $query->the_post();
                                $id = get_the_ID();
                                $type = get_post_type();
                                $seo_t = get_post_meta($id, '_ruxoseo_title', true);
                                $seo_d = get_post_meta($id, '_ruxoseo_desc', true);

                                $has_t = !empty($seo_t);
                                $has_d = !empty($seo_d);

                                $status_html = '';
                                if ($has_t && $has_d) {
                                    $status_html = '<span style="color:#00a32a; font-weight:600;">✅ Configurat</span>';
                                } else {
                                    $parts = [];
                                    if (!$has_t) {
                                        $parts[] = '<span style="color:#d63638; font-weight:600;"><?php echo esc_html__("❌ Missing SEO Title", "ruxoseo"); ?></span>';
                                    } else {
                                        $parts[] = '<span style="color:#00a32a;">✔ Titlu OK</span>';
                                    }
                                    if (!$has_d) {
                                        $parts[] = '<span style="color:#d63638; font-weight:600;"><?php echo esc_html__("❌ Missing SEO Description", "ruxoseo"); ?></span>';
                                    } else {
                                        $parts[] = '<span style="color:#00a32a;">✔ Descriere OK</span>';
                                    }
                                    $status_html = implode(' | ', $parts);
                                }
                                ?>
                                <tr id="row-post-<?php echo esc_attr($id); ?>">
                                    <td style="text-align:center; padding:12px 10px;">
                                        <input type="checkbox" class="bulk-select-checkbox" value="<?php echo esc_attr($id); ?>">
                                    </td>
                                    <td style="padding:12px 10px;"><code>#<?php echo esc_html($id); ?></code></td>
                                    <td style="padding:12px 10px;">
                                        <strong><a href="<?php echo esc_url(get_edit_post_link($id)); ?>" target="_blank"><?php the_title(); ?></a></strong>
                                    </td>
                                    <td style="padding:12px 10px;">
                                        <span class="badge" style="background:#646970; text-transform:capitalize;"><?php echo esc_html($type); ?></span>
                                    </td>
                                    <td style="padding:12px 10px; font-size:12px;"><?php echo wp_kses_post($status_html); ?></td>
                                    <td id="result-col-<?php echo esc_attr($id); ?>" style="padding:12px 10px; text-align:center; font-size:12px; color:#646970; font-style:italic;">
                                        <?php echo esc_html__('Waiting', 'ruxoseo'); ?>
                                    </td>
                                </tr>
                            <?php
                            endwhile;
                            wp_reset_postdata();
                            ?>
                        </tbody>
                    </table>

                    <div style="display:flex; justify-content:flex-end; margin-top:15px;">
                        <div class="tablenav-pages" style="margin:0;">
                            <?php
                            echo wp_kses_post(paginate_links([
                                'base' => add_query_arg('paged', '%#%'),
                                'format' => '',
                                'prev_text' => __('&laquo; Previous', 'ruxoseo'),
                                'next_text' => __('Next &raquo;', 'ruxoseo'),
                                'total' => $total_pages,
                                'current' => $paged
                            ]));
                            ?>
                        </div>
                    </div>

                <?php else: ?>
                    <div style="text-align:center; padding:40px 20px;">
                        <span class="dashicons dashicons-saved" style="font-size:48px; width:48px; height:48px; color:#00a32a; margin-bottom:10px;"></span>
                        <h3 style="margin:0; font-size:16px;"><?php echo esc_html__("Congratulations! All posts have complete SEO data.", "ruxoseo"); ?></h3>
                        <p style="color:#646970; margin-top:5px; font-size:13px;"><?php echo esc_html__("No items found with a missing SEO title or description.", "ruxoseo"); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}

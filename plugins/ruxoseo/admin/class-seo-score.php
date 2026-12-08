<?php
/**
 * SEO Score — Sistem Semafor pentru lista de produse WooCommerce
 *
 * Adaugă o coloană "SEO" în edit.php?post_type=product cu semafor:
 *   🔴 Roșu   — SEO neglijat (lipsesc elemente esențiale)
 *   🟡 Galben — SEO parțial (unele elemente lipsesc)
 *   🟢 Verde  — SEO bun (toate elementele esențiale prezente)
 *
 * Criterii verificate:
 *   - SEO Title (_ruxoseo_title)          → esențial
 *   - Meta Description (_ruxoseo_desc)    → esențial
 *   - Focus Keyword (_ruxoseo_focus_keyword) → important
 *   - Descriere lungă (post_content)        → important
 *   - FAQ Schema (_ruxoseo_faq_schema)    → bonus
 *
 * @package RuxoSEO\Admin
 * @since 16.1.0
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class SEO_Score
{
    public function __construct()
    {
        add_action('admin_init', [$this, 'register_hooks']);
    }

    public function register_hooks(): void
    {
        // Ambele hook-uri pentru compatibilitate maximă cu WooCommerce
        add_filter('manage_product_posts_columns',         [$this, 'add_column']);
        add_filter('manage_edit-product_columns',          [$this, 'add_column']);
        add_action('manage_product_posts_custom_column',   [$this, 'render_column'], 10, 2);
        add_action('manage_posts_custom_column',           [$this, 'render_column_generic'], 10, 2);
        add_filter('manage_edit-product_sortable_columns', [$this, 'sortable_columns']);

        // CSS + tooltip JS
        add_action('admin_enqueue_scripts', [$this, 'inline_styles']);

        // Filtrare după scor
        add_action('restrict_manage_posts', [$this, 'filter_dropdown']);
        add_filter('pre_get_posts',         [$this, 'apply_score_filter']);
    }

    // =========================================================================
    // COLOANA
    // =========================================================================

    public function add_column(array $columns): array
    {
        // Inserăm coloana după "title"
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'name') {
                $new['ruxoseo_score'] = '<span title="Ruxo SEO Score">SEO</span>';
            }
        }
        return $new;
    }

    public function render_column_generic(string $column, int $post_id): void
    {
        if (get_post_type($post_id) !== 'product') {
            return;
        }
        $this->render_column($column, $post_id);
    }

    public function render_column(string $column, int $post_id): void
    {
        if ($column !== 'ruxoseo_score') {
            return;
        }

        $score = $this->calculate_score($post_id);
        $color = $score['color'];   // red | yellow | green
        $pct   = $score['pct'];     // 0-100
        $tips  = $score['missing']; // array of missing items

        // Culori
        $colors = [
            'red'    => ['bg' => '#fce8e8', 'dot' => '#d63638', 'label' => 'Slab'],
            'yellow' => ['bg' => '#fef7e0', 'dot' => '#dba617', 'label' => 'Parțial'],
            'green'  => ['bg' => '#edfaef', 'dot' => '#00a32a', 'label' => 'Bun'],
        ];

        $c = $colors[$color];

        // Tooltip text
        $tooltip = $color === 'green'
            ? 'SEO complet optimizat!'
            : 'Lipsește: ' . implode(', ', $tips);

        echo '<div class="mseo-score-wrap" data-tooltip="' . esc_attr($tooltip) . '">';
        echo '<div class="mseo-dot" style="background:' . esc_attr($c['dot']) . ';"></div>';
        echo '<div class="mseo-bar-bg">';
        echo '<div class="mseo-bar-fill" style="width:' . (int)$pct . '%;background:' . esc_attr($c['dot']) . ';"></div>';
        echo '</div>';
        echo '<span class="mseo-pct" style="color:' . esc_attr($c['dot']) . ';">' . (int)$pct . '%</span>';
        echo '</div>';
    }

    public function sortable_columns(array $columns): array
    {
        $columns['ruxoseo_score'] = 'ruxoseo_score';
        return $columns;
    }

    // =========================================================================
    // CALCUL SCOR
    // =========================================================================

    /**
     * Calculează scorul SEO pentru un produs.
     *
     * Punctaj maxim: 100
     *   SEO Title        → 30 pct  (esențial)
     *   Meta Description → 30 pct  (esențial)
     *   Focus Keyword    → 20 pct  (important)
     *   Descriere lungă  → 15 pct  (important)
     *   FAQ Schema       →  5 pct  (bonus)
     *
     * Verde  ≥ 80
     * Galben ≥ 40
     * Roșu   < 40
     */
    public function calculate_score(int $post_id): array
    {
        $score   = 0;
        $missing = [];

        // 1. SEO Title (30 pct)
        $title = get_post_meta($post_id, '_ruxoseo_title', true);
        if (!empty(trim($title))) {
            $score += 30;
        } else {
            $missing[] = 'Titlu SEO';
        }

        // 2. Meta Description (30 pct)
        $desc = get_post_meta($post_id, '_ruxoseo_desc', true);
        if (!empty(trim($desc))) {
            $score += 30;
        } else {
            $missing[] = 'Meta Description';
        }

        // 3. Focus Keyword (20 pct)
        $keyword = get_post_meta($post_id, '_ruxoseo_focus_keyword', true);
        if (!empty(trim($keyword))) {
            $score += 20;
        } else {
            $missing[] = 'Cuvânt Cheie';
        }

        // 4. Descriere lungă / post_content (15 pct)
        $post = get_post($post_id);
        if ($post && !empty(trim(wp_strip_all_tags($post->post_content)))) {
            $score += 15;
        } else {
            $missing[] = 'Descriere lungă';
        }

        // 5. FAQ Schema (5 pct — bonus)
        $faq = get_post_meta($post_id, '_ruxoseo_faq_schema', true);
        if (!empty($faq)) {
            $score += 5;
        }

        // Culoare
        if ($score >= 80) {
            $color = 'green';
        } elseif ($score >= 40) {
            $color = 'yellow';
        } else {
            $color = 'red';
        }

        return [
            'pct'     => $score,
            'color'   => $color,
            'missing' => $missing,
        ];
    }

    // =========================================================================
    // FILTRU DUPĂ SCOR
    // =========================================================================

    public function filter_dropdown(): void
    {
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'product') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $current = isset($_GET['ruxoseo_score_filter']) ? sanitize_text_field(wp_unslash($_GET['ruxoseo_score_filter'])) : '';
        ?>
        <select name="ruxoseo_score_filter" id="ruxoseo_score_filter">
            <option value=""><?php echo esc_html__('— Filter by SEO —', 'ruxoseo'); ?></option>
            <option value="red"    <?php selected($current, 'red'); ?>>🔴 SEO Slab</option>
            <option value="yellow" <?php selected($current, 'yellow'); ?>><?php echo esc_html__('🟡 Partial SEO', 'ruxoseo'); ?></option>
            <option value="green"  <?php selected($current, 'green'); ?>>🟢 SEO Bun</option>
        </select>
        <?php
    }

    public function apply_score_filter(\WP_Query $query): void
    {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter = isset($_GET['ruxoseo_score_filter'])
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            ? sanitize_text_field(wp_unslash($_GET['ruxoseo_score_filter']))
            : '';

        if (!in_array($filter, ['red', 'yellow', 'green'], true)) {
            return;
        }

        if ($query->get('post_type') !== 'product') {
            return;
        }

        // Obținem ID-urile produselor cu scorul cerut
        // Folosim un meta_query pentru a filtra produsele care AU sau NU AU meta keys
        // Logica: calculăm scorul pentru fiecare produs din pagina curentă
        // Pentru filtrare, folosim meta_query pentru a prefiltra după prezența/absența meta keys esențiale

        if ($filter === 'green') {
            // Verde: are title + desc + keyword
            $query->set('meta_query', [
                'relation' => 'AND',
                [
                    'key'     => '_ruxoseo_title',
                    'compare' => 'EXISTS',
                ],
                [
                    'key'     => '_ruxoseo_title',
                    'value'   => '',
                    'compare' => '!=',
                ],
                [
                    'key'     => '_ruxoseo_desc',
                    'compare' => 'EXISTS',
                ],
                [
                    'key'     => '_ruxoseo_desc',
                    'value'   => '',
                    'compare' => '!=',
                ],
                [
                    'key'     => '_ruxoseo_focus_keyword',
                    'compare' => 'EXISTS',
                ],
                [
                    'key'     => '_ruxoseo_focus_keyword',
                    'value'   => '',
                    'compare' => '!=',
                ],
            ]);
        } elseif ($filter === 'red') {
            // Roșu: lipsesc AMBELE (title și desc)
            $query->set('meta_query', [
                'relation' => 'OR',
                [
                    'key'     => '_ruxoseo_title',
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => '_ruxoseo_title',
                    'value'   => '',
                    'compare' => '=',
                ],
            ]);
        } elseif ($filter === 'yellow') {
            // Galben: are title SAU desc dar nu amândouă + keyword
            $query->set('meta_query', [
                'relation' => 'AND',
                [
                    'relation' => 'OR',
                    [
                        'key'     => '_ruxoseo_title',
                        'compare' => 'EXISTS',
                    ],
                    [
                        'key'     => '_ruxoseo_desc',
                        'compare' => 'EXISTS',
                    ],
                ],
                [
                    'relation' => 'OR',
                    [
                        'key'     => '_ruxoseo_focus_keyword',
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key'     => '_ruxoseo_focus_keyword',
                        'value'   => '',
                        'compare' => '=',
                    ],
                ],
            ]);
        }
    }

    // =========================================================================
    // STILURI
    // =========================================================================

    public function inline_styles(): void
    {
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'product') {
            return;
        }

        $css = '/* Coloana SEO — lățime fixă */
        .column-ruxoseo_score {
            width: 90px !important;
        }

        /* Wrapper celulă */
        .mseo-score-wrap {
            display: flex;
            align-items: center;
            gap: 5px;
            position: relative;
            cursor: default;
        }

        /* Punct colorat */
        .mseo-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        /* Bară progres */
        .mseo-bar-bg {
            flex: 1;
            height: 6px;
            background: #e0e0e0;
            border-radius: 3px;
            overflow: hidden;
            min-width: 30px;
        }
        .mseo-bar-fill {
            height: 100%;
            border-radius: 3px;
            transition: width .3s;
        }

        /* Procent */
        .mseo-pct {
            font-size: 11px;
            font-weight: 600;
            min-width: 28px;
            text-align: right;
        }

        /* Tooltip */
        .mseo-score-wrap::after {
            content: attr(data-tooltip);
            position: absolute;
            bottom: calc(100% + 6px);
            left: 50%;
            transform: translateX(-50%);
            background: #1d2327;
            color: #fff;
            font-size: 11px;
            padding: 5px 8px;
            border-radius: 4px;
            white-space: nowrap;
            opacity: 0;
            pointer-events: none;
            transition: opacity .2s;
            z-index: 9999;
            max-width: 220px;
            white-space: normal;
            text-align: center;
        }
        .mseo-score-wrap:hover::after {
            opacity: 1;
        }

        /* Header coloană */
        .column-ruxoseo_score .mseo-header {
            display: flex;
            align-items: center;
            gap: 4px;
        }';

        wp_register_style('ruxoseo-seo-score-inline', false, [], RUXOSEO_VERSION);
        wp_enqueue_style('ruxoseo-seo-score-inline');
        wp_add_inline_style('ruxoseo-seo-score-inline', $css);
    }
}

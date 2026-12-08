<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Migas de pan (breadcrumbs) con shortcode y función de tema.
 * La misma ruta alimenta el BreadcrumbList del grafo Schema.
 */
class RankStorm_Breadcrumbs {

    public static function trail(){
        $items = [ ['name' => __('Inicio', 'rankstorm'), 'url' => home_url('/')] ];
        if (is_front_page() || is_home() && !is_paged()) return $items;
        if (is_singular()){
            $post = get_queried_object();
            if ($post && $post->post_type === 'page'){
                $anc = array_reverse(get_post_ancestors($post->ID));
                foreach ($anc as $aid) $items[] = ['name' => get_the_title($aid), 'url' => get_permalink($aid)];
            } elseif ($post){
                $cats = get_the_category($post->ID);
                if ($cats){
                    $cat = $cats[0];
                    $parents = array_reverse(get_ancestors($cat->term_id, 'category'));
                    foreach ($parents as $pid){ $t = get_term($pid); if ($t && !is_wp_error($t)) $items[] = ['name' => $t->name, 'url' => get_term_link($t)]; }
                    $items[] = ['name' => $cat->name, 'url' => get_term_link($cat)];
                }
            }
            if ($post) $items[] = ['name' => get_the_title($post), 'url' => get_permalink($post)];
        } elseif (is_category() || is_tag() || is_tax()){
            $term = get_queried_object();
            if ($term) $items[] = ['name' => $term->name, 'url' => get_term_link($term)];
        } elseif (is_author()){
            $a = get_queried_object();
            if ($a) $items[] = ['name' => $a->display_name, 'url' => get_author_posts_url($a->ID)];
        } elseif (is_search()){
            /* translators: %s: el texto de la búsqueda realizada. */
            $items[] = ['name' => sprintf(__('Resultados de búsqueda: %s', 'rankstorm'), get_search_query()), 'url' => home_url('/?s=' . urlencode(get_search_query()))];
        } elseif (is_404()){
            $items[] = ['name' => __('Página no encontrada', 'rankstorm'), 'url' => ''];
        }
        return $items;
    }

    public static function render(){
        $opts = rankstorm_options();
        if (isset($opts['breadcrumbs_enabled']) && !$opts['breadcrumbs_enabled']) return '';
        $sep = !empty($opts['breadcrumb_sep']) ? $opts['breadcrumb_sep'] : '»';
        $trail = self::trail();
        if (count($trail) < 2) return '';
        $html = '<nav class="rankstorm-breadcrumbs" aria-label="breadcrumb"><ol>';
        $last = count($trail) - 1;
        foreach ($trail as $i => $it){
            $html .= '<li>';
            if ($i < $last && $it['url']) $html .= '<a href="' . esc_url($it['url']) . '">' . esc_html($it['name']) . '</a>';
            else $html .= '<span aria-current="page">' . esc_html($it['name']) . '</span>';
            if ($i < $last) $html .= ' <span class="rankstorm-sep">' . esc_html($sep) . '</span> ';
            $html .= '</li>';
        }
        return $html . '</ol></nav>';
    }
}
add_shortcode('rankstorm_breadcrumbs', function(){ return RankStorm_Breadcrumbs::render(); });
if (!function_exists('rankstorm_breadcrumbs')){ function rankstorm_breadcrumbs(){
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML construido por el propio plugin con todas sus partes escapadas (esc_html/esc_attr/esc_url).
    echo RankStorm_Breadcrumbs::render();
} }

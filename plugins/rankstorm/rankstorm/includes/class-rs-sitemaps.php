<?php
if (!defined('ABSPATH')) exit;

class RankStorm_Sitemaps {
    public function __construct(){
        add_action('init', [$this,'rewrite']);
        add_action('template_redirect', [$this,'render']);
        // 1.19.0: un solo sistema de sitemaps. Se apaga el del núcleo (wp-sitemap.xml)
        // para no exponer dos índices distintos a los buscadores, y el de RankStorm
        // se anuncia en robots.txt. (Se eliminó además el submenú duplicado
        // 'rankstorm-sitemaps' que se registraba dos veces: aquí y en RankStorm_Admin.)
        // Compatibilidad (2.2.0): con Yoast/Rank Math activo no se apaga el
        // sitemap del núcleo ni se anuncia el de RankStorm en robots.txt.
        add_filter('wp_sitemaps_enabled', function($enabled){
            return (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) ? $enabled : false;
        });
        add_filter('robots_txt', function($output){
            if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return $output;
            $output .= "\nSitemap: " . home_url('/sitemap.xml') . "\n";
            $opts = rankstorm_options();
            // 2.4.0: el sitemap de noticias se anuncia también (activado por defecto).
            if (!isset($opts['news_sitemap']) || !empty($opts['news_sitemap'])) $output .= "Sitemap: " . home_url('/sitemap-news.xml') . "\n";
            if (!empty($opts['robots_extra'])) $output .= trim($opts['robots_extra']) . "\n";
            return $output;
        }, 10);
        // Autocuración de reglas: el flush de activación corre en una petición donde las
        // reglas del plugin aún no están registradas (init ya pasó), así que el sitemap
        // podía dar 404 hasta visitar Ajustes > Enlaces permanentes. Al cambiar la
        // versión, se regeneran las reglas una sola vez con el plugin ya cargado.
        add_action('init', function(){
            if (get_option('rankstorm_rules_version') !== RANKSTORM_VERSION){
                update_option('rankstorm_rules_version', RANKSTORM_VERSION);
                flush_rewrite_rules(false);
            }
        }, 20);
    }
    public function rewrite(){
        add_rewrite_rule('sitemap\.xml$', 'index.php?rankstorm_sitemap=index', 'top');
        add_rewrite_rule('post-sitemap\.xml$', 'index.php?rankstorm_sitemap=post', 'top');
        add_rewrite_rule('page-sitemap\.xml$', 'index.php?rankstorm_sitemap=page', 'top');
        add_rewrite_rule('category-sitemap\.xml$', 'index.php?rankstorm_sitemap=category', 'top');
        add_rewrite_rule('post_tag-sitemap\.xml$', 'index.php?rankstorm_sitemap=post_tag', 'top');
        // 2.4.0: sitemap de Google News, con el mismo nombre que usa Squirrly
        // (sitemap-news.xml) para no romper lo ya enviado a Search Console.
        add_rewrite_rule('sitemap-news\.xml$', 'index.php?rankstorm_sitemap=news', 'top');
        add_rewrite_tag('%rankstorm_sitemap%', '([^&]+)');
    }
    private function xml_header(){ header('Content-Type: application/xml; charset=utf-8'); echo '<?xml version="1.0" encoding="UTF-8"?>'; }
    public function render(){
        $q = get_query_var('rankstorm_sitemap');
        if (!$q) return;
        // Compatibilidad (2.2.0): con Yoast/Rank Math activo, su sitemap manda.
        if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return;
        if ($q==='index'){
            $this->xml_header();
            echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
            $base = home_url('/');
            foreach (['post','page','category','post_tag'] as $type){
                echo '<sitemap><loc>'. esc_url($base . $type . '-sitemap.xml') .'</loc></sitemap>';
            }
            // 2.7.0: el sitemap de video se enlaza desde el índice.
            if (class_exists('RankStorm_VideoSitemap') && RankStorm_VideoSitemap::enabled()){
                echo '<sitemap><loc>'. esc_url($base . 'video-sitemap.xml') .'</loc></sitemap>';
            }
            echo '</sitemapindex>'; exit;
        }
        if ($q==='news'){
            // 2.4.0: Google News — solo entradas de las últimas 48 horas.
            $opts = rankstorm_options();
            if (isset($opts['news_sitemap']) && empty($opts['news_sitemap'])){ status_header(404); exit; }
            $this->xml_header();
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';
            $pub_name = get_bloginfo('name');
            $lang = substr(get_locale(), 0, 2); if (!$lang) $lang = 'es';
            $qv = new WP_Query(['post_type'=>'post', 'post_status'=>'publish', 'posts_per_page'=>1000, 'orderby'=>'date', 'order'=>'DESC']);
            // Ventana exacta de 48 horas, filtrada aquí sobre la fecha real.
            $cutoff = time() - 48 * HOUR_IN_SECONDS;
            while ($qv->have_posts()){ $qv->the_post();
                $ts = get_post_time('U', true);
                if ($ts < $cutoff) continue;
                echo '<url><loc>'. esc_url(get_permalink()) .'</loc>';
                echo '<news:news><news:publication><news:name>'. esc_html($pub_name) .'</news:name><news:language>'. esc_html($lang) .'</news:language></news:publication>';
                echo '<news:publication_date>'. esc_html(get_post_time('c', true)) .'</news:publication_date>';
                echo '<news:title>'. esc_html(get_the_title()) .'</news:title></news:news></url>';
            } wp_reset_postdata();
            echo '</urlset>'; exit;
        }
        $this->xml_header();
        // 2.0.0: las entradas incluyen su imagen destacada (sitemap de imágenes).
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';
        if ($q==='post' || $q==='page'){
            $qv = new WP_Query(['post_type'=>$q, 'post_status'=>'publish', 'posts_per_page'=>1000, 'orderby'=>'modified', 'order'=>'DESC']);
            while ($qv->have_posts()){ $qv->the_post();
                echo '<url><loc>'. esc_url(get_permalink()) .'</loc><lastmod>'. esc_html(get_post_modified_time('c', true)) .'</lastmod>';
                if (has_post_thumbnail()){
                    $img = wp_get_attachment_image_src(get_post_thumbnail_id(), 'full');
                    if ($img && !empty($img[0])){
                        echo '<image:image><image:loc>'. esc_url($img[0]) .'</image:loc>';
                        $cap = get_the_title();
                        if ($cap) echo '<image:title>'. esc_html($cap) .'</image:title>';
                        echo '</image:image>';
                    }
                }
                echo '</url>';
            } wp_reset_postdata();
        } elseif ($q==='category' || $q==='post_tag'){
            $terms = get_terms(['taxonomy'=>$q, 'hide_empty'=>true]);
            if (!is_wp_error($terms)){
                foreach ($terms as $t){
                    echo '<url><loc>'. esc_url(get_term_link($t)) .'</loc></url>';
                }
            }
        }
        echo '</urlset>'; exit;
    }
}
new RankStorm_Sitemaps();

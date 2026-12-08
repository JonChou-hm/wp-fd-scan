<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm 2.7.0 — Sitemap de video (orden expresa del dueño, 30 nov
 * 2026, que revoca la exclusión del 25 nov).
 *
 * Sirve /video-sitemap.xml con video:video para los contenidos que
 * llevan videos de YouTube o Vimeo incrustados o subidos a la
 * biblioteca. Los datos se extraen solos del embed (oEmbed con caché en
 * la meta del post); los campos que el dueño fije a mano en el metabox
 * (_rankstorm_video_title, _rankstorm_video_desc, _rankstorm_video_duration) mandan
 * siempre sobre lo extraído. Se enlaza desde el índice de sitemaps.
 */
class RankStorm_VideoSitemap {

    public function __construct(){
        add_action('init', function(){
            add_rewrite_rule('video-sitemap\.xml$', 'index.php?rankstorm_video_sitemap=1', 'top');
            add_rewrite_tag('%rankstorm_video_sitemap%', '([0-9]+)');
        });
        add_action('template_redirect', [$this, 'render'], 2);
    }

    public static function enabled(){
        $o = rankstorm_options();
        return !isset($o['video_sitemap']) || !empty($o['video_sitemap']);
    }

    /** Extrae los videos de un post: lista de [kind, id|url, ...]. */
    public static function extract($post){
        $content = (string) $post->post_content;
        $found = [];
        if (preg_match_all('#(?:youtube\.com/(?:embed|shorts)/|youtube-nocookie\.com/embed/|youtu\.be/|youtube\.com/watch\?v=)([A-Za-z0-9_-]{6,})#', $content, $m)){
            foreach (array_unique($m[1]) as $id) $found[] = ['kind' => 'youtube', 'id' => $id];
        }
        if (preg_match_all('#(?:player\.vimeo\.com/video/|vimeo\.com/)(\d+)#', $content, $m)){
            foreach (array_unique($m[1]) as $id) $found[] = ['kind' => 'vimeo', 'id' => $id];
        }
        // Videos subidos: bloque de video con id de adjunto o <video src>.
        if (preg_match_all('/<!--\s*wp:video\s+(\{[^}]*\})\s*-->/', $content, $m)){
            foreach ($m[1] as $json){
                $j = json_decode($json, true);
                if (!empty($j['id'])) $found[] = ['kind' => 'upload', 'id' => intval($j['id'])];
            }
        }
        if (preg_match_all('#<video[^>]+src=["\']([^"\']+)["\']#i', $content, $m)){
            foreach (array_unique($m[1]) as $src) $found[] = ['kind' => 'file', 'url' => $src];
        }
        return $found;
    }

    /** Datos oEmbed con caché en la meta del post (una sola petición por video). */
    private static function oembed($post_id, $kind, $id){
        $key = '_rankstorm_voe_' . $kind . '_' . $id;
        $cached = get_post_meta($post_id, $key, true);
        if (is_array($cached)) return $cached;
        $url = $kind === 'youtube'
            ? 'https://www.youtube.com/oembed?url=' . urlencode('https://www.youtube.com/watch?v=' . $id) . '&format=json'
            : 'https://vimeo.com/api/oembed.json?url=' . urlencode('https://vimeo.com/' . $id);
        $r = wp_remote_get($url, ['timeout' => 8]);
        $data = ['title' => '', 'thumb' => '', 'duration' => 0];
        if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200){
            $j = json_decode(wp_remote_retrieve_body($r), true);
            if (is_array($j)){
                $data['title'] = sanitize_text_field($j['title'] ?? '');
                $data['thumb'] = esc_url_raw($j['thumbnail_url'] ?? '');
                $data['duration'] = intval($j['duration'] ?? 0);
            }
        }
        update_post_meta($post_id, $key, $data);
        return $data;
    }

    /** Fila lista para el XML de un video de un post. */
    private static function row($post, $v){
        $title = trim((string) get_post_meta($post->ID, '_rankstorm_video_title', true));
        $desc  = trim((string) get_post_meta($post->ID, '_rankstorm_video_desc', true));
        $dur   = intval(get_post_meta($post->ID, '_rankstorm_video_duration', true));
        $thumb = ''; $player = ''; $file = '';
        if ($v['kind'] === 'youtube'){
            $player = 'https://www.youtube.com/embed/' . $v['id'];
            $oe = self::oembed($post->ID, 'youtube', $v['id']);
            $thumb = $oe['thumb'] ?: 'https://i.ytimg.com/vi/' . $v['id'] . '/hqdefault.jpg';
            if ($title === '') $title = $oe['title'];
            if (!$dur && $oe['duration']) $dur = $oe['duration'];
        } elseif ($v['kind'] === 'vimeo'){
            $player = 'https://player.vimeo.com/video/' . $v['id'];
            $oe = self::oembed($post->ID, 'vimeo', $v['id']);
            $thumb = $oe['thumb'];
            if ($title === '') $title = $oe['title'];
            if (!$dur && $oe['duration']) $dur = $oe['duration'];
        } elseif ($v['kind'] === 'upload'){
            $file = wp_get_attachment_url($v['id']);
            if (!$file) return null;
            $meta = wp_get_attachment_metadata($v['id']);
            if (!$dur && !empty($meta['length'])) $dur = intval($meta['length']);
            $poster = get_post_meta($v['id'], '_wp_attachment_image_alt', true); // no es imagen: solo informativo
            $thumb = get_the_post_thumbnail_url($post, 'large') ?: '';
            if ($title === '') $title = get_the_title($v['id']);
        } else { // file
            $file = $v['url'];
            $thumb = get_the_post_thumbnail_url($post, 'large') ?: '';
        }
        if ($title === '') $title = get_the_title($post);
        if ($desc === ''){
            $desc = trim((string) get_post_meta($post->ID, '_rankstorm_desc', true));
            if ($desc === '') $desc = wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 40, '');
        }
        if ($thumb === '') $thumb = get_the_post_thumbnail_url($post, 'large') ?: '';
        // Sin miniatura no hay fila válida de video: Google la exige.
        if ($thumb === '' || ($player === '' && $file === '')) return null;
        return ['thumb' => $thumb, 'title' => $title, 'desc' => $desc, 'duration' => $dur, 'player' => $player, 'file' => $file,
            'pub' => get_post_time('c', true, $post)];
    }

    public function render(){
        if (!get_query_var('rankstorm_video_sitemap')) return;
        if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return;
        if (!self::enabled()){ status_header(404); exit; }
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>';
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">';
        $q = new WP_Query(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => 500, 'orderby' => 'modified', 'order' => 'DESC']);
        while ($q->have_posts()){
            $q->the_post();
            $post = get_post();
            $videos = self::extract($post);
            if (!$videos) continue;
            $rows = [];
            foreach ($videos as $v){ $r = self::row($post, $v); if ($r) $rows[] = $r; }
            if (!$rows) continue;
            echo '<url><loc>' . esc_url(get_permalink($post)) . '</loc>';
            foreach ($rows as $r){
                echo '<video:video>';
                echo '<video:thumbnail_loc>' . esc_url($r['thumb']) . '</video:thumbnail_loc>';
                echo '<video:title>' . esc_html(mb_substr($r['title'], 0, 100)) . '</video:title>';
                echo '<video:description>' . esc_html(mb_substr($r['desc'], 0, 2000)) . '</video:description>';
                if ($r['player']) echo '<video:player_loc>' . esc_url($r['player']) . '</video:player_loc>';
                if ($r['file']) echo '<video:content_loc>' . esc_url($r['file']) . '</video:content_loc>';
                if ($r['duration'] > 0) echo '<video:duration>' . intval($r['duration']) . '</video:duration>';
                echo '<video:publication_date>' . esc_html($r['pub']) . '</video:publication_date>';
                echo '</video:video>';
            }
            echo '</url>';
        }
        wp_reset_postdata();
        echo '</urlset>';
        exit;
    }
}
new RankStorm_VideoSitemap();

<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm 2.7.1 — Detector de duplicados con resolución en un clic.
 * Detecta pares de posts/páginas (a) con el mismo título o título casi
 * idéntico y (b) con contenido sustancialmente duplicado (similitud de
 * fragmentos de 5 palabras, Jaccard). El detector SOLO detecta y propone:
 * ninguna acción se aplica sin que el dueño pulse en el panel.
 * Vías de resolución por par: manual (el dueño elige cuál se queda; el otro
 * pasa a borrador o papelera, con 301 opcional al conservado usando el
 * módulo de redirecciones existente) y «Resolver con IA» (solo visible si
 * la IA está conectada: ai_enabled + clave presente, RankStorm_AI::ready()).
 * La IA propone cuál conservar; el panel muestra la propuesta y el dueño
 * confirma con un clic antes de aplicar. Todo queda en el registro
 * rankstorm_dup_log. Nunca se borra nada de forma definitiva: la papelera es
 * el destino más duro.
 */
class RankStorm_Duplicates {

    const TITLE_NEAR = 0.85;   // similitud de título para «casi idéntico»
    const CONTENT_DUP = 0.60;  // Jaccard de shingles para «sustancialmente duplicado»

    public static function norm($s){
        $s = html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8');
        $s = mb_strtolower($s);
        $s = remove_accents($s);
        $s = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s);
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static function shingles($words, $n = 5){
        $set = [];
        $total = count($words);
        if ($total < $n){ if ($total) $set[md5(implode(' ', $words))] = true; return $set; }
        for ($i = 0; $i + $n <= $total; $i++) $set[md5(implode(' ', array_slice($words, $i, $n)))] = true;
        return $set;
    }

    public static function content_words($content){
        if (class_exists('RankStorm_Tools')) return RankStorm_Tools::content_words($content);
        $text = wp_strip_all_tags(strip_shortcodes((string) $content));
        $text = self::norm(html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
        $w = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        return $w ?: [];
    }

    /** Escaneo completo: devuelve pares [['a'=>WP_Post,'b'=>WP_Post,'reasons'=>[...],'title_sim'=>float,'content_sim'=>float], ...] */
    public static function scan($limit = 500){
        $posts = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'posts_per_page' => $limit, 'orderby' => 'date', 'order' => 'ASC']);
        $meta = [];
        foreach ($posts as $p){
            $words = self::content_words($p->post_content);
            $meta[$p->ID] = ['post' => $p, 'title' => self::norm($p->post_title), 'words' => $words, 'shingles' => count($words) > 30 ? self::shingles($words) : []];
        }
        $pairs = []; $ids = array_keys($meta); $n = count($ids);
        for ($i = 0; $i < $n; $i++){
            for ($j = $i + 1; $j < $n; $j++){
                $A = $meta[$ids[$i]]; $B = $meta[$ids[$j]];
                $reasons = []; $tsim = 0; $csim = 0;
                if ($A['title'] !== '' && $A['title'] === $B['title']){ $reasons[] = 'title_exact'; $tsim = 1.0; }
                elseif ($A['title'] !== '' && $B['title'] !== ''){
                    similar_text($A['title'], $B['title'], $pct); $tsim = $pct / 100;
                    if ($tsim >= self::TITLE_NEAR) $reasons[] = 'title_near';
                }
                if ($A['shingles'] && $B['shingles']){
                    $inter = count(array_intersect_key($A['shingles'], $B['shingles']));
                    $union = count($A['shingles'] + $B['shingles']);
                    $csim = $union ? $inter / $union : 0;
                    if ($csim >= self::CONTENT_DUP) $reasons[] = 'content';
                }
                if ($reasons) $pairs[] = ['a' => $A['post'], 'b' => $B['post'], 'reasons' => $reasons, 'title_sim' => round($tsim, 3), 'content_sim' => round($csim, 3), 'words_a' => count($A['words']), 'words_b' => count($B['words'])];
            }
        }
        return $pairs;
    }

    public static function ai_available(){
        return class_exists('RankStorm_AI') && RankStorm_AI::ready();
    }

    /** Puntuación de «más completo»: palabras, imagen destacada, SEO rellenado. */
    private static function completeness($post, $words){
        $s = $words;
        if (get_post_thumbnail_id($post->ID)) $s += 50;
        if (trim((string) get_post_meta($post->ID, '_rankstorm_desc', true)) !== '') $s += 30;
        if (trim((string) get_post_meta($post->ID, '_rankstorm_focus_kw', true)) !== '') $s += 20;
        return $s;
    }

    /**
     * Propuesta de la IA: cuál post conservar. Si la IA está conectada se le
     * pregunta (JSON estricto keep/retire); si falla o no valida, manda la
     * heurística local (más completo; en empate, el más reciente). La
     * propuesta NO aplica nada: el dueño confirma en el panel.
     */
    public static function ai_propose($a, $b){
        $wa = count(self::content_words($a->post_content)); $wb = count(self::content_words($b->post_content));
        $sa = self::completeness($a, $wa); $sb = self::completeness($b, $wb);
        $keep = $sa === $sb ? (strtotime($a->post_date) >= strtotime($b->post_date) ? $a : $b) : ($sa > $sb ? $a : $b);
        $why = sprintf('Heurística local: el conservado es el más completo (%d frente a %d puntos; palabras %d/%d) y, en empate, el más reciente.', max($sa, $sb), min($sa, $sb), $wa, $wb);
        $source = 'heuristic';
        if (self::ai_available()){
            $sys = 'Eres un editor SEO. Respondes SOLO con JSON válido: {"keep": ID}.';
            $usr = "Dos artículos duplicados. Elige cuál conservar (el más completo y reciente) y responde con su ID.\n"
                . "A: ID {$a->ID}, título «{$a->post_title}», fecha {$a->post_date}, palabras {$wa}.\n"
                . "B: ID {$b->ID}, título «{$b->post_title}», fecha {$b->post_date}, palabras {$wb}.";
            $out = RankStorm_AI::chat($sys, $usr, 60, function($r){ return strpos($r, '{') !== false; });
            if (!is_wp_error($out)){
                $j = json_decode(substr($out, strpos($out, '{'), strrpos($out, '}') - strpos($out, '{') + 1), true);
                if (is_array($j) && isset($j['keep']) && in_array(intval($j['keep']), [$a->ID, $b->ID], true)){
                    $keep = intval($j['keep']) === $a->ID ? $a : $b; $source = 'ai';
                    $why = 'La IA conectada eligió conservar el artículo más completo y reciente de los dos.';
                }
            }
        }
        $retire = $keep->ID === $a->ID ? $b : $a;
        return ['keep' => $keep, 'retire' => $retire, 'why' => $why, 'source' => $source];
    }

    /** Aplica la resolución (la dispara siempre el dueño desde el panel). */
    public static function resolve($keep_id, $retire_id, $mode, $redirect, $via){
        $keep = get_post($keep_id); $retire = get_post($retire_id);
        if (!$keep || !$retire || $keep_id === $retire_id) return new WP_Error('rankstorm_dup', 'Par no válido.');
        if (!current_user_can('edit_post', $retire_id)) return new WP_Error('rankstorm_dup', 'Sin permiso.');
        $retire_link = get_permalink($retire);
        $from = wp_parse_url($retire_link, PHP_URL_PATH);
        $q = wp_parse_url($retire_link, PHP_URL_QUERY);
        if ($q) $from .= '?' . $q; // permalinks simples (?p=ID): la query es la identidad
        $to = get_permalink($keep);
        if ($mode === 'trash') wp_trash_post($retire_id);
        else wp_update_post(['ID' => $retire_id, 'post_status' => 'draft']);
        $did_redirect = false;
        if ($redirect && $from && $to){
            $rows = (array) get_option('rankstorm_redirects', []);
            $found = false;
            foreach ($rows as $r){ if (rtrim((string) ($r['from'] ?? ''), '/') === rtrim($from, '/')) $found = true; }
            if (!$found){ $rows[] = ['from' => $from, 'to' => $to, 'code' => 301]; update_option('rankstorm_redirects', $rows); $did_redirect = true; }
        }
        $log = (array) get_option('rankstorm_dup_log', []);
        $log[] = ['when' => current_time('mysql'), 'user' => get_current_user_id(), 'keep' => $keep_id, 'retire' => $retire_id, 'mode' => $mode, 'redirect' => $did_redirect ? 301 : 0, 'via' => $via];
        update_option('rankstorm_dup_log', array_slice($log, -100), false);
        return true;
    }

    public static function post_manual(){
        check_admin_referer('rankstorm_dup_resolve');
        if (!current_user_can(rankstorm_cap_manage())) wp_die('Sin permiso.');
        $keep = intval($_POST['rankstorm_keep'] ?? 0); $retire = intval($_POST['rankstorm_retire'] ?? 0);
        $mode = sanitize_key($_POST['rankstorm_mode'] ?? 'draft'); if (!in_array($mode, ['draft', 'trash'], true)) $mode = 'draft';
        $r = self::resolve($keep, $retire, $mode, !empty($_POST['rankstorm_redirect']), 'manual');
        wp_safe_redirect(admin_url('admin.php?page=rankstorm-duplicates&rankstorm_dup_msg=' . (is_wp_error($r) ? 'error' : 'done'))); exit;
    }

    public static function post_ai_apply(){
        check_admin_referer('rankstorm_dup_ai_apply');
        if (!current_user_can(rankstorm_cap_manage())) wp_die('Sin permiso.');
        if (!self::ai_available()) wp_safe_redirect(admin_url('admin.php?page=rankstorm-duplicates&rankstorm_dup_msg=noai')); 
        $keep = intval($_POST['rankstorm_keep'] ?? 0); $retire = intval($_POST['rankstorm_retire'] ?? 0);
        $mode = sanitize_key($_POST['rankstorm_mode'] ?? 'draft'); if (!in_array($mode, ['draft', 'trash'], true)) $mode = 'draft';
        $r = self::resolve($keep, $retire, $mode, true, 'ai');
        wp_safe_redirect(admin_url('admin.php?page=rankstorm-duplicates&rankstorm_dup_msg=' . (is_wp_error($r) ? 'error' : 'done'))); exit;
    }
}
add_action('admin_post_rankstorm_dup_manual', ['RankStorm_Duplicates', 'post_manual']);
add_action('admin_post_rankstorm_dup_ai_apply', ['RankStorm_Duplicates', 'post_ai_apply']);

<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Motor de análisis SEO y de legibilidad (estilo semáforo).
 * Pensado para español: sílabas aproximadas, índice Fernández Huerta,
 * voz pasiva perifrástica y palabras de transición en español.
 */
class RankStorm_Analysis {

    private static function words($text){
        $text = wp_strip_all_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        return preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
    private static function syllables_es($word){
        $w = mb_strtolower($word, 'UTF-8');
        $w = preg_replace('/[^a-záéíóúüñ]/u', '', $w);
        if ($w === '') return 0;
        // Grupos vocálicos = sílabas aproximadas (diptongos comunes cuentan como uno)
        preg_match_all('/[aeiouáéíóúü]+/u', $w, $m);
        $n = count($m[0]);
        foreach ($m[0] as $g){
            // hiato frecuente: vocal abierta acentuada junto a otra vocal
            if (preg_match('/[íú][aeoáéó]|[aeoáéó][íú]/u', $g)) $n++;
        }
        return max(1, $n);
    }
    private static function sentences($text){
        $text = wp_strip_all_tags($text);
        $parts = preg_split('/[.!?…]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_filter(array_map('trim', $parts), function($s){ return self::words($s); }));
    }

    /**
     * Analiza un post y devuelve score, semáforo y comprobaciones.
     * $overrides (2.6.0, análisis en vivo): valores sin guardar que
     * sustituyen a la meta guardada — kw, title, desc, cornerstone,
     * has_thumb, slug y post_title. Sin overrides lee de la base de datos.
     * Cada comprobación lleva grupo ('seo' o 'read'), estado
     * ('good' | 'warn' | 'bad' | 'na' = sin aplicar) y una sugerencia
     * concreta cuando no está en verde.
     */
    public static function analyze($post, $overrides = []){
        $checks = [];
        $meta = function($k) use ($post, $overrides){
            return array_key_exists($k, $overrides) ? $overrides[$k] : get_post_meta($post->ID, '_rankstorm_'.$k, true);
        };
        $kw    = trim((string) $meta('focus_kw'));
        $title = (string) $meta('title');
        $desc  = (string) $meta('desc');
        $disp_title = $title !== '' ? $title : (isset($overrides['post_title']) ? (string) $overrides['post_title'] : get_the_title($post));
        $content = (string) $post->post_content;
        $plain = wp_strip_all_tags($content);
        $words = self::words($plain);
        $wc = count($words);
        $cornerstone = (bool) $meta('cornerstone');
        $has_thumb = array_key_exists('has_thumb', $overrides) ? (bool) $overrides['has_thumb'] : has_post_thumbnail($post->ID);
        $add = function($status, $text, $group = 'seo', $tip = '') use (&$checks){ $checks[] = ['status'=>$status, 'text'=>$text, 'group'=>$group, 'tip'=>$tip]; };

        // ---------- SEO ----------
        if ($kw === ''){
            $add('bad', __('Falta la keyword objetivo: defínela en el metabox para activar el análisis completo.', 'rankstorm'), 'seo', __('Escribe la frase que quieres posicionar en «Frase clave objetivo».', 'rankstorm'));
            // Sin keyword, las comprobaciones que dependen de ella quedan
            // «sin aplicar» (gris) en vez de desaparecer.
            foreach ([
                __('La keyword está en el título SEO.', 'rankstorm'),
                __('La keyword está en la meta descripción.', 'rankstorm'),
                __('La keyword aparece en la introducción (primeras 100 palabras).', 'rankstorm'),
                __('La keyword aparece en algún subtítulo (H2/H3).', 'rankstorm'),
                __('La keyword está en la URL.', 'rankstorm'),
            ] as $na_text){
                $add('na', $na_text, 'seo', __('Define primero la keyword objetivo.', 'rankstorm'));
            }
        } else {
            $kwl = mb_strtolower($kw, 'UTF-8');
            $in = function($haystack) use ($kwl){ return mb_strpos(mb_strtolower((string)$haystack, 'UTF-8'), $kwl) !== false; };
            $add($in($disp_title) ? 'good' : 'bad', $in($disp_title) ? __('La keyword está en el título SEO.', 'rankstorm') : __('La keyword NO está en el título SEO.', 'rankstorm'), 'seo', $in($disp_title) ? '' : __('Añade la keyword al título SEO, al principio si encaja.', 'rankstorm'));
            $add($in($desc) ? 'good' : 'warn', $in($desc) ? __('La keyword está en la meta descripción.', 'rankstorm') : __('La keyword no aparece en la meta descripción.', 'rankstorm'), 'seo', $in($desc) ? '' : __('Menciona la keyword en la meta descripción.', 'rankstorm'));
            $first = implode(' ', array_slice($words, 0, 100));
            $add($in($first) ? 'good' : 'warn', $in($first) ? __('La keyword aparece en la introducción (primeras 100 palabras).', 'rankstorm') : __('La keyword no aparece en las primeras 100 palabras.', 'rankstorm'), 'seo', $in($first) ? '' : __('Nombra la keyword en el primer párrafo.', 'rankstorm'));
            preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/is', $content, $hm);
            $in_sub = false; foreach ($hm[1] as $h){ if ($in(wp_strip_all_tags($h))) { $in_sub = true; break; } }
            $add($in_sub ? 'good' : 'warn', $in_sub ? __('La keyword aparece en algún subtítulo (H2/H3).', 'rankstorm') : __('Usa la keyword en al menos un subtítulo H2 o H3.', 'rankstorm'), 'seo', $in_sub ? '' : __('Pon la keyword en un subtítulo H2 o H3.', 'rankstorm'));
            $slug = isset($overrides['slug']) ? (string) $overrides['slug'] : $post->post_name;
            $kw_slug = trim(preg_replace('/[^a-z0-9]+/iu', '-', remove_accents($kwl)), '-');
            $add(strpos($slug, $kw_slug) !== false ? 'good' : 'warn', strpos($slug, $kw_slug) !== false ? __('La keyword está en la URL.', 'rankstorm') : __('La keyword no está en la URL (slug).', 'rankstorm'), 'seo', strpos($slug, $kw_slug) !== false ? '' : __('Incluye la keyword en el slug, en minúsculas y con guiones.', 'rankstorm'));
            if ($wc >= 100){
                $occ = preg_match_all('/' . preg_quote($kwl, '/') . '/iu', mb_strtolower($plain, 'UTF-8'));
                $density = $wc ? ($occ / $wc) * 100 : 0;
                /* translators: %1$.1f: densidad de la keyword en porcentaje. %2$d: número de apariciones de la keyword. */
                if ($density >= 0.5 && $density <= 2.5) $add('good', sprintf(__('Densidad de keyword saludable: %1$.1f%% (%2$d veces).', 'rankstorm'), $density, $occ));
                /* translators: %.1f: densidad de la keyword en porcentaje. */
                elseif ($density < 0.5) $add('warn', sprintf(__('Densidad de keyword baja: %.1f%%. Menciona la keyword alguna vez más, sin forzar.', 'rankstorm'), $density), 'seo', __('Repite la keyword una o dos veces más en el texto, de forma natural.', 'rankstorm'));
                /* translators: %.1f: densidad de la keyword en porcentaje. */
                else $add('bad', sprintf(__('Densidad de keyword alta: %.1f%%. Riesgo de sobreoptimización.', 'rankstorm'), $density), 'seo', __('Quita repeticiones de la keyword y usa sinónimos.', 'rankstorm'));
            }
        }
        // 2.3.0: keywords adicionales — presencia en título, introducción y subtítulos.
        for ($i = 2; $i <= 5; $i++){
            $xkw = trim((string) get_post_meta($post->ID, '_rankstorm_kw'.$i, true));
            if ($xkw === '') continue;
            $xkwl = mb_strtolower($xkw, 'UTF-8');
            $xin = function($haystack) use ($xkwl){ return mb_strpos(mb_strtolower((string) $haystack, 'UTF-8'), $xkwl) !== false; };
            $hits = 0;
            if ($xin($disp_title)) $hits++;
            if ($xin(implode(' ', array_slice($words, 0, 100)))) $hits++;
            if (!empty($hm[1])){ foreach ($hm[1] as $h){ if ($xin(wp_strip_all_tags($h))) { $hits++; break; } } }
            /* translators: %1$s: la keyword adicional. %2$d: número de sitios clave donde aparece (de 3). */
            $add($hits >= 2 ? 'good' : ($hits === 1 ? 'warn' : 'bad'), sprintf(__('Keyword adicional «%1$s»: presente en %2$d de 3 sitios clave (título, introducción, subtítulos).', 'rankstorm'), $xkw, $hits), 'seo', $hits >= 2 ? '' : sprintf(__('Usa «%s» en el título, la introducción o un subtítulo.', 'rankstorm'), $xkw));
        }
        $tl = mb_strlen($disp_title);
        /* translators: %d: número de caracteres del título. */
        $add(($tl >= 30 && $tl <= 60) ? 'good' : 'warn', sprintf(__('Longitud del título: %d caracteres (ideal 30–60).', 'rankstorm'), $tl), 'seo', ($tl >= 30 && $tl <= 60) ? '' : ($tl < 30 ? __('Alarga el título con la keyword o un detalle del tema.', 'rankstorm') : __('Acorta el título: lo que pase de 60 caracteres no se ve en Google.', 'rankstorm')));
        $dl = mb_strlen($desc);
        if ($desc === '') $add('bad', __('Falta la meta descripción.', 'rankstorm'), 'seo', __('Escribe la meta descripción: 120–160 caracteres que inviten al clic.', 'rankstorm'));
        /* translators: %d: número de caracteres de la descripción. */
        else $add(($dl >= 120 && $dl <= 160) ? 'good' : 'warn', sprintf(__('Longitud de la descripción: %d caracteres (ideal 120–160).', 'rankstorm'), $dl), 'seo', ($dl >= 120 && $dl <= 160) ? '' : ($dl < 120 ? __('Alarga la descripción hasta 120–160 caracteres.', 'rankstorm') : __('Acorta la descripción a 160 caracteres como máximo.', 'rankstorm')));

        // Enlaces
        preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/i', $content, $am);
        $internal = 0; $external = 0; $host = wp_parse_url(home_url(), PHP_URL_HOST);
        foreach ($am[1] as $href){ $h = wp_parse_url($href, PHP_URL_HOST); if (!$h || $h === $host) $internal++; else $external++; }
        /* translators: %d: número de enlaces salientes. */
        $add($external >= 1 ? 'good' : 'warn', $external >= 1 ? sprintf(__('Enlaces salientes: %d.', 'rankstorm'), $external) : __('Sin enlaces salientes: enlaza alguna fuente o recurso externo.', 'rankstorm'), 'seo', $external >= 1 ? '' : __('Enlaza la fuente o un recurso externo dentro del texto.', 'rankstorm'));
        /* translators: %d: número de enlaces internos. */
        $add($internal >= 1 ? 'good' : 'warn', $internal >= 1 ? sprintf(__('Enlaces internos: %d.', 'rankstorm'), $internal) : __('Sin enlaces internos: enlaza a otros contenidos de tu sitio.', 'rankstorm'), 'seo', $internal >= 1 ? '' : __('Enlaza a otro artículo relacionado de tu sitio.', 'rankstorm'));

        // Imágenes
        preg_match_all('/<img[^>]*>/i', $content, $im);
        $imgs = $im[0]; $with_alt = 0;
        foreach ($imgs as $tag){ if (preg_match('/alt=["\'][^"\']+["\']/i', $tag)) $with_alt++; }
        if (!$imgs) $add('warn', __('El contenido no tiene imágenes.', 'rankstorm'), 'seo', __('Añade al menos una imagen relacionada con el tema.', 'rankstorm'));
        /* translators: %1$d: número total de imágenes. %2$d: número de imágenes con texto alternativo. */
        else $add($with_alt === count($imgs) ? 'good' : 'warn', sprintf(__('Imágenes: %1$d, con texto alternativo: %2$d.', 'rankstorm'), count($imgs), $with_alt), 'seo', $with_alt === count($imgs) ? '' : __('Ponle texto alternativo (ALT) a cada imagen.', 'rankstorm'));
        $add($has_thumb ? 'good' : 'bad', $has_thumb ? __('Tiene imagen destacada.', 'rankstorm') : __('Falta la imagen destacada.', 'rankstorm'), 'seo', $has_thumb ? '' : __('Sube la imagen destacada: es la que se ve en Google y en redes.', 'rankstorm'));

        $min_words = $cornerstone ? 900 : 300;
        /* translators: %1$d: número de palabras del contenido. %2$d: mínimo de palabras recomendado. %3$s: nota adicional opcional. */
        $add($wc >= $min_words ? 'good' : 'warn', sprintf(__('Extensión: %1$d palabras (mínimo recomendado %2$d%3$s).', 'rankstorm'), $wc, $min_words, $cornerstone ? __(', contenido pilar', 'rankstorm') : ''), 'seo', $wc >= $min_words ? '' : __('Desarrolla el tema con un ejemplo o un paso más.', 'rankstorm'));

        // ---------- Legibilidad (español) ----------
        $sentences = self::sentences($plain);
        $sc = count($sentences);
        if ($sc >= 3 && $wc){
            $avg_sentence = $wc / $sc;
            /* translators: %.1f: promedio de palabras por frase. */
            $add($avg_sentence <= 20 ? 'good' : ($avg_sentence <= 25 ? 'warn' : 'bad'), sprintf(__('Frases de %.1f palabras en promedio (ideal ≤ 20).', 'rankstorm'), $avg_sentence), 'read', $avg_sentence <= 20 ? '' : __('Parte las frases largas en dos: una idea por frase.', 'rankstorm'));
            $syl = 0; foreach ($words as $w) $syl += self::syllables_es($w);
            $fh = 206.84 - (0.60 * ($syl / max(1,$wc)) * 100) - (1.02 * $avg_sentence);
            $fh_label = $fh >= 80 ? __('muy fácil', 'rankstorm') : ($fh >= 65 ? __('fácil', 'rankstorm') : ($fh >= 50 ? __('normal', 'rankstorm') : ($fh >= 35 ? __('algo difícil', 'rankstorm') : __('difícil', 'rankstorm'))));
            /* translators: %1$.0f: puntuación de legibilidad Fernández Huerta. %2$s: etiqueta del nivel de legibilidad. */
            $add($fh >= 50 ? 'good' : 'warn', sprintf(__('Legibilidad Fernández Huerta: %1$.0f (%2$s).', 'rankstorm'), $fh, $fh_label), 'read', $fh >= 50 ? '' : __('Usa palabras más cortas y frases más directas.', 'rankstorm'));
            // Párrafos
            $paras = preg_split('/\n\s*\n|<\/p>/i', $content, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $long_paras = 0; foreach ($paras as $p){ if (count(self::words($p)) > 150) $long_paras++; }
            /* translators: %d: número de párrafos que superan las 150 palabras. */
            $add($long_paras === 0 ? 'good' : 'warn', $long_paras === 0 ? __('Ningún párrafo supera las 150 palabras.', 'rankstorm') : sprintf(_n('%d párrafo supera las 150 palabras: divídelo.', '%d párrafos superan las 150 palabras: divídelos.', $long_paras, 'rankstorm'), $long_paras), 'read', $long_paras === 0 ? '' : __('Divide los párrafos largos con un subtítulo o un punto y aparte.', 'rankstorm'));
            // Voz pasiva perifrástica (ser/estar + participio) — heurística
            $passive = preg_match_all('/\b(es|son|fue|fueron|era|eran|está|están|estaba|estaban|será|serán|ha sido|han sido)\s+\w+(ado|ada|ados|adas|ido|ida|idos|idas)\b/iu', $plain);
            $passive_pct = $sc ? ($passive / $sc) * 100 : 0;
            /* translators: %.0f: porcentaje aproximado de frases en voz pasiva. */
            $add($passive_pct <= 10 ? 'good' : 'warn', sprintf(__('Voz pasiva aproximada: %.0f%% de las frases (ideal ≤ 10%%).', 'rankstorm'), $passive_pct), 'read', $passive_pct <= 10 ? '' : __('Cambia la voz pasiva por activa: «la empresa anunció» en vez de «fue anunciado».', 'rankstorm'));
            // Transiciones
            $trans = ['además','asimismo','por ejemplo','es decir','en primer lugar','en segundo lugar','por otro lado','sin embargo','no obstante','por lo tanto','en consecuencia','así que','de hecho','en resumen','finalmente','también','luego','después','antes','mientras','porque','aunque','si bien','en cambio','por eso','gracias a','debido a','en definitiva'];
            $with_trans = 0;
            foreach ($sentences as $s){ $sl = mb_strtolower($s, 'UTF-8'); foreach ($trans as $t){ if (mb_strpos($sl, $t) !== false){ $with_trans++; break; } } }
            $trans_pct = $sc ? ($with_trans / $sc) * 100 : 0;
            /* translators: %.0f: porcentaje de frases con palabras de transición. */
            $add($trans_pct >= 30 ? 'good' : 'warn', sprintf(__('Frases con palabras de transición: %.0f%% (ideal ≥ 30%%).', 'rankstorm'), $trans_pct), 'read', $trans_pct >= 30 ? '' : __('Une las ideas con conectores: además, por ejemplo, después, por eso.', 'rankstorm'));
        } else {
            // 2.6.0: sin al menos 3 frases no se puede medir la legibilidad;
            // la pestaña muestra el aviso en vez de quedar vacía.
            $add('na', __('Contenido demasiado corto para medir la legibilidad.', 'rankstorm'), 'read', __('Escribe al menos 3 frases para medir la legibilidad.', 'rankstorm'));
        }

        // Puntuación global — las comprobaciones «sin aplicar» (na) no cuentan.
        $pts = ['good'=>1, 'warn'=>0.5, 'bad'=>0, 'na'=>null];
        $score = 0; $counted = 0;
        foreach ($checks as $c){ if ($pts[$c['status']] === null) continue; $score += $pts[$c['status']]; $counted++; }
        $score = $counted ? (int) round(($score / $counted) * 100) : 0;
        $light = $score >= 80 ? 'good' : ($score >= 50 ? 'warn' : 'bad');
        return ['checks'=>$checks, 'score'=>$score, 'light'=>$light, 'words'=>$wc, 'reading_time'=> max(1, (int) ceil($wc / 200))];
    }
}

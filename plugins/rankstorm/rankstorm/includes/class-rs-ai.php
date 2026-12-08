<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — IA con la clave del cliente (BYOK), 2.3.0.
 * El cliente elige su proveedor: Google Gemini, OpenAI (ChatGPT) o Anthropic
 * (Claude), ordenados del más económico al más caro, o un endpoint propio
 * compatible con la API de chat de OpenAI. El consumo se mide en tokens y
 * tiene tope mensual: al llegar, no se llama más.
 */
class RankStorm_AI {

    public static function usage(){
        $u = get_option('rankstorm_ai_usage', []);
        $month = current_time('Y-m');
        if (!is_array($u) || ($u['month'] ?? '') !== $month){
            $u = ['month' => $month, 'prompt' => 0, 'completion' => 0, 'calls' => 0];
        }
        return $u;
    }
    public static function total($u){ return intval($u['prompt']) + intval($u['completion']); }

    public static function ready(){
        $o = rankstorm_options();
        return !empty($o['ai_enabled']) && !empty(self::chain($o));
    }

    /** Última generación: qué proveedor respondió y cuáles fallaron antes. */
    private static $last_run = null;
    public static function last_run(){ return self::$last_run; }

    /**
     * Clave efectiva de un proveedor (2.6.9): primero su clave propia
     * (ai_key_<proveedor>, nueva en 2.6.9); si está vacía y el proveedor
     * es el principal, se usa la clave histórica ai_api_key, así las
     * instalaciones actuales no pierden nada ni hay que migrar nada.
     */
    public static function key_for($provider, $o){
        $own = isset($o['ai_key_' . $provider]) ? trim((string) $o['ai_key_' . $provider]) : '';
        if ($own !== '') return $own;
        $primary = isset($o['ai_provider']) ? (string) $o['ai_provider'] : 'custom';
        if ($provider === $primary) return trim((string) ($o['ai_api_key'] ?? ''));
        return '';
    }

    /**
     * Cadena de proveedores a intentar, en orden (2.6.9): el principal
     * (ai_provider, con su endpoint y modelo de siempre) y hasta dos de
     * respaldo (ai_backup1 y ai_backup2), cada uno con su propia clave.
     * Solo entran los que tienen clave guardada.
     */
    public static function chain($o){
        $providers = self::providers();
        $primary = isset($o['ai_provider']) && isset($providers[$o['ai_provider']]) ? $o['ai_provider'] : 'custom';
        $order = [$primary];
        foreach (['ai_backup1', 'ai_backup2'] as $bk){
            $b = isset($o[$bk]) ? (string) $o[$bk] : '';
            if ($b !== '' && isset($providers[$b]) && !in_array($b, $order, true)) $order[] = $b;
        }
        $chain = [];
        foreach ($order as $p){
            $key = self::key_for($p, $o);
            if ($key === '') continue;
            if ($p === $primary){
                list(, $endpoint, $model) = self::resolve($o);
            } elseif ($p === 'custom'){
                $endpoint = !empty($o['ai_custom_endpoint']) ? untrailingslashit((string) $o['ai_custom_endpoint']) : 'https://api.openai.com/v1';
                $model = !empty($o['ai_custom_model']) ? trim((string) $o['ai_custom_model']) : 'gpt-4o-mini';
            } else {
                $endpoint = $providers[$p]['endpoint'];
                $model = $providers[$p]['model'];
            }
            $chain[] = ['provider' => $p, 'key' => $key, 'endpoint' => $endpoint, 'model' => $model, 'short' => $providers[$p]['short']];
        }
        return $chain;
    }


    /**
     * Proveedores integrados, del más económico al más caro.
     * 'openai' y 'gemini' hablan el formato de chat de OpenAI (Gemini por su
     * endpoint compatible); 'anthropic' usa su API de mensajes.
     */
    public static function providers(){
        return [
            'gemini'    => ['label' => __('Google Gemini (el más económico)', 'rankstorm'), 'short' => 'Gemini', 'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'model' => 'gemini-2.5-flash-lite', 'family' => 'gemini'],
            'openai'    => ['label' => __('OpenAI (ChatGPT)', 'rankstorm'), 'short' => 'ChatGPT', 'endpoint' => 'https://api.openai.com/v1', 'model' => 'gpt-4o-mini', 'family' => 'gpt'],
            'anthropic' => ['label' => __('Anthropic (Claude)', 'rankstorm'), 'short' => 'Claude', 'endpoint' => 'https://api.anthropic.com/v1', 'model' => 'claude-haiku-4-5', 'family' => 'claude'],
            'custom'    => ['label' => __('Personalizado (compatible con OpenAI)', 'rankstorm'), 'short' => __('Personalizado', 'rankstorm'), 'endpoint' => '', 'model' => '', 'family' => ''],
        ];
    }

    /** Resuelve proveedor, endpoint y modelo efectivos. */
    public static function resolve($o){
        $providers = self::providers();
        $provider = isset($o['ai_provider']) && isset($providers[$o['ai_provider']]) ? $o['ai_provider'] : 'custom';
        if ($provider === 'custom'){
            return [$provider,
                !empty($o['ai_endpoint']) ? untrailingslashit($o['ai_endpoint']) : 'https://api.openai.com/v1',
                !empty($o['ai_model']) ? $o['ai_model'] : 'gpt-4o-mini'];
        }
        $preset = $providers[$provider];
        $model = !empty($o['ai_model']) ? trim((string) $o['ai_model']) : '';
        if ($model === '' || strpos($model, $preset['family']) !== 0) $model = $preset['model'];
        return [$provider, $preset['endpoint'], $model];
    }

    /** Una sola llamada a un proveedor concreto de la cadena. */
    private static function call_once($attempt, $system, $user, $max_tokens){
        $provider = $attempt['provider'];
        $endpoint = $attempt['endpoint'];
        $model = $attempt['model'];
        $key = $attempt['key'];
        $u = self::usage();
        if ($provider === 'anthropic'){
            $r = wp_remote_post($endpoint . '/messages', [
                'timeout' => 45,
                'headers' => ['Content-Type' => 'application/json', 'x-api-key' => $key, 'anthropic-version' => '2023-06-01'],
                'body' => wp_json_encode([
                    'model' => $model, 'max_tokens' => $max_tokens, 'system' => $system,
                    'messages' => [['role' => 'user', 'content' => $user]],
                ]),
            ]);
        } else {
            $r = wp_remote_post($endpoint . '/chat/completions', [
                'timeout' => 45,
                'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $key],
                'body' => wp_json_encode([
                    'model' => $model, 'temperature' => 0.4, 'max_tokens' => $max_tokens,
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                ]),
            ]);
        }
        if (is_wp_error($r)) return $r;
        $code = wp_remote_retrieve_response_code($r);
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if ($code < 200 || $code >= 300 || !is_array($j)){
            /* translators: %d: HTTP status code returned by the AI API. */
            return new WP_Error('rankstorm_ai_http', sprintf(__('La API de IA devolvió HTTP %d.', 'rankstorm'), $code));
        }
        if (isset($j['usage']) && is_array($j['usage'])){
            $u['prompt'] += intval($j['usage']['prompt_tokens'] ?? ($j['usage']['input_tokens'] ?? 0));
            $u['completion'] += intval($j['usage']['completion_tokens'] ?? ($j['usage']['output_tokens'] ?? 0));
            $u['calls']++;
            update_option('rankstorm_ai_usage', $u, false);
        }
        if ($provider === 'anthropic'){
            return trim((string) ($j['content'][0]['text'] ?? ''));
        }
        return trim((string) ($j['choices'][0]['message']['content'] ?? ''));
    }

    /**
     * Genera con la cadena de proveedores (2.6.9): intenta el principal
     * y, si falla (error HTTP, timeout, respuesta vacía o contenido que
     * el validador opcional rechaza, p. ej. un JSON SEO inválido), pasa
     * solo al siguiente configurado. last_run() dice quién respondió y
     * quiénes fallaron antes, para el aviso del editor.
     */
    public static function chat($system, $user, $max_tokens = 400, $validator = null){
        $o = rankstorm_options();
        self::$last_run = null;
        if (empty($o['ai_enabled'])) return new WP_Error('rankstorm_ai_off', __('La IA está desactivada en RankStorm → Herramientas.', 'rankstorm'));
        $chain = self::chain($o);
        if (!$chain) return new WP_Error('rankstorm_ai_key', __('Falta la clave de IA del cliente.', 'rankstorm'));
        $cap = isset($o['ai_monthly_cap']) ? intval($o['ai_monthly_cap']) : 2000000;
        if ($cap > 0 && self::total(self::usage()) >= $cap) return new WP_Error('rankstorm_ai_cap', __('Se alcanzó el tope mensual de tokens de IA.', 'rankstorm'));
        $failed = [];
        $last_err = null;
        foreach ($chain as $attempt){
            $r = self::call_once($attempt, $system, $user, $max_tokens);
            if (is_wp_error($r)){ $failed[] = $attempt['short']; $last_err = $r; continue; }
            if ($r === ''){ $failed[] = $attempt['short']; $last_err = new WP_Error('rankstorm_ai_empty', __('La IA devolvió una respuesta vacía.', 'rankstorm')); continue; }
            if ($validator !== null && !$validator($r)){ $failed[] = $attempt['short']; $last_err = new WP_Error('rankstorm_ai_parse', __('La IA devolvió un formato no válido.', 'rankstorm')); continue; }
            self::$last_run = ['used' => $attempt['short'], 'failed' => $failed];
            return $r;
        }
        if (count($chain) > 1){
            /* translators: %s: comma-separated list of the AI providers that were tried and failed. */
            return new WP_Error('rankstorm_ai_all_failed', sprintf(__('Ningún proveedor de IA respondió: lo intentaron %s y fallaron todos. Revisa las claves en RankStorm → Herramientas.', 'rankstorm'), implode(', ', $failed)));
        }
        return $last_err ?: new WP_Error('rankstorm_ai_empty', __('La IA devolvió una respuesta vacía.', 'rankstorm'));
    }

    /** Datos de proveedor para la respuesta AJAX del editor. */
    private static function provider_fields(){
        $lr = self::$last_run;
        if (!$lr) return ['provider' => '', 'provider_failed' => ''];
        return [
            'provider' => $lr['used'],
            'provider_failed' => !empty($lr['failed']) ? $lr['failed'][0] : '',
        ];
    }

    public static function ajax(){
        check_ajax_referer('rankstorm_ai', 'nonce');
        // 2.5.0: la IA es un módulo de la licencia Pro.
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $task = isset($_POST['task']) ? sanitize_key($_POST['task']) : '';
        if (!$post_id || !current_user_can('edit_post', $post_id)) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        $post = get_post($post_id);
        if (!$post) wp_send_json_error(['msg' => __('Contenido no encontrado.', 'rankstorm')], 404);
        $title = get_the_title($post);
        $body = wp_trim_words(wp_strip_all_tags(strip_shortcodes((string) $post->post_content)), 700, '');
        $ctx = 'Título del artículo: ' . $title . "\n\nContenido:\n" . $body;
        $lang = 'Responde en español, con lenguaje natural, sin comillas ni explicaciones: solo el resultado.';
        $out = '';
        switch ($task){
            case 'title':
                $out = self::chat('Eres un experto en SEO editorial. ' . $lang, $ctx . "\n\nGenera UN título SEO de máximo 60 caracteres, con la palabra clave principal al inicio si encaja.", 120);
                break;
            case 'desc':
                $out = self::chat('Eres un experto en SEO editorial. ' . $lang, $ctx . "\n\nGenera UNA meta descripción de entre 140 y 160 caracteres que invite al clic e incluya la palabra clave principal.", 200);
                break;
            case 'keywords':
                $out = self::chat('Eres un experto en SEO editorial. ' . $lang, $ctx . "\n\nDevuelve 5 palabras clave separadas por comas, de la principal a las secundarias.", 120);
                break;
            case 'alt':
                $out = self::chat('Eres un experto en accesibilidad web. ' . $lang, $ctx . "\n\nGenera el texto alternativo (máximo 125 caracteres) para la imagen destacada de este artículo.", 120);
                if (!is_wp_error($out) && $out !== ''){
                    $thumb = get_post_thumbnail_id($post_id);
                    if ($thumb) update_post_meta($thumb, '_wp_attachment_image_alt', $out);
                }
                break;
            default:
                wp_send_json_error(['msg' => __('Tarea no válida.', 'rankstorm')], 400);
        }
        if (is_wp_error($out)) wp_send_json_error(['msg' => $out->get_error_message()], 400);
        if ($out === '') wp_send_json_error(['msg' => __('La IA devolvió una respuesta vacía.', 'rankstorm')], 400);
        $u = self::usage();
        wp_send_json_success(array_merge(['text' => $out, 'usage' => self::total($u)], self::provider_fields()));
    }

    /** Recorta a $max caracteres sin partir la última palabra. */
    private static function trim_chars($s, $max){
        if (mb_strlen($s) <= $max) return $s;
        $cut = trim(mb_substr($s, 0, $max));
        $sp = mb_strrpos($cut, ' ');
        if ($sp !== false && $sp > intval($max * 0.6)) $cut = trim(mb_substr($cut, 0, $sp));
        return rtrim($cut, " \t\n\r\0\x0B,;:");
    }

    /**
     * Parsea el JSON estricto de la generación SEO completa (2.6.6).
     * Devuelve ['title','description','keyword','tags'] saneado o null si
     * falta cualquiera de los tres campos SEO (las etiquetas son
     * opcionales: si vienen mal, se descartan y el resto se rellena igual).
     */
    private static function parse_seo_json($raw){
        $raw = trim((string) $raw);
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start === false || $end === false || $end <= $start) return null;
        $j = json_decode(substr($raw, $start, $end - $start + 1), true);
        if (!is_array($j)) return null;
        $title = isset($j['title']) ? sanitize_text_field((string) $j['title']) : '';
        $desc  = isset($j['description']) ? sanitize_textarea_field((string) $j['description']) : '';
        $kw    = isset($j['keyword']) ? sanitize_text_field((string) $j['keyword']) : '';
        if ($title === '' || $desc === '' || $kw === '') return null;
        $title = self::trim_chars($title, 60);
        $desc  = self::trim_chars($desc, 160);
        $tags = [];
        if (isset($j['tags']) && is_array($j['tags'])){
            $seen = [];
            foreach ($j['tags'] as $tg){
                $tg = trim(sanitize_text_field((string) $tg));
                if ($tg === '' || mb_strlen($tg) > 40) continue;
                $low = mb_strtolower($tg);
                if (isset($seen[$low])) continue;
                $seen[$low] = true;
                $tags[] = $tg;
                if (count($tags) >= 6) break;
            }
        }
        return ['title' => $title, 'description' => $desc, 'keyword' => $kw, 'tags' => $tags];
    }

    /**
     * 2.6.6 — Generación SEO completa en una sola llamada: título SEO,
     * meta descripción, frase clave y hasta 6 etiquetas, en JSON estricto.
     * Sirve al botón general de la caja del editor, a sus botones ✨ por
     * campo (el JS aplica solo el campo pedido) y al botón IA por fila del
     * Editor masivo. Acepta título y contenido por POST, así funciona
     * también en un post nuevo aún sin guardar (post_id = 0).
     */
    public static function ajax_seo(){
        check_ajax_referer('rankstorm_ai', 'nonce');
        // La IA es un módulo de la licencia Pro: sin clave válida se apaga
        // (el SEO manual nunca se bloquea).
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $post = null;
        if ($post_id){
            if (!current_user_can('edit_post', $post_id)) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
            $post = get_post($post_id);
            if (!$post) wp_send_json_error(['msg' => __('Contenido no encontrado.', 'rankstorm')], 404);
        } elseif (!current_user_can('edit_posts')){
            wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        }
        $o = rankstorm_options();
        if (empty($o['ai_enabled'])){
            wp_send_json_error(['code' => 'rankstorm_ai_off', 'msg' => __('La IA no está configurada: actívala y añade la clave de tu proveedor (Gemini, OpenAI o Claude) en RankStorm → Herramientas.', 'rankstorm')], 400);
        }
        if (!self::chain($o)){
            wp_send_json_error(['code' => 'rankstorm_ai_key', 'msg' => __('Falta la clave de IA: añádela en RankStorm → Herramientas para generar el título, la descripción, la frase clave y las etiquetas.', 'rankstorm')], 400);
        }
        $title = isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : '';
        $content = isset($_POST['content']) ? (string) wp_unslash($_POST['content']) : '';
        if ($title === '' && $post) $title = get_the_title($post);
        if ($content === '' && $post) $content = (string) $post->post_content;
        $body = wp_trim_words(wp_strip_all_tags(strip_shortcodes($content)), 700, '');
        if ($title === '' && $body === ''){
            wp_send_json_error(['code' => 'rankstorm_ai_empty', 'msg' => __('Escribe primero el título o algo de contenido del artículo y vuelve a intentarlo.', 'rankstorm')], 400);
        }
        $system = 'Eres un experto en SEO editorial. Respondes SOLO con un objeto JSON válido, sin explicaciones ni bloques de código.';
        $user = 'Título del artículo: ' . $title . "\n\nContenido:\n" . $body . "\n\n"
            . 'Genera el SEO de este artículo y responde SOLO con este JSON: {"title":"...","description":"...","keyword":"...","tags":["...","..."]}' . "\n"
            . '- title: título SEO de máximo 60 caracteres, con la palabra clave principal y el desenlace o la cifra principal del artículo.' . "\n"
            . '- description: meta descripción natural de 140 a 160 caracteres, que invite al clic e incluya la palabra clave.' . "\n"
            . '- keyword: UNA palabra clave principal de 2 a 4 palabras.' . "\n"
            . '- tags: hasta 6 etiquetas cortas y relevantes, de 1 a 3 palabras cada una, derivadas del contenido y de la palabra clave.' . "\n"
            . 'Todo en español, con lenguaje natural.';
        // 2.6.9: el validador hace que un JSON inválido cuente como fallo
        // del proveedor y la cadena pase al siguiente configurado.
        $out = self::chat($system, $user, 500, function($raw){ return self::parse_seo_json($raw) !== null; });
        if (is_wp_error($out)) wp_send_json_error(['code' => $out->get_error_code(), 'msg' => $out->get_error_message()], 400);
        if ($out === '') wp_send_json_error(['msg' => __('La IA devolvió una respuesta vacía.', 'rankstorm')], 400);
        $parsed = self::parse_seo_json($out);
        if (!$parsed){
            wp_send_json_error(['code' => 'rankstorm_ai_parse', 'msg' => __('La IA devolvió un formato no válido y no se tocó ningún campo. Inténtalo de nuevo.', 'rankstorm')], 400);
        }
        // Etiquetas: solo cuando el cliente lo pide (botón general) y hay
        // post guardado: se fusionan con las existentes sin duplicar y
        // sin pasar de 6 en total.
        $applied = null;
        if ($post_id && !empty($_POST['apply_tags']) && $parsed['tags']){
            $existing = wp_get_post_terms($post_id, 'post_tag', ['fields' => 'names']);
            if (!is_wp_error($existing)){
                $have = array_map('mb_strtolower', $existing);
                $add = [];
                foreach ($parsed['tags'] as $tg){
                    if (count($existing) + count($add) >= 6) break;
                    if (in_array(mb_strtolower($tg), $have, true)) continue;
                    $add[] = $tg;
                    $have[] = mb_strtolower($tg);
                }
                if ($add) wp_set_post_terms($post_id, $add, 'post_tag', true);
                $now = wp_get_post_terms($post_id, 'post_tag', ['fields' => 'names']);
                $applied = is_wp_error($now) ? null : array_values($now);
            }
        }
        $u = self::usage();
        wp_send_json_success(array_merge([
            'title' => $parsed['title'],
            'description' => $parsed['description'],
            'keyword' => $parsed['keyword'],
            // 2.6.7: slug recomendado derivado de la keyword, ya slugificado.
            'slug' => sanitize_title($parsed['keyword']),
            'tags' => $parsed['tags'],
            'applied_tags' => $applied,
            'usage' => self::total($u),
        ], self::provider_fields()));
    }

    // ---------- Imagen con IA (2.6.13, solo Pro) ----------

    /** Última generación de imagen: quién respondió, quién falló y quién se saltó. */
    private static $last_img_run = null;
    public static function last_img_run(){ return self::$last_img_run; }

    /** Proveedores que SÍ generan imágenes: Claude no crea imágenes. */
    public static function image_capable($provider){
        return in_array($provider, ['gemini', 'openai', 'custom'], true);
    }

    /** Datos de proveedor para la respuesta AJAX de imagen. */
    private static function image_fields(){
        $lr = self::$last_img_run;
        if (!$lr) return ['provider' => '', 'provider_failed' => '', 'provider_skipped' => '', 'model' => ''];
        return [
            'provider' => $lr['used'],
            'provider_failed' => !empty($lr['failed']) ? $lr['failed'][0] : '',
            'provider_skipped' => !empty($lr['skipped']) ? $lr['skipped'][0] : '',
            'model' => $lr['model'] ?? '',
        ];
    }

    /** Una llamada de imagen a un proveedor concreto de la cadena. */
    private static function image_once($attempt, $prompt){
        $provider = $attempt['provider'];
        $key = $attempt['key'];
        if ($provider === 'gemini'){
            // Gemini genera con su modelo de imagen por la API nativa
            // (el endpoint compatible con OpenAI no sirve imágenes).
            $r = wp_remote_post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent', [
                'timeout' => 90,
                'headers' => ['Content-Type' => 'application/json', 'x-goog-api-key' => $key],
                'body' => wp_json_encode([
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => '16:9']],
                ]),
            ]);
            if (is_wp_error($r)) return $r;
            $code = wp_remote_retrieve_response_code($r);
            $j = json_decode(wp_remote_retrieve_body($r), true);
            if ($code < 200 || $code >= 300 || !is_array($j)){
                /* translators: %d: HTTP status code returned by the AI API. */
                return new WP_Error('rankstorm_ai_http', sprintf(__('La API de IA devolvió HTTP %d.', 'rankstorm'), $code));
            }
            foreach ((array) ($j['candidates'][0]['content']['parts'] ?? []) as $part){
                if (is_array($part) && !empty($part['inlineData']['data'])){
                    return ['data' => (string) $part['inlineData']['data'], 'mime' => (string) ($part['inlineData']['mimeType'] ?? 'image/png'), 'model' => 'gemini-2.5-flash-image'];
                }
            }
            return new WP_Error('rankstorm_ai_img_empty', __('El proveedor no devolvió ninguna imagen.', 'rankstorm'));
        }
        // OpenAI y endpoints compatibles con su API: /images/generations
        // en horizontal (1536×1024, el 16:9 de la casa para destacadas lo
        // remata el recorte de la previa y del tema).
        $r = self::openai_image($attempt, 'gpt-image-1', $prompt, '1536x1024');
        if ($provider === 'openai' && is_wp_error($r) && $r->get_error_code() === 'rankstorm_ai_http'){
            $status = (int) ($r->get_error_data()['status'] ?? 0);
            if ($status === 400 || $status === 404){
                // 2.6.16: escalera de modelos de imagen. No todas las
                // cuentas de OpenAI reciben los mismos modelos: una
                // cuenta sin verificar o de nivel inicial NO tiene
                // gpt-image-1 ni dall-e-3 (la API responde que el modelo
                // «no existe», 400), pero SÍ tiene gpt-image-2 o
                // gpt-image-1-mini (verificado en vivo el 26 nov 2026
                // contra la lista /v1/models de la cuenta del dueño, con
                // imágenes reales generadas por ambos). Se baja por la
                // escalera SOLO ante ese 400/404 de modelo no disponible;
                // un 401, un 429 o un 5xx se devuelven tal cual, porque
                // son problema de clave, de cuota o del servidor y probar
                // más modelos solo lo enmascararía. Si todos los modelos
                // fallan, se devuelve el último error.
                $ladder = [
                    ['gpt-image-2', '1536x1024'],
                    ['gpt-image-1-mini', '1536x1024'],
                    ['dall-e-3', '1792x1024'],
                ];
                foreach ($ladder as $step){
                    $r = self::openai_image($attempt, $step[0], $prompt, $step[1]);
                    if (!is_wp_error($r)) break;
                    if ($r->get_error_code() !== 'rankstorm_ai_http') break;
                    $status = (int) ($r->get_error_data()['status'] ?? 0);
                    if ($status !== 400 && $status !== 404) break;
                }
            }
        }
        return $r;
    }

    /** Una llamada de imagen a la API de OpenAI (o compatible). */
    private static function openai_image($attempt, $model, $prompt, $size){
        $r = wp_remote_post(untrailingslashit($attempt['endpoint']) . '/images/generations', [
            'timeout' => 90,
            'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $attempt['key']],
            'body' => wp_json_encode(['model' => $model, 'prompt' => $prompt, 'size' => $size, 'n' => 1]),
        ]);
        if (is_wp_error($r)) return $r;
        $code = wp_remote_retrieve_response_code($r);
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if ($code < 200 || $code >= 300 || !is_array($j)){
            /* translators: %d: HTTP status code returned by the AI API. */
            return new WP_Error('rankstorm_ai_http', sprintf(__('La API de IA devolvió HTTP %d.', 'rankstorm'), $code), ['status' => $code]);
        }
        $b64 = (string) ($j['data'][0]['b64_json'] ?? '');
        if ($b64 === '' && !empty($j['data'][0]['url'])){
            // DALL·E devuelve una URL temporal en vez de base64 (el
            // parámetro response_format ya no existe en su API): se
            // descarga la imagen y se trabaja con sus bytes.
            $dl = wp_remote_get((string) $j['data'][0]['url'], ['timeout' => 60]);
            if (!is_wp_error($dl) && wp_remote_retrieve_response_code($dl) === 200){
                $b64 = base64_encode((string) wp_remote_retrieve_body($dl));
            }
        }
        if ($b64 === '') return new WP_Error('rankstorm_ai_img_empty', __('El proveedor no devolvió ninguna imagen.', 'rankstorm'));
        return ['data' => $b64, 'mime' => 'image/png', 'model' => $model];
    }

    /**
     * Genera una imagen con la cadena de proveedores configurada
     * (2.6.13): recorre la misma cadena del texto, SALTA los que no
     * generan imágenes (Claude) y, si uno falla, pasa al siguiente que
     * sí genere. Devuelve ['data' => base64, 'mime' => ...] o WP_Error.
     */
    public static function generate_image($prompt){
        $o = rankstorm_options();
        self::$last_img_run = null;
        if (empty($o['ai_enabled'])) return new WP_Error('rankstorm_ai_off', __('La IA está desactivada en RankStorm → Herramientas.', 'rankstorm'));
        $chain = self::chain($o);
        if (!$chain) return new WP_Error('rankstorm_ai_key', __('Falta la clave de IA del cliente.', 'rankstorm'));
        $capable = [];
        $skipped = [];
        foreach ($chain as $attempt){
            if (self::image_capable($attempt['provider'])) $capable[] = $attempt;
            else $skipped[] = $attempt['short'];
        }
        if (!$capable){
            return new WP_Error('rankstorm_ai_img_none', __('Ningún proveedor configurado genera imágenes: Claude no crea imágenes. Configura Gemini u OpenAI como proveedor principal o de respaldo en RankStorm → Herramientas.', 'rankstorm'));
        }
        $failed = [];
        $last_err = null;
        foreach ($capable as $attempt){
            $r = self::image_once($attempt, $prompt);
            if (is_wp_error($r)){ $failed[] = $attempt['short']; $last_err = $r; continue; }
            self::$last_img_run = ['used' => $attempt['short'], 'failed' => $failed, 'skipped' => $skipped, 'model' => $r['model'] ?? ''];
            $u = self::usage();
            $u['calls']++;
            update_option('rankstorm_ai_usage', $u, false);
            return $r;
        }
        if (count($capable) > 1){
            /* translators: %s: comma-separated list of the image providers that were tried and failed. */
            return new WP_Error('rankstorm_ai_all_failed', sprintf(__('Ningún proveedor de imágenes respondió: lo intentaron %s y fallaron todos. Revisa las claves en RankStorm → Herramientas.', 'rankstorm'), implode(', ', $failed)));
        }
        return $last_err ?: new WP_Error('rankstorm_ai_img_empty', __('El proveedor no devolvió ninguna imagen.', 'rankstorm'));
    }

    /**
     * AJAX: genera la imagen y la deja en un transitorio del usuario
     * (15 min). NO toca el post: solo el clic en «Usar como destacada»
     * la sube a Medios y la fija.
     */
    public static function ajax_image(){
        check_ajax_referer('rankstorm_ai', 'nonce');
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        $post = get_post($post_id);
        if (!$post) wp_send_json_error(['msg' => __('Contenido no encontrado.', 'rankstorm')], 404);
        $prompt = isset($_POST['prompt']) ? sanitize_textarea_field(wp_unslash($_POST['prompt'])) : '';
        if ($prompt === ''){
            $kw = trim((string) get_post_meta($post_id, '_rankstorm_focus_kw', true));
            /* translators: %1$s: post title. %2$s: focus keyword, or the post title when no keyword is set. */
            $prompt = sprintf(__('Imagen editorial horizontal (16:9) para un artículo titulado «%1$s», sobre %2$s. Fotografía realista, bien iluminada, sin texto ni marcas de agua.', 'rankstorm'), get_the_title($post), $kw !== '' ? $kw : get_the_title($post));
        }
        $img = self::generate_image($prompt);
        if (is_wp_error($img)) wp_send_json_error(['code' => $img->get_error_code(), 'msg' => $img->get_error_message()], 400);
        $token = wp_generate_password(24, false);
        set_transient('rankstorm_img_' . get_current_user_id() . '_' . $token, ['data' => $img['data'], 'mime' => $img['mime']], 15 * MINUTE_IN_SECONDS);
        wp_send_json_success(array_merge([
            'token' => $token,
            'src' => 'data:' . $img['mime'] . ';base64,' . $img['data'],
        ], self::image_fields()));
    }

    /**
     * AJAX: «Usar como imagen destacada». Sube la imagen generada a la
     * biblioteca de medios (con título breve con la palabra clave y su
     * texto alternativo), la fija como destacada y devuelve su URL para
     * que la caja actualice la previa viva.
     */
    public static function ajax_image_use(){
        check_ajax_referer('rankstorm_ai', 'nonce');
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) wp_send_json_error(['msg' => __('Sin permiso.', 'rankstorm')], 403);
        $post = get_post($post_id);
        if (!$post) wp_send_json_error(['msg' => __('Contenido no encontrado.', 'rankstorm')], 404);
        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        $tkey = 'rankstorm_img_' . get_current_user_id() . '_' . $token;
        $stored = $token !== '' ? get_transient($tkey) : false;
        if (!is_array($stored) || empty($stored['data'])){
            wp_send_json_error(['msg' => __('La imagen generada ya no está disponible (caducó o se descartó). Genera otra.', 'rankstorm')], 400);
        }
        $bytes = base64_decode((string) $stored['data'], true);
        if ($bytes === false || strlen($bytes) < 100){
            wp_send_json_error(['msg' => __('La imagen generada llegó dañada. Genera otra.', 'rankstorm')], 400);
        }
        $mime = (string) ($stored['mime'] ?? 'image/png');
        $exts = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $ext = $exts[$mime] ?? 'png';
        // WebP si el pipeline de la casa lo permite sin librerías nuevas:
        // GD viene con PHP y es lo que usa el propio WordPress.
        if ($mime !== 'image/webp' && function_exists('imagewebp') && function_exists('imagecreatefromstring')){
            $im = @imagecreatefromstring($bytes);
            if ($im !== false){
                ob_start();
                $ok = imagewebp($im, null, 82);
                $webp = ob_get_clean();
                imagedestroy($im);
                if ($ok && is_string($webp) && strlen($webp) > 100){ $bytes = $webp; $mime = 'image/webp'; $ext = 'webp'; }
            }
        }
        $kw = isset($_POST['kw']) ? sanitize_text_field(wp_unslash($_POST['kw'])) : '';
        if ($kw === '') $kw = trim((string) get_post_meta($post_id, '_rankstorm_focus_kw', true));
        $img_title = $kw !== '' ? ucfirst($kw) : trim(wp_strip_all_tags(get_the_title($post)));
        $img_title = self::trim_chars($img_title, 60);
        if ($img_title === '') $img_title = __('Imagen del artículo', 'rankstorm');
        $name = sanitize_file_name('ia-' . sanitize_title($kw !== '' ? $kw : get_the_title($post)) . '-' . substr(md5($token), 0, 6) . '.' . $ext);
        $up = wp_upload_bits($name, null, $bytes);
        if (!empty($up['error'])) wp_send_json_error(['msg' => (string) $up['error']], 400);
        $attach_id = wp_insert_attachment([
            'post_mime_type' => $mime,
            'post_title' => $img_title,
            'post_content' => '',
            'post_status' => 'inherit',
        ], $up['file'], $post_id);
        if (!$attach_id || is_wp_error($attach_id)) wp_send_json_error(['msg' => __('No se pudo crear el adjunto en la biblioteca de medios.', 'rankstorm')], 400);
        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata($attach_id, wp_generate_attachment_metadata($attach_id, $up['file']));
        update_post_meta($attach_id, '_wp_attachment_image_alt', $img_title);
        set_post_thumbnail($post_id, $attach_id);
        delete_transient($tkey);
        wp_send_json_success([
            'attachment_id' => $attach_id,
            'url' => wp_get_attachment_image_url($attach_id, 'large') ?: $up['url'],
            'full' => $up['url'],
        ]);
    }
}
add_action('wp_ajax_rankstorm_ai_generate', ['RankStorm_AI', 'ajax']);
add_action('wp_ajax_rankstorm_ai_seo', ['RankStorm_AI', 'ajax_seo']);
add_action('wp_ajax_rankstorm_ai_image', ['RankStorm_AI', 'ajax_image']);
add_action('wp_ajax_rankstorm_ai_image_use', ['RankStorm_AI', 'ajax_image_use']);

<?php
if (!defined('ABSPATH')) exit;

class RankStorm_Meta {
    private $opts;
    public function __construct(){
        add_action('wp_head', [$this,'output_meta'], 20);
        // 2.4.0 (Discover): foto grande en los resultados — max-image-preview:large
        // en la etiqueta robots del núcleo cuando el contenido es indexable.
        add_filter('wp_robots', function($robots){
            if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return $robots;
            // El núcleo la añade con la clave 'max-image-preview' => 'large': se
            // respeta ese formato y solo se pone si falta en cualquier forma.
            if (empty($robots['noindex']) && !isset($robots['max-image-preview']) && !isset($robots['max-image-preview:large']) && !in_array('max-image-preview:large', $robots, true)) $robots['max-image-preview'] = 'large';
            return $robots;
        });
        add_filter('pre_get_document_title', [$this,'document_title'], 15);
        add_filter('wp_get_attachment_image_attributes', [$this,'auto_alt'], 10, 3);
        $this->opts = rankstorm_options();
        // Canonical: cuando RankStorm gobierna, el canonical es SOLO el suyo
        // (2.4.1: antes el núcleo imprimía el suyo además del personalizado o
        // quedaban dos en sitios con otros emisores; como hace Yoast, se retira
        // el del núcleo y RankStorm imprime el suyo en cada vista singular).
        add_action('wp', function(){
            // Compatibilidad (2.2.0): con Yoast/Rank Math activo no se toca el canonical.
            if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return;
            remove_action('wp_head', 'rel_canonical');
        });
        // 2.4.1: la salida Open Graph de Jetpack se apaga siempre que RankStorm
        // gobierna (no solo con el arreglo de la auditoría): es la causa del
        // juego rico duplicado de OG/Twitter en los sitios con Jetpack 16.x.
        add_filter('jetpack_enable_open_graph', function($enabled){
            if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return $enabled;
            return false;
        }, 99);
        if (!empty($this->opts['disable_author_archives'])){
            add_action('template_redirect', function(){
                // Compatibilidad (2.2.0): los archivos de autor los gobierna el otro plugin SEO.
                if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return;
                if (is_author()){ wp_redirect(home_url('/'), 301); exit; }
            }, 1);
        }
    }
    public function auto_alt($attr, $attachment, $size){
        // 1.19.0: antes se aplicaba SIEMPRE ignorando el ajuste; ahora respeta «enable_auto_alt».
        if (empty($this->opts['enable_auto_alt'])) return $attr;
        if (!empty($attr['alt'])) return $attr;
        if (is_singular()){ $attr['alt'] = get_the_title(); }
        return $attr;
    }
    private function current_image_url(){
        // 1.19.0: en singular manda la imagen destacada, luego la primera del contenido.
        // Antes og:image era siempre el icono del sitio (256px): imagen equivocada y pequeña.
        if (is_singular()){
            $pid = get_queried_object_id();
            if ($pid && has_post_thumbnail($pid)){
                $src = wp_get_attachment_image_src(get_post_thumbnail_id($pid), 'large');
                if ($src && !empty($src[0])) return $src[0];
            }
            if ($pid){
                $content = get_post_field('post_content', $pid);
                if ($content && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $m)) return $m[1];
            }
        }
        if ((is_front_page()||is_home()) && !empty($this->opts['home_image_url'])) return $this->opts['home_image_url'];
        // 2.3.0: imagen social por defecto global — lo que no tiene imagen propia
        // ni destacada la recibe automática, antes de caer en el icono del sitio.
        if (!empty($this->opts['default_social_image'])) return $this->opts['default_social_image'];
        return get_site_icon_url(256);
    }
    private function seo_title(){
        if (is_singular()){
            $post = get_queried_object();
            if ($post){
                $t = get_post_meta($post->ID, '_rankstorm_title', true);
                if ($t) return $this->vars($t, ['%%title%%' => get_the_title($post)]);
                // 2.0.0: plantilla por tipo de contenido si no hay título propio
                $tpl = $post->post_type === 'page' ? ($this->opts['tpl_title_page'] ?? '') : ($this->opts['tpl_title_post'] ?? '');
                if ($tpl) return $this->vars($tpl, ['%%title%%' => get_the_title($post)]);
                return get_the_title($post);
            }
        } elseif (is_category() || is_tag()){
            $term = get_queried_object();
            if ($term){
                $t = get_term_meta($term->term_id, '_rankstorm_title', true);
                if ($t) return $this->vars($t, ['%%term%%' => $term->name]);
                $tpl = is_category() ? ($this->opts['tpl_title_cat'] ?? '') : ($this->opts['tpl_title_tag'] ?? '');
                if ($tpl) return $this->vars($tpl, ['%%term%%' => $term->name]);
                return single_term_title('', false);
            }
        } elseif (is_author()){
            $a = get_queried_object();
            if ($a && !empty($this->opts['tpl_title_author'])) return $this->vars($this->opts['tpl_title_author'], ['%%name%%' => $a->display_name]);
        } elseif (is_search()){
            if (!empty($this->opts['tpl_title_search'])) return $this->vars($this->opts['tpl_title_search'], ['%%search%%' => get_search_query()]);
        } elseif (is_front_page() || is_home()){
            if (!empty($this->opts['home_title'])) return $this->vars($this->opts['home_title']);
            return get_bloginfo('name').' – '.get_bloginfo('description');
        }
        return '';
    }
    public function document_title($title){
        // Compatibilidad (2.2.0): con Yoast/Rank Math activo, el <title> es suyo.
        if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return $title;
        // 1.19.0: el Título SEO ahora SÍ cambia el <title> del documento (antes solo salía en og:title).
        $t = $this->seo_title();
        return $t !== '' ? $t : $title;
    }
    private function desc_from_content($post){
        // 2.3.0: descripción generada del primer tramo útil del contenido.
        $raw = isset($post->post_content) ? $post->post_content : '';
        if (!$raw) return '';
        $text = wp_strip_all_tags(strip_shortcodes($raw));
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if ($text === '') return '';
        $text = wp_trim_words($text, 26, '');
        if (mb_strlen($text) > 160) $text = rtrim(mb_strimwidth($text, 0, 157, '', 'UTF-8'));
        return $text;
    }
    private function vars($s, $extra = []){
        $sep = !empty($this->opts['sep_char']) ? $this->opts['sep_char'] : '–';
        $map = ['%%sitename%%'=> get_bloginfo('name'), '%%tagline%%'=> get_bloginfo('description'), '%%sep%%'=> $sep, '%%sitedesc%%'=> get_bloginfo('description')];
        return strtr($s, array_merge($map, $extra));
    }
    public function output_meta(){
        // Compatibilidad (2.2.0): con Yoast/Rank Math activo, RankStorm no imprime
        // metas, Open Graph, Twitter Cards ni schema: nada de salida duplicada.
        if (class_exists('RankStorm_Compat') && RankStorm_Compat::suppressed()) return;
        $title = ''; $desc  = ''; $image = $this->current_image_url();
        $url   = (is_singular()||is_page()) ? get_permalink() : home_url(add_query_arg([]));
        $site_name = get_bloginfo('name');

        if (is_singular()){
            $post = get_queried_object();
            $pdesc  = get_post_meta($post->ID, '_rankstorm_desc', true);
            $title = $this->seo_title();
            if ($pdesc) $desc = $pdesc;
            elseif (!empty($this->opts['tpl_desc_post'])) $desc = $this->vars($this->opts['tpl_desc_post'], ['%%excerpt%%' => wp_strip_all_tags(get_the_excerpt($post)), '%%title%%' => get_the_title($post)]);
            else $desc = wp_strip_all_tags(get_the_excerpt($post));
            // 2.3.0: sin descripción guardada ni extracto, se genera del contenido
            // en vez de dejar el artículo sin meta descripción.
            if (!$desc) $desc = $this->desc_from_content($post);
        } elseif (is_category() || is_tag()){
            $term = get_queried_object();
            $ttitle = get_term_meta($term->term_id, '_rankstorm_title', true);
            $tdesc  = get_term_meta($term->term_id, '_rankstorm_desc', true);
            $title = $ttitle ? $this->vars($ttitle, ['%%term%%' => $term->name]) : $this->seo_title();
            if ($tdesc) $desc = $tdesc;
            elseif (!empty($this->opts['tpl_desc_term'])) $desc = $this->vars($this->opts['tpl_desc_term'], ['%%term%%' => $term->name, '%%termdesc%%' => wp_strip_all_tags(term_description())]);
            else $desc = wp_strip_all_tags(term_description());
        } else {
            $title = !empty($this->opts['home_title']) ? $this->vars($this->opts['home_title']) : get_bloginfo('name').' – '.get_bloginfo('description');
            $desc  = !empty($this->opts['home_desc']) ? wp_strip_all_tags($this->opts['home_desc']) : get_bloginfo('description');
        }

        // Robots: interruptores globales + (1.19.0) robots por artículo (_rankstorm_robots)
        $robots = [];
        if (!empty($this->opts['noindex_archives']) && (is_category()||is_tag()||is_author()||is_date())) $robots[]='noindex';
        if (!empty($this->opts['noindex_paged']) && is_paged()) $robots[]='noindex';
        if (!empty($this->opts['noindex_search']) && is_search()) $robots[]='noindex';
        // 2.3.0 (WooCommerce): carrito y pago fuera del índice.
        if (function_exists('is_cart') && (is_cart() || is_checkout())) $robots[]='noindex';
        if (is_singular()){
            $pr = get_post_meta(get_queried_object_id(), '_rankstorm_robots', true);
            if ($pr){ foreach (preg_split('/[,\s]+/', $pr) as $tok){ $tok = trim($tok); if (in_array($tok, ['noindex','nofollow','noarchive','nosnippet'], true)) $robots[] = $tok; } }
        }
        // 2.4.0 (Discover): si la página es indexable, la foto puede salir grande.
        if (!empty($robots) && !in_array('noindex', $robots, true)) $robots[] = 'max-image-preview:large';
        if (!empty($robots)) echo '<meta name="robots" content="'. esc_attr(implode(',', array_unique($robots))) .'" />' . "\n";

        // Canonical (1.19.0; 2.4.1: también el canónico propio en singulares
        // sin personalizar, porque el del núcleo ya no se imprime).
        if (is_singular()){
            $canon = get_post_meta(get_queried_object_id(), '_rankstorm_canonical', true);
            if (!$canon && function_exists('wp_get_canonical_url')) $canon = wp_get_canonical_url();
            if (!$canon) $canon = get_permalink();
            if ($canon) echo '<link rel="canonical" href="'. esc_url($canon) .'" />' . "\n";
        } elseif (is_front_page() || is_home()){
            // 2.3.0: la portada (página de últimas entradas) también emite su canonical.
            echo '<link rel="canonical" href="'. esc_url(home_url('/')) .'" />' . "\n";
        }

        // Home keywords
        if ((is_front_page()||is_home())){
            $kws = [];
            for($i=1;$i<=5;$i++){ $k='home_kw'.$i; if(!empty($this->opts[$k])) $kws[] = sanitize_text_field($this->opts[$k]); }
            if ($kws){ echo '<meta name="keywords" content="'. esc_attr(implode(', ', $kws)) .'" />' . "\n"; }
        }

        if ($desc) echo '<meta name="description" content="'. esc_attr($desc) .'" />' . "\n";

        // Verification
        if (!empty($this->opts['google_verification'])) echo '<meta name="google-site-verification" content="'. esc_attr($this->opts['google_verification']) .'" />'."\n";
        if (!empty($this->opts['bing_verification'])) echo '<meta name="msvalidate.01" content="'. esc_attr($this->opts['bing_verification']) .'" />'."\n";
        if (!empty($this->opts['yandex_verification'])) echo '<meta name="yandex-verification" content="'. esc_attr($this->opts['yandex_verification']) .'" />'."\n";
        if (!empty($this->opts['pinterest_verification'])) echo '<meta name="p:domain_verify" content="'. esc_attr($this->opts['pinterest_verification']) .'" />'."\n";

        // Social meta — 2.0.0: overrides sociales por artículo (_rankstorm_og_*)
        $og_title = $title; $og_desc = $desc; $og_image = $image;
        if (is_singular()){
            $pid = get_queried_object_id();
            $ot = get_post_meta($pid, '_rankstorm_og_title', true); if ($ot) $og_title = $ot;
            $od = get_post_meta($pid, '_rankstorm_og_desc', true);  if ($od) $og_desc = $od;
            $oi = get_post_meta($pid, '_rankstorm_og_image', true); if ($oi) $og_image = $oi;
        }
        $social_on = isset($this->opts['social_meta_enabled']) ? intval($this->opts['social_meta_enabled']) : 1;
        if ($social_on){
            echo '<meta property="og:type" content="'. (is_singular()?'article':'website') .'" />'."\n";
            echo '<meta property="og:title" content="'. esc_attr($og_title) .'" />'."\n";
            echo '<meta property="og:description" content="'. esc_attr($og_desc) .'" />'."\n";
            echo '<meta property="og:url" content="'. esc_url($url) .'" />'."\n";
            // Sin imagen disponible, no se imprime og:image vacío (las redes lo tratan como error).
            if ($og_image) echo '<meta property="og:image" content="'. esc_url($og_image) .'" />'."\n";
            echo '<meta property="og:site_name" content="'. esc_attr($site_name) .'" />'."\n";
            if (!empty($this->opts['social_facebook'])) echo '<meta property="article:publisher" content="'. esc_url($this->opts['social_facebook']) .'" />'."\n";
            // Twitter Card completa: título, descripción e imagen (con overrides sociales).
            echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
            echo '<meta name="twitter:title" content="'. esc_attr($og_title) .'" />'."\n";
            if ($og_desc) echo '<meta name="twitter:description" content="'. esc_attr($og_desc) .'" />'."\n";
            if ($og_image) echo '<meta name="twitter:image" content="'. esc_url($og_image) .'" />'."\n";
            $tw = !empty($this->opts['social_x']) ? $this->opts['social_x'] : '';
            if ($tw){
                if (strpos($tw,'http')===0){ $tw = preg_replace('~^https?://(www\.)?(twitter|x)\.com/~','@',$tw); }
                if ($tw[0] !== '@') $tw = '@'.$tw;
                echo '<meta name="twitter:site" content="'. esc_attr($tw) .'" />'."\n";
            }
            // og:see_also
            $sameas = [];
            if (!empty($this->opts['org_sameas'])){
                foreach (preg_split('/\r?\n/', $this->opts['org_sameas']) as $ln){ $ln=trim($ln); if ($ln) $sameas[] = esc_url($ln); }
            }
            // Fallback to social profiles if sameAs empty
            if (!$sameas){
                foreach(['social_facebook','social_instagram','social_linkedin','social_youtube','social_pinterest','social_tiktok'] as $sk){
                    if(!empty($this->opts[$sk])) $sameas[] = esc_url($this->opts[$sk]);
                }
            }
            foreach ($sameas as $s){ echo '<meta property="og:see_also" content="'. esc_url($s) .'" />'."\n"; }
        }

        // Schema en grafo (2.0.0)
        $this->schema_graph($title, $desc, $og_image, $url);
    }

    /**
     * Grafo Schema.org en un solo bloque: WebSite + Organization + (en singular)
     * WebPage, Article/BlogPosting y BreadcrumbList, enlazados por @id.
     */
    private function schema_graph($title, $desc, $image, $url){
        $home = home_url('/');
        $site_id = $home . '#website';
        $org_id  = $home . '#organization';
        $name_es = isset($this->opts['org_name_es']) ? trim(wp_strip_all_tags($this->opts['org_name_es'])) : '';
        $name_en = isset($this->opts['org_name_en']) ? trim(wp_strip_all_tags($this->opts['org_name_en'])) : '';
        $legal   = isset($this->opts['org_legal_name']) ? trim(wp_strip_all_tags($this->opts['org_legal_name'])) : '';
        $org_url = !empty($this->opts['org_url']) ? esc_url($this->opts['org_url']) : $home;
        $logo    = !empty($this->opts['org_logo_url']) ? esc_url($this->opts['org_logo_url']) : get_site_icon_url(512);
        $phone   = isset($this->opts['org_phone']) ? trim(wp_strip_all_tags($this->opts['org_phone'])) : '';
        $email   = isset($this->opts['org_email']) ? trim(wp_strip_all_tags($this->opts['org_email'])) : '';
        $org_type = !empty($this->opts['org_type']) ? $this->opts['org_type'] : 'Organization';
        $sameas = [];
        if (!empty($this->opts['org_sameas'])){
            foreach (preg_split('/\r?\n/', $this->opts['org_sameas']) as $ln){ $ln = trim($ln); if ($ln) $sameas[] = esc_url($ln); }
        }
        if (!$sameas){
            foreach(['social_facebook','social_instagram','social_linkedin','social_youtube','social_pinterest','social_tiktok'] as $sk){
                if (!empty($this->opts[$sk])) $sameas[] = esc_url($this->opts[$sk]);
            }
        }
        $graph = [];
        $graph[] = ['@type'=>'WebSite','@id'=>$site_id,'url'=>$home,'name'=>get_bloginfo('name'),'publisher'=>['@id'=>$org_id],
            'potentialAction'=>['@type'=>'SearchAction','target'=>['@type'=>'EntryPoint','urlTemplate'=>$home.'?s={search_term_string}'],'query-input'=>'required name=search_term_string']];
        $org = ['@type'=>$org_type,'@id'=>$org_id,'url'=>$org_url,'name'=> $name_es !== '' ? $name_es : get_bloginfo('name')];
        if ($name_en !== '') $org['alternateName'] = $name_en;
        if ($legal !== '') $org['legalName'] = $legal;
        if ($logo) $org['logo'] = $logo;
        if ($email) $org['email'] = $email;
        if ($phone || $email){ $cp = ['@type'=>'ContactPoint','contactType'=>'customer support']; if ($phone) $cp['telephone'] = $phone; if ($email) $cp['email'] = $email; $org['contactPoint'] = [$cp]; }
        if ($sameas) $org['sameAs'] = $sameas;
        // 2.7.0 SEO local: los datos del negocio se fusionan en ESTE nodo
        // (mismo @id, sin duplicar la entidad) y las sedes extra (Pro) se
        // añaden como nodos hijos en la portada.
        if (class_exists('RankStorm_Local')){
            $org = RankStorm_Local::merge_into_org($org, $this->opts);
        }
        $graph[] = $org;

        if (is_singular()){
            $post = get_queried_object();
            if ($post){
                $page_id = $url . '#webpage';
                $wp_node = ['@type'=>'WebPage','@id'=>$page_id,'url'=>$url,'name'=>$title,'isPartOf'=>['@id'=>$site_id]];
                if ($desc) $wp_node['description'] = $desc;
                if ($image) $wp_node['primaryImageOfPage'] = $image;
                $graph[] = $wp_node;
                $author_id = get_author_posts_url($post->post_author) . '#person';
                $graph[] = ['@type'=>'Person','@id'=>$author_id,'name'=>get_the_author_meta('display_name', $post->post_author),'url'=>get_author_posts_url($post->post_author)];
                $art = ['@type'=> $post->post_type === 'page' ? 'Article' : 'BlogPosting',
                    '@id'=> $url . '#article','isPartOf'=>['@id'=>$page_id],'mainEntityOfPage'=>['@id'=>$page_id],
                    'headline'=>$title,'datePublished'=>get_post_time('c', true, $post),'dateModified'=>get_post_modified_time('c', true, $post),
                    'author'=>['@id'=>$author_id],'publisher'=>['@id'=>$org_id]];
                if ($desc) $art['description'] = $desc;
                if ($image) $art['image'] = $image;
                $graph[] = $art;

                // 2.3.0 (WooCommerce): nodo Product con precio y disponibilidad.
                if ($post->post_type === 'product'){
                    $price = get_post_meta($post->ID, '_price', true);
                    $prod = ['@type'=>'Product', '@id'=>$url . '#product', 'name'=>$title, 'url'=>$url];
                    if ($desc) $prod['description'] = $desc;
                    if ($image) $prod['image'] = $image;
                    $sku = get_post_meta($post->ID, '_sku', true); if ($sku) $prod['sku'] = $sku;
                    if ($price !== '' && $price !== null){
                        $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
                        $stock = get_post_meta($post->ID, '_stock_status', true);
                        $avail = $stock === 'outofstock' ? 'https://schema.org/OutOfStock' : ($stock === 'onbackorder' ? 'https://schema.org/BackOrder' : 'https://schema.org/InStock');
                        $prod['offers'] = ['@type'=>'Offer', 'url'=>$url, 'priceCurrency'=>$currency, 'price'=>(string) $price, 'availability'=>$avail];
                    }
                    $graph[] = $prod;
                }

                // 2.3.0: FAQPage desde el campo de preguntas del metabox (Pregunta | Respuesta).
                $faq_raw = trim((string) get_post_meta($post->ID, '_rankstorm_faq', true));
                if ($faq_raw !== ''){
                    $qa = [];
                    foreach (preg_split('/\r?\n/', $faq_raw) as $ln){
                        $parts = array_map('trim', explode('|', $ln, 2));
                        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== ''){
                            $qa[] = ['@type'=>'Question', 'name'=>$parts[0], 'acceptedAnswer'=>['@type'=>'Answer', 'text'=>$parts[1]]];
                        }
                    }
                    if ($qa) $graph[] = ['@type'=>'FAQPage', '@id'=>$url . '#faq', 'mainEntity'=>$qa];
                }

                // 2.3.0: VideoObject automático si el contenido lleva un video.
                $content_raw = (string) $post->post_content;
                $embed_url = ''; $content_url = '';
                if (preg_match('~youtube\.com/embed/([A-Za-z0-9_-]{6,})~', $content_raw, $vm)) { $embed_url = 'https://www.youtube.com/embed/' . $vm[1]; $content_url = 'https://www.youtube.com/watch?v=' . $vm[1]; }
                elseif (preg_match('~youtu\.be/([A-Za-z0-9_-]{6,})~', $content_raw, $vm)) { $embed_url = 'https://www.youtube.com/embed/' . $vm[1]; $content_url = 'https://www.youtube.com/watch?v=' . $vm[1]; }
                elseif (preg_match('~player\.vimeo\.com/video/(\d+)~', $content_raw, $vm)) { $embed_url = 'https://player.vimeo.com/video/' . $vm[1]; $content_url = 'https://vimeo.com/' . $vm[1]; }
                elseif (preg_match('/<video[^>]+src=["\']([^"\']+)["\']/i', $content_raw, $vm)) { $content_url = $vm[1]; }
                if ($embed_url || $content_url){
                    $vid = ['@type'=>'VideoObject', '@id'=>$url . '#video', 'name'=>$title, 'uploadDate'=>get_post_time('c', true, $post)];
                    if ($desc) $vid['description'] = $desc;
                    if ($image) $vid['thumbnailUrl'] = $image;
                    if ($content_url) $vid['contentUrl'] = $content_url;
                    if ($embed_url) $vid['embedUrl'] = $embed_url;
                    $graph[] = $vid;
                }

                // 2.3.0: schema adicional (Evento / Receta / Empleo) desde el metabox.
                $stype = (string) get_post_meta($post->ID, '_rankstorm_schema_type', true);
                if (in_array($stype, ['event', 'recipe', 'job'], true)){
                    $data = [];
                    foreach (preg_split('/\r?\n/', (string) get_post_meta($post->ID, '_rankstorm_schema_data', true)) as $ln){
                        if (strpos($ln, ':') === false) continue;
                        [$k, $v] = array_map('trim', explode(':', $ln, 2));
                        if ($k !== '' && $v !== '') $data[mb_strtolower(remove_accents($k), 'UTF-8')] = $v;
                    }
                    if ($stype === 'event'){
                        $node = ['@type'=>'Event', '@id'=>$url . '#event', 'name'=>$title, 'url'=>$url, 'eventStatus'=>'https://schema.org/EventScheduled'];
                        if (!empty($data['inicio'])) $node['startDate'] = $data['inicio'];
                        if (!empty($data['fin'])) $node['endDate'] = $data['fin'];
                        if (!empty($data['lugar'])) $node['location'] = ['@type'=>'Place', 'name'=>$data['lugar']];
                        if ($desc) $node['description'] = $desc;
                        if ($image) $node['image'] = $image;
                        $node['organizer'] = ['@id'=>$org_id];
                        $graph[] = $node;
                    } elseif ($stype === 'recipe'){
                        $node = ['@type'=>'Recipe', '@id'=>$url . '#recipe', 'name'=>$title, 'author'=>['@id'=>$author_id]];
                        if (!empty($data['preparacion'])) $node['prepTime'] = $data['preparacion'];
                        if (!empty($data['coccion'])) $node['cookTime'] = $data['coccion'];
                        if (!empty($data['porciones'])) $node['recipeYield'] = $data['porciones'];
                        if (!empty($data['ingredientes'])) $node['recipeIngredient'] = array_map('trim', explode(',', $data['ingredientes']));
                        if ($desc) $node['description'] = $desc;
                        if ($image) $node['image'] = $image;
                        $graph[] = $node;
                    } else {
                        $node = ['@type'=>'JobPosting', '@id'=>$url . '#job', 'title'=>$title, 'datePosted'=>get_post_time('Y-m-d', true, $post), 'employmentType'=>!empty($data['jornada']) ? $data['jornada'] : 'FULL_TIME'];
                        if (!empty($data['empresa'])) $node['hiringOrganization'] = ['@type'=>'Organization', 'name'=>$data['empresa']];
                        if (!empty($data['lugar'])) $node['jobLocation'] = ['@type'=>'Place', 'address'=>['@type'=>'PostalAddress', 'addressLocality'=>$data['lugar']]];
                        if (!empty($data['vence'])) $node['validThrough'] = $data['vence'];
                        if (!empty($data['salario'])) $node['baseSalary'] = ['@type'=>'MonetaryAmount', 'currency'=>'USD', 'value'=>['@type'=>'QuantitativeValue', 'value'=>$data['salario'], 'unitText'=>'YEAR']];
                        if ($desc) $node['description'] = $desc;
                        $graph[] = $node;
                    }
                }
            }
        }
        if (class_exists('RankStorm_Breadcrumbs')){
            $trail = RankStorm_Breadcrumbs::trail();
            if (count($trail) > 1){
                $els = [];
                foreach ($trail as $i => $it){
                    $el = ['@type'=>'ListItem','position'=>$i + 1,'name'=>$it['name']];
                    if (!empty($it['url'])) $el['item'] = $it['url'];
                    $els[] = $el;
                }
                $graph[] = ['@type'=>'BreadcrumbList','@id'=>$url . '#breadcrumb','itemListElement'=>$els];
            }
        }
        $data = ['@context'=>'https://schema.org','@graph'=>$graph];
        echo '<script type="application/ld+json">' . wp_json_encode($data) . '</script>' . "\n";
    }
}
new RankStorm_Meta();

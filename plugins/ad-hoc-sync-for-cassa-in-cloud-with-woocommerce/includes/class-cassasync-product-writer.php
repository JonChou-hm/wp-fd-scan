<?php

defined('ABSPATH') || exit;

/**
 * Scrive su WooCommerce un articolo (o una variante) arrivato da Cassa in Cloud.
 *
 * Contiene il corpo di quelle che nella 2.x erano update_product_wc(), update_product_variant_wc() e le
 * funzioni sugli attributi, ripulito dalle copie incollate (barcode, prezzi, verifica duplicati) e senza
 * rileggere le opzioni a ogni articolo: le impostazioni arrivano da un contesto creato una volta per esecuzione.
 */
class CassaSync_Product_Writer
{
    const WC_TYPES = ['simple', 'variation', 'variable', 'gift-card'];

    private static $context = null;
    private static $attribute_ids = [];

    /** Istantanea delle impostazioni usate durante la scrittura. */
    public static function context(bool $refresh = false): object
    {
        if (self::$context && !$refresh) return self::$context;

        global $wpdb;
        [$field_cic, $field_wc] = CassaSync_Settings::sync_fields();
        $get_mode = static function (string $column) use ($wpdb) {
            // Due query distinte: il nome della colonna non deve mai arrivare dentro la stringa SQL da una variabile.
            $sql = $column === 'is_attiva_base'
                ? "SELECT * FROM {$wpdb->prefix}cassasync_modalita_vendita WHERE is_cancellata = %d AND is_attiva_base = %d ORDER BY nome ASC"
                : "SELECT * FROM {$wpdb->prefix}cassasync_modalita_vendita WHERE is_cancellata = %d AND is_attiva = %d ORDER BY nome ASC";

            return $wpdb->get_row($wpdb->prepare($sql, 0, 1)) ?: null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- tabella del plugin, query a testo fisso
        };

        self::$context = (object) [
            'field_cic'         => $field_cic,
            'field_wc'          => $field_wc,
            // Tipo di selettore delle varianti: 'select' salvo che un'estensione ne scelga un altro.
            'attribute_type'    => (string) apply_filters('cassasync_attribute_type', 'select'),
            'status_no_qty'     => CassaSync_Settings::int('all_cic_wc_articoli_terminati', 1) === 1 ? 'draft' : 'ignore',
            'status_new'        => CassaSync_Settings::int('all_cic_wc_articoli_nuovi', 2) === 1 ? 'draft' : 'publish',
            'status_missing'    => [1 => 'draft', 2 => 'ignore', 3 => 'trash'][CassaSync_Settings::int('all_cic_wc_articoli_presenti_wc_no_cic', 1)] ?? 'draft',
            'mode_sale'         => $get_mode('is_attiva'),
            'mode_base'         => $get_mode('is_attiva_base'),
        ];

        return self::$context;
    }

    /**
     * Il campo va scritto sul prodotto? Questo plugin li scrive sempre; un'estensione puo' rispondere diversamente con il
     * filtro `cassasync_write_field`. Campi: name, description, price, stock, categories, tags, images.
     */
    public static function writes(object $ctx, string $field, bool $is_new): bool // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- firma usata da tutto lo scrittore
    {
        return (bool) apply_filters('cassasync_write_field', true, $field, $is_new);
    }

    /* ------------------------------------------------------------------ */
    /*  Prezzi, codici, categorie                                          */
    /* ------------------------------------------------------------------ */

    /** @return array{0:mixed,1:mixed} [prezzo base, prezzo scontato] */
    public static function prices($item, object $ctx): array
    {
        $base = null;
        $sale = null;
        foreach ($item->prices as $price) {
            $has_mode = property_exists($price, 'idSalesMode');
            if (!empty($ctx->mode_base) && $has_mode && $price->idSalesMode == $ctx->mode_base->id_modalita_vendita) $base = $price->value;
            elseif (empty($ctx->mode_base) && !$has_mode) $base = $price->value;

            if (!empty($ctx->mode_sale) && $has_mode && $price->idSalesMode == $ctx->mode_sale->id_modalita_vendita) $sale = $price->value;
        }

        if (empty($base)) {
            CassaSync_Logger::import('Errore: prezzo base non trovato per ' . ($item->id ?? '?') . ', uso quello senza modalità di vendita');
            foreach ($item->prices as $price) {
                if (!property_exists($price, 'idSalesMode')) {
                    $base = $price->value;
                    break;
                }
            }
        }

        return [$base, $sale];
    }

    private static function apply_prices($wc, $item, object $ctx, bool $is_parent = false): bool
    {
        [$base, $sale] = self::prices($item, $ctx);

        $discounted = !empty($sale) && $sale < $base;
        if ($discounted) {
            $wc->set_price($sale);
            $wc->set_sale_price($sale);
        } else {
            $wc->set_price($base);
            $wc->set_sale_price(null);
        }
        $wc->set_regular_price($base);

        return $discounted;
    }

    /** Il codice con cui l'articolo viene scritto su WooCommerce (SKU/GTIN). */
    private static function code_for($item, object $ctx): string
    {
        $code = (string) $item->id;

        $is_parent_with_variants = !empty($item->multivariant);
        if ($is_parent_with_variants) {
            // L'articolo padre con varianti si riconosce dall'id CiC.
        } elseif ($ctx->field_cic === 2) {
            if (property_exists($item, 'internalId')) $code = (string) $item->internalId;
        } else {
            $barcode = CassaSync_Matcher::primary_barcode($item);
            if ($barcode !== null) $code = (string) $barcode;
        }

        return $ctx->field_wc === 2 ? preg_replace('/[a-zA-Z]/', '', trim($code)) : $code;
    }

    /** Come code_for() ma per le varianti, che usano sempre codice o ID interno. */
    private static function variant_code_for($variante, object $ctx): string
    {
        $code = (string) $variante->id;

        if ($ctx->field_cic === 2) {
            if (property_exists($variante, 'internalId')) $code = (string) $variante->internalId;
        } else {
            $barcode = CassaSync_Matcher::primary_barcode($variante);
            if ($barcode !== null) $code = (string) $barcode;
        }

        return $ctx->field_wc === 2 ? preg_replace('/[a-zA-Z]/', '', trim($code)) : $code;
    }

    /**
     * Applica il codice a $wc e, se un altro prodotto lo ha gia', passa a quello.
     * Restituisce [prodotto da usare, ok]: ok = false se ci sono piu' prodotti con lo stesso codice (da non toccare).
     *
     * @return array{0:object,1:bool}
     */
    private static function assign_code($wc, $item, string $code, object $ctx, bool $is_new, bool $is_variant): array
    {
        $label = $is_variant ? 'variante' : 'prodotto';
        $exist = false;

        if ($ctx->field_wc === 1 || $ctx->field_wc === 2) {
            $getter = $ctx->field_wc === 2 ? 'get_global_unique_id' : 'get_sku';
            $arg = $ctx->field_wc === 2 ? 'global_unique_id' : 'sku';

            if ($is_new || $code !== (string) $wc->{$getter}()) {
                $found = $code === '' ? [] : wc_get_products([$arg => $code, 'type' => self::WC_TYPES]);
                if (count($found) > 1) {
                    CassaSync_Logger::debug('Attenzione: trovati più ' . ($is_variant ? 'varianti' : 'prodotti') . ' con lo stesso codice ' . $code . ' - ' . $label . ' WC: ' . $wc->get_id() . ' - trovati: ' . wp_json_encode(array_map(static function ($p) {
                        return $p->get_id();
                    }, $found)));
                    return [$wc, false];
                }
                foreach ($found as $candidate) {
                    if ($candidate->get_id() != $wc->get_id()) {
                        $wc = $candidate;
                        $exist = true;
                        break;
                    }
                    $exist = true;
                }
            } else {
                $exist = true;
            }

            if (!$exist && $code !== '') {
                if ($ctx->field_wc === 2) $wc->set_global_unique_id($code);
                else $wc->set_sku($code);
            }
        } elseif ($ctx->field_wc === 3) {
            // Con ID WooCommerce come campo di abbinamento, l'EAN viene scritto come GTIN (o SKU) se libero.
            $ean = CassaSync_Matcher::primary_barcode($item);
            if ($ean) {
                $arg = method_exists($wc, 'set_global_unique_id') ? 'global_unique_id' : 'sku';
                if (!wc_get_products([$arg => $ean, 'type' => self::WC_TYPES])) {
                    $arg === 'sku' ? $wc->set_sku($ean) : $wc->set_global_unique_id($ean);
                }
            }
        }

        return [$wc, true];
    }

    private static function tag_ids(array $tags): array
    {
        $ids = [];
        foreach ($tags as $tag) {
            $term = get_term_by('name', $tag, 'product_tag');
            if ($term) $ids[] = $term->term_id;
            else {
                $new = wp_insert_term($tag, 'product_tag');
                if (!is_wp_error($new)) $ids[] = $new['term_id'];
            }
        }

        return $ids;
    }

    /* ------------------------------------------------------------------ */
    /*  Articolo                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * @param object $wc        prodotto WooCommerce (esistente o nuovo)
     * @param object $prodotto  articolo CiC
     * @return int|false id del prodotto salvato
     */
    public static function update_product($wc, $prodotto, CassaSync_Stock_Index $stocks, bool $is_new = false)
    {
        $ctx = self::context();
        $stock = $stocks->for_product($prodotto);

        if ($ctx->status_new !== 'draft') $wc->set_status('publish');
        elseif ($is_new) {
            $wc->set_status('draft');
            $wc->set_backorders('no');
        }

        if (self::writes($ctx, 'stock', $is_new)) $wc->set_manage_stock(true);
        if (self::writes($ctx, 'name', $is_new)) $wc->set_name($prodotto->description);
        $wc->set_catalog_visibility('visible');

        [$wc, $ok] = self::assign_code($wc, $prodotto, self::code_for($prodotto, $ctx), $ctx, $is_new, false);
        if (!$ok) return false;
        if ($is_new) $wc->save();

        // Il tipo WooCommerce deve rispecchiare quello CiC.
        if (empty($prodotto->multivariant) && !$wc->is_type('simple') && !$wc->is_type('gift-card')) {
            $wc = self::force_type($wc, 'simple');
        } elseif (!empty($prodotto->multivariant) && !$wc->is_type('variable')) {
            $wc = self::force_type($wc, 'variable');
        }

        if ($wc->is_type('variable')) $wc->set_attributes(self::wc_attributes($prodotto, $ctx));

        if (property_exists($prodotto, 'tags') && is_array($prodotto->tags) && self::writes($ctx, 'tags', $is_new)) $wc->set_tag_ids(self::tag_ids($prodotto->tags));

        $category_ids = $wc->get_category_ids();
        if (!is_array($category_ids)) $category_ids = [];

        $on_sale = false;
        if (property_exists($prodotto, 'prices') && count($prodotto->prices) > 0) {
            if (!self::writes($ctx, 'price', $is_new)) {
                // Prezzo gestito su WooCommerce: lo lascio com'e'.
            } elseif (self::apply_prices($wc, $prodotto, $ctx)) {
                $on_sale = $wc->is_type('simple') || $wc->is_type('gift-card') || self::any_variant_discounted($prodotto, $ctx);
            }
        } else {
            $wc->set_status('draft');
        }

        if (self::writes($ctx, 'categories', $is_new)) {
            // Un'estensione puo' aggiungere o togliere categorie (categoria di CiC, categoria delle offerte...).
            $category_ids = (array) apply_filters('cassasync_product_categories', $category_ids, $prodotto, $wc, $on_sale);
            $wc->set_category_ids($category_ids);
        }
        do_action('cassasync_before_save_product', $wc, $prodotto, $category_ids, $is_new);

        if (!empty($prodotto->descriptionExtended) && self::writes($ctx, 'description', $is_new)) $wc->set_description($prodotto->descriptionExtended);
        if (isset($prodotto->images) && self::writes($ctx, 'images', $is_new)) self::sync_images($wc, $prodotto);

        if (!self::writes($ctx, 'stock', $is_new)) {
            // Giacenza gestita su WooCommerce: lo stato non cambia.
        } elseif ($stock) {
            $managed = !empty($stock->manageStock);
            $quantity = $stock->quantity ?? 0;
            if (!$is_new && $ctx->status_no_qty !== 'ignore' && $managed && $quantity < 1) $wc->set_status($ctx->status_no_qty);

            if (!$managed) {
                $wc->set_manage_stock(false);
                $wc->set_stock_status('instock');
            } else {
                $wc->set_stock_quantity($quantity);
                $wc->set_stock_status($quantity > 0 ? 'instock' : 'outofstock');
            }
        } else {
            // Prodotto con varianti: niente giacenza sul padre, cosi' a backend non risulta esaurito.
            $wc->set_manage_stock(false);
            $wc->set_stock_status('instock');
        }

        $id = $wc->save();

        self::save_article($prodotto, $stock && property_exists($stock, 'quantity') ? $stock->quantity : 0, $wc);

        return $id;
    }

    private static function any_variant_discounted($prodotto, object $ctx): bool
    {
        if (!property_exists($prodotto, 'variants')) return true;

        foreach ($prodotto->variants as $variante) {
            if (!property_exists($variante, 'prices') || count($variante->prices) === 0) continue;
            [$base, $sale] = self::prices($variante, $ctx);
            if (!empty($sale) && $sale < $base) return true;
        }

        return false;
    }

    private static function force_type($wc, string $type)
    {
        wp_set_object_terms($wc->get_id(), $type, 'product_type');
        wc_delete_product_transients($wc->get_id());
        CassaSync_Logger::import('Prodotto con tipo errato corretto in ' . $type . '. ID: ' . $wc->get_id());

        return wc_get_product($wc->get_id());
    }

    /* ------------------------------------------------------------------ */
    /*  Variante                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * @return int|false id della variazione salvata
     */
    public static function update_variant($variation, $variante, $parent, $prodotto, CassaSync_Stock_Index $stocks, bool $is_new = false)
    {
        $ctx = self::context();
        $stock = $stocks->for_variant($prodotto, $variante);

        if ($is_new) $variation->set_backorders('no');

        $variation->set_status('publish');
        if (self::writes($ctx, 'stock', $is_new)) $variation->set_manage_stock(true);
        if (self::writes($ctx, 'name', $is_new)) $variation->set_name($variante->description);

        [$variation, $ok] = self::assign_code($variation, $variante, self::variant_code_for($variante, $ctx), $ctx, $is_new, true);
        if (!$ok) return false;

        if (!$variation->is_type('variation')) {
            wp_update_post(['ID' => $variation->get_id(), 'post_type' => 'product_variation', 'post_parent' => $parent->get_id()]);
        }

        $attributi = self::variant_attributes($variante, $prodotto);
        $values = [];
        foreach ($attributi as $attributo) {
            $taxonomy = sanitize_title('pa_' . $attributo['attribute']);
            $slug = sanitize_title($attributo['option']);

            // Se la tassonomia esiste uso lo slug reale del termine, cosi' coincide con quello del padre
            // (anche per slug non standard come "120-ml-2"): altrimenti la variante risulta non selezionata.
            if (taxonomy_exists($taxonomy)) {
                $term = get_term_by('name', $attributo['option'], $taxonomy) ?: get_term_by('slug', $slug, $taxonomy);
                if ($term && !is_wp_error($term)) $slug = $term->slug;
            }
            $values[$taxonomy] = $slug;
        }
        $variation->set_attributes($values);

        do_action('cassasync_before_save_variation', $variation, $parent);

        if (!self::writes($ctx, 'price', $is_new)) {
            // Prezzo gestito su WooCommerce.
        } elseif (property_exists($variante, 'prices') && count($variante->prices) > 0) {
            self::apply_prices($variation, $variante, $ctx);
        } elseif (property_exists($prodotto, 'prices') && count($prodotto->prices) > 0) {
            self::apply_prices($variation, $prodotto, $ctx);
        }

        $variation->set_description('');

        if (!self::writes($ctx, 'stock', $is_new)) {
            // Giacenza gestita su WooCommerce.
        } elseif ($stock) {
            if (empty($stock->manageStock)) {
                $variation->set_manage_stock(false);
                $variation->set_stock_status('instock');
            } else {
                $quantity = $stock->quantity ?? 0;
                $variation->set_stock_quantity($quantity);
                $variation->set_stock_status($quantity > 0 ? 'instock' : 'outofstock');
            }
        } else {
            $variation->set_manage_stock(false);
            $variation->set_stock_status('instock');
        }

        $id = $variation->save();

        self::save_variant_article($variante, $prodotto, $stock && property_exists($stock, 'quantity') ? $stock->quantity : 0, $variation, $parent, $attributi);

        return $id;
    }

    /** Crea una variazione vuota sotto $parent_id e la riempie. */
    public static function create_variant(int $parent_id, $parent, $variante, $prodotto, CassaSync_Stock_Index $stocks)
    {
        $variation_id = wp_insert_post([
            'post_title'  => $variante->description,
            'post_name'   => 'product-' . $parent_id . '-variation',
            'post_status' => 'publish',
            'post_parent' => $parent_id,
            'post_type'   => 'product_variation',
        ]);
        if (!$variation_id || is_wp_error($variation_id)) return false;

        return self::update_variant(new WC_Product_Variation($variation_id), $variante, $parent, $prodotto, $stocks, true);
    }

    /* ------------------------------------------------------------------ */
    /*  Attributi                                                          */
    /* ------------------------------------------------------------------ */

    /** Imposta sul padre gli attributi di variazione (senza salvare). */
    public static function update_attributes($prodotto, $wc): void
    {
        if (!$wc->is_type('variable')) return;

        $wc->set_attributes(self::wc_attributes($prodotto, self::context()));
    }

    private static function wc_attributes($prodotto, object $ctx): array
    {
        $result = [];
        foreach (self::product_attributes($prodotto) as $attributo) {
            $id = self::attribute_id($attributo['attribute'], $attributo['label'], $ctx->attribute_type);

            $attribute = new WC_Product_Attribute();
            $attribute->set_id($id);
            $attribute->set_name(sanitize_title('pa_' . $attributo['attribute']));
            $attribute->set_options($attributo['options']);
            $attribute->set_visible(1);
            $attribute->set_variation(1);

            $result[] = $attribute;
        }

        return $result;
    }

    /** Id dell'attributo globale WooCommerce: lo crea se manca, ne allinea il tipo se esiste. */
    private static function attribute_id(string $slug, string $label, string $type): int
    {
        $key = $slug . '|' . $type;
        if (isset(self::$attribute_ids[$key])) return self::$attribute_ids[$key];

        $id = (int) wc_attribute_taxonomy_id_by_name(wc_attribute_taxonomy_slug('pa_' . $slug));

        if (!$id) {
            $created = wc_create_attribute([
                'name'         => $label,
                'slug'         => sanitize_title('pa_' . $slug),
                'type'         => $type,
                'orderby'      => 'menu_order',
                'has_archives' => false,
            ]);
            if (is_wp_error($created)) {
                CassaSync_Logger::import('Errore creazione attributo ' . $label . ' (' . $slug . '): ' . $created->get_error_message());
                $id = 0;
            } else {
                $id = (int) $created;
                CassaSync_Logger::import('Creato attributo ' . $label . ' (id ' . $id . ')');
            }
        } else {
            foreach (wc_get_attribute_taxonomies() as $attribute) {
                if ((int) $attribute->attribute_id === $id && $attribute->attribute_type !== $type) {
                    wc_update_attribute($id, ['type' => $type]);
                    CassaSync_Logger::import('Aggiornato tipo attributo ' . $label . ' in ' . $type);
                    break;
                }
            }
        }

        return self::$attribute_ids[$key] = $id;
    }

    /** Il nome dell'attributo e' limitato a 28 caratteri: se piu' lungo si usa l'ultimo pezzo dopo "_" e poi la coda. */
    private static function attribute_slug(string $name): string
    {
        if (strlen($name) > 28) {
            $parts = explode('_', $name);
            $name = $parts[count($parts) - 1];
        }
        if (strlen($name) > 28) $name = substr($name, -28, 28);

        $name = trim(ltrim(trim($name), '-'));

        return $name === '' ? 'Variante' : $name;
    }

    public static function product_attributes($prodotto): array
    {
        $arr = [];

        if (property_exists($prodotto, 'attributes') && count($prodotto->attributes) > 0) {
            foreach ($prodotto->attributes as $attribute) {
                $options = [];

                if (property_exists($attribute, 'values')) {
                    foreach ($attribute->values as $option) {
                        if (property_exists($option, 'value') && property_exists($option->value, 'value')) $options[] = (string) $option->value->value;
                    }
                } elseif (!empty($prodotto->multivariant) && property_exists($prodotto, 'variants')) {
                    foreach ($prodotto->variants as $v) {
                        if (!empty($v->description)) $options[] = (string) $v->description;
                    }
                }

                if (property_exists($attribute, 'option')) $arr[] = ['attribute' => $attribute->option->description, 'label' => $attribute->option->description, 'options' => $options];
            }
        } elseif (!empty($prodotto->multivariant) && property_exists($prodotto, 'variants')) {
            $options = [];
            foreach ($prodotto->variants as $v) {
                if (!empty($v->description)) $options[] = (string) $v->description;
            }
            $arr[] = ['attribute' => !empty($prodotto->description) ? $prodotto->description : 'Variante', 'label' => 'Varianti', 'options' => $options];
        }

        foreach ($arr as &$a) {
            $a['attribute'] = self::attribute_slug((string) $a['attribute']);
            $a['options'] = array_map(static function ($o) {
                return trim(ltrim(trim($o), '-'));
            }, $a['options']);
        }

        return $arr;
    }

    public static function variant_attributes($variante, $prodotto): array
    {
        $arr = [];

        if (property_exists($variante, 'attributes') && count($variante->attributes) > 0) {
            foreach ($variante->attributes as $attribute) {
                $option = '';
                if (property_exists($attribute, 'value')) $option = $attribute->value->value;
                elseif (!empty($variante->description)) $option = (string) $variante->description;

                if (property_exists($attribute, 'option')) $arr[] = ['attribute' => $attribute->option->description, 'label' => $attribute->option->description, 'option' => $option];
            }
        } else {
            $option = (string) ($variante->description ?? '');
            if ($option !== '') $arr[] = ['attribute' => !empty($prodotto->description) ? $prodotto->description : 'Variante', 'label' => 'Varianti', 'option' => $option];
        }

        foreach ($arr as &$a) $a['attribute'] = self::attribute_slug((string) $a['attribute']);

        return $arr;
    }

    /* ------------------------------------------------------------------ */
    /*  Immagini                                                           */
    /* ------------------------------------------------------------------ */

    /** Scarica le immagini solo se l'elenco di URL e' cambiato rispetto all'ultima sincronizzazione. */
    private static function sync_images($wc, $prodotto): void
    {
        $urls = [];
        foreach ($prodotto->images as $image) $urls[] = $image->imageUrl;

        $signature = wp_json_encode($urls);
        if (get_post_meta($wc->get_id(), 'cassasync_images', true) === $signature) return;

        $gallery = [];
        $uploaded = 0;
        foreach ($urls as $i => $url) {
            // Un'immagine che non si scarica non deve bloccare il prodotto.
            try {
                $attachment_id = self::upload_file_by_url($url);
            } catch (Throwable $e) {
                CassaSync_Logger::import('Errore: immagine non caricata (' . $url . '): ' . $e->getMessage());
                $attachment_id = false;
            }
            if (!$attachment_id) continue;

            $uploaded++;
            if ($i) $gallery[] = $attachment_id;
            else $wc->set_image_id($attachment_id);
        }

        $wc->set_gallery_image_ids($gallery);
        // Se nessuna immagine e' arrivata si riprova alla prossima sincronizzazione.
        if ($uploaded || !$urls) update_post_meta($wc->get_id(), 'cassasync_images', $signature);
    }

    public static function upload_file_by_url(string $image_url)
    {
        // Solo i file di cui si usa una funzione subito dopo: download_url() e wp_handle_sideload() (file.php), wp_generate_attachment_metadata() (image.php).
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $temp_file = download_url($image_url, 60);
        if (is_wp_error($temp_file)) return false;

        $type = wp_check_filetype_and_ext($temp_file, basename(wp_parse_url($image_url, PHP_URL_PATH) ?: 'image'));
        if (empty($type['type']) || strpos($type['type'], 'image/') !== 0) {
            wp_delete_file($temp_file);
            return false;
        }

        // wp_handle_sideload() vuole una variabile (parametro per riferimento): con un array diretto PHP 8 va in errore fatale.
        $file = [
            'name'     => basename(wp_parse_url($image_url, PHP_URL_PATH) ?: 'image'),
            'type'     => $type['type'],
            'tmp_name' => $temp_file,
            'size'     => filesize($temp_file),
        ];
        $sideload = wp_handle_sideload($file, ['test_form' => false]);

        if (!empty($sideload['error'])) {
            wp_delete_file($temp_file);
            return false;
        }

        $attachment_id = wp_insert_attachment([
            'guid'           => $sideload['url'],
            'post_mime_type' => $sideload['type'],
            'post_title'     => basename($sideload['file']),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ], $sideload['file']);

        if (is_wp_error($attachment_id) || !$attachment_id) return false;

        wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $sideload['file']));

        return $attachment_id;
    }

    /* ------------------------------------------------------------------ */
    /*  Tabelle di appoggio (cassasync_articolo / cassasync_articolo_variante)         */
    /* ------------------------------------------------------------------ */

    private static function save_article($prodotto, $stock, $wc): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cassasync_articolo';

        $data = [
            'nome'             => $prodotto->description,
            'descrizione'      => property_exists($prodotto, 'descriptionExtended') ? $prodotto->descriptionExtended : ($prodotto->descriptionLabel ?? $prodotto->description),
            'id_punto_vendita' => property_exists($prodotto, 'idSalesPoint') ? $prodotto->idSalesPoint : null,
            'id_articolo'      => $prodotto->id,
            'id_wp'            => $wc->get_id(),
            'ean'              => $wc->get_sku(),
            'categoria'        => property_exists($prodotto, 'category') && property_exists($prodotto->category, 'description') ? $prodotto->category->description : null,
            'prezzo'           => $wc->get_regular_price(),
            'prezzo_scontato'  => $wc->get_sale_price() ? $wc->get_sale_price() : $wc->get_price(),
            'stock'            => $stock,
            'is_cancellato'    => 0,
        ];

        $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id_articolo = %s", $prodotto->id));
        if ($id) $wpdb->update($table, $data, ['id' => $id]);
        else $wpdb->insert($table, $data);
    }

    private static function save_variant_article($variante, $prodotto, $stock, $variation, $parent, array $attributi): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cassasync_articolo_variante';
        $articles = $wpdb->prefix . 'cassasync_articolo';

        $article_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$articles} WHERE id_articolo = %s", $prodotto->id));
        if (!$article_id) {
            self::save_article($prodotto, 0, $parent);
            $article_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$articles} WHERE id_articolo = %s", $prodotto->id));
            if (!$article_id) return;
        }

        $data = [
            'id_articolo'     => $article_id,
            'nome'            => $variante->description,
            'descrizione'     => property_exists($variante, 'descriptionExtended') ? $variante->descriptionExtended : ($variante->descriptionLabel ?? $variante->description),
            'id_variante'     => $variante->id,
            'id_wp'           => $variation->get_id(),
            'ean'             => $variation->get_sku(),
            'attributi'       => wp_json_encode($attributi),
            'prezzo'          => $variation->get_regular_price(),
            'prezzo_scontato' => $variation->get_sale_price() ? $variation->get_sale_price() : $variation->get_price(),
            'stock'           => $stock,
            'is_cancellato'   => 0,
        ];

        $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id_variante = %s", $variante->id));
        if ($id) $wpdb->update($table, $data, ['id' => $id]);
        else $wpdb->insert($table, $data);
    }

    /** Marca come cancellati tutti gli articoli: quelli rivisti durante l'esecuzione vengono riattivati. */
    public static function flag_all_articles(): void
    {
        global $wpdb;
        $wpdb->query("UPDATE {$wpdb->prefix}cassasync_articolo SET is_cancellato = 1");
        $wpdb->query("UPDATE {$wpdb->prefix}cassasync_articolo_variante SET is_cancellato = 1");
    }

    /** Elimina i mapping degli articoli non piu' presenti su CiC. */
    public static function remove_flagged_articles(): void
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->prefix}cassasync_articolo WHERE is_cancellato = 1");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cassasync_articolo_variante WHERE is_cancellato = 1");
    }
}

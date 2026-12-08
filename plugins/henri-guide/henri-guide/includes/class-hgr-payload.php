<?php

/**
 * Construction de la charge envoyée à l'API depuis une commande WooCommerce.
 *
 * C'EST LE SEUL FICHIER QUI CONNAÎT LE MODÈLE DE DONNÉES DE WOOCOMMERCE. Tout
 * le reste du plugin manipule un tableau. Le jour où WooCommerce renomme une
 * méthode, c'est ici et nulle part ailleurs.
 *
 * TOUT PASSE PAR L'API OBJET WC_Order, JAMAIS PAR get_post_meta(). Depuis
 * l'arrivée d'HPOS, une commande peut ne plus être un post du tout : lire ses
 * métadonnées comme celles d'un article renvoie du vide sur une boutique HPOS,
 * sans erreur ni avertissement. L'API objet abstrait le stockage et fonctionne
 * dans les deux mondes — c'est la contrepartie de la déclaration de
 * compatibilité faite dans le fichier principal.
 *
 * ON ENVOIE LE MAXIMUM DE CATALOGUE, pas le minimum : marque, catégorie,
 * images, méta-données. Ces champs ne sont pas des données personnelles — ce
 * sont des informations de catalogue, déjà publiques sur la fiche produit — et
 * ils permettront plus tard les notes par catégorie, les flux Google Shopping
 * et le rapprochement de catalogues entre marchands.
 *
 * LES SEULES DONNÉES PERSONNELLES sont dans `customer`, et elles sont soumises
 * côté API à la purge automatique à l'expiration du lien de dépôt.
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Payload
{
    /** Images supplémentaires transmises par article, au-delà de l'image principale. */
    public const MAX_IMAGES = 5;

    /** Catégories transmises par article, au plus. */
    public const MAX_CATEGORY_IDS = 50;

    /**
     * Taxonomies où peut vivre la marque, par ordre de préférence.
     *
     * WooCommerce 9.4 a une taxonomie native `product_brand` ; avant cela, la
     * convention la plus répandue est un attribut global `pa_brand`.
     */
    public const BRAND_TAXONOMIES = ['product_brand', 'pa_brand'];

    /**
     * Celles des taxonomies de marque qui existent sur cette boutique, dans
     * l'ordre de préférence — liste vide si aucune.
     *
     * PARTAGÉ AVEC HENRIGR_Taxonomy : la marque d'une commande et la liste des
     * marques envoyée pour le ciblage doivent venir du même endroit.
     *
     * N'a de sens qu'après `init`, quand les taxonomies sont déclarées.
     *
     * @return string[]
     */
    public static function brand_taxonomies()
    {
        return array_values(array_filter(self::BRAND_TAXONOMIES, 'taxonomy_exists'));
    }

    /**
     * @param string $trigger      ce qui a déclenché l'envoi : nom de hook ou « import »
     * @param string $status_slug  état de la commande au moment du déclenchement, sans préfixe « wc- »
     * @param string $status_label libellé lisible de cet état
     *
     * @return array<string, mixed>|null null si la commande n'est pas exploitable
     */
    public function build(WC_Order $order, $trigger, $status_slug = '', $status_label = '')
    {
        // Sans adresse email, il n'y a personne à solliciter. Cela arrive sur
        // des commandes créées à la main dans l'admin ou par un module de
        // caisse : mieux vaut ne rien mettre en file que d'accumuler des refus
        // d'API.
        $email = (string) $order->get_billing_email();

        if ('' === $email) {
            return null;
        }

        $payload = [
            'external_order_id' => (string) $order->get_id(),
            'customer' => $this->customer($order, $email),
            'experienced_at' => $this->experienced_at($order, $trigger),
            'channel' => 'ecommerce_order',
            // Montant TTC : get_total() est le total payé, taxes et livraison
            // comprises — l'équivalent du total_paid de PrestaShop.
            'amount' => number_format((float) $order->get_total(), 2, '.', ''),
            'currency' => (string) $order->get_currency(),
            'items' => $this->items($order),
            'source' => $this->source($trigger),
        ];

        if ('' !== $status_slug) {
            $payload['order_status_id'] = (string) $status_slug;
        }

        if ('' !== $status_label) {
            $payload['order_status_label'] = $this->cut($status_label, 120);
        }

        // Le parcours du colis : commande, expédition, transporteur. Sert au
        // délai d'expédition de la fiche publique.
        foreach ($this->journey($order) as $cle => $valeur) {
            $payload[$cle] = $valeur;
        }

        // ═══════════════════════════════════════════════════════════════
        // LE DÉLAI N'EST PLUS ENVOYÉ : IL SE RÈGLE DANS L'ESPACE MARCHAND.
        //
        // Il existait ici ET là-bas, et celui de la commande primait : l'écran
        // de l'espace marchand affichait donc une valeur sans effet, que le
        // marchand pouvait modifier sans que rien ne change. Deux réglages pour
        // une seule question, dont un qui ment.
        //
        // L'extension pousse des informations ; les décisions se prennent sur
        // le site. Le champ reste accepté par l'API pour une intégration sur
        // mesure qui aurait un délai par produit.
        // ═══════════════════════════════════════════════════════════════

        return $payload;
    }

    /**
     * Bloc client : la seule partie du payload qui contienne des données
     * personnelles.
     *
     * L'ADRESSE DE LIVRAISON EST PRIORITAIRE sur celle de facturation : c'est
     * elle qui décrit l'expérience réelle — l'adresse de facturation peut être
     * celle d'un service comptable à l'autre bout du pays. WooCommerce laisse
     * souvent la livraison vide (commande dématérialisée, case « identique à
     * la facturation » décochée nulle part) : chaque champ retombe alors
     * individuellement sur son équivalent de facturation.
     *
     * @param string $email
     *
     * @return array<string, string>
     */
    private function customer(WC_Order $order, $email)
    {
        $data = ['email' => $email];

        $this->put($data, 'first_name', $this->shipping_first($order->get_shipping_first_name(), $order->get_billing_first_name()), 100);
        $this->put($data, 'last_name', $this->shipping_first($order->get_shipping_last_name(), $order->get_billing_last_name()), 100);

        // WooCommerce ne mémorise pas la langue de l'acheteur sur la
        // commande. Le meilleur signal disponible : la préférence de langue du
        // compte client s'il en a un, sinon la langue du site. Une valeur hors
        // liste est OMISE plutôt qu'envoyée — l'API rejetterait tout le bloc.
        $locale = $this->locale($order);

        if (in_array($locale, HENRIGR_Settings::SUPPORTED_LOCALES, true)) {
            $data['locale'] = $locale;
        }

        // get_shipping_phone() existe depuis WooCommerce 5.6, donc partout sur
        // notre plage supportée — mais le champ est rarement rempli, d'où le
        // repli sur le téléphone de facturation.
        $phone = $this->normalize_phone($this->shipping_first($order->get_shipping_phone(), $order->get_billing_phone()));

        if ('' !== $phone) {
            $data['phone'] = $phone;
        }

        // Société de facturation seulement : en point relais, la « société » de
        // livraison est le nom du point (voir le module PrestaShop).
        $this->put($data, 'company', $order->get_billing_company(), 255);
        $this->put($data, 'postal_code', $this->shipping_first($order->get_shipping_postcode(), $order->get_billing_postcode()), 20);
        $this->put($data, 'city', $this->shipping_first($order->get_shipping_city(), $order->get_billing_city()), 120);

        $country = $this->shipping_first($order->get_shipping_country(), $order->get_billing_country());

        if ('' !== $country) {
            $data['country'] = strtoupper($country);
        }

        return $data;
    }

    /**
     * Articles de la commande.
     *
     * UNE LIGNE PAR DÉCLINAISON, ET C'EST LE POINT CRITIQUE. Deux tailles du
     * même vêtement sont deux expériences distinctes : la petite peut tailler
     * juste et la grande être hors normes. Sans `variant_id`, les deux avis
     * s'écrasent sur le même produit et le marchand ne voit jamais lequel des
     * deux pose problème. WooCommerce nous facilite la tâche : chaque ligne de
     * commande porte déjà son couple (product_id, variation_id).
     *
     * @return array<int, array<string, mixed>>
     */
    private function items(WC_Order $order)
    {
        $items = [];

        foreach ($order->get_items('line_item') as $line) {
            if (!$line instanceof WC_Order_Item_Product) {
                continue;
            }

            $product_id = (int) $line->get_product_id();

            if ($product_id <= 0) {
                continue;
            }

            $variation_id = (int) $line->get_variation_id();
            // Peut être null si le produit a été supprimé depuis la commande :
            // on envoie alors ce que la ligne de commande sait encore.
            $product = $line->get_product();

            $item = [
                'external_product_id' => (string) $product_id,
                'name' => $this->cut($line->get_name(), 255),
                'quantity' => max(1, (int) $line->get_quantity()),
            ];

            if ($variation_id > 0) {
                $item['variant_id'] = (string) $variation_id;
                $label = $this->variant_label($line, $product);

                if ('' !== $label) {
                    $item['variant_label'] = $label;
                }
            }

            if ($product instanceof WC_Product) {
                $this->put($item, 'sku', $product->get_sku(), 100);

                // Code-barres : WooCommerce 9.2 a introduit un champ GTIN natif
                // (get_global_unique_id). L'API impose 8 à 14 chiffres : un EAN
                // mal saisi — cas fréquent — ferait rejeter la commande entière
                // si on le transmettait tel quel, d'où le filtre.
                if (method_exists($product, 'get_global_unique_id')) {
                    $gtin = (string) $product->get_global_unique_id();

                    if (preg_match('/^\d{8,14}$/', $gtin)) {
                        $item['gtin'] = $gtin;
                    }
                }
            }

            // Prix unitaire TTC réellement payé, remises déduites : total de
            // ligne + taxes, divisé par la quantité — l'équivalent du
            // unit_price_tax_incl de PrestaShop.
            $quantity = max(1, (int) $line->get_quantity());
            $unit = ((float) $line->get_total() + (float) $line->get_total_tax()) / $quantity;
            $item['unit_price'] = number_format($unit, 2, '.', '');

            // ═══════════════════════════════════════════════════════════════
            // LE CATALOGUE PART TOUJOURS. Plus de réglage « Send catalogue
            // information » depuis 1.0.25 (décision du client, 5 octobre 2026) :
            // ces informations sont nécessaires au service — rattacher l'avis
            // au bon produit, l'afficher, alimenter les données structurées,
            // cibler les questions du sondage. Les demander n'avait pas de
            // sens ; les CGV 1.3 (article 5.1) disent ce qui part et pourquoi.
            // ═══════════════════════════════════════════════════════════════
            if ($product instanceof WC_Product) {
                $this->enrich($item, $product);
            }

            // ═══════════════════════════════════════════════════════════════
            // TOUTES LES CATÉGORIES.
            //
            // Le ciblage du sondage par catégorie en a besoin, catégories
            // parentes ou secondaires comprises : `category_id` n'en porte
            // qu'une, prise au hasard du premier terme.
            //
            // Lus sur `product_id`, qui désigne toujours le produit PARENT
            // d'une déclinaison : les catégories vivent là. Rien si le produit
            // a été supprimé depuis.
            // ═══════════════════════════════════════════════════════════════
            $category_ids = $this->category_ids($product_id);

            if ([] !== $category_ids) {
                $item['category_ids'] = $category_ids;
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * Identifiants de toutes les catégories d'un produit, en chaînes.
     *
     * @param int $product_id produit parent
     *
     * @return string[]
     */
    private function category_ids($product_id)
    {
        $terms = get_the_terms((int) $product_id, 'product_cat');

        if (!is_array($terms)) {
            return [];
        }

        $ids = [];

        foreach ($terms as $term) {
            if ($term instanceof WP_Term) {
                $ids[] = (string) $term->term_id;
            }
        }

        return array_slice(array_values(array_unique($ids)), 0, self::MAX_CATEGORY_IDS);
    }

    /**
     * Ajoute les informations de catalogue à un article.
     *
     * Quelques lectures de taxonomies par ligne : une commande compte rarement
     * plus de quelques lignes, et WordPress met les termes en cache. Le
     * réglage « envoyer le catalogue » permet de tout couper d'un coup si une
     * boutique à très gros paniers en souffrait.
     *
     * @param array<string, mixed> $item
     */
    private function enrich(array &$item, WC_Product $product)
    {
        // Pour une déclinaison, le catalogue (nom, catégories, marque, pages)
        // vit sur le produit PARENT ; la déclinaison n'a que ses attributs,
        // déjà transmis dans variant_label.
        $parent = $product->is_type('variation') ? wc_get_product($product->get_parent_id()) : $product;

        if (!$parent instanceof WC_Product) {
            return;
        }

        $parent_id = (int) $parent->get_id();

        // Le nom porté par la ligne de commande est celui du jour de l'achat,
        // attributs compris. Celui du produit est le nom nu et actuel : c'est
        // lui qu'il faut, la déclinaison étant déjà transmise à part.
        if ('' !== $parent->get_name()) {
            $item['name'] = $this->cut($parent->get_name(), 255);
        }

        $short = (string) $parent->get_short_description();

        if ('' !== $short) {
            $item['description'] = $this->cut(wp_strip_all_tags($short), 5000);
        }

        // Marque : la première taxonomie candidate qui porte un terme pour ce
        // produit. Voir brand_taxonomies().
        foreach (self::brand_taxonomies() as $taxonomy) {
            $terms = get_the_terms($parent_id, $taxonomy);

            if (is_array($terms) && isset($terms[0])) {
                $item['brand'] = $this->cut($terms[0]->name, 120);
                break;
            }
        }

        // Catégorie principale : WooCommerce n'a pas de « catégorie par
        // défaut » comme PrestaShop, on prend le premier terme rattaché.
        $categories = get_the_terms($parent_id, 'product_cat');

        if (is_array($categories) && isset($categories[0])) {
            $item['category_id'] = (string) $categories[0]->term_id;
            $item['category_name'] = $this->cut($categories[0]->name, 255);
        }

        $url = get_permalink($parent_id);

        if (is_string($url) && '' !== $url) {
            $item['product_url'] = $url;
        }

        $this->images($item, $parent);
        $this->seo_meta($item, $parent_id);
    }

    /**
     * Image principale et galerie.
     *
     * @param array<string, mixed> $item
     */
    private function images(array &$item, WC_Product $parent)
    {
        $ids = [];

        if ($parent->get_image_id()) {
            $ids[] = (int) $parent->get_image_id();
        }

        foreach ((array) $parent->get_gallery_image_ids() as $gallery_id) {
            $ids[] = (int) $gallery_id;
        }

        $urls = [];

        foreach (array_unique($ids) as $attachment_id) {
            // wp_get_attachment_image_url renvoie une URL ABSOLUE, ce que
            // l'API exige : une adresse relative ferait rejeter l'article
            // entier. Taille « large » plutôt que l'original : assez définie
            // pour un encart d'avis, sans faire télécharger un original de
            // 8 Mo à notre traitement d'images.
            $url = wp_get_attachment_image_url($attachment_id, 'large');

            if (is_string($url) && 0 === strpos($url, 'http')) {
                $urls[] = $url;
            }
        }

        if ([] === $urls) {
            return;
        }

        // La première est l'image mise en avant : c'est la « couverture ».
        $item['image_url'] = $urls[0];
        $item['images'] = array_slice($urls, 0, self::MAX_IMAGES);
    }

    /**
     * Méta-données de référencement, quand une extension SEO les fournit.
     *
     * WordPress n'a pas de meta title/description natifs : ces champs vivent
     * dans les extensions SEO. On lit les deux plus répandues (Yoast, Rank
     * Math) et on ignore les valeurs à gabarit (« %%title%% », « %sep% ») qui
     * ne sont pas résolues côté base — mieux vaut omettre que d'envoyer un
     * gabarit brut.
     *
     * @param array<string, mixed> $item
     * @param int                  $parent_id
     */
    private function seo_meta(array &$item, $parent_id)
    {
        $sources = [
            'meta_title' => ['_yoast_wpseo_title', 'rank_math_title'],
            'meta_description' => ['_yoast_wpseo_metadesc', 'rank_math_description'],
        ];

        foreach ($sources as $key => $meta_keys) {
            foreach ($meta_keys as $meta_key) {
                $value = get_post_meta($parent_id, $meta_key, true);

                if (is_string($value) && '' !== $value && false === strpos($value, '%')) {
                    $this->put($item, $key, $value, 'meta_title' === $key ? 255 : 500);
                    break;
                }
            }
        }
    }

    /**
     * Libellé lisible d'une déclinaison, ex. « Couleur : Bleu, Taille : M ».
     *
     * Deux sources, la plus fidèle d'abord : le produit-déclinaison s'il
     * existe encore (wc_get_formatted_variation compose le libellé avec les
     * noms d'attributs traduits), sinon les métadonnées de la ligne de
     * commande — figées au jour de l'achat, donc toujours disponibles même si
     * le produit a été supprimé.
     *
     * @param WC_Product|null $product
     *
     * @return string
     */
    private function variant_label(WC_Order_Item_Product $line, $product)
    {
        if ($product instanceof WC_Product && $product->is_type('variation')) {
            // flat=true : « Couleur : Bleu, Taille : M » plutôt qu'une liste
            // HTML <dl> — le libellé part dans un champ texte de l'API.
            $label = wc_get_formatted_variation($product, true, true, false);

            if (is_string($label) && '' !== $label) {
                return $this->cut($label, 255);
            }
        }

        $parts = [];

        foreach ($line->get_meta_data() as $meta) {
            $data = $meta->get_data();

            // Les métadonnées internes de WooCommerce commencent par « _ » :
            // ce ne sont pas des attributs de déclinaison.
            if (!isset($data['key'], $data['value']) || 0 === strpos($data['key'], '_') || !is_scalar($data['value'])) {
                continue;
            }

            $parts[] = wc_attribute_label($data['key']).' : '.$data['value'];
        }

        return $this->cut(implode(', ', $parts), 255);
    }

    /**
     * Contexte source : plateforme, plugin, boutique.
     *
     * `shop_id` est ce qui permet le multisite. Côté API, une boutique
     * inconnue CRÉE l'établissement au lieu d'échouer : un marchand qui ajoute
     * un site dans son réseau ne doit pas voir sa collecte s'arrêter sans
     * comprendre pourquoi.
     *
     * @param string $trigger
     *
     * @return array<string, string>
     */
    private function source($trigger)
    {
        $source = [
            'platform' => 'woocommerce',
            'platform_version' => defined('WC_VERSION') ? WC_VERSION : 'unknown',
            'plugin_version' => HENRIGR_VERSION,
            'trigger' => $this->cut($trigger, 100),
            'shop_id' => (string) HENRIGR_Settings::shop_id(),
            // Voir HENRIGR_Settings::install_uid() : c'est ce champ, et non
            // `shop_id`, qui distingue deux WordPress d'un même marchand.
            'shop_uid' => HENRIGR_Settings::shop_uid(),
            'shop_name' => $this->cut(get_bloginfo('name'), 255),
        ];

        // Le fuseau réglé dans WordPress (Réglages > Général) : la plateforme
        // s'en sert pour l'heure des envois et des écrans, sauf si le marchand
        // en a choisi un autre. Envoyé UNE fois — avec la première commande
        // après le raccordement — puis seulement s'il change. Un réglage en
        // décalage (« UTC+2 ») donne « +02:00 », que la plateforme ignore.
        // C'est la file qui le note comme transmis, quand la charge y entre :
        // voir HENRIGR_Queue::push().
        $fuseau = $this->cut(wp_timezone_string(), 64);

        if ('' !== $fuseau && $fuseau !== (string) HENRIGR_Settings::get(HENRIGR_Settings::TIMEZONE_SENT)) {
            $source['timezone'] = $fuseau;
        }

        return $source;
    }

    /**
     * Date de l'expérience vécue.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * LA DATE D'ACHÈVEMENT, PAS CELLE DE CRÉATION — ET C'EST UN REVIREMENT.
     *
     * Ce module prenait la date de création de la commande, au motif que la
     * norme entend par « expérience » le moment de l'achat. Le contrat de
     * notre propre API dit le contraire, explicitement : « c'est la date de
     * LIVRAISON ou de CONSOMMATION, pas la date de commande. Un colis commandé
     * le 1er et livré le 6 doit porter le 6. »
     *
     * Ce n'est pas une querelle de définition : c'est de cette date que la
     * plateforme fait courir le délai d'attente choisi par le marchand. Ancrée
     * sur l'achat, elle consommait ce délai pendant le transport, et le client
     * recevait sa demande d'avis le jour même de la livraison. Le réglage des
     * statuts déclencheurs ne décidait alors que du moment de la transmission.
     *
     * `date_completed` est posée par WooCommerce au passage en « terminée »,
     * c'est-à-dire au moment que le marchand a choisi comme déclencheur.
     * Repli sur la date de création quand elle manque — commande reprise a
     * posteriori, statut forcé en base : une date approchée vaut mieux qu'une
     * commande écartée.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @return string ISO 8601, fuseau de la boutique
     */
    private function experienced_at(WC_Order $order, $trigger = 'import')
    {
        // Envoi en direct : la commande atteint le statut déclencheur
        // maintenant. date_completed n'existe que pour « terminée » ; pour un
        // autre statut déclencheur, le repli sur la création datait
        // l'expérience du jour de l'achat (voir le module PrestaShop 1.0.33).
        if ('import' !== $trigger) {
            return gmdate('c');
        }

        $date = $order->get_date_completed();

        if (!$date instanceof WC_DateTime) {
            $date = $order->get_date_created();
        }

        // WC_DateTime étend DateTime : format('c') donne l'ISO 8601 complet,
        // décalage horaire compris.
        return $date instanceof WC_DateTime ? $date->format('c') : gmdate('c');
    }

    /**
     * Langue probable de l'acheteur, en code à deux lettres.
     *
     * @param WC_Order $order
     *
     * @return string
     */
    private function locale($order)
    {
        $locale = '';
        $user_id = (int) $order->get_customer_id();

        if ($user_id > 0) {
            // Préférence « Langue » du profil WordPress. Vide signifie
            // « langue du site », d'où le repli plus bas.
            $locale = (string) get_user_meta($user_id, 'locale', true);
        }

        if ('' === $locale) {
            $locale = (string) get_locale();
        }

        return strtolower(substr($locale, 0, 2));
    }

    /**
     * Numéro de téléphone au format accepté par l'API.
     *
     * @param string $raw
     *
     * @return string
     */
    private function normalize_phone($raw)
    {
        $cleaned = preg_replace('/[^\d+]/', '', (string) $raw);

        if (null === $cleaned || strlen($cleaned) < 6 || strlen($cleaned) > 32) {
            return '';
        }

        return $cleaned;
    }

    /**
     * Première valeur non vide entre livraison et facturation.
     *
     * @return string
     */
    private function shipping_first($shipping, $billing)
    {
        $shipping = trim((string) $shipping);

        return '' !== $shipping ? $shipping : trim((string) $billing);
    }

    /**
     * Ajoute une clé si la valeur est utilisable, en la tronquant.
     *
     * CHAMP VIDE = CLÉ OMISE, jamais une chaîne vide : poser une chaîne vide
     * fait échouer les contraintes de longueur minimale côté API sur des
     * champs pourtant facultatifs — un piège qui coûte des heures à
     * diagnostiquer.
     *
     * @param array<string, mixed> $target
     * @param string               $key
     * @param int                  $max
     */
    private function put(array &$target, $key, $value, $max)
    {
        if (null === $value || false === $value) {
            return;
        }

        $string = trim((string) $value);

        if ('' === $string) {
            return;
        }

        $target[$key] = $this->cut($string, $max);
    }

    /**
     * Troncature multi-octets : couper un accent en deux produirait un JSON
     * invalide, donc une signature juste sur un corps que l'API refuse.
     *
     * @param string $value
     * @param int    $max
     *
     * @return string
     */
    /**
     * Un changement de statut, à transmettre tel quel.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * CHAQUE STATUT PART, PAS SEULEMENT CELUI QUI DÉCLENCHE LA DEMANDE D'AVIS.
     *
     * La commande n'est transmise qu'une fois ; l'expédition d'une commande
     * transmise au paiement, ou la livraison qu'une extension de suivi
     * constate plus tard, ne nous parvenaient jamais. Aucune donnée
     * personnelle : le numéro de commande, le statut, l'heure.
     *
     * WOOCOMMERCE N'A NI « EXPÉDIÉE » NI « LIVRÉE » EN STANDARD. « Terminée »
     * y signifie « traitée et partie » : c'est l'expédition. Les extensions de
     * suivi les plus répandues (Advanced Shipment Tracking et ses cousines)
     * ajoutent « shipped » et « delivered » : on les reconnaît à leur nom.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @param string $status_slug sans préfixe « wc- »
     * @param string $status_label
     *
     * @return array<string, mixed>
     */
    public function status_event(WC_Order $order, $status_slug, $status_label)
    {
        $slug = strtolower((string) $status_slug);

        // Un nom qui CONTIENT « ship » ou « deliver » n'est pas une expédition
        // pour autant : « not-shipped », « delivery-failed », « return-shipped »
        // étaient comptés comme partis ou livrés. Les états négatifs connus des
        // extensions de suivi sont écartés avant la reconnaissance par le nom.
        $negatif = 1 === preg_match('/(^|-)(not|non|no|un|fail|failed|echec|refus|return|retour|cancel|annul|pending|attente|wait|delay|retard|exception|lost|perdu)(-|$)|fail|echec|exception|await|attente|unship|undeliver|ready-to-ship|to-ship|a-expedier/', $slug);

        $payload = [
            // Lu et retiré par la file : voir HENRIGR_Queue::flush().
            '_endpoint' => HENRIGR_Queue::STATUS_ENDPOINT,
            'external_order_id' => (string) $order->get_id(),
            'occurred_at' => (new DateTime('now', wp_timezone()))->format('c'),
            'status_id' => $this->cut($slug, 20),
            'shipped' => in_array($slug, ['completed', 'shipped', 'partial-shipped'], true)
                || (!$negatif && (false !== strpos($slug, 'ship') || false !== strpos($slug, 'expedi')
                    || 1 === preg_match('/out-for|transit|en-route/', $slug))),
            // « En cours de livraison » est parti, pas arrivé.
            'delivered' => !$negatif && 1 !== preg_match('/out-for|en-cours|transit|en-route/', $slug)
                && (false !== strpos($slug, 'deliver') || false !== strpos($slug, 'livr')),
        ];

        // « Livrée » vaut aussi expédiée : une boutique qui saute l'étape ne
        // doit pas laisser la commande sans date de départ.
        $payload['shipped'] = $payload['shipped'] || $payload['delivered'];

        $this->put($payload, 'status_label', $status_label, 120);
        $this->put($payload, 'carrier', $order->get_shipping_method(), 120);

        return $payload;
    }

    /**
     * La commande, vue par le sondage d'attribution.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * UN AUTRE MESSAGE QUE LA COMMANDE D'AVIS, ET UN AUTRE MOMENT.
     *
     * La commande d'avis part au statut déclencheur, parfois des jours après
     * l'achat, et seulement si elle y arrive. Le sondage doit connaître chaque
     * commande dès l'achat : c'est à elle que se rapporte la réponse donnée
     * sur la page de confirmation.
     *
     * NI NOM, NI TÉLÉPHONE, NI ADRESSE, NI ARTICLES. L'email voyage pour être
     * haché par la plateforme — avec le même poivre que les avis — et n'y est
     * jamais conservé.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @param string $trigger     ce qui a déclenché l'envoi
     * @param string $status_slug état au moment de l'envoi, sans préfixe « wc- »
     *
     * @return array<string, mixed>
     */
    public function survey_snapshot(WC_Order $order, $trigger, $status_slug = '')
    {
        $cree = $order->get_date_created();

        $payload = [
            // Lu et retiré par la file : voir HENRIGR_Queue::flush().
            '_endpoint' => HENRIGR_Queue::SURVEY_ENDPOINT,
            'external_order_id' => (string) $order->get_id(),
            'ordered_at' => $cree instanceof WC_DateTime ? $cree->format('c') : gmdate('c'),
            'amount' => number_format((float) $order->get_total(), 2, '.', ''),
            'currency' => (string) $order->get_currency(),
            'discount_total' => number_format((float) $order->get_discount_total(), 2, '.', ''),
            'refunded_total' => number_format((float) $order->get_total_refunded(), 2, '.', ''),
            'coupon_codes' => array_values(array_slice(array_map('strval', $order->get_coupon_codes()), 0, 20)),
            'customer' => $this->survey_customer($order),
            'source' => $this->source($trigger),
        ];

        $this->put($payload, 'status_id', $status_slug, 60);

        $attribution = $this->attribution($order);

        if ([] !== $attribution) {
            $payload['attribution'] = $attribution;
        }

        // Produits, catégories et marques : le ciblage du sondage se décide à
        // l'affichage de la page de remerciement, bien avant que la commande
        // d'avis ne parte. ENVELOPPÉ À PART : un échec ne retire que ces
        // trois champs, la commande part quand même.
        try {
            foreach ($this->survey_targeting($order) as $cle => $valeur) {
                $payload[$cle] = $valeur;
            }
        } catch (Throwable $e) {
            // Silencieux : le sondage reste utile sans ciblage.
        }

        return $payload;
    }

    /**
     * Produits parents, toutes leurs catégories et leurs marques, à plat.
     *
     * INDÉPENDANT DU RÉGLAGE « ENVOYER LE CATALOGUE » : des identifiants et des
     * noms de marque, déjà publics sur la fiche produit, sans rien du client.
     * Chaque champ est omis s'il est vide.
     *
     * @return array<string, string[]>
     */
    private function survey_targeting(WC_Order $order)
    {
        $produits = [];

        foreach ($order->get_items('line_item') as $line) {
            if ($line instanceof WC_Order_Item_Product && (int) $line->get_product_id() > 0) {
                $produits[(string) (int) $line->get_product_id()] = true;
            }
        }

        $produits = array_slice(array_keys($produits), 0, 100);
        $produits = array_map('strval', $produits);
        $categories = [];
        $marques = [];
        $taxonomies = self::brand_taxonomies();

        foreach ($produits as $id) {
            foreach ($this->category_ids((int) $id) as $categorie) {
                $categories[$categorie] = true;
            }

            // Même règle que enrich() : la première taxonomie qui porte un
            // terme pour ce produit, et son premier terme.
            foreach ($taxonomies as $taxonomy) {
                $terms = get_the_terms((int) $id, $taxonomy);

                if (is_array($terms) && isset($terms[0])) {
                    $nom = $this->cut($terms[0]->name, 120);

                    if ('' !== $nom) {
                        $marques[$nom] = true;
                    }
                    break;
                }
            }
        }

        $sortie = [];
        $listes = [
            'product_ids' => $produits,
            'category_ids' => array_slice(array_map('strval', array_keys($categories)), 0, 200),
            'brands' => array_slice(array_map('strval', array_keys($marques)), 0, 50),
        ];

        foreach ($listes as $cle => $liste) {
            if ([] !== $liste) {
                $sortie[$cle] = $liste;
            }
        }

        return $sortie;
    }

    /**
     * Rang de cette commande chez ce client : 1 pour un nouveau client.
     *
     * COMPTÉ SUR L'ADRESSE DE FACTURATION, PAS SUR LE COMPTE. Un client qui
     * commande deux fois sans créer de compte reste un client qui revient ; et
     * `billing_email` est un critère que wc_get_orders sait appliquer avec ou
     * sans HPOS.
     *
     * Seules les commandes abouties comptent — payées, en attente de virement
     * ou déjà terminées — et jamais celles passées après celle-ci. Le compte
     * s'arrête à cent : au-delà, la distinction ne sert plus à rien.
     *
     * @return int
     */
    public function customer_order_count(WC_Order $order)
    {
        $email = (string) $order->get_billing_email();
        $cree = $order->get_date_created();

        if ('' === $email || !$cree instanceof WC_DateTime) {
            return 1;
        }

        $statuts = function_exists('wc_get_is_paid_statuses') ? wc_get_is_paid_statuses() : ['processing', 'completed'];
        $statuts[] = 'on-hold';

        $ids = wc_get_orders([
            'billing_email' => $email,
            'status' => array_unique($statuts),
            'date_created' => '<='.$cree->getTimestamp(),
            'type' => 'shop_order',
            'return' => 'ids',
            'limit' => 100,
        ]);

        $ids = is_array($ids) ? array_map('intval', $ids) : [];

        // La commande en cours compte toujours, même si son statut n'est pas
        // encore dans la liste au moment de l'appel.
        if (!in_array((int) $order->get_id(), $ids, true)) {
            $ids[] = (int) $order->get_id();
        }

        return max(1, count($ids));
    }

    /**
     * @return array<string, mixed>
     */
    private function survey_customer(WC_Order $order)
    {
        $client = [
            'order_count' => $this->customer_order_count($order),
            'is_guest' => 0 === (int) $order->get_customer_id(),
        ];

        $this->put($client, 'email', $order->get_billing_email(), 255);

        // Le téléphone, pour la relance du sondage par SMS — seulement si le
        // marchand l'a activée sur la plateforme (payante, désactivée par
        // défaut). Même source que pour la commande d'avis.
        $phone = $this->normalize_phone($this->shipping_first($order->get_shipping_phone(), $order->get_billing_phone()));

        if ('' !== $phone) {
            $client['phone'] = $phone;
        }

        $pays = strtoupper((string) ($order->get_shipping_country() ?: $order->get_billing_country()));

        if (2 === strlen($pays)) {
            $client['country'] = $pays;
        }

        $locale = $this->locale($order);

        if (in_array($locale, HENRIGR_Settings::SUPPORTED_LOCALES, true)) {
            $client['locale'] = $locale;
        }

        return $client;
    }

    /**
     * L'attribution que WooCommerce a mesurée lui-même.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * ORDER ATTRIBUTION, NATIVE DEPUIS WOOCOMMERCE 8.5 ET ACTIVE PAR DÉFAUT.
     *
     * Modèle du dernier clic : la visite qui a précédé l'achat, pas la
     * découverte. C'est justement ce qui la rend utile au sondage — le client
     * déclare comment il nous a connus, la boutique dit par où il est revenu,
     * et l'écart entre les deux est ce que le marchand ne voit nulle part
     * ailleurs.
     *
     * Rien si le marchand l'a désactivée, ou si un pare-feu applicatif bloque
     * ses cookies : le bloc est alors omis, et la commande reste utile.
     * ═══════════════════════════════════════════════════════════════════════
     *
     * @return array<string, mixed>
     */
    private function attribution(WC_Order $order)
    {
        $sortie = [];
        $textes = [
            'source_type' => 40,
            'referrer' => 500,
            'utm_source' => 150,
            'utm_medium' => 150,
            'utm_campaign' => 150,
            'utm_content' => 150,
            'utm_term' => 150,
            'utm_source_platform' => 150,
            'utm_creative_format' => 150,
            'utm_marketing_tactic' => 150,
            'device_type' => 20,
        ];

        foreach ($textes as $cle => $max) {
            $this->put($sortie, $cle, $order->get_meta('_wc_order_attribution_'.$cle), $max);
        }

        foreach (['session_pages', 'session_count'] as $cle) {
            $valeur = $order->get_meta('_wc_order_attribution_'.$cle);

            if (is_numeric($valeur)) {
                $sortie[$cle] = max(0, min(100000, (int) $valeur));
            }
        }

        return $sortie;
    }

    /**
     * Commande, expédition et transporteur, d'après la commande elle-même.
     *
     * WooCommerce ne garde pas d'historique des statuts : l'expédition est la
     * date de passage en « terminée » quand elle existe. La livraison ne se
     * lit nulle part — elle n'arrive que par un changement de statut.
     *
     * @return array<string, string>
     */
    private function journey(WC_Order $order)
    {
        $sortie = [];
        $commande = $order->get_date_created();
        $terminee = $order->get_date_completed();

        if ($commande instanceof WC_DateTime) {
            $sortie['ordered_at'] = $commande->format('c');
        }

        if ($terminee instanceof WC_DateTime) {
            $sortie['shipped_at'] = $terminee->format('c');
        }

        $this->put($sortie, 'carrier', $order->get_shipping_method(), 120);

        return $sortie;
    }

    private function cut($value, $max)
    {
        return mb_substr(trim((string) $value), 0, $max);
    }
}

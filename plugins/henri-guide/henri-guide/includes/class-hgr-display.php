<?php

/**
 * Affichage des avis sur la boutique.
 *
 * AUCUN BALISAGE DE NOTE ICI, ET C'EST VOLONTAIRE. Le plugin pose des éléments
 * personnalisés (<avis-score>, <avis-liste>, <avis-carrousel>) que le script
 * servi depuis notre domaine rend dans un shadow DOM : le thème de la boutique
 * ne peut ni les déformer, ni en hériter. C'est ce qui permet au même plugin
 * de fonctionner sur Storefront comme sur un thème acheté.
 *
 * Les données structurées (schema.org) sont émises par notre serveur sur la
 * page publique du marchand, pas ici : une note dupliquée sur deux domaines
 * fait rejeter les deux par Google.
 *
 * TOUT RENDU EST ENVELOPPÉ : une erreur dans un bloc d'avis renvoie une chaîne
 * vide, jamais une page cassée. Leçon payée cher sur PrestaShop, où une classe
 * mal qualifiée dans un hook d'affichage a éteint TOUTES les fiches produit
 * d'une boutique de recette. Un plugin d'avis n'a aucune raison d'avoir ce
 * pouvoir.
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Display
{
    /** Identifiant du script du widget dans le registre de WordPress. */
    public const SCRIPT_HANDLE = 'henrigr-widget';

    /** Identifiant de la feuille de style de l'encart de confirmation. */
    public const CONFIRMATION_STYLE_HANDLE = 'henrigr-confirmation';

    /** @var bool Le bloc d'accueil ne doit être injecté qu'une fois par page. */
    private static $home_rendered = false;

    /** @var array<int, true> Produits dont la note de fiche est déjà posée dans la page. */
    private static $fiche_posee = [];

    /**
     * Branche tous les points d'affichage.
     *
     * PETIT GUIDE DES HOOKS WOOCOMMERCE UTILISÉS, pour qui connaît WordPress
     * mais pas WooCommerce. Les gabarits de WooCommerce ne s'éditent pas : ils
     * déclenchent des actions à des emplacements convenus, et les extensions
     * s'y accrochent avec une priorité qui détermine l'ordre vertical.
     */
    public static function register()
    {
        // Chargement du script — hook WordPress standard, front uniquement.
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_widget_script']);
        add_filter('script_loader_tag', [__CLASS__, 'repli_script'], 10, 3);

        // Design et note de la boutique, une fois dans l'en-tête (1.0.45).
        add_action('wp_head', [__CLASS__, 'page_data'], 5);

        // La pastille flottante, en pied de page de TOUTES les pages du site —
        // y compris celles qui ne portent aucun bloc d'avis. Voir floating_badge().
        add_action('wp_footer', [__CLASS__, 'floating_badge'], 20);

        // `woocommerce_single_product_summary` : la colonne de droite de la
        // fiche produit. WooCommerce y accroche ses propres blocs à des
        // priorités documentées : 5 = titre, 10 = note native, 10 = prix,
        // 20 = extrait, 30 = bouton d'ajout au panier, 40 = métadonnées.
        //
        // ═══════════════════════════════════════════════════════════════════
        // DEUX EMPLACEMENTS, RÉGLÉS DEPUIS L'ESPACE MARCHAND.
        //
        // Priorité 15 : sous le prix, là où l'œil cherche une note après avoir
        // lu le montant. Priorité 6 : entre le titre et le prix, comme le font
        // les marques qui vendent au détail — le visiteur lit le nom, voit les
        // étoiles, et décide de descendre jusqu'au prix.
        //
        // Le réglage vit sur la plateforme, pas ici : un marchand équipé de
        // WooCommerce ET de PrestaShop le saisirait sinon deux fois, et rien
        // ne garantirait qu'ils concordent.
        // ═══════════════════════════════════════════════════════════════════
        $priorite = 'titre' === HENRIGR_Settings::display('score_emplacement', 'prix') ? 6 : 15;

        add_action('woocommerce_single_product_summary', [__CLASS__, 'product_score'], $priorite);

        // ═══════════════════════════════════════════════════════════════════
        // FICHE EN GABARIT DE BLOCS : LA NOTE SUIT LE BLOC PRIX (ou le titre).
        //
        // Avec un thème « blocs » (Twenty Twenty-Three et suivants), la fiche
        // n'est plus un gabarit PHP : WooCommerce y rejoue ses hooks par une
        // couche de compatibilité. En WooCommerce 8.0, celle-ci déclenche
        // `woocommerce_single_product_summary` AVANT LE PREMIER BLOC de la
        // page : la note s'affichait tout en haut, au-dessus du fil d'Ariane
        // (banc multi-versions du 27/10/2026, WP 6.2 / WC 8.0.5, constat W2).
        // Sur ces gabarits, la note est accrochée au bloc lui-même, quelle
        // que soit la version de WooCommerce. Voir fiche_en_blocs().
        // ═══════════════════════════════════════════════════════════════════
        add_filter('render_block', [__CLASS__, 'block_score'], 10, 3);

        // `woocommerce_after_shop_loop_item_title` : dans chaque vignette des
        // pages boutique/catégorie, sous le titre du produit. WooCommerce y
        // met sa note (priorité 5) et son prix (10). C'est en liste, au moment
        // de choisir, que la note pèse le plus sur la décision — les
        // extensions qui ne l'affichent qu'en fiche passent à côté de
        // l'essentiel.
        add_action('woocommerce_after_shop_loop_item_title', [__CLASS__, 'loop_score'], 6);

        // `woocommerce_product_tabs` : FILTRE (pas action) qui reçoit le
        // tableau des onglets de la fiche produit (description, informations
        // complémentaires, avis natifs) et rend le tableau modifié. On y
        // ajoute notre onglet et on y retire, le cas échéant, l'onglet d'avis
        // natif — même endroit, même filtre, décision cohérente.
        add_filter('woocommerce_product_tabs', [__CLASS__, 'product_tabs'], 98);

        // `comments_open` : filtre WordPress générique. Les avis natifs de
        // WooCommerce SONT des commentaires WordPress ; fermer les
        // commentaires sur les produits ferme donc le formulaire d'avis natif
        // partout où un thème l'afficherait en dehors de l'onglet.
        add_filter('comments_open', [__CLASS__, 'maybe_close_native_reviews'], 20, 2);

        // `woocommerce_thankyou` : le bas de la page de confirmation de
        // commande (« order received »). Tire une fois, avec l'identifiant de
        // la commande. C'est ici qu'on annonce l'email d'invitation — un
        // email attendu est ouvert, un email surprise est signalé comme
        // indésirable, au détriment de tous les marchands puisque
        // l'expédition est mutualisée.
        add_action('woocommerce_thankyou', [__CLASS__, 'order_confirmation_notice']);

        // Bloc d'accueil : WordPress n'offre aucun hook de thème universel
        // pour « le milieu de la page d'accueil » — chaque thème a les siens,
        // ou aucun. Le point d'entrée le moins intrusif qui existe PARTOUT est
        // le filtre `the_content` : on ajoute le bloc à la fin du contenu de
        // la page d'accueil, sans toucher au thème ni présumer de sa
        // structure. Le shortcode [henri_guide_avis] reste la voie royale pour
        // un placement au millimètre.
        add_filter('the_content', [__CLASS__, 'append_home_block']);

        add_shortcode('henri_guide_avis', [__CLASS__, 'shortcode']);
    }

    /**
     * Le plugin a-t-il de quoi afficher quelque chose ?
     *
     * @return bool
     */
    private static function can_display()
    {
        // Trois jours sans réponse de la plateforme, ou compte qui n'affiche
        // plus rien : aucun widget (décision du client, 02/11/2026).
        return '' !== HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG) && !HENRIGR_Settings::affichage_perime();
    }

    /**
     * Design et note de la boutique, écrits une fois dans l'en-tête de page.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * LE VISITEUR N'APPELLE PLUS LA PLATEFORME (1.0.45).
     *
     * avis.js v2 lit cette balise au lieu de demander /display et /score à
     * chaque page vue. Mêmes données, même forme que ces deux réponses : le
     * plugin les tient à jour à chaque signal de la plateforme et au contrôle
     * quotidien (HENRIGR_Affichage).
     *
     * Rien n'est écrit tant que le plugin n'a rien reçu : le script chargé est
     * alors la v1, qui va chercher ses données comme avant.
     *
     * « < », « > » et « & » écrits en \u003C… : une valeur du marchand (titre
     * du bandeau) ne peut pas fermer la balise.
     * ═══════════════════════════════════════════════════════════════════════
     */
    public static function page_data()
    {
        echo self::donnees_page(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON échappé par wp_json_encode (JSON_HEX_TAG).
    }

    /** La balise de données, ou une chaîne vide. */
    public static function donnees_page(): string
    {
        if (!self::can_display()) {
            return '';
        }

        $design = HENRIGR_Settings::design();
        $score = HENRIGR_Settings::shop_score();

        if ([] === $design || [] === $score) {
            return '';
        }

        // Relais de la boutique (1.0.48) : avis.js v2 y demande badge, avis,
        // photos et police ; `g`, l'empreinte de contenu de la boutique,
        // change dès que quelque chose change.
        $donnees = ['display' => $design, 'score' => $score];
        $relais = HENRIGR_Relais::url();

        if ('' !== $relais) {
            $donnees['relais'] = $relais;
            $donnees['g'] = (string) HENRIGR_Settings::get(HENRIGR_Settings::CONTENUS_BOUTIQUE, '');
        }

        $json = wp_json_encode(
            $donnees,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        // wp_get_inline_script_tag (1.0.51, relecture wordpress.org) : même
        // balise, mais une extension de politique de sécurité peut y poser son
        // attribut nonce.
        return false === $json ? '' : wp_get_inline_script_tag($json, ['type' => 'application/json', 'id' => 'henri-donnees']);
    }

    /**
     * Note d'un produit à écrire sur sa balise (data-henri), pour qu'avis.js
     * v2 ne la demande pas. Vide avant la fin de la première recopie : le
     * widget la cherche alors lui-même.
     */
    private static function donnees_produit(int $product_id): string
    {
        if ($product_id <= 0 || '1' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_READY, '0') || [] === HENRIGR_Settings::design()) {
            return '';
        }

        $note = HENRIGR_Rated_Products::note($product_id);
        $json = null === $note ? false : wp_json_encode($note);

        return false === $json ? '' : ' data-henri="'.esc_attr($json).'"';
    }

    /**
     * Charge le script du widget.
     *
     * SERVI DEPUIS NOTRE DOMAINE, PAS COPIÉ DANS LE PLUGIN. Un widget embarqué
     * fige sa version chez chaque marchand : corriger un défaut d'affichage
     * imposerait de publier une mise à jour et d'attendre que des centaines de
     * boutiques l'installent. Servi depuis chez nous, le correctif est
     * immédiat et universel. Le script déduit l'adresse de l'API de sa propre
     * URL — rien à configurer.
     *
     * Chargé sur TOUTES les pages front, pas seulement celles où nos hooks
     * posent un bloc : un marchand qui écrit lui-même une balise <avis-liste>
     * dans un widget de pied de page doit la voir fonctionner.
     */
    public static function enqueue_widget_script()
    {
        self::enqueue_confirmation_style();

        if (!self::can_display()) {
            return;
        }

        // 1.0.50 : servi par le relais de la boutique quand c'est possible
        // (HENRIGR_Settings::script_relais), henri.guide sinon.
        $relais = HENRIGR_Settings::script_relais();

        // Pas de numéro de version : il ajouterait un ?ver= qui casserait
        // la stratégie de cache de notre CDN. Le script gère ses propres
        // versions : son adresse porte déjà la sienne (`v=`, 8 caractères).
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- version déjà dans l'adresse (v=)
        wp_enqueue_script( // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- idem
            self::SCRIPT_HANDLE,
            '' !== $relais ? $relais : HENRIGR_Settings::script_widget(),
            [],
            null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- version déjà dans l'adresse (v=)
            // WordPress 6.3+ : en pied de page ET différé — le rendu de la
            // boutique n'attend jamais notre serveur. Sur un 6.2, le tableau
            // est traité comme un booléen vrai : le script part en pied de
            // page sans defer, dégradation acceptable.
            ['in_footer' => true, 'strategy' => 'defer']
        );
    }

    /**
     * Script servi par le relais (1.0.50) : s'il ne se charge pas (API REST
     * bloquée par une extension de sécurité, par exemple), le navigateur
     * charge le même script à son adresse exacte chez henri.guide. Le relais
     * renvoie lui-même vers cette adresse quand il n'a pas de copie.
     *
     * @param string $balise
     * @param string $poignee
     * @param string $adresse
     */
    public static function repli_script($balise, $poignee, $adresse): string
    {
        $balise = (string) $balise;

        if (self::SCRIPT_HANDLE !== $poignee || false === strpos((string) $adresse, 'r=script')) {
            return $balise;
        }

        $secours = HENRIGR_Settings::script_widget();

        if (!preg_match(HENRIGR_Settings::SCRIPT_V2, $secours)) {
            return $balise;
        }

        $repli = "this.onerror=null;var s=document.createElement('script');s.src='".$secours."';s.defer=true;document.head.appendChild(s);";

        return preg_replace('/<script\b/', '<script onerror="'.esc_attr($repli).'"', $balise, 1) ?? $balise;
    }

    /**
     * La pastille flottante — posée ici, réglée sur la plateforme.
     *
     * ═══════════════════════════════════════════════════════════════════════
     * ELLE N'ÉTAIT POSÉE NULLE PART. Le composant existait, l'écran de réglages
     * de l'espace marchand existait, et aucun des deux modules n'écrivait la
     * balise : un marchand pouvait cocher « pastille flottante » sans que rien
     * n'apparaisse jamais sur sa boutique.
     *
     * AUCUN RÉGLAGE CÔTÉ EXTENSION, ET C'EST VOULU. Affichage, côté, décalage
     * et seuil vivent dans l'espace marchand : ce sont les mêmes pour toutes
     * les boutiques d'un compte, et les dupliquer dans chaque back-office
     * créerait deux vérités qui divergeraient. La balise est inerte tant que le
     * réglage est éteint — le composant interroge la plateforme avant de
     * dessiner quoi que ce soit.
     * ═══════════════════════════════════════════════════════════════════════
     */
    public static function floating_badge()
    {
        // Édition wordpress.org (1.0.52) : rien, ni balise ni lien, tant que
        // le marchand ne les a pas allumés (règle 10, voir SHOW_BADGES). Sans
        // la balise, le script ne dessine ni pastille ni badge.
        if (!self::can_display() || !HENRIGR_Settings::badges_permis()) {
            return;
        }

        $merchant = (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG);

        if ('' === $merchant) {
            return;
        }

        // Même dérivation que le rendu des blocs, quelques lignes plus bas :
        // « fr_FR » devient « fr ».
        $langue = strtolower(substr((string) get_locale(), 0, 2));

        // LE BADGE EST POSÉ ICI AUSSI, et son style vient du compte. Il ne
        // s'affiche que si le marchand l'a demandé dans son espace : la balise
        // est inerte tant que le réglage est éteint. Comme la pastille, aucun
        // réglage côté extension — un seul endroit décide.
        // ═══════════════════════════════════════════════════════════════════
        // LE LIEN VERS LA FICHE EST ÉCRIT ICI, DANS LA PAGE (1.0.44).
        //
        // Il était fabriqué par le script : invisible pour un moteur qui
        // n'exécute pas le JavaScript. Écrit par l'extension, il figure dans le
        // HTML envoyé, et le script le reprend comme zone cliquable de la
        // pastille et du bandeau, sans en créer un second.
        //
        // SEULEMENT SI L'ÉLÉMENT EST ALLUMÉ dans la copie des réglages : un lien
        // pour un élément éteint serait un lien que personne ne voit. Le script
        // le retire de toute façon s'il ne dessine rien (seuil d'avis non
        // atteint, réglage changé depuis la dernière copie). Jamais sur les
        // widgets d'avis.
        // ═══════════════════════════════════════════════════════════════════
        // Échappé une seconde fois à la sortie (1.0.51, relecture
        // wordpress.org) : rien d'autre qu'un lien ne peut passer.
        $fiche = self::profile_link($langue);
        $permis = ['a' => ['href' => true, 'target' => true, 'rel' => true]];
        $pied = true === HENRIGR_Settings::display('badge_pied', false);
        $flottant = true === HENRIGR_Settings::display('badge_flottant', false)
            || true === HENRIGR_Settings::display('badge_flottant_mobile', false);

        printf(
            '<avis-badge marchand="%1$s" langue="%2$s">%3$s</avis-badge>'
            .'<avis-flottant marchand="%1$s" langue="%2$s">%4$s</avis-flottant>',
            esc_attr($merchant),
            esc_attr($langue),
            wp_kses($pied ? $fiche : '', $permis),
            wp_kses($flottant ? $fiche : '', $permis)
        );
    }

    /**
     * Lien vers la fiche publique du marchand, dans la langue du site.
     *
     * @param string $langue code ISO à deux lettres
     *
     * @return string balise <a> échappée, ou chaîne vide sans adresse de fiche
     */
    private static function profile_link($langue)
    {
        $url = (string) HENRIGR_Settings::profile_url();

        if ('' === $url) {
            return '';
        }

        // Le français est à la racine du site ; six langues ont leur préfixe.
        if (in_array($langue, ['en', 'de', 'es', 'it', 'nl', 'pt'], true)) {
            $url = (string) preg_replace('#/m/#', '/'.$langue.'/m/', $url, 1);
        }

        return '<a href="'.esc_url($url).'" target="_blank" rel="noopener">Le Guide Henri</a>';
    }

    /**
     * Charge la feuille de style de l'encart de confirmation.
     *
     * DÉCLARÉE DEPUIS `wp_enqueue_scripts`, PAS DEPUIS LE HOOK QUI REND
     * L'ENCART. `woocommerce_thankyou` tire bien après `wp_head` : une feuille
     * déclarée là part en pied de page, donc après que la page a déjà été
     * peinte — l'encart apparaît une fraction de seconde sans son habillage.
     *
     * Chargée sur la seule page de confirmation, et seulement si la boutique
     * est raccordée : c'est la seule page qui affiche l'encart, et une feuille
     * servie partout pour quelques règles utilisées une fois par commande est
     * un mauvais échange.
     *
     * Les deux conditionnelles sont testées AVANT d'être appelées : ce hook
     * tire sur toutes les pages front, y compris sur un site où WooCommerce
     * vient d'être désactivé, et un appel à une fonction absente y renverrait
     * une erreur fatale au lieu d'une page sans encart.
     */
    public static function enqueue_confirmation_style()
    {
        if (!HENRIGR_Settings::is_paired()) {
            return;
        }

        if (!function_exists('is_order_received_page') || !is_order_received_page()) {
            return;
        }

        wp_enqueue_style(
            self::CONFIRMATION_STYLE_HANDLE,
            HENRIGR_PLUGIN_URL.'assets/confirmation.css',
            [],
            HENRIGR_VERSION
        );
    }

    /**
     * Rend un des blocs d'avis, sans jamais pouvoir casser la page.
     *
     * @param string $type       score | liste | carrousel | accueil | confirmation
     * @param int    $product_id 0 pour un bloc marchand (toute la boutique)
     *
     * @return string HTML, ou chaîne vide en cas de doute
     */
    public static function render($type, $product_id = 0)
    {
        try {
            return self::build_markup($type, (int) $product_id);
        } catch (Throwable $e) {
            // La trace part dans le journal PHP, où le support saura la lire ;
            // le visiteur, lui, voit une page intacte sans bloc d'avis.
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('henri-guide-reviews: rendu « '.$type.' » impossible — '.$e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- trace de dépannage, seulement avec WP_DEBUG
            }

            return '';
        }
    }

    /**
     * Compose le balisage d'un bloc.
     *
     * @param string $type
     * @param int    $product_id
     *
     * @return string
     */
    private static function build_markup($type, $product_id)
    {
        if (!self::can_display()) {
            return '';
        }

        $merchant = (string) HENRIGR_Settings::get(HENRIGR_Settings::MERCHANT_SLUG);
        // Seuil transmis au widget : en dessous, le bloc disparaît au lieu
        // d'annoncer une absence d'avis.
        $mini = max(1, (int) HENRIGR_Settings::display('seuil_avis', 1));
        $lang = strtolower(substr((string) get_locale(), 0, 2));

        $common = ' marchand="'.esc_attr($merchant).'"'
            .' langue="'.esc_attr($lang).'"'
            .' mini="'.(int) $mini.'"';
        $produit = $product_id > 0 ? ' produit="'.(int) $product_id.'"' : '';
        // La note du produit, sur les balises de note seulement : la liste
        // d'avis va chercher son contenu, une note ne lui sert à rien.
        $note = 'score' === $type || 'score_vignette' === $type ? self::donnees_produit($product_id) : '';

        switch ($type) {
            case 'score':
                return '<div class="hgr-score"><avis-score'.$common.$produit.$note.' contexte="fiche"></avis-score></div>';

            // Même composant, autre contexte : dans une grille de catégorie, le
            // cartouche complet occupe le tiers de la carte. Le widget choisit
            // alors la forme réduite réglée dans l'espace marchand.
            case 'score_vignette':
                return '<div class="hgr-score hgr-score-vignette"><avis-score'.$common.$produit.$note.' contexte="vignette"></avis-score></div>';

            case 'liste':
                return '<div class="hgr-liste"><avis-liste'.$common.$produit.' par-page="5"></avis-liste></div>';

            case 'carrousel':
                return '<div class="hgr-carrousel"><avis-carrousel marchand="'.esc_attr($merchant).'" max="12" mini="'.(int) $mini.'"></avis-carrousel></div>';

            case 'accueil':
                // UN SEUL ÉLÉMENT, ET PLUS TROIS. Le bloc empilait un score, un
                // carrousel de PHOTOS et une liste : sur une boutique sans photo
                // client — la majorité — il ne restait qu'un chiffre seul en
                // plein milieu de la page d'accueil.
                //
                // <avis-vitrine> rend le bandeau attendu là : la note à gauche,
                // les derniers avis qui défilent à droite. Il s'efface tout seul
                // s'il n'y a pas de quoi le remplir.
                return '<section class="hgr-accueil">'.self::vitrine($merchant, $lang, $mini).'</section>';
        }

        return '';
    }

    /**
     * Le bandeau d'accueil, avec l'apparence choisie par le marchand.
     *
     * Les couleurs partent telles qu'elles ont été enregistrées : le widget les
     * revalide avant de les poser dans une balise <style>, et c'est là que le
     * contrôle compte. Une valeur vide n'est simplement pas écrite — l'attribut
     * absent laisse le widget sur ses tons de repli.
     *
     * @param string $merchant
     * @param string $lang
     * @param int    $mini
     *
     * @return string
     */
    private static function vitrine($merchant, $lang, $mini)
    {
        $attributs = [
            'marchand' => $merchant,
            'langue' => $lang,
            'mini' => (string) (int) $mini,
            'max' => (string) max(3, min(30, (int) HENRIGR_Settings::display('vitrine_nombre', 12))),
            'liens' => HENRIGR_Settings::display_bool('vitrine_cliquable') ? '1' : '0',
            
            // LE THÈME NE PARTAIT PAS (corrigé le 31 août 2026). Le réglage
            // existait dans l'application, le bandeau était posé sans lui :
            // une boutique WooCommerce en thème sombre recevait un bandeau
            // clair quoi qu'elle choisisse.
            'theme' => (string) HENRIGR_Settings::display('vitrine_theme', ''),
            'titre' => (string) HENRIGR_Settings::display('vitrine_titre', ''),
            'fond' => (string) HENRIGR_Settings::display('vitrine_fond', ''),
            'bordure' => (string) HENRIGR_Settings::display('vitrine_bordure', ''),
            'carte-fond' => (string) HENRIGR_Settings::display('vitrine_carte_fond', ''),
            'carte-bordure' => (string) HENRIGR_Settings::display('vitrine_carte_bordure', ''),
            // Le second jeu, servi quand la page s'affiche en sombre.
            'fond-sombre' => (string) HENRIGR_Settings::display('vitrine_fond_sombre', ''),
            'bordure-sombre' => (string) HENRIGR_Settings::display('vitrine_bordure_sombre', ''),
            'carte-fond-sombre' => (string) HENRIGR_Settings::display('vitrine_carte_fond_sombre', ''),
            'carte-bordure-sombre' => (string) HENRIGR_Settings::display('vitrine_carte_bordure_sombre', ''),
        ];

        $largeur = (int) HENRIGR_Settings::display('vitrine_largeur', 0);

        if ($largeur > 0) {
            $attributs['largeur'] = (string) $largeur;
        }

        $html = '<avis-vitrine';

        foreach ($attributs as $nom => $valeur) {
            if ('' !== (string) $valeur) {
                $html .= ' '.$nom.'="'.esc_attr($valeur).'"';
            }
        }

        return $html.'></avis-vitrine>';
    }

    /** Étoiles sous le prix, en fiche produit (gabarit PHP classique). */
    public static function product_score()
    {
        // Gabarit de blocs : block_score() s'en charge, au bon endroit.
        if (self::fiche_en_blocs()) {
            return;
        }

        global $product;

        if ($product instanceof WC_Product) {
            echo self::score_fiche((int) $product->get_id()); // phpcs:ignore WordPress.Security.EscapeOutput -- balisage composé et échappé dans render().
        }
    }

    /**
     * Étoiles de la fiche produit en gabarit de blocs : ajoutées après le bloc
     * prix, ou après le titre si le marchand a choisi l'emplacement « titre ».
     *
     * Appelé pour CHAQUE bloc de CHAQUE page : le nom du bloc est comparé avant
     * toute autre chose. Seul le produit de la page est servi — les produits
     * associés, plus bas, ont aussi leurs blocs titre et prix.
     *
     * @param string               $contenu
     * @param array<string, mixed> $bloc
     * @param WP_Block|null        $instance
     *
     * @return string
     */
    public static function block_score($contenu, $bloc, $instance = null)
    {
        $nom = is_array($bloc) && isset($bloc['blockName']) ? $bloc['blockName'] : '';

        if ('woocommerce/product-price' !== $nom && 'core/post-title' !== $nom) {
            return $contenu;
        }

        $cible = 'titre' === HENRIGR_Settings::display('score_emplacement', 'prix') ? 'core/post-title' : 'woocommerce/product-price';

        if ($nom !== $cible || !self::fiche_en_blocs()) {
            return $contenu;
        }

        $id = $instance instanceof WP_Block && isset($instance->context['postId']) ? (int) $instance->context['postId'] : 0;

        if ($id <= 0 || $id !== (int) get_queried_object_id()) {
            return $contenu;
        }

        return $contenu.self::score_fiche($id);
    }

    /**
     * La fiche est-elle rendue par un gabarit de blocs qui porte un bloc prix ?
     *
     * Le contenu du gabarit en cours est celui que WordPress a retenu pour la
     * page. Sans bloc prix (gabarit « classique » dans un thème blocs, bloc
     * `woocommerce/legacy-template`, ou prix logé dans un motif), on reste sur
     * le hook PHP, qui y est déclenché normalement.
     */
    private static function fiche_en_blocs(): bool
    {
        global $_wp_current_template_content;

        return function_exists('wp_is_block_theme') && wp_is_block_theme()
            && function_exists('is_product') && is_product()
            && is_string($_wp_current_template_content)
            && str_contains($_wp_current_template_content, 'wp:woocommerce/product-price');
    }

    /** Une seule note par produit de la page, quel que soit le chemin. */
    private static function score_fiche(int $id): string
    {
        if ($id <= 0 || isset(self::$fiche_posee[$id]) || !HENRIGR_Settings::display_bool('etoiles_fiche')) {
            return '';
        }

        // Fiche produit : contexte « fiche » (les deux rendus étaient inversés).
        if (!HENRIGR_Rated_Products::has($id)) {
            return '';
        }

        self::$fiche_posee[$id] = true;

        return self::render('score', $id);
    }

    /** Étoiles sur les vignettes des pages boutique et catégorie. */
    public static function loop_score()
    {
        // LE RÉGLAGE DES VIGNETTES, PAS CELUI DE LA FICHE (banc du 27/10/2026,
        // lu dans le code) : un marchand qui coupait les étoiles des listes
        // dans l'espace marchand les voyait encore sur sa boutique.
        if (!HENRIGR_Settings::display_bool('etoiles_vignettes')) {
            return;
        }

        global $product;

        // SANS APPEL RÉSEAU : ce crochet s'exécute pour chaque vignette d'une
        // page de catégorie. Un produit encore inconnu de la table garde ses
        // étoiles — le widget se taira tout seul s'il n'a rien à montrer —
        // plutôt que de déclencher vingt-quatre appels au premier chargement.
        if ($product instanceof WC_Product && HENRIGR_Rated_Products::has((int) $product->get_id())) {
            echo self::render('score_vignette', $product->get_id()); // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    /**
     * Onglets de la fiche produit : ajout du nôtre, retrait du natif.
     *
     * @param array<string, array<string, mixed>> $tabs
     *
     * @return array<string, array<string, mixed>>
     */
    public static function product_tabs($tabs)
    {
        if (!is_array($tabs)) {
            return $tabs;
        }

        // POURQUOI RETIRER L'ONGLET NATIF : deux systèmes d'avis côte à côte
        // se contredisent. L'onglet natif afficherait « aucun avis » pendant
        // que le nôtre en montre cinquante, et un client déposerait son avis
        // au mauvais endroit — non modéré, non conforme NF ISO 20488, invisible
        // sur la page publique du marchand.
        // ═══════════════════════════════════════════════════════════════════
        // AUCUN AVIS, AUCUN ONGLET — ET L'ONGLET NATIF RESTE.
        //
        // WooCommerce construit ses onglets côté serveur ; le widget ne
        // découvre qu'il n'a rien à montrer qu'une fois chargé chez le
        // visiteur. Sans ce contrôle, un produit jamais noté perdait l'onglet
        // natif ET recevait le nôtre, vide. Deux torts pour un.
        //
        // L'ordre compte : on décide AVANT de retirer l'onglet d'origine.
        // ═══════════════════════════════════════════════════════════════════
        $produit = self::produit_courant();
        $avis = null === $produit || HENRIGR_Rated_Products::has($produit);

        if ($avis && self::hide_native_active()) {
            unset($tabs['reviews']);
        }

        if ($avis && self::can_display() && HENRIGR_Settings::display_bool('onglet_avis')) {
            $tabs['henrigr_reviews'] = [
                'title' => __('Customer reviews', 'henri-guide'),
                'priority' => 30,
                'callback' => [__CLASS__, 'render_product_tab'],
            ];
        }

        return $tabs;
    }

    /**
     * L'identifiant du produit affiché, ou null hors d'une fiche produit.
     *
     * `$product` global n'est pas toujours posé quand le filtre des onglets
     * s'exécute — certains thèmes appellent woocommerce_product_tabs depuis un
     * gabarit partiel. Dans le doute, on rend null et l'appelant affiche :
     * masquer sur une simple incertitude serait pire que l'onglet vide qu'on
     * cherche à supprimer.
     *
     * @return int|null
     */
    private static function produit_courant()
    {
        global $product;

        if ($product instanceof WC_Product) {
            return (int) $product->get_id();
        }

        $id = function_exists('get_the_ID') ? get_the_ID() : 0;

        return $id > 0 && 'product' === get_post_type($id) ? (int) $id : null;
    }

    /** Contenu de l'onglet « Avis clients ». */
    public static function render_product_tab()
    {
        global $product;

        if ($product instanceof WC_Product) {
            echo self::render('liste', $product->get_id()); // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    /**
     * Ferme les commentaires (donc les avis natifs) sur les produits.
     *
     * @param bool $open
     * @param int  $post_id
     *
     * @return bool
     */
    public static function maybe_close_native_reviews($open, $post_id)
    {
        if ($open && self::hide_native_active() && 'product' === get_post_type($post_id)) {
            return false;
        }

        return $open;
    }

    /**
     * Le masquage des avis natifs est-il en vigueur ?
     *
     * Seulement quand la boutique est RACCORDÉE : tant qu'elle ne l'est pas,
     * retirer les avis natifs laisserait la boutique sans aucun système
     * d'avis, ce qui serait pire que la coexistence.
     *
     * @return bool
     */
    private static function hide_native_active()
    {
        return self::can_display() && HENRIGR_Settings::get_bool(HENRIGR_Settings::HIDE_NATIVE);
    }

    /**
     * Message de la page de confirmation de commande.
     *
     * ANNONCER L'INVITATION PLUTÔT QUE DE LA FAIRE ARRIVER SANS PRÉVENIR —
     * c'est autant une obligation d'information (RGPD) qu'une bonne pratique
     * de délivrabilité. Aucune promesse de contrepartie, jamais : offrir une
     * remise contre un avis est une pratique commerciale trompeuse, et l'API
     * refuse d'ailleurs tout message qui en contient la trace.
     *
     * ENCART VISIBLE, ET NON UN PARAGRAPHE NU. Une phrase sans cadre se fond
     * dans le bas de la page de remerciement, là où le visiteur ne lit plus
     * rien : le texte serait présent sans être vu, ce qui satisfait la lettre
     * de l'information due sans en produire l'effet — l'email resterait une
     * surprise. Même encart et mêmes couleurs que le module PrestaShop.
     */
    public static function order_confirmation_notice()
    {
        if (!HENRIGR_Settings::is_paired()) {
            return;
        }

        // « auto », « light » ou « dark » : filtré à la lecture, il ne sort
        // d'ici que sous forme de suffixe de classe. Aucune couleur n'est
        // écrite dans le balisage, tout est dans assets/confirmation.css.
        $theme = HENRIGR_Settings::confirmation_theme();

        // L'icône est en SVG inline, sans fichier ni requête : elle est dessinée
        // en `currentColor`, donc la feuille de style suffit à la recolorer.
        echo '<aside class="hgr-confirmation hgr-confirmation--'.esc_attr($theme).'" role="note">'
            .'<svg class="hgr-confirmation__icone" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
            .' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            .'<rect x="2.5" y="5" width="19" height="14" rx="2"></rect>'
            .'<path d="m3 7 8.3 5.5a1.3 1.3 0 0 0 1.4 0L21 7"></path>'
            .'</svg>'
            .'<p class="hgr-confirmation__texte">'
            .esc_html__('You will shortly receive a message inviting you to review this order. Replying is free and carries no reward.', 'henri-guide')
            .'</p></aside>';
    }

    /**
     * Bloc d'avis en fin de contenu de la page d'accueil.
     *
     * Trois gardes : page d'accueil statique uniquement, boucle principale
     * uniquement (sans quoi le bloc apparaîtrait aussi dans les widgets
     * « articles récents » qui passent par the_content), et une seule fois
     * par page.
     *
     * @param string $content
     *
     * @return string
     */
    public static function append_home_block($content)
    {
        if (!HENRIGR_Settings::display_bool('bloc_accueil') || self::$home_rendered) {
            return $content;
        }

        if (!is_front_page() || !in_the_loop() || !is_main_query()) {
            return $content;
        }

        self::$home_rendered = true;

        return $content.self::render('accueil');
    }

    /**
     * Shortcode [henri_guide_avis type="score|liste|carrousel" produit=""].
     *
     * La voie du placement manuel : dans une page, un widget texte, un bloc
     * Gutenberg « shortcode » ou un gabarit de thème via do_shortcode(). Sans
     * attribut produit, le bloc porte sur la boutique entière.
     *
     * @param array<string, string>|string $atts
     *
     * @return string
     */
    public static function shortcode($atts)
    {
        $atts = shortcode_atts([
            'type' => 'score',
            'produit' => '',
        ], $atts, 'henri_guide_avis');

        $type = in_array($atts['type'], ['score', 'liste', 'carrousel', 'accueil'], true)
            ? $atts['type']
            : 'score';

        return self::render($type, (int) $atts['produit']);
    }
}

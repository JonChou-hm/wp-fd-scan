<?php

/**
 * Plugin Name: Henri Guide – Post-Purchase Survey, Reviews & NPS for WooCommerce
 * Description: Post-purchase attribution survey, verified customer reviews and NPS for your WooCommerce shop, in one subscription.
 * Version: 1.0.60
 * Author: Le Guide Henri
 * Author URI: https://henri.guide
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: henri-guide
 * Domain Path: /languages
 *
 * CETTE EXTENSION EST VOLONTAIREMENT MINCE. Comme son jumeau PrestaShop, elle
 * fait quatre choses : écouter les commandes, les mettre en file, les envoyer
 * sans bloquer, et injecter de quoi afficher les avis. Toute l'intelligence —
 * agrégation, modération, conformité AFNOR, anti-fraude — vit dans l'API. C'est
 * ce qui permet de porter le module d'une plateforme e-commerce à l'autre en
 * quelques milliers de lignes plutôt qu'en dizaines de milliers.
 *
 * CONVENTIONS DU FICHIER ET DU DOSSIER :
 *  - préfixe `HENRIGR_` pour les classes, `henrigr_` pour les fonctions et options ;
 *  - chaînes sources en ANGLAIS via __()/esc_html__() — c'est la convention de
 *    wordpress.org ; les catalogues (fr, nl, de, it, es, pt) vivent dans
 *    languages/, en .po lisible ET en .mo compilé ;
 *  - commentaires en français, comme dans le module PrestaShop d'origine.
 */

// Jamais d'exécution directe : hors de WordPress, ce fichier ne doit rien
// faire. C'est l'équivalent du garde `_PS_VERSION_` du module PrestaShop.
if (!defined('ABSPATH')) {
    exit;
}

define('HENRIGR_VERSION', '1.0.60');
define('HENRIGR_PLUGIN_FILE', __FILE__);
define('HENRIGR_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('HENRIGR_PLUGIN_URL', plugin_dir_url(__FILE__));

// Les classes sont chargées sans autoloader : treize fichiers connus d'avance ne
// justifient ni Composer ni spl_autoload_register. Chaque fichier porte son
// propre garde ABSPATH et ne fait rien tant qu'on ne l'appelle pas — les
// charger ici est donc sans effet de bord, même si WooCommerce est absent.
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-settings.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-api-client.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-pairing.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-payload.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-queue.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-catalogue.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-taxonomy.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-orders.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-rated-products.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-diagnostic.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-statuts.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-affichage.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-relais.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-display.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-survey.php';
require_once HENRIGR_PLUGIN_DIR.'includes/class-hgr-admin.php';

/**
 * Passage du préfixe `hgr` au préfixe `henrigr` (1.0.52).
 *
 * wordpress.org refuse désormais les préfixes de deux ou trois lettres
 * (« Don't try to use two (2) or three (3) letter prefixes anymore »,
 * Common issues). Une boutique déjà installée garde tout :
 *  - chaque option `hgr_*` devient `henrigr_*`, avec sa valeur et son
 *    chargement automatique ; une option `henrigr_*` déjà là n'est pas
 *    écrasée ;
 *  - les tables `{prefix}hgr_queue` et `{prefix}hgr_product` sont renommées
 *    (commandes en attente et notes intactes) ;
 *  - les tâches planifiées sous les anciens noms sont retirées ; celles du
 *    nouveau nom sont reposées par le bloc de mise à niveau de henrigr_boot().
 *
 * Une seule fois par site (multisite : chaque site à son premier chargement),
 * puis une option la marque faite. Les fichiers gardent leur nom
 * (`class-hgr-*.php`) : ce ne sont pas des noms globaux.
 */
function henrigr_migrer_prefixe()
{
    global $wpdb;

    if ('1' === get_option('henrigr_prefixe_migre')) {
        return;
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- migration unique des noms propres au plugin
    // NOS ANCIENS NOMS SEULEMENT, un par un (1.0.56) : un préfixe « hgr_ »
    // pris au sens large aurait aussi effacé les options d'un autre plugin
    // qui l'emploierait. La liste est celle des options actuelles du plugin.
    $noms = [];

    foreach ((new ReflectionClass('HENRIGR_Settings'))->getConstants() as $valeur) {
        if (is_string($valeur) && 0 === strpos($valeur, 'henrigr_')) {
            $noms[] = 'hgr_'.substr($valeur, strlen('henrigr_'));
        }
    }

    $anciennes = [] === $noms ? [] : $wpdb->get_results($wpdb->prepare(
        'SELECT `option_name`, `autoload` FROM %i WHERE `option_name` IN ('.implode(', ', array_fill(0, count($noms), '%s')).')',
        array_merge([$wpdb->options], $noms)
    ), ARRAY_A);

    foreach ((array) $anciennes as $ligne) {
        $ancien = (string) $ligne['option_name'];
        $nouveau = 'henrigr_'.substr($ancien, 4);

        if (false === get_option($nouveau)) {
            add_option($nouveau, get_option($ancien), '', in_array((string) $ligne['autoload'], ['yes', 'on', 'auto-on', 'auto'], true));
        }

        delete_option($ancien);
    }

    foreach (['queue', 'product'] as $nom) {
        $ancienne = $wpdb->prefix.'hgr_'.$nom;
        $nouvelle = $wpdb->prefix.'henrigr_'.$nom;

        if (null !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($ancienne)))
            && null === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($nouvelle)))) {
            $wpdb->query($wpdb->prepare('RENAME TABLE %i TO %i', $ancienne, $nouvelle));
        }
    }
    // phpcs:enable

    foreach (['hgr_flush_queue_event', 'hgr_taxonomy_daily', 'hgr_taxonomy_push'] as $tache) {
        wp_clear_scheduled_hook($tache);
    }

    // Action Scheduler n'accepte d'appels qu'une fois initialisé.
    $taches_as = static function () {
        if (function_exists('as_unschedule_all_actions')) {
            foreach (['hgr_async_flush', 'hgr_async_daily_sync', 'hgr_async_display'] as $tache) {
                as_unschedule_all_actions($tache, [], 'henri-guide-reviews');
            }
        }
    };

    if (did_action('action_scheduler_init')) {
        $taches_as();
    } else {
        add_action('action_scheduler_init', $taches_as);
    }

    update_option('henrigr_prefixe_migre', '1', true);
}

/*
 * Compatibilité HPOS (High-Performance Order Storage).
 *
 * POURQUOI CE BLOC EST INDISPENSABLE. Depuis WooCommerce 8, les commandes
 * peuvent vivre dans des tables dédiées plutôt que dans wp_posts. Une extension
 * qui ne déclare pas sa compatibilité fait afficher un avertissement à
 * l'activation d'HPOS, et une extension qui lit les commandes avec
 * get_post_meta() renvoie des données VIDES sur une boutique HPOS — sans
 * erreur, sans avertissement, juste des payloads amputés.
 *
 * Notre règle est donc double : déclarer la compatibilité ici, et n'accéder aux
 * commandes QUE par l'API objet (WC_Order, wc_get_order, wc_get_orders), qui
 * abstrait le stockage. Aucun fichier de ce plugin ne touche get_post_meta()
 * sur une commande.
 *
 * `before_woocommerce_init` est le seul hook où cette déclaration est acceptée :
 * il tire pendant le chargement de WooCommerce, avant que le réglage HPOS ne
 * soit lu.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        // Panier et commande en blocs (1.0.51) : le plugin n'y ajoute rien ;
        // il écoute les commandes et s'affiche sur la page de confirmation
        // (woocommerce_thankyou, que les blocs de confirmation déclenchent).
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

/**
 * Garde d'activation : le plugin doit rester inerte sans WooCommerce.
 *
 * LE PATTERN, EXPLIQUÉ. WordPress active les plugins dans un ordre quelconque
 * et rien n'empêche de désactiver WooCommerce alors que ce plugin reste actif.
 * Appeler une classe WooCommerce absente (WC_Order, wc_get_orders…) provoque
 * une erreur fatale qui peut rendre le site entier inaccessible — l'écran
 * blanc que l'on ne pardonne pas à une extension d'avis.
 *
 * On attend donc `plugins_loaded` — le moment où TOUS les plugins sont
 * chargés — pour vérifier que la classe `WooCommerce` existe. Si elle manque,
 * on affiche une notice claire dans l'admin et on ne branche AUCUN hook
 * métier : le plugin est chargé mais ne fait rien, sans fatal.
 */
function henrigr_boot()
{
    henrigr_migrer_prefixe();

    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', 'henrigr_woocommerce_missing_notice');

        return;
    }

    // L'ordre est sans importance : chaque composant ne fait que déclarer ses
    // hooks, rien ne s'exécute avant que WordPress ne les tire.
    HENRIGR_Orders::register();
    // ═══════════════════════════════════════════════════════════════════════
    // MISE À NIVEAU DU SCHÉMA, À CHAQUE CHARGEMENT — ET C'EST NÉCESSAIRE.
    //
    // WordPress n'exécute le crochet d'activation qu'à l'activation. Une mise
    // à jour du plugin par l'écran des extensions ne le rejoue pas : la table
    // ajoutée en 1.0.16 n'existerait jamais sur une boutique qui se contente
    // de mettre à jour, et le plugin masquerait alors tous ses onglets.
    //
    // Le contrôle coûte la lecture d'une option ; la création est idempotente.
    // ═══════════════════════════════════════════════════════════════════════
    if (get_option(HENRIGR_Settings::DB_VERSION) !== HENRIGR_VERSION) {
        HENRIGR_Queue::install();
        HENRIGR_Rated_Products::install();
        // Même raison pour les tâches planifiées des catégories et marques :
        // une boutique qui se met à jour ne repasse pas par l'activation. Le
        // premier envoi part en différé, et seulement si la taxonomie a changé
        // depuis le dernier envoi accepté. Voir HENRIGR_Taxonomy.
        HENRIGR_Taxonomy::schedule_daily();
        HENRIGR_Taxonomy::schedule();
        // 1.0.52 : l'évènement horaire de la file aussi (renommé avec le
        // préfixe ; il n'était posé qu'à l'activation).
        HENRIGR_Queue::schedule();
        update_option(HENRIGR_Settings::DB_VERSION, HENRIGR_VERSION, false);

        // « Je suis à cette version » : un appel signé, aussitôt après
        // l'installation ou la mise à jour. La plateforme lit la version dans
        // le User-Agent ; sans cet appel, elle ne l'apprenait qu'au prochain
        // échange. Un échec ne bloque rien.
        if (HENRIGR_Settings::is_paired()) {
            try {
                HENRIGR_Api_Client::from_settings()->send('GET', '/api/v1/cms/me', null, HENRIGR_Api_Client::TIMEOUT_FRONT);
            } catch (Throwable $e) {
                // La version arrivera avec le prochain appel.
            }
        }
    }

    HENRIGR_Queue::register();
    // Entretient la table des produits notés, sur le même trafic que la purge
    // de la file : c'est elle qui décide si l'onglet « Avis clients » a lieu
    // d'être sur une fiche produit.
    HENRIGR_Rated_Products::boot();
    // Les réglages d'affichage de l'espace marchand, relus toutes les cinq
    // minutes : un changement apparaît sur la boutique sans que le marchand
    // ait à ouvrir l'écran du plugin. Voir HENRIGR_Affichage.
    HENRIGR_Affichage::register();
    HENRIGR_Statuts::register();
    HENRIGR_Display::register();
    // Sondage d'attribution : branché partout, inerte tant que la plateforme
    // ne l'a pas ouvert pour ce compte. Voir HENRIGR_Survey.
    HENRIGR_Survey::register();
    // Catégories et marques pour le ciblage du sondage : même garde, inerte
    // tant que le sondage n'est pas ouvert. Voir HENRIGR_Taxonomy.
    HENRIGR_Taxonomy::register();
    HENRIGR_Admin::register();
}
add_action('plugins_loaded', 'henrigr_boot');

/**
 * Notice affichée quand WooCommerce manque.
 *
 * Deux cas distincts méritent le même message : WooCommerce jamais installé,
 * ou désactivé après coup. Dans les deux cas le remède est identique, donc un
 * seul message suffit — contrairement au module PrestaShop où version du CMS
 * et version de PHP appelaient deux messages séparés.
 */
function henrigr_woocommerce_missing_notice()
{
    echo '<div class="notice notice-error"><p>';
    echo esc_html__('Le Guide Henri — Customer reviews requires WooCommerce. Install and activate WooCommerce, then reload this page: the plugin will start by itself.', 'henri-guide');
    echo '</p></div>';
}

/*
 * Chargement des catalogues de traduction.
 *
 * Depuis WordPress 4.6 les traductions hébergées sur wordpress.org se chargent
 * seules, mais les catalogues livrés dans languages/ nécessitent encore cet
 * appel explicite tant que le plugin n'est pas distribué par le dépôt officiel.
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * WORDPRESS NE LIT QUE LES .mo, JAMAIS LES .po.
 *
 * Livré le 13 août 2026 avec son seul catalogue français au format .po, le
 * plugin s'affichait en anglais sur un WordPress français : cette fonction ne
 * trouvait aucun fichier lisible, et rien ne le signalait. Corrigé le 19 août
 * 2026 — les six langues sont désormais compilées à côté de leur .po.
 *
 * APRÈS TOUTE MODIFICATION D'UN .po : relancer `php languages/make-mo.php`.
 * Modifier un .po sans recompiler ne change rien à ce que voit l'utilisateur.
 * ═══════════════════════════════════════════════════════════════════════════
 */

/**
 * Activation : table de file, valeurs par défaut, tâche planifiée.
 *
 * L'activation N'EXIGE PAS WooCommerce : créer une table et poser des options
 * ne touche à aucune classe WooCommerce, et refuser l'activation compliquerait
 * le cas — fréquent — où l'hébergeur installe les deux extensions dans le
 * même lot. La garde de `plugins_loaded` fait le reste.
 */
function henrigr_activate()
{
    // Avant toute création : une réactivation d'une 1.0.51 ou antérieure
    // reprend ses tables et ses options au lieu d'en créer des vides.
    henrigr_migrer_prefixe();
    HENRIGR_Queue::install();
    HENRIGR_Rated_Products::install();

    // add_option (et non update_option) : ce sont des valeurs de DÉPART.
    // Une réactivation après désactivation ne doit pas écraser les réglages
    // que le marchand a déjà ajustés.
    foreach (HENRIGR_Settings::defaults() as $key => $value) {
        add_option($key, $value);
    }

    // L'identifiant d'installation est tiré dès maintenant, pour qu'il existe
    // avant le tout premier appairage. Voir HENRIGR_Settings::install_uid().
    HENRIGR_Settings::install_uid();

    HENRIGR_Queue::schedule();
    HENRIGR_Taxonomy::schedule_daily();
    HENRIGR_Taxonomy::schedule();
}
register_activation_hook(__FILE__, 'henrigr_activate');

/**
 * Désactivation : on retire les tâches planifiées, rien d'autre.
 *
 * Les options et la table restent : une désactivation est très souvent une
 * manœuvre de dépannage, suivie d'une réactivation. Le vrai nettoyage vit dans
 * uninstall.php, que WordPress n'exécute qu'à la SUPPRESSION du plugin.
 */
function henrigr_deactivate()
{
    HENRIGR_Queue::unschedule();
    HENRIGR_Taxonomy::unschedule();
}
register_deactivation_hook(__FILE__, 'henrigr_deactivate');

<?php

/**
 * Nettoyage à la SUPPRESSION du plugin (pas à la désactivation).
 *
 * WordPress n'exécute ce fichier que lorsque le marchand clique « Supprimer »
 * dans la liste des extensions — un geste définitif, qui autorise un ménage
 * que la désactivation s'interdit.
 *
 * CE QU'ON SUPPRIME : les options (clés d'API comprises — un plugin supprimé
 * ne doit laisser aucun secret en base).
 *
 * CE QU'ON GARDE, ET POURQUOI :
 *
 *  - LA TABLE DE FILE (wp_henrigr_queue). C'est la seule trace de dépannage qui
 *    existe : les lignes abandonnées y portent le motif de chaque échec (clé
 *    révoquée, quota, charge refusée). Une suppression est très souvent une
 *    manœuvre de dépannage suivie d'une réinstallation ; détruire la table
 *    ferait perdre les commandes en attente d'envoi ET l'historique qui
 *    permettrait de comprendre pourquoi elles n'étaient pas parties. Elle ne
 *    contient par ailleurs que des données que la boutique possède déjà
 *    (ses propres commandes) — la garder ne crée aucune obligation nouvelle.
 *
 *  - L'IDENTIFIANT D'INSTALLATION (henrigr_install_uid). Il est l'identité de la
 *    boutique côté plateforme : l'effacer ferait qu'une réinstallation créerait
 *    une boutique neuve, coupée de ses avis déjà collectés.
 *
 * 1.0.51 (banc wordpress.org) : la table des notes de produits (wp_henrigr_product)
 * et le dossier du relais (uploads/henri-guide-relais) sont supprimés aussi.
 * Ce ne sont que des copies de ce que la plateforme tient : une réinstallation
 * les refait toutes seules.
 */

// WordPress définit cette constante avant d'inclure uninstall.php : son
// absence signifie que quelqu'un appelle ce fichier directement.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// 1.0.54 : l'édition site (dossier henri-guide-reviews) et l'édition
// wordpress.org (dossier henri-guide) sont deux extensions pour WordPress,
// mais partagent options et tables. Si l'autre est active, elle a déjà chargé
// les classes HENRIGR_* et se sert de ces données : supprimer cette copie ne
// doit rien effacer (et recharger les classes serait une erreur fatale).
if (defined('HENRIGR_VERSION')) {
    return;
}

require_once __DIR__.'/includes/class-hgr-settings.php';
require_once __DIR__.'/includes/class-hgr-relais.php';

// Le dossier du relais : copies de ce que la plateforme sert.
HENRIGR_Relais::vider();

// Avec, pour une boutique supprimée sans jamais avoir chargé la 1.0.52, les
// mêmes options sous l'ancien préfixe `hgr_`.
foreach (HENRIGR_Settings::keys() as $henrigr_option) {
    delete_option($henrigr_option);
    delete_option('hgr_'.substr($henrigr_option, strlen('henrigr_')));
}

delete_option('henrigr_prefixe_migre');

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table propre au plugin, supprimée avec lui
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix.'henrigr_product'));
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix.'hgr_product'));
// phpcs:enable

// Les évènements WP-Cron, si la désactivation ne les avait pas déjà retirés.
wp_clear_scheduled_hook('henrigr_flush_queue_event');
wp_clear_scheduled_hook('henrigr_taxonomy_daily');
wp_clear_scheduled_hook('henrigr_taxonomy_push');

// Les tâches confiées à Action Scheduler (fourni par WooCommerce), s'il est là.
if (function_exists('as_unschedule_all_actions')) {
    as_unschedule_all_actions('henrigr_async_flush', [], 'henri-guide-reviews');
    as_unschedule_all_actions('henrigr_async_daily_sync', [], 'henri-guide-reviews');
    as_unschedule_all_actions('henrigr_async_display', [], 'henri-guide-reviews');
}

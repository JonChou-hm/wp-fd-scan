<?php

/**
 * Reprise du catalogue pour les avis produit incomplets.
 *
 * ═══════════════════════════════════════════════════════════════════════════
 * L'EXTENSION APPELLE, LA PLATEFORME RÉPOND. RIEN N'ÉCOUTE ICI.
 *
 * La plateforme ne peut pas nous joindre : elle ne connaît aucune adresse chez
 * le marchand et n'en demande aucune. Elle dit seulement, quand on le lui
 * demande, quels identifiants produit portent des avis sans nom ni image ;
 * l'extension lit son propre catalogue et renvoie les lignes correspondantes.
 *
 * Les deux requêtes partent de la boutique, signées par sa clé d'API comme
 * toutes les autres. Aucun nouveau point d'entrée à restreindre par adresse IP
 * — il n'y en a pas.
 * ═══════════════════════════════════════════════════════════════════════════
 */
if (!defined('ABSPATH')) {
    exit;
}

class HENRIGR_Catalogue
{
    /**
     * Complète les avis produit incomplets.
     *
     * Appelée une fois par jour par le trafic front (voir
     * HENRIGR_Rated_Products::maybe_sync_on_traffic()) : le bouton « Compléter
     * maintenant » a été retiré le 19 octobre 2026, personne ne cliquait.
     *
     * @param int|null $timeout
     *
     * @return array{ok: bool, error?: string, completed?: int, remaining?: int, sent?: int, introuvables?: int}
     */
    public static function reprendre($timeout = null)
    {
        if (!HENRIGR_Settings::is_paired()) {
            return ['ok' => false, 'error' => __('Shop not connected.', 'henri-guide')];
        }

        $client = HENRIGR_Api_Client::from_settings();
        $reponse = $client->send('GET', '/api/v1/cms/catalogue/manquants', null, $timeout);

        if (!$reponse->is_success()) {
            return ['ok' => false, 'error' => $reponse->error()];
        }

        $donnees = $reponse->data();
        $identifiants = isset($donnees['products']) && is_array($donnees['products'])
            ? $donnees['products']
            : [];

        if ([] === $identifiants) {
            return ['ok' => true, 'completed' => 0, 'remaining' => 0, 'sent' => 0];
        }

        $produits = self::lire_catalogue($identifiants);

        if ([] === $produits) {
            // Aucun de ces identifiants n'existe dans le catalogue : les fiches
            // ont presque toujours été supprimées depuis le dépôt de l'avis.
            // Ce n'est pas une erreur, il n'y a rien à renvoyer — mais on le
            // distingue de « rien à faire », qui ferait croire à un succès.
            return [
                'ok' => true,
                'completed' => 0,
                'remaining' => count($identifiants),
                'sent' => 0,
                'introuvables' => count($identifiants),
            ];
        }

        $envoi = $client->send('POST', '/api/v1/cms/catalogue', ['products' => $produits], $timeout);

        if (!$envoi->is_success()) {
            return ['ok' => false, 'error' => $envoi->error()];
        }

        $resultat = $envoi->data();

        return [
            'ok' => true,
            'completed' => isset($resultat['completed']) ? (int) $resultat['completed'] : 0,
            'remaining' => isset($resultat['remaining']) ? (int) $resultat['remaining'] : 0,
            'sent' => count($produits),
        ];
    }

    /**
     * Nom, code-barres et vignette des produits demandés.
     *
     * PAR wc_get_product() ET NON PAR REQUÊTE SQL : WooCommerce range le prix,
     * les images et le code-barres dans des tables et des métadonnées qui ont
     * changé plusieurs fois de forme, et changeront encore. L'API du produit
     * absorbe ces variations ; une requête écrite à la main les rencontre.
     *
     * @param array<int, string> $identifiants
     *
     * @return array<int, array<string, string>>
     */
    private static function lire_catalogue(array $identifiants)
    {
        $produits = [];

        foreach ($identifiants as $identifiant) {
            $id = (int) $identifiant;

            if ($id <= 0) {
                continue;
            }

            $produit = wc_get_product($id);

            if (!$produit) {
                continue;
            }

            $ligne = [
                'external_product_id' => (string) $id,
                'name' => (string) $produit->get_name(),
            ];

            // GTIN natif depuis WooCommerce 9.2 ; absent avant, et c'est sans
            // conséquence — le champ est facultatif côté plateforme.
            if (method_exists($produit, 'get_global_unique_id')) {
                $gtin = trim((string) $produit->get_global_unique_id());

                if ('' !== $gtin) {
                    $ligne['gtin'] = $gtin;
                }
            }

            // « woocommerce_thumbnail » et non l'image pleine taille : cette
            // adresse s'affiche dans une case de 56 pixels sur notre fiche
            // publique.
            $image = wp_get_attachment_image_url($produit->get_image_id(), 'woocommerce_thumbnail');

            if (is_string($image) && '' !== $image) {
                $ligne['image_url'] = $image;
            }

            $fiche = get_permalink($id);

            if (is_string($fiche) && '' !== $fiche) {
                $ligne['product_url'] = $fiche;
            }

            $produits[] = $ligne;
        }

        return $produits;
    }
}

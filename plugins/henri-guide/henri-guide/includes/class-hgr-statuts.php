<?php
/**
 * Statuts de commande de la boutique, envoyés à Henri Guide (1.0.59).
 *
 * @package HenriGuide
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LE STATUT QUI DÉCLENCHE LA DEMANDE D'AVIS SE RÈGLE DANS L'ESPACE MARCHAND,
 * PLUS DANS LE PLUGIN (1.0.59, même logique que PrestaShop 1.0.64).
 *
 * Le plugin envoie la liste des statuts de commande de la boutique (slug et
 * libellé) et, la première fois, ceux qu'il appliquait : Henri Guide les
 * reprend tels quels. Dès que la plateforme répond « managed », le plugin ne
 * décide plus rien : il envoie chaque commande à sa création et chaque
 * changement de statut, et Henri Guide déclenche.
 *
 * Tant que la plateforme n'a pas répondu, le plugin décide comme avant.
 *
 * Quand : à l'ouverture de l'écran du plugin, après un raccordement ou une
 * mise à jour, quand la liste change (contrôle horaire, local) et une fois
 * par jour.
 */
final class HENRIGR_Statuts
{
    public const ENDPOINT = '/api/v1/cms/statuses';

    public static function register(): void
    {
        add_action('wp_loaded', [__CLASS__, 'maybe_sync']);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function liste(): array
    {
        $liste = [];

        if (!function_exists('wc_get_order_statuses')) {
            return $liste;
        }

        foreach ((array) wc_get_order_statuses() as $prefixe => $libelle) {
            $slug = (string) preg_replace('/^wc-/', '', (string) $prefixe);

            if ('' !== $slug) {
                $liste[] = ['id' => $slug, 'name' => mb_substr(wp_strip_all_tags((string) $libelle), 0, 120)];
            }
        }

        return $liste;
    }

    /**
     * Envoie la liste si elle a changé, ou si le dernier envoi date d'un jour.
     */
    public static function maybe_sync(): bool
    {
        if (wp_doing_ajax() || wp_doing_cron() || !HENRIGR_Settings::is_paired()) {
            return false;
        }

        $dernier = (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_STATUTS_CHECK, '0');

        if ($dernier > 0 && (time() - $dernier) < HOUR_IN_SECONDS) {
            return false;
        }

        HENRIGR_Settings::set(HENRIGR_Settings::LAST_STATUTS_CHECK, (string) time());

        $liste = self::liste();

        if (self::empreinte($liste) === (string) HENRIGR_Settings::get(HENRIGR_Settings::STATUTS_HASH, '')
            && (time() - (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_STATUTS_SYNC, '0')) < DAY_IN_SECONDS) {
            return false;
        }

        return self::sync(HENRIGR_Api_Client::TIMEOUT_FRONT, $liste);
    }

    /**
     * @param int|null                                    $delai
     * @param list<array{id: string, name: string}>|null $liste
     */
    public static function sync($delai = null, ?array $liste = null): bool
    {
        try {
            $liste = $liste ?? self::liste();

            if ([] === $liste) {
                return false;
            }

            $reponse = HENRIGR_Api_Client::from_settings()->send('POST', self::ENDPOINT, [
                'statuses' => $liste,
                // Ce que le plugin appliquait : repris par la plateforme la
                // première fois seulement, ignoré ensuite.
                'applied' => HENRIGR_Settings::etats_locaux(),
            ], $delai);

            if (!$reponse->is_success() || true !== $reponse->get('managed') || !is_array($reponse->get('triggers'))) {
                // Plateforme plus ancienne (404) : le plugin continue de
                // décider lui-même, sans rien noter. Le reste est noté.
                // 408, 425 (rejeu refusé), 429 : à réessayer, pas des erreurs
                // (1.0.60, constat du banc) — le prochain passage refera l'envoi.
                if (404 !== $reponse->status() && !in_array($reponse->status(), [408, 425, 429], true) && HENRIGR_Settings::declencheur_sur_plateforme()) {
                    HENRIGR_Diagnostic::noter('statuts', 'HTTP '.$reponse->status().' à l\'envoi des statuts de commande');
                }

                return false;
            }

            $slugs = array_values(array_filter(array_map('sanitize_key', array_filter((array) $reponse->get('triggers'), 'is_scalar'))));

            HENRIGR_Settings::set(HENRIGR_Settings::PLATFORM_TRIGGERS, $slugs);
            HENRIGR_Settings::set(HENRIGR_Settings::STATUTS_HASH, self::empreinte($liste));
            HENRIGR_Settings::set(HENRIGR_Settings::LAST_STATUTS_SYNC, (string) time());
            // Écrit en dernier : le plugin ne passe la main qu'une fois la
            // liste de la plateforme gardée.
            HENRIGR_Settings::set(HENRIGR_Settings::TRIGGERS_MANAGED, '1');

            return true;
        } catch (\Throwable $e) {
            HENRIGR_Diagnostic::noter('statuts', HENRIGR_Diagnostic::exception($e));

            return false;
        }
    }

    /**
     * @param list<array{id: string, name: string}> $liste
     */
    private static function empreinte(array $liste): string
    {
        return md5((string) wp_json_encode($liste));
    }
}

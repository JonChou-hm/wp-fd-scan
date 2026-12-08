<?php
/**
 * État du plugin envoyé à Henri Guide (1.0.58).
 *
 * @package HenriGuide
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * ÉTAT DU PLUGIN ENVOYÉ À HENRI GUIDE (1.0.58, même logique que PrestaShop 1.0.62).
 *
 * Une boutique PrestaShop a échoué en silence pendant trois jours (écriture des
 * notes produit), puis n'a plus rien affiché : Henri Guide ne voyait que des
 * réponses 200. La dernière erreur (étape, message, date, nombre de fois) et un
 * état minimal de l'installation partent désormais avec l'appel /cms/affichage :
 * à chaque appel tant qu'une erreur est en cours, sinon une fois par jour.
 *
 * Ce qui part : versions (plugin, WordPress, WooCommerce, PHP), WP_DEBUG,
 * multisite, colonnes de la table des notes, état de l'affichage. Jamais de
 * donnée de client ni de secret.
 */
final class HENRIGR_Diagnostic
{
    public const MESSAGE_MAX = 300;

    /** @var bool une erreur a été notée pendant le passage en cours */
    private static $notee = false;

    public static function debut(): void
    {
        self::$notee = false;
    }

    public static function notee_ce_passage(): bool
    {
        return self::$notee;
    }

    /**
     * Note une erreur. Ne lève jamais.
     */
    public static function noter(string $etape, string $message): void
    {
        self::$notee = true;

        try {
            $avant = self::erreur();
            $message = substr((string) preg_replace('/\s+/', ' ', $message), 0, self::MESSAGE_MAX);
            $meme = [] !== $avant && $avant['etape'] === $etape && $avant['message'] === $message;

            HENRIGR_Settings::set(HENRIGR_Settings::DIAGNOSTIC, (string) wp_json_encode([
                'etape' => $etape,
                'message' => $message,
                'premiere' => $meme ? (int) $avant['premiere'] : time(),
                'derniere' => time(),
                'fois' => $meme ? (int) $avant['fois'] + 1 : 1,
            ]));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    public static function erreur_sql(): string
    {
        global $wpdb;

        return isset($wpdb->last_error) ? (string) $wpdb->last_error : '';
    }

    public static function exception(\Throwable $e): string
    {
        return get_class($e).': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine();
    }

    /**
     * Efface l'erreur gardée (passage complet réussi) ; l'état sain part au prochain appel.
     */
    public static function effacer(): void
    {
        try {
            if ('' !== (string) HENRIGR_Settings::get(HENRIGR_Settings::DIAGNOSTIC, '')) {
                HENRIGR_Settings::set(HENRIGR_Settings::DIAGNOSTIC, '');
                HENRIGR_Settings::set(HENRIGR_Settings::DIAGNOSTIC_ENVOI, '0');
            }
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function erreur(): array
    {
        $e = json_decode((string) HENRIGR_Settings::get(HENRIGR_Settings::DIAGNOSTIC, ''), true);

        return is_array($e) && isset($e['etape'], $e['message'], $e['premiere'], $e['fois']) ? $e : [];
    }

    /**
     * Paramètre à ajouter à /cms/affichage (« &diag=… »), ou ''.
     */
    public static function parametre(): string
    {
        try {
            $erreur = self::erreur();

            if ([] === $erreur && (time() - (int) HENRIGR_Settings::get(HENRIGR_Settings::DIAGNOSTIC_ENVOI, '0')) < DAY_IN_SECONDS) {
                return '';
            }

            HENRIGR_Settings::set(HENRIGR_Settings::DIAGNOSTIC_ENVOI, (string) time());
            $json = wp_json_encode(self::etat($erreur));

            return false === $json ? '' : '&diag='.rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * @param array<string, mixed> $erreur
     *
     * @return array<string, mixed>
     */
    private static function etat(array $erreur): array
    {
        return [
            'v' => 1,
            'module' => HENRIGR_VERSION,
            'cms' => 'WordPress '.get_bloginfo('version').(defined('WC_VERSION') ? ' / WooCommerce '.WC_VERSION : ''),
            'php' => PHP_VERSION,
            'debug' => defined('WP_DEBUG') && WP_DEBUG,
            'multiboutique' => is_multisite(),
            'erreur' => [] === $erreur ? null : $erreur,
            'echec_depuis' => (int) HENRIGR_Settings::get(HENRIGR_Settings::DISPLAY_FAIL, '0'),
            'dernier_ok' => (int) HENRIGR_Settings::get(HENRIGR_Settings::LAST_DISPLAY_OK, '0'),
            'design' => (string) HENRIGR_Settings::get(HENRIGR_Settings::DESIGN_VERSION, ''),
            'design_garde' => [] !== HENRIGR_Settings::design(),
            'curseur' => (int) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_CURSOR, '0'),
            'notes_pretes' => '1' === (string) HENRIGR_Settings::get(HENRIGR_Settings::NOTES_READY, '0'),
            'colonnes_notes' => self::colonnes(HENRIGR_Rated_Products::table()),
            // Statuts qui déclenchent la demande d'avis (1.0.59).
            'declencheurs_plateforme' => HENRIGR_Settings::declencheur_sur_plateforme(),
            'declencheurs' => array_map(static fn ($slug) => ['id' => (string) $slug, 'nom' => class_exists('HENRIGR_Orders', false) ? HENRIGR_Orders::status_label((string) $slug) : (string) $slug], array_slice(HENRIGR_Settings::trigger_states(), 0, 20)),
        ];
    }

    /**
     * Colonnes d'une table, ou null si elle n'existe pas.
     *
     * @return list<string>|null
     */
    public static function colonnes(string $table): ?array
    {
        global $wpdb;

        try {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lecture de structure, une fois par jour au plus
            if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
                return null;
            }

            $colonnes = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table));
            // phpcs:enable

            return array_values(array_map('strval', (array) $colonnes));
        } catch (\Throwable $e) {
            return null;
        }
    }
}

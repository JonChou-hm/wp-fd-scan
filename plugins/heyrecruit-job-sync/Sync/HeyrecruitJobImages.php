<?php

namespace heyrecruit\JobSync\Sync;

defined('ABSPATH') || exit;

/**
 * Holt Bilder aus Heyrecruit in die Mediathek.
 *
 * Kopie statt Verweis: die Stellenseiten kommen aus WordPress und sollen ohne
 * Heyrecruit stehen. Ein Verweis auf app.heyrecruit.de liesse jeden Besucher
 * dort anfragen, und faellt der Dienst aus, fehlte das Bild.
 *
 * Jede Adresse wird genau einmal geladen. Der Anhang traegt den Hash seiner
 * Quelladresse (Abschnitt 7 des Konzepts), eine bekannte Adresse liefert den
 * vorhandenen Anhang. Sonst wuechse uploads/ mit jedem Sync, und ein
 * Firmenbild, das alle Stellen zeigen, laege einmal pro Stelle in der
 * Mediathek.
 */
class HeyrecruitJobImages {

    /**
     * Meta am Anhang: md5 der Adresse, von der er geladen wurde.
     *
     * @var string
     */
    public const META_HASH = '_hr_image_hash';

    /**
     * Sekunden fuer einen Download. download_url() wartet ohne Angabe 300
     * Sekunden - ein einziges haengendes Bild liefe damit in die Sperre des
     * Laufs (HeyrecruitJobSyncService::LOCK_TIMEOUT).
     */
    private const DOWNLOAD_TIMEOUT = 20;

    /**
     * Ist ein Download in diesem Lauf gescheitert, versucht der Lauf keinen
     * weiteren. Ist der Bildserver weg, kostete sonst jedes Bild jeder Stelle
     * den vollen Timeout.
     *
     * @var bool
     */
    private $downloadFailed = false;

    /**
     * Der Anhang zu einer Bildadresse - aus der Mediathek oder frisch geladen.
     *
     * @param string $url
     * @param int $parentId Beitrag, dem ein neu geladenes Bild zugeordnet wird, 0 fuer keinen
     *
     * @return int Id des Anhangs, 0 wenn das Bild nicht zu laden war
     */
    public function import(string $url, int $parentId = 0): int {

        if ($url === '')
            return 0;

        $hash = md5($url);
        $known = $this->findByHash($hash);

        if ($known > 0)
            return $known;

        if ($this->downloadFailed)
            return 0;

        // Im Cron-Lauf und bei "Jetzt synchronisieren" sind die
        // Medienfunktionen des Backends nicht geladen.
        if (!function_exists('media_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $tmpFile = download_url($url, self::DOWNLOAD_TIMEOUT);

        if (is_wp_error($tmpFile)) {
            $this->downloadFailed = true;

            return 0;
        }

        // Der Dateiname kommt aus dem Pfad, ohne ?w=1920&h=600&fit=crop.
        // WordPress prueft daran und am Inhalt, ob es wirklich ein Bild ist.
        $attachmentId = media_handle_sideload([
            'name'     => wp_basename((string)wp_parse_url($url, PHP_URL_PATH)),
            'tmp_name' => $tmpFile,
        ], $parentId);

        if (is_wp_error($attachmentId) || (int)$attachmentId <= 0) {
            wp_delete_file($tmpFile);

            return 0;
        }

        update_post_meta((int)$attachmentId, self::META_HASH, $hash);

        return (int)$attachmentId;
    }

    /**
     * Hat der Sync diesen Anhang angelegt?
     *
     * @param int $attachmentId
     *
     * @return bool
     */
    public static function isOwn(int $attachmentId): bool {

        return $attachmentId > 0 && (string)get_post_meta($attachmentId, self::META_HASH, true) !== '';
    }

    /**
     * @param string $hash
     *
     * @return int 0, wenn keiner da ist
     */
    private function findByHash(string $hash): int {

        $attachments = get_posts([
            'post_type'        => 'attachment',
            'post_status'      => 'inherit',
            'numberposts'      => 1,
            'fields'           => 'ids',
            // Einmal pro Bild und Detailaufruf im Sync, nie beim Seitenaufruf.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_key'         => self::META_HASH,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'meta_value'       => $hash,
            'suppress_filters' => false,
            'no_found_rows'    => true,
        ]);

        if (!is_array($attachments) || $attachments === [])
            return 0;

        return (int)$attachments[0];
    }
}

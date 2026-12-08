<?php

namespace heyrecruit\JobSync\Sync;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\PostType\HeyrecruitJobPostType;

/**
 * Leitet die alten Detail-URLs auf die Stellenseiten weiter.
 *
 * `?jobId=4711&locationId=12` an der Detailseite ist die Adresse, unter der
 * eine Stelle bisher erreichbar war - verlinkt aus Bewerbungsmails, aus Social
 * Media, aus dem Google-Index und von fremden Seiten. Mit dem Sync liegt der
 * Inhalt unter einem eigenen Permalink; ohne diese Weiterleitung waere der
 * ganze Bestand an Verlinkungen entwertet.
 *
 * Bewusst ein 301 und kein 302: der alte Zustand kommt nicht zurueck, solange
 * Job Sync aktiv ist, und nur ein 301 gibt die Ranking-Signale weiter.
 */
final class HeyrecruitJobRouter {

    /**
     * Die beiden Query-Parameter, die HeyrecruitJobsOverviewController::
     * createJobDetailUrl() an die Detailseite haengt.
     *
     * @var string
     */
    public const LEGACY_JOB_PARAM = 'jobId';

    /**
     * @var string
     */
    public const LEGACY_LOCATION_PARAM = 'locationId';

    /**
     * Query-Parameter, die mit weitergegeben werden duerfen.
     *
     * Grosz- und Kleinschreibung bleibt erhalten - ein utm_source ist
     * kleingeschrieben, ein fremder Parameter muss es nicht sein.
     *
     * @var string
     */
    private const CARRY_KEY_PATTERN = '/^[A-Za-z0-9_\-]+$/';

    /**
     * Prioritaet 1, damit die Weiterleitung vor redirect_canonical() greift und
     * WordPress die Adresse nicht vorher noch einmal umschreibt.
     *
     * @return void
     */
    public function boot(): void {

        add_action('template_redirect', [$this, 'redirectLegacyJobUrl'], 1);
    }

    /**
     * @return void
     */
    public function redirectLegacyJobUrl(): void {

        $target = $this->legacyRedirectTarget();

        if ($target === '')
            return;

        wp_safe_redirect($target, 301);

        exit;
    }

    /**
     * Die Zieladresse - oder ein leerer String, wenn nicht weitergeleitet wird.
     *
     * Getrennt von redirectLegacyJobUrl(), weil die Entscheidung die ganze
     * Logik traegt und ohne wp_safe_redirect() und exit pruefbar sein muss.
     *
     * @return string
     */
    public function legacyRedirectTarget(): string {

        // Nur auf einer einzelnen Seite oder einem Beitrag. Auf Archiven und in
        // der Suche ist ein jobId-Parameter kein Detailaufruf.
        if (!is_singular())
            return '';

        // Sonst leitet die Zielseite auf sich selbst weiter, sobald jemand den
        // alten Parameter an den neuen Permalink haengt.
        if (get_post_type() === HeyrecruitJobPostType::POST_TYPE)
            return '';

        // Kein Nonce: das ist ein gewoehnlicher Link aus Mails und Suchtreffern,
        // kein Formular. Gelesen wird nur eine Zahl, und die Antwort ist eine
        // Weiterleitung auf einen oeffentlichen Permalink.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $jobId = isset($_GET[self::LEGACY_JOB_PARAM])
            ? (int)$_GET[self::LEGACY_JOB_PARAM]
            : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ($jobId <= 0)
            return '';

        $postId = HeyrecruitJobPostType::findPostId($jobId);

        if ($postId <= 0)
            return '';

        // Eine depublizierte Stelle behaelt die alte Seite: die rendert weiter
        // live aus der API und kann selbst entscheiden, was sie anzeigt. Ein 301
        // auf einen Entwurf waere eine Weiterleitung ins 404.
        if (get_post_status($postId) !== 'publish')
            return '';

        $permalink = (string)get_permalink($postId);

        if ($permalink === '')
            return '';

        $target = $this->withCarriedQueryArgs($permalink, $this->publishedLocationId($postId));

        /**
         * Filter heyrecruit_legacy_redirect_target
         *
         * Letzte Gelegenheit, die Weiterleitung zu aendern oder mit einem
         * leeren String abzuschalten - etwa auf einer Seite, die den Parameter
         * jobId fuer etwas anderes benutzt.
         *
         * @param string $target Zieladresse
         * @param int $jobId Heyrecruit-Job-Id aus der alten URL
         * @param int $postId Beitrag im Custom Post Type
         */
        $target = (string)apply_filters('heyrecruit_legacy_redirect_target', $target, $jobId, $postId);

        return $target;
    }

    /**
     * Der Standort aus der alten Adresse, wenn die Stelle dort veroeffentlicht
     * ist - sonst 0.
     *
     * Die Uebersicht verlinkt jede Stelle je Standort. Ohne locationId waehlte
     * das Formular der Stellenseite den ersten Standort vor: wer auf "Hamburg"
     * geklickt hatte, bewarb sich ohne Blick auf die Auswahl fuer Frankfurt.
     * Ein Standort, an dem die Stelle nicht (mehr) veroeffentlicht ist, faellt
     * weg - Heyrecruit lehnt eine Bewerbung dafuer mit 410 ab.
     *
     * @param int $postId
     *
     * @return int
     */
    private function publishedLocationId(int $postId): int {

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $locationId = isset($_GET[self::LEGACY_LOCATION_PARAM])
            ? (int)$_GET[self::LEGACY_LOCATION_PARAM]
            : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ($locationId <= 0)
            return 0;

        // Dieselbe Liste, aus der die Stellenseite ihre Standortauswahl baut.
        $options = get_post_meta($postId, HeyrecruitJobPostType::META_LOCATION_OPTIONS, true);

        if (!is_array($options))
            return 0;

        foreach ($options as $option) {

            if ((int)($option['company_location_id'] ?? 0) === $locationId)
                return $locationId;
        }

        return 0;
    }

    /**
     * Haengt die uebrigen Query-Parameter an die Zieladresse.
     *
     * jobId faellt weg - die Stelle steckt im Permalink. locationId bleibt nur
     * als der gepruefte Standort aus publishedLocationId(). Alles andere
     * bleibt: utm_source und Co. sind der Grund, warum in Heyrecruit
     * ueberhaupt Zahlen zu einer Quelle stehen, und ein Redirect, der sie
     * abschneidet, macht jede Kampagne unauswertbar.
     *
     * Gelesen wird der rohe Query-String, Paar fuer Paar, und nicht $_GET. In
     * 1.0.0 kam der Wert aus $_GET, und das hat ihn auf drei Wegen veraendert
     * (gegen WordPress-Core nachgemessen):
     * - Bei doppeltem Schluessel behaelt $_GET den letzten Wert. Jooble haengt
     *   seine utm-Werte hinter unsere; nach der 301 stand nur noch
     *   utm_source=jooble in der Adresse, und das Basis-Plugin, das wie Scope
     *   das erste Vorkommen nimmt, ordnete die Bewerbung Jooble zu.
     * - add_query_arg() kodiert die Werte nicht. Aus utm_campaign=Sommer%26Herbst
     *   wurde utm_campaign=Sommer und ein Parameter Herbst, aus %2B ein
     *   Leerzeichen.
     * - $_GET traegt in WordPress Slashes. Aus "Mitarbeiter's Choice" machte
     *   wp_safe_redirect() danach "Mitarbeiters Choice".
     *
     * Jedes Paar wird dekodiert und mit rawurlencode() neu kodiert. Das
     * aendert keinen Wert, bringt aber Zeichen, die wp_safe_redirect()
     * entfernen wuerde (ein unkodiertes Apostroph etwa), sicher durch.
     *
     * @param string $permalink
     * @param int $locationId Geprueft, 0 fuer keinen
     *
     * @return string
     */
    private function withCarriedQueryArgs(string $permalink, int $locationId): string {

        // Bereinigt wird je Paar unten und von wp_safe_redirect();
        // sanitize_text_field() auf den ganzen String wuerde die Kodierung
        // zerstoeren. wp_unslash(), weil wp_magic_quotes() auch $_SERVER mit
        // Slashes versieht.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $queryString = isset($_SERVER['QUERY_STRING']) ? wp_unslash((string)$_SERVER['QUERY_STRING']) : '';

        $carry = [];

        foreach (explode('&', $queryString) as $pair) {

            if ($pair === '')
                continue;

            $parts = explode('=', $pair, 2);
            $key = urldecode($parts[0]);

            if ($key === self::LEGACY_JOB_PARAM)
                continue;

            // An seiner Stelle in der Adresse und nur einmal, auch wenn der
            // Parameter doppelt kam.
            if ($key === self::LEGACY_LOCATION_PARAM) {

                if ($locationId > 0)
                    $carry[] = $key . '=' . $locationId;

                $locationId = 0;

                continue;
            }

            // Verschachtelte (filter[]=) und ungewoehnliche Schluessel werden
            // nicht weitergegeben: sie kommen aus keinem Link, den dieses
            // Plugin erzeugt.
            if (preg_match(self::CARRY_KEY_PATTERN, $key) !== 1)
                continue;

            $carry[] = isset($parts[1])
                ? $key . '=' . rawurlencode(urldecode($parts[1]))
                : $key;
        }

        if ($carry === [])
            return $permalink;

        // Mit einfachen Permalinks (?heyrecruit_job=...) steht schon ein ? in
        // der Adresse.
        return $permalink . (strpos($permalink, '?') === false ? '?' : '&') . implode('&', $carry);
    }
}

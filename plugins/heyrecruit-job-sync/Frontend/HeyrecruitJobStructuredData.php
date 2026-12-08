<?php

namespace heyrecruit\JobSync\Frontend;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\PostType\HeyrecruitJobPostType;
use heyrecruit\JobSync\Sync\HeyrecruitJobSyncService;

/**
 * Gibt die Google-for-Jobs-Auszeichnung der Stellenseite aus.
 *
 * Der Sync legt das JobPosting beim Schreiben ins Post-Meta, damit ein
 * Seitenaufruf die API nicht fragen muss. Drei Werte werden trotzdem erst hier
 * gesetzt, weil sie sich aendern koennen, ohne dass der Sync die Stelle neu
 * schreibt:
 *
 * - url: Beim Anlegen als Entwurf ist der Permalink noch ?p=123. Wird die
 *   Stelle danach nur veroeffentlicht, schreibt der Sync das Meta nicht neu,
 *   und auch ein geaenderter Slug ueber heyrecruit_job_post_type_slug kaeme
 *   sonst nie an.
 * - hiringOrganization: ein Pflichtfeld bei Google. Es kommt aus einer Option,
 *   die jeder Bestandsabgleich erneuert - eine Umbenennung der Firma soll auf
 *   allen Stellen ankommen, nicht nur auf den gerade geaenderten.
 * - datePosted: ebenfalls Pflicht. Fehlt das Veroeffentlichungsdatum der API,
 *   ist das Datum des Beitrags die ehrlichste Auskunft.
 */
final class HeyrecruitJobStructuredData {

    /**
     * @return void
     */
    public function boot(): void {

        add_action('wp_head', [$this, 'render']);
    }

    /**
     * @return void
     */
    public function render(): void {

        if (!is_singular(HeyrecruitJobPostType::POST_TYPE))
            return;

        $data = $this->forPost((int)get_queried_object_id());

        if ($data === [])
            return;

        // JSON_HEX_TAG, weil die Beschreibung HTML traegt: ein "</script>" im
        // Stellentext beendete sonst den Block, und der Rest landete als
        // Markup auf der Seite.
        $json = wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);

        if (!is_string($json) || $json === '')
            return;

        // wp_print_inline_script_tag() statt echo: WordPress baut das Tag und
        // escaped die Attribute. Den Inhalt escaped es nicht - das leistet
        // JSON_HEX_TAG oben.
        wp_print_inline_script_tag($json, ['type' => 'application/ld+json']);
    }

    /**
     * Die Auszeichnung eines Beitrags, so wie sie ausgegeben wird.
     *
     * @param int $postId
     *
     * @return array<string, mixed> Leer, wenn nichts ausgegeben werden soll
     */
    public function forPost(int $postId): array {

        // Nur veroeffentlichte Stellen. Ein Entwurf ist nicht oeffentlich, und
        // eine depublizierte Stelle darf bei Google nicht als offen stehen.
        if ($postId <= 0 || get_post_status($postId) !== 'publish')
            return [];

        $data = get_post_meta($postId, HeyrecruitJobPostType::META_STRUCTURED_DATA, true);

        if (!is_array($data) || $data === [])
            return [];

        $permalink = (string)get_permalink($postId);

        if ($permalink !== '')
            $data['url'] = $permalink;

        $organization = $this->organization($data['hiringOrganization'] ?? null);

        if ($organization !== [])
            $data['hiringOrganization'] = $organization;
        else
            unset($data['hiringOrganization']);

        if (empty($data['datePosted'])) {

            $date = (string)get_post_time('Y-m-d', true, $postId);

            if ($date !== '')
                $data['datePosted'] = $date;
        }

        /**
         * Filter heyrecruit_job_structured_data
         *
         * Letzte Gelegenheit, die Auszeichnung zu aendern. Ein leeres Array
         * schaltet die Ausgabe ab - etwa auf einer Seite, deren SEO-Plugin
         * selbst ein JobPosting ausgibt.
         *
         * @param array $data Das JobPosting
         * @param int $postId Beitrag im Custom Post Type
         */
        $data = apply_filters('heyrecruit_job_structured_data', $data, $postId);

        return is_array($data) ? $data : [];
    }

    /**
     * hiringOrganization in dieser Reihenfolge: das Unternehmen aus Heyrecruit
     * (vom Sync abgelegt), die Angabe aus der Auszeichnung der API, zuletzt
     * der Name der WordPress-Seite. Ohne Namen gibt Google die Stelle nicht
     * aus - der Seitenname ist dann besser als nichts.
     *
     * @param mixed $fromMarkup
     *
     * @return array<string, string>
     */
    private function organization($fromMarkup): array {

        $stored = get_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . HeyrecruitJobSyncService::OPTION_ORGANIZATION);

        if (is_array($stored) && trim((string)($stored['name'] ?? '')) !== '')
            return $stored;

        if (is_array($fromMarkup) && trim((string)($fromMarkup['name'] ?? '')) !== '')
            return $fromMarkup;

        $siteName = trim(html_entity_decode((string)get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($siteName === '')
            return [];

        return [
            '@type'  => 'Organization',
            'name'   => $siteName,
            'sameAs' => (string)home_url('/'),
        ];
    }
}

<?php

namespace heyrecruit\JobSync\Api;

defined('ABSPATH') || exit;

use heyrecruit\Controller\HeyrecruitRestApiController;

/**
 * Die Lesezugriffe, die nur der Sync braucht.
 *
 * Bewusst neben HeyrecruitRestApiController statt darin: dessen getHrJobs()
 * filtert hart auf veroeffentlichte Stellen und legt jede Detailantwort in
 * $_SESSION ab. Fuer den Bestandsabgleich ist beides falsch - er braucht auch
 * die unveroeffentlichten Stellen, und 120 Detailantworten in der Session eines
 * Cron-Laufs sind nur Speicher ohne Nutzen.
 */
class HeyrecruitSyncApiController extends HeyrecruitRestApiController {

    /**
     * Der Sync laeuft im Cron, nicht waehrend eines Seitenaufbaus - hier wartet
     * niemand vor dem Bildschirm. Der kurze Renderer-Timeout waere hier zu
     * knapp, sobald eine Firma viele Stellen hat.
     */
    private const SYNC_TIMEOUT = 25;

    /**
     * Eine Seite der Stellenliste, inklusive der unveroeffentlichten.
     *
     * status=all ist der Kern: ohne den Parameter kennt der Sync nur die live
     * geschalteten Stellen und koennte einen Beitrag nie als Entwurf anlegen.
     *
     * @param int $page
     * @param string $language
     *
     * @return array<string, mixed>
     */
    public function fetchJobIndexPage(int $page = 1, string $language = 'de'): array {

        $result = $this->curlGet('jobs/index', [
            'status'            => 'all',
            'archived'          => 0,
            'virtual_locations' => 1,
            'language'          => $language,
            'page'              => max(1, $page),
        ], self::SYNC_TIMEOUT);

        if ($this->isUnreachable($result))
            return ['ok' => false, 'unreachable' => true, 'jobs' => [], 'pagination' => []];

        // ok haengt am Erfolgsmerkmal der Antwort, nicht daran, ob Stellen
        // dabei sind. Der Unterschied entscheidet ueber das Depublizieren: ein
        // 403 - etwa weil dem Token get_all_jobs fehlt - liefert ebenfalls
        // keine Stellen, ist aber kein leerer Bestand.
        $ok = ($result['status'] ?? null) === 'success' && isset($result['data']);

        return [
            'ok'         => $ok,
            'jobs'       => $ok && is_array($result['data']['jobs'] ?? null) ? $result['data']['jobs'] : [],
            'pagination' => $ok && is_array($result['data']['pagination'] ?? null) ? $result['data']['pagination'] : [],
        ];
    }

    /**
     * Eine Stelle im Detail, ohne den Session-Cache des Lesepfads.
     *
     * @param int $jobId
     * @param int $locationId
     * @param string $language
     *
     * @return array<string, mixed>
     */
    public function fetchJobDetail(int $jobId, int $locationId, string $language = 'de'): array {

        if ($jobId <= 0 || $locationId <= 0)
            return [];

        $result = $this->curlGet('jobs/view', [
            'job_id'              => $jobId,
            'company_location_id' => $locationId,
            'language'            => $language,
        ], self::SYNC_TIMEOUT);

        if ($this->isUnreachable($result))
            return ['unreachable' => true];

        $data = $result['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * Das Unternehmen als schema.org-Organization, fuer hiringOrganization.
     *
     * Google verlangt das Feld in jedem JobPosting. Die Auszeichnung aus
     * jobs/view bringt es nur mit, wenn der Standort ein aktives
     * Google-for-Jobs-Posting hat - fuer alle anderen Stellen baut der Mapper
     * die Auszeichnung selbst und hat dafuer keine Firmendaten. companies/view
     * liefert name, website und logo (RestComponent::getCompanyDetails()).
     *
     * Der Name wird dekodiert: das Backend escaped ihn an anderer Stelle mit
     * h(), und ein "M&amp;M GmbH" stuende sonst so in der Google-Karte.
     *
     * @return array<string, string> Leer, wenn die API keinen Namen liefert
     */
    public function fetchOrganization(): array {

        $company = $this->getCompany();

        $name = trim(html_entity_decode((string)($company['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($name === '')
            return [];

        $organization = [
            '@type' => 'Organization',
            'name'  => $name,
        ];

        foreach (['sameAs' => 'website', 'logo' => 'logo'] as $schemaKey => $companyKey) {

            $url = trim((string)($company[$companyKey] ?? ''));

            if (preg_match('#^https?://#i', $url) === 1)
                $organization[$schemaKey] = esc_url_raw($url);
        }

        return $organization;
    }

    /**
     * Kam die Antwort gar nicht zustande?
     *
     * Der Unterschied zaehlt: eine leere Antwort heisst "diese Stelle gibt es
     * nicht mehr", ein Ausfall heisst "wir wissen es nicht". Nur im ersten Fall
     * darf der Sync einen Beitrag depublizieren.
     *
     * @param array<string, mixed> $result
     *
     * @return bool
     */
    protected function isUnreachable(array $result): bool {

        return !empty($result[self::UNREACHABLE_KEY]);
    }
}

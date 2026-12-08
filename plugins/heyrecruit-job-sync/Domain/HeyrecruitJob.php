<?php

namespace heyrecruit\JobSync\Domain;

defined('ABSPATH') || exit;

/**
 * Eine Stelle, unabhaengig davon, woher sie kommt.
 *
 * Der Sync baut daraus einen Beitrag im Custom Post Type, die Shortcodes des
 * Basis-Plugins lesen weiter direkt aus den API-Arrays. Solange nur eine Seite den Typ nutzt,
 * ist das eine Vorbereitung - die zweite Implementierung (PostJobRepository)
 * kommt erst, wenn die Templates auf ein Interface umgestellt sind.
 *
 * Bewusst ohne Setter und ohne Konstruktor-Argumente: der Mapper ist der
 * einzige, der die Felder fuellt, und er fuellt sie alle.
 */
final class HeyrecruitJob {

    /**
     * @var int
     */
    public int $jobId = 0;

    /**
     * Der Standort, aus dem die Detaildaten geholt wurden. Bei einem Beitrag pro
     * Stelle ist das der erste aktive - die uebrigen stehen in $locations.
     *
     * @var int
     */
    public int $primaryLocationId = 0;

    /**
     * Alle Standorte der Stelle, normalisiert.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $locations = [];

    /**
     * @var string
     */
    public string $title = '';

    /**
     * @var string
     */
    public string $subtitle = '';

    /**
     * @var string
     */
    public string $department = '';

    /**
     * @var array<int, string>
     */
    public array $employmentTypes = [];

    /**
     * @var float|null
     */
    public ?float $salaryMin = null;

    /**
     * @var float|null
     */
    public ?float $salaryMax = null;

    /**
     * @var string
     */
    public string $salaryType = '';

    /**
     * "Gehalt auf der Karriereseite anzeigen" (salary_public_visible).
     *
     * @var bool
     */
    public bool $salaryPublicVisible = false;

    /**
     * Gehalt nicht an Multiposting-Partner (salary_excluded_from_multiposting).
     * Fehlt das Flag, gilt es wie im Backend als gesetzt.
     *
     * @var bool
     */
    public bool $salaryExcludedFromMultiposting = true;

    /**
     * @var string
     */
    public string $remote = '';

    /**
     * Aus job_sections gerendertes HTML fuer post_content.
     *
     * @var string
     */
    public string $contentHtml = '';

    /**
     * @var string
     */
    public string $publishDate = '';

    /**
     * Vergleichswert des Sync. Aendert sich der Wert nicht, wird die Stelle
     * nicht erneut im Detail geholt.
     *
     * @var string
     */
    public string $lastModification = '';

    /**
     * Mindestens ein Standort ist veroeffentlicht.
     *
     * @var bool
     */
    public bool $active = false;

    /**
     * @var string
     */
    public string $internalTitle = '';

    /**
     * @var string
     */
    public string $imageUrl = '';

    /**
     * Die Videos des media-Abschnitts, in der Reihenfolge der Antwort.
     *
     * Getrennt vom gerenderten Text, damit sie nicht verloren sind, falls das
     * Frontend sie anders einbetten will als der Sync sie schreibt - etwa
     * hinter einem Consent-Manager, so wie die von Heyrecruit gehostete
     * Karriereseite es tut.
     *
     * @var array<int, string>
     */
    public array $videoUrls = [];

    /**
     * Die Auszeichnung, wie die API sie liefert - oder null, wenn der Standort
     * kein aktives Google-for-Jobs-Posting hat. Der zweite Fall ist der
     * haeufigere, deshalb baut der Mapper sie dann selbst.
     *
     * @var array<string, mixed>|null
     */
    public ?array $structuredData = null;

    /**
     * Nur die veroeffentlichten Standorte.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeLocations(): array {

        return array_values(array_filter($this->locations, static function (array $location): bool {
            return !empty($location['active']);
        }));
    }

    /**
     * Staedte fuer die Taxonomie hr_location - ohne Duplikate und ohne Leere.
     *
     * Auch inaktive Standorte zaehlen mit: der Beitrag verschwindet nicht aus
     * "Jobs in Frankfurt", nur weil einer von drei Standorten offline ist.
     *
     * @return array<int, string>
     */
    public function cities(): array {

        $cities = [];

        foreach ($this->locations as $location) {

            $city = trim((string)($location['city'] ?? ''));

            if ($city !== '')
                $cities[$city] = $city;
        }

        return array_values($cities);
    }

    /**
     * Die Definition des Bewerbungsformulars, dekodiert.
     *
     * Wandert in Post-Meta und wird bei jedem Sync erneuert. Damit ist es keine
     * eingefrorene Kopie, wie Abschnitt 7 sie zu Recht ablehnt, sondern ein
     * Zwischenspeicher mit der Standzeit des Cron-Takts - und die Stellenseite
     * kann das Formular ohne einen API-Aufruf pro Seitenaufruf ausliefern.
     *
     * Bewusst als Array und nicht als JSON-String: update_metadata() ruft
     * intern wp_unslash(), und das frisst die Escapes des JSON. Gemessen am
     * Testaccount kamen von 9161 Bytes 9109 zurueck, json_decode() lieferte
     * NULL - und das Formular rendert dann lautlos ohne ein einziges Feld.
     * Verlustfrei wird aber auch das Array erst mit wp_slash(): wp_unslash()
     * laeuft ueber jeden String darin, und modal_value ist selbst JSON.
     *
     * @var array<int, mixed>
     */
    public array $formDefinition = [];

    /**
     * Die veroeffentlichten Standorte in der Form, die der Bestands-Renderer
     * erwartet.
     *
     * HeyrecruitJobDetailController::displaySelectLocation() liest
     * $job['active_company_location_jobs'] mit verschachteltem
     * company_location. Die Umbenennung hier ist der Preis dafuer, den
     * Standort-Waehler wiederzuverwenden statt ihn nachzubauen.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeLocationOptions(): array {

        $options = [];

        foreach ($this->activeLocations() as $location) {

            $options[] = [
                'company_location_id' => (int)($location['id'] ?? 0),
                'company_location'    => [
                    'id'            => (int)($location['id'] ?? 0),
                    'city'          => (string)($location['city'] ?? ''),
                    'postal_code'   => (string)($location['postalCode'] ?? ''),
                    'street'        => (string)($location['street'] ?? ''),
                    'street_number' => (string)($location['streetNumber'] ?? ''),
                    'state'         => (string)($location['state'] ?? ''),
                    'country'       => (string)($location['country'] ?? ''),
                    'full_address'  => (string)($location['fullAddress'] ?? ''),
                ],
            ];
        }

        return $options;
    }

    /**
     * @return array<int, int>
     */
    public function locationIds(): array {

        return array_values(array_map(static function (array $location): int {
            return (int)($location['id'] ?? 0);
        }, $this->locations));
    }
}

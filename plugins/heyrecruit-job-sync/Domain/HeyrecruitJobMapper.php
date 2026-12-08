<?php

namespace heyrecruit\JobSync\Domain;

defined('ABSPATH') || exit;

/**
 * Uebersetzt die API-Antworten in HeyrecruitJob und in die Auszeichnung fuer das
 * Frontend.
 *
 * Ruehrt bewusst nichts in der Datenbank an - dadurch ist der ganze
 * Feld-Wirrwarr ohne WordPress testbar, und der Sync-Service kann sich auf das
 * Schreiben beschraenken.
 */
final class HeyrecruitJobMapper {

    /**
     * Stand des Renderings von post_content.
     *
     * Steht in der Signatur des Bestandsabgleichs. Ohne ihn kaeme eine
     * Korrektur am Rendering erst an, wenn die Stelle in Heyrecruit bearbeitet
     * wird - last_modification bewegt sich ja nicht. Erhoehen, sobald sich die
     * Ausgabe von renderSections() oder structuredData() aendert: der naechste
     * Lauf holt dann jede Stelle einmal neu.
     *
     * 2: Ueberschriften bleiben zwischen ihren Absaetzen.
     * 3: Gehalt in der Auszeichnung nur noch nach den Regeln des Backends.
     *    Derselbe Neuabruf schreibt Formular und Standortauswahl bestehender
     *    Seiten mit wp_slash() und nach dem aktuellen Veroeffentlichungsstand.
     * 4: Bilder im Text als Bild-Bloecke aus der Mediathek. Derselbe Neuabruf
     *    setzt das Kopfbild als Beitragsbild.
     */
    public const RENDER_VERSION = 4;

    /**
     * Was aus google_for_jobs.structured_data uebernommen wird.
     *
     * Allowlist statt blindem Durchreichen: kommt im Backend ein Feld hinzu,
     * landet es nicht ungeprueft im Frontend. url, directApply und validThrough
     * setzt structuredData() selbst und stehen deshalb nicht in der Liste.
     */
    private const STRUCTURED_DATA_ALLOWLIST = [
        '@context',
        '@type',
        'title',
        'description',
        'identifier',
        'datePosted',
        'employmentType',
        'hiringOrganization',
        'jobLocation',
        'jobLocationType',
        'applicantLocationRequirements',
        'baseSalary',
    ];

    /**
     * Gehaltseinheit aus Heyrecruit auf den unitText von schema.org. Was hier
     * fehlt, bekommt wie im Backend kein Gehalt in der Auszeichnung.
     */
    private const SALARY_UNIT_SCHEMA = [
        'hour'  => 'HOUR',
        'month' => 'MONTH',
        'year'  => 'YEAR',
    ];

    /**
     * Beschaeftigungsart aus Heyrecruit auf die von Google dokumentierten Werte.
     *
     * Google kennt kein APPRENTICESHIP; eine Ausbildung ist eine
     * Vollzeit-Beschaeftigung und wird deshalb so ausgezeichnet. Ohne diese
     * Tabelle laeuft alles ausser "Teilzeit" und "Werkstudent" in einen
     * FULL_TIME-Default - genau der Fehler, der im Backend steckt.
     */
    private const EMPLOYMENT_TYPE_SCHEMA = [
        'vollzeit'        => 'FULL_TIME',
        'full-time'       => 'FULL_TIME',
        'ausbildung'      => 'FULL_TIME',
        'apprenticeship'  => 'FULL_TIME',
        'teilzeit'        => 'PART_TIME',
        'part-time'       => 'PART_TIME',
        'werkstudent'     => 'PART_TIME',
        'working student' => 'PART_TIME',
        'praktikum'       => 'INTERN',
        'internship'      => 'INTERN',
        'freelancer'      => 'CONTRACTOR',
        'projektarbeit'   => 'CONTRACTOR',
        'project work'    => 'CONTRACTOR',
        'aushilfe'        => 'TEMPORARY',
        'temporary'       => 'TEMPORARY',
        'befristet'       => 'TEMPORARY',
        'zeitarbeit'      => 'TEMPORARY',
        'anue'            => 'TEMPORARY',
    ];

    /**
     * Abschnitte, die nicht in post_content gehoeren.
     *
     * header traegt Titel, Untertitel und Bild - alles eigene Felder des
     * Beitrags. form ist das Bewerbungsformular: es kommt live nachgeladen, und
     * seine Ueberschrift ("Jetzt bewerben") hat im gespeicherten Text nichts zu
     * suchen, weil der Knopf woanders steht.
     */
    private const SKIPPED_SECTION_TYPES = [
        'header',
        'form',
    ];

    /**
     * Elementtypen, die nicht in post_content gehoeren.
     *
     * Beide gegen eine echte Antwort geprueft:
     * - form traegt die komplette Formulardefinition als JSON (im Testaccount
     *   9161 Zeichen) und wird live nachgeladen.
     * - social_links traegt seine Konfiguration als JSON im text-Feld
     *   ({"title":"Social Links","icon":...}) - ungefiltert landete der Rohwert
     *   escaped im Beitrag.
     *
     * video und image stehen hier bewusst NICHT: die von Heyrecruit gehostete
     * Karriereseite zeigt beides, und mit dem Sync ersetzt die WordPress-Seite
     * genau diese. Das Bild des header-Abschnitts wird Beitragsbild, der
     * Abschnitt selbst bleibt draussen (SKIPPED_SECTION_TYPES).
     */
    private const SKIPPED_ELEMENT_TYPES = [
        'form',
        'social_links',
    ];

    /**
     * Beispielbilder von Heyrecruit statt eines Bilds des Kunden.
     *
     * Hat ein Kunde kein eigenes Kopf- oder Firmenbild hinterlegt, setzt das
     * Backend ein Stockfoto aus seinem img/-Verzeichnis ein
     * (CompanyImagesTable::getDefaultHeaderImage(), is_default): ein
     * Bergpanorama als Kopfbild, ein Buero als Firmenbild. Hochgeladene Bilder
     * liegen unter images/files/. Auf der Karriereseite fuellt das Beispielbild
     * eine Luecke im Layout - in der Mediathek des Kunden und ueber jeder
     * Stelle waere es ein fremdes Foto.
     */
    private const SAMPLE_IMAGE_PATH = '#/images/img/#';

    /**
     * Embed-URLs bekannter Anbieter auf die Adresse, die WordPress per oEmbed
     * aufloesen kann.
     *
     * Ein iframe kaeme hier nicht durch: gemessen an WordPress 7.1 entfernt
     * wp_filter_post_kses() ihn restlos, sobald ein Benutzer ohne
     * unfiltered_html speichert - auf Multisite ist das jeder Seiten-Admin.
     * Der Cron-Lauf haette ihn behalten, ein Klick auf "Jetzt
     * synchronisieren" nicht. Der Embed-Block uebersteht beides, und die
     * Einbettung baut WordPress selbst.
     */
    private const OEMBED_PATTERNS = [
        '#^https?://(?:www\.)?youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{6,20})#i'
            => ['https://www.youtube.com/watch?v=%s', 'youtube'],
        '#^https?://player\.vimeo\.com/video/([0-9]{6,15})#i'
            => ['https://vimeo.com/%s', 'vimeo'],
    ];

    /**
     * Elemente, die fuer sich noch kein Inhalt sind.
     *
     * Eine Ueberschrift, nach der im Abschnitt nichts mehr kommt, faellt weg -
     * eine leere "Deine Aufgaben"-Zeile ist Rauschen. Im Testaccount betraf das
     * drei von sieben Abschnitten.
     */
    private const HEADING_ELEMENT_TYPES = [
        'h1',
        'h2',
        'h3',
    ];

    /**
     * So viele Orte gehen hoechstens in die Auszeichnung.
     *
     * Der Testaccount haengt eine Stelle an 251 Standorte. Ungedeckelt ergibt
     * das 86 KB JSON-LD auf jeder Stellenseite - Ladezeit und Crawl-Budget
     * fuer eine Liste, die Google in dieser Laenge ohnehin nicht als
     * Standortsignal liest. Ueber heyrecruit_structured_data_max_locations
     * anpassbar; die Taxonomie behaelt alle Staedte.
     */
    private const MAX_STRUCTURED_DATA_LOCATIONS = 25;

    /**
     * Die schmale Sicht aus jobs/index - alles, was der Bestandsabgleich braucht,
     * ohne einen Detailaufruf.
     *
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>|null null, wenn der Eintrag keine Job-Id hat
     */
    public function summaryFromIndexEntry(array $entry): ?array {

        $jobId = (int)($entry['id'] ?? 0);

        if ($jobId <= 0)
            return null;

        $locations = $this->normalizeLocations($entry['company_location_jobs'] ?? []);

        $active = false;

        foreach ($locations as $location) {
            if (!empty($location['active'])) {
                $active = true;
                break;
            }
        }

        return [
            'jobId'            => $jobId,
            'lastModification' => (string)($entry['last_modification'] ?? ''),
            'locations'        => $locations,
            'active'           => $active,
        ];
    }

    /**
     * Baut die Stelle aus einer jobs/view-Antwort.
     *
     * Die Standortliste kommt aus dem Bestandsabgleich mit, weil jobs/view nur
     * den angefragten Standort im Detail liefert - fuer die Taxonomie brauchen
     * wir aber alle.
     *
     * @param array<string, mixed> $payload
     * @param array<int, array<string, mixed>> $knownLocations
     * @param callable|null $imageSource s. renderSections()
     *
     * @return HeyrecruitJob|null null, wenn Job-Id oder Titel fehlen
     */
    public function fromDetail(array $payload, array $knownLocations = [], ?callable $imageSource = null): ?HeyrecruitJob {

        $jobId = (int)($payload['id'] ?? 0);
        $strings = $payload['job_strings'][0] ?? [];
        $title = trim((string)($strings['title'] ?? ''));

        // Ohne Titel gibt es keinen sinnvollen Beitrag und keinen Slug. Das ist
        // der einzige Fall, in dem der Sync eine Stelle stillschweigend
        // ueberspringt - er wird als Fehler gezaehlt.
        if ($jobId <= 0 || $title === '')
            return null;

        $job = new HeyrecruitJob();

        $job->jobId = $jobId;
        $job->title = $title;
        $job->subtitle = trim((string)($strings['subtitle'] ?? ''));
        $job->department = trim((string)($strings['department'] ?? ''));
        $job->employmentTypes = $this->splitEmployment((string)($strings['employment'] ?? ''));
        $job->internalTitle = trim((string)($payload['internal_title'] ?? ''));
        $job->remote = trim((string)($payload['remote'] ?? ''));
        $job->salaryType = trim((string)($payload['salary_type'] ?? ''));
        $job->salaryMin = $this->toNullableFloat($payload['salary_min'] ?? null);
        $job->salaryMax = $this->toNullableFloat($payload['salary_max'] ?? null);
        $job->salaryPublicVisible = !empty($payload['salary_public_visible']);
        $job->salaryExcludedFromMultiposting = (bool)($payload['salary_excluded_from_multiposting'] ?? true);
        $job->lastModification = (string)($payload['last_modification'] ?? '');
        $job->contentHtml = $this->renderSections($payload['job_sections'] ?? [], $imageSource);
        $job->imageUrl = $this->headerImageUrl($payload['job_sections'] ?? []);
        $job->videoUrls = $this->videoUrls($payload['job_sections'] ?? []);
        $job->formDefinition = $this->formDefinition($payload['job_sections'] ?? []);

        $payloadLocations = $this->normalizeLocations($payload['company_location_jobs'] ?? []);

        $job->locations = $this->mergeLocations($knownLocations, $payloadLocations);

        $active = $job->activeLocations();

        $job->active = $active !== [];
        $job->primaryLocationId = (int)($active[0]['id'] ?? ($job->locations[0]['id'] ?? 0));
        $job->publishDate = $this->toUtcDateTime((string)($active[0]['publishDate'] ?? ''));

        $structuredData = $payload['google_for_jobs']['structured_data'] ?? null;

        // Das Backend liefert hier false, wenn der Standort kein aktives
        // Google-for-Jobs-Posting hat - und das ist der haeufigere Fall.
        $job->structuredData = is_array($structuredData) && $structuredData !== []
            ? $structuredData
            : null;

        return $job;
    }

    /**
     * job_sections zu post_content.
     *
     * Der header-Abschnitt bleibt draussen: Titel, Untertitel und Bild sind
     * eigene Felder des Beitrags, im Text waeren sie doppelt. Die Ueberschrift
     * einer Section wird um eine Ebene abgesenkt, weil der Beitragstitel die h1
     * der Seite ist.
     *
     * Die Elemente bleiben in ihrer Reihenfolge. Ein Abschnitt kann mehrere
     * Ueberschriften tragen, und bis RENDER_VERSION 2 standen sie alle vor dem
     * ersten Absatz - beim Kunden (Feedback vom 23.10.2026) "Ihre Aufgaben:",
     * "Ihr Profil:" und "Wir bieten:" gesammelt ueber dem Anzeigentext, dazu
     * eine Zwischenzeile aus der Mitte des Texts direkt unter dem Titel, die
     * wie ein zweiter Stellentitel aussah.
     *
     * Bilder brauchen eine Quelle, die sie in die Mediathek holt: sie bekommt
     * die Adresse in Heyrecruit und liefert ['id' => Anhang, 'url' => Adresse
     * in WordPress] oder null. Das Laden ist Schreiben und gehoert in den
     * Sync-Service, nicht hierher. Ohne Quelle oder ohne Anhang steht kein
     * Bild im Text.
     *
     * @param array<int, array<string, mixed>> $sections
     * @param callable|null $imageSource
     *
     * @return string
     */
    public function renderSections(array $sections, ?callable $imageSource = null): string {

        $html = '';

        foreach ($sections as $section) {

            if (in_array((string)($section['section_type'] ?? ''), self::SKIPPED_SECTION_TYPES, true))
                continue;

            // Eine Ueberschrift wartet, bis nach ihr Inhalt kommt, und landet
            // dann direkt davor. Was am Ende des Abschnitts noch wartet, hat
            // keinen Inhalt und faellt weg. Das erledigt in einer Regel mehrere
            // Faelle: den media-Abschnitt, von dem nur "Medien" uebrig bliebe,
            // den company_info-Abschnitt, der sonst in jedem Beitrag mit dem
            // Firmennamen anfaengt, und leere Textbloecke, die im Backend
            // angelegt aber nie gefuellt wurden.
            $pendingHeadings = '';

            foreach ($section['job_section_elements'] ?? [] as $element) {

                $rendered = $this->renderElement($element, $imageSource);

                if ($rendered === '')
                    continue;

                if (in_array((string)($element['element_type'] ?? ''), self::HEADING_ELEMENT_TYPES, true)) {
                    $pendingHeadings .= $rendered;

                    continue;
                }

                $html .= $pendingHeadings . $rendered;
                $pendingHeadings = '';
            }
        }

        return trim($html);
    }

    /**
     * Die Auszeichnung fuer das Frontend.
     *
     * @param HeyrecruitJob $job
     * @param string $permalink Die Adresse, unter der die Stelle beim Kunden liegt.
     * @param bool $directApply Findet die Bewerbung auf dieser Seite statt?
     * @param string $validThrough Leer lassen, solange die Stelle laeuft.
     *
     * @return array<string, mixed>
     */
    public function structuredData(
        HeyrecruitJob $job,
        string        $permalink,
        bool          $directApply = true,
        string        $validThrough = ''
    ): array {

        $data = $job->structuredData !== null
            ? $this->decodeApiStrings($this->filterAllowed($job->structuredData))
            : $this->buildStructuredData($job);

        // Der Titel kommt wie die Beschreibung aus unseren eigenen Daten: in
        // der Auszeichnung steht damit derselbe Titel wie ueber dem Beitrag.
        if ($job->title !== '')
            $data['title'] = $job->title;

        // Der Identifier bezeichnet die Stelle. Die API setzt dort die Id der
        // Firma ein (JobComponent::getGoogle4JobsStructuredData(),
        // "value" => $job->company->id) - dann tragen alle Stellen eines
        // Kunden denselben Identifier. In einer echten Installation gesehen:
        // "value": 4568 auf jeder Stellenseite des Testaccounts.
        $data['identifier'] = [
            '@type' => 'PropertyValue',
            'name'  => (string)($data['identifier']['name'] ?? 'Heyrecruit'),
            'value' => (string)$job->jobId,
        ];

        // Immer ueberschreiben, nie ergaenzen: die API traegt hier die
        // Heyrecruit-Anzeige ein, im Zweifel sogar mit preview=1. Wer den Wert
        // durchreicht, laesst die Kundenseite gegen die eigene Quelle antreten.
        //
        // An einer veroeffentlichten Stelle des Testaccounts nachgesehen:
        // "https://<sub>.heyrecruit.de/?page=job&id=121986&location=43944&preview=1".
        $data['url'] = $permalink;
        $data['directApply'] = $directApply;

        // Auch die Beschreibung kommt aus unserem eigenen Rendering, selbst
        // wenn die API eine mitliefert: deren Wert ist HTML-escaped
        // ("&lt;h2&gt;...&lt;/h2&gt;", im Backend h($description)). Google
        // zeigt die Tags dann als Text in der Karte. Nebeneffekt: die
        // Beschreibung ist dieselbe, egal ob der Kunde Google-for-Jobs-
        // Multiposting eingeschaltet hat oder nicht.
        unset($data['description']);

        if ($job->contentHtml !== '')
            $data['description'] = $job->contentHtml;

        // validThrough aus der API ist eine Konstante (zwei Jahre in die Zukunft,
        // fester Tag) und damit eine Falschangabe. Weglassen heisst fuer Google
        // "laeuft weiter" - das ist fuer eine aktive Stelle richtig. Nur beim
        // Depublizieren setzt der Aufrufer ein Datum in der Vergangenheit.
        unset($data['validThrough']);

        if ($validThrough !== '')
            $data['validThrough'] = $validThrough;

        if (isset($data['jobLocation']) && is_array($data['jobLocation']))
            $data['jobLocation'] = $this->withoutEmptyAddressParts($data['jobLocation']);

        return $this->capLocations($data);
    }

    /**
     * Deckelt die Ortsliste der Auszeichnung.
     *
     * Eine Stelle an 251 Standorten - im Testaccount der Normalfall - ergibt
     * ungedeckelt 86 KB JSON-LD auf jeder Stellenseite. Gilt fuer die eigene
     * und fuer die aus der API uebernommene Auszeichnung; die Taxonomie
     * behaelt alle Staedte, dort ist die Liste der SEO-Nutzen.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function capLocations(array $data): array {

        $jobLocation = $data['jobLocation'] ?? null;

        // Ein einzelner Ort ist ein Objekt, keine Liste - dann ist nichts zu tun.
        if (!is_array($jobLocation) || !isset($jobLocation[0]))
            return $data;

        /**
         * Filter heyrecruit_structured_data_max_locations
         *
         * Hoechstzahl der Orte in der JobPosting-Auszeichnung. 0 oder kleiner
         * schaltet die Deckelung ab.
         *
         * @param int $maxLocations
         */
        $maxLocations = (int)apply_filters(
            'heyrecruit_structured_data_max_locations',
            self::MAX_STRUCTURED_DATA_LOCATIONS
        );

        if ($maxLocations > 0 && count($jobLocation) > $maxLocations)
            $data['jobLocation'] = array_slice($jobLocation, 0, $maxLocations);

        return $data;
    }

    /**
     * Vereinheitlicht company_location_jobs.
     *
     * Die Standort-Id steht je nach Endpunkt an zwei Stellen: jobs/view liefert
     * company_location_id direkt am Eintrag, in der Listenantwort haengt sie am
     * verschachtelten company_location. Beide Formen kommen vor.
     *
     * @param mixed $companyLocationJobs
     *
     * @return array<int, array<string, mixed>>
     */
    public function normalizeLocations($companyLocationJobs): array {

        if (!is_array($companyLocationJobs))
            return [];

        $locations = [];

        foreach ($companyLocationJobs as $entry) {

            if (!is_array($entry))
                continue;

            $companyLocation = is_array($entry['company_location'] ?? null)
                ? $entry['company_location']
                : [];

            $locationId = (int)($entry['company_location_id'] ?? ($companyLocation['id'] ?? 0));

            if ($locationId <= 0)
                continue;

            $locations[$locationId] = [
                'id'          => $locationId,
                // Fehlt das Feld, gilt der Standort als aktiv: die Listenantwort
                // liefert ohne status=all ausschliesslich veroeffentlichte
                // Stellen. Ein hart auf false gesetzter Default haette dort jede
                // Stelle als Entwurf angelegt.
                'active'      => (bool)($entry['active'] ?? true),
                'archived'    => (bool)($entry['archived'] ?? false),
                'publishDate' => (string)($entry['publish_date'] ?? ''),
                'city'        => trim((string)($companyLocation['city'] ?? '')),
                'postalCode'  => trim((string)($companyLocation['postal_code'] ?? '')),
                'street'      => trim((string)($companyLocation['street'] ?? '')),
                'streetNumber' => trim((string)($companyLocation['street_number'] ?? '')),
                'state'       => trim((string)($companyLocation['state'] ?? '')),
                'country'     => trim((string)($companyLocation['country'] ?? '')),
                'fullAddress' => trim((string)($companyLocation['full_address'] ?? '')),
            ];
        }

        return array_values($locations);
    }

    /**
     * Detaildaten gewinnen, Listendaten fuellen die Luecken.
     *
     * jobs/view kennt nur den angefragten Standort im Detail, die Liste kennt
     * alle - aber flacher. Beides zusammen ergibt die Taxonomie.
     *
     * @param array<int, array<string, mixed>> $known
     * @param array<int, array<string, mixed>> $detailed
     *
     * @return array<int, array<string, mixed>>
     */
    private function mergeLocations(array $known, array $detailed): array {

        $merged = [];

        foreach ($known as $location) {
            $merged[(int)($location['id'] ?? 0)] = $location;
        }

        foreach ($detailed as $location) {

            $locationId = (int)($location['id'] ?? 0);

            if (!isset($merged[$locationId])) {
                $merged[$locationId] = $location;

                continue;
            }

            // Nur nicht-leere Detailwerte ueberschreiben - sonst loescht ein
            // fehlendes Feld der Detailantwort eine Stadt, die die Liste kannte.
            foreach ($location as $key => $value) {

                if ($value === '' || $value === null)
                    continue;

                $merged[$locationId][$key] = $value;
            }
        }

        unset($merged[0]);

        return array_values($merged);
    }

    /**
     * @param array<string, mixed> $element
     * @param callable|null $imageSource
     *
     * @return string
     */
    private function renderElement(array $element, ?callable $imageSource = null): string {

        $elementType = (string)($element['element_type'] ?? '');

        if ($elementType === '' || in_array($elementType, self::SKIPPED_ELEMENT_TYPES, true))
            return '';

        $strings = $element['job_section_element_strings'][0] ?? [];

        $html = trim((string)($strings['html'] ?? ''));
        $text = trim((string)($strings['text'] ?? ''));

        if ($elementType === 'image')
            return $this->renderImages($this->imageUrls($text), $imageSource);

        if ($elementType === 'video')
            return $this->renderVideo($html !== '' ? $html : $text);

        // Die API liefert Ueberschriften mit fertigem Tag im html-Feld
        // ("<h2>Deine Aufgaben</h2>"). Bei einer h1 muss die Absenkung
        // deshalb im Markup passieren und nicht erst beim Umschliessen des
        // Rohtexts - sonst stuende eine zweite h1 auf der Seite.
        if ($html !== '')
            return wp_kses_post($elementType === 'h1' ? $this->demoteHeading($html) : $html);

        if ($text === '')
            return '';

        $tag = $this->headingTagFor($elementType);

        if ($tag !== '')
            return '<' . $tag . '>' . esc_html($text) . '</' . $tag . '>';

        return '<p>' . esc_html($text) . '</p>';
    }

    /**
     * Das Video als WordPress-Embed-Block.
     *
     * Bei einem bekannten Anbieter steht die oEmbed-faehige Adresse im Block,
     * und WordPress baut die Einbettung selbst. Bei allem anderen bleibt ein
     * Link: sichtbar, anklickbar, und ohne zu behaupten, es sei eine
     * Einbettung.
     *
     * Consent ist bewusst nicht Sache des Plugins - entschieden am 07.09.2026.
     * Die von Heyrecruit gehostete Karriereseite laedt das Video erst nach
     * Einwilligung (data-src, youtube-nocookie.com), der Embed-Block von
     * WordPress laedt YouTube beim Seitenaufruf. Wer ein Consent-Tool
     * einsetzt, regelt oEmbed-iframes damit; das Plugin liefert den Inhalt
     * aus und baut keine zweite Einwilligungsschicht daneben. Die Adresse
     * liegt zusaetzlich in Post-Meta, falls ein Frontend doch einen
     * Platzhalter mit Klick-zum-Laden bauen will.
     *
     * @param string $rawUrl
     *
     * @return string
     */
    private function renderVideo(string $rawUrl): string {

        $url = trim($rawUrl);

        if ($url === '' || !in_array(strtolower((string)wp_parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))
            return '';

        foreach (self::OEMBED_PATTERNS as $pattern => $provider) {

            if (preg_match($pattern, $url, $matches) !== 1)
                continue;

            $embedUrl = esc_url_raw(sprintf($provider[0], $matches[1]));

            // Die Zeilenumbrueche um die Adresse sind nicht Kosmetik:
            // WP_Embed::autoembed() sucht mit einem zeilenverankerten Muster
            // und findet nur eine URL, die allein auf ihrer Zeile steht.
            // Inline gesetzt bleibt sie als Text stehen - in WordPress 7.1
            // nachgemessen: kein iframe, kein _oembed-Meta, WordPress hat es
            // nicht einmal versucht.
            return sprintf(
                '<!-- wp:embed %s -->' . "\n"
                . '<figure class="wp-block-embed is-type-video is-provider-%s wp-block-embed-%s">'
                . '<div class="wp-block-embed__wrapper">' . "\n%s\n" . '</div></figure>' . "\n"
                . '<!-- /wp:embed -->',
                (string)json_encode([
                    'url'              => $embedUrl,
                    'type'             => 'video',
                    'providerNameSlug' => $provider[1],
                    'responsive'       => true,
                ]),
                $provider[1],
                $provider[1],
                $embedUrl
            );
        }

        $url = esc_url_raw($url);

        return '<p><a href="' . $url . '" rel="noopener">' . esc_html($url) . '</a></p>';
    }

    /**
     * Macht aus einer h1 im gelieferten Markup eine h2.
     *
     * @param string $html
     *
     * @return string
     */
    private function demoteHeading(string $html): string {

        return (string)preg_replace('#<(/?)h1(\s|>)#i', '<$1h2$2', $html);
    }

    /**
     * h1 wird zu h2: die h1 der Seite ist der Beitragstitel.
     *
     * @param string $elementType
     *
     * @return string leer, wenn das Element keine Ueberschrift ist
     */
    private function headingTagFor(string $elementType): string {

        if ($elementType === 'h1' || $elementType === 'h2')
            return 'h2';

        if ($elementType === 'h3')
            return 'h3';

        return '';
    }

    /**
     * Das Bild aus dem header-Abschnitt - das Beitragsbild.
     *
     * Traegt der Kopf mehrere Bilder (auf der Karriereseite ein Slider), gilt
     * das erste, wie auf der Detailseite des Plugins.
     *
     * @param array<int, array<string, mixed>> $sections
     *
     * @return string leer, wenn der Kopf nur das Beispielbild von Heyrecruit hat
     */
    private function headerImageUrl(array $sections): string {

        foreach ($sections as $section) {

            if (($section['section_type'] ?? '') !== 'header')
                continue;

            foreach ($section['job_section_elements'] ?? [] as $element) {

                if (($element['element_type'] ?? '') !== 'image')
                    continue;

                $urls = $this->imageUrls((string)($element['job_section_element_strings'][0]['text'] ?? ''));

                if ($urls !== [])
                    return $urls[0];
            }
        }

        return '';
    }

    /**
     * Die Adressen eines image-Elements, ohne Beispielbilder.
     *
     * Der Wert steht als JSON-Array im text-Feld, so wie
     * HeyrecruitJobDetailController::loadSection() ihn auch liest.
     *
     * @param string $raw
     *
     * @return array<int, string>
     */
    private function imageUrls(string $raw): array {

        $decoded = json_decode($raw);

        if (!is_array($decoded))
            return [];

        $urls = [];

        foreach ($decoded as $url) {

            if (!is_string($url) || !in_array(strtolower((string)wp_parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))
                continue;

            if (preg_match(self::SAMPLE_IMAGE_PATH, (string)wp_parse_url($url, PHP_URL_PATH)) === 1)
                continue;

            $urls[] = esc_url_raw($url);
        }

        return $urls;
    }

    /**
     * Bilder im Text als Bild-Bloecke aus der Mediathek.
     *
     * Was die Quelle nicht liefert, fehlt im Text. Ein Verweis auf
     * app.heyrecruit.de an seiner Stelle liesse jeden Besucher dort anfragen.
     * Die Klasse wp-image-<id> ist kein Schmuck: an ihr erkennt WordPress den
     * Anhang und setzt srcset und loading="lazy".
     *
     * @param array<int, string> $urls
     * @param callable|null $imageSource
     *
     * @return string
     */
    private function renderImages(array $urls, ?callable $imageSource): string {

        if ($imageSource === null)
            return '';

        $html = '';

        foreach ($urls as $url) {

            $image = $imageSource($url);

            if (!is_array($image) || (int)($image['id'] ?? 0) <= 0 || (string)($image['url'] ?? '') === '')
                continue;

            $html .= sprintf(
                '<!-- wp:image {"id":%1$d,"sizeSlug":"full","linkDestination":"none"} -->' . "\n"
                . '<figure class="wp-block-image size-full"><img src="%2$s" alt="" class="wp-image-%1$d"/></figure>' . "\n"
                . '<!-- /wp:image -->',
                (int)$image['id'],
                esc_url((string)$image['url'])
            );
        }

        return $html;
    }

    /**
     * Die Definition des Bewerbungsformulars, roh wie geliefert.
     *
     * Der form-Abschnitt bleibt aus post_content draussen - die Definition ist
     * kein Text, sondern JSON, im Testaccount 9161 Zeichen. Sie gehoert
     * trotzdem mitgenommen: nur damit kann die Stellenseite das Formular
     * ausliefern, ohne pro Seitenaufruf die API zu fragen.
     *
     * Dekodiert, weil der Wert so in Post-Meta gehoert - die Begruendung steht
     * an HeyrecruitJob::$formDefinition. Der Aufbau selbst bleibt
     * unangetastet: den liest der Bestands-Renderer heute schon aus derselben
     * Quelle.
     *
     * @param array<int, array<string, mixed>> $sections
     *
     * @return array<int, mixed> Leer, wenn kein brauchbares Formular dabei ist
     */
    private function formDefinition(array $sections): array {

        foreach ($sections as $section) {

            foreach ($section['job_section_elements'] ?? [] as $element) {

                if (($element['element_type'] ?? '') !== 'form')
                    continue;

                $definition = trim((string)($element['job_section_element_strings'][0]['text'] ?? ''));

                if ($definition === '')
                    continue;

                $decoded = json_decode($definition, true);

                if (!is_array($decoded) || $decoded === [])
                    continue;

                return $decoded;
            }
        }

        return [];
    }

    /**
     * Die Video-Adressen des media-Abschnitts, roh.
     *
     * Wandert in Post-Meta, damit sie nicht nur im gerenderten Text stecken:
     * die Einbettung ist eine Darstellungsfrage, die Adresse ist die Daten.
     *
     * @param array<int, array<string, mixed>> $sections
     *
     * @return array<int, string>
     */
    private function videoUrls(array $sections): array {

        $urls = [];

        foreach ($sections as $section) {

            if (in_array((string)($section['section_type'] ?? ''), self::SKIPPED_SECTION_TYPES, true))
                continue;

            foreach ($section['job_section_elements'] ?? [] as $element) {

                if (($element['element_type'] ?? '') !== 'video')
                    continue;

                $strings = $element['job_section_element_strings'][0] ?? [];

                $url = trim((string)($strings['html'] ?? ''));

                if ($url === '')
                    $url = trim((string)($strings['text'] ?? ''));

                if ($url === '' || !in_array(strtolower((string)wp_parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))
                    continue;

                $urls[$url] = esc_url_raw($url);
            }
        }

        return array_values($urls);
    }

    /**
     * Nimmt leere Teile aus den Adressen.
     *
     * Die API setzt die Strasse als "$street . ' ' . $street_number" zusammen
     * und liefert ohne beide ein " ". Der eigene Aufbau laesst ohne Angabe
     * einen leeren String stehen. Google meldet beides als ungueltigen Wert -
     * ein fehlendes Feld ist dagegen erlaubt.
     *
     * @param array<mixed> $jobLocation Ein Place oder eine Liste davon
     *
     * @return array<mixed>
     */
    private function withoutEmptyAddressParts(array $jobLocation): array {

        if (isset($jobLocation[0])) {

            foreach ($jobLocation as $index => $place)
                $jobLocation[$index] = is_array($place) ? $this->withoutEmptyAddressParts($place) : $place;

            return $jobLocation;
        }

        if (!isset($jobLocation['address']) || !is_array($jobLocation['address']))
            return $jobLocation;

        // Erst trimmen: ohne Strasse bliebe von " 12" sonst das Leerzeichen stehen.
        $address = array_map(static function ($value) {
            return is_string($value) ? trim($value) : $value;
        }, $jobLocation['address']);

        $jobLocation['address'] = array_filter($address, static function ($value): bool {
            return $value !== '';
        });

        return $jobLocation;
    }

    /**
     * Macht das h() des Backends rueckgaengig.
     *
     * JobComponent::getGoogle4JobsStructuredData() escaped Titel, Firmenname
     * und Beschaeftigungsart fuer HTML. Im JSON-LD ist das falsch: dort steht
     * dann "M&amp;M GmbH", und Google zeigt es genau so an. Die Ausgabe
     * escaped selbst - fuer JSON, und mit JSON_HEX_TAG gegen ein </script>.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private function decodeApiStrings($value) {

        if (is_string($value))
            return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (!is_array($value))
            return $value;

        foreach ($value as $key => $item)
            $value[$key] = $this->decodeApiStrings($item);

        return $value;
    }

    /**
     * @param array<string, mixed> $structuredData
     *
     * @return array<string, mixed>
     */
    private function filterAllowed(array $structuredData): array {

        $filtered = [];

        foreach (self::STRUCTURED_DATA_ALLOWLIST as $key) {

            if (array_key_exists($key, $structuredData))
                $filtered[$key] = $structuredData[$key];
        }

        return $filtered;
    }

    /**
     * Die Auszeichnung ohne Vorlage aus der API.
     *
     * @param HeyrecruitJob $job
     *
     * @return array<string, mixed>
     */
    private function buildStructuredData(HeyrecruitJob $job): array {

        $data = [
            '@context'   => 'https://schema.org/',
            '@type'      => 'JobPosting',
            'title'      => $job->title,
            'identifier' => [
                '@type' => 'PropertyValue',
                'name'  => 'Heyrecruit',
                'value' => (string)$job->jobId,
            ],
        ];

        // description setzt structuredData() fuer beide Zweige gemeinsam - der
        // Wert der API ist escaped und damit unbrauchbar.

        if ($job->publishDate !== '')
            $data['datePosted'] = substr($job->publishDate, 0, 10);

        $employmentType = $this->schemaEmploymentTypes($job->employmentTypes);

        if ($employmentType !== [])
            $data['employmentType'] = count($employmentType) === 1 ? $employmentType[0] : $employmentType;

        $jobLocation = [];

        foreach ($job->locations as $location) {

            if (($location['city'] ?? '') === '')
                continue;

            $jobLocation[] = [
                '@type'   => 'Place',
                'address' => [
                    '@type'           => 'PostalAddress',
                    'streetAddress'   => trim(($location['street'] ?? '') . ' ' . ($location['streetNumber'] ?? '')),
                    'addressLocality' => $location['city'],
                    'addressRegion'   => $location['state'] ?? '',
                    'postalCode'      => $location['postalCode'] ?? '',
                    'addressCountry'  => $location['country'] ?? '',
                ],
            ];
        }

        if ($jobLocation !== [])
            $data['jobLocation'] = count($jobLocation) === 1 ? $jobLocation[0] : $jobLocation;

        $baseSalary = $this->baseSalary($job);

        if ($baseSalary !== null)
            $data['baseSalary'] = $baseSalary;

        if ($job->remote === 'complete')
            $data['jobLocationType'] = 'TELECOMMUTE';

        return $data;
    }

    /**
     * Das Gehalt fuer die Auszeichnung - oder null, wenn es nicht hinaus darf.
     *
     * Dieselben Regeln wie JobComponent::buildBaseSalary() im Backend, das die
     * Auszeichnung fuer Stellen mit Google-for-Jobs-Posting baut. Sonst hinge
     * es davon ab, ob der Kunde Google for Jobs gebucht hat, ob ein
     * verborgenes Gehalt bei Google landet:
     *
     * - nur, wenn es auf der Karriereseite sichtbar und nicht von Multiposting
     *   ausgeschlossen ist - Google for Jobs ist einer der Partner,
     * - nur mit belegter Einheit. Bisher wurde alles ausser MONTH zu YEAR, ein
     *   Stundenlohn von 15 Euro stand bei Google als 15 Euro im Jahr,
     * - nur mit Hoechstwert. Ein reines "ab" laesst das Backend ebenfalls weg;
     *   ein reines "bis" wird zum Einzelwert, weil Google einen Bereich ohne
     *   minValue nicht auswertet.
     *
     * @param HeyrecruitJob $job
     *
     * @return array<string, mixed>|null
     */
    private function baseSalary(HeyrecruitJob $job): ?array {

        if (!$job->salaryPublicVisible || $job->salaryExcludedFromMultiposting)
            return null;

        $unitText = self::SALARY_UNIT_SCHEMA[strtolower($job->salaryType)] ?? null;

        if ($unitText === null || empty($job->salaryMax))
            return null;

        $value = [
            '@type'    => 'QuantitativeValue',
            'unitText' => $unitText,
        ];

        if (!empty($job->salaryMin) && $job->salaryMin !== $job->salaryMax) {

            $value['minValue'] = $job->salaryMin;
            $value['maxValue'] = $job->salaryMax;
        } else {
            $value['value'] = $job->salaryMax;
        }

        return [
            '@type'    => 'MonetaryAmount',
            'currency' => 'EUR',
            'value'    => $value,
        ];
    }

    /**
     * @param array<int, string> $employmentTypes
     *
     * @return array<int, string>
     */
    private function schemaEmploymentTypes(array $employmentTypes): array {

        $mapped = [];

        foreach ($employmentTypes as $employmentType) {

            $key = strtolower(str_replace(['ü', 'Ü'], 'ue', trim($employmentType)));

            if (isset(self::EMPLOYMENT_TYPE_SCHEMA[$key]))
                $mapped[self::EMPLOYMENT_TYPE_SCHEMA[$key]] = self::EMPLOYMENT_TYPE_SCHEMA[$key];
        }

        return array_values($mapped);
    }

    /**
     * Das employment-Feld traegt mehrere Arten in einem String.
     *
     * @param string $employment
     *
     * @return array<int, string>
     */
    private function splitEmployment(string $employment): array {

        if (trim($employment) === '')
            return [];

        $parts = preg_split('/\s*[,\/|]\s*/', $employment) ?: [];

        $types = [];

        foreach ($parts as $part) {

            $part = trim($part);

            if ($part !== '')
                $types[$part] = $part;
        }

        return array_values($types);
    }

    /**
     * Wandelt einen API-Zeitstempel in UTC im MySQL-Format.
     *
     * Die API liefert ISO 8601 mit Zeitzone ("2026-09-03T18:09:21+02:00").
     * wp_insert_post() schreibt den Wert in eine DATETIME-Spalte, und dort ist
     * ein T und ein Offset kein gueltiges Datum - je nach MySQL-Modus landet
     * dann 0000-00-00 im Beitrag oder das Speichern schlaegt fehl.
     *
     * UTC und nicht Ortszeit, weil der Sync-Service den Wert als post_date_gmt
     * uebergibt: daraus rechnet WordPress die Ortszeit selbst, unabhaengig
     * davon, welche Zeitzone die Seite eingestellt hat.
     *
     * @param string $value
     *
     * @return string Leer, wenn der Wert nicht lesbar ist
     */
    private function toUtcDateTime(string $value): string {

        $value = trim($value);

        if ($value === '')
            return '';

        $timestamp = strtotime($value);

        if ($timestamp === false)
            return '';

        return gmdate('Y-m-d H:i:s', $timestamp);
    }

    /**
     * @param mixed $value
     *
     * @return float|null
     */
    private function toNullableFloat($value): ?float {

        if ($value === null || $value === '' || !is_numeric($value))
            return null;

        return (float)$value;
    }
}

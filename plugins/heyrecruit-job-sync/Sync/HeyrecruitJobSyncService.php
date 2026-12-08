<?php

namespace heyrecruit\JobSync\Sync;

defined('ABSPATH') || exit;

use heyrecruit\JobSync\Api\HeyrecruitSyncApiController;
use heyrecruit\JobSync\Domain\HeyrecruitJob;
use heyrecruit\JobSync\Domain\HeyrecruitJobMapper;
use heyrecruit\JobSync\PostType\HeyrecruitJobPostType;

/**
 * Holt die Stellen aus Heyrecruit und schreibt sie in den Custom Post Type.
 *
 * Der Lauf ist bewusst in zwei Phasen geteilt: ein Listenaufruf baut die
 * Arbeitsliste, danach arbeitet jeder Cron-Tick nur ein begrenztes Stueck davon
 * ab. Ein Erst-Sync mit 40 Stellen an drei Standorten sind bis zu 120
 * Detailaufrufe - in einem Durchlauf laeuft das in Rate-Limits oder in den
 * PHP-Timeout, und beim Abbruch faengt es von vorne an.
 */
class HeyrecruitJobSyncService {

    /**
     * Option mit der Arbeitsliste des laufenden Sync.
     *
     * @var string
     */
    public const OPTION_QUEUE = 'SyncQueue';

    /**
     * Option mit dem Ergebnis des letzten Laufs - Grundlage der Anzeige im
     * Admin.
     *
     * @var string
     */
    public const OPTION_STATUS = 'SyncStatus';

    /**
     * Option mit dem Unternehmen als schema.org-Organization - die Quelle fuer
     * hiringOrganization in der Auszeichnung jeder Stellenseite.
     *
     * Eine Option und nicht Post-Meta: der Firmenname gilt fuer alle Stellen,
     * und eine Umbenennung soll auf jeder Seite ankommen, nicht erst, wenn
     * sich die jeweilige Stelle das naechste Mal aendert.
     *
     * @var string
     */
    public const OPTION_ORGANIZATION = 'SyncOrganization';

    /**
     * Option, die als Sperre fuer einen laufenden Lauf dient. Ihr Wert ist der
     * Zeitpunkt, zu dem der Lauf sie genommen hat.
     *
     * @var string
     */
    public const OPTION_LOCK = 'SyncLock';

    /**
     * Nach so vielen Sekunden gilt eine Sperre als verwaist - der Lauf, der sie
     * genommen hat, ist abgebrochen, ohne sie freizugeben. Ein Tick braucht im
     * schlimmsten Fall zehn Detailaufrufe mit je 25 Sekunden Timeout und einen
     * gescheiterten Bild-Download (HeyrecruitJobImages).
     */
    private const LOCK_TIMEOUT = 600;

    /**
     * So viele Ticks hintereinander darf der Detailaufruf einer Stelle
     * scheitern, bevor sie als fehlgeschlagen aus der Arbeitsliste faellt.
     */
    private const MAX_DETAIL_ATTEMPTS = 3;

    /**
     * So oft holt der Sync eine Stelle noch einmal, weil eines ihrer Bilder
     * nicht zu laden war.
     */
    private const MAX_IMAGE_ATTEMPTS = 3;

    /**
     * Haengt an der gespeicherten Signatur, solange Bilder fehlen. Hinter dem
     * ersten | und damit ausserhalb des Inhaltsteils: der Bestandsabgleich
     * sieht eine Aenderung und holt die Stelle im Detail, statt nur ihren
     * Status zu drehen.
     */
    private const IMAGE_RETRY_MARKER = '|images-pending';

    /**
     * So viele Detailaufrufe pro Cron-Tick. Ueber heyrecruit_sync_batch_size
     * anpassbar.
     */
    private const DEFAULT_BATCH_SIZE = 10;

    /**
     * Nach so vielen Sekunden wird die Arbeitsliste neu gebaut, auch wenn sie
     * noch Eintraege hat. Sonst bliebe eine haengengebliebene Liste fuer immer
     * stehen.
     */
    private const QUEUE_MAX_AGE = 3600;

    /**
     * Notbremse gegen eine Pagination, die nicht endet.
     */
    private const MAX_INDEX_PAGES = 50;

    /**
     * Reine Statuswechsel kosten keinen API-Aufruf, deshalb duerfen pro Tick
     * mehr davon durchlaufen als Detailaufrufe - aber nicht unbegrenzt.
     */
    private const STATUS_BUDGET_FACTOR = 5;

    /**
     * @var HeyrecruitSyncApiController
     */
    private $api;

    /**
     * @var HeyrecruitJobMapper
     */
    private $mapper;

    /**
     * @var HeyrecruitJobImages
     */
    private $images;

    /**
     * Bilder der Stelle, die gerade geschrieben wird, die nicht zu laden waren.
     *
     * @var int
     */
    private $missingImages = 0;

    /**
     * @param HeyrecruitSyncApiController|null $api
     * @param HeyrecruitJobMapper|null $mapper
     * @param HeyrecruitJobImages|null $images
     */
    public function __construct($api = null, $mapper = null, $images = null) {

        $this->api = $api instanceof HeyrecruitSyncApiController ? $api : new HeyrecruitSyncApiController();
        $this->mapper = $mapper instanceof HeyrecruitJobMapper ? $mapper : new HeyrecruitJobMapper();
        $this->images = $images instanceof HeyrecruitJobImages ? $images : new HeyrecruitJobImages();
    }

    /**
     * Ein Cron-Tick.
     *
     * Laeuft schon ein anderer, tut der Tick nichts. Ohne Sperre liefen
     * "Jetzt synchronisieren" und der Cron-Lauf, den derselbe Seitenaufruf
     * anstoesst, nebeneinander: beide fanden eine neue Stelle noch nicht und
     * legten sie je einmal an. Den zweiten Beitrag erreicht der Sync danach nie
     * wieder - er bliebe online, auch wenn die Stelle in Heyrecruit offline
     * geht.
     *
     * @return array<string, mixed> Das Ergebnis, wie es auch in der Status-Option landet;
     *                              message "busy", wenn ein anderer Lauf die Sperre haelt
     */
    public function run(): array {

        if (!$this->acquireLock()) {

            // Nicht in die Status-Option: dort steht gleich das Ergebnis des
            // Laufs, der die Sperre haelt.
            $busy = self::emptyResult();

            $busy['message'] = 'busy';
            $busy['finishedAt'] = time();

            return $busy;
        }

        try {
            return $this->runLocked();
        } finally {
            $this->releaseLock();
        }
    }

    /**
     * Der eigentliche Tick, unter der Sperre.
     *
     * @return array<string, mixed>
     */
    private function runLocked(): array {

        $queue = $this->loadQueue();

        if ($this->queueNeedsRefresh($queue)) {

            $plan = $this->plan();

            if (!empty($plan['unreachable'])) {

                // Kein Abgleich ohne Bestandsliste. Wichtig ist vor allem, dass
                // hier nichts depubliziert wird: "API nicht erreichbar" darf
                // nicht wie "Stelle existiert nicht mehr" behandelt werden.
                //
                // Die Form der Status-Option bleibt dabei dieselbe wie im
                // Erfolgsfall - die Anzeige im Admin soll nicht zwei Formen
                // auseinanderhalten muessen.
                $failed = self::emptyResult();

                $failed['unreachable'] = true;
                $failed['message'] = 'index-unreachable';

                return $this->rememberStatus($failed);
            }

            $queue = [
                'items'       => $plan['items'],
                'statusOnly'  => $plan['statusOnly'],
                'retire'      => $plan['retire'],
                'total'       => count($plan['items']) + count($plan['statusOnly']) + count($plan['retire']),
                'refreshedAt' => time(),
            ];

            // Einmal pro Bestandsabgleich und nicht bei jedem Tick: die
            // Firmendaten aendern sich selten, und ein Aufruf mehr pro Tick
            // waere bei einem langen Erst-Sync reine Last.
            $this->rememberOrganization();
        }

        $result = self::emptyResult();

        // Zuerst die Stellen, die nur offline gehen: das kostet keinen
        // API-Aufruf und ist fachlich am dringendsten - eine Stelle, die in
        // Heyrecruit zurueckgezogen ist, soll keine Bewerbungen mehr annehmen.
        //
        // Trotzdem gedeckelt: nimmt ein Kunde 300 Stellen gleichzeitig
        // offline, waeren das 300 wp_update_post in einem Tick - das laeuft in
        // das Zeitlimit von PHP, und der Lauf faengt danach von vorne an.
        $statusBudget = $this->batchSize() * self::STATUS_BUDGET_FACTOR;
        $statusOnly = $queue['statusOnly'];

        while ($statusBudget > 0 && $statusOnly !== []) {

            $entry = array_shift($statusOnly);

            if ($this->applyPublishState((int)$entry['postId'], (bool)$entry['active'], (string)$entry['signature']))
                $result['retired']++;

            $statusBudget--;
        }

        $queue['statusOnly'] = $statusOnly;

        $budget = $this->batchSize();
        $items = $queue['items'];

        while ($budget > 0 && $items !== []) {

            $item = array_shift($items);
            $outcome = $this->syncOne($item);

            if ($outcome === 'unreachable') {

                $item['attempts'] = (int)($item['attempts'] ?? 0) + 1;

                // Scheitert immer dieselbe Stelle - etwa weil jobs/view fuer
                // genau sie einen 500 liefert -, endete sonst jeder Tick an
                // ihr, und die Stellen dahinter kaemen nie an die Reihe. Sie
                // zaehlt dann als fehlgeschlagen. Ihre Signatur ist nicht
                // geschrieben, der naechste Bestandsabgleich nimmt sie wieder
                // auf.
                if ($item['attempts'] >= self::MAX_DETAIL_ATTEMPTS) {

                    $result['failed']++;
                    $budget--;

                    continue;
                }

                // Der Eintrag bleibt in der Liste und der Tick endet. Der
                // naechste Lauf setzt an derselben Stelle wieder an, statt den
                // Erst-Sync von vorne zu beginnen.
                array_unshift($items, $item);
                $result['unreachable'] = true;

                break;
            }

            if (isset($result[$outcome]))
                $result[$outcome]++;

            $budget--;
        }

        $queue['items'] = $items;

        // Depubliziert wird erst, wenn die Arbeitsliste leer ist. Sonst stuende
        // eine Stelle als abgelaufen in WordPress, waehrend ihre Aktualisierung
        // noch in der Liste wartet.
        if ($items === [] && $queue['statusOnly'] === [] && !$result['unreachable']) {

            foreach ($queue['retire'] as $postId) {

                if ($this->retire((int)$postId))
                    $result['retired']++;
            }

            $queue['retire'] = [];
        }

        $result['pending'] = count($queue['items'])
            + count($queue['statusOnly'])
            + count($queue['retire']);

        $this->saveQueue($queue);

        return $this->rememberStatus($result);
    }

    /**
     * Was ein Lauf tun wuerde - ohne etwas zu schreiben.
     *
     * Traegt spaeter den Dry-Run vor dem Erst-Sync und ist die Stelle, an der
     * der Bestandsabgleich testbar ist.
     *
     * @return array<string, mixed>
     */
    public function plan(): array {

        $index = $this->fetchIndex();

        if (!empty($index['unreachable']))
            return ['unreachable' => true, 'items' => [], 'statusOnly' => [], 'retire' => []];

        $existing = HeyrecruitJobPostType::allPostIdsByJobId();

        $items = [];
        $statusOnly = [];
        $seen = [];

        foreach ($index['summaries'] as $summary) {

            $jobId = (int)$summary['jobId'];
            $seen[$jobId] = true;

            $signature = $this->signature($summary);
            $postId = (int)($existing[$jobId] ?? 0);

            if ($postId === 0) {

                $items[] = [
                    'jobId'      => $jobId,
                    'locationId' => $this->primaryLocationId($summary),
                    'locations'  => $summary['locations'],
                    'signature'  => $signature,
                ];

                continue;
            }

            $storedSignature = (string)get_post_meta($postId, HeyrecruitJobPostType::META_LAST_MODIFICATION, true);

            if ($storedSignature === $signature)
                continue;

            // Der Inhaltsteil der Signatur ist unveraendert, nur der
            // Veroeffentlichungsstand hat sich gedreht. Geht die Stelle ganz
            // offline, genuegt der Statuswechsel - jobs/view lieferte denselben
            // Text.
            //
            // Eine Veroeffentlichung dagegen braucht den Detailaufruf: die
            // Standortauswahl des Formulars, der primaere Standort und
            // datePosted haengen an den veroeffentlichten Standorten, und die
            // Auszeichnung aus der API gibt es nur fuer einen aktiven. Wurde
            // eine Stelle als Entwurf angelegt und erst danach freigeschaltet,
            // fehlte der Seite sonst die Standortauswahl - und nach einem
            // Wechsel von Standort A nach B ging jede Bewerbung an A, die
            // Heyrecruit mit 410 abweist.
            if (!$summary['active'] && $this->contentPart($storedSignature) === $this->contentPart($signature)) {

                $statusOnly[] = [
                    'postId'    => $postId,
                    'active'    => (bool)$summary['active'],
                    'signature' => $signature,
                ];

                continue;
            }

            $items[] = [
                'jobId'      => $jobId,
                'locationId' => $this->primaryLocationId($summary),
                'locations'  => $summary['locations'],
                'signature'  => $signature,
            ];
        }

        $retire = [];

        // Ist die Bestandsliste an der Notbremse abgebrochen, fehlen die
        // Stellen dahinter nur in der Liste, nicht in Heyrecruit. Depubliziert
        // wird dann nichts.
        foreach ($index['complete'] ? $existing : [] as $jobId => $postId) {

            if (isset($seen[(int)$jobId]))
                continue;

            // Nur was noch veroeffentlicht ist, muss depubliziert werden.
            if (get_post_status($postId) === 'publish')
                $retire[] = (int)$postId;
        }

        return [
            'unreachable' => false,
            'items'       => $items,
            'statusOnly'  => $statusOnly,
            'retire'      => $retire,
            'known'       => count($index['summaries']),
        ];
    }

    /**
     * Holt eine Stelle im Detail und schreibt sie.
     *
     * @param array<string, mixed> $item
     *
     * @return string created|updated|failed|unreachable
     */
    public function syncOne(array $item): string {

        $payload = $this->api->fetchJobDetail((int)$item['jobId'], (int)$item['locationId']);

        if (!empty($payload['unreachable']))
            return 'unreachable';

        $this->missingImages = 0;

        // Bilder im Text werden dem Beitrag zugeordnet, sofern es ihn schon
        // gibt. Bei einer neuen Stelle bleiben sie ohne Zuordnung - das
        // betrifft nur die Spalte "Hochgeladen zu" der Mediathek.
        $postId = HeyrecruitJobPostType::findPostId((int)$item['jobId']);

        $job = $this->mapper->fromDetail(
            $payload,
            (array)($item['locations'] ?? []),
            function (string $url) use ($postId): ?array {
                return $this->contentImage($url, $postId);
            }
        );

        if (!$job instanceof HeyrecruitJob)
            return 'failed';

        return $this->upsert($job, (string)$item['signature']);
    }

    /**
     * Legt den Beitrag an oder aktualisiert ihn.
     *
     * @param HeyrecruitJob $job
     * @param string $signature
     *
     * @return string created|updated|failed
     */
    public function upsert(HeyrecruitJob $job, string $signature): string {

        $postId = HeyrecruitJobPostType::findPostId($job->jobId);
        $isNew = $postId === 0;

        // wp_insert_post() erwartet geslashte Daten wie aus $_POST und
        // entfernt die Slashes vor dem Schreiben - ohne wp_slash() unten ginge
        // jeder Backslash in Titel und Text verloren.
        $postData = [
            'post_type'    => HeyrecruitJobPostType::POST_TYPE,
            'post_title'   => $job->title,
            'post_content' => $job->contentHtml,
            'post_excerpt' => $job->subtitle,
            'post_status'  => $job->active ? 'publish' : 'draft',
        ];

        if ($isNew) {

            // Der Slug entsteht einmal und wandert danach nicht mehr mit dem
            // Titel. Sonst zerschiesst jede Titelkorrektur in Heyrecruit die
            // Rankings der Seite.
            $postData['post_name'] = sanitize_title($job->title);

            // post_date_gmt und nicht post_date: der Mapper liefert UTC, und
            // WordPress rechnet daraus die Ortszeit der Seite. Umgekehrt haette
            // eine Seite in einer anderen Zeitzone das Datum um den Offset
            // verschoben - und damit auch datePosted in der Auszeichnung.
            if ($job->publishDate !== '')
                $postData['post_date_gmt'] = $job->publishDate;

        } else {
            $postData['ID'] = $postId;
        }

        $postData = wp_slash($postData);

        $savedId = $isNew ? wp_insert_post($postData, true) : wp_update_post($postData, true);

        if (is_wp_error($savedId) || (int)$savedId <= 0)
            return 'failed';

        $postId = (int)$savedId;

        $this->writeFeaturedImage($postId, $job);
        $this->writeMeta($postId, $job, $this->signatureAfterImages($postId, $signature));
        $this->writeTerms($postId, $job);

        if ($job->active) {
            delete_post_meta($postId, HeyrecruitJobPostType::META_RETIRED_AT);
        } else {
            $this->markRetired($postId);
        }

        return $isNew ? 'created' : 'updated';
    }

    /**
     * Dreht nur den Veroeffentlichungsstand um.
     *
     * @param int $postId
     * @param bool $active
     * @param string $signature
     *
     * @return bool
     */
    public function applyPublishState(int $postId, bool $active, string $signature): bool {

        if ($postId <= 0)
            return false;

        $target = $active ? 'publish' : 'draft';

        if (get_post_status($postId) !== $target) {

            $updated = wp_update_post([
                'ID'          => $postId,
                'post_status' => $target,
            ], true);

            if (is_wp_error($updated))
                return false;
        }

        if ($active) {
            delete_post_meta($postId, HeyrecruitJobPostType::META_RETIRED_AT);
        } else {
            $this->markRetired($postId);
        }

        update_post_meta($postId, HeyrecruitJobPostType::META_LAST_MODIFICATION, $signature);
        update_post_meta($postId, HeyrecruitJobPostType::META_SYNCED_AT, time());

        return true;
    }

    /**
     * Nimmt eine Stelle offline, die in Heyrecruit verschwunden ist.
     *
     * Geloescht wird nie: auch jobs/delete archiviert dort nur, und ein
     * geloeschter Beitrag nimmt Slug, Backlinks und den 301 mit.
     *
     * @param int $postId
     *
     * @return bool
     */
    public function retire(int $postId): bool {

        if ($postId <= 0)
            return false;

        $updated = wp_update_post([
            'ID'          => $postId,
            'post_status' => 'draft',
        ], true);

        if (is_wp_error($updated))
            return false;

        $this->markRetired($postId);

        return true;
    }

    /**
     * Alle Seiten der Bestandsliste.
     *
     * @return array<string, mixed> complete ist false, wenn die Notbremse
     *                              gegriffen hat, bevor die letzte Seite da war
     */
    private function fetchIndex(): array {

        $summaries = [];
        $page = 1;

        do {
            $response = $this->api->fetchJobIndexPage($page);

            if (!empty($response['unreachable']))
                return ['unreachable' => true, 'complete' => false, 'summaries' => []];

            // Eine Antwort ohne Erfolgsmerkmal ist kein leerer Bestand. Ohne
            // diese Unterscheidung haette ein 403 - etwa weil dem Token
            // get_all_jobs fehlt - jede Stelle in WordPress depubliziert.
            if (empty($response['ok']))
                return ['unreachable' => true, 'complete' => false, 'summaries' => []];

            foreach ($response['jobs'] as $entry) {

                if (!is_array($entry))
                    continue;

                $summary = $this->mapper->summaryFromIndexEntry($entry);

                if ($summary !== null)
                    $summaries[$summary['jobId']] = $summary;
            }

            $total = (int)($response['pagination']['total'] ?? 0);
            $limit = (int)($response['pagination']['limit'] ?? 0);

            $hasMore = $limit > 0 && $page * $limit < $total;

            $page++;

        } while ($hasMore && $page <= self::MAX_INDEX_PAGES);

        return ['unreachable' => false, 'complete' => !$hasMore, 'summaries' => array_values($summaries)];
    }

    /**
     * @param int $postId
     * @param HeyrecruitJob $job
     * @param string $signature
     *
     * @return void
     */
    private function writeMeta(int $postId, HeyrecruitJob $job, string $signature): void {

        // Jeder Wert geht durch wp_slash(): update_metadata() ruft wp_unslash()
        // auf den Wert und auf jeden String in einem Array. Gemessen in
        // WordPress 7.1: im modal_value der Einwilligungs-Checkbox - selbst
        // JSON - wurde aus "Datenschutzerklärung" "Datenschutzerklu00e4rung"
        // und aus \" ein ", json_decode() lieferte NULL, und der Link zum
        // Datenschutztext fehlte auf jeder Stellenseite.
        update_post_meta($postId, HeyrecruitJobPostType::META_JOB_ID, $job->jobId);
        update_post_meta($postId, HeyrecruitJobPostType::META_PRIMARY_LOCATION_ID, $job->primaryLocationId);
        update_post_meta($postId, HeyrecruitJobPostType::META_LOCATION_IDS, $job->locationIds());
        update_post_meta($postId, HeyrecruitJobPostType::META_LAST_MODIFICATION, wp_slash($signature));
        update_post_meta($postId, HeyrecruitJobPostType::META_SYNCED_AT, time());

        // Medien-Adressen mitschreiben. Der gerenderte Text traegt das Video
        // als Embed-Block, das Kopfbild ist das Beitragsbild - die Adressen
        // in Heyrecruit braucht ein Frontend, das beides anders darstellen
        // will.
        update_post_meta($postId, HeyrecruitJobPostType::META_IMAGE_URL, wp_slash($job->imageUrl));
        update_post_meta($postId, HeyrecruitJobPostType::META_VIDEO_URLS, wp_slash($job->videoUrls));

        // Das Bewerbungsformular. Ohne diese beiden Werte kann die
        // Stellenseite keine Bewerbung annehmen, ohne pro Seitenaufruf die API
        // zu fragen - und genau das soll der Sync abschaffen.
        update_post_meta($postId, HeyrecruitJobPostType::META_FORM_DEFINITION, wp_slash($job->formDefinition));
        update_post_meta($postId, HeyrecruitJobPostType::META_LOCATION_OPTIONS, wp_slash($job->activeLocationOptions()));

        $permalink = (string)get_permalink($postId);

        update_post_meta(
            $postId,
            HeyrecruitJobPostType::META_STRUCTURED_DATA,
            wp_slash($this->mapper->structuredData($job, $permalink))
        );
    }

    /**
     * @param int $postId
     * @param HeyrecruitJob $job
     *
     * @return void
     */
    private function writeTerms(int $postId, HeyrecruitJob $job): void {

        wp_set_object_terms(
            $postId,
            $job->department === '' ? [] : [$job->department],
            HeyrecruitJobPostType::TAXONOMY_DEPARTMENT
        );

        wp_set_object_terms($postId, $job->cities(), HeyrecruitJobPostType::TAXONOMY_LOCATION);
        wp_set_object_terms($postId, $job->employmentTypes, HeyrecruitJobPostType::TAXONOMY_EMPLOYMENT);
    }

    /**
     * Das Kopfbild der Stelle als Beitragsbild.
     *
     * Ein Beitragsbild, das jemand in WordPress selbst gesetzt hat, bleibt
     * stehen: der Sync tauscht nur aus, was er selbst gesetzt hat. Laesst sich
     * ein neues Kopfbild nicht laden, bleibt das bisherige bis zum naechsten
     * Versuch.
     *
     * @param int $postId
     * @param HeyrecruitJob $job
     *
     * @return void
     */
    private function writeFeaturedImage(int $postId, HeyrecruitJob $job): void {

        $current = (int)get_post_thumbnail_id($postId);

        if ($current > 0 && !HeyrecruitJobImages::isOwn($current))
            return;

        if ($job->imageUrl === '') {

            if ($current > 0)
                delete_post_thumbnail($postId);

            return;
        }

        $attachmentId = $this->images->import($job->imageUrl, $postId);

        if ($attachmentId <= 0) {
            $this->missingImages++;

            return;
        }

        if ($attachmentId !== $current)
            set_post_thumbnail($postId, $attachmentId);
    }

    /**
     * Ein Bild aus dem Stellentext, als Anhang in der Mediathek.
     *
     * @param string $url
     * @param int $postId 0, wenn die Stelle neu ist
     *
     * @return array<string, mixed>|null null, wenn es nicht zu laden war
     */
    private function contentImage(string $url, int $postId): ?array {

        $attachmentId = $this->images->import($url, $postId);
        $localUrl = $attachmentId > 0 ? (string)wp_get_attachment_url($attachmentId) : '';

        if ($localUrl === '') {
            $this->missingImages++;

            return null;
        }

        return ['id' => $attachmentId, 'url' => $localUrl];
    }

    /**
     * Die Signatur, die gespeichert wird.
     *
     * Fehlt ein Bild, traegt sie eine Markierung, und der naechste
     * Bestandsabgleich holt die Stelle noch einmal. Nach drei Versuchen bleibt
     * es dabei: ein Bild, das es in Heyrecruit nicht mehr gibt, kostete sonst
     * alle 15 Minuten einen Detailaufruf. Die naechste Aenderung an der Stelle
     * versucht es wieder.
     *
     * @param int $postId
     * @param string $signature
     *
     * @return string
     */
    private function signatureAfterImages(int $postId, string $signature): string {

        $missing = $this->missingImages;
        $this->missingImages = 0;

        if ($missing === 0) {
            delete_post_meta($postId, HeyrecruitJobPostType::META_IMAGE_ATTEMPTS);

            return $signature;
        }

        $attempts = (int)get_post_meta($postId, HeyrecruitJobPostType::META_IMAGE_ATTEMPTS, true) + 1;

        update_post_meta($postId, HeyrecruitJobPostType::META_IMAGE_ATTEMPTS, $attempts);

        return $attempts < self::MAX_IMAGE_ATTEMPTS ? $signature . self::IMAGE_RETRY_MARKER : $signature;
    }

    /**
     * @param int $postId
     *
     * @return void
     */
    private function markRetired(int $postId): void {

        // Nicht ueberschreiben: der erste Zeitpunkt zaehlt. An ihm haengt die
        // Frist, nach der aus der Hinweisseite ein 301 wird.
        if (get_post_meta($postId, HeyrecruitJobPostType::META_RETIRED_AT, true) === '')
            update_post_meta($postId, HeyrecruitJobPostType::META_RETIRED_AT, time());
    }

    /**
     * Der Vergleichswert des Bestandsabgleichs.
     *
     * last_modification allein genuegt nicht: ein Publish oder Unpublish
     * schreibt in Heyrecruit auf company_location_jobs, nicht auf die Stelle -
     * der Zeitstempel bleibt dabei stehen. Ohne die Standort-Ids im Wert
     * merkte der Sync eine Veroeffentlichung nie.
     *
     * Der Stand des Renderings gehoert zum Inhaltsteil: aendert er sich, ist
     * jeder gespeicherte Text veraltet, auch wenn in Heyrecruit niemand die
     * Stelle angefasst hat.
     *
     * @param array<string, mixed> $summary
     *
     * @return string
     */
    private function signature(array $summary): string {

        $activeIds = [];

        foreach ($summary['locations'] as $location) {

            if (!empty($location['active']))
                $activeIds[] = (int)$location['id'];
        }

        sort($activeIds);

        return (string)$summary['lastModification']
            . '#' . HeyrecruitJobMapper::RENDER_VERSION
            . '|' . implode(',', $activeIds);
    }

    /**
     * Der Teil der Signatur, der den Inhalt beschreibt.
     *
     * @param string $signature
     *
     * @return string
     */
    private function contentPart(string $signature): string {

        $separator = strpos($signature, '|');

        return $separator === false ? $signature : substr($signature, 0, $separator);
    }

    /**
     * @param array<string, mixed> $summary
     *
     * @return int
     */
    private function primaryLocationId(array $summary): int {

        foreach ($summary['locations'] as $location) {

            if (!empty($location['active']))
                return (int)$location['id'];
        }

        return (int)($summary['locations'][0]['id'] ?? 0);
    }

    /**
     * @return int
     */
    private function batchSize(): int {

        /**
         * Filter heyrecruit_sync_batch_size
         *
         * Detailaufrufe pro Cron-Tick. Hoeher heisst schnellerer Erst-Sync und
         * mehr Last pro Lauf.
         *
         * @param int $batchSize
         */
        return max(1, (int)apply_filters('heyrecruit_sync_batch_size', self::DEFAULT_BATCH_SIZE));
    }

    /**
     * @param array<string, mixed> $queue
     *
     * @return bool
     */
    private function queueNeedsRefresh(array $queue): bool {

        if ($queue['items'] === [] && $queue['statusOnly'] === [] && $queue['retire'] === [])
            return true;

        return (time() - (int)$queue['refreshedAt']) > self::QUEUE_MAX_AGE;
    }

    /**
     * Legt das Unternehmen fuer hiringOrganization ab.
     *
     * Liefert die API nichts, bleibt der letzte bekannte Stand stehen - ein
     * Ausfall soll nicht aus jeder Auszeichnung das Pflichtfeld nehmen.
     *
     * @return void
     */
    private function rememberOrganization(): void {

        $organization = $this->api->fetchOrganization();

        if ($organization === [])
            return;

        update_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_ORGANIZATION, $organization, 'no');
    }

    /**
     * @return array<string, mixed>
     */
    private function loadQueue(): array {

        $queue = get_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_QUEUE);

        if (!is_array($queue))
            $queue = [];

        return [
            'items'       => is_array($queue['items'] ?? null) ? $queue['items'] : [],
            'statusOnly'  => is_array($queue['statusOnly'] ?? null) ? $queue['statusOnly'] : [],
            'retire'      => is_array($queue['retire'] ?? null) ? $queue['retire'] : [],
            'total'       => (int)($queue['total'] ?? 0),
            'refreshedAt' => (int)($queue['refreshedAt'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $queue
     *
     * @return void
     */
    private function saveQueue(array $queue): void {

        // autoload = no: die Liste kann bei einem Erst-Sync einige Kilobyte
        // gross werden und wird nur im Cron gelesen.
        update_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_QUEUE, $queue, 'no');
    }

    /**
     * Nimmt die Sperre fuer einen Lauf.
     *
     * Wie WP_Upgrader::create_lock(): ein INSERT IGNORE auf die Options-Tabelle
     * ist atomar, von zwei gleichzeitigen Laeufen bekommt nur einer die Zeile.
     * add_option() taugt dafuer nicht - es fragt erst und schreibt dann mit ON
     * DUPLICATE KEY UPDATE, beide Laeufe bekaemen true.
     *
     * @return bool
     */
    private function acquireLock(): bool {

        global $wpdb;

        $name = HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_LOCK;
        $now = (string)time();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomare Sperre, die Options-API kann das nicht
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no')",
            $name,
            $now
        ));

        if ($inserted)
            return true;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- die Sperre darf nicht aus einem Cache kommen
        $since = (string)$wpdb->get_var($wpdb->prepare(
            "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s",
            $name
        ));

        if ((int)$since > time() - self::LOCK_TIMEOUT)
            return false;

        // Eine verwaiste Sperre uebernehmen - aber nur, wenn kein anderer Lauf
        // ihr gerade zuvorgekommen ist.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- s. o.
        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s",
            $now,
            $name,
            $since
        ));

        return (int)$taken === 1;
    }

    /**
     * @return void
     */
    private function releaseLock(): void {

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Gegenstueck zu acquireLock()
        $wpdb->delete($wpdb->options, ['option_name' => HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_LOCK]);
    }

    /**
     * Die Zaehler eines Laufs, alle auf Null.
     *
     * @return array<string, mixed>
     */
    private static function emptyResult(): array {

        return [
            'created'     => 0,
            'updated'     => 0,
            'retired'     => 0,
            'failed'      => 0,
            'pending'     => 0,
            'unreachable' => false,
            'message'     => '',
        ];
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    private function rememberStatus(array $result): array {

        $result['finishedAt'] = time();

        update_option(HEYRECRUIT_JOB_SYNC_OPTION_PREFIX . self::OPTION_STATUS, $result, 'no');

        return $result;
    }
}

<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

if (!defined('ABSPATH')) {
    exit;
}

final class CrawlAnalytics
{
    private const PER_PAGE = [25, 50, 100];

    public static function language(): string
    {
        $locale = function_exists('determine_locale') ? (string) determine_locale() : 'en_US';
        if (str_starts_with($locale, 'cs')) return 'cs';
        if (str_starts_with($locale, 'sk')) return 'sk';
        if (str_starts_with($locale, 'de')) return 'de';
        return 'en';
    }

    public static function t(string $key): string
    {
        $all = self::translations();
        $lang = self::language();
        return (string) ($all[$lang][$key] ?? $all['en'][$key] ?? $key);
    }

    /**
     * Compatibility with the original monitoring page.
     *
     * @return array<string,int>
     */
    public static function summary(): array
    {
        $totals = [];
        foreach (Detector::history_rows() as $row) {
            $bot = (string) ($row['bot'] ?? self::t('unknown'));
            $totals[$bot] = ($totals[$bot] ?? 0) + (int) ($row['hits'] ?? 0);
        }
        arsort($totals);
        return $totals;
    }

    /**
     * @return array<mixed>
     */
    public static function dashboard(int $days = 30): array
    {
        $days = max(1, min(3650, $days));
        $cutoff = self::date_days_ago($days - 1);
        $rows = array_values(array_filter(Detector::history_rows(), static fn(array $row): bool => (string) ($row['date'] ?? '') >= $cutoff));
        $agents = [];
        $urls = [];
        $typeHits = array_fill_keys(AgentCatalog::typeKeys(), 0);
        $typeAgents = array_fill_keys(AgentCatalog::typeKeys(), []);
        $totalHits = 0;
        $errorHits = 0;
        $knownStatusHits = 0;
        $latest = '';

        foreach ($rows as $row) {
            $hits = max(0, (int) ($row['hits'] ?? 0));
            $bot = (string) ($row['bot'] ?? self::t('unknown'));
            $uri = (string) ($row['last_uri'] ?? '');
            $type = (string) ($row['agent_type'] ?? AgentCatalog::TYPE_PROBABLE);
            if (!in_array($type, AgentCatalog::typeKeys(), true)) {
                $type = AgentCatalog::TYPE_PROBABLE;
            }
            $totalHits += $hits;
            $agents[$bot] = ($agents[$bot] ?? 0) + $hits;
            $typeHits[$type] = ($typeHits[$type] ?? 0) + $hits;
            $typeAgents[$type][$bot] = true;
            if ($uri !== '') {
                $urls[$uri] = ($urls[$uri] ?? 0) + $hits;
            }
            foreach ((array) ($row['status_codes'] ?? []) as $code => $count) {
                $number = (int) $code;
                $value = max(0, (int) $count);
                $knownStatusHits += $value;
                if ($number >= 400) {
                    $errorHits += $value;
                }
            }
            $candidate = trim((string) ($row['updated_at'] ?? ''));
            if ($candidate === '') {
                $candidate = (string) ($row['date'] ?? '');
            }
            if ($candidate > $latest) {
                $latest = $candidate;
            }
        }

        arsort($agents);
        arsort($urls);
        $typeSummary = [];
        foreach (AgentCatalog::typeKeys() as $type) {
            $typeSummary[$type] = [
                'hits' => (int) ($typeHits[$type] ?? 0),
                'agents' => count((array) ($typeAgents[$type] ?? [])),
            ];
        }

        return [
            'days' => $days,
            'total_hits' => $totalHits,
            'active_agents' => count($agents),
            'unique_urls' => count($urls),
            'last_visit' => $latest,
            'error_hits' => $errorHits,
            'known_status_hits' => $knownStatusHits,
            'top_agents' => array_slice($agents, 0, 10, true),
            'top_urls' => array_slice($urls, 0, 10, true),
            'type_summary' => $typeSummary,
            'has_data' => $rows !== [],
        ];
    }

    /**
     * @param array<mixed> $source
     * @return array<mixed>
     */
    public static function filter_args(array $source): array
    {
        $perPage = isset($source['per_page']) ? absint($source['per_page']) : 25;
        if (!in_array($perPage, self::PER_PAGE, true)) {
            $perPage = 25;
        }
        $status = isset($source['status']) ? sanitize_key((string) $source['status']) : 'all';
        if (!in_array($status, ['all', 'success', 'error', 'unknown'], true)) {
            $status = 'all';
        }
        $agentType = isset($source['agent_type']) ? sanitize_key((string) $source['agent_type']) : '';
        if ($agentType !== '' && !in_array($agentType, AgentCatalog::typeKeys(), true)) {
            $agentType = '';
        }
        return [
            'bot' => isset($source['bot']) ? sanitize_text_field((string) $source['bot']) : '',
            'agent_type' => $agentType,
            'date_from' => self::sanitize_date(isset($source['date_from']) ? (string) $source['date_from'] : ''),
            'date_to' => self::sanitize_date(isset($source['date_to']) ? (string) $source['date_to'] : ''),
            'url' => isset($source['url_search']) ? sanitize_text_field((string) $source['url_search']) : '',
            'status' => $status,
            'page' => max(1, isset($source['crawler_page']) ? absint($source['crawler_page']) : 1),
            'per_page' => $perPage,
        ];
    }

    /**
     * @param array<mixed> $args
     * @return array<mixed>
     */
    public static function filtered_history(array $args): array
    {
        $args = array_merge(self::filter_args([]), $args);
        $rows = self::all_filtered_rows($args);
        $total = count($rows);
        $perPage = (int) $args['per_page'];
        $pages = max(1, (int) ceil($total / max(1, $perPage)));
        $page = min(max(1, (int) $args['page']), $pages);
        $offset = ($page - 1) * $perPage;

        return [
            'items' => array_slice($rows, $offset, $perPage),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
            'args' => $args,
        ];
    }

    /**
     * @param array<mixed> $args
     * @return array<mixed>
     */
    public static function all_filtered_rows(array $args): array
    {
        $bot = trim((string) ($args['bot'] ?? ''));
        $agentType = trim((string) ($args['agent_type'] ?? ''));
        $from = trim((string) ($args['date_from'] ?? ''));
        $to = trim((string) ($args['date_to'] ?? ''));
        $url = self::lower(trim((string) ($args['url'] ?? '')));
        $status = (string) ($args['status'] ?? 'all');

        return array_values(array_filter(Detector::history_rows(), static function (array $row) use ($bot, $agentType, $from, $to, $url, $status): bool {
            if ($bot !== '' && (string) ($row['bot'] ?? '') !== $bot) return false;
            if ($agentType !== '' && (string) ($row['agent_type'] ?? AgentCatalog::TYPE_PROBABLE) !== $agentType) return false;
            $date = (string) ($row['date'] ?? '');
            if ($from !== '' && $date < $from) return false;
            if ($to !== '' && $date > $to) return false;
            if ($url !== '' && !str_contains(self::lower((string) ($row['last_uri'] ?? '')), $url)) return false;
            return self::matches_status((array) ($row['status_codes'] ?? []), $status);
        }));
    }

    /**
     * @return array<mixed>
     */
    public static function available_bots(): array
    {
        $bots = [];
        foreach (Detector::history_rows() as $row) {
            $bot = trim((string) ($row['bot'] ?? ''));
            if ($bot !== '') $bots[$bot] = true;
        }
        $bots = array_keys($bots);
        natcasesort($bots);
        return array_values($bots);
    }

    /**
     * @return array<mixed>
     */
    public static function available_types(): array
    {
        $result = [];
        foreach (AgentCatalog::typeKeys() as $type) {
            $result[$type] = self::type_label($type);
        }
        return $result;
    }

    /**
     * @param array<mixed> $codes
     */
    public static function status_text(array $codes): string
    {
        if ($codes === []) return self::t('status_unknown');
        $parts = [];
        foreach ($codes as $code => $hits) {
            $parts[] = (string) ((int) $code) . ' × ' . (string) ((int) $hits);
        }
        return implode(', ', $parts);
    }

    public static function type_label(string $type): string
    {
        return self::t('type_' . $type);
    }

    public static function type_description(string $type): string
    {
        return self::t('type_' . $type . '_description');
    }

    public static function assignment_label(string $assignment): string
    {
        $key = in_array($assignment, ['official', 'probable', 'legacy', 'unknown'], true) ? $assignment : 'unknown';
        return self::t('assignment_' . $key);
    }

    public static function identity_label(string $basis): string
    {
        return $basis === 'user_agent_only' ? self::t('identity_user_agent_only') : self::t('unknown');
    }

    /**
     * @return array<mixed>
     */
    public static function bot_information(): array
    {
        return AgentCatalog::information();
    }

    /**
     * @return array<mixed>
     */
    public static function robots_control_tokens(): array
    {
        return AgentCatalog::robotsControlTokens();
    }

    /**
     * @param array<mixed> $row
     */
    public static function classification_text(array $row): string
    {
        $owner = trim((string) ($row['owner'] ?? ''));
        $service = trim((string) ($row['service'] ?? ''));
        $group = $owner;
        if ($service !== '') {
            $group .= ($group !== '' ? ' / ' : '') . $service;
        }
        $parts = [self::type_label((string) ($row['agent_type'] ?? AgentCatalog::TYPE_PROBABLE))];
        if ($group !== '') $parts[] = $group;
        $parts[] = self::assignment_label((string) ($row['assignment'] ?? 'unknown'));
        $parts[] = self::identity_label((string) ($row['identification_basis'] ?? 'user_agent_only'));
        return implode(' · ', $parts);
    }





    /**
     * @return array<mixed>
     */
    public static function per_page_options(): array
    {
        return self::PER_PAGE;
    }

    /**
     * @param array<mixed> $codes
     */
    private static function matches_status(array $codes, string $status): bool
    {
        if ($status === 'all') return true;
        if ($codes === []) return $status === 'unknown';
        if ($status === 'unknown') return false;
        foreach ($codes as $code => $hits) {
            if ((int) $hits <= 0) continue;
            $number = (int) $code;
            if ($status === 'success' && $number >= 200 && $number < 400) return true;
            if ($status === 'error' && $number >= 400) return true;
        }
        return false;
    }


    private static function sanitize_date(string $date): string
    {
        $date = trim($date);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : '';
    }

    private static function date_days_ago(int $days): string
    {
        try {
            $zone = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
            return (new \DateTimeImmutable('now', $zone))->modify('-' . max(0, $days) . ' days')->format('Y-m-d');
        } catch (\Throwable $e) {
            return gmdate('Y-m-d', time() - max(0, $days) * 86400);
        }
    }

    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /**
     * @return array<mixed>
     */
    private static function translations(): array
    {
        $en = [
            'page_title'=>'AI crawler access','summary_title'=>'AI agent monitoring summary','summary_intro'=>'A concise overview of detected AI crawler and user-triggered fetcher visits.','details_title'=>'Detailed AI crawler visits','details_intro'=>'Filter and page through detected visits. The table uses daily URL aggregates rather than individual raw server-log lines.','info_title'=>'Information about AI crawlers','info_intro'=>'Monitored agents, their operator or service, traffic classification, identification patterns and plain-language purpose.','visits_30'=>'Visits in the last 30 days','active_agents'=>'Detected AI agents','visited_urls'=>'Visited URLs','last_visit'=>'Latest visit','error_requests'=>'Error or blocked responses','status_not_available'=>'HTTP results are not available for older records.','tracking_explanation'=>'The monitor records public requests identified by the User-Agent header. It shows visited URLs, not the search query or private intent of the crawler.','identity_disclaimer'=>'A User-Agent string can be spoofed. Unless an external IP or DNS verification is performed, each visit is identified only by the declared User-Agent.','top_agents'=>'Most active agents','top_urls'=>'Most visited URLs','agent'=>'AI agent','visits'=>'Visits','visited_url'=>'Visited URL','date'=>'Date','updated'=>'Last detected','http_result'=>'HTTP result','actions'=>'Actions','view_details'=>'Show detailed AI crawler visits','view_info'=>'Information about monitored crawlers','export_html'=>'Export HTML report','export_csv'=>'Export CSV','export_json'=>'Export JSON','reports_backups'=>'Reports and backups','clear_stats'=>'Delete AI crawler statistics','no_data'=>'No crawler visits have been recorded yet. Enable AI crawler statistics in Website Settings.','no_filtered_data'=>'No records match the selected filters.','filter_title'=>'Filters','date_from'=>'From','date_to'=>'To','url_contains'=>'URL contains','all_agents'=>'All agents','all_agent_types'=>'All traffic types','all_results'=>'All results','filter_success'=>'Successful responses','filter_error'=>'Errors or blocked responses','filter_unknown'=>'HTTP result unavailable','apply_filters'=>'Apply filters','reset_filters'=>'Reset filters','rows_per_page'=>'Rows per page','showing'=>'Showing','of'=>'of','records'=>'records','previous'=>'Previous','next'=>'Next','patterns'=>'Identification patterns','description'=>'Description','other_urls'=>'Other URLs beyond the daily storage limit','status_unknown'=>'Not recorded','html_report_title'=>'AI crawler monitoring report','site'=>'Website','generated'=>'Generated','active_filters'=>'Active filters','no_filters'=>'No filters','unknown'=>'Unknown','summary_button_note'=>'Use the detailed view for filtering, pagination and exports.','current_history_exports'=>'Current monitoring report','legacy_history_export'=>'Full technical history and backup','summary_period'=>'Summary period: last 30 days.','http_known_note'=>'HTTP status tracking applies to visits recorded after this version was installed.','total_all_time'=>'All-time visits','agent_monitoring_legacy'=>'This legacy link now opens the new monitoring summary.','agent_type'=>'Traffic type','classification'=>'Classification','operator_group'=>'Operator / group','service'=>'Service or online product','assignment_status'=>'Assignment status','identity_check'=>'Identity check','identity_user_agent_only'=>'Identified only by User-Agent','assignment_official'=>'Officially documented agent','assignment_probable'=>'Probable public attribution','assignment_legacy'=>'Historical grouped record','assignment_unknown'=>'Unknown assignment','type_summary'=>'Five monitored traffic classes','agents_count'=>'Agents','official_information'=>'Official information','catalog_updated'=>'Agent catalogue updated','robots_tokens_title'=>'robots.txt control tokens that are not visitors','robots_tokens_intro'=>'These names control permitted data use in robots.txt but do not have their own HTTP crawler identity, so they should not be expected in visit logs.','control_token'=>'Control token','type_automatic_crawler'=>'Automated crawler','type_automatic_crawler_description'=>'Automated access for model development, ad checks, previews or other service operations.','type_ai_search_crawler'=>'AI search crawler','type_ai_search_crawler_description'=>'Discovers or indexes public content for AI search, answers, grounding or citations.','type_user_triggered_fetcher'=>'User-triggered fetch','type_user_triggered_fetcher_description'=>'Fetches a specific URL in response to a user or site-owner action.','type_general_data_crawler'=>'General data crawler','type_general_data_crawler_description'=>'Collects or fetches public data without a single clearly defined AI answer surface.','type_probable_agent'=>'Unverified or probable agent','type_probable_agent_description'=>'Publicly attributed or historical agent whose exact purpose or identity is not fully confirmed by the monitor.','matched_patterns'=>'Matched User-Agent patterns',
        ];
        $cs = [
            'page_title'=>'Přístup AI crawlerů','summary_title'=>'Souhrn monitorování AI agentů','summary_intro'=>'Stručný přehled zaznamenaných návštěv AI crawlerů a načtení vyvolaných uživatelem.','details_title'=>'Podrobné návštěvy AI crawlerů','details_intro'=>'Záznamy lze filtrovat a stránkovat. Tabulka zobrazuje denní souhrny podle navštívené URL, nikoli každý jednotlivý řádek serverového logu.','info_title'=>'Informace o AI crawlerech','info_intro'=>'Sledovaní agenti, jejich provozovatel nebo služba, typ návštěvy, rozpoznávací vzory a srozumitelný účel.','visits_30'=>'Návštěvy za posledních 30 dní','active_agents'=>'Zaznamenaní AI agenti','visited_urls'=>'Navštívené URL','last_visit'=>'Poslední návštěva','error_requests'=>'Chybové nebo blokované odpovědi','status_not_available'=>'U starších záznamů nejsou HTTP výsledky dostupné.','tracking_explanation'=>'Monitor zaznamenává veřejné požadavky rozpoznané podle hlavičky User-Agent. Ukazuje navštívené URL, nikoli hledaný dotaz nebo soukromý záměr crawleru.','identity_disclaimer'=>'Text User-Agent lze napodobit. Dokud není provedeno externí ověření IP nebo DNS, je každá návštěva rozpoznána pouze podle deklarované hlavičky User-Agent.','top_agents'=>'Nejaktivnější agenti','top_urls'=>'Nejnavštěvovanější URL','agent'=>'AI agent','visits'=>'Počet návštěv','visited_url'=>'Navštívená URL','date'=>'Datum','updated'=>'Naposledy zaznamenáno','http_result'=>'HTTP výsledek','actions'=>'Akce','view_details'=>'Zobrazit podrobné návštěvy AI crawlerů','view_info'=>'Informace o sledovaných crawlerech','export_html'=>'Exportovat HTML report','export_csv'=>'Exportovat CSV','export_json'=>'Exportovat JSON','reports_backups'=>'Reporty a zálohy','clear_stats'=>'Vymazat statistiky AI crawlerů','no_data'=>'Zatím nejsou zaznamenané návštěvy. Zapněte statistiky AI crawlerů v Nastavení webu.','no_filtered_data'=>'Vybraným filtrům neodpovídá žádný záznam.','filter_title'=>'Filtry','date_from'=>'Od data','date_to'=>'Do data','url_contains'=>'URL obsahuje','all_agents'=>'Všichni agenti','all_agent_types'=>'Všechny typy návštěv','all_results'=>'Všechny výsledky','filter_success'=>'Úspěšné odpovědi','filter_error'=>'Chyby nebo blokované odpovědi','filter_unknown'=>'HTTP výsledek není dostupný','apply_filters'=>'Použít filtry','reset_filters'=>'Zrušit filtry','rows_per_page'=>'Řádků na stránku','showing'=>'Zobrazeno','of'=>'z','records'=>'záznamů','previous'=>'Předchozí','next'=>'Další','patterns'=>'Rozpoznávací vzory','description'=>'Popis','other_urls'=>'Další URL nad denní limit úložiště','status_unknown'=>'Nezaznamenáno','html_report_title'=>'Report monitorování AI crawlerů','site'=>'Web','generated'=>'Vytvořeno','active_filters'=>'Aktivní filtry','no_filters'=>'Bez filtrů','unknown'=>'Neznámý','summary_button_note'=>'Pro filtrování, stránkování a exporty otevřete podrobný přehled.','current_history_exports'=>'Aktuální report monitorování','legacy_history_export'=>'Úplná technická historie a záloha','summary_period'=>'Souhrnné období: posledních 30 dní.','http_known_note'=>'Sledování HTTP stavů se vztahuje na návštěvy zaznamenané po instalaci této verze.','total_all_time'=>'Návštěvy celkem','agent_monitoring_legacy'=>'Původní odkaz nyní otevírá nový souhrn monitorování.','agent_type'=>'Typ návštěvy','classification'=>'Zařazení','operator_group'=>'Provozovatel / skupina','service'=>'Služba nebo online produkt','assignment_status'=>'Stav přiřazení','identity_check'=>'Ověření identity','identity_user_agent_only'=>'Rozpoznáno pouze podle User-Agent','assignment_official'=>'Oficiálně dokumentovaný agent','assignment_probable'=>'Pravděpodobné veřejné přiřazení','assignment_legacy'=>'Historický skupinový záznam','assignment_unknown'=>'Neznámé přiřazení','type_summary'=>'Pět typů sledovaných návštěv','agents_count'=>'Počet agentů','official_information'=>'Oficiální informace','catalog_updated'=>'Katalog agentů aktualizován','robots_tokens_title'=>'Řídicí tokeny robots.txt, které nejsou návštěvníky','robots_tokens_intro'=>'Tyto názvy řídí povolené využití dat v robots.txt, ale nemají vlastní HTTP identitu crawleru. V návštěvních záznamech je proto není třeba očekávat.','control_token'=>'Řídicí token','type_automatic_crawler'=>'Automatický crawler','type_automatic_crawler_description'=>'Automatizovaný přístup pro vývoj modelů, kontrolu reklam, náhledy nebo jiné provozní úlohy služby.','type_ai_search_crawler'=>'AI vyhledávací crawler','type_ai_search_crawler_description'=>'Objevuje nebo indexuje veřejný obsah pro AI vyhledávání, odpovědi, grounding nebo citace.','type_user_triggered_fetcher'=>'Načtení na pokyn uživatele','type_user_triggered_fetcher_description'=>'Načte konkrétní URL v reakci na akci uživatele nebo vlastníka služby či webu.','type_general_data_crawler'=>'Obecný datový crawler','type_general_data_crawler_description'=>'Sbírá nebo načítá veřejná data bez jediné jasně určené plochy AI odpovědí.','type_probable_agent'=>'Neověřený nebo pravděpodobně přiřazený agent','type_probable_agent_description'=>'Veřejně připisovaný nebo historický agent, jehož přesný účel či identitu monitor plně nepotvrdil.','matched_patterns'=>'Shodné vzory User-Agent',
        ];
        $sk = [
            'page_title'=>'Prístup AI crawlerov','summary_title'=>'Súhrn monitorovania AI agentov','summary_intro'=>'Stručný prehľad zaznamenaných návštev AI crawlerov a načítaní vyvolaných používateľom.','details_title'=>'Podrobné návštevy AI crawlerov','details_intro'=>'Záznamy možno filtrovať a stránkovať. Tabuľka zobrazuje denné súhrny podľa navštívenej URL, nie každý jednotlivý riadok serverového logu.','info_title'=>'Informácie o AI crawleroch','info_intro'=>'Sledovaní agenti, ich prevádzkovateľ alebo služba, typ návštevy, rozpoznávacie vzory a zrozumiteľný účel.','visits_30'=>'Návštevy za posledných 30 dní','active_agents'=>'Zaznamenaní AI agenti','visited_urls'=>'Navštívené URL','last_visit'=>'Posledná návšteva','error_requests'=>'Chybové alebo blokované odpovede','status_not_available'=>'Pri starších záznamoch nie sú HTTP výsledky dostupné.','tracking_explanation'=>'Monitor zaznamenáva verejné požiadavky rozpoznané podľa hlavičky User-Agent. Ukazuje navštívené URL, nie hľadaný dotaz ani súkromný zámer crawlera.','identity_disclaimer'=>'Text User-Agent možno napodobniť. Kým sa nevykoná externé overenie IP alebo DNS, každá návšteva je rozpoznaná iba podľa deklarovanej hlavičky User-Agent.','top_agents'=>'Najaktívnejší agenti','top_urls'=>'Najnavštevovanejšie URL','agent'=>'AI agent','visits'=>'Počet návštev','visited_url'=>'Navštívená URL','date'=>'Dátum','updated'=>'Naposledy zaznamenané','http_result'=>'HTTP výsledok','actions'=>'Akcie','view_details'=>'Zobraziť podrobné návštevy AI crawlerov','view_info'=>'Informácie o sledovaných crawleroch','export_html'=>'Exportovať HTML report','export_csv'=>'Exportovať CSV','export_json'=>'Exportovať JSON','reports_backups'=>'Reporty a zálohy','clear_stats'=>'Vymazať štatistiky AI crawlerov','no_data'=>'Zatiaľ nie sú zaznamenané návštevy. Zapnite štatistiky AI crawlerov v Nastaveniach webu.','no_filtered_data'=>'Vybraným filtrom nezodpovedá žiadny záznam.','filter_title'=>'Filtre','date_from'=>'Od dátumu','date_to'=>'Do dátumu','url_contains'=>'URL obsahuje','all_agents'=>'Všetci agenti','all_agent_types'=>'Všetky typy návštev','all_results'=>'Všetky výsledky','filter_success'=>'Úspešné odpovede','filter_error'=>'Chyby alebo blokované odpovede','filter_unknown'=>'HTTP výsledok nie je dostupný','apply_filters'=>'Použiť filtre','reset_filters'=>'Zrušiť filtre','rows_per_page'=>'Riadkov na stránku','showing'=>'Zobrazené','of'=>'z','records'=>'záznamov','previous'=>'Predchádzajúca','next'=>'Ďalšia','patterns'=>'Rozpoznávacie vzory','description'=>'Popis','other_urls'=>'Ďalšie URL nad denný limit úložiska','status_unknown'=>'Nezaznamenané','html_report_title'=>'Report monitorovania AI crawlerov','site'=>'Web','generated'=>'Vytvorené','active_filters'=>'Aktívne filtre','no_filters'=>'Bez filtrov','unknown'=>'Neznámy','summary_button_note'=>'Pre filtrovanie, stránkovanie a exporty otvorte podrobný prehľad.','current_history_exports'=>'Aktuálny report monitorovania','legacy_history_export'=>'Úplná technická história a záloha','summary_period'=>'Súhrnné obdobie: posledných 30 dní.','http_known_note'=>'Sledovanie HTTP stavov sa vzťahuje na návštevy zaznamenané po inštalácii tejto verzie.','total_all_time'=>'Návštevy celkom','agent_monitoring_legacy'=>'Pôvodný odkaz teraz otvára nový súhrn monitorovania.','agent_type'=>'Typ návštevy','classification'=>'Zaradenie','operator_group'=>'Prevádzkovateľ / skupina','service'=>'Služba alebo online produkt','assignment_status'=>'Stav priradenia','identity_check'=>'Overenie identity','identity_user_agent_only'=>'Rozpoznané iba podľa User-Agent','assignment_official'=>'Oficiálne dokumentovaný agent','assignment_probable'=>'Pravdepodobné verejné priradenie','assignment_legacy'=>'Historický skupinový záznam','assignment_unknown'=>'Neznáme priradenie','type_summary'=>'Päť typov sledovaných návštev','agents_count'=>'Počet agentov','official_information'=>'Oficiálne informácie','catalog_updated'=>'Katalóg agentov aktualizovaný','robots_tokens_title'=>'Riadiace tokeny robots.txt, ktoré nie sú návštevníkmi','robots_tokens_intro'=>'Tieto názvy riadia povolené využitie dát v robots.txt, ale nemajú vlastnú HTTP identitu crawlera. V záznamoch návštev ich preto netreba očakávať.','control_token'=>'Riadiaci token','type_automatic_crawler'=>'Automatický crawler','type_automatic_crawler_description'=>'Automatizovaný prístup pre vývoj modelov, kontrolu reklám, náhľady alebo iné prevádzkové úlohy služby.','type_ai_search_crawler'=>'AI vyhľadávací crawler','type_ai_search_crawler_description'=>'Objavuje alebo indexuje verejný obsah pre AI vyhľadávanie, odpovede, grounding alebo citácie.','type_user_triggered_fetcher'=>'Načítanie na pokyn používateľa','type_user_triggered_fetcher_description'=>'Načíta konkrétnu URL v reakcii na akciu používateľa alebo vlastníka služby či webu.','type_general_data_crawler'=>'Všeobecný dátový crawler','type_general_data_crawler_description'=>'Zbiera alebo načítava verejné dáta bez jednej jasne určenej plochy AI odpovedí.','type_probable_agent'=>'Neoverený alebo pravdepodobne priradený agent','type_probable_agent_description'=>'Verejne pripisovaný alebo historický agent, ktorého presný účel či identitu monitor úplne nepotvrdil.','matched_patterns'=>'Zhodné vzory User-Agent',
        ];
        $de = [
            'page_title'=>'Zugriff für KI-Crawler','summary_title'=>'Zusammenfassung der KI-Agenten-Überwachung','summary_intro'=>'Kompakte Übersicht erkannter Besuche von KI-Crawlern und nutzerinitiierten Fetchern.','details_title'=>'Detaillierte Besuche von KI-Crawlern','details_intro'=>'Die Einträge können gefiltert und seitenweise angezeigt werden. Die Tabelle zeigt tägliche Zusammenfassungen je URL, nicht jede einzelne Server-Logzeile.','info_title'=>'Informationen zu KI-Crawlern','info_intro'=>'Überwachte Agenten, Betreiber oder Dienst, Besuchstyp, Erkennungsmuster und verständlicher Zweck.','visits_30'=>'Besuche in den letzten 30 Tagen','active_agents'=>'Erkannte KI-Agenten','visited_urls'=>'Besuchte URLs','last_visit'=>'Letzter Besuch','error_requests'=>'Fehlerhafte oder blockierte Antworten','status_not_available'=>'Für ältere Einträge sind keine HTTP-Ergebnisse verfügbar.','tracking_explanation'=>'Die Überwachung erfasst öffentliche Anfragen anhand des User-Agent-Headers. Sie zeigt besuchte URLs, nicht die Suchanfrage oder die private Absicht des Crawlers.','identity_disclaimer'=>'Ein User-Agent-Text kann nachgeahmt werden. Ohne externe IP- oder DNS-Prüfung wird jeder Besuch nur anhand des angegebenen User-Agent-Headers erkannt.','top_agents'=>'Aktivste Agenten','top_urls'=>'Meistbesuchte URLs','agent'=>'KI-Agent','visits'=>'Besuche','visited_url'=>'Besuchte URL','date'=>'Datum','updated'=>'Zuletzt erkannt','http_result'=>'HTTP-Ergebnis','actions'=>'Aktionen','view_details'=>'Detaillierte Besuche anzeigen','view_info'=>'Informationen zu überwachten Crawlern','export_html'=>'HTML-Bericht exportieren','export_csv'=>'CSV exportieren','export_json'=>'JSON exportieren','reports_backups'=>'Berichte und Sicherungen','clear_stats'=>'Statistiken der KI-Crawler löschen','no_data'=>'Noch keine Besuche erfasst. Aktivieren Sie die KI-Crawler-Statistik in den Website-Einstellungen.','no_filtered_data'=>'Keine Einträge entsprechen den ausgewählten Filtern.','filter_title'=>'Filter','date_from'=>'Von','date_to'=>'Bis','url_contains'=>'URL enthält','all_agents'=>'Alle Agenten','all_agent_types'=>'Alle Besuchstypen','all_results'=>'Alle Ergebnisse','filter_success'=>'Erfolgreiche Antworten','filter_error'=>'Fehler oder blockierte Antworten','filter_unknown'=>'HTTP-Ergebnis nicht verfügbar','apply_filters'=>'Filter anwenden','reset_filters'=>'Filter zurücksetzen','rows_per_page'=>'Zeilen pro Seite','showing'=>'Angezeigt','of'=>'von','records'=>'Einträgen','previous'=>'Zurück','next'=>'Weiter','patterns'=>'Erkennungsmuster','description'=>'Beschreibung','other_urls'=>'Weitere URLs oberhalb des täglichen Speicherlimits','status_unknown'=>'Nicht erfasst','html_report_title'=>'Bericht zur KI-Crawler-Überwachung','site'=>'Website','generated'=>'Erstellt','active_filters'=>'Aktive Filter','no_filters'=>'Keine Filter','unknown'=>'Unbekannt','summary_button_note'=>'Öffnen Sie die Detailansicht für Filter, Seitennavigation und Exporte.','current_history_exports'=>'Aktueller Überwachungsbericht','legacy_history_export'=>'Vollständige technische Historie und Sicherung','summary_period'=>'Zusammenfassungszeitraum: letzte 30 Tage.','http_known_note'=>'Die Erfassung von HTTP-Statuscodes gilt für Besuche nach Installation dieser Version.','total_all_time'=>'Besuche insgesamt','agent_monitoring_legacy'=>'Der bisherige Link öffnet nun die neue Überwachungsübersicht.','agent_type'=>'Besuchstyp','classification'=>'Einordnung','operator_group'=>'Betreiber / Gruppe','service'=>'Dienst oder Online-Produkt','assignment_status'=>'Zuordnungsstatus','identity_check'=>'Identitätsprüfung','identity_user_agent_only'=>'Nur anhand des User-Agent erkannt','assignment_official'=>'Offiziell dokumentierter Agent','assignment_probable'=>'Wahrscheinliche öffentliche Zuordnung','assignment_legacy'=>'Historischer Gruppeneintrag','assignment_unknown'=>'Unbekannte Zuordnung','type_summary'=>'Fünf überwachte Besuchsklassen','agents_count'=>'Agenten','official_information'=>'Offizielle Informationen','catalog_updated'=>'Agentenkatalog aktualisiert','robots_tokens_title'=>'robots.txt-Steuerungstoken, die keine Besucher sind','robots_tokens_intro'=>'Diese Namen steuern die erlaubte Datennutzung in robots.txt, besitzen aber keine eigene HTTP-Crawler-Identität. Sie sind daher nicht als Besucher im Protokoll zu erwarten.','control_token'=>'Steuerungstoken','type_automatic_crawler'=>'Automatischer Crawler','type_automatic_crawler_description'=>'Automatisierter Zugriff für Modellentwicklung, Anzeigenprüfung, Vorschauen oder andere Betriebsaufgaben eines Dienstes.','type_ai_search_crawler'=>'KI-Suchcrawler','type_ai_search_crawler_description'=>'Entdeckt oder indexiert öffentliche Inhalte für KI-Suche, Antworten, Grounding oder Quellenangaben.','type_user_triggered_fetcher'=>'Nutzerinitiierter Abruf','type_user_triggered_fetcher_description'=>'Ruft eine konkrete URL als Reaktion auf eine Aktion eines Nutzers oder Website-/Dienstbetreibers ab.','type_general_data_crawler'=>'Allgemeiner Datencrawler','type_general_data_crawler_description'=>'Sammelt oder lädt öffentliche Daten ohne eine einzige klar definierte KI-Antwortoberfläche.','type_probable_agent'=>'Ungeprüfter oder wahrscheinlich zugeordneter Agent','type_probable_agent_description'=>'Öffentlich zugeschriebener oder historischer Agent, dessen genauer Zweck oder Identität vom Monitor nicht vollständig bestätigt wurde.','matched_patterns'=>'Übereinstimmende User-Agent-Muster',
        ];
        return ['en'=>$en, 'cs'=>$cs, 'sk'=>$sk, 'de'=>$de];
    }
}

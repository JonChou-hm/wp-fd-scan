<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/** Edition-neutral Help catalogue. Contains descriptions only, never PRO implementations. */
final class HelpCatalog
{
    /**
     * @return array<mixed>
     */
    private static function data(): array
    {
        return [
            'cs' => [
                'edition_notice' => 'Používáte FREE edici. Tato nápověda obsahuje také přehled funkcí dostupných v PRO edici; ty jsou označeny štítkem PRO.',
                'pro_overview_title' => 'Funkce dostupné v PRO edici',
                'pro_overview_intro' => 'Následující funkce nejsou aktivní součástí FREE balíku. Přehled vysvětluje jejich účel, aby bylo zřejmé, co může PRO edice doplnit.',
                'pro_badge' => 'PRO',
                'learn_more' => 'Zjistit více o PRO', 'buy_pro' => 'Koupit PRO', 'want_pro' => 'Chci PRO verzi',
                'comparison_title' => 'FREE vs. PRO',
                'comparison_intro' => 'Přehled ukazuje, které části jsou dostupné ve FREE a které doplňuje PRO doplněk.',
                'feature' => 'Funkce', 'free' => 'FREE', 'pro' => 'PRO', 'included' => 'Ano', 'not_included' => '—',
                'topics' => [
                    'ai_security_monitor' => ['AI Security Monitor', 'Bezpečnostní monitoring, auditní historie a detekce podezřelých či historicky škodlivých URL.'],
                    'schema' => ['Schema.org generátor a audit', 'Pokročilá práce se strukturovanými daty, kontrola kolizí a bezpečný ruční export JSON-LD.'],
                    'geo_audit' => ['GEO Audit', 'Audit připravenosti obsahu, entit, FAQ, citovatelnosti a dalších signálů pro generativní vyhledávání a AI odpovědi.'],
                    'taxonomy_audit' => ['Audit kategorií a taxonomií', 'Rychlý i rozšířený audit rubrik, produktových kategorií a dalších veřejných taxonomií.'],
                    'ai_visibility' => ['AI Visibility Audit', 'Lokální hodnocení připravenosti webu pro pochopení, citování, důvěryhodnost a úplnost znalostí v AI prostředí.'],
                    'advanced_geo_audits' => ['Pokročilé GEO audity', 'Rozšířené GEO kontroly, bezpečné zpracování page builderů, priority doporučení a hlubší diagnostika velkých webů.'],
                    'site_intelligence' => ['Site Intelligence', 'Hloubkové lokální analýzy struktury, obsahu a dalších signálů webu pro pokročilou diagnostiku.'],
                    'client_reports' => ['Klientské reporty', 'Rozšířené HTML, CSV a JSON reporty určené pro předání výsledků klientům nebo další zpracování.'],
                    'batch_engine' => ['Audit Batch Engine', 'Obnovitelné dávkové zpracování velkých webů s řízením paměti, průběhu a bezpečným pokračováním úloh.'],
                    'quality_gate' => ['Interní Quality Gate', 'Interní kontrola integrity, bezpečnosti a připravenosti kompletního pluginu před vydáním a při pokročilých kontrolách.'],
                ],
                'labels' => [
                    'ai_files'=>'AI soubory, LLMS a feedy','classic_sitemap'=>'Klasická XML sitemap','robots'=>'Správa robots.txt','crawler_access'=>'Přístup AI crawlerů','submission'=>'Submission nástroje','basic_diagnostics'=>'Základní diagnostika',
                    'ai_security_monitor'=>'AI Security Monitor','schema'=>'Schema.org generátor a audit','geo_audit'=>'GEO Audit','taxonomy_audit'=>'Audit kategorií a taxonomií','ai_visibility'=>'AI Visibility Audit','advanced_geo_audits'=>'Pokročilé GEO audity','site_intelligence'=>'Site Intelligence','client_reports'=>'Klientské reporty','batch_engine'=>'Audit Batch Engine','quality_gate'=>'Interní Quality Gate',
                ],
            ],
            'sk' => [
                'edition_notice' => 'Používate FREE edíciu. Táto nápoveda obsahuje aj prehľad funkcií dostupných v PRO edícii; tie sú označené štítkom PRO.',
                'pro_overview_title' => 'Funkcie dostupné v PRO edícii',
                'pro_overview_intro' => 'Nasledujúce funkcie nie sú aktívnou súčasťou FREE balíka. Prehľad vysvetľuje ich účel, aby bolo zrejmé, čo môže PRO edícia doplniť.',
                'pro_badge' => 'PRO', 'learn_more' => 'Zistiť viac o PRO', 'buy_pro' => 'Kúpiť PRO', 'want_pro' => 'Chcem PRO verziu',
                'comparison_title' => 'FREE vs. PRO', 'comparison_intro' => 'Prehľad ukazuje, ktoré časti sú dostupné vo FREE a ktoré dopĺňa PRO doplnok.',
                'feature'=>'Funkcia','free'=>'FREE','pro'=>'PRO','included'=>'Áno','not_included'=>'—',
                'topics' => [
                    'ai_security_monitor' => ['AI Security Monitor', 'Bezpečnostné monitorovanie, história auditu a detekcia podozrivých alebo historicky škodlivých URL.'],
                    'schema' => ['Schema.org generátor a audit', 'Pokročilá práca so štruktúrovanými dátami, kontrola kolízií a bezpečný ručný export JSON-LD.'],
                    'geo_audit' => ['GEO Audit', 'Audit pripravenosti obsahu, entít, FAQ, citovateľnosti a ďalších signálov pre generatívne vyhľadávanie a AI odpovede.'],
                    'taxonomy_audit' => ['Audit kategórií a taxonómií', 'Rýchly aj rozšírený audit kategórií, produktových kategórií a ďalších verejných taxonómií.'],
                    'ai_visibility' => ['AI Visibility Audit', 'Lokálne hodnotenie pripravenosti webu na pochopenie, citovanie, dôveryhodnosť a úplnosť znalostí v AI prostredí.'],
                    'advanced_geo_audits' => ['Pokročilé GEO audity', 'Rozšírené GEO kontroly, bezpečné spracovanie page builderov, priority odporúčaní a hlbšia diagnostika veľkých webov.'],
                    'site_intelligence' => ['Site Intelligence', 'Hĺbkové lokálne analýzy štruktúry, obsahu a ďalších signálov webu pre pokročilú diagnostiku.'],
                    'client_reports' => ['Klientske reporty', 'Rozšírené HTML, CSV a JSON reporty určené na odovzdanie výsledkov klientom alebo ďalšie spracovanie.'],
                    'batch_engine' => ['Audit Batch Engine', 'Obnoviteľné dávkové spracovanie veľkých webov s riadením pamäte, priebehu a bezpečným pokračovaním úloh.'],
                    'quality_gate' => ['Interný Quality Gate', 'Interná kontrola integrity, bezpečnosti a pripravenosti kompletného pluginu pred vydaním a pri pokročilých kontrolách.'],
                ],
                'labels' => [
                    'ai_files'=>'AI súbory, LLMS a feedy','classic_sitemap'=>'Klasická XML sitemap','robots'=>'Správa robots.txt','crawler_access'=>'Prístup AI crawlerov','submission'=>'Submission nástroje','basic_diagnostics'=>'Základná diagnostika',
                    'ai_security_monitor'=>'AI Security Monitor','schema'=>'Schema.org generátor a audit','geo_audit'=>'GEO Audit','taxonomy_audit'=>'Audit kategórií a taxonómií','ai_visibility'=>'AI Visibility Audit','advanced_geo_audits'=>'Pokročilé GEO audity','site_intelligence'=>'Site Intelligence','client_reports'=>'Klientske reporty','batch_engine'=>'Audit Batch Engine','quality_gate'=>'Interný Quality Gate',
                ],
            ],
            'de' => [
                'edition_notice' => 'Sie verwenden die FREE-Edition. Diese Hilfe enthält auch eine Übersicht der Funktionen der PRO-Edition; diese sind mit dem Label PRO gekennzeichnet.',
                'pro_overview_title' => 'Funktionen der PRO-Edition',
                'pro_overview_intro' => 'Die folgenden Funktionen sind kein aktiver Bestandteil des FREE-Pakets. Die Übersicht erklärt ihren Zweck und zeigt, welche Möglichkeiten das PRO-Add-on ergänzt.',
                'pro_badge'=>'PRO','learn_more'=>'Mehr über PRO erfahren','buy_pro'=>'PRO-Version kaufen','want_pro'=>'Ich möchte PRO',
                'comparison_title'=>'FREE vs. PRO','comparison_intro'=>'Die Übersicht zeigt, welche Bereiche in FREE enthalten sind und welche durch das PRO-Add-on ergänzt werden.',
                'feature'=>'Funktion','free'=>'FREE','pro'=>'PRO','included'=>'Ja','not_included'=>'—',
                'topics' => [
                    'ai_security_monitor' => ['AI Security Monitor', 'Sicherheitsüberwachung, Audit-Verlauf und Erkennung verdächtiger oder historisch schädlicher URLs.'],
                    'schema' => ['Schema.org-Generator und Audit', 'Erweiterte strukturierte Daten, Kollisionsprüfung und sicherer manueller JSON-LD-Export.'],
                    'geo_audit' => ['GEO Audit', 'Prüft Inhalte, Entitäten, FAQ, Zitierfähigkeit und weitere Signale für generative Suche und AI-Antworten.'],
                    'taxonomy_audit' => ['Kategorie- und Taxonomie-Audit', 'Schnelle und erweiterte Prüfung von Kategorien, WooCommerce-Produktkategorien und öffentlichen Taxonomien.'],
                    'ai_visibility' => ['AI Visibility Audit', 'Lokale Bewertung der Bereitschaft für Verständnis, Zitierung, Vertrauenswürdigkeit und Wissensvollständigkeit in AI-Umgebungen.'],
                    'advanced_geo_audits' => ['Erweiterte GEO-Audits', 'Zusätzliche GEO-Prüfungen, sichere Page-Builder-Verarbeitung, Prioritäten und tiefere Diagnose großer Websites.'],
                    'site_intelligence' => ['Site Intelligence', 'Tiefgehende lokale Analysen von Struktur, Inhalt und weiteren Website-Signalen für erweiterte Diagnostik.'],
                    'client_reports' => ['Kundenberichte', 'Erweiterte HTML-, CSV- und JSON-Berichte für Kundenübergabe und Weiterverarbeitung.'],
                    'batch_engine' => ['Audit Batch Engine', 'Fortsetzbare Stapelverarbeitung großer Websites mit kontrolliertem Speicherverbrauch und sicherem Wiederanlauf.'],
                    'quality_gate' => ['Interne Quality Gate', 'Interne Integritäts-, Sicherheits- und Release-Bereitschaftsprüfung des vollständigen Plugins.'],
                ],
                'labels' => [
                    'ai_files'=>'AI-Dateien, LLMS und Feeds','classic_sitemap'=>'Klassische XML-Sitemap','robots'=>'robots.txt-Verwaltung','crawler_access'=>'AI-Crawler-Zugriff','submission'=>'Submission-Werkzeuge','basic_diagnostics'=>'Basisdiagnostik',
                    'ai_security_monitor'=>'AI Security Monitor','schema'=>'Schema.org-Generator und Audit','geo_audit'=>'GEO Audit','taxonomy_audit'=>'Kategorie- und Taxonomie-Audit','ai_visibility'=>'AI Visibility Audit','advanced_geo_audits'=>'Erweiterte GEO-Audits','site_intelligence'=>'Site Intelligence','client_reports'=>'Kundenberichte','batch_engine'=>'Audit Batch Engine','quality_gate'=>'Interne Quality Gate',
                ],
            ],
            'en' => [
                'edition_notice' => 'You are using the FREE edition. This help also includes an overview of features available in the PRO edition; they are marked with a PRO badge.',
                'pro_overview_title' => 'Features available in the PRO edition',
                'pro_overview_intro' => 'The following features are not active parts of the FREE package. This overview explains their purpose so you can see what the PRO add-on can add.',
                'pro_badge'=>'PRO','learn_more'=>'Learn more about PRO','buy_pro'=>'Buy PRO','want_pro'=>'I want PRO',
                'comparison_title'=>'FREE vs. PRO','comparison_intro'=>'This overview shows which areas are included in FREE and which are added by the PRO add-on.',
                'feature'=>'Feature','free'=>'FREE','pro'=>'PRO','included'=>'Yes','not_included'=>'—',
                'topics' => [
                    'ai_security_monitor' => ['AI Security Monitor', 'Security monitoring, audit history, and detection of suspicious or historically malicious URLs.'],
                    'schema' => ['Schema.org generator and audit', 'Advanced structured-data support, collision checks, and safe manual JSON-LD export.'],
                    'geo_audit' => ['GEO Audit', 'Audits content, entities, FAQ, citation readiness, and other signals for generative search and AI answers.'],
                    'taxonomy_audit' => ['Category and taxonomy audit', 'Quick and extended audits of categories, WooCommerce product categories, and other public taxonomies.'],
                    'ai_visibility' => ['AI Visibility Audit', 'Local assessment of website readiness for understanding, citation, trust, and knowledge completeness in AI environments.'],
                    'advanced_geo_audits' => ['Advanced GEO audits', 'Additional GEO checks, safe page-builder processing, recommendation priorities, and deeper diagnostics for large sites.'],
                    'site_intelligence' => ['Site Intelligence', 'Deep local analysis of site structure, content, and other signals for advanced diagnostics.'],
                    'client_reports' => ['Client reports', 'Extended HTML, CSV, and JSON reports for client delivery or further processing.'],
                    'batch_engine' => ['Audit Batch Engine', 'Resumable batch processing for large sites with controlled memory use, progress tracking, and safe continuation.'],
                    'quality_gate' => ['Internal Quality Gate', 'Internal integrity, security, and release-readiness checks for the complete plugin.'],
                ],
                'labels' => [
                    'ai_files'=>'AI files, LLMS and feeds','classic_sitemap'=>'Classic XML sitemap','robots'=>'robots.txt management','crawler_access'=>'AI crawler access','submission'=>'Submission tools','basic_diagnostics'=>'Basic diagnostics',
                    'ai_security_monitor'=>'AI Security Monitor','schema'=>'Schema.org generator and audit','geo_audit'=>'GEO Audit','taxonomy_audit'=>'Category and taxonomy audit','ai_visibility'=>'AI Visibility Audit','advanced_geo_audits'=>'Advanced GEO audits','site_intelligence'=>'Site Intelligence','client_reports'=>'Client reports','batch_engine'=>'Audit Batch Engine','quality_gate'=>'Internal Quality Gate',
                ],
            ],
        ];
    }

    public static function text(string $language, string $key): string
    {
        $all = self::data();
        $table = $all[$language] ?? $all['en'];
        return (string) ($table[$key] ?? $all['en'][$key] ?? $key);
    }

    /**
     * @return array<mixed>
     */
    public static function proTopics(string $language): array
    {
        $all = self::data();
        return $all[$language]['topics'] ?? $all['en']['topics'];
    }

    public static function featureLabel(string $language, string $feature, string $fallback): string
    {
        $all = self::data();
        $labels = $all[$language]['labels'] ?? $all['en']['labels'];
        return (string) ($labels[$feature] ?? $fallback);
    }
}

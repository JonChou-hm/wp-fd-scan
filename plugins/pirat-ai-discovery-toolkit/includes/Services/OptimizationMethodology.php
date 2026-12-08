<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared SEO / AEO / GEO / AIO terminology used across the dashboard,
 * Help, plugin-list description and client HTML reports.
 */
final class OptimizationMethodology
{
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
        return (string)($all[$lang][$key] ?? $all['en'][$key] ?? $key);
    }

    public static function releaseStatus(): string
    {
        return self::t('release_status');
    }

    public static function overviewSubtitle(): string
    {
        return self::t('overview_subtitle');
    }

    public static function reportIntro(): string
    {
        return self::t('report_intro');
    }

    public static function reportFooter(): string
    {
        return self::t('report_footer');
    }

    public static function pluginDescription(): string
    {
        return self::t('plugin_description');
    }

    /**
     * @return array<mixed>
     */
    public static function definitions(): array
    {
        return [
            ['acronym' => 'SEO', 'title' => self::t('seo_title'), 'description' => self::t('seo_description')],
            ['acronym' => 'AEO', 'title' => self::t('aeo_title'), 'description' => self::t('aeo_description')],
            ['acronym' => 'GEO', 'title' => self::t('geo_title'), 'description' => self::t('geo_description')],
            ['acronym' => 'AIO', 'title' => self::t('aio_title'), 'description' => self::t('aio_description')],
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function translationHealth(): array
    {
        $all = self::translations();
        $languages = ['cs', 'sk', 'en', 'de'];
        $baseKeys = array_keys((array)($all['en'] ?? []));
        $missing = [];
        foreach ($languages as $lang) {
            foreach ($baseKeys as $key) {
                if (!array_key_exists($key, (array)($all[$lang] ?? []))) {
                    $missing[] = $lang . ':' . $key;
                }
            }
        }
        return ['ok' => $missing === [], 'languages' => count($languages), 'keys' => count($baseKeys), 'missing' => $missing];
    }

    /**
     * @return array<mixed>
     */
    public static function translations(): array
    {
        return [
            'cs' => [
                'release_status' => 'Kandidát pro WordPress.org',
                'overview_subtitle' => 'Lokální SEO, AEO a GEO připravenost webu v rámci širší AIO analýzy – AI Sitemap, LLMS, exporty a nástroje pro AI crawlery ve WordPressu.',
                'plugin_description' => 'Lokální analýza SEO, AEO a GEO připravenosti webu v rámci širší AIO metodiky. AI discovery soubory, audity, exporty a monitoring AI crawlerů.',
                'report_intro' => 'Tento report je součástí lokálního hodnocení SEO, AEO a GEO připravenosti webu v rámci širší AIO analýzy.',
                'report_footer' => 'P-I-R-@-T™ Tools – AI Discovery Toolkit · Lokální SEO, AEO a GEO připravenost webu v rámci širší AIO analýzy.',
                'section_title' => 'SEO, AEO, GEO a AIO v metodice pluginu',
                'section_intro' => 'Pojmy SEO, AEO, GEO a AIO se v odborné i marketingové praxi mohou částečně překrývat. P-I-R-@-T™ Tools – AI Discovery Toolkit je používá v následujícím významu:',
                'seo_title' => 'nalezitelnost',
                'seo_description' => 'Technická a obsahová připravenost webu pro jeho nalezení, procházení, indexaci a zobrazení ve vyhledávačích.',
                'aeo_title' => 'schopnost dát přímou odpověď',
                'aeo_description' => 'Připravenost obsahu poskytovat jasné, přesné a samostatně použitelné odpovědi na otázky uživatelů a odpovědních systémů.',
                'geo_title' => 'schopnost být použit a citován generativní AI',
                'geo_description' => 'Připravenost webu, jeho obsahu, entit a důkazů pro použití, zmínění nebo citování v odpovědích generativních AI systémů.',
                'aio_title' => 'celková připravenost webu, dat a značky pro systémy AI',
                'aio_description' => 'Zastřešující oblast zahrnující technickou dostupnost, strojovou čitelnost, entity, znalostní vztahy, důvěryhodnost, aktuálnost, odpovědi, citovatelnost a práci AI agentů.',
                'scope_statement' => 'Podle této definice AI Discovery Toolkit řeší lokální SEO, AEO a GEO připravenost webu v rámci širší AIO analýzy.',
                'external_note' => 'Plugin lokálně hodnotí předpoklady a připravenost webu. Skutečné externí dotazování AI služeb, kontrola reálných citací a načítání externích statistik bude patřit do samostatného doplňku P-I-R-@-T™ Tools – AI Visibility Monitor.',
            ],
            'sk' => [
                'release_status' => 'Kandidát pre WordPress.org',
                'overview_subtitle' => 'Lokálna pripravenosť webu pre SEO, AEO a GEO v rámci širšej AIO analýzy – AI Sitemap, LLMS, exporty a nástroje pre AI crawlery vo WordPresse.',
                'plugin_description' => 'Lokálna analýza pripravenosti webu pre SEO, AEO a GEO v rámci širšej AIO metodiky. AI discovery súbory, audity, exporty a monitoring AI crawlerov.',
                'report_intro' => 'Tento report je súčasťou lokálneho hodnotenia pripravenosti webu pre SEO, AEO a GEO v rámci širšej AIO analýzy.',
                'report_footer' => 'P-I-R-@-T™ Tools – AI Discovery Toolkit · Lokálna pripravenosť webu pre SEO, AEO a GEO v rámci širšej AIO analýzy.',
                'section_title' => 'SEO, AEO, GEO a AIO v metodike pluginu',
                'section_intro' => 'Pojmy SEO, AEO, GEO a AIO sa môžu v odbornej aj marketingovej praxi čiastočne prekrývať. P-I-R-@-T™ Tools – AI Discovery Toolkit ich používa v nasledujúcom význame:',
                'seo_title' => 'nájditeľnosť',
                'seo_description' => 'Technická a obsahová pripravenosť webu na jeho nájdenie, prehľadávanie, indexovanie a zobrazovanie vo vyhľadávačoch.',
                'aeo_title' => 'schopnosť poskytnúť priamu odpoveď',
                'aeo_description' => 'Pripravenosť obsahu poskytovať jasné, presné a samostatne použiteľné odpovede na otázky používateľov a odpovedných systémov.',
                'geo_title' => 'schopnosť byť použitý a citovaný generatívnou AI',
                'geo_description' => 'Pripravenosť webu, jeho obsahu, entít a dôkazov na použitie, uvedenie alebo citovanie v odpovediach generatívnych AI systémov.',
                'aio_title' => 'celková pripravenosť webu, dát a značky pre systémy AI',
                'aio_description' => 'Zastrešujúca oblasť zahŕňajúca technickú dostupnosť, strojovú čitateľnosť, entity, znalostné vzťahy, dôveryhodnosť, aktuálnosť, odpovede, citovateľnosť a prácu AI agentov.',
                'scope_statement' => 'Podľa tejto definície AI Discovery Toolkit rieši lokálnu pripravenosť webu pre SEO, AEO a GEO v rámci širšej AIO analýzy.',
                'external_note' => 'Plugin lokálne hodnotí predpoklady a pripravenosť webu. Skutočné externé dopytovanie AI služieb, kontrola reálnych citácií a načítanie externých štatistík bude patriť do samostatného doplnku P-I-R-@-T™ Tools – AI Visibility Monitor.',
            ],
            'en' => [
                'release_status' => 'WordPress.org review candidate',
                'overview_subtitle' => 'Local SEO, AEO and GEO website readiness within a broader AIO analysis – AI Sitemaps, LLMS, exports and AI crawler tools for WordPress.',
                'plugin_description' => 'Local SEO, AEO and GEO website-readiness analysis within a broader AIO methodology. AI discovery files, audits, exports and AI crawler monitoring.',
                'report_intro' => 'This report is part of the local evaluation of SEO, AEO and GEO website readiness within a broader AIO analysis.',
                'report_footer' => 'P-I-R-@-T™ Tools – AI Discovery Toolkit · Local SEO, AEO and GEO website readiness within a broader AIO analysis.',
                'section_title' => 'SEO, AEO, GEO and AIO in the plugin methodology',
                'section_intro' => 'The terms SEO, AEO, GEO and AIO may partially overlap in professional and marketing use. P-I-R-@-T™ Tools – AI Discovery Toolkit uses them as follows:',
                'seo_title' => 'discoverability',
                'seo_description' => 'The technical and content readiness of a website to be discovered, crawled, indexed and displayed by search engines.',
                'aeo_title' => 'the ability to provide a direct answer',
                'aeo_description' => 'The readiness of content to provide clear, accurate and independently usable answers to questions from users and answer engines.',
                'geo_title' => 'the ability to be used and cited by generative AI',
                'geo_description' => 'The readiness of a website, its content, entities and supporting evidence to be used, mentioned or cited in responses generated by AI systems.',
                'aio_title' => 'the overall readiness of the website, data and brand for AI systems',
                'aio_description' => 'A broader discipline covering technical accessibility, machine readability, entities, knowledge relationships, trustworthiness, freshness, answerability, citation readiness and AI agent access.',
                'scope_statement' => 'Under this definition, AI Discovery Toolkit evaluates local SEO, AEO and GEO website readiness as part of a broader AIO analysis.',
                'external_note' => 'The plugin evaluates website prerequisites and readiness locally. External AI queries, verification of actual citations and retrieval of external analytics will belong to the separate P-I-R-@-T™ Tools – AI Visibility Monitor add-on.',
            ],
            'de' => [
                'release_status' => 'WordPress.org-Prüfkandidat',
                'overview_subtitle' => 'Lokale SEO-, AEO- und GEO-Bereitschaft der Website im Rahmen einer umfassenderen AIO-Analyse – AI-Sitemaps, LLMS, Exporte und Werkzeuge für AI-Crawler in WordPress.',
                'plugin_description' => 'Lokale Analyse der SEO-, AEO- und GEO-Bereitschaft einer Website im Rahmen einer umfassenderen AIO-Methodik. AI-Discovery-Dateien, Audits, Exporte und AI-Crawler-Monitoring.',
                'report_intro' => 'Dieser Bericht ist Teil der lokalen Bewertung der SEO-, AEO- und GEO-Bereitschaft einer Website im Rahmen einer umfassenderen AIO-Analyse.',
                'report_footer' => 'P-I-R-@-T™ Tools – AI Discovery Toolkit · Lokale SEO-, AEO- und GEO-Bereitschaft der Website im Rahmen einer umfassenderen AIO-Analyse.',
                'section_title' => 'SEO, AEO, GEO und AIO in der Methodik des Plugins',
                'section_intro' => 'Die Begriffe SEO, AEO, GEO und AIO können sich in der fachlichen und kommerziellen Verwendung teilweise überschneiden. P-I-R-@-T™ Tools – AI Discovery Toolkit verwendet sie in folgender Bedeutung:',
                'seo_title' => 'Auffindbarkeit',
                'seo_description' => 'Die technische und inhaltliche Bereitschaft einer Website, von Suchmaschinen gefunden, gecrawlt, indexiert und angezeigt zu werden.',
                'aeo_title' => 'Fähigkeit, eine direkte Antwort zu liefern',
                'aeo_description' => 'Die Bereitschaft von Inhalten, klare, präzise und eigenständig nutzbare Antworten auf Fragen von Nutzern und Antwortsystemen bereitzustellen.',
                'geo_title' => 'Fähigkeit, von generativer KI genutzt und zitiert zu werden',
                'geo_description' => 'Die Bereitschaft einer Website, ihrer Inhalte, Entitäten und Nachweise, in Antworten generativer KI-Systeme verwendet, erwähnt oder zitiert zu werden.',
                'aio_title' => 'ganzheitliche Vorbereitung von Website, Daten und Marke für KI-Systeme',
                'aio_description' => 'Ein übergeordneter Bereich, der technische Erreichbarkeit, Maschinenlesbarkeit, Entitäten, Wissensbeziehungen, Vertrauenswürdigkeit, Aktualität, Antwortfähigkeit, Zitierfähigkeit und den Zugriff von AI-Agenten umfasst.',
                'scope_statement' => 'Nach dieser Definition bewertet AI Discovery Toolkit die lokale SEO-, AEO- und GEO-Bereitschaft einer Website im Rahmen einer umfassenderen AIO-Analyse.',
                'external_note' => 'Das Plugin bewertet die Voraussetzungen und die Bereitschaft der Website lokal. Externe Abfragen von AI-Diensten, die Prüfung tatsächlicher Zitate und das Laden externer Statistiken werden Bestandteil des separaten Add-ons P-I-R-@-T™ Tools – AI Visibility Monitor sein.',
            ],
        ];
    }
}

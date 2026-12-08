<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Edition-neutral admin language resolver and shared UI catalog.
 *
 * The catalog intentionally contains only stable administration chrome shared
 * by FREE/Core and the PRO runtime. Feature/report semantics remain in their
 * owning service translation maps.
 */
final class AdminLanguage
{
    public static function current(): string
    {
        $locale = function_exists('determine_locale') ? determine_locale() : 'en_US';
        if (str_starts_with($locale, 'cs')) {
            return 'cs';
        }
        if (str_starts_with($locale, 'sk')) {
            return 'sk';
        }
        if (str_starts_with($locale, 'de')) {
            return 'de';
        }
        return 'en';
    }

    /**
     * Return a localized shared administration label.
     */
    public static function text(string $key): string
    {
        $catalog = self::catalog();
        $supplement = AdminLanguageSupplement::catalog();
        $language = self::current();
        return (string)($supplement[$language][$key] ?? $catalog[$language][$key] ?? $supplement['en'][$key] ?? $catalog['en'][$key] ?? $key);
    }

    /**
     * Exposed for deterministic localization parity tests.
     *
     * @return array<string,array<string,string>>
     */
    public static function catalog(): array
    {
        return [
            'cs' => [
				'storage_limited_status'                => 'Omezený provoz',
				'storage_auto_layout'                   => 'Automatický výběr ověřeného úložiště.',
				'storage_previous_retained'             => 'Původní standardní úložiště zůstalo zachováno; existující data nejsou přepisována. Případný výsledek obnovy je v instalačním logu.',
				'storage_permissions_ok_guard_blocked'  => 'Lokální oprávnění jsou v pořádku, zápis blokuje HTTP Privacy Guard.',
				'storage_permissions_ok_marker_blocked' => 'Lokální oprávnění jsou v pořádku, vlastnictví úložiště není ověřeno.',
				'storage_http_guard_blocked'            => 'Zápis do privátního úložiště zůstává zablokován. HTTP ochranu nebylo možné ověřit.',
                'version'=>'Verze','build'=>'Build','author'=>'Autor','release_date'=>'Datum vydání','compatibility'=>'Kompatibilita',
                'php_verified'=>'ověřeno na PHP 8.2–8.5; minimální požadavek PHP 8.0; diagnostika prostředí je dostupná v menu pluginu.',
                'all_files_generated'=>'Všechny soubory byly vygenerovány.','generation_partial'=>'Generování bylo dokončeno částečně. Ostatní soubory byly dokončeny; podrobnosti jsou níže a v Logu.','cache_cleared'=>'Cache byla vyčištěna.',
                'generation_mode'=>'Režim generování','last_generation'=>'Poslední generování','next_cron'=>'Další cron','technical'=>'Technicky','not_run_yet'=>'zatím neproběhlo','not_scheduled'=>'není naplánován',
                'generated_files_status'=>'Stav generovaných souborů','file'=>'Soubor','url'=>'URL','exists'=>'Existuje','size'=>'Velikost','modified'=>'Změněno','validation'=>'Validace','yes'=>'Ano','no'=>'Ne','error'=>'Chyba','generate_ai_now'=>'Vygenerovat AI soubory nyní','clear_file_cache'=>'Vyčistit cache souborů',
                'website_settings_title'=>'Nastavení webu – P-I-R-@-T™ Tools – AI Discovery Toolkit','settings_saved'=>'Nastavení bylo úspěšně uloženo.','company_name'=>'Název společnosti','company_description'=>'Popis společnosti','email'=>'E-mail','phone'=>'Telefon','address'=>'Adresa',
                'manual_only'=>'Pouze ručně','daily'=>'Denně','weekly'=>'Týdně','monthly'=>'Měsíčně','batch_size'=>'Batch velikost','sitemap_urls_part'=>'URL v jedné sitemap části','product_limit_llms'=>'Limit produktů v llms-full.txt','post_limit_llms'=>'Limit článků v llms-full.txt','crawler_stats'=>'Statistiky AI crawlerů','enable_json_logging'=>'Zapnout zápis do JSON souborů','search_console_module'=>'Search Console modul','prepare_connection'=>'Připravit napojení','search_console_property'=>'Search Console property','bing_api_key'=>'Bing Webmaster API klíč','bing_verified_site'=>'Bing ověřený web','complete_data_removal'=>'Úplné odstranění dat',
                'export_check'=>'Kontrola exportů','damaged_exports_check'=>'Kontrola poškozených exportů','checked'=>'Zkontrolováno','ok_count'=>'v pořádku','errors_count'=>'chyby','run_check_again'=>'Spustit kontrolu znovu','type'=>'Typ','status'=>'Stav','structure'=>'Struktura','items'=>'Položek','checksum'=>'Kontrolní součet','clear_log'=>'Vymazat log',
                'seo_audit'=>'SEO audit webu','check'=>'Kontrola','note'=>'Poznámka','review'=>'Zkontrolovat',
                'geo_audit_title'=>'GEO Audit – Generative Engine Optimization','geo_audit_intro'=>'GEO Audit hodnotí připravenost webu pro dohledání, pochopení a použití v AI odpovědích. Kontroluje techniku, meta tagy, Schema.org, citovatelnost, entity, FAQ, aktuálnost a AI soubory.','geo_done'=>'GEO Audit byl dokončen. Výsledek je uložen do souborů pluginu.','geo_batch_done'=>'GEO Audit Batch Engine dokončil audit a vytvořil finální exporty.','audit_start_failed'=>'Auditní úlohu se nepodařilo spustit. Podrobnosti jsou v logu pluginu.','overview'=>'Přehled','total_geo_score'=>'Celkové GEO skóre','technical_score'=>'Technika','meta_tags'=>'Meta tagy','citability'=>'Citovatelnost','entities'=>'Entity','ai_files'=>'AI soubory','last_run'=>'Poslední běh','urls_checked'=>'Kontrolováno URL','priority_help_title'=>'Jak číst priority doporučení','priority_help_text'=>'Písmeno vyjadřuje naléhavost. Vysoký počet položek D neznamená kritický stav – jde převážně o informace a technické poznámky.','run_audit'=>'Spustit audit','mode'=>'Režim','quick_audit'=>'Rychlý audit','full_audit_limit'=>'Kompletní audit podle limitu','item_limit'=>'Limit položek','run_geo_audit'=>'Spustit GEO Audit',
                'unauthorized'=>'Nedostatečná oprávnění.','feature_unavailable'=>'Tato funkce není v aktuální edici dostupná.','invalid_export'=>'Neplatný export.','export_not_found'=>'Export nebyl nalezen.','unknown_module'=>'Neznámý modul.',
            ],
            'sk' => [
				'storage_limited_status'                => 'Obmedzená prevádzka',
				'storage_auto_layout'                   => 'Automatický výber overeného úložiska.',
				'storage_previous_retained'             => 'Pôvodné štandardné úložisko zostalo zachované; existujúce údaje sa neprepisujú. Prípadný výsledok obnovy je v inštalačnom logu.',
				'storage_permissions_ok_guard_blocked'  => 'Lokálne oprávnenia sú v poriadku, zápis blokuje HTTP Privacy Guard.',
				'storage_permissions_ok_marker_blocked' => 'Lokálne oprávnenia sú v poriadku, vlastníctvo úložiska nie je overené.',
				'storage_http_guard_blocked'            => 'Zápis do privátneho úložiska zostáva zablokovaný. HTTP ochranu nebolo možné overiť.',
                'version'=>'Verzia','build'=>'Build','author'=>'Autor','release_date'=>'Dátum vydania','compatibility'=>'Kompatibilita',
                'php_verified'=>'overené na PHP 8.2–8.5; minimálna požiadavka PHP 8.0; diagnostika prostredia je dostupná v menu pluginu.',
                'all_files_generated'=>'Všetky súbory boli vygenerované.','generation_partial'=>'Generovanie bolo dokončené čiastočne. Ostatné súbory boli dokončené; podrobnosti sú nižšie a v Logu.','cache_cleared'=>'Cache bola vyčistená.',
                'generation_mode'=>'Režim generovania','last_generation'=>'Posledné generovanie','next_cron'=>'Ďalší cron','technical'=>'Technicky','not_run_yet'=>'zatiaľ neprebehlo','not_scheduled'=>'nie je naplánovaný',
                'generated_files_status'=>'Stav generovaných súborov','file'=>'Súbor','url'=>'URL','exists'=>'Existuje','size'=>'Veľkosť','modified'=>'Zmenené','validation'=>'Validácia','yes'=>'Áno','no'=>'Nie','error'=>'Chyba','generate_ai_now'=>'Vygenerovať AI súbory teraz','clear_file_cache'=>'Vyčistiť cache súborov',
                'website_settings_title'=>'Nastavenia webu – P-I-R-@-T™ Tools – AI Discovery Toolkit','settings_saved'=>'Nastavenia boli úspešne uložené.','company_name'=>'Názov spoločnosti','company_description'=>'Popis spoločnosti','email'=>'E-mail','phone'=>'Telefón','address'=>'Adresa',
                'manual_only'=>'Iba ručne','daily'=>'Denne','weekly'=>'Týždenne','monthly'=>'Mesačne','batch_size'=>'Veľkosť dávky','sitemap_urls_part'=>'URL v jednej časti sitemap','product_limit_llms'=>'Limit produktov v llms-full.txt','post_limit_llms'=>'Limit článkov v llms-full.txt','crawler_stats'=>'Štatistiky AI crawlerov','enable_json_logging'=>'Zapnúť zápis do JSON súborov','search_console_module'=>'Modul Search Console','prepare_connection'=>'Pripraviť prepojenie','search_console_property'=>'Search Console property','bing_api_key'=>'Bing Webmaster API kľúč','bing_verified_site'=>'Bing overený web','complete_data_removal'=>'Úplné odstránenie dát',
                'export_check'=>'Kontrola exportov','damaged_exports_check'=>'Kontrola poškodených exportov','checked'=>'Skontrolované','ok_count'=>'v poriadku','errors_count'=>'chyby','run_check_again'=>'Spustiť kontrolu znova','type'=>'Typ','status'=>'Stav','structure'=>'Štruktúra','items'=>'Položiek','checksum'=>'Kontrolný súčet','clear_log'=>'Vymazať log',
                'seo_audit'=>'SEO audit webu','check'=>'Kontrola','note'=>'Poznámka','review'=>'Skontrolovať',
                'geo_audit_title'=>'GEO Audit – Generative Engine Optimization','geo_audit_intro'=>'GEO Audit hodnotí pripravenosť webu na dohľadanie, pochopenie a použitie v AI odpovediach. Kontroluje techniku, meta tagy, Schema.org, citovateľnosť, entity, FAQ, aktuálnosť a AI súbory.','geo_done'=>'GEO Audit bol dokončený. Výsledok je uložený do súborov pluginu.','geo_batch_done'=>'GEO Audit Batch Engine dokončil audit a vytvoril finálne exporty.','audit_start_failed'=>'Auditnú úlohu sa nepodarilo spustiť. Podrobnosti sú v logu pluginu.','overview'=>'Prehľad','total_geo_score'=>'Celkové GEO skóre','technical_score'=>'Technika','meta_tags'=>'Meta tagy','citability'=>'Citovateľnosť','entities'=>'Entity','ai_files'=>'AI súbory','last_run'=>'Posledný beh','urls_checked'=>'Skontrolované URL','priority_help_title'=>'Ako čítať priority odporúčaní','priority_help_text'=>'Písmeno vyjadruje naliehavosť. Vysoký počet položiek D neznamená kritický stav – ide prevažne o informácie a technické poznámky.','run_audit'=>'Spustiť audit','mode'=>'Režim','quick_audit'=>'Rýchly audit','full_audit_limit'=>'Kompletný audit podľa limitu','item_limit'=>'Limit položiek','run_geo_audit'=>'Spustiť GEO Audit',
                'unauthorized'=>'Nedostatočné oprávnenia.','feature_unavailable'=>'Táto funkcia nie je v aktuálnej edícii dostupná.','invalid_export'=>'Neplatný export.','export_not_found'=>'Export nebol nájdený.','unknown_module'=>'Neznámy modul.',
            ],
            'de' => [
				'storage_limited_status'                => 'Eingeschränkter Betrieb',
				'storage_auto_layout'                   => 'Automatische Auswahl des geprüften Speichers.',
				'storage_previous_retained'             => 'Der ursprüngliche Standardspeicher bleibt erhalten; vorhandene Daten werden nicht überschrieben. Ein eventuelles Wiederherstellungsergebnis steht im Installationsprotokoll.',
				'storage_permissions_ok_guard_blocked'  => 'Lokale Berechtigungen sind in Ordnung; HTTP Privacy Guard blockiert Schreibzugriffe.',
				'storage_permissions_ok_marker_blocked' => 'Lokale Berechtigungen sind in Ordnung; Speichereigentum nicht verifiziert.',
				'storage_http_guard_blocked'            => 'Schreibzugriffe auf den privaten Speicher bleiben gesperrt. Der HTTP-Schutz konnte nicht verifiziert werden.',
                'version'=>'Version','build'=>'Build','author'=>'Autor','release_date'=>'Veröffentlichungsdatum','compatibility'=>'Kompatibilität',
                'php_verified'=>'auf PHP 8.2–8.5 geprüft; Mindestanforderung PHP 8.0; die Umgebungsdiagnose ist im Plugin-Menü verfügbar.',
                'all_files_generated'=>'Alle Dateien wurden erzeugt.','generation_partial'=>'Die Generierung wurde teilweise abgeschlossen. Die übrigen Dateien wurden fertiggestellt; Details finden Sie unten und im Log.','cache_cleared'=>'Der Cache wurde geleert.',
                'generation_mode'=>'Generierungsmodus','last_generation'=>'Letzte Generierung','next_cron'=>'Nächster Cron','technical'=>'Technisch','not_run_yet'=>'noch nicht ausgeführt','not_scheduled'=>'nicht geplant',
                'generated_files_status'=>'Status der erzeugten Dateien','file'=>'Datei','url'=>'URL','exists'=>'Vorhanden','size'=>'Größe','modified'=>'Geändert','validation'=>'Validierung','yes'=>'Ja','no'=>'Nein','error'=>'Fehler','generate_ai_now'=>'AI-Dateien jetzt erzeugen','clear_file_cache'=>'Datei-Cache leeren',
                'website_settings_title'=>'Website-Einstellungen – P-I-R-@-T™ Tools – AI Discovery Toolkit','settings_saved'=>'Die Einstellungen wurden erfolgreich gespeichert.','company_name'=>'Unternehmensname','company_description'=>'Unternehmensbeschreibung','email'=>'E-Mail','phone'=>'Telefon','address'=>'Adresse',
                'manual_only'=>'Nur manuell','daily'=>'Täglich','weekly'=>'Wöchentlich','monthly'=>'Monatlich','batch_size'=>'Batch-Größe','sitemap_urls_part'=>'URLs pro Sitemap-Teil','product_limit_llms'=>'Produktlimit in llms-full.txt','post_limit_llms'=>'Beitragslimit in llms-full.txt','crawler_stats'=>'AI-Crawler-Statistiken','enable_json_logging'=>'Protokollierung in JSON-Dateien aktivieren','search_console_module'=>'Search-Console-Modul','prepare_connection'=>'Anbindung vorbereiten','search_console_property'=>'Search-Console-Property','bing_api_key'=>'Bing-Webmaster-API-Schlüssel','bing_verified_site'=>'Von Bing bestätigte Website','complete_data_removal'=>'Vollständige Datenlöschung',
                'export_check'=>'Exportprüfung','damaged_exports_check'=>'Prüfung beschädigter Exporte','checked'=>'Geprüft','ok_count'=>'in Ordnung','errors_count'=>'Fehler','run_check_again'=>'Prüfung erneut ausführen','type'=>'Typ','status'=>'Status','structure'=>'Struktur','items'=>'Elemente','checksum'=>'Prüfsumme','clear_log'=>'Log löschen',
                'seo_audit'=>'SEO-Audit der Website','check'=>'Prüfung','note'=>'Hinweis','review'=>'Prüfen',
                'geo_audit_title'=>'GEO Audit – Generative Engine Optimization','geo_audit_intro'=>'Das GEO Audit bewertet, wie gut eine Website für Auffindbarkeit, Verständnis und Nutzung in AI-Antworten vorbereitet ist. Geprüft werden Technik, Meta-Tags, Schema.org, Zitierfähigkeit, Entitäten, FAQ, Aktualität und AI-Dateien.','geo_done'=>'Das GEO Audit wurde abgeschlossen. Das Ergebnis wurde in den Plugin-Dateien gespeichert.','geo_batch_done'=>'Die GEO Audit Batch Engine hat das Audit abgeschlossen und die finalen Exporte erstellt.','audit_start_failed'=>'Der Audit-Auftrag konnte nicht gestartet werden. Details finden Sie im Plugin-Log.','overview'=>'Übersicht','total_geo_score'=>'Gesamter GEO-Score','technical_score'=>'Technik','meta_tags'=>'Meta-Tags','citability'=>'Zitierfähigkeit','entities'=>'Entitäten','ai_files'=>'AI-Dateien','last_run'=>'Letzter Lauf','urls_checked'=>'Geprüfte URLs','priority_help_title'=>'Prioritäten der Empfehlungen verstehen','priority_help_text'=>'Der Buchstabe kennzeichnet die Dringlichkeit. Eine hohe Anzahl von D-Einträgen bedeutet keinen kritischen Zustand – überwiegend handelt es sich um Informationen und technische Hinweise.','run_audit'=>'Audit starten','mode'=>'Modus','quick_audit'=>'Schnellaudit','full_audit_limit'=>'Vollständiges Audit gemäß Limit','item_limit'=>'Elementlimit','run_geo_audit'=>'GEO Audit starten',
                'unauthorized'=>'Unzureichende Berechtigung.','feature_unavailable'=>'Diese Funktion ist in der aktuellen Edition nicht verfügbar.','invalid_export'=>'Ungültiger Export.','export_not_found'=>'Export wurde nicht gefunden.','unknown_module'=>'Unbekanntes Modul.',
            ],
            'en' => [
				'storage_limited_status'                 => 'Limited operation',
				'storage_auto_layout'                    => 'Automatic verified storage selection.',
				'storage_previous_retained'              => 'The original standard store is retained; existing data is not overwritten. If recovery was attempted, see the installation log.',
				'storage_permissions_ok_guard_blocked'   => 'Local permissions are OK; HTTP Privacy Guard blocks writes.',
				'storage_permissions_ok_marker_blocked'  => 'Local permissions are OK; storage ownership is not verified.',
				'storage_http_guard_blocked'             => 'Private storage writes remain blocked. HTTP protection could not be verified.',
                'version'=>'Version','build'=>'Build','author'=>'Author','release_date'=>'Release date','compatibility'=>'Compatibility',
                'php_verified'=>'verified on PHP 8.2–8.5; minimum requirement PHP 8.0; environment diagnostics are available in the plugin menu.',
                'all_files_generated'=>'All files were generated.','generation_partial'=>'Generation completed partially. The remaining files were completed; details are shown below and in the Log.','cache_cleared'=>'The cache was cleared.',
                'generation_mode'=>'Generation mode','last_generation'=>'Last generation','next_cron'=>'Next cron','technical'=>'Technical','not_run_yet'=>'not run yet','not_scheduled'=>'not scheduled',
                'generated_files_status'=>'Generated files status','file'=>'File','url'=>'URL','exists'=>'Exists','size'=>'Size','modified'=>'Modified','validation'=>'Validation','yes'=>'Yes','no'=>'No','error'=>'Error','generate_ai_now'=>'Generate AI files now','clear_file_cache'=>'Clear file cache',
                'website_settings_title'=>'Website Settings – P-I-R-@-T™ Tools – AI Discovery Toolkit','settings_saved'=>'Settings were saved successfully.','company_name'=>'Company name','company_description'=>'Company description','email'=>'Email','phone'=>'Phone','address'=>'Address',
                'manual_only'=>'Manual only','daily'=>'Daily','weekly'=>'Weekly','monthly'=>'Monthly','batch_size'=>'Batch size','sitemap_urls_part'=>'URLs per sitemap part','product_limit_llms'=>'Product limit in llms-full.txt','post_limit_llms'=>'Post limit in llms-full.txt','crawler_stats'=>'AI crawler statistics','enable_json_logging'=>'Enable logging to JSON files','search_console_module'=>'Search Console module','prepare_connection'=>'Prepare connection','search_console_property'=>'Search Console property','bing_api_key'=>'Bing Webmaster API key','bing_verified_site'=>'Bing verified site','complete_data_removal'=>'Complete data removal',
                'export_check'=>'Export check','damaged_exports_check'=>'Damaged export check','checked'=>'Checked','ok_count'=>'OK','errors_count'=>'errors','run_check_again'=>'Run check again','type'=>'Type','status'=>'Status','structure'=>'Structure','items'=>'Items','checksum'=>'Checksum','clear_log'=>'Clear log',
                'seo_audit'=>'Website SEO audit','check'=>'Check','note'=>'Note','review'=>'Review',
                'geo_audit_title'=>'GEO Audit – Generative Engine Optimization','geo_audit_intro'=>'GEO Audit evaluates how ready the site is to be found, understood, and used in AI answers. It checks technical signals, meta tags, Schema.org, citation readiness, entities, FAQ, freshness, and AI files.','geo_done'=>'GEO Audit completed. The result was saved to the plugin files.','geo_batch_done'=>'GEO Audit Batch Engine completed the audit and created the final exports.','audit_start_failed'=>'The audit job could not be started. Details are in the plugin log.','overview'=>'Overview','total_geo_score'=>'Overall GEO score','technical_score'=>'Technical','meta_tags'=>'Meta tags','citability'=>'Citation readiness','entities'=>'Entities','ai_files'=>'AI files','last_run'=>'Last run','urls_checked'=>'URLs checked','priority_help_title'=>'How to read recommendation priorities','priority_help_text'=>'The letter indicates urgency. A high number of D items does not mean a critical state – they are mostly informational and technical notes.','run_audit'=>'Run audit','mode'=>'Mode','quick_audit'=>'Quick audit','full_audit_limit'=>'Full audit up to the limit','item_limit'=>'Item limit','run_geo_audit'=>'Run GEO Audit',
                'unauthorized'=>'Insufficient permissions.','feature_unavailable'=>'This feature is not available in the current edition.','invalid_export'=>'Invalid export.','export_not_found'=>'Export not found.','unknown_module'=>'Unknown module.',
            ],
        ];
    }
}

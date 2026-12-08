<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Admin;

use AIST\Services\OptimizationMethodology;
use AIST\Core\HelpProviderRegistry;
use AIST\Core\HelpCatalog;
use AIST\Core\ProductLinks;
use AIST\Core\FeatureRegistry;

if (!defined('ABSPATH')) {
    exit;
}

final class Help
{
    public static function language(): string
    {
        $locale = determine_locale();
        if (str_starts_with($locale, 'cs')) return 'cs';
        if (str_starts_with($locale, 'sk')) return 'sk';
        if (str_starts_with($locale, 'de')) return 'de';
        return 'en';
    }

    /**
     * @return array<mixed>
     */
    public static function translations(): array
    {
        return HelpProviderRegistry::translations([
            'cs' => [
                'title' => 'Nápověda – P-I-R-@-T™ Tools – AI Discovery Toolkit',
                'language_note' => 'Nápověda se řídí jazykem administrace WordPressu. Podporovány jsou čeština, slovenština, němčina a americká angličtina.',
                'plugin_name' => 'Název pluginu',
                'subtitle' => 'Podtitul',
                'subtitle_value' => 'AI discovery soubory, LLMS, sitemapy a přístup AI crawlerů ve WordPressu.',
                'former_name' => 'Dřívější název',
                'former_name_value' => 'AI SEO Toolkit',
                'author' => 'Autor',
                'author_name' => 'Ilja Hynek, P-I-R-@-T™',
                'author_web' => 'Web autora',
                'version' => 'Verze',
                'status' => 'Stav',
                'status_value' => 'FREE – stabilní verze',
                'build' => 'Build',
                'release_date' => 'Datum vydání',
                'date' => 'Datum vývoje',
                'date_value' => 'listopad 2026',
				// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned -- Existing bilingual dictionaries intentionally use a legacy mixed-arrow layout; this waiver applies only to the new Bing labels.
				'bing_help_title'    => 'Bing Webmaster API a IndexNow (volitelné)',
				'bing_help_what'     => 'Klíč Bing Webmaster API slouží jen k ručnímu odeslání XML sitemap. Patří k účtu Bing a web musí být v tomto účtu ověřený. Klíč IndexNow je samostatný a nelze jej zaměnit.',
				'bing_help_steps'    => '1. Ověřte veřejně indexovatelný web v Bing Webmaster Tools. 2. V Settings > API Access > API Key vygenerujte klíč. 3. Vložte jej v Nastavení webu. 4. V AI Submission Center vyberte ověřený web a existující XML sitemap a stiskněte Odeslat sitemap do Bing.',
				'bing_help_without'  => 'Bez Bing API klíče funguje generování FREE discovery souborů, LLMS, XML sitemap i samostatný IndexNow. Samotné uložení klíče nic automaticky neodesílá.',
				'bing_help_security' => 'Klíč nesdělujte třetím stranám: poskytuje přístup k webům ověřeným v účtu Bing. Odeslání spouští výhradně administrátor. Neukládejte klíč do screenshotů a logů.',
				'bing_help_limits'   => 'Úspěšná odpověď API znamená přijetí požadavku, nikoli zaručenou indexaci. Neodesílejte testovací a noindex weby. Pro oznámení změn URL upřednostněte IndexNow.',
				// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
                'purpose_title' => 'K čemu plugin slouží',
                'purpose' => 'Plugin připravuje veřejné soubory pro objevování webu, LLMS, sitemapy a feedy. Obsahuje AI Submission Center, IndexNow a základní rozpoznávání AI crawlerů.',
                'files_title' => 'Generované soubory',
                'discovery_consistency_title' => 'Kanonické adresy a rozsah AI výstupů',
                'discovery_consistency_intro' => 'AI Sitemap a indexy používají vždy kanonickou adresu nastavenou ve WordPressu. Hlavička aktuálního požadavku, proxy, HTTP/HTTPS ani alternativní www host se nesmí propsat do trvale generovaných souborů.',
                'discovery_consistency_canonical' => 'Pokud na serveru zůstal fyzický ai-sitemap.xml nebo ai-index.xml ze starší verze, plugin jej při novém generování bezpečně aktualizuje, aby nepřekrýval novější virtuální výstup.',
                'discovery_consistency_taxonomy' => 'Soubor ai-categories.xml zachovává stávající název kvůli zpětné kompatibilitě, ale obsahuje všechny neprázdné veřejné taxonomie: rubriky, štítky, produktové taxonomie a veřejné vlastní taxonomie.',
                'discovery_consistency_llms' => 'llms-full.txt je čitelný výběrový přehled. Uvádí nastavené limity a odkazuje na úplné XML indexy; u velkých webů nejsou všechny URL ani celé texty vkládány do jediného TXT souboru.',
                'discovery_quality_title' => 'Jazyk a kvalita textových AI výstupů',
                'discovery_quality_intro' => 'Pevné nadpisy a vysvětlení v llms-full.txt se řídí jazykem webu ve WordPressu. Názvy a obsah jednotlivých položek zůstávají v původním jazyce.',
                'discovery_quality_summary' => 'Souhrny v ai-faq-feed.xml se zkracují na hranici věty nebo slova a při zkrácení končí výpustkou. Generátor již nerozděluje poslední slovo uprostřed.',
                'discovery_quality_title_fallback' => 'Prázdný název používá bezpečný fallback: WordPress titul, podporovaný SEO titul, čitelný slug, začátek obsahu nebo lokalizované označení bez názvu. Unicode mezery včetně NBSP se normalizují.',
                'features_title' => 'Hlavní funkce pluginu',
                'classic_title' => 'Klasická XML sitemap',
                'classic_intro' => 'Klasická XML sitemap je samostatně zapínatelný modul se třemi režimy: automatická detekce, použití existující sitemapy a vlastní bezpečné generování.',
                'classic_modes' => 'Automatický režim čte odkazy Sitemap z robots.txt a ověřuje známé adresy Rank Math, Yoast, SEOPress, AIOSEO, WordPressu i obecné /sitemap.xml. Aktivní SEO plugin sám o sobě nestačí: přijata je pouze URL stejné domény s HTTP 200 a XML kořenem sitemapindex nebo urlset. Parser bezpečně podporuje XML deklaraci, komentáře i xml-stylesheet s query parametry a u každého kandidáta zobrazí HTTP stav, Content-Type, kořen a použitý parser. Vlastní výstup používá /pirat-sitemap.xml.',
                'classic_scope' => 'Vlastní sitemap zahrnuje publikované stránky, příspěvky, produkty, veřejné vlastní typy obsahu a neprázdné veřejné taxonomie. Vylučuje přílohy, heslem chráněný obsah, cizí kanonické URL a známé noindex hodnoty.',
                'classic_limits' => 'Obsah se načítá po dávkách a rozděluje podle počtu URL a velikosti. Jedna část má nejvýše 50 000 URL a bezpečný limit 45 MB; doporučené nastavení je 5 000 URL na část.',
                'classic_free' => 'Klasická XML sitemap patří mezi základní funkce pluginu.',
                'note_title' => 'Poznámka',
                'note' => 'Veřejné výstupy mají odpovídat obsahu webu. Rozpoznání crawleru podle hlavičky User-Agent samo o sobě neověřuje jeho identitu.',
                'clean_install' => 'Stejný instalační ZIP lze použít pro čistou instalaci i přímou aktualizaci. Provozní adresáře a inicializace se připravují bezpečně až po aktivaci.',
                'industry_help_title' => 'Jak plugin poznává obor vašeho webu',
                'industry_help_scope' => 'Toto vysvětlení najdete ve FREE i PRO. Ukazuje, jak plugin odhaduje zaměření webu a k čemu slouží oficiální seznamy podnikatelských oborů. Pokročilé audity AI Visibility jsou dostupné jen v PRO; nápověda ve FREE je sama nezapíná.',
                'industry_help_catalogs' => 'Každá země má oficiální seznam oborů podnikání. Plugin navíc používá pravidla a související výrazy, podle nichž se snaží poznat, čemu se web skutečně věnuje. Samotný seznam, pravidla rozpoznávání a výsledný obor nejsou totéž.',
                'industry_help_counts' => 'Český seznam CZ-NACE 2025 má 1 763 položek včetně podrobnější české úrovně. Slovenský NACE Rev. 2.1 má 1 047 položek. Pro porovnávání podobných oborů v různých jazycích se používá také 938 společných významů. Počty se liší proto, že jednotlivé země rozdělují obory různě podrobně.',
                'industry_help_detection' => 'Plugin bere v úvahu hlavní informace o službách a produktech webu, související slova i různé názvy stejné činnosti. Sleduje také výrazy, které upozorňují na jiný obor. Jedno obecné slovo proto nestačí k bezpečnému určení podnikání.',
                'industry_help_regions' => 'Vhodný seznam závisí na jazyku a zemi, pro kterou je veřejný web určen: Česko používá CZ-NACE 2025, Slovensko NACE Rev. 2.1, Německo WZ 2025 a USA NAICS 2022. Samotná němčina ještě nemusí znamenat Německo a angličtina nemusí znamenat USA. Jazyk administrace WordPressu mění jen jazyk ovládání. Ani změna jazyka veřejného webu sama nezapne regionální vyhodnocování, pokud pro daný web není výslovně povolené.',
                'industry_help_mapping' => 'Podobný nebo přeložený název podnikání ještě neznamená, že má ve dvou zemích stejný klasifikační kód. Jeden obor může v jiné zemi odpovídat několika oborům, nebo přesný převod vůbec nemusí existovat. Plugin proto nespojuje české, evropské a americké kódy jen podle podobnosti slov.',
                'industry_help_fail_closed' => 'Když plugin nepozná vhodnou zemi, nemá příslušné podklady nebo si není oborem jistý, žádný klasifikační kód si nevymyslí. Výsledek nechá neurčený, případně nabídne pouze návrh, který je potřeba ověřit.',
                'industry_help_result' => 'Je rozdíl mezi oborem, který plugin skutečně používá, a pouhým návrhem k ověření. Základní vyhodnocení vychází z osvědčených pravidel pro 65 oborových profilů. Přesnější klasifikaci podle národního seznamu lze použít jen na výslovně povoleném webu, pro správnou zemi a při jednoznačné shodě s běžným výsledkem. Při nejistotě zůstává v platnosti bezpečný výchozí výsledek. Regionální klasifikace se neaktivuje automaticky a lze ji kdykoli vypnout.',
                'industry_help_sources' => 'Oficiální seznamy zveřejňují Český statistický úřad (CZ-NACE), Štatistický úrad SR (slovenský NACE), německý Destatis (WZ) a americký U.S. Census Bureau (NAICS). PRO pracuje s předem ověřenými verzemi těchto seznamů, aby opakované kontroly vycházely ze stejných podkladů.',
                'menu_workflow_title' => 'Doporučené pořadí práce v menu',
                'menu_workflow_intro' => 'Menu je záměrně seřazeno tak, aby základní vstupy byly před audity, které je používají. Pozdější položku můžete otevřít, ale bez předchozích dat může být výsledek obecnější nebo neúplný.',
                'menu_workflow_step_1' => 'Přehled – zkontrolujte stav pluginu a dostupné moduly.',
                'menu_workflow_step_2' => 'Nastavení webu – vyplňte hlavně název firmy nebo webu, popis, e-mail, telefon a adresu. Toto je první důležitý kontext pro další firemní a oborové vyhodnocení.',
                'menu_workflow_step_3' => 'PRO: Schema.org – pokud je v menu dostupné, ověřte Organization nebo LocalBusiness identitu, logo, adresu a sameAs odkazy ještě před audity.',
                'menu_workflow_step_4' => 'PRO: Audit kategorií a taxonomií a GEO Audit – získejte aktuální strukturální a obsahové důkazy webu.',
                'menu_workflow_step_5' => 'PRO: AI Visibility Audit – spouštějte až po Nastavení webu, ověření Schema.org a aktuálním GEO Auditu; volitelně využije i audit kategorií.',
                'menu_workflow_step_6' => 'PRO: Katalog oborů – podívejte se, který národní seznam je pro web vhodný a jaký obor plugin navrhuje nebo používá. Nejprve však vyplňte základní údaje o firmě a webu.',
                'menu_workflow_step_7' => 'PRO: pokročilé GEO moduly a Hloubková data webu – použijte pro detailní rozbor až po základním kontextu a hlavních auditech.',
                'menu_workflow_step_8' => 'AI soubory, Sitemap a XML, crawlery, reporty a diagnostika – technické výstupy lze používat samostatně, ale reporty interpretující firmu nebo obor dávají nejlepší smysl po předchozích krocích.',
                'audit_refresh_title' => 'Aktualizace dat před AI Visibility Auditem',
                'audit_refresh_text' => 'Po změně textu, titulku, služeb nebo produktů a po přidání, odebrání či změně stavu stránky nebo příspěvku spusťte nejprve nový GEO Audit v režimu FULL. AI Visibility Audit používá uložené výsledky GEO Auditu a sám změněný obsah znovu nenačítá.',
                'audit_refresh_order' => 'Správné pořadí: změna obsahu → GEO Audit FULL → AI Visibility Audit.',
                'menu_workflow_warning' => 'Nezačínejte ze zvědavosti pozdější auditní položkou, například AI Visibility nebo Katalogem oborů, pokud ještě nejsou vyplněny údaje v Nastavení webu. Plugin zůstane bezpečný, ale bez firemního kontextu může vrátit méně přesný nebo obecný výsledek.',
                'menu_workflow_free_note' => 'Ve FREE nejsou některé PRO řádky aktivní. Nápověda je přesto společná, aby bylo jasné, jak spolu vstupy, oborová detekce, AI Visibility a regionální klasifikace souvisejí.',
                'crawler_basic_title' => 'Přístup AI crawlerů',
                'crawler_basic_intro' => 'Základní rozpoznávání AI crawlerů používá hlavičku User-Agent a ukládá místní historii požadavků.',
                'crawler_basic_limits' => 'Hlavičku User-Agent lze napodobit. Google-Extended a Applebot-Extended jsou řídicí tokeny robots.txt, nikoli samostatní HTTP návštěvníci.',
                'crawler_feature' => 'Základní rozpoznávání AI crawlerů a místní historie',
            ],
            'sk' => [
                'title' => 'Nápoveda – P-I-R-@-T™ Tools – AI Discovery Toolkit',
                'language_note' => 'Nápoveda sa riadi jazykom administrácie WordPressu. Podporované sú čeština, slovenčina, nemčina a americká angličtina.',
                'plugin_name' => 'Názov pluginu',
                'subtitle' => 'Podtitul',
                'subtitle_value' => 'AI discovery súbory, LLMS, sitemapy a prístup AI crawlerov vo WordPresse.',
                'former_name' => 'Predchádzajúci názov',
                'former_name_value' => 'AI SEO Toolkit',
                'author' => 'Autor',
                'author_name' => 'Ilja Hynek, P-I-R-@-T™',
                'author_web' => 'Web autora',
                'version' => 'Verzia',
                'status' => 'Stav',
                'status_value' => 'FREE – stabilná verzia',
                'build' => 'Build',
                'release_date' => 'Dátum vydania',
                'date' => 'Dátum vývoja',
                'date_value' => 'november 2026',
				// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned -- Existing bilingual dictionaries intentionally use a legacy mixed-arrow layout; this waiver applies only to the new Bing labels.
				'bing_help_title'    => 'Bing Webmaster API a IndexNow (voliteľné)',
				'bing_help_what'     => 'Kľúč Bing Webmaster API slúži len na ručné odoslanie XML sitemap. Patrí k účtu Bing a web musí byť v tomto účte overený. Kľúč IndexNow je samostatný a nemožno ho zameniť.',
				'bing_help_steps'    => '1. Overte verejne indexovateľný web v Bing Webmaster Tools. 2. V Settings > API Access > API Key vytvorte kľúč. 3. Vložte ho do Nastavení webu. 4. V AI Submission Center vyberte overený web a existujúcu XML sitemap a stlačte Odoslať sitemap do Bing.',
				'bing_help_without'  => 'Bez Bing API kľúča funguje generovanie FREE discovery súborov, LLMS, XML sitemap aj samostatný IndexNow. Samotné uloženie kľúča nič automaticky neodosiela.',
				'bing_help_security' => 'Kľúč neposkytujte tretím stranám: umožňuje prístup k webom overeným v účte Bing. Odoslanie spúšťa výlučne administrátor. Neuvádzajte kľúč v snímkach obrazovky ani v logoch.',
				'bing_help_limits'   => 'Úspešná odpoveď API znamená prijatie požiadavky, nie zaručenú indexáciu. Neodosielajte testovacie a noindex weby. Na oznámenie zmien URL uprednostnite IndexNow.',
				// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
                'purpose_title' => 'Na čo plugin slúži',
                'purpose' => 'Plugin pripravuje verejné súbory na objavovanie webu, LLMS, sitemapy a feedy. Obsahuje AI Submission Center, IndexNow a základné rozpoznávanie AI crawlerov.',
                'files_title' => 'Generované súbory',
                'discovery_consistency_title' => 'Kanonické adresy a rozsah AI výstupov',
                'discovery_consistency_intro' => 'AI Sitemap a indexy vždy používajú kanonickú adresu nastavenú vo WordPresse. Hlavička aktuálnej požiadavky, proxy, HTTP/HTTPS ani alternatívny www host sa nesmú zapísať do trvalo generovaných súborov.',
                'discovery_consistency_canonical' => 'Ak na serveri zostal fyzický ai-sitemap.xml alebo ai-index.xml zo staršej verzie, plugin ho pri novom generovaní bezpečne aktualizuje, aby neprekrýval novší virtuálny výstup.',
                'discovery_consistency_taxonomy' => 'Súbor ai-categories.xml zachováva pôvodný názov kvôli spätnej kompatibilite, ale obsahuje všetky neprázdne verejné taxonómie: kategórie, značky, produktové taxonómie a verejné vlastné taxonómie.',
                'discovery_consistency_llms' => 'llms-full.txt je čitateľný výberový prehľad. Uvádza nastavené limity a odkazuje na úplné XML indexy; na veľkých weboch sa všetky URL ani celé texty nevkladajú do jedného TXT súboru.',
                'discovery_quality_title' => 'Jazyk a kvalita textových AI výstupov',
                'discovery_quality_intro' => 'Pevné nadpisy a vysvetlenia v llms-full.txt sa riadia jazykom webu vo WordPresse. Názvy a obsah jednotlivých položiek zostávajú v pôvodnom jazyku.',
                'discovery_quality_summary' => 'Súhrny v ai-faq-feed.xml sa skracujú na hranici vety alebo slova a pri skrátení končia výpustkou. Generátor už nerozdeľuje posledné slovo uprostred.',
                'discovery_quality_title_fallback' => 'Prázdny názov používa bezpečný fallback: WordPress titul, podporovaný SEO titul, čitateľný slug, začiatok obsahu alebo lokalizované označenie bez názvu. Unicode medzery vrátane NBSP sa normalizujú.',
                'features_title' => 'Hlavné funkcie pluginu',
                'classic_title' => 'Klasická XML sitemap',
                'classic_intro' => 'Klasická XML sitemap je samostatne zapínateľný modul s tromi režimami: automatická detekcia, použitie existujúcej sitemapy a bezpečné vlastné generovanie.',
                'classic_modes' => 'Automatický režim číta odkazy Sitemap z robots.txt a overuje známe adresy Rank Math, Yoast, SEOPress, AIOSEO, WordPressu aj všeobecnú /sitemap.xml. Aktívny SEO plugin sám osebe nestačí: prijme sa iba URL rovnakej domény s HTTP 200 a XML koreňom sitemapindex alebo urlset. Vlastný výstup používa /pirat-sitemap.xml.',
                'classic_scope' => 'Vlastná sitemap zahŕňa publikované stránky, príspevky, produkty, verejné vlastné typy obsahu a neprázdne verejné taxonómie. Vylučuje prílohy, heslom chránený obsah, cudzie kanonické URL a známe noindex hodnoty.',
                'classic_limits' => 'Obsah sa načítava po dávkach a rozdeľuje podľa počtu URL a veľkosti. Jedna časť má najviac 50 000 URL a bezpečný limit 45 MB; odporúčané nastavenie je 5 000 URL na časť.',
                'classic_free' => 'Klasická XML sitemap patrí medzi základné funkcie pluginu.',
                'note_title' => 'Poznámka',
                'note' => 'Verejné výstupy majú zodpovedať obsahu webu. Rozpoznanie crawlera podľa hlavičky User-Agent samo osebe neoveruje jeho identitu.',
                'clean_install' => 'Rovnaký inštalačný ZIP možno použiť na čistú inštaláciu aj priamu aktualizáciu. Prevádzkové adresáre a inicializácia sa pripravia bezpečne až po aktivácii.',
                'industry_help_title' => 'Ako plugin rozpoznáva zameranie vášho webu',
                'industry_help_scope' => 'Toto vysvetlenie je dostupné vo FREE aj PRO. Ukazuje, ako plugin odhaduje zameranie webu a na čo slúžia oficiálne zoznamy podnikateľských činností. Pokročilé audity AI Visibility sú dostupné len v PRO; samotná nápoveda ich vo FREE nezapína.',
                'industry_help_catalogs' => 'Každá krajina má oficiálny zoznam podnikateľských činností. Plugin navyše používa pravidlá a súvisiace výrazy, podľa ktorých sa snaží rozpoznať, čomu sa web skutočne venuje. Samotný zoznam, pravidlá rozpoznávania a výsledné odvetvie nie sú to isté.',
                'industry_help_counts' => 'Český zoznam CZ-NACE 2025 má 1 763 položiek vrátane podrobnejšej českej úrovne. Slovenský NACE Rev. 2.1 má 1 047 položiek. Na porovnávanie podobných činností v rôznych jazykoch sa používa aj 938 spoločných významov. Počty sa líšia preto, že jednotlivé krajiny členia činnosti s rôznou podrobnosťou.',
                'industry_help_detection' => 'Plugin berie do úvahy hlavné informácie o službách a produktoch webu, súvisiace slová aj rôzne pomenovania rovnakej činnosti. Sleduje aj výrazy, ktoré naznačujú iné odvetvie. Jedno všeobecné slovo preto nestačí na bezpečné určenie podnikania.',
                'industry_help_regions' => 'Vhodný zoznam závisí od jazyka a krajiny, pre ktorú je verejný web určený: Česko používa CZ-NACE 2025, Slovensko NACE Rev. 2.1, Nemecko WZ 2025 a USA NAICS 2022. Samotná nemčina nemusí znamenať Nemecko a angličtina nemusí znamenať USA. Jazyk administrácie WordPressu mení iba jazyk ovládania. Ani zmena jazyka verejného webu sama nezapne regionálne vyhodnocovanie, ak nie je pre daný web výslovne povolené.',
                'industry_help_mapping' => 'Podobný alebo preložený názov činnosti ešte neznamená, že má v dvoch krajinách rovnaký klasifikačný kód. Jedna činnosť môže v inej krajine zodpovedať viacerým činnostiam alebo presný prevod vôbec nemusí existovať. Plugin preto nespája európske a americké kódy iba podľa podobnosti slov.',
                'industry_help_fail_closed' => 'Ak plugin nerozpozná vhodnú krajinu, nemá potrebné podklady alebo si nie je odvetvím istý, žiadny klasifikačný kód si nevymyslí. Výsledok nechá neurčený alebo ponúkne iba návrh, ktorý treba overiť.',
                'industry_help_result' => 'Je rozdiel medzi odvetvím, ktoré plugin skutočne používa, a návrhom na overenie. Základné vyhodnotenie vychádza z osvedčených pravidiel pre 65 odvetvových profilov. Presnejšiu klasifikáciu podľa národného zoznamu možno použiť len na výslovne povolenom webe, pre správnu krajinu a pri jednoznačnej zhode s bežným výsledkom. Pri neistote zostáva v platnosti bezpečný východiskový výsledok. Regionálna klasifikácia sa neaktivuje automaticky a možno ju kedykoľvek vypnúť.',
                'industry_help_sources' => 'Oficiálne zoznamy zverejňujú Český statistický úřad (CZ-NACE), Štatistický úrad SR (slovenský NACE), nemecký Destatis (WZ) a americký U.S. Census Bureau (NAICS). PRO používa vopred overené verzie týchto zoznamov, aby opakované kontroly vychádzali z rovnakých podkladov.',
                'menu_workflow_title' => 'Odporúčané poradie práce v menu',
                'menu_workflow_intro' => 'Menu je zámerne zoradené tak, aby základné vstupy boli pred auditmi, ktoré ich používajú. Neskoršiu položku môžete otvoriť, ale bez predchádzajúcich údajov môže byť výsledok všeobecnejší alebo neúplný.',
                'menu_workflow_step_1' => 'Prehľad – skontrolujte stav pluginu a dostupné moduly.',
                'menu_workflow_step_2' => 'Nastavenia webu – vyplňte najmä názov firmy alebo webu, popis, e-mail, telefón a adresu. Toto je prvý dôležitý kontext pre ďalšie firemné a odvetvové vyhodnotenie.',
                'menu_workflow_step_3' => 'PRO: Schema.org – ak je v menu dostupné, overte identitu Organization alebo LocalBusiness, logo, adresu a sameAs odkazy ešte pred auditmi.',
                'menu_workflow_step_4' => 'PRO: Audit kategórií a taxonómií a GEO Audit – získajte aktuálne štrukturálne a obsahové dôkazy webu.',
                'menu_workflow_step_5' => 'PRO: AI Visibility Audit – spúšťajte až po Nastaveniach webu, overení Schema.org a aktuálnom GEO Audite; voliteľne využije aj audit kategórií.',
                'menu_workflow_step_6' => 'PRO: Katalóg odvetví – pozrite sa, ktorý národný zoznam je pre web vhodný a aké odvetvie plugin navrhuje alebo používa. Najskôr však vyplňte základné údaje o firme a webe.',
                'menu_workflow_step_7' => 'PRO: pokročilé GEO moduly a Hĺbkové údaje webu – použite na detailný rozbor až po základnom kontexte a hlavných auditoch.',
                'menu_workflow_step_8' => 'AI súbory, Sitemap a XML, crawlery, reporty a diagnostika – technické výstupy možno používať samostatne, ale reporty interpretujúce firmu alebo odvetvie dávajú najväčší zmysel po predchádzajúcich krokoch.',
                'audit_refresh_title' => 'Aktualizácia údajov pred AI Visibility Auditom',
                'audit_refresh_text' => 'Po zmene textu, titulku, služieb alebo produktov a po pridaní, odstránení či zmene stavu stránky alebo príspevku najskôr spustite nový GEO Audit v režime FULL. AI Visibility Audit používa uložené výsledky GEO Auditu a zmenený obsah sám opätovne nenačíta.',
                'audit_refresh_order' => 'Správne poradie: zmena obsahu → GEO Audit FULL → AI Visibility Audit.',
                'menu_workflow_warning' => 'Nezačínajte zo zvedavosti neskoršou auditnou položkou, napríklad AI Visibility alebo Katalógom odvetví, ak ešte nie sú vyplnené údaje v Nastaveniach webu. Plugin zostane bezpečný, ale bez firemného kontextu môže vrátiť menej presný alebo všeobecný výsledok.',
                'menu_workflow_free_note' => 'Vo FREE nie sú niektoré PRO riadky aktívne. Nápoveda je napriek tomu spoločná, aby bolo jasné, ako spolu vstupy, odvetvová detekcia, AI Visibility a regionálne klasifikácie súvisia.',
                'crawler_basic_title' => 'Prístup AI crawlerov',
                'crawler_basic_intro' => 'Základné rozpoznávanie AI crawlerov používa hlavičku User-Agent a ukladá miestnu históriu požiadaviek.',
                'crawler_basic_limits' => 'Hlavičku User-Agent možno napodobniť. Google-Extended a Applebot-Extended sú riadiace tokeny robots.txt, nie samostatní HTTP návštevníci.',
                'crawler_feature' => 'Základné rozpoznávanie AI crawlerov a miestna história',
            ],
            'de' => [
                'title' => 'Hilfe – P-I-R-@-T™ Tools – AI Discovery Toolkit',
                'language_note' => 'Die Hilfe folgt der Sprache der WordPress-Administration. Unterstützt werden Tschechisch, Slowakisch, Deutsch und US-Englisch.',
                'plugin_name' => 'Plugin-Name',
                'subtitle' => 'Untertitel',
                'subtitle_value' => 'AI-Discovery-Dateien, LLMS, Sitemaps und AI-Crawler-Zugriff in WordPress.',
                'former_name' => 'Früherer Name',
                'former_name_value' => 'AI SEO Toolkit',
                'author' => 'Autor',
                'author_name' => 'Ilja Hynek, P-I-R-@-T™',
                'author_web' => 'Website des Autors',
                'version' => 'Version',
                'status' => 'Status',
                'status_value' => 'FREE – stabile Version',
                'build' => 'Build',
                'release_date' => 'Veröffentlichungsdatum',
                'date' => 'Entwicklungsdatum',
                'date_value' => 'November 2026',
				// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned -- Existing bilingual dictionaries intentionally use a legacy mixed-arrow layout; this waiver applies only to the new Bing labels.
				'bing_help_title'    => 'Bing Webmaster API und IndexNow (optional)',
				'bing_help_what'     => 'Der Bing-Webmaster-API-Schlüssel dient nur zur manuellen XML-Sitemap-Übermittlung. Er gehört zum Bing-Konto; die Website muss dort verifiziert sein. Der separate IndexNow-Schlüssel ist nicht austauschbar.',
				'bing_help_steps'    => '1. Eine öffentlich indexierbare Website in Bing Webmaster Tools verifizieren. 2. Unter Settings > API Access > API Key einen Schlüssel erstellen. 3. In den Website-Einstellungen speichern. 4. Im AI Submission Center die verifizierte Website und eine vorhandene XML-Sitemap auswählen und Sitemap an Bing senden anklicken.',
				'bing_help_without'  => 'Ohne Bing-API-Schlüssel funktionieren die FREE-Discovery-Dateien, LLMS, XML-Sitemaps und das separate IndexNow weiter. Das Speichern löst keine automatische Übermittlung aus.',
				'bing_help_security' => 'Schlüssel nicht weitergeben: Er berechtigt zum Zugriff auf die im Bing-Konto verifizierten Websites. Nur der Administrator löst die Übermittlung aus. Schlüssel nicht in Screenshots oder Logs aufnehmen.',
				'bing_help_limits'   => 'Eine erfolgreiche API-Antwort bedeutet Annahme der Anfrage, nicht garantierte Indexierung. Keine Test- oder Noindex-Websites einreichen. Für geänderte URLs vorzugsweise IndexNow verwenden.',
				// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
                'purpose_title' => 'Wozu das Plugin dient',
                'purpose' => 'Das Plugin erstellt öffentliche Dateien zur Website-Erkennung, LLMS, Sitemaps und Feeds. Es enthält das AI Submission Center, IndexNow und eine grundlegende AI-Crawler-Erkennung.',
                'files_title' => 'Generierte Dateien',
                'discovery_consistency_title' => 'Kanonische URLs und Umfang der KI-Ausgaben',
                'discovery_consistency_intro' => 'AI-Sitemap und Indizes verwenden immer die in WordPress konfigurierte kanonische Adresse. Request-Header, Proxy, HTTP/HTTPS oder ein alternativer www-Host dürfen nicht in dauerhaft generierte Dateien einfließen.',
                'discovery_consistency_canonical' => 'Wenn eine physische ai-sitemap.xml oder ai-index.xml aus einer älteren Version im Webroot verblieben ist, aktualisiert das Plugin diese beim nächsten Generieren sicher, damit sie die neuere virtuelle Ausgabe nicht überschattet.',
                'discovery_consistency_taxonomy' => 'ai-categories.xml behält den bisherigen Dateinamen aus Kompatibilitätsgründen, enthält aber alle nichtleeren öffentlichen Taxonomien: Kategorien, Schlagwörter, Produkttaxonomien und öffentliche benutzerdefinierte Taxonomien.',
                'discovery_consistency_llms' => 'llms-full.txt ist eine lesbare Auswahlübersicht. Sie nennt die konfigurierten Grenzen und verweist auf vollständige XML-Indizes; bei großen Websites werden nicht alle URLs oder Volltexte in eine einzige TXT-Datei geschrieben.',
                'discovery_quality_title' => 'Sprache und Qualität textbasierter AI-Ausgaben',
                'discovery_quality_intro' => 'Feste Überschriften und Erläuterungen in llms-full.txt folgen der WordPress-Websitesprache. Titel und Inhalte einzelner Einträge bleiben in ihrer ursprünglichen Sprache.',
                'discovery_quality_summary' => 'Zusammenfassungen in ai-faq-feed.xml werden an einer Satz- oder Wortgrenze gekürzt und enden bei einer Kürzung mit Auslassungspunkten. Das letzte Wort wird nicht mehr geteilt.',
                'discovery_quality_title_fallback' => 'Leere Titel verwenden einen sicheren Fallback: WordPress-Titel, unterstützter SEO-Titel, lesbarer Slug, Inhaltsanfang oder eine lokalisierte Ohne-Titel-Bezeichnung. Unicode-Leerzeichen einschließlich NBSP werden normalisiert.',
                'features_title' => 'Wichtigste Plugin-Funktionen',
                'classic_title' => 'Klassische XML-Sitemap',
                'classic_intro' => 'Die klassische XML-Sitemap ist ein separat aktivierbares Modul mit drei Modi: automatische Erkennung, vorhandene Sitemap verwenden und sichere eigene Generierung.',
                'classic_modes' => 'Der automatische Modus liest Sitemap-Einträge aus robots.txt und prüft bekannte URLs von Rank Math, Yoast, SEOPress, AIOSEO, WordPress sowie die allgemeine /sitemap.xml. Ein aktives SEO-Plugin allein genügt nicht: akzeptiert wird nur eine URL derselben Domain mit HTTP 200 und dem XML-Wurzelelement sitemapindex oder urlset. Die eigene Ausgabe verwendet /pirat-sitemap.xml.',
                'classic_scope' => 'Die eigene Sitemap enthält veröffentlichte Seiten, Beiträge, Produkte, öffentliche Custom Post Types und nichtleere öffentliche Taxonomien. Anhänge, passwortgeschützte Inhalte, fremde kanonische URLs und bekannte noindex-Werte werden ausgeschlossen.',
                'classic_limits' => 'Inhalte werden in Datenbank-Batches geladen und nach URL-Anzahl und Dateigröße aufgeteilt. Ein Teil enthält höchstens 50.000 URLs und maximal 45 MB; empfohlen sind 5.000 URLs pro Teil.',
                'classic_free' => 'Die klassische XML-Sitemap gehört zu den Grundfunktionen des Plugins.',
                'note_title' => 'Hinweis',
                'note' => 'Öffentliche Ausgaben sollen dem Inhalt der Website entsprechen. Die Erkennung anhand des User-Agent-Headers bestätigt für sich allein keine Crawler-Identität.',
                'clean_install' => 'Dasselbe Installations-ZIP kann für eine Neuinstallation und ein direktes Update verwendet werden. Betriebsverzeichnisse und Initialisierung werden sicher erst nach der Aktivierung vorbereitet.',
                'industry_help_title' => 'So erkennt das Plugin die Branche Ihrer Website',
                'industry_help_scope' => 'Diese Erklärung ist in FREE und PRO enthalten. Sie zeigt, wie das Plugin die Tätigkeit einer Website einschätzt und wozu amtliche Branchenverzeichnisse dienen. Erweiterte AI-Visibility-Prüfungen stehen nur in PRO zur Verfügung; die Hilfe schaltet sie in FREE nicht frei.',
                'industry_help_catalogs' => 'Jedes Land veröffentlicht ein amtliches Verzeichnis der wirtschaftlichen Tätigkeiten. Das Plugin verwendet außerdem Regeln und passende Begriffe, um zu erkennen, was auf einer Website tatsächlich angeboten wird. Das Verzeichnis, die Erkennungsregeln und das ermittelte Ergebnis sind unterschiedliche Dinge.',
                'industry_help_counts' => 'Das tschechische CZ-NACE 2025 enthält 1.763 Einträge einschließlich einer zusätzlichen nationalen Unterteilung. Das slowakische NACE Rev. 2.1 enthält 1.047 Einträge. Für den Vergleich ähnlicher Tätigkeiten in verschiedenen Sprachen werden außerdem 938 gemeinsame Bedeutungen verwendet. Die Zahlen unterscheiden sich, weil Länder ihre Tätigkeiten unterschiedlich detailliert unterteilen.',
                'industry_help_detection' => 'Das Plugin berücksichtigt die wichtigsten Informationen über Produkte und Dienstleistungen, verwandte Wörter und verschiedene Bezeichnungen derselben Tätigkeit. Es achtet auch auf Begriffe, die auf eine andere Branche hinweisen. Ein einzelnes allgemeines Wort genügt deshalb nicht für eine zuverlässige Zuordnung.',
                'industry_help_regions' => 'Das passende Verzeichnis richtet sich nach Sprache und Zielland der öffentlichen Website: Tschechien verwendet CZ-NACE 2025, die Slowakei NACE Rev. 2.1, Deutschland WZ 2025 und die USA NAICS 2022. Deutsch bedeutet nicht automatisch Deutschland, Englisch nicht automatisch USA. Die Sprache des WordPress-Administrators ändert nur die Bedienoberfläche. Auch ein Wechsel der Website-Sprache allein aktiviert keine regionale Erkennung, die nicht ausdrücklich für diese Website freigegeben wurde.',
                'industry_help_mapping' => 'Eine ähnliche oder übersetzte Tätigkeitsbezeichnung bedeutet noch nicht, dass sie in verschiedenen Ländern denselben Code hat. Eine Tätigkeit kann anderswo mehreren Tätigkeiten entsprechen; manchmal ist keine eindeutige Zuordnung möglich. Deshalb verbindet das Plugin europäische und amerikanische Codes nicht nur anhand ähnlicher Wörter.',
                'industry_help_fail_closed' => 'Kann das Plugin das passende Land nicht bestimmen, fehlen die nötigen Daten oder ist die Branche unklar, erfindet es keinen Klassifikationscode. Das Ergebnis bleibt offen oder wird lediglich als Vorschlag angezeigt, den man überprüfen sollte.',
                'industry_help_result' => 'Es gibt einen Unterschied zwischen der tatsächlich verwendeten Branche und einem Vorschlag zur Überprüfung. Die Grundauswertung basiert auf bewährten Regeln für 65 Branchenprofile. Eine genauere Klassifikation anhand nationaler Verzeichnisse darf nur auf einer ausdrücklich freigegebenen Website, für das passende Land und bei eindeutiger Übereinstimmung mit dem normalen Ergebnis verwendet werden. Bei Zweifeln bleibt das sichere Ausgangsergebnis maßgeblich. Die regionale Klassifikation wird nicht automatisch aktiviert und kann jederzeit deaktiviert werden.',
                'industry_help_sources' => 'Die amtlichen Verzeichnisse stammen vom Český statistický úřad (CZ-NACE), vom Štatistický úrad SR (slowakisches NACE), von Destatis (WZ) und vom U.S. Census Bureau (NAICS). PRO nutzt vorab geprüfte Versionen dieser Daten, damit wiederholte Prüfungen auf derselben Grundlage beruhen.',
                'menu_workflow_title' => 'Empfohlene Reihenfolge im Menü',
                'menu_workflow_intro' => 'Das Menü ist bewusst so geordnet, dass Grunddaten vor den Audits stehen, die diese Daten verwenden. Spätere Punkte können geöffnet werden, liefern ohne vorherige Angaben aber möglicherweise allgemeinere oder unvollständige Ergebnisse.',
                'menu_workflow_step_1' => 'Übersicht – Status des Plugins und verfügbare Module prüfen.',
                'menu_workflow_step_2' => 'Website-Einstellungen – insbesondere Firmen- oder Websitename, Beschreibung, E-Mail, Telefon und Adresse ausfüllen. Dies ist der erste wichtige Kontext für spätere Unternehmens- und Branchenbewertungen.',
                'menu_workflow_step_3' => 'PRO: Schema.org – falls im Menü verfügbar, Organization- oder LocalBusiness-Identität, Logo, Adresse und sameAs-Links vor den Audits prüfen.',
                'menu_workflow_step_4' => 'PRO: Kategorien- und Taxonomie-Audit sowie GEO Audit – aktuelle strukturelle und inhaltliche Nachweise der Website erfassen.',
                'menu_workflow_step_5' => 'PRO: AI Visibility Audit – erst nach Website-Einstellungen, Schema.org-Prüfung und aktuellem GEO Audit starten; optional wird auch der Kategorieaudit genutzt.',
                'menu_workflow_step_6' => 'PRO: Branchenverzeichnisse – sehen Sie nach, welches nationale Verzeichnis für Ihre Website passt und welche Branche das Plugin vorschlägt oder verwendet. Tragen Sie vorher die wichtigsten Angaben zu Ihrem Unternehmen und Ihrer Website ein.',
                'menu_workflow_step_7' => 'PRO: erweiterte GEO-Module und Vertiefte Website-Daten – für Detailanalysen erst nach Grundkontext und Hauptaudits verwenden.',
                'menu_workflow_step_8' => 'KI-Dateien, Sitemap und XML, Crawler, Berichte und Diagnose – technische Ausgaben können separat genutzt werden; Berichte zur Firma oder Branche sind nach den vorherigen Schritten aussagekräftiger.',
                'audit_refresh_title' => 'GEO-Daten vor dem AI Visibility Audit aktualisieren',
                'audit_refresh_text' => 'Nach Änderungen an Texten, Titeln, Dienstleistungen oder Produkten sowie nach dem Hinzufügen, Entfernen oder einer Statusänderung von Seiten und Beiträgen zuerst einen neuen GEO Audit im Modus FULL ausführen. AI Visibility Audit verwendet gespeicherte GEO-Ergebnisse und lädt geänderte Website-Inhalte nicht selbst erneut.',
                'audit_refresh_order' => 'Richtige Reihenfolge: Website-Inhalt ändern → GEO Audit FULL → AI Visibility Audit.',
                'menu_workflow_warning' => 'Nicht aus Neugier mit einem späteren Auditpunkt wie AI Visibility oder dem Branchenkatalog beginnen, wenn die Website-Einstellungen noch nicht ausgefüllt sind. Das Plugin bleibt sicher, aber ohne Unternehmenskontext kann das Ergebnis weniger präzise oder allgemeiner sein.',
                'menu_workflow_free_note' => 'In FREE sind einige PRO-Menüpunkte nicht aktiv. Die Hilfe ist trotzdem gemeinsam, damit die Zusammenhänge zwischen Eingaben, Branchenerkennung, AI Visibility und regionalen Klassifikationen klar bleiben.',
                'crawler_basic_title' => 'AI-Crawler-Zugriff',
                'crawler_basic_intro' => 'Die grundlegende AI-Crawler-Erkennung verwendet den User-Agent-Header und speichert einen lokalen Anfrageverlauf.',
                'crawler_basic_limits' => 'Der User-Agent-Header kann nachgeahmt werden. Google-Extended und Applebot-Extended sind Steuertoken für robots.txt und keine eigenständigen HTTP-Besucher.',
                'crawler_feature' => 'Grundlegende AI-Crawler-Erkennung und lokaler Verlauf',
            ],
            'en' => [
                'title' => 'Help – P-I-R-@-T™ Tools – AI Discovery Toolkit',
                'language_note' => 'Help follows the WordPress administration language. Czech, Slovak, German and US English are supported.',
                'plugin_name' => 'Plugin name',
                'subtitle' => 'Subtitle',
                'subtitle_value' => 'AI discovery files, LLMS, sitemaps and AI crawler access in WordPress.',
                'former_name' => 'Former name',
                'former_name_value' => 'AI SEO Toolkit',
                'author' => 'Author',
                'author_name' => 'Ilja Hynek, P-I-R-@-T™',
                'author_web' => 'Author website',
                'version' => 'Version',
                'status' => 'Status',
                'status_value' => 'FREE – WordPress.org review candidate',
                'build' => 'Build',
                'release_date' => 'Release date',
                'date' => 'Development date',
                'date_value' => 'November 2026',
				// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned -- Existing bilingual dictionaries intentionally use a legacy mixed-arrow layout; this waiver applies only to the new Bing labels.
				'bing_help_title'    => 'Bing Webmaster API and IndexNow (optional)',
				'bing_help_what'     => 'A Bing Webmaster API key is only used to manually submit an XML sitemap. It belongs to the Bing account; the site must be verified in that account. The separate IndexNow ownership key is not interchangeable.',
				'bing_help_steps'    => '1. Verify a publicly indexable site in Bing Webmaster Tools. 2. Create a key under Settings > API Access > API Key. 3. Save it in Website Settings. 4. In AI Submission Center choose the verified site and an existing XML sitemap, then click Submit sitemap to Bing.',
				'bing_help_without'  => 'FREE discovery files, LLMS, XML sitemaps and the separate IndexNow feature work without a Bing API key. Saving the key never triggers automatic submission.',
				'bing_help_security' => 'Never share the key: it grants access to sites verified in the Bing account. Submission is triggered only by the administrator. Do not expose the key in screenshots or logs.',
				'bing_help_limits'   => 'An HTTP success means the request was accepted, not that indexing is guaranteed. Do not submit test or noindex sites. Prefer IndexNow for notifying search engines about changed URLs.',
				// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
                'purpose_title' => 'What the plugin is for',
                'purpose' => 'The plugin prepares public website discovery files, LLMS, sitemaps and feeds. It includes AI Submission Center, IndexNow and basic AI crawler recognition.',
                'files_title' => 'Generated files',
                'discovery_consistency_title' => 'Canonical URLs and AI output scope',
                'discovery_consistency_intro' => 'AI Sitemaps and indexes always use the canonical address configured in WordPress. Request headers, proxies, HTTP/HTTPS detection or an alternate www host must not leak into persistent generated files.',
                'discovery_consistency_canonical' => 'If an older physical ai-sitemap.xml or ai-index.xml remains in the web root, the plugin safely refreshes it during generation so it cannot shadow the newer virtual output.',
                'discovery_consistency_taxonomy' => 'ai-categories.xml keeps its established filename for backward compatibility, but contains every non-empty public taxonomy: categories, tags, product taxonomies and public custom taxonomies.',
                'discovery_consistency_llms' => 'llms-full.txt is a readable selected overview. It states the configured limits and links to complete XML indexes; large sites do not place every URL or full article text into one TXT file.',
                'discovery_quality_title' => 'Language and quality of text AI outputs',
                'discovery_quality_intro' => 'Fixed headings and explanations in llms-full.txt follow the WordPress site locale. Individual item titles and content remain in their original language.',
                'discovery_quality_summary' => 'Summaries in ai-faq-feed.xml are shortened at a sentence or word boundary and end with an ellipsis when truncated. The generator no longer cuts the final word in half.',
                'discovery_quality_title_fallback' => 'An empty title uses a safe fallback: WordPress title, supported SEO title, readable slug, content lead or a localized untitled label. Unicode spaces including NBSP are normalised.',
                'features_title' => 'Main plugin features',
                'classic_title' => 'Classic XML Sitemap',
                'classic_intro' => 'The classic XML sitemap is a separately enabled module with three modes: automatic detection, use an existing sitemap, and safe custom generation.',
                'classic_modes' => 'Automatic mode reads Sitemap declarations from robots.txt and validates known Rank Math, Yoast, SEOPress, AIOSEO, WordPress, and generic /sitemap.xml URLs. An active SEO plugin alone is not sufficient: only a same-domain URL returning HTTP 200 with an XML sitemapindex or urlset root is accepted. The parser safely supports XML declarations, comments, and xml-stylesheet processing instructions with query parameters, and reports HTTP status, Content-Type, root, and parser for each candidate. Custom output uses /pirat-sitemap.xml.',
                'classic_scope' => 'The custom sitemap includes published pages, posts, products, public custom post types, and non-empty public taxonomies. Attachments, password-protected content, off-domain canonical URLs, and known noindex values are excluded.',
                'classic_limits' => 'Content is loaded in database batches and split by URL count and file size. Each part is limited to 50,000 URLs and a safe 45 MB; 5,000 URLs per part is recommended.',
                'classic_free' => 'The classic XML sitemap is a core plugin feature.',
                'note_title' => 'Note',
                'note' => 'Public outputs should match the website content. Recognition by the User-Agent header alone does not verify a crawler’s identity.',
                'clean_install' => 'The same installation ZIP can be used for a clean installation or a direct update. Runtime directories and initialization are prepared safely after activation.',
                'industry_help_title' => 'How the plugin identifies your website’s industry',
                'industry_help_scope' => 'This explanation is available in both FREE and PRO. It shows how the plugin estimates what a website does and why official industry lists matter. Advanced AI Visibility audits are available only in PRO; reading this Help in FREE does not enable them.',
                'industry_help_catalogs' => 'Each country publishes an official list of business activities. The plugin also uses rules and related words to understand what a website actually offers. The official list, the recognition rules and the resulting industry choice are different things.',
                'industry_help_counts' => 'The Czech CZ-NACE 2025 list contains 1,763 entries, including a more detailed Czech national level. Slovakia’s NACE Rev. 2.1 list contains 1,047 entries. The plugin also uses 938 shared meanings to compare related activities across languages. The counts differ because countries divide activities into different levels of detail.',
                'industry_help_detection' => 'The plugin looks at the main descriptions of products and services, related words and alternative names for the same activity. It also checks for wording that points to a different industry. One generic word alone is not enough to make a reliable choice.',
                'industry_help_regions' => 'The appropriate list depends on the language and country targeted by the public website: Czechia uses CZ-NACE 2025, Slovakia uses NACE Rev. 2.1, Germany uses WZ 2025 and the United States uses NAICS 2022. German does not always mean Germany, and English does not always mean the United States. Changing the WordPress administrator’s language changes only the interface. Changing the public site language alone does not turn on regional classification unless it has been explicitly enabled for that site.',
                'industry_help_mapping' => 'Similar or translated industry names do not necessarily have the same code in different countries. One activity may match several activities elsewhere, and sometimes no exact match exists. The plugin does not match European and US codes by similar wording alone.',
                'industry_help_fail_closed' => 'If the plugin cannot identify the right country, lacks reliable information or is unsure about an industry, it does not invent a classification code. It leaves the result undetermined or shows a suggestion that needs checking.',
                'industry_help_result' => 'A suggested industry is not the same as the industry the plugin actually uses. The baseline evaluation relies on established rules for 65 industry profiles. More specific classification from a national list can be used only on a website where it has been explicitly enabled, for the correct country and when it clearly agrees with the usual result. When there is doubt, the safe baseline result remains in use. Regional classification is not activated automatically and can be disabled at any time.',
                'industry_help_sources' => 'Official lists are published by the Czech Statistical Office (CZ-NACE), the Statistical Office of the Slovak Republic (Slovak NACE), Destatis (WZ) and the U.S. Census Bureau (NAICS). PRO uses previously verified versions of these lists so repeat checks are based on the same information.',
                'menu_workflow_title' => 'Recommended menu workflow',
                'menu_workflow_intro' => 'The menu is intentionally ordered so foundational inputs appear before audits that use them. You can open a later item, but without the earlier data its result may be more generic or incomplete.',
                'menu_workflow_step_1' => 'Dashboard – check plugin status and available modules.',
                'menu_workflow_step_2' => 'Website Settings – fill in the company or website name, description, email, phone, and address first. This is the first important context for later company and industry evaluation.',
                'menu_workflow_step_3' => 'PRO: Schema.org – when available in the menu, verify Organization or LocalBusiness identity, logo, address, and sameAs links before running audits.',
                'menu_workflow_step_4' => 'PRO: Category and Taxonomy Audit and GEO Audit – collect current structural and content evidence for the site.',
                'menu_workflow_step_5' => 'PRO: AI Visibility Audit – run it only after Website Settings, Schema.org verification, and a current GEO Audit; it can also use the category audit when available.',
                'menu_workflow_step_6' => 'PRO: Industry lists – see which national list applies to your website and which industry the plugin suggests or uses. Fill in your basic business and website details first.',
                'menu_workflow_step_7' => 'PRO: advanced GEO modules and Deep Website Data – use these for deeper analysis after the basic context and main audits are in place.',
                'menu_workflow_step_8' => 'AI Files, Sitemap and XML, crawlers, reports, and diagnostics – technical outputs can be used independently, but reports interpreting the company or industry are most useful after the earlier steps.',
                'audit_refresh_title' => 'Refresh GEO data before AI Visibility Audit',
                'audit_refresh_text' => 'After editing text, titles, services or products, or adding, removing or changing the publication status of a page or post, run a new GEO Audit in FULL mode first. AI Visibility Audit uses saved GEO Audit results and does not itself reload changed website content.',
                'audit_refresh_order' => 'Correct order: change website content → GEO Audit FULL → AI Visibility Audit.',
                'menu_workflow_warning' => 'Do not start out of curiosity with a later audit item such as AI Visibility or the Industry Catalog while Website Settings are still empty. The plugin remains safe, but without company context the result may be less precise or more generic.',
                'menu_workflow_free_note' => 'Some PRO menu rows are not active in FREE. The help is still shared so users understand how inputs, industry detection, AI Visibility, and regional classifications fit together.',
                'crawler_basic_title' => 'AI crawler access',
                'crawler_basic_intro' => 'Basic AI crawler recognition uses the User-Agent header and stores a local request history.',
                'crawler_basic_limits' => 'The User-Agent header can be imitated. Google-Extended and Applebot-Extended are robots.txt control tokens, not separate HTTP visitors.',
                'crawler_feature' => 'Basic AI crawler recognition and local history',
            ],
        ]);
    }

    public static function t(string $key): string
    {
        $all = self::translations();
        $lang = self::language();
        return $all[$lang][$key] ?? $all['en'][$key] ?? $key;
    }

    /**
     * @return array<mixed>
     */
    public static function generated_files(): array
    {
        return ['llms.txt','llms-full.txt','ai-sitemap.xml','ai-index.xml','ai-feed.json','ai-products.xml','ai-categories.xml','ai-pages.xml','ai-posts.xml','ai-faq.xml','ai-product-feed.xml','ai-faq-feed.xml','ai-knowledge-graph.json','ai-export-chatgpt.json','ai-export-claude.json','ai-export-perplexity.json'];
    }

    /**
     * @return array<mixed>
     */
    public static function features(): array
    {
        $items = [
            'cs' => ['LLMS a AI Sitemap výstupy', 'Základní rozpoznávání AI crawlerů a místní historie', 'AI Submission Center a IndexNow', 'Validace a dělení velkých sitemap'],
            'sk' => ['LLMS a AI Sitemap výstupy', 'Základné rozpoznávanie AI crawlerov a miestna história', 'AI Submission Center a IndexNow', 'Validácia a delenie veľkých sitemap'],
            'de' => ['LLMS- und AI-Sitemap-Ausgaben', 'Grundlegende AI-Crawler-Erkennung und lokaler Verlauf', 'AI Submission Center und IndexNow', 'Validierung und Aufteilung großer Sitemaps'],
            'en' => ['LLMS and AI Sitemap outputs', 'Basic AI crawler recognition and local history', 'AI Submission Center and IndexNow', 'Validation and splitting of large sitemaps'],
        ];
        return HelpProviderRegistry::features($items[self::language()] ?? $items['en']);
    }


    public static function renderIndustryClassificationHelp(): void
    {
        ?>
            <h2><?php echo esc_html(self::t('industry_help_title')); ?></h2>
            <p style="max-width:980px;"><?php echo esc_html(self::t('industry_help_scope')); ?></p>
            <ul style="max-width:980px;">
                <li><?php echo esc_html(self::t('industry_help_catalogs')); ?></li>
                <li><?php echo esc_html(self::t('industry_help_counts')); ?></li>
                <li><?php echo esc_html(self::t('industry_help_detection')); ?></li>
                <li><?php echo esc_html(self::t('industry_help_regions')); ?></li>
                <li><?php echo esc_html(self::t('industry_help_mapping')); ?></li>
                <li><?php echo esc_html(self::t('industry_help_fail_closed')); ?></li>
                <li><?php echo esc_html(self::t('industry_help_result')); ?></li>
                <li><?php echo esc_html(self::t('industry_help_sources')); ?></li>
            </ul>

            <h2><?php echo esc_html(self::t('menu_workflow_title')); ?></h2>
            <p style="max-width:980px;"><?php echo esc_html(self::t('menu_workflow_intro')); ?></p>
            <ol style="max-width:980px;">
                <li><?php echo esc_html(self::t('menu_workflow_step_1')); ?></li>
                <li><?php echo esc_html(self::t('menu_workflow_step_2')); ?></li>
                <li><?php echo esc_html(self::t('menu_workflow_step_3')); ?></li>
                <li><?php echo esc_html(self::t('menu_workflow_step_4')); ?></li>
                <li><?php echo esc_html(self::t('menu_workflow_step_5')); ?></li>
                <li><?php echo esc_html(self::t('menu_workflow_step_6')); ?></li>
                <li><?php echo esc_html(self::t('menu_workflow_step_7')); ?></li>
                <li><?php echo esc_html(self::t('menu_workflow_step_8')); ?></li>
            </ol>
            <div class="notice notice-info inline" style="max-width:980px;margin:14px 0;"><p><strong><?php echo esc_html(self::t('audit_refresh_title')); ?></strong></p>
                <p><?php echo esc_html(self::t('audit_refresh_text')); ?></p>
                <p><strong><?php echo esc_html(self::t('audit_refresh_order')); ?></strong></p>
            </div>
            <p style="max-width:980px;"><strong><?php echo esc_html(self::t('menu_workflow_warning')); ?></strong></p>
            <p class="description" style="max-width:980px;"><?php echo esc_html(self::t('menu_workflow_free_note')); ?></p>

        <?php
    }

    public static function renderCrawlerHelp(): void
    {
        ?>
            <h2><?php echo esc_html(self::t('crawler_basic_title')); ?></h2>
            <p style="max-width:980px;"><?php echo esc_html(self::t('crawler_basic_intro')); ?></p>
            <p style="max-width:980px;"><?php echo esc_html(self::t('crawler_basic_limits')); ?></p>

        <?php
    }

    public static function renderInstallHelp(): void
    {
        ?>
            <p style="max-width:980px;"><?php echo esc_html(self::t('clean_install')); ?></p>

        <?php
    }

    public static function renderEditionNotice(): void
    {
        if (HelpProviderRegistry::hasProviders()) {
            return;
        }
        ?>
        <div class="notice notice-info inline" style="max-width:980px;margin:14px 0 18px;"><p><strong><?php echo esc_html(HelpCatalog::text(self::language(), 'edition_notice')); ?></strong></p></div>
        <?php
    }

    public static function renderProOverview(): void
    {
        if (HelpProviderRegistry::hasProviders()) {
            return;
        }
        $language = self::language();
        $url = ProductLinks::pro();
        $purchaseUrl = ProductLinks::purchase();
        ?>
        <h2><?php echo esc_html(HelpCatalog::text($language, 'pro_overview_title')); ?></h2>
        <p style="max-width:980px;"><?php echo esc_html(HelpCatalog::text($language, 'pro_overview_intro')); ?></p>
        <div style="max-width:980px;">
            <?php foreach (HelpCatalog::proTopics($language) as $topic): ?>
                <div style="margin:14px 0 18px;padding:12px 14px;border-left:4px solid #646970;background:#fff;">
                    <h3 style="margin:0 0 6px;"><?php echo esc_html((string) $topic[0]); ?> <span style="display:inline-block;padding:1px 7px;border-radius:10px;background:#1d2327;color:#fff;font-size:11px;vertical-align:2px;"><?php echo esc_html(HelpCatalog::text($language, 'pro_badge')); ?></span></h3>
                    <p style="margin:0;"><?php echo esc_html((string) $topic[1]); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($url !== ''): ?>
            <p><a class="button button-secondary" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(HelpCatalog::text($language, 'want_pro')); ?></a></p>
        <?php endif; ?>
        <?php if ($purchaseUrl !== ''): ?>
            <p><a class="button button-primary" href="<?php echo esc_url($purchaseUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(HelpCatalog::text($language, 'buy_pro')); ?></a></p>
        <?php endif;
    }

    public static function renderEditionComparison(): void
    {
        if (HelpProviderRegistry::hasProviders()) {
            return;
        }
        $language = self::language();
        $url = ProductLinks::pro();
        $purchaseUrl = ProductLinks::purchase();
        ?>
        <h2><?php echo esc_html(HelpCatalog::text($language, 'comparison_title')); ?></h2>
        <p style="max-width:980px;"><?php echo esc_html(HelpCatalog::text($language, 'comparison_intro')); ?></p>
        <table class="widefat striped" style="max-width:980px;"><thead><tr>
            <th><?php echo esc_html(HelpCatalog::text($language, 'feature')); ?></th>
            <th style="width:110px;text-align:center;"><?php echo esc_html(HelpCatalog::text($language, 'free')); ?></th>
            <th style="width:110px;text-align:center;"><?php echo esc_html(HelpCatalog::text($language, 'pro')); ?></th>
        </tr></thead><tbody>
        <?php foreach (FeatureRegistry::all() as $id => $feature):
            $isFree = (($feature['tier'] ?? '') === FeatureRegistry::EDITION_FREE);
            $label = HelpCatalog::featureLabel($language, (string) $id, (string) ($feature['label'] ?? $id));
        ?>
            <tr><td><?php echo esc_html($label); ?></td>
                <td style="text-align:center;"><?php echo esc_html($isFree ? HelpCatalog::text($language, 'included') : HelpCatalog::text($language, 'not_included')); ?></td>
                <td style="text-align:center;"><?php echo esc_html(HelpCatalog::text($language, 'included')); ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php if ($url !== ''): ?>
            <p><a class="button button-secondary" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(HelpCatalog::text($language, 'want_pro')); ?></a></p>
        <?php endif; ?>
        <?php if ($purchaseUrl !== ''): ?>
            <p><a class="button button-primary" href="<?php echo esc_url($purchaseUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html(HelpCatalog::text($language, 'buy_pro')); ?></a></p>
        <?php endif;
    }

    public static function render(): void
    {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(self::t('title')); ?></h1>
            <p><em><?php echo esc_html(self::t('language_note')); ?></em></p>
            <?php self::renderEditionNotice(); ?>
            <table class="widefat striped" style="max-width:980px;"><tbody>
                <tr><th><?php echo esc_html(self::t('plugin_name')); ?></th><td>P-I-R-@-T™ Tools – AI Discovery Toolkit</td></tr>
                <tr><th><?php echo esc_html(self::t('subtitle')); ?></th><td><?php echo esc_html(self::t('subtitle_value')); ?></td></tr>
                <tr><th><?php echo esc_html(self::t('former_name')); ?></th><td><?php echo esc_html(self::t('former_name_value')); ?></td></tr>
                <tr><th><?php echo esc_html(self::t('author')); ?></th><td><?php echo esc_html(self::t('author_name')); ?></td></tr>
                <tr><th><?php echo esc_html(self::t('author_web')); ?></th><td><a href="https://www.reklamni-poradenstvi.cz/" target="_blank" rel="noopener noreferrer">https://www.reklamni-poradenstvi.cz/</a></td></tr>
                <?php foreach (HelpRuntimeMetadata::rows(self::language()) as $label => $value): ?>
                <tr><th><?php echo esc_html($label); ?></th><td><?php echo esc_html($value); ?></td></tr>
                <?php endforeach; ?>
            </tbody></table>

            <h2><?php echo esc_html(self::t('purpose_title')); ?></h2><p style="max-width:980px;"><?php echo esc_html(self::t('purpose')); ?></p>

            <h2><?php echo esc_html(OptimizationMethodology::t('section_title')); ?></h2>
            <p style="max-width:980px;"><?php echo esc_html(OptimizationMethodology::t('section_intro')); ?></p>
            <dl style="max-width:980px;">
                <?php foreach (OptimizationMethodology::definitions() as $definition): ?>
                    <dt style="margin-top:12px;"><strong><?php echo esc_html($definition['acronym'] . ' – ' . $definition['title']); ?></strong></dt>
                    <dd style="margin:4px 0 0 22px;"><?php echo esc_html($definition['description']); ?></dd>
                <?php endforeach; ?>
            </dl>
            <p style="max-width:980px;"><strong><?php echo esc_html(OptimizationMethodology::t('scope_statement')); ?></strong></p>
            <p class="description" style="max-width:980px;"><?php echo esc_html(OptimizationMethodology::t('external_note')); ?></p>

			<h2><?php echo esc_html( self::t( 'bing_help_title' ) ); ?></h2>
			<p><?php echo esc_html( self::t( 'bing_help_what' ) ); ?></p>
			<p><?php echo esc_html( self::t( 'bing_help_steps' ) ); ?></p>
			<p><?php echo esc_html( self::t( 'bing_help_without' ) ); ?></p>
			<p><?php echo esc_html( self::t( 'bing_help_security' ) ); ?></p>
			<p><?php echo esc_html( self::t( 'bing_help_limits' ) ); ?></p>
			<p><a href="https://learn.microsoft.com/en-us/bingwebmaster/getting-access" target="_blank" rel="noopener noreferrer"><?php echo esc_html( \AIST\Core\AdminLanguage::text( 'bing_get_key' ) ); ?></a></p>
            <?php self::renderIndustryClassificationHelp(); ?>

            <h2><?php echo esc_html(self::t('files_title')); ?></h2><ul style="columns:2;max-width:980px;"><?php foreach (self::generated_files() as $file): ?><li><code><?php echo esc_html($file); ?></code></li><?php endforeach; ?></ul>

            <h2><?php echo esc_html(self::t('discovery_consistency_title')); ?></h2>
            <p style="max-width:980px;"><?php echo esc_html(self::t('discovery_consistency_intro')); ?></p>
            <ul style="max-width:980px;">
                <li><?php echo esc_html(self::t('discovery_consistency_canonical')); ?></li>
                <li><?php echo esc_html(self::t('discovery_consistency_taxonomy')); ?></li>
                <li><?php echo esc_html(self::t('discovery_consistency_llms')); ?></li>
            </ul>
            <h2><?php echo esc_html(self::t('discovery_quality_title')); ?></h2>
            <p style="max-width:980px;"><?php echo esc_html(self::t('discovery_quality_intro')); ?></p>
            <ul style="max-width:980px;">
                <li><?php echo esc_html(self::t('discovery_quality_summary')); ?></li>
                <li><?php echo esc_html(self::t('discovery_quality_title_fallback')); ?></li>
            </ul>

            <h2><?php echo esc_html(self::t('features_title')); ?></h2><ul style="columns:2;max-width:980px;"><?php foreach (self::features() as $item): ?><li><?php echo esc_html($item); ?></li><?php endforeach; ?></ul>

<?php self::renderProOverview(); ?>

<?php HelpProviderRegistry::render('after_features', [self::class, 'renderCrawlerHelp']); ?>
            <h2><?php echo esc_html(self::t('classic_title')); ?></h2>
            <p style="max-width:980px;"><?php echo esc_html(self::t('classic_intro')); ?></p>
            <ul style="max-width:980px;">
                <li><?php echo esc_html(self::t('classic_modes')); ?></li>
                <li><?php echo esc_html(self::t('classic_scope')); ?></li>
                <li><?php echo esc_html(self::t('classic_limits')); ?></li>
                <li><?php echo esc_html(self::t('classic_free')); ?></li>
            </ul>

<?php HelpProviderRegistry::render('after_classic', [self::class, 'renderInstallHelp']); ?>
            <?php self::renderEditionComparison(); ?>

            <h2><?php echo esc_html(self::t('note_title')); ?></h2><p style="max-width:980px;"><?php echo esc_html(self::t('note')); ?></p>
        </div>
        <?php
    }
}

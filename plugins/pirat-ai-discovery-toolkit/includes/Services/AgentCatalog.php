<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central catalogue of monitored AI agents and user agents.
 *
 * The catalogue deliberately separates actual HTTP user agents from
 * robots.txt-only control tokens. Detection is local and based on the
 * User-Agent header; it does not claim IP-level identity verification.
 */
final class AgentCatalog
{
    public const CATALOG_VERSION = '2026-07-18';

    public const TYPE_AUTOMATIC = 'automatic_crawler';
    public const TYPE_AI_SEARCH = 'ai_search_crawler';
    public const TYPE_USER_FETCH = 'user_triggered_fetcher';
    public const TYPE_DATA = 'general_data_crawler';
    public const TYPE_PROBABLE = 'probable_agent';

    /**
     * @return array<mixed>
     */
    public static function definitions(): array
    {
        return [
            'OAI-SearchBot' => self::agent(
                ['OAI-SearchBot'], 'OpenAI', 'ChatGPT Search', self::TYPE_AI_SEARCH, 'official',
                'https://developers.openai.com/api/docs/bots',
                [
                    'cs' => 'Prochází veřejný web pro objevování, úryvky a citace ve vyhledávání ChatGPT.',
                    'sk' => 'Prechádza verejný web pre objavovanie, úryvky a citácie vo vyhľadávaní ChatGPT.',
                    'en' => 'Crawls the public web for discovery, snippets and citations in ChatGPT Search.',
                    'de' => 'Durchsucht das öffentliche Web für Auffindbarkeit, Auszüge und Quellen in der ChatGPT-Suche.',
                ]
            ),
            'ChatGPT-User' => self::agent(
                ['ChatGPT-User'], 'OpenAI', 'ChatGPT', self::TYPE_USER_FETCH, 'official',
                'https://platform.openai.com/docs/bots',
                [
                    'cs' => 'Načítá konkrétní stránku v souvislosti s požadavkem nebo akcí uživatele ChatGPT.',
                    'sk' => 'Načítava konkrétnu stránku v súvislosti s požiadavkou alebo akciou používateľa ChatGPT.',
                    'en' => 'Fetches a specific page in connection with a ChatGPT user request or action.',
                    'de' => 'Ruft eine bestimmte Seite im Zusammenhang mit einer ChatGPT-Nutzeranfrage oder -aktion ab.',
                ]
            ),
            'OAI-AdsBot' => self::agent(
                ['OAI-AdsBot'], 'OpenAI', 'ChatGPT Ads', self::TYPE_AUTOMATIC, 'official',
                'https://help.openai.com/en/articles/20001243-advertiser-guidance-for-allowing-openai-web-crawlers',
                [
                    'cs' => 'Kontroluje cílové stránky reklam v ChatGPT z hlediska dostupnosti, bezpečnosti a souladu s pravidly.',
                    'sk' => 'Kontroluje cieľové stránky reklám v ChatGPT z hľadiska dostupnosti, bezpečnosti a súladu s pravidlami.',
                    'en' => 'Checks ChatGPT ad landing pages for accessibility, safety and policy compliance.',
                    'de' => 'Prüft Zielseiten von ChatGPT-Anzeigen auf Erreichbarkeit, Sicherheit und Richtlinienkonformität.',
                ]
            ),
            'GPTBot' => self::agent(
                ['GPTBot'], 'OpenAI', 'OpenAI model development', self::TYPE_AUTOMATIC, 'official',
                'https://platform.openai.com/docs/bots',
                [
                    'cs' => 'Automatizovaný crawler OpenAI pro obsah, který může souviset s vývojem a zlepšováním modelů.',
                    'sk' => 'Automatizovaný crawler OpenAI pre obsah, ktorý môže súvisieť s vývojom a zlepšovaním modelov.',
                    'en' => 'OpenAI automated crawler for content that may support model development and improvement.',
                    'de' => 'Automatisierter OpenAI-Crawler für Inhalte, die der Modellentwicklung und -verbesserung dienen können.',
                ]
            ),
            'Claude-SearchBot' => self::agent(
                ['Claude-SearchBot'], 'Anthropic', 'Claude Search', self::TYPE_AI_SEARCH, 'official',
                'https://support.anthropic.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
                [
                    'cs' => 'Prochází web pro zlepšení relevance a přesnosti vyhledávacích odpovědí Claude.',
                    'sk' => 'Prechádza web na zlepšenie relevantnosti a presnosti vyhľadávacích odpovedí Claude.',
                    'en' => 'Crawls the web to improve the relevance and accuracy of Claude search responses.',
                    'de' => 'Durchsucht das Web, um Relevanz und Genauigkeit der Claude-Suchergebnisse zu verbessern.',
                ]
            ),
            'Claude-User' => self::agent(
                ['Claude-User'], 'Anthropic', 'Claude', self::TYPE_USER_FETCH, 'official',
                'https://support.anthropic.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
                [
                    'cs' => 'Načítá stránku na základě konkrétního požadavku uživatele služby Claude.',
                    'sk' => 'Načítava stránku na základe konkrétnej požiadavky používateľa služby Claude.',
                    'en' => 'Fetches a page in response to a specific Claude user request.',
                    'de' => 'Ruft eine Seite aufgrund einer konkreten Anfrage eines Claude-Nutzers ab.',
                ]
            ),
            'ClaudeBot' => self::agent(
                ['ClaudeBot', 'Claude-Web'], 'Anthropic', 'Claude model development', self::TYPE_AUTOMATIC, 'official',
                'https://support.anthropic.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
                [
                    'cs' => 'Crawler Anthropic pro získávání veřejného obsahu, který může přispět k vývoji modelů Claude.',
                    'sk' => 'Crawler Anthropic na získavanie verejného obsahu, ktorý môže prispieť k vývoju modelov Claude.',
                    'en' => 'Anthropic crawler for public content that may contribute to Claude model development.',
                    'de' => 'Anthropic-Crawler für öffentliche Inhalte, die zur Entwicklung der Claude-Modelle beitragen können.',
                ]
            ),
            'PerplexityBot' => self::agent(
                ['PerplexityBot'], 'Perplexity', 'Perplexity Search', self::TYPE_AI_SEARCH, 'official',
                'https://docs.perplexity.ai/docs/resources/perplexity-crawlers',
                [
                    'cs' => 'Indexuje veřejné stránky pro výsledky, odkazy a citace ve službě Perplexity.',
                    'sk' => 'Indexuje verejné stránky pre výsledky, odkazy a citácie v službe Perplexity.',
                    'en' => 'Indexes public pages for results, links and citations in Perplexity.',
                    'de' => 'Indexiert öffentliche Seiten für Ergebnisse, Links und Quellen in Perplexity.',
                ]
            ),
            'Perplexity-User' => self::agent(
                ['Perplexity-User'], 'Perplexity', 'Perplexity', self::TYPE_USER_FETCH, 'official',
                'https://docs.perplexity.ai/docs/resources/perplexity-crawlers',
                [
                    'cs' => 'Načítá konkrétní stránku při zpracování dotazu uživatele Perplexity.',
                    'sk' => 'Načítava konkrétnu stránku pri spracovaní otázky používateľa Perplexity.',
                    'en' => 'Fetches a specific page while processing a Perplexity user request.',
                    'de' => 'Ruft eine bestimmte Seite während der Bearbeitung einer Perplexity-Nutzeranfrage ab.',
                ]
            ),
            'Bingbot' => self::agent(
                ['bingbot'], 'Microsoft', 'Bing / Copilot', self::TYPE_AI_SEARCH, 'official',
                'https://www.bing.com/webmasters/help/which-crawlers-does-bing-use-8c184ec0',
                [
                    'cs' => 'Hlavní crawler indexu Bing, který podporuje také vyhledávání, grounding a citace v Copilotu.',
                    'sk' => 'Hlavný crawler indexu Bing, ktorý podporuje aj vyhľadávanie, grounding a citácie v Copilote.',
                    'en' => 'Main Bing index crawler, also supporting search, grounding and citations in Copilot.',
                    'de' => 'Hauptcrawler des Bing-Index, der auch Suche, Grounding und Quellen in Copilot unterstützt.',
                ]
            ),
            'MicrosoftPreview' => self::agent(
                ['MicrosoftPreview'], 'Microsoft', 'Microsoft products', self::TYPE_AUTOMATIC, 'official',
                'https://www.bing.com/webmasters/help/which-crawlers-does-bing-use-8c184ec0',
                [
                    'cs' => 'Vytváří náhledy webových stránek pro produkty společnosti Microsoft.',
                    'sk' => 'Vytvára náhľady webových stránok pre produkty spoločnosti Microsoft.',
                    'en' => 'Generates web page previews for Microsoft products.',
                    'de' => 'Erzeugt Webseitenvorschauen für Microsoft-Produkte.',
                ]
            ),
            'BingPreview' => self::agent(
                ['BingPreview'], 'Microsoft', 'Bing previews', self::TYPE_AUTOMATIC, 'official',
                'https://www.bing.com/webmasters/help/which-crawlers-does-bing-use-8c184ec0',
                [
                    'cs' => 'Vytváří snímky a náhledy stránek pro služby Bing.',
                    'sk' => 'Vytvára snímky a náhľady stránok pre služby Bing.',
                    'en' => 'Generates page snapshots and previews for Bing services.',
                    'de' => 'Erzeugt Seitenschnappschüsse und Vorschauen für Bing-Dienste.',
                ]
            ),
            'Amzn-SearchBot' => self::agent(
                ['Amzn-SearchBot'], 'Amazon', 'Amazon Search / Alexa', self::TYPE_AI_SEARCH, 'official',
                'https://developer.amazon.com/amazonbot',
                [
                    'cs' => 'Prochází web pro vyhledávací služby Amazonu, například odpovědi a vyhledávání související s Alexou.',
                    'sk' => 'Prechádza web pre vyhľadávacie služby Amazonu, napríklad odpovede a vyhľadávanie súvisiace s Alexou.',
                    'en' => 'Crawls the web for Amazon search experiences, including Alexa-related search and answers.',
                    'de' => 'Durchsucht das Web für Amazon-Sucherlebnisse, einschließlich Alexa-bezogener Suche und Antworten.',
                ]
            ),
            'Amzn-User' => self::agent(
                ['Amzn-User'], 'Amazon', 'Alexa and Amazon services', self::TYPE_USER_FETCH, 'official',
                'https://developer.amazon.com/amazonbot',
                [
                    'cs' => 'Načítá aktuální informace z webu při konkrétní akci nebo dotazu uživatele, například pro Alexu.',
                    'sk' => 'Načítava aktuálne informácie z webu pri konkrétnej akcii alebo otázke používateľa, napríklad pre Alexu.',
                    'en' => 'Fetches current web information for a specific user action or query, for example for Alexa.',
                    'de' => 'Ruft aktuelle Webinformationen für eine konkrete Nutzeraktion oder -anfrage ab, beispielsweise für Alexa.',
                ]
            ),
            'Amazonbot' => self::agent(
                ['Amazonbot'], 'Amazon', 'Amazon AI and services', self::TYPE_AUTOMATIC, 'official',
                'https://developer.amazon.com/amazonbot',
                [
                    'cs' => 'Crawler Amazonu pro zlepšování produktů a služeb; obsah může souviset také s trénováním AI modelů Amazonu.',
                    'sk' => 'Crawler Amazonu na zlepšovanie produktov a služieb; obsah môže súvisieť aj s trénovaním AI modelov Amazonu.',
                    'en' => 'Amazon crawler for improving products and services; content may also support Amazon AI model training.',
                    'de' => 'Amazon-Crawler zur Verbesserung von Produkten und Diensten; Inhalte können auch dem Training von Amazon-KI-Modellen dienen.',
                ]
            ),
            'Google-GeminiNotebook' => self::agent(
                ['Google-GeminiNotebook', 'Google-NotebookLM'], 'Google', 'Gemini Notebook', self::TYPE_USER_FETCH, 'official',
                'https://developers.google.com/crawling/docs/crawlers-fetchers/google-user-triggered-fetchers',
                [
                    'cs' => 'Načítá jednotlivé URL, které uživatelé Gemini Notebooku zadali jako zdroje. Starší název Google-NotebookLM je přechodně podporován.',
                    'sk' => 'Načítava jednotlivé URL, ktoré používatelia Gemini Notebooku zadali ako zdroje. Starší názov Google-NotebookLM je prechodne podporovaný.',
                    'en' => 'Fetches individual URLs supplied by Gemini Notebook users as sources. The former Google-NotebookLM name is supported during the transition.',
                    'de' => 'Ruft einzelne URLs ab, die Nutzer von Gemini Notebook als Quellen angegeben haben. Der frühere Name Google-NotebookLM wird während der Übergangszeit unterstützt.',
                ]
            ),
            'Google-Agent' => self::agent(
                ['Google-Agent'], 'Google', 'Google-hosted agents', self::TYPE_USER_FETCH, 'official',
                'https://developers.google.com/crawling/docs/crawlers-fetchers/google-user-triggered-fetchers',
                [
                    'cs' => 'Používají jej agenti běžící v infrastruktuře Googlu k navigaci a akcím vyvolaným uživatelem.',
                    'sk' => 'Používajú ho agenti bežiaci v infraštruktúre Googlu na navigáciu a akcie vyvolané používateľom.',
                    'en' => 'Used by agents hosted on Google infrastructure to navigate the web and perform user-requested actions.',
                    'de' => 'Wird von Agenten auf Google-Infrastruktur genutzt, um im Web zu navigieren und nutzerangeforderte Aktionen auszuführen.',
                ]
            ),
            'Google-CloudVertexBot' => self::agent(
                ['Google-CloudVertexBot'], 'Google', 'Vertex AI Agents', self::TYPE_USER_FETCH, 'official',
                'https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers',
                [
                    'cs' => 'Provádí načtení vyžádaná vlastníky webů při vytváření agentů ve Vertex AI.',
                    'sk' => 'Vykonáva načítania vyžiadané vlastníkmi webov pri vytváraní agentov vo Vertex AI.',
                    'en' => 'Performs crawls requested by site owners while building Vertex AI Agents.',
                    'de' => 'Führt Abrufe aus, die Websitebetreiber beim Erstellen von Vertex AI Agents anfordern.',
                ]
            ),
            'GoogleOther-Image' => self::agent(
                ['GoogleOther-Image'], 'Google', 'Google public image fetching', self::TYPE_DATA, 'official',
                'https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers',
                [
                    'cs' => 'Obecný crawler Googlu optimalizovaný pro veřejně dostupné obrazové URL.',
                    'sk' => 'Všeobecný crawler Googlu optimalizovaný pre verejne dostupné obrazové URL.',
                    'en' => 'General Google crawler optimized for publicly accessible image URLs.',
                    'de' => 'Allgemeiner Google-Crawler, optimiert für öffentlich erreichbare Bild-URLs.',
                ]
            ),
            'GoogleOther-Video' => self::agent(
                ['GoogleOther-Video'], 'Google', 'Google public video fetching', self::TYPE_DATA, 'official',
                'https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers',
                [
                    'cs' => 'Obecný crawler Googlu optimalizovaný pro veřejně dostupné video URL.',
                    'sk' => 'Všeobecný crawler Googlu optimalizovaný pre verejne dostupné video URL.',
                    'en' => 'General Google crawler optimized for publicly accessible video URLs.',
                    'de' => 'Allgemeiner Google-Crawler, optimiert für öffentlich erreichbare Video-URLs.',
                ]
            ),
            'GoogleOther' => self::agent(
                ['GoogleOther'], 'Google', 'Google product teams', self::TYPE_DATA, 'official',
                'https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers',
                [
                    'cs' => 'Obecný crawler používaný různými týmy Googlu pro veřejný obsah a jednorázový výzkum či vývoj.',
                    'sk' => 'Všeobecný crawler používaný rôznymi tímami Googlu pre verejný obsah a jednorazový výskum či vývoj.',
                    'en' => 'General crawler used by various Google product teams for public content and one-off research or development.',
                    'de' => 'Allgemeiner Crawler verschiedener Google-Produktteams für öffentliche Inhalte sowie einmalige Forschung oder Entwicklung.',
                ]
            ),
            'Applebot' => self::agent(
                ['Applebot'], 'Apple', 'Siri / Spotlight / Safari / Apple Intelligence', self::TYPE_AI_SEARCH, 'official',
                'https://support.apple.com/en-us/119829',
                [
                    'cs' => 'Podporuje vyhledávání v Siri, Spotlightu a Safari a může poskytovat aktuální webový kontext funkcím Apple Intelligence.',
                    'sk' => 'Podporuje vyhľadávanie v Siri, Spotlighte a Safari a môže poskytovať aktuálny webový kontext funkciám Apple Intelligence.',
                    'en' => 'Supports search in Siri, Spotlight and Safari and may provide current web context to Apple Intelligence features.',
                    'de' => 'Unterstützt die Suche in Siri, Spotlight und Safari und kann Apple-Intelligence-Funktionen aktuellen Webkontext liefern.',
                ]
            ),
            'Meta External Agent' => self::agent(
                ['meta-externalagent', 'FacebookBot'], 'Meta Platforms', 'Meta AI', self::TYPE_PROBABLE, 'probable',
                'https://www.meta.com/',
                [
                    'cs' => 'Veřejně známý user-agent spojovaný s automatizovaným získáváním veřejného obsahu pro služby Meta AI; účel a identitu nelze z hlavičky samotné plně ověřit.',
                    'sk' => 'Verejne známy user-agent spájaný s automatizovaným získavaním verejného obsahu pre služby Meta AI; účel a identitu nemožno zo samotnej hlavičky úplne overiť.',
                    'en' => 'Publicly known user agent associated with automated public-content access for Meta AI services; purpose and identity cannot be fully verified from the header alone.',
                    'de' => 'Öffentlich bekannter User-Agent, der mit automatisiertem Zugriff auf öffentliche Inhalte für Meta-AI-Dienste verbunden wird; Zweck und Identität lassen sich allein aus dem Header nicht vollständig verifizieren.',
                ]
            ),
            'Meta External Fetcher' => self::agent(
                ['meta-externalfetcher'], 'Meta Platforms', 'Meta AI user fetch', self::TYPE_PROBABLE, 'probable',
                'https://www.meta.com/',
                [
                    'cs' => 'Veřejně známý fetcher spojovaný s načtením obsahu pro služby Meta; podrobné přiřazení není v monitoru externě ověřováno.',
                    'sk' => 'Verejne známy fetcher spájaný s načítaním obsahu pre služby Meta; podrobné priradenie sa v monitore externe neoveruje.',
                    'en' => 'Publicly known fetcher associated with content retrieval for Meta services; detailed attribution is not externally verified by the monitor.',
                    'de' => 'Öffentlich bekannter Fetcher für Inhaltsabrufe durch Meta-Dienste; die genaue Zuordnung wird vom Monitor nicht extern verifiziert.',
                ]
            ),
            'CCBot' => self::agent(
                ['CCBot'], 'Common Crawl', 'Common Crawl public dataset', self::TYPE_DATA, 'official',
                'https://commoncrawl.org/ccbot',
                [
                    'cs' => 'Crawler projektu Common Crawl, který vytváří rozsáhlý veřejný archiv webových dat používaný také ve výzkumu a AI.',
                    'sk' => 'Crawler projektu Common Crawl, ktorý vytvára rozsiahly verejný archív webových dát používaný aj vo výskume a AI.',
                    'en' => 'Common Crawl crawler building a large public web dataset also used in research and AI.',
                    'de' => 'Crawler des Common-Crawl-Projekts, der einen großen öffentlichen Webdatensatz für Forschung und KI erstellt.',
                ]
            ),
            'Bytespider' => self::agent(
                ['Bytespider'], 'ByteDance / TikTok', 'Public web crawling', self::TYPE_PROBABLE, 'probable',
                'https://www.bytedance.com/',
                [
                    'cs' => 'User-agent běžně připisovaný společnosti ByteDance. Aktuální účel a pravost konkrétní návštěvy nejsou z hlavičky plně ověřitelné.',
                    'sk' => 'User-agent bežne pripisovaný spoločnosti ByteDance. Aktuálny účel a pravosť konkrétnej návštevy nemožno z hlavičky úplne overiť.',
                    'en' => 'User agent commonly attributed to ByteDance. The current purpose and authenticity of a specific visit cannot be fully verified from the header.',
                    'de' => 'User-Agent, der üblicherweise ByteDance zugeschrieben wird. Zweck und Echtheit eines konkreten Besuchs lassen sich aus dem Header nicht vollständig prüfen.',
                ]
            ),
            'YouBot' => self::agent(
                ['YouBot'], 'You.com', 'You.com search and AI', self::TYPE_PROBABLE, 'probable',
                'https://you.com/',
                [
                    'cs' => 'User-agent spojovaný s vyhledávacími a AI službami You.com; monitor ověřuje pouze text hlavičky.',
                    'sk' => 'User-agent spájaný s vyhľadávacími a AI službami You.com; monitor overuje iba text hlavičky.',
                    'en' => 'User agent associated with You.com search and AI services; the monitor verifies only the header text.',
                    'de' => 'User-Agent im Zusammenhang mit Such- und KI-Diensten von You.com; der Monitor prüft nur den Headertext.',
                ]
            ),
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function knownBots(): array
    {
        $result = [];
        foreach (self::definitions() as $label => $definition) {
            $result[$label] = (array) ($definition['patterns'] ?? []);
        }
        return $result;
    }

    /**
     * @return array<mixed>|null
     */
    public static function detect(string $userAgent): ?array
    {
        // Product-control tokens belong in robots.txt and are not standalone
        // HTTP visitors. Ignore spoofed or synthetic headers containing them.
        foreach (['Google-Extended', 'Applebot-Extended'] as $controlToken) {
            if (stripos($userAgent, $controlToken) !== false) {
                return null;
            }
        }

        foreach (self::definitions() as $label => $definition) {
            foreach ((array) ($definition['patterns'] ?? []) as $pattern) {
                if ($pattern !== '' && stripos($userAgent, (string) $pattern) !== false) {
                    return array_merge($definition, [
                        'label' => $label,
                        'matched_pattern' => (string) $pattern,
                        'identification_basis' => 'user_agent_only',
                    ]);
                }
            }
        }
        return null;
    }

    /**
     * @return array<mixed>
     */
    public static function metadata(string $label): array
    {
        $definitions = self::definitions();
        if (isset($definitions[$label])) {
            return array_merge($definitions[$label], ['label' => $label, 'legacy' => false]);
        }
        $legacy = self::legacyDefinitions();
        if (isset($legacy[$label])) {
            return array_merge($legacy[$label], ['label' => $label, 'legacy' => true]);
        }
        return [
            'label' => $label,
            'patterns' => [],
            'owner' => '',
            'service' => '',
            'type' => self::TYPE_PROBABLE,
            'assignment' => 'unknown',
            'docs_url' => '',
            'description' => self::localized([
                'cs' => 'Historický nebo neznámý záznam bez aktuálního zařazení v katalogu.',
                'sk' => 'Historický alebo neznámy záznam bez aktuálneho zaradenia v katalógu.',
                'en' => 'Historical or unknown record without a current catalogue classification.',
                'de' => 'Historischer oder unbekannter Eintrag ohne aktuelle Katalogzuordnung.',
            ]),
            'legacy' => true,
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function information(): array
    {
        $rows = [];
        foreach (self::definitions() as $label => $definition) {
            $rows[] = array_merge($definition, [
                'label' => $label,
                'description' => self::localized((array) ($definition['description_i18n'] ?? [])),
            ]);
        }
        return $rows;
    }

    /**
     * @return array<mixed>
     */
    public static function typeKeys(): array
    {
        return [self::TYPE_AUTOMATIC, self::TYPE_AI_SEARCH, self::TYPE_USER_FETCH, self::TYPE_DATA, self::TYPE_PROBABLE];
    }

    /**
     * @return array<mixed>
     */
    public static function robotsControlTokens(): array
    {
        return [
            [
                'label' => 'Google-Extended',
                'owner' => 'Google',
                'service' => 'Gemini / Vertex AI',
                'docs_url' => 'https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers',
                'description' => self::localized([
                    'cs' => 'Řídicí token pro robots.txt. Nemá vlastní HTTP user-agent a v návštěvním logu se proto nemá očekávat jako samostatný crawler.',
                    'sk' => 'Riadiaci token pre robots.txt. Nemá vlastný HTTP user-agent a v návštevnom logu sa preto nemá očakávať ako samostatný crawler.',
                    'en' => 'A robots.txt control token. It has no separate HTTP user agent and should not be expected as an individual visitor in logs.',
                    'de' => 'Ein robots.txt-Steuerungstoken. Es besitzt keinen eigenen HTTP-User-Agent und ist daher nicht als eigener Besucher im Log zu erwarten.',
                ]),
            ],
            [
                'label' => 'Applebot-Extended',
                'owner' => 'Apple',
                'service' => 'Apple foundation-model data control',
                'docs_url' => 'https://support.apple.com/en-us/119829',
                'description' => self::localized([
                    'cs' => 'Řídicí token pro robots.txt. Sám web neprochází; určuje, jak Apple smí využívat data získaná Applebotem pro trénování základních modelů.',
                    'sk' => 'Riadiaci token pre robots.txt. Sám web neprechádza; určuje, ako Apple smie využívať dáta získané Applebotom na trénovanie základných modelov.',
                    'en' => 'A robots.txt control token. It does not crawl pages itself; it controls how Apple may use Applebot-crawled data for foundation-model training.',
                    'de' => 'Ein robots.txt-Steuerungstoken. Er crawlt Seiten nicht selbst, sondern steuert die Nutzung von Applebot-Daten für das Training von Basismodellen.',
                ]),
            ],
        ];
    }

    public static function labelFromSlug(string $slug): string
    {
        foreach (array_keys(self::definitions()) as $label) {
            if (function_exists('sanitize_title') && sanitize_title($label) === $slug) return $label;
        }
        foreach (array_keys(self::legacyDefinitions()) as $label) {
            if (function_exists('sanitize_title') && sanitize_title($label) === $slug) return $label;
        }
        return ucwords(str_replace('-', ' ', $slug));
    }

    /**
     * @param array<mixed> $patterns
     * @param array<mixed> $description
     * @return array<mixed>
     */
    private static function agent(array $patterns, string $owner, string $service, string $type, string $assignment, string $docsUrl, array $description): array
    {
        return [
            'patterns' => $patterns,
            'owner' => $owner,
            'service' => $service,
            'type' => $type,
            'assignment' => $assignment,
            'docs_url' => $docsUrl,
            'description_i18n' => $description,
        ];
    }

    /**
     * @return array<mixed>
     */
    private static function legacyDefinitions(): array
    {
        $legacy = static function (string $owner, string $service): array {
            return [
                'patterns' => [], 'owner' => $owner, 'service' => $service,
                'type' => self::TYPE_PROBABLE, 'assignment' => 'legacy', 'docs_url' => '',
                'description' => self::localized([
                    'cs' => 'Historický skupinový záznam vytvořený starší verzí monitoru; nové návštěvy se již ukládají pod konkrétním user-agentem.',
                    'sk' => 'Historický skupinový záznam vytvorený staršou verziou monitora; nové návštevy sa už ukladajú pod konkrétnym user-agentom.',
                    'en' => 'Historical grouped record created by an older monitor version; new visits are stored under the specific user agent.',
                    'de' => 'Historischer Gruppeneintrag einer älteren Monitorversion; neue Besuche werden unter dem konkreten User-Agent gespeichert.',
                ]),
            ];
        };
        return [
            'Bing AI / Copilot' => $legacy('Microsoft', 'Bing / Copilot'),
            'Meta AI' => $legacy('Meta Platforms', 'Meta AI'),
            'Gemini' => $legacy('Google', 'Gemini'),
            'Google-Extended' => $legacy('Google', 'Gemini control token'),
        ];
    }

    /**
     * @param array<mixed> $values
     */
    private static function localized(array $values): string
    {
        $locale = function_exists('determine_locale') ? (string) determine_locale() : 'en_US';
        $lang = str_starts_with($locale, 'cs') ? 'cs' : (str_starts_with($locale, 'sk') ? 'sk' : (str_starts_with($locale, 'de') ? 'de' : 'en'));
        $localized = $values[$lang] ?? $values['en'] ?? reset($values);
        return (string) ($localized ? $localized : '');
    }
}

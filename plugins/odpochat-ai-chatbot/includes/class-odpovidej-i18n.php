<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Brand + language split: a Czech WordPress site gets the Odpovidej.cz
 * brand and Czech copy end to end (UI, emails sent by the backend);
 * anything else gets the Odpochat.com brand and English copy. One plugin
 * codebase, runtime-detected from the WordPress site's own language -
 * mirrors how the backend itself already serves both brands off a single
 * app via Lang/locale.*.neon (app.odpovidej.cz vs app.odpochat.com).
 *
 * Text lookup is by the original Czech string (not abstract keys) - call
 * sites keep the Czech literal as the source of truth, wrapped in t();
 * on the 'cs' brand it's returned unchanged (zero risk of regressing
 * existing behaviour), on 'en' it's looked up in the dictionary below
 * with the Czech text itself as a safe fallback if a string hasn't been
 * added to the dictionary yet.
 */
class Odpovidej_I18n
{
    private static ?string $brand = null;

    public static function brand(): string
    {
        if (self::$brand === null) {
            self::$brand = (substr(get_locale(), 0, 2) === 'cs') ? 'cs' : 'en';
        }

        return self::$brand;
    }

    public static function is_cs(): bool
    {
        return self::brand() === 'cs';
    }

    public static function app_name(): string
    {
        return self::is_cs() ? 'Odpovidej.cz' : 'Odpochat.com';
    }

    public static function app_domain(): string
    {
        return self::is_cs() ? 'https://app.odpovidej.cz' : 'https://app.odpochat.com';
    }

    public static function web_domain(): string
    {
        return self::is_cs() ? 'https://odpovidej.cz' : 'https://odpochat.com';
    }

    public static function api_base_url(): string
    {
        return self::app_domain() . '/api/plugin';
    }

    /**
     * Lang entity code the backend should file a new account under
     * (see PluginPresenter::actionRegister) - not used for existing
     * accounts logging in, those keep whatever language they already have.
     */
    public static function lang_code(): string
    {
        return self::brand();
    }

    public static function t(string $czech_text, array $vars = []): string
    {
        if (self::is_cs()) {
            $text = $czech_text;
        } else {
            $dictionary = self::dictionary();
            $text = $dictionary[$czech_text] ?? $czech_text;
        }

        if ($vars === []) {
            return $text;
        }

        return strtr($text, $vars);
    }

    /**
     * Czech → English. Deliberately not exhaustive on day one - anything
     * missing here just falls back to rendering the Czech source string,
     * so a gap here is a visible copy bug to fix, never a blank/broken UI.
     *
     * @return array<string, string>
     */
    private static function dictionary(): array
    {
        return [
            // Brand names / generic
            'Odpovidej.cz' => 'Odpochat.com',
            'Odpovidej.cz Chatbot' => 'Odpochat.com Chatbot',
            'Odpovidej.cz chatbot' => 'Odpochat.com chatbot',
            'AI chatbot (Odpovidej.cz)' => 'AI chatbot (Odpochat.com)',
            'Otevřít Odpovidej.cz' => 'Open Odpochat.com',
            'Kompletní nastavení na Odpovidej.cz' => 'Full settings on Odpochat.com',
            'aplikaci Odpovidej.cz' => 'the Odpochat.com app',
            'v aplikaci Odpovidej.cz' => 'in the Odpochat.com app',
            'účtu Odpovidej.cz' => 'Odpochat.com account',
            'k účtu Odpovidej.cz' => 'to an Odpochat.com account',

            // Top-level menu
            'Report' => 'Report',
            'Inbox' => 'Inbox',
            'Nastavení' => 'Settings',
            'Tarif' => 'Plan',
            'Fakturace' => 'Billing',

            // Connection / auth screen
            'Přihlásit se' => 'Log in',
            'Zaregistrovat se' => 'Sign up',
            'E-mail' => 'Email',
            'Heslo' => 'Password',
            'Potvrzení hesla' => 'Confirm password',
            'Zobrazit' => 'Show',
            'Skrýt' => 'Hide',
            'Registrovat' => 'Register',
            'Souhlasím se' => 'I agree to the',
            'zpracováním osobních údajů' => 'processing of personal data',
            'Obnovení hesla k účtu' => 'Reset your account password',
            'Co chatbot umí' => 'What the chatbot can do',
            'AI natrénovaná na obsahu vašeho webu' => 'AI trained on your website content',
            'stačí zadat pár stránek nebo textů a chatbot z nich sám čerpá odpovědi.' => 'just add a few pages or texts and the chatbot draws its answers from them.',
            'Vlastní vzhled a chování' => 'Custom look and behavior',
            'jméno, barvy, uvítací zprávu a způsob komunikace si snadno nastavíte.' => 'easily set the name, colors, welcome message and tone of voice.',
            'Funguje na jakémkoliv webu' => 'Works on any website',
            'můžete ho používat na veřejné části webu i jako nápovědu pro správce stránek, prostě jakkoliv potřebujete.' => 'use it on the public part of your site, as an admin helper, or however you need.',
            'Nastavení za pár minut' => 'Set up in minutes',
            'zaregistrujte se, přidejte pár podkladových stránek a chatbot je na webu aktivní.' => 'sign up, add a few source pages, and the chatbot is live on your site.',
            'Hesla se neshodují.' => 'Passwords do not match.',

            // Onboarding
            '1. Vzhled' => '1. Appearance',
            '2. Chování chatbota' => '2. Chatbot behavior',
            '3. Podkladové zdroje' => '3. Source content',
            'Účet je připojený. Projděte si tři krátké kroky - vpravo dole rovnou uvidíte, jak chatbot na webu vypadá.' => 'Account connected. Walk through three quick steps - you\'ll see how the chatbot looks on your site in the bottom-right preview as you go.',
            'Název firmy (projektu)' => 'Company (project) name',
            'Předvyplněno podle názvu webu, klidně upravte.' => 'Pre-filled from your site name, feel free to edit.',
            'Pokračovat' => 'Continue',
            'Popis osobnosti chatbota a způsobu, jak má odpovídat.' => 'Describe the chatbot\'s personality and how it should respond.',
            'Spustit průvodce' => 'Start the wizard',
            'Upravit prompt (pokročilé)' => 'Edit prompt (advanced)',
            'Přeskočit prozatím, chování doladím později →' => 'Skip for now, I\'ll fine-tune this later →',
            'Zaškrtnutím vyberte, ze kterých stránek webu má AI chatbot čerpat informace.' => 'Check the boxes to choose which pages the AI chatbot should learn from.',
            'Dokončit nastavení' => 'Finish setup',
            'Na webu se zatím nepodařilo najít žádné publikované stránky ani příspěvky. Přidejte na web nějaký obsah a vraťte se sem.' => 'No published pages or posts were found on your site yet. Add some content and come back here.',

            // Report page
            'Kolik lidí si s chatbotem povídá a kolik ještě máte prostoru ve svém tarifu.' => 'How many people are chatting with the bot, and how much room you have left in your plan.',
            'Zprávy' => 'Messages',
            'Konverzace' => 'Conversations',
            'Celkový počet zpráv' => 'Total messages',
            'Celkový počet konverzací' => 'Total conversations',
            'Nejnovější konverzace' => 'Latest conversations',
            'Zatím žádné konverzace.' => 'No conversations yet.',
            'Zobrazit všechny konverzace' => 'View all conversations',
            'Podkladové zdroje' => 'Source content',
            'Vyřešeno' => 'Resolved',
            'Otevřené' => 'Open',
            'Zprávy za poslední měsíc' => 'Messages over the last month',
            'Za poslední měsíc' => 'Last month',
            'Za poslední 3 měsíce' => 'Last 3 months',
            'Za poslední rok' => 'Last year',
            'Od začátku' => 'Since the beginning',

            // Inbox
            'Konverzace návštěvníků s chatbotem na vašem webu.' => 'Visitor conversations with the chatbot on your site.',
            'Zatím žádné konverzace. Jakmile s vámi někdo napíše přes chatbota, objeví se tady.' => 'No conversations yet. As soon as someone messages you through the chatbot, it\'ll show up here.',
            'Datum' => 'Date',
            'Kontakt' => 'Contact',
            'Náhled zprávy' => 'Message preview',
            'Zpráv' => 'Messages',
            'Otevřít' => 'Open',

            // Nastavení section titles
            'Základy' => 'Basics',
            'Vzhled' => 'Appearance',
            'Chování chatbota' => 'Chatbot behavior',
            'Zdrojové informace' => 'Source content',
            'Integrace' => 'Integrations',
            'Zobrazení widgetu' => 'Widget display',
            'Správa napojení' => 'Connection management',
            'Stejná nastavení jako v sekci Nastavení v aplikaci Odpovidej.cz.' => 'The same settings as the Settings section in the Odpochat.com app.',
            'Firma nebo jméno' => 'Company or name',
            'Doména' => 'Domain',
            'Uložit údaje' => 'Save',
            'Název chatbota' => 'Chatbot name',
            'Uvítací text' => 'Welcome message',
            'Text bubliny' => 'Bubble text',
            'Zobrazit bublinu' => 'Show bubble',
            'Zobrazovat uvítací bublinu u widgetu' => 'Show the welcome bubble on the widget',
            'Barva' => 'Color',
            'Ikonka' => 'Icon',
            'Uložit vzhled' => 'Save appearance',
            'Uložit chování' => 'Save behavior',
            'Instrukce pro chatbota' => 'Instructions for the chatbot',
            'Analyzovat obsah webu' => 'Analyze site content',
            'Vložit vlastní text' => 'Add custom text',
            'Pro informace, které na webu nejsou, ale chcete, aby z nich chatbot čerpal v odpovědích (např. neveřejný ceník, interní pokyny, speciální nabídky apod.).' => 'For information that isn\'t on your site but you want the chatbot to use in answers (e.g. a private price list, internal guidelines, special offers).',
            'Text' => 'Text',
            'Název' => 'Name',
            'Přidat text' => 'Add text',
            'Otevřít nastavení integrací' => 'Open integration settings',
            'Napojení na Google Analytics a Raynet CRM se nastavuje přímo v aplikaci Odpovidej.cz (vyžaduje zadání API klíčů).' => 'Google Analytics and Raynet CRM connections are set up directly in the Odpochat.com app (requires API keys).',
            'Na celém webu mimo administrace (výchozí volba)' => 'Sitewide, outside admin (default)',
            'Na celém webu včetně administrace' => 'Sitewide, including admin',
            'Jen v administraci' => 'Admin only',
            'Na vybraných stránkách' => 'Selected pages only',
            'Uložit pravidla zobrazení' => 'Save display rules',
            'Detailní úpravy promptu a vzhledu zůstávají v aplikaci Odpovidej.cz.' => 'Detailed prompt and appearance editing stays in the Odpochat.com app.',
            'Odpojit plugin' => 'Disconnect plugin',

            // Common buttons/labels used across several pages
            'Smazat' => 'Delete',
            'Uložit' => 'Save',
            'Ano' => 'Yes',
            'Ne' => 'No',

            // Resource limit banners (onboarding + Nastavení + billing notices)
            'Aktuální tarif podporuje maximálně :limit: zdrojů - stránky navíc jsou v seznamu označené a nebudou použité. Odeberte je, nebo' => 'Your current plan supports up to :limit: sources - extra pages are flagged in the list and won\'t be used. Remove them, or',
            'aktivujte placený tarif' => 'activate a paid plan',
            'Aktivovat placený tarif' => 'Activate paid plan',
            'Vlastní ikona je dostupná od tarifu Standard.' => 'Custom icons are available from the Standard plan.',
            'Dosáhli jste limitu tarifu' => 'You\'ve reached your plan\'s limit',
            'pro víc prostoru.' => 'for more room.',

            // Misc / errors
            'Nemáte oprávnění pro přístup na tuto stránku.' => 'You do not have permission to access this page.',
            'Odpovidej.cz Chatbot' => 'Odpochat.com Chatbot',
            'Plugin zatím není připojený k účtu Odpovidej.cz.' => 'The plugin isn\'t connected to an Odpochat.com account yet.',
            'Konverzace návštěvníků s chatbotem na vašem webu.' => 'Visitor conversations with the chatbot on your site.',
            'dnes' => 'today',
            'Konverzace' => 'Conversation',
            'Zatím žádné konverzace.' => 'No conversations yet.',
            'Zatím žádné konverzace. Jakmile s vámi někdo napíše přes chatbota, objeví se tady.' => 'No conversations yet. As soon as someone messages you through the chatbot, it\'ll show up here.',
            'k přečtení v Inboxu.' => 'to read in the Inbox.',
            'zpráv celkem' => 'messages total',
            'konverzací celkem' => 'conversations total',
            'konverzací tento měsíc' => 'conversations this month',
            'Zobrazit report' => 'View report',
            'Otevřít Inbox' => 'Open Inbox',
            'Vlastní ikona je dostupná od tarifu Standard' => 'Custom icons are available from the Standard plan',
            'Zprávy za poslední 3 měsíce' => 'Messages over the last 3 months',
            'Zprávy za poslední rok' => 'Messages over the last year',
            'Zprávy od začátku' => 'Messages since the beginning',
            'AI chatbot (:brand:)' => 'AI chatbot (:brand:)',
            '(bez limitu)' => '(no limit)',
            'Vzhled se nepodařilo uložit.' => 'Failed to save appearance.',
            'celkem' => 'total',
            'kontakt' => 'contact',
            'z' => 'of',
            'použito' => 'used',
            'webových stránek' => 'web pages',
            'textových podkladů' => 'text sources',
            'pro víc prostoru.' => 'for more room.',

            'Nastavení se nepodařilo načíst.' => 'Failed to load settings.',
            'Ještě jste neprošli všechna nastavení:' => 'You haven\'t been through all the settings yet:',
            'Nedokončené sekce jsou označené níže.' => 'Unfinished sections are marked below.',
            'Nedokončeno' => 'Unfinished',
            'Zobrazit na' => 'Show on',
            'Nechte prázdné, pokud má být vidět všude (kromě toho, co uvedete níže).' => 'Leave empty to show everywhere (except what you list below).',
            'Skrýt na' => 'Hide on',
            'Obě pole jde kombinovat - třeba zobrazit v celém blogu, ale skrýt na jedné konkrétní stránce. Jedno pravidlo na řádek, hvězdička funguje jako wildcard.' => 'Both fields can be combined - e.g. show across the whole blog but hide on one specific page. One rule per line, an asterisk works as a wildcard.',
            'Poslední průchod sitemapou:' => 'Last sitemap crawl:',
            'Opravdu chcete plugin odpojit?' => 'Are you sure you want to disconnect the plugin?',
            'Maximálně 100 znaků.' => 'Max 100 characters.',
            'Maximálně 30 znaků.' => 'Max 30 characters.',
            'Nahrát vlastní ikonu' => 'Upload a custom icon',
            'Vlastní ikona' => 'Custom icon',
            'Popis osobnosti chatbota a způsobu, jak má odpovídat.' => 'Describe the chatbot\'s personality and how it should respond.',
            'Zavřít' => 'Close',
            'Průvodce nastavením chování' => 'Behavior setup wizard',
            'Načítání…' => 'Loading…',
            'podkladů použito.' => 'sources used.',
            'Typ' => 'Type',
            'Zdroj' => 'Source',
            'Aktualizace' => 'Updated',
            'Webová stránka' => 'Webpage',
            'Zatím žádné podkladové zdroje.' => 'No source content yet.',
            'Textový podklad' => 'Text source',
            'Vložte text, ceník, časté dotazy…' => 'Enter text, a price list, FAQs…',
            'Platba proběhla, tarif byl aktivován.' => 'Payment complete, your plan has been activated.',
            'Platbu se nepodařilo dokončit.' => 'The payment could not be completed.',
            'Tarify se nepodařilo načíst.' => 'Failed to load plans.',
            'Aktivní' => 'Active',
            'Budete přesměrováni na zabezpečenou platební bránu. Poskytovatelem služby je Apps24 s.r.o.' => 'You will be redirected to a secure payment gateway. The service is provided by Apps24 s.r.o.',
            'V aktuálním období: :used: / :limit: konverzací' => 'Current period: :used: / :limit: conversations',
            'Spravovat předplatné' => 'Manage subscription',
            'Správu předplatného se nepodařilo otevřít.' => 'Failed to open subscription management.',
            'Změna tarifu' => 'Change plan',
            'Potvrdit změnu tarifu' => 'Confirm plan change',
            'Tarif byl změněn.' => 'Your plan has been changed.',
            'Tarif se nepodařilo změnit.' => 'Failed to change the plan.',
            'Pokračovat k platbě' => 'Continue to payment',
            'Platbu se nepodařilo zahájit, zkuste to prosím znovu.' => 'Failed to start the payment, please try again.',
            'Platba nebyla dokončena. Můžete to kdykoliv zkusit znovu.' => 'The payment was not completed. You can try again at any time.',
            'Platba se zpracovává, tarif se aktivuje během chvíle. Obnovte prosím stránku.' => 'The payment is being processed, your plan will be activated in a moment. Please refresh the page.',
            'Zahrnuto v ostatních' => 'Included in others',
            'Vybrat plán' => 'Choose plan',
            'Zpět na přehled tarifů' => 'Back to plan overview',

            'Napojení na Odpovidej.cz selhalo.' => 'Connecting to Odpochat.com failed.',
            'Základní nastavení se nepodařilo uložit.' => 'Failed to save the basic settings.',
            'Podkladové zdroje se nepodařilo uložit.' => 'Failed to save the source content.',
            'Základní údaje se nepodařilo uložit.' => 'Failed to save the basic details.',
            'Chování chatbota se nepodařilo uložit.' => 'Failed to save the chatbot behavior.',
            'Zadejte prosím hodnotu podkladu.' => 'Please enter the source content value.',
            'Podklad se nepodařilo přidat.' => 'Failed to add the source.',
            'Nebyla vybrána žádná stránka.' => 'No page was selected.',
            'Nemáte už žádné volné místo pro další podklady - aktivujte placený tarif pro víc prostoru.' => 'You have no room left for more sources - activate a paid plan for more room.',
            'Stránky se nepodařilo přidat.' => 'Failed to add the pages.',
            'Nepodařilo se synchronizovat stav pluginu.' => 'Failed to sync the plugin\'s state.',

            'Přihlášení proběhlo úspěšně.' => 'Login successful.',
            'Pravidla zobrazení byla uložena.' => 'Display rules saved.',
            '(:urls: webových stránek + :texts: textových podkladů)' => '(:urls: webpages + :texts: text sources)',
            'neomezeně' => 'unlimited',
            'Analytika' => 'Analytics',
            'Pomozte nám vylepšovat plugin nahráváním anonymních relací z jeho vlastních stránek ve vašem adminu. Nic se nesbírá, dokud to zde nezapnete.' => 'Help us improve the plugin by recording anonymous sessions from its own pages in your admin. Nothing is collected unless you turn this on here.',
            'Povolit anonymní nahrávání relací' => 'Allow anonymous session recording',
            'Nastavení analytiky bylo uloženo.' => 'Analytics setting saved.',
            'Plugin byl odpojen.' => 'The plugin has been disconnected.',
            'Základní údaje byly uloženy.' => 'Basic details saved.',
            'Vzhled byl uložen.' => 'Appearance saved.',
            'Chování chatbota bylo uloženo.' => 'Chatbot behavior saved.',
            'Podklad byl přidán.' => 'Source added.',
            'Vzhled uložen. Teď nastavte, jak má chatbot komunikovat.' => 'Appearance saved. Now set up how the chatbot should communicate.',
            'Hotovo, chatbot je aktivní! Použito bylo prvních :limit: zdrojů, zbytek přesahuje limit aktuálního tarifu - aktivujte placený tarif, chcete-li použít i ostatní.' => 'Done, the chatbot is live! The first :limit: sources were used, the rest exceeds your current plan\'s limit - activate a paid plan to use the others too.',
            'Hotovo, chatbot je aktivní na vašem webu!' => 'Done, the chatbot is live on your site!',
            'Přidáno bylo prvních :count: stránek, zbytek přesahuje volné místo ve vašem tarifu - aktivujte placený tarif, chcete-li přidat i ostatní.' => 'The first :count: pages were added, the rest exceeds your plan\'s remaining room - activate a paid plan to add the others too.',
            'Vybrané stránky byly přidány jako podklady.' => 'The selected pages have been added as sources.',

            'Nemáte oprávnění.' => 'You don\'t have permission.',
            'Plugin není připojen.' => 'The plugin isn\'t connected.',
            'Podklad se nepodařilo smazat.' => 'Failed to delete the source.',
            'Data průvodce se nepodařilo načíst.' => 'Failed to load the wizard data.',
            'Chybí obrázek.' => 'Missing image.',
            'Neplatný formát obrázku.' => 'Invalid image format.',
            'Ikonu se nepodařilo nahrát.' => 'Failed to upload the icon.',
            'Report se nepodařilo načíst.' => 'Failed to load the report.',

            'Konverzace se nepodařilo načíst.' => 'Failed to load conversations.',
            'Zpět na seznam konverzací' => 'Back to conversation list',
            'Konverzaci se nepodařilo načíst.' => 'Failed to load the conversation.',
            'Chatbot' => 'Chatbot',
            'Návštěvník' => 'Visitor',
            'Přehled se nepodařilo načíst.' => 'Failed to load the overview.',
            'Registrace byla dokončena.' => 'Registration complete.',
            'AI chatbot pro váš web na pár kliknutí – odpovídá zákazníkům 24/7, učí se z obsahu vašich stránek a pomáhá zvyšovat konverze. Instalace bez psaní kódu, správa přímo ve WordPressu.' => 'An AI chatbot for your website in a few clicks – answers customers 24/7, learns from your site\'s content, and helps boost conversions. No-code setup, managed right inside WordPress.',

            // JS-side strings (see render_admin_inline_assets's 'strings' config)
            'Heslo je v pořádku.' => 'The password is fine.',
            'Příliš slabé heslo.' => 'Password too weak.',
            'Heslo musí mít alespoň 8 znaků.' => 'The password must be at least 8 characters.',
            'Heslo musí obsahovat velké písmeno.' => 'The password must contain an uppercase letter.',
            'Heslo musí obsahovat malé písmeno.' => 'The password must contain a lowercase letter.',
            'Heslo musí obsahovat číslici.' => 'The password must contain a digit.',
            'Hesla se shodují.' => 'The passwords match.',
            'nebude použito' => 'won\'t be used',
            'Odebrat' => 'Remove',
            'Načítání stránek webu…' => 'Loading site pages…',
            'Stránky se nepodařilo načíst.' => 'Failed to load pages.',
            'Nenašli jsme žádné nové stránky - buď je web prázdný, nebo už máte všechny nalezené stránky přidané.' => 'We didn\'t find any new pages - either the site is empty, or you\'ve already added all the pages we found.',
            'Tyto stránky jsou na vašem webu a chatbot z nich zatím nečerpá:' => 'These pages are on your site and the chatbot isn\'t drawing from them yet:',
            'Přidat vybrané stránky' => 'Add selected pages',
            'Mažu…' => 'Deleting…',
            'Nahrávání…' => 'Uploading…',
            'Ukládání…' => 'Saving…',
            'Data se nepodařilo načíst.' => 'Failed to load the data.',
            'Zatím žádná data k zobrazení.' => 'No data to show yet.',
            'Opravdu smazat tento podklad?' => 'Really delete this source?',
            'V současné době využíváte tarif :plan:.<br />Využito chatů :usage:' => 'You are currently on the :plan: plan.<br />Chats used: :usage:',
            'Chci lepší tarif' => 'I want a better plan',
        ];
    }
}

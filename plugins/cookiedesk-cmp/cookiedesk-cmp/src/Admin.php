<?php

declare(strict_types=1);

namespace CookieDesk\WordPress;

use InvalidArgumentException;

final class Admin
{
    public const GROUP = 'cookiedesk_cmp_settings';

    private ?string $pageHook = null;

    public function register(): void
    {
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_menu', [$this, 'registerPage']);
        add_action('admin_enqueue_scripts', [$this, 'prepareSettingsNavigation'], PHP_INT_MAX);
    }

    public function registerSettings(): void
    {
        register_setting(self::GROUP, Configuration::OPTION_NAME, [
            'type' => 'object', 'show_in_rest' => false,
            'sanitize_callback' => [$this, 'sanitize'], 'default' => Settings::defaults(),
        ]);
    }

    public function registerPage(): void
    {
        $hook = add_options_page('CookieDesk CMP', 'CookieDesk CMP', 'manage_options', 'cookiedesk-cmp', [$this, 'render']);
        $this->pageHook = is_string($hook) ? $hook : null;
    }

    /**
     * Use ordinary settings-form navigation to avoid Chromium admin transition failures during saves and tab switches.
     */
    public function prepareSettingsNavigation(string $hook): void
    {
        if ($hook !== $this->pageHook) {
            return;
        }

        wp_dequeue_style('wp-view-transitions-admin');
    }

    public function sanitize(mixed $input): mixed
    {
        $previous = get_option(Configuration::OPTION_NAME, Settings::defaults());
        if (! current_user_can('manage_options')) {
            add_settings_error(Configuration::OPTION_NAME, 'permission', 'Only a site administrator may change CookieDesk settings.');

            return $previous;
        }
        try {
            /** WordPress may sanitize the normalized value again while adding an option. */
            $settings = is_array($input) && ($input['schema_version'] ?? null) === Settings::SCHEMA_VERSION
                ? Settings::fromStorage($input) : Settings::fromForm($input);
        } catch (InvalidArgumentException $exception) {
            add_settings_error(Configuration::OPTION_NAME, 'invalid', $exception->getMessage().' Previous settings were retained.');

            return $previous;
        }

        return $settings->toArray();
    }

    /**
     * Texts in the administrator's WordPress language: Armenian, Russian or English.
     *
     * @return array<string, string>
     */
    private function copy(): array
    {
        return [
            'ru' => ['oneClickTitle' => 'Подключите сайт к CookieDesk', 'oneClickText' => 'Нажмите кнопку, войдите в CookieDesk и выберите этот сайт — плагин подключится сам. Пароль WordPress не передаётся.', 'oneClickButton' => 'Подключить к CookieDesk', 'orCode' => 'Или вставьте одноразовый код из CookieDesk', 'title' => 'Подключить CookieDesk за 2 шага', 'step1' => '1. Откройте свой сайт в CookieDesk → Установка → WordPress и получите одноразовый код.', 'step2' => '2. Вставьте его ниже. Код действует 10 минут и привязан к подтверждённому HTTPS-домену.', 'code' => 'Одноразовый код', 'button' => 'Подключить сайт', 'connected' => 'CookieDesk подключён. Проверьте установку в панели CookieDesk.', 'disconnected' => 'Отключено. Необязательные правила больше не активны.', 'disconnect' => 'Отключить CookieDesk', 'manual' => 'Дополнительные настройки / восстановление существующей установки', 'health' => 'Проверка установки', 'review' => 'Требуется реальная проверка сайта; отсутствие ошибок в админке не подтверждает блокировку.', 'noSecrets' => 'Пароль WordPress и секретный API-ключ не нужны.', 'status' => 'Результат подключения', 'apiMissing' => 'WP Consent API — отдельный плагин. Установите его на тестовом сайте и проверьте совместимость; сам по себе он не показывает баннер и не блокирует cookies.', 'apiConflict' => 'Обнаружен другой режим согласия: проверьте, нет ли второго CMP, и не меняйте его настройки автоматически.', 'wooReview' => 'WooCommerce: проверьте корзину, оплату и Order Attribution без маркетингового согласия и после него.', 'cacheReview' => 'Проверьте исключения для раннего CookieDesk bootstrap и WP Consent API в оптимизаторе. Очистите кэш и повторите проверку.', 'bannerTitle' => 'Где настраивать баннер', 'bannerText' => 'Вид, тексты, языки и категории баннера настраиваются в CookieDesk. После «Опубликовать» сайт покажет новый баннер при следующем открытии страницы — в WordPress ничего менять не нужно.', 'bannerLink' => 'Открыть CookieDesk', 'checkOk' => 'Готово', 'checkTodo' => 'Нужно сделать', 'hConnected' => 'Сайт подключён к CookieDesk.', 'hNotConnected' => 'Сайт ещё не подключён: нажмите «Подключить к CookieDesk».', 'hHttps' => 'Сайт открывается по HTTPS.', 'hNoHttps' => 'Нужен HTTPS: подключение работает только с адресом https://.', 'hSingle' => 'Код CookieDesk на странице один — его ставит плагин.', 'hDuplicate' => 'В теме или другом плагине уже вставлен код CookieDesk. Уберите его: плагин ставит баннер сам.', 'hLive' => 'Чтобы убедиться, что аналитика и реклама ждут согласия, откройте сайт в CookieDesk и нажмите «Проверить».', 'hCache' => 'Найдены плагины кэша или оптимизации: %s.', 'scope' => 'Настройки действуют только для этого сайта, в том числе в сети сайтов. Новые сайты сети начинают выключенными.', 'enable' => 'Включить управление скриптами', 'enableHint' => 'Необязательные скрипты ждут согласия посетителя в своей категории. Неизвестные скрипты нужно разобрать в CookieDesk.', 'keyLabel' => 'Публичный ключ сайта', 'keyHint' => 'Публичный ключ сайта из CookieDesk. Пароли и секретные ключи сюда не вводятся.', 'originLabel' => 'Адрес CookieDesk', 'originHint' => 'HTTPS-адрес, с которого загружается баннер CookieDesk, без пути.', 'envLabel' => 'Среда', 'scriptLabel' => 'Категории скриптов (handle)', 'styleLabel' => 'Категории стилей (handle)', 'overridesHint' => 'JSON, например {"custom-tracker":"analytics"}. До 50 handle; категории: necessary, preferences, analytics, marketing. Ядро, оформление заказа и защита всегда necessary.', 'save' => 'Сохранить настройки CookieDesk', 'invalidStored' => 'Сохранённые настройки повреждены. Известные необязательные скрипты остаются заблокированными; проверьте и сохраните настройки.', 'cacheTitle' => 'Кэш и проверка установки', 'cacheText' => 'Исключите скрипты CookieDesk из отложенной загрузки, async/defer и объединения файлов. После подключения, обновления или удаления плагина очистите кэш страниц и CDN — CookieDesk сам чужой кэш не очищает.', 'cacheCheck' => 'Затем откройте сайт в CookieDesk и нажмите «Проверить»: только проверка показывает, что скрипты действительно ждут согласия.', 'openSite' => 'Открыть сайт', 'removalTitle' => 'Отключение и удаление', 'removalText' => 'При отключении плагин перестаёт управлять скриптами. При удалении публичные настройки сохраняются для повторной установки; плагин не хранит согласий, паролей и секретных ключей.'],
            'hy' => ['oneClickTitle' => 'Միացրեք կայքը CookieDesk-ին', 'oneClickText' => 'Սեղմեք կոճակը, մուտք գործեք CookieDesk և ընտրեք այս կայքը՝ plugin-ը կմիանա ինքը։ WordPress-ի գաղտնաբառը չի փոխանցվում։', 'oneClickButton' => 'Միացնել CookieDesk-ին', 'orCode' => 'Կամ մուտքագրեք CookieDesk-ի մեկանգամյա կոդը', 'title' => 'Միացնել CookieDesk-ը 2 քայլով', 'step1' => '1. CookieDesk-ում բացեք կայքը → Տեղադրում → WordPress և ստացեք մեկանգամյա կոդ։', 'step2' => '2. Մուտքագրեք կոդը։ Այն ուժի մեջ է 10 րոպե և կապված է ստուգված HTTPS կայքին։', 'code' => 'Մեկանգամյա կոդ', 'button' => 'Միացնել կայքը', 'connected' => 'CookieDesk-ը միացված է։ Ստուգեք տեղադրումը CookieDesk-ում։', 'disconnected' => 'Անջատված է։', 'disconnect' => 'Անջատել CookieDesk-ը', 'manual' => 'Լրացուցիչ կարգավորումներ / վերականգնում', 'health' => 'Տեղադրման ստուգում', 'review' => 'Պետք է ստուգել իրական կայքը։', 'noSecrets' => 'WordPress գաղտնաբառ կամ API գաղտնի բանալի պետք չէ։', 'status' => 'Միացման արդյունք', 'apiMissing' => 'WP Consent API-ն առանձին plugin է. տեղադրեք այն թեստային կայքում։ Այն ինքնուրույն banner կամ արգելափակում չունի։', 'apiConflict' => 'Հայտնաբերվել է այլ համաձայնության ռեժիմ. ստուգեք երկրորդ CMP-ը։', 'wooReview' => 'WooCommerce-ում ստուգեք զամբյուղը, վճարումը և Order Attribution-ը համաձայնությունից առաջ և հետո։', 'cacheReview' => 'Բացառեք CookieDesk-ը script delay-ից, մաքրեք cache-ը և կրկին ստուգեք։', 'bannerTitle' => 'Որտեղ կարգավորել բանները', 'bannerText' => 'Բանների տեսքը, տեքստերը, լեզուները և կատեգորիաները կարգավորվում են CookieDesk-ում։ «Հրապարակել»-ից հետո կայքը նոր բանները ցույց կտա էջի հաջորդ բացման ժամանակ՝ WordPress-ում ոչինչ փոխել պետք չէ։', 'bannerLink' => 'Բացել CookieDesk-ը', 'checkOk' => 'Պատրաստ է', 'checkTodo' => 'Պետք է անել', 'hConnected' => 'Կայքը միացված է CookieDesk-ին։', 'hNotConnected' => 'Կայքը դեռ միացված չէ. սեղմեք «Միացնել CookieDesk-ին»։', 'hHttps' => 'Կայքը բացվում է HTTPS-ով։', 'hNoHttps' => 'Պետք է HTTPS. միացումն աշխատում է միայն https:// հասցեով։', 'hSingle' => 'Էջում CookieDesk-ի կոդը մեկն է՝ այն տեղադրում է պլագինը։', 'hDuplicate' => 'Թեմայում կամ այլ պլագինում արդեն կա CookieDesk-ի կոդ։ Հեռացրեք այն. պլագինն ինքն է տեղադրում բանները։', 'hLive' => 'Համոզվելու համար, որ վերլուծությունն ու գովազդը սպասում են համաձայնությանը, բացեք կայքը CookieDesk-ում և սեղմեք «Ստուգել»։', 'hCache' => 'Գտնվել են քեշի կամ օպտիմալացման պլագիններ՝ %s։', 'scope' => 'Կարգավորումները գործում են միայն այս կայքի համար, այդ թվում կայքերի ցանցում։ Ցանցի նոր կայքերը սկսում են անջատված։', 'enable' => 'Միացնել սկրիպտների կառավարումը', 'enableHint' => 'Ոչ պարտադիր սկրիպտները սպասում են այցելուի համաձայնությանն իրենց կատեգորիայում։ Անհայտ սկրիպտները պետք է դասակարգել CookieDesk-ում։', 'keyLabel' => 'Կայքի հրապարակային բանալի', 'keyHint' => 'Կայքի հրապարակային բանալին CookieDesk-ից։ Գաղտնաբառեր և գաղտնի բանալիներ այստեղ չեն մուտքագրվում։', 'originLabel' => 'CookieDesk-ի հասցե', 'originHint' => 'HTTPS հասցե, որից բեռնվում է CookieDesk-ի բանները, առանց ճանապարհի։', 'envLabel' => 'Միջավայր', 'scriptLabel' => 'Սկրիպտների կատեգորիաներ (handle)', 'styleLabel' => 'Ոճերի կատեգորիաներ (handle)', 'overridesHint' => 'JSON, օրինակ {"custom-tracker":"analytics"}։ Մինչև 50 handle. կատեգորիաներ՝ necessary, preferences, analytics, marketing։ Միջուկը, պատվերի ձևակերպումը և անվտանգությունը միշտ necessary են։', 'save' => 'Պահպանել CookieDesk-ի կարգավորումները', 'invalidStored' => 'Պահպանված կարգավորումները վնասված են։ Հայտնի ոչ պարտադիր սկրիպտները մնում են արգելափակված. ստուգեք և պահպանեք կարգավորումները։', 'cacheTitle' => 'Քեշ և տեղադրման ստուգում', 'cacheText' => 'Բացառեք CookieDesk-ի սկրիպտները հետաձգված բեռնումից, async/defer-ից և ֆայլերի միավորումից։ Պլագինը միացնելուց, թարմացնելուց կամ հեռացնելուց հետո մաքրեք էջերի և CDN-ի քեշը. CookieDesk-ը ուրիշի քեշը չի մաքրում։', 'cacheCheck' => 'Այնուհետև բացեք կայքը CookieDesk-ում և սեղմեք «Ստուգել». միայն ստուգումն է ցույց տալիս, որ սկրիպտները իսկապես սպասում են համաձայնությանը։', 'openSite' => 'Բացել կայքը', 'removalTitle' => 'Անջատում և հեռացում', 'removalText' => 'Անջատելիս պլագինը դադարում է կառավարել սկրիպտները։ Հեռացնելիս հրապարակային կարգավորումները պահպանվում են կրկին տեղադրման համար. պլագինը չի պահում համաձայնություններ, գաղտնաբառեր կամ գաղտնի բանալիներ։'],
            'en' => ['oneClickTitle' => 'Connect this site to CookieDesk', 'oneClickText' => 'Press the button, sign in to CookieDesk and pick this site — the plugin connects itself. No WordPress password is shared.', 'oneClickButton' => 'Connect to CookieDesk', 'orCode' => 'Or paste a one-time code from CookieDesk', 'title' => 'Connect CookieDesk in 2 steps', 'step1' => '1. In CookieDesk open the site → Installation → WordPress and generate a one-time code.', 'step2' => '2. Paste it below. The code expires after 10 minutes and is bound to the verified HTTPS site.', 'code' => 'One-time pairing code', 'button' => 'Connect website', 'connected' => 'CookieDesk connected. Verify the live site in CookieDesk.', 'disconnected' => 'Disconnected. Optional rules are no longer active.', 'disconnect' => 'Disconnect CookieDesk', 'manual' => 'Advanced settings / restore existing configuration', 'health' => 'Installation health', 'review' => 'A live scanner check is still required; admin status does not prove optional blocking.', 'noSecrets' => 'No WordPress password or secret API key is needed.', 'status' => 'Connection status', 'apiMissing' => 'WP Consent API is a separate companion plugin. Install and verify on staging; it is not a banner or automatic cookie blocker.', 'apiConflict' => 'A different consent mode was detected. Review another CMP rather than overriding it.', 'wooReview' => 'Verify WooCommerce cart, checkout and attribution both without and after marketing consent.', 'cacheReview' => 'Exclude early CookieDesk and WP Consent API scripts from delay/combine, purge caches and recheck.', 'bannerTitle' => 'Where the banner is set up', 'bannerText' => 'The banner look, texts, languages and categories are set up in CookieDesk. After «Publish» the site shows the new banner on the next page load; nothing changes in WordPress.', 'bannerLink' => 'Open CookieDesk', 'checkOk' => 'Done', 'checkTodo' => 'To do', 'hConnected' => 'The site is connected to CookieDesk.', 'hNotConnected' => 'The site is not connected yet: press «Connect to CookieDesk».', 'hHttps' => 'The site opens over HTTPS.', 'hNoHttps' => 'HTTPS is needed: connecting works only with an https:// address.', 'hSingle' => 'The page has one CookieDesk code, added by the plugin.', 'hDuplicate' => 'The theme or another plugin already adds CookieDesk code. Remove it: the plugin adds the banner itself.', 'hLive' => 'To make sure analytics and ads wait for consent, open the site in CookieDesk and press «Check».', 'hCache' => 'Cache or optimization plugins found: %s.', 'scope' => 'Settings apply to this site only, including in a multisite network. New network sites start disabled.', 'enable' => 'Enable script control', 'enableHint' => 'Optional scripts wait for the visitor’s consent in their category. Unknown scripts need a review in CookieDesk.', 'keyLabel' => 'Site public key', 'keyHint' => 'The site’s public key from CookieDesk. Passwords and secret keys are never entered here.', 'originLabel' => 'CookieDesk address', 'originHint' => 'The HTTPS address the CookieDesk banner loads from, without a path.', 'envLabel' => 'Environment', 'scriptLabel' => 'Script handle categories', 'styleLabel' => 'Style handle categories', 'overridesHint' => 'JSON, for example {"custom-tracker":"analytics"}. Up to 50 handles; categories: necessary, preferences, analytics, marketing. Core, checkout and security stay necessary.', 'save' => 'Save CookieDesk settings', 'invalidStored' => 'Stored settings are damaged. Known optional scripts stay blocked; review and save the settings.', 'cacheTitle' => 'Cache and installation check', 'cacheText' => 'Exclude the CookieDesk scripts from delayed loading, async/defer and file combining. Purge page and CDN caches after connecting, updating or removing the plugin; CookieDesk does not purge other caches.', 'cacheCheck' => 'Then open the site in CookieDesk and press «Check»: only the check shows that scripts really wait for consent.', 'openSite' => 'Open the site', 'removalTitle' => 'Deactivation and removal', 'removalText' => 'Deactivating stops script control. Removing keeps the public settings for a reinstall; the plugin stores no consents, passwords or secret keys.'],
        ][$this->language()];
    }

    /** The administrator's WordPress language when CookieDesk speaks it, otherwise English. */
    private function language(): string
    {
        $locale = function_exists('get_user_locale') ? (string) get_user_locale() : 'en_US';

        return str_starts_with($locale, 'hy') ? 'hy' : (str_starts_with($locale, 'ru') ? 'ru' : 'en');
    }

    /** Owner-friendly, native WP admin pairing with safe post actions and no API key entry. */
    private function renderPairing(array $configuration, mixed $stored, mixed $legacyRules): void
    {
        $copy = $this->copy();
        $lang = $this->language();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only status hint after our own redirect; it never changes data.
        $status = isset($_GET['cd_connect']) && is_string($_GET['cd_connect']) ? sanitize_key(wp_unslash($_GET['cd_connect'])) : '';
        try {
            $connected = Settings::fromStorage($stored, $legacyRules)->configuration->enabled;
        } catch (InvalidArgumentException) {
            $connected = false;
        }
        // Redirect query parameters are hints, never evidence of a saved binding.
        if ($status === 'connected' && ! $connected) {
            $status = 'invalid_settings';
        }
        $known = ['connected', 'disconnected', 'state_mismatch', 'invalid_code', 'https_required', 'verification_failed', 'invalid_response', 'invalid_settings', 'network_failed', 'update_required', 'code_or_site_changed', 'rate_limited'];
        $errors = [
            'en' => [
                'state_mismatch' => 'The connection took too long or was started elsewhere. Press «Connect to CookieDesk» again.',
                'invalid_code' => 'Paste a complete new code from CookieDesk Installation.',
                'https_required' => 'Enable HTTPS for this exact WordPress home URL, verify it in CookieDesk and try again.',
                'verification_failed' => 'Connection was refused. Verify the site and publish CMP, then generate a new code.',
                'invalid_response' => 'The reply did not match this site. Existing settings were retained; contact support.',
                'invalid_settings' => 'Existing settings are invalid. Review advanced settings before reconnecting.',
                'network_failed' => 'CookieDesk could not be reached. Check outbound HTTPS and retry with a new code.',
                'update_required' => 'Install the current CookieDesk ZIP from Installation, then generate a new code.',
                'code_or_site_changed' => 'Code expired, was used, or the site/publication changed. Check the exact site URL and generate a new code.',
                'rate_limited' => 'Too many attempts. Wait one minute and generate a new code.',
            ],
            'ru' => [
                'state_mismatch' => 'Подключение заняло слишком много времени или начато в другом окне. Нажмите «Подключить к CookieDesk» ещё раз.',
                'invalid_code' => 'Вставьте полный новый код из раздела Установка CookieDesk.',
                'https_required' => 'Включите HTTPS для точного адреса сайта и подтвердите его в CookieDesk.',
                'verification_failed' => 'Подключение отклонено. Подтвердите сайт, опубликуйте CMP и создайте новый код.',
                'invalid_response' => 'Ответ не соответствует сайту. Старые настройки сохранены; обратитесь в поддержку.',
                'invalid_settings' => 'Проверьте дополнительные настройки перед повторным подключением.',
                'network_failed' => 'CookieDesk недоступен. Проверьте исходящий HTTPS и повторите с новым кодом.',
                'update_required' => 'Установите текущий ZIP из раздела Установка и создайте новый код.',
                'code_or_site_changed' => 'Код истёк, использован или сайт/публикация изменились. Проверьте адрес сайта и создайте новый код.',
                'rate_limited' => 'Слишком много попыток. Подождите минуту и создайте новый код.',
            ],
            'hy' => [
                'state_mismatch' => 'Միացումը շատ երկար տևեց կամ սկսվել է այլ պատուհանում։ Կրկին սեղմեք «Միացնել CookieDesk-ին»։',
                'invalid_code' => 'Մուտքագրեք CookieDesk-ի Տեղադրում բաժնի ամբողջական նոր կոդը։',
                'https_required' => 'Միացրեք HTTPS-ը կայքի ճշգրիտ հասցեի համար և հաստատեք այն CookieDesk-ում։',
                'verification_failed' => 'Հաստատեք կայքը, հրապարակեք CMP-ը և ստեղծեք նոր կոդ։',
                'invalid_response' => 'Պատասխանը չի համապատասխանում կայքին։ Նախկին կարգավորումները պահպանվել են. դիմեք աջակցությանը։',
                'invalid_settings' => 'Ստուգեք լրացուցիչ կարգավորումները և կրկին միացրեք։',
                'network_failed' => 'CookieDesk-ը հասանելի չէ։ Ստուգեք ելքային HTTPS-ը և փորձեք նոր կոդով։',
                'update_required' => 'Տեղադրեք ընթացիկ ZIP-ը Տեղադրում բաժնից և ստեղծեք նոր կոդ։',
                'code_or_site_changed' => 'Կոդը սպառվել է, օգտագործվել է կամ կայքը փոխվել է։ Ստուգեք հասցեն և ստեղծեք նոր կոդ։',
                'rate_limited' => 'Սպասեք մեկ րոպե և ստեղծեք նոր կոդ։',
            ],
        ][$lang];
        if (in_array($status, $known, true)) {
            echo '<div class="notice '.($status === 'connected' ? 'notice-success' : 'notice-warning').'"><p>'
                .esc_html($copy['status'].': '.($status === 'connected' ? $copy['connected'] : ($status === 'disconnected' ? $copy['disconnected'] : ($errors[$status] ?? $copy['review'])))).'</p></div>';
        }
        $active = $connected;
        echo '<section style="max-width:820px;border:1px solid #d2d9e2;background:#fff;padding:20px;border-radius:12px;margin:14px 0">';
        if ($active) {
            echo '<div class="notice notice-success inline"><p>'.esc_html($copy['connected']).'</p></div>'
                .'<h2>'.esc_html($copy['bannerTitle']).'</h2><p>'.esc_html($copy['bannerText']).'</p>'
                .'<p><a class="button button-primary" href="'.esc_url(Pairing::DASHBOARD_URL).'" target="_blank" rel="noopener">'.esc_html($copy['bannerLink']).'</a></p><hr>';
        }
        echo '<h2>'.esc_html($copy['oneClickTitle']).'</h2><p>'.esc_html($copy['oneClickText']).'</p>'
            .'<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('cookiedesk_wp_connect_start');
        echo '<input type="hidden" name="action" value="cookiedesk_wp_connect_start">';
        submit_button($copy['oneClickButton'], 'primary large', 'submit', false);
        echo '</form>'
            .'<details style="margin-top:16px"><summary>'.esc_html($copy['orCode']).'</summary>'
            .'<p>'.esc_html($copy['step1']).'</p><p>'.esc_html($copy['step2']).'</p>'
            .'<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('cookiedesk_wp_connect');
        echo '<input type="hidden" name="action" value="cookiedesk_wp_connect">'
            .'<label for="cd-wp-pair">'.esc_html($copy['code']).'</label> '
            .'<input id="cd-wp-pair" name="pairing_code" class="regular-text" type="text" autocomplete="off" spellcheck="false" required pattern="wp_[A-Za-z0-9_-]{43}" maxlength="46"> ';
        submit_button($copy['button'], 'secondary', 'submit', false);
        echo '</form></details><p>'.esc_html($copy['noSecrets']).'</p>';
        if ($active) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:14px">';
            wp_nonce_field('cookiedesk_wp_disconnect');
            echo '<input type="hidden" name="action" value="cookiedesk_wp_disconnect">';
            submit_button($copy['disconnect'], 'secondary', 'submit', false);
            echo '</form>';
        }
        $health = InstallerHealth::report($stored, $legacyRules);
        $consent = ConsentInterop::diagnostic();
        $commerce = CommerceInterop::diagnostic();
        $cache = CacheInterop::report();
        $checks = [
            [$health['checks']['configured'] === 'pass', $health['checks']['configured'] === 'pass' ? $copy['hConnected'] : $copy['hNotConnected']],
            [$health['checks']['https'] === 'pass', $health['checks']['https'] === 'pass' ? $copy['hHttps'] : $copy['hNoHttps']],
            [$health['checks']['duplicate_enqueued_bootstrap'] === 'not_detected', $health['checks']['duplicate_enqueued_bootstrap'] === 'not_detected' ? $copy['hSingle'] : $copy['hDuplicate']],
        ];
        echo '<details style="margin-top:16px"'.($active ? '' : ' open').'><summary><strong>'.esc_html($copy['health']).'</strong></summary><ul style="list-style:none;margin:10px 0 0;padding:0">';
        foreach ($checks as [$ok, $text]) {
            echo '<li style="margin:0 0 6px"><span class="dashicons '.($ok ? 'dashicons-yes-alt' : 'dashicons-warning').'" style="color:'.($ok ? '#00a32a' : '#dba617').'" aria-hidden="true"></span> '
                .'<span class="screen-reader-text">'.esc_html($ok ? $copy['checkOk'] : $copy['checkTodo']).': </span>'.esc_html($text).'</li>';
        }
        echo '</ul><p>'.esc_html($copy['hLive']).'</p>';
        if ($consent['state'] === 'provider_conflict_review') {
            echo '<p>'.esc_html($copy['apiConflict']).'</p>';
        }
        if ($commerce['installed']) {
            echo '<p>'.esc_html($copy['wooReview']).'</p>';
        }
        if ($cache['known_active'] !== []) {
            echo '<p>'.esc_html(sprintf($copy['hCache'], implode(', ', $cache['known_active']))).' '.esc_html($copy['cacheReview']).'</p>';
        }
        echo '</details></section>'
            .'<details><summary><strong>'.esc_html($copy['manual']).'</strong></summary>';
    }

    public function render(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Only a site administrator may manage CookieDesk.', '', ['response' => 403]);
        }
        $invalid = false;
        $stored = get_option(Configuration::OPTION_NAME, Settings::defaults());
        $legacyRules = get_option('cookiedesk_cmp_resource_rules', ResourceRules::defaults());
        try {
            $settings = Settings::fromStorage($stored, $legacyRules)->toArray();
        } catch (InvalidArgumentException) {
            $settings = Settings::defaults();
            $settings['configuration']['enabled'] = Settings::resourceControlEnabled($stored);
            $settings['resource_rules'] = Settings::fallbackResourceRules($stored, $legacyRules)->toArray();
            $invalid = true;
        }
        $configuration = $settings['configuration'];
        $rules = $settings['resource_rules'];
        $copy = $this->copy();
        echo '<div class="wrap"><h1>CookieDesk CMP</h1>';
        $this->renderPairing($configuration, $stored, $legacyRules);
        if ($invalid) {
            echo '<div class="notice notice-error"><p>'.esc_html($copy['invalidStored']).'</p></div>';
        }
        echo '<p>'.esc_html($copy['scope']).'</p>'
            .'<form action="'.esc_url(admin_url('options.php')).'" method="post">';
        settings_fields(self::GROUP);
        echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="cookiedesk-enabled">'.esc_html($copy['enable']).'</label></th><td>'
            .'<input type="hidden" name="cookiedesk_cmp[enabled]" value="0">'
            .'<input id="cookiedesk-enabled" name="cookiedesk_cmp[enabled]" type="checkbox" value="1" '.checked($configuration['enabled'], true, false).'>'
            .'<p class="description">'.esc_html($copy['enableHint']).'</p></td></tr>';
        foreach (['public_key' => $copy['keyLabel'], 'cmp_origin' => $copy['originLabel']] as $field => $label) {
            echo '<tr><th scope="row"><label for="cookiedesk-'.esc_attr($field).'">'.esc_html($label).'</label></th><td>'
                .'<input class="regular-text" id="cookiedesk-'.esc_attr($field).'" name="cookiedesk_cmp['.esc_attr($field).']" type="text" value="'.esc_attr($configuration[$field]).'" autocomplete="off">'
                .'<p class="description">'.esc_html($field === 'public_key' ? $copy['keyHint'] : $copy['originHint']).'</p></td></tr>';
        }
        echo '<tr><th scope="row"><label for="cookiedesk-environment">'.esc_html($copy['envLabel']).'</label></th><td><select id="cookiedesk-environment" name="cookiedesk_cmp[environment]">';
        foreach (Configuration::ENVIRONMENTS as $environment) {
            echo '<option value="'.esc_attr($environment).'" '.selected($configuration['environment'], $environment, false).'>'.esc_html(ucfirst($environment)).'</option>';
        }
        echo '</select></td></tr>';
        foreach (['script_overrides' => $copy['scriptLabel'], 'style_overrides' => $copy['styleLabel']] as $field => $label) {
            echo '<tr><th scope="row"><label for="cookiedesk-'.esc_attr($field).'">'.esc_html($label).'</label></th><td><textarea class="large-text code" rows="5" id="cookiedesk-'.esc_attr($field).'" name="cookiedesk_cmp['.esc_attr($field).']">'
                .esc_textarea(wp_json_encode((object) $rules[$field], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)).'</textarea>'
                .'<p class="description">'.esc_html($copy['overridesHint']).'</p></td></tr>';
        }
        echo '</tbody></table>';
        submit_button($copy['save']);
        echo '</form></details><h2>'.esc_html($copy['cacheTitle']).'</h2>'
            .'<p>'.esc_html($copy['cacheText']).'</p>'
            .'<p>'.esc_html($copy['cacheCheck']).'</p>'
            .'<p><a href="'.esc_url(home_url('/')).'" target="_blank" rel="noopener">'.esc_html($copy['openSite']).'</a></p>'
            .'<h2>'.esc_html($copy['removalTitle']).'</h2><p>'.esc_html($copy['removalText']).'</p></div>';
    }
}

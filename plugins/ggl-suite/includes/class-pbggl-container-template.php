<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Container_Template {
    /** @var Settings */
    private $settings;

    /** @var string */
    private $account_id = '0';

    /** @var string */
    private $container_id = '0';

    public function __construct(Settings $settings) {
        $this->settings = $settings;
    }

    public function filename(string $type = 'web'): string {
        $type = $type === 'server' ? 'server-recipe' : 'web-container';
        return 'ggl-suite-gtm-' . $type . '-' . gmdate('Ymd-His') . '.json';
    }

    public function server_recipe(): array {
        $measurement_id = trim((string)$this->settings->get('ga4_measurement_id', ''));
        $server_url = trim((string)$this->settings->get('server_container_url', ''));

        return [
            'name' => 'PluginBros GGL Suite Server-Side GTM Recipe',
            'generated_at' => gmdate('c'),
            'type' => 'server_side_gtm_recipe',
            'import_note' => 'This is an implementation recipe for a GTM server container, not a complete server-container import. Server containers depend heavily on your tagging server, clients, destinations, and consent architecture.',
            'recommended_when' => [
                'Use the web container JSON for browser dataLayer events.',
                'Use this server recipe when GGL Suite Shadow Tracking or direct GA4 Measurement Protocol fallback is enabled.',
                'If you only use a web GTM container, this server recipe is optional.',
            ],
            'plugin_settings' => [
                'server_container_url' => $server_url !== '' ? $server_url : 'https://gtm.yourdomain.com',
                'ga4_measurement_id' => $measurement_id !== '' ? $measurement_id : 'G-XXXXXXXXXX',
                'shadow_tracking_endpoint' => '/mp/collect',
                'retry_queue' => 'WordPress cron retries queued purchase payloads when enabled.',
            ],
            'server_container_steps' => [
                'Deploy a GTM server container on your tagging domain.',
                'Enable the GA4 Client in the server container.',
                'Create or verify a GA4 tag that forwards purchase events to GA4.',
                'Map transaction_id, event_id, value, currency, tax, shipping, and items from the incoming Measurement Protocol payload.',
                'Use event_id and transaction_id for deduplication with browser-side purchase events.',
                'Respect consent signals from the web container and your CMP before forwarding non-essential events.',
                'Preview with a test order and verify the GGL Suite server retry queue clears after a successful response.',
            ],
            'incoming_purchase_payload' => [
                'client_id' => 'GA client ID when available, otherwise a stable order/customer fallback.',
                'events.0.name' => 'purchase',
                'events.0.params.transaction_id' => 'WooCommerce order number',
                'events.0.params.event_id' => 'GGL Suite purchase event ID',
                'events.0.params.currency' => 'Order currency',
                'events.0.params.value' => 'Revenue, margin, or profit depending on plugin value mode',
                'events.0.params.tax' => 'Order tax when enabled in payload',
                'events.0.params.shipping' => 'Order shipping when enabled in payload',
                'events.0.params.items' => 'GA4 ecommerce item array when order items are enabled',
            ],
            'web_container_dependency' => 'The web container JSON remains the source for browser events, ecommerce dataLayer triggers, Google Ads browser conversion tags, remarketing params, page context, and engagement events.',
        ];
    }

    public function generate(): array {
        $gtm_id = trim((string)$this->settings->get('gtm_id', ''));
        if ($gtm_id === '') {
            $gtm_id = 'GTM-XXXXXXX';
        }

        $container = [
            'path' => 'accounts/' . $this->account_id . '/containers/' . $this->container_id,
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'name' => 'PluginBros GGL Suite Starter',
            'publicId' => $gtm_id,
            'usageContext' => ['WEB'],
        ];

        return [
            'exportFormatVersion' => 2,
            'exportTime' => gmdate('c'),
            'containerVersion' => [
                'path' => 'accounts/' . $this->account_id . '/containers/' . $this->container_id . '/versions/0',
                'accountId' => $this->account_id,
                'containerId' => $this->container_id,
                'containerVersionId' => '0',
                'name' => 'PluginBros GGL Suite Starter',
                'description' => 'Starter GTM container created by PluginBros GGL Suite. Replace placeholder IDs after import, review tags in Preview mode, then publish. Recipes and checklist are shown in the plugin GTM Container tab.',
                'container' => $container,
                'tag' => $this->tags(),
                'trigger' => $this->triggers(),
                'variable' => $this->variables(),
                'builtInVariable' => $this->built_in_variables(),
                'deleted' => false,
            ],
        ];
    }

    public function recipes(): array {
        $recipes = [
            [
                'area' => 'Core GA4 ecommerce',
                'trigger' => 'Custom Event equals view_item, view_item_list, select_item, add_to_cart, remove_from_cart, drawer_surface, drawer_cart_click, drawer_checkout_click, view_cart, begin_checkout, add_shipping_info, add_payment_info, purchase, refund, view_promotion, or select_promotion',
                'tag' => 'Google tag on All Pages plus one GA4 Event tag per event. Set Measurement ID variable PB - GA4 Measurement ID.',
                'notes' => 'The base Google tag sends the standard page_view. Ecommerce tags use GTM ecommerce dataLayer mode for cart contents, order items, tax, shipping, coupon, affiliation, transaction_id, event_id, currency, and value.',
            ],
            [
                'area' => 'Google Ads purchase conversion',
                'trigger' => 'Custom Event equals google_ads_purchase',
                'tag' => 'Google Ads Conversion Tracking tag. Use PB - Google Ads Conversion ID and PB - Google Ads Purchase Label. Map value, currency, and transaction_id from the dataLayer.',
                'notes' => 'If enhanced conversions are enabled, map user_data from the dataLayer in the Google Ads tag settings.',
            ],
            [
                'area' => 'Additional Google Ads conversions',
                'trigger' => 'Custom Event equals the event names configured in Additional conversion actions JSON, for example google_ads_purchase_high_value.',
                'tag' => 'Duplicate the Google Ads purchase tag and replace conversion ID/label or create lookup-table routing.',
                'notes' => 'These event names are user-defined, so the starter container cannot know every name in advance. Add matching Custom Event triggers for each configured extra conversion action.',
            ],
            [
                'area' => 'Google Ads remarketing',
                'trigger' => 'view_item, view_cart, begin_checkout, add_to_cart, remove_from_cart, purchase',
                'tag' => 'Google Ads Remarketing tag with retail parameters from google_tag_params.',
                'notes' => 'The plugin pushes ecomm_prodid, ecomm_pagetype, ecomm_totalvalue, and google_business_vertical when remarketing params are enabled.',
            ],
            [
                'area' => 'Consent Mode',
                'trigger' => 'pbggl_consent_default and pbggl_consent_update',
                'tag' => 'Use these only for diagnostics or custom consent routing. Consent Mode commands are already pushed by the plugin when enabled.',
                'notes' => 'If event suppression is enabled, non-essential frontend events are queued until analytics or ads consent is granted.',
            ],
            [
                'area' => 'Engagement and diagnostics',
                'trigger' => 'pbggl_scroll, pbggl_form_submit, pbggl_client_info, pbggl_outbound_click, pbggl_file_download, pbggl_video, pbggl_user_register, pbggl_user_login, pbggl_page_meta',
                'tag' => 'Optional GA4 Event tags using the matching event name and relevant Data Layer variables.',
                'notes' => 'Only publish events you actually need in GA4 or Ads. Keep noisy diagnostics out of production if they do not drive decisions.',
            ],
            [
                'area' => 'Page context dataLayer',
                'trigger' => 'Custom Event equals pbggl_page_meta',
                'tag' => 'Optional GA4 Event tag or lookup variables for content grouping.',
                'notes' => 'Variables cover page_url, page_title, post_type, post_id, post_author_id, post_author_name, post_date, post_format, post_terms, post_tags, category_list, post_count, found_posts, search_term, search_results, and geo_country.',
            ],
            [
                'area' => 'Customer data / Enhanced Conversions',
                'trigger' => 'purchase, begin_checkout, pbggl_user_data',
                'tag' => 'Map user_data into Google Ads Enhanced Conversions or GA4 user-provided data where appropriate.',
                'notes' => 'The plugin only emits hashed user_data when Enhanced Conversions, legal basis, and the ecommerce customer-data toggle are enabled.',
            ],
            [
                'area' => 'Custom event rules',
                'trigger' => 'Custom Event equals each custom event name configured in the GGL Suite Custom Events rule builder.',
                'tag' => 'Optional GA4 Event tag per custom event.',
                'notes' => 'Custom event names are configured by the site owner, so add a GTM trigger/tag for each custom event you create in the plugin.',
            ],
            [
                'area' => 'Server-side GTM / GA4 Measurement Protocol',
                'trigger' => 'No web-container trigger required for plugin server fallback.',
                'tag' => 'Configure the plugin settings for server-side GTM endpoint or direct GA4 Measurement Protocol.',
                'notes' => 'The web container still receives browser events; the server queue is a backup path handled by WordPress cron.',
            ],
        ];
        return $recipes;
    }

    public function checklist(): array {
        return [
            'Import this JSON into a new GTM workspace, not directly into production.',
            'Replace PB - GA4 Measurement ID with your real G-XXXXXXXXXX value.',
            'Confirm PB - Google tag - GA4 base fires on All Pages and sends the standard page_view.',
            'Replace PB - Google Ads Conversion ID and PB - Google Ads Purchase Label if Google Ads purchase tracking is used.',
            'Preview the site and verify view_item_list, select_item, view_item, add_to_cart, begin_checkout, purchase, and google_ads_purchase where applicable.',
            'Create test full and partial refunds and verify one refund event per WooCommerce refund entity through the configured route.',
            'Refresh the WooCommerce thank-you page and confirm purchase does not fire twice.',
            'Review consent settings before publishing any non-essential tags.',
            'Review ecommerce payload toggles in GGL Suite before relying on cart items, order items, order details, or user_data variables.',
            'Review pbggl_page_meta variables if you want content grouping, post/category reporting, or page context dimensions.',
            'Remove unused tags/triggers before publishing to keep the container clean.',
        ];
    }

    public function emitted_events(): array {
        $events = [
            'view_item' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'view_item_list' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'select_item' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'add_to_cart' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'remove_from_cart' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'drawer_surface' => ['group' => 'Cart drawer', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'drawer_cart_click' => ['group' => 'Cart drawer', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'drawer_checkout_click' => ['group' => 'Cart drawer', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'view_cart' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'begin_checkout' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'add_shipping_info' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'add_payment_info' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'purchase' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'refund' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event / server route', 'ecommerce' => true],
            'view_promotion' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'select_promotion' => ['group' => 'GA4 ecommerce', 'recommendedTag' => 'GA4 Event', 'ecommerce' => true],
            'ggl_checkout_error' => ['group' => 'Diagnostics', 'recommendedTag' => 'GA4 Event', 'ecommerce' => false],
            'ggl_payment_failure' => ['group' => 'Diagnostics', 'recommendedTag' => 'GA4 Event / server route', 'ecommerce' => false],
            'google_ads_purchase' => ['group' => 'Google Ads', 'recommendedTag' => 'Google Ads Conversion', 'ecommerce' => false],
            'pbggl_user_data' => ['group' => 'Enhanced conversions', 'recommendedTag' => 'Optional helper/diagnostic', 'ecommerce' => false],
            'pbggl_consent_default' => ['group' => 'Consent', 'recommendedTag' => 'Diagnostic only', 'ecommerce' => false],
            'pbggl_consent_update' => ['group' => 'Consent', 'recommendedTag' => 'Diagnostic only', 'ecommerce' => false],
            'pbggl_page_meta' => ['group' => 'Page context', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_scroll' => ['group' => 'Engagement', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_form_submit' => ['group' => 'Engagement', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_client_info' => ['group' => 'Diagnostics', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_outbound_click' => ['group' => 'Engagement', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_file_download' => ['group' => 'Engagement', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_video' => ['group' => 'Engagement', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_user_register' => ['group' => 'User', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
            'pbggl_user_login' => ['group' => 'User', 'recommendedTag' => 'Optional GA4 Event', 'ecommerce' => false],
        ];
        return $events;
    }

    private function tags(): array {
        $tags = [];
        $tag_id = 1;
        $trigger_ids = $this->trigger_ids_by_event();

        $tags[] = $this->conversion_linker_tag((string)$tag_id++);

        foreach ($this->emitted_events() as $event => $meta) {
            if (empty($trigger_ids[$event])) {
                continue;
            }
            if (strpos((string)$meta['recommendedTag'], 'GA4 Event') !== false) {
                $tags[] = $this->ga4_event_tag((string)$tag_id++, $event, $trigger_ids[$event], !empty($meta['ecommerce']));
            }
        }

        if (!empty($trigger_ids['google_ads_purchase'])) {
            $tags[] = $this->google_ads_purchase_tag((string)$tag_id++, $trigger_ids['google_ads_purchase']);
        }

        $base_tag = $this->google_tag_base_tag((string)$tag_id++);
        array_splice($tags, 1, 0, [$base_tag]);

        return $tags;
    }

    private function triggers(): array {
        $triggers = [];
        $trigger_id = 1;
        foreach (array_keys($this->emitted_events()) as $event) {
            $triggers[] = $this->custom_event_trigger((string)$trigger_id++, 'PB - Event - ' . $event, $event);
        }
        return $triggers;
    }

    private function variables(): array {
        $vars = [];
        $id = 1;
        $measurement_id = trim((string)$this->settings->get('ga4_measurement_id', ''));
        $ads_id = trim((string)$this->settings->get('google_ads_conversion_id', ''));
        $ads_label = trim((string)$this->settings->get('google_ads_purchase_label', ''));

        $vars[] = $this->constant_variable((string)$id++, 'PB - GA4 Measurement ID', $measurement_id !== '' ? $measurement_id : 'G-XXXXXXXXXX');
        $vars[] = $this->constant_variable((string)$id++, 'PB - Google Ads Conversion ID', $ads_id !== '' ? $ads_id : 'AW-XXXXXXXXXX');
        $vars[] = $this->constant_variable((string)$id++, 'PB - Google Ads Purchase Label', $ads_label !== '' ? $ads_label : 'REPLACE_WITH_LABEL');

        foreach ($this->data_layer_variable_map() as $name => $path) {
            $vars[] = $this->data_layer_variable((string)$id++, $name, $path);
        }

        return $vars;
    }

    private function built_in_variables(): array {
        $types = [
            'PAGE_URL',
            'PAGE_HOSTNAME',
            'PAGE_PATH',
            'REFERRER',
            'EVENT',
            'CLICK_URL',
            'CLICK_TEXT',
            'CLICK_CLASSES',
            'FORM_ID',
            'FORM_URL',
            'DEBUG_MODE',
        ];
        $out = [];
        foreach ($types as $type) {
            $out[] = [
                'accountId' => $this->account_id,
                'containerId' => $this->container_id,
                'type' => $type,
                'name' => $this->built_in_name($type),
            ];
        }
        return $out;
    }

    private function data_layer_variable_map(): array {
        return [
            'DLV - ecommerce.value' => 'ecommerce.value',
            'DLV - ecommerce.currency' => 'ecommerce.currency',
            'DLV - ecommerce.transaction_id' => 'ecommerce.transaction_id',
            'DLV - ecommerce.event_id' => 'ecommerce.event_id',
            'DLV - ecommerce.items' => 'ecommerce.items',
            'DLV - ecommerce.tax' => 'ecommerce.tax',
            'DLV - ecommerce.shipping' => 'ecommerce.shipping',
            'DLV - ecommerce.coupon' => 'ecommerce.coupon',
            'DLV - ecommerce.affiliation' => 'ecommerce.affiliation',
            'DLV - user_data' => 'user_data',
            'DLV - google_tag_params' => 'google_tag_params',
            'DLV - value' => 'value',
            'DLV - currency' => 'currency',
            'DLV - transaction_id' => 'transaction_id',
            'DLV - event_id' => 'event_id',
            'DLV - send_to' => 'send_to',
            'DLV - page_url' => 'page_url',
            'DLV - page_title' => 'page_title',
            'DLV - post_type' => 'post_type',
            'DLV - post_id' => 'post_id',
            'DLV - post_author_id' => 'post_author_id',
            'DLV - post_author_name' => 'post_author_name',
            'DLV - post_count' => 'post_count',
            'DLV - found_posts' => 'found_posts',
            'DLV - post_date' => 'post_date',
            'DLV - post_format' => 'post_format',
            'DLV - post_terms' => 'post_terms',
            'DLV - post_tags' => 'post_tags',
            'DLV - category_list' => 'category_list',
            'DLV - search_term' => 'search_term',
            'DLV - search_results' => 'search_results',
            'DLV - geo_country' => 'geo_country',
            'DLV - scroll_percent' => 'scroll_percent',
            'DLV - form_id' => 'form_id',
            'DLV - form_name' => 'form_name',
            'DLV - form_action' => 'form_action',
            'DLV - browser_name' => 'browser_name',
            'DLV - os_name' => 'os_name',
            'DLV - device_type' => 'device_type',
            'DLV - outbound_url' => 'outbound_url',
            'DLV - file_url' => 'file_url',
            'DLV - video_action' => 'action',
            'DLV - video_platform' => 'platform',
            'DLV - video_percent' => 'percent',
        ];
    }

    private function ga4_event_tag(string $id, string $event, string $trigger_id, bool $ecommerce): array {
        $params = [
            $this->template_param('eventName', $event),
            $this->template_param('measurementIdOverride', '{{PB - GA4 Measurement ID}}'),
        ];
        if ($ecommerce) {
            $params[] = $this->boolean_param('sendEcommerceData', true);
            $params[] = $this->template_param('ecommerceDataSource', 'dataLayer');
        } else {
            $params[] = $this->list_param('eventParameters', $this->event_parameters_for($event));
        }

        $tag = [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'tagId' => $id,
            'name' => 'PB - GA4 Event - ' . $event,
            'type' => 'gaawe',
            'parameter' => $params,
            'firingTriggerId' => [$trigger_id],
            'tagFiringOption' => 'ONCE_PER_EVENT',
            'notes' => 'Created by PluginBros GGL Suite. Verify in GTM Preview before publishing.',
            'monitoringMetadata' => ['type' => 'MAP'],
            'consentSettings' => ['consentStatus' => 'NOT_SET'],
        ];
        return $tag;
    }

    private function google_tag_base_tag(string $id): array {
        return [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'tagId' => $id,
            'name' => 'PB - Google tag - GA4 base',
            'type' => 'googtag',
            'parameter' => [
                $this->template_param('tagId', '{{PB - GA4 Measurement ID}}'),
            ],
            'firingTriggerId' => ['2147479553'],
            'tagFiringOption' => 'ONCE_PER_EVENT',
            'monitoringMetadata' => ['type' => 'MAP'],
            'consentSettings' => ['consentStatus' => 'NOT_SET'],
            'notes' => 'Base Google tag for GA4. Fires on All Pages and sends the standard GA4 page_view unless disabled in tag settings. Created to complement the PluginBros GGL Suite ecommerce/event tags.',
        ];
    }

    private function google_ads_purchase_tag(string $id, string $trigger_id): array {
        return [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'tagId' => $id,
            'name' => 'PB - Google Ads Conversion - purchase',
            'type' => 'awct',
            'parameter' => [
                $this->template_param('conversionId', '{{PB - Google Ads Conversion ID}}'),
                $this->template_param('conversionLabel', '{{PB - Google Ads Purchase Label}}'),
                $this->template_param('conversionValue', '{{DLV - value}}'),
                $this->template_param('currencyCode', '{{DLV - currency}}'),
                $this->template_param('orderId', '{{DLV - transaction_id}}'),
            ],
            'firingTriggerId' => [$trigger_id],
            'tagFiringOption' => 'ONCE_PER_EVENT',
            'notes' => 'Created by PluginBros GGL Suite. Enable enhanced conversions in this tag manually if needed and map user_data from the dataLayer.',
            'monitoringMetadata' => ['type' => 'MAP'],
            'consentSettings' => ['consentStatus' => 'NOT_SET'],
        ];
    }

    private function conversion_linker_tag(string $id): array {
        return [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'tagId' => $id,
            'name' => 'PB - Conversion Linker',
            'type' => 'gclidw',
            'parameter' => [],
            'firingTriggerId' => ['2147479553'],
            'tagFiringOption' => 'ONCE_PER_EVENT',
            'notes' => 'Recommended when Google Ads conversion or remarketing tags are used.',
            'monitoringMetadata' => ['type' => 'MAP'],
            'consentSettings' => ['consentStatus' => 'NOT_SET'],
        ];
    }

    private function html_tag(string $id, string $name, string $html, array $trigger_ids, string $notes = ''): array {
        return [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'tagId' => $id,
            'name' => $name,
            'type' => 'html',
            'parameter' => [
                $this->template_param('html', $html),
                $this->boolean_param('supportDocumentWrite', false),
            ],
            'firingTriggerId' => $trigger_ids,
            'tagFiringOption' => 'ONCE_PER_EVENT',
            'notes' => $notes,
            'monitoringMetadata' => ['type' => 'MAP'],
            'consentSettings' => ['consentStatus' => 'NOT_SET'],
        ];
    }

    private function custom_event_trigger(string $id, string $name, string $event): array {
        return [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'triggerId' => $id,
            'name' => $name,
            'type' => 'CUSTOM_EVENT',
            'customEventFilter' => [
                [
                    'type' => 'EQUALS',
                    'parameter' => [
                        $this->template_param('arg0', '{{_event}}'),
                        $this->template_param('arg1', $event),
                    ],
                ],
            ],
            'notes' => 'Fires when the PluginBros dataLayer event equals ' . $event . '.',
        ];
    }

    private function constant_variable(string $id, string $name, string $value): array {
        return [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'variableId' => $id,
            'name' => $name,
            'type' => 'c',
            'parameter' => [
                $this->template_param('value', $value),
            ],
        ];
    }

    private function data_layer_variable(string $id, string $name, string $path): array {
        return [
            'accountId' => $this->account_id,
            'containerId' => $this->container_id,
            'variableId' => $id,
            'name' => $name,
            'type' => 'v',
            'parameter' => [
                $this->integer_param('dataLayerVersion', 2),
                $this->boolean_param('setDefaultValue', false),
                $this->template_param('name', $path),
            ],
            'formatValue' => (object)[],
        ];
    }

    private function event_parameters_for(string $event): array {
        $map = [
            'pbggl_page_meta' => [
                'page_url' => '{{DLV - page_url}}',
                'page_title' => '{{DLV - page_title}}',
                'post_type' => '{{DLV - post_type}}',
                'post_id' => '{{DLV - post_id}}',
                'post_author_id' => '{{DLV - post_author_id}}',
                'post_author_name' => '{{DLV - post_author_name}}',
                'post_count' => '{{DLV - post_count}}',
                'found_posts' => '{{DLV - found_posts}}',
                'post_date' => '{{DLV - post_date}}',
                'post_format' => '{{DLV - post_format}}',
                'post_terms' => '{{DLV - post_terms}}',
                'post_tags' => '{{DLV - post_tags}}',
                'category_list' => '{{DLV - category_list}}',
                'search_term' => '{{DLV - search_term}}',
                'search_results' => '{{DLV - search_results}}',
                'geo_country' => '{{DLV - geo_country}}',
            ],
            'pbggl_scroll' => [
                'scroll_percent' => '{{DLV - scroll_percent}}',
            ],
            'pbggl_form_submit' => [
                'form_id' => '{{DLV - form_id}}',
                'form_name' => '{{DLV - form_name}}',
                'form_action' => '{{DLV - form_action}}',
            ],
            'pbggl_client_info' => [
                'browser_name' => '{{DLV - browser_name}}',
                'os_name' => '{{DLV - os_name}}',
                'device_type' => '{{DLV - device_type}}',
            ],
            'pbggl_outbound_click' => [
                'outbound_url' => '{{DLV - outbound_url}}',
            ],
            'pbggl_file_download' => [
                'file_url' => '{{DLV - file_url}}',
            ],
            'pbggl_video' => [
                'video_action' => '{{DLV - video_action}}',
                'video_platform' => '{{DLV - video_platform}}',
                'video_percent' => '{{DLV - video_percent}}',
            ],
            'pbggl_user_data' => [
                'user_data_available' => 'true',
            ],
            'pbggl_user_register' => [
                'method' => 'woocommerce_or_wordpress',
            ],
            'pbggl_user_login' => [
                'method' => 'woocommerce_or_wordpress',
            ],
        ];

        $rows = [];
        foreach (($map[$event] ?? []) as $name => $value) {
            $rows[] = [
                'type' => 'MAP',
                'map' => [
                    $this->template_param('name', $name),
                    $this->template_param('value', $value),
                ],
            ];
        }
        return $rows;
    }

    private function trigger_ids_by_event(): array {
        $ids = [];
        $id = 1;
        foreach (array_keys($this->emitted_events()) as $event) {
            $ids[$event] = (string)$id++;
        }
        return $ids;
    }

    private function template_param(string $key, string $value): array {
        return [
            'type' => 'TEMPLATE',
            'key' => $key,
            'value' => $value,
        ];
    }

    private function boolean_param(string $key, bool $value): array {
        return [
            'type' => 'BOOLEAN',
            'key' => $key,
            'value' => $value ? 'true' : 'false',
        ];
    }

    private function integer_param(string $key, int $value): array {
        return [
            'type' => 'INTEGER',
            'key' => $key,
            'value' => (string)$value,
        ];
    }

    private function list_param(string $key, array $rows): array {
        return [
            'type' => 'LIST',
            'key' => $key,
            'list' => $rows,
        ];
    }

    private function built_in_name(string $type): string {
        $map = [
            'PAGE_URL' => 'Page URL',
            'PAGE_HOSTNAME' => 'Page Hostname',
            'PAGE_PATH' => 'Page Path',
            'REFERRER' => 'Referrer',
            'EVENT' => 'Event',
            'CLICK_URL' => 'Click URL',
            'CLICK_TEXT' => 'Click Text',
            'CLICK_CLASSES' => 'Click Classes',
            'FORM_ID' => 'Form ID',
            'FORM_URL' => 'Form URL',
            'DEBUG_MODE' => 'Debug Mode',
        ];
        return $map[$type] ?? $type;
    }

}

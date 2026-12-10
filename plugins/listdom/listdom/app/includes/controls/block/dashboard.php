<?php

/** Dashboard block settings consumed by the existing shortcode widget. */
class LSD_Controls_Block_Dashboard
{
    private const CONTENT_IDS = [
        'dashboard_layout', 'sidebar_position', 'sidebar_width', 'sidebar_collapsed_width',
        'visible_menu_items', 'custom_menu_items', 'mobile_behavior', 'show_menu_icons',
        'show_menu_labels', 'default_active_section', 'content_loading', 'empty_state_icon',
        'empty_state_title', 'empty_state_description', 'empty_show_cta', 'empty_cta_label',
        'empty_cta_url', 'empty_cta_icon', 'restricted_state_icon', 'restricted_title',
        'restricted_description', 'show_signin_button', 'signin_button_label',
        'signin_button_url', 'show_register_link', 'register_link_text',
        'register_link_url', 'show_social_login', 'redirect_after_login',
        'active_item_indicator', 'tab_style',
    ];

    /**
     * Pass only saved block values to the shortcode's existing widget-options consumer.
     *
     * @param LSD_Controls_Registry $registry
     * @param array $saved
     * @param ?LSD_Controls_Settings $settings Shared settings reader when available.
     * @return array
     */
    public static function saved_options(LSD_Controls_Registry $registry, array $saved, ?LSD_Controls_Settings $settings = null): array
    {
        // Read block attributes through the canonical saved-setting mappings.
        if ($settings === null) $settings = new LSD_Controls_Settings($registry, [LSD_Controls_Mapping::class, 'for_control']);
        $read = $settings->read('dashboard', 'block', $saved);

        // Forward only values explicitly supplied by the block.
        $options = [];
        foreach (self::CONTENT_IDS as $id)
        {
            if (in_array($read[$id]['presence'], ['explicit', 'empty'], true))
                $options[$id] = $read[$id]['value'];
        }

        return $options;
    }
}

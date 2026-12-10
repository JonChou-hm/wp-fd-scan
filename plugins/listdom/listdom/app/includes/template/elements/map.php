<?php

class LSD_Template_Elements_Map extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'map';
        $this->label          = $this->label();
        $this->category       = 'location';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Map', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('map');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $listing = new LSD_Entity_Listing($listing_id);
        $map = $listing->get_map($this->map_options($content_settings));

        if (trim((string) $map) === '') return '';

        LSD_Assets::map();

        $html = '<div class="lsd-template-element-map lsdtb-card-map">' . $map . '</div>';

        return apply_filters('lsd_template_element_map_output', $html, $this, $args);
    }

    private function map_options(array $content_settings): array
    {
        return [
            'provider'    => $content_settings['provider'] ?? LSD_Map_Provider::def(),
            'style'       => $this->map_style($content_settings),
            'gplaces'     => $content_settings['gplaces'] ?? '0',
            'infowindow'  => $content_settings['infowindow'] ?? '0',
            'zoomlevel'   => $content_settings['zoomlevel'] ?? '14',
            'map_height'  => $this->map_height($content_settings),
            'mapcontrols' => $this->map_controls($content_settings),
        ];
    }

    private function map_controls(array $content_settings): array
    {
        $mapcontrols = LSD_Options::defaults('mapcontrols');

        $mapcontrols['zoom']       = $content_settings['control_zoom'] ?? ($mapcontrols['zoom'] ?? 'RIGHT_BOTTOM');
        $mapcontrols['maptype']    = $content_settings['control_maptype'] ?? ($mapcontrols['maptype'] ?? 'TOP_LEFT');
        $mapcontrols['streetview'] = $content_settings['control_streetview'] ?? ($mapcontrols['streetview'] ?? 'RIGHT_BOTTOM');
        $mapcontrols['scale']      = $content_settings['control_scale'] ?? ($mapcontrols['scale'] ?? '0');
        $mapcontrols['camera']     = $content_settings['control_camera'] ?? ($mapcontrols['camera'] ?? '0');
        $mapcontrols['fullscreen'] = $content_settings['control_fullscreen'] ?? ($mapcontrols['fullscreen'] ?? '1');

        $mapcontrols['draw'] = '0';
        $mapcontrols['gps']  = '0';

        return $mapcontrols;
    }

    private function map_height(array $content_settings): string
    {
        if (!isset($content_settings['map_height']) || !is_array($content_settings['map_height']))
        {
            return '';
        }

        $value = $content_settings['map_height']['value'] ?? '';
        $unit = $content_settings['map_height']['unit'] ?? 'px';

        $value = is_numeric($value) ? (float) $value : '';
        $unit = in_array($unit, ['px', 'vh'], true) ? $unit : 'px';

        return $value !== '' ? $value . $unit : '';
    }

    private function map_style(array $content_settings)
    {
        $style = isset($content_settings['style']) ? trim((string) $content_settings['style']) : '';

        return $style !== '' ? $style : null;
    }



}

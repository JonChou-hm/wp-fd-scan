<?php

class LSD_Template_Elements_Price extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'price';
        $this->label          = $this->label();
        $this->category       = 'commerce';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Price', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('price');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $minimized = !empty($content_settings['minimized']);

        $listing = new LSD_Entity_Listing($listing_id);
        $price = $listing->get_price($minimized);

        if (trim((string) $price) === '') return '';

        if (!empty($content_settings['enable_price_link']))
        {
            $price = $this->link_price($price, $content_settings);
        }

        $html = '<span class="lsd-template-element-price lsdtb-card-price">' . LSD_Kses::element($price) . '</span>';

        return apply_filters('lsd_template_element_price_output', $html, $this, $args);
    }

    private function link_price(string $price, array $content_settings): string
    {
        $url = isset($content_settings['price_link_url']) ? trim((string) $content_settings['price_link_url']) : '';

        if ($url === '') return $price;

        $attrs = [
            'href' => esc_url($url),
        ];

        if (!empty($content_settings['price_link_target']))
        {
            $attrs['target'] = '_blank';
        }

        $rel = [];

        if (!empty($content_settings['price_link_nofollow']))
        {
            $rel[] = 'nofollow';
        }

        if (!empty($content_settings['price_link_target']))
        {
            $rel[] = 'noopener';
            $rel[] = 'noreferrer';
        }

        if (!empty($rel))
        {
            $attrs['rel'] = implode(' ', array_unique($rel));
        }

        return '<a' . $this->html_attrs($attrs) . '>' . $price . '</a>';
    }

    private function html_attrs(array $attrs): string
    {
        $output = '';

        foreach ($attrs as $key => $value)
        {
            if ($value === null || $value === '') continue;

            $output .= ' ' . esc_attr($key) . '="' . esc_attr($value) . '"';
        }

        return $output;
    }
}

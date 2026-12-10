<?php

class LSD_Template_Elements_Favorite extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'favorite';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Favorite Button', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('favorite');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;

        if (!$listing_id)
        {
            global $post;
            if ($post instanceof WP_Post) $listing_id = (int) $post->ID;
        }

        if (!$listing_id) return '';
        if (!class_exists(\LSDPACFAV\Base::class)) return $this->missing_addon_notice(esc_html__('Favorite addon should be installed and activated!', 'listdom'));

        $listing = new LSD_Entity_Listing($listing_id);
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $values = (new LSD_Controls_Adapter_Template(LSD_Controls::registry()))->contents('favorite', $settings);
        $output = LSD_Kses::element($listing->get_favorite_button($values['button_type'] ?? 'heart'));
        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-favorite lsdtb-card-favorite">' . $output . '</div>';

        return apply_filters('lsd_template_element_favorite_output', $html, $this, $args);
    }
}

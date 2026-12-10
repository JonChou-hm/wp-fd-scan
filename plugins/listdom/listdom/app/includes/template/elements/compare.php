<?php

class LSD_Template_Elements_Compare extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'compare';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Compare Button', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('compare');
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
        if (!class_exists(\LSDPACCMP\Base::class)) return $this->missing_addon_notice(esc_html__('Compare addon should be installed and activated!', 'listdom'));

        $listing = new LSD_Entity_Listing($listing_id);
        $output = LSD_Kses::element($listing->get_compare_button());
        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-compare lsdtb-card-compare">' . $output . '</div>';

        return apply_filters('lsd_template_element_compare_output', $html, $this, $args);
    }
}

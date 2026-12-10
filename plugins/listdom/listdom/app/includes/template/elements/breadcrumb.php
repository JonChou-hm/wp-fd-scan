<?php

class LSD_Template_Elements_Breadcrumb extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'breadcrumb';
        $this->label          = $this->label();
        $this->category       = 'basic';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Breadcrumb', 'listdom');
    }

    /**
     * Register canonical Breadcrumb controls in Template Builder.
     *
     * @return void
     */
    public function controls(): void
    {
        $this->register_widget('breadcrumb');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $icon = $content_settings['icon'] ?? 1;
        $icon = in_array($icon, [1, '1', true, 'true', 'yes', 'on'], true);
        $taxonomy = isset($content_settings['taxonomy']) ? (string) $content_settings['taxonomy'] : LSD_Base::TAX_CATEGORY;
        if ($taxonomy === 'listdom-tags') $taxonomy = LSD_Base::TAX_TAG;

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_breadcrumb($icon, $taxonomy);
        if (trim($output) === '') return '';

        return '<div class="lsd-template-element-breadcrumb lsdtb-breadcrumb">' . $output . '</div>';
    }
}

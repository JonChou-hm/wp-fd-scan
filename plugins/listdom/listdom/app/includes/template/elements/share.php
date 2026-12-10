<?php

class LSD_Template_Elements_Share extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'share';
        $this->label          = $this->label();
        $this->category       = 'contact_owner';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Share', 'listdom');
    }

    /**
     * Register canonical Share controls in Template Builder.
     *
     * @return void
     */
    public function controls(): void
    {
        $this->register_widget('share');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $layout = isset($content_settings['layout']) ? sanitize_key($content_settings['layout']) : 'single';
        if (!in_array($layout, ['single', 'archive'], true)) $layout = 'single';

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_share_buttons($layout);
        if (trim($output) === '') return '';

        return '<div class="lsd-template-element-share lsdtb-card-share">' . $output . '</div>';
    }
}

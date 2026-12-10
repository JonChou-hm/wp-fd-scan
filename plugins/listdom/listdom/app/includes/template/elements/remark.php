<?php

class LSD_Template_Elements_Remark extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'remark';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Remark', 'listdom');
    }

    /**
     * Register the canonical Remark controls in Template Builder.
     *
     * @return void
     */
    public function controls(): void
    {
        $this->register_widget('remark');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $listing = new LSD_Entity_Listing($listing_id);
        $output = LSD_Kses::element($listing->get_remark());
        if (trim($output) === '') return '';

        $auto_p = !empty($content_settings['auto_p']);
        if ($auto_p && strpos($output, '<p') === false) $output = wpautop($output);

        return '<div class="lsd-template-element-remark lsdtb-card-remark">' . $output . '</div>';
    }
}

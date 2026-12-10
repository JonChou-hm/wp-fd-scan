<?php

class LSD_Template_Elements_Shortcode extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key = 'shortcode';
        $this->label = esc_html__('Listdom Shortcode', 'listdom');
        $this->category = 'general';
        $this->template_types = [];
        $this->icon = self::icons($this->key);

        parent::__construct($settings);
    }

    public function controls(): void
    {
        $this->register_widget('shortcode');
    }

    public function render(array $args = []): string
    {
        static $active = [];

        $settings = isset($args['settings']['content']) && is_array($args['settings']['content'])
            ? $args['settings']['content'] : [];
        $id = absint($settings['shortcode'] ?? 0);
        if (!$id || isset($active[$id])) return '';

        // Prevent a saved shortcode from including its containing template again.
        $active[$id] = true;
        try
        {
            return '<div class="lsd-template-element-shortcode lsdtb-card-shortcode">'
                . do_shortcode('[listdom id="' . $id . '"]') . '</div>';
        }
        finally
        {
            unset($active[$id]);
        }
    }
}

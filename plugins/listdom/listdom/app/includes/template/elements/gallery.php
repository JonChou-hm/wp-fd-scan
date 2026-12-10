<?php

class LSD_Template_Elements_Gallery extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'gallery';
        $this->label          = $this->label();
        $this->category       = 'media';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Gallery', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('gallery');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $lightbox = !isset($content_settings['lightbox']) || !empty($content_settings['lightbox']);
        $link_method = isset($content_settings['link_method']) && trim((string) $content_settings['link_method']) ? $content_settings['link_method'] : 'normal';
        $include_thumbnail = !empty($content_settings['include_thumbnail']);
        $autoplay = !isset($content_settings['slider_autoplay']) || !empty($content_settings['slider_autoplay']);
        $auto_height = !isset($content_settings['slider_auto_height']) || !empty($content_settings['slider_auto_height']);
        $loop = !empty($content_settings['slider_loop']);
        $thumbnail_status = $content_settings['thumbnail_status'] ?? 'image';
        $image_limit = isset($content_settings['image_limit']) ? (int) $content_settings['image_limit'] : 4;
        $navigation_method = isset($content_settings['navigation_method']) && trim((string) $content_settings['navigation_method']) ? $content_settings['navigation_method'] : 'dots';
        $style = $content_settings['style'] ?? 'list';

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_gallery([
            'lightbox'          => $lightbox,
            'link_method'       => $link_method,
            'style'             => $style,
            'include_thumbnail' => $include_thumbnail,
            'image_limit'       => $image_limit,
            'thumbnail_status'  => $thumbnail_status,
            'navigation_method' => $navigation_method,
            'autoplay'          => $autoplay,
            'auto_height'       => $auto_height,
            'loop'              => $loop,
        ]);

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-gallery lsdtb-card-gallery">' . $output . '</div>';

        return apply_filters('lsd_template_element_gallery_output', $html, $this, $args);
    }
}

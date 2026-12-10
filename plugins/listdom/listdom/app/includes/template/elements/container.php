<?php

class LSD_Template_Elements_Container extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'container';
        $this->label          = $this->label();
        $this->category       = 'layout';
        $this->template_types = [];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Container', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('container');
    }

    /**
     * Containers act as structural wrappers; no direct frontend output for now.
     *
     * @param array $args
     * @return string
     */
    public function render(array $args = []): string
    {
        $settings          = isset($args['settings']) ? (array) $args['settings'] : [];
        $context           = isset($args['context']) ? (string) $args['context'] : '';
        $content           = isset($args['children']) ? (string) $args['children'] : '';

        ob_start();
        include lsd_template('template-builder/elements/container.php');

        return $this->content(
            ob_get_clean(),
            $this,
            [
                'context' => $context,
                'template_type' => $args['template_type'] ?? '',
                'content'   => $content
            ]
        );
    }
}

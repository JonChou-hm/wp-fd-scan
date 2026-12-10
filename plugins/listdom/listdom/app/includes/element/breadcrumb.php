<?php

class LSD_Element_Breadcrumb extends LSD_Element
{
    public $key = 'breadcrumb';
    public $label;

    public function __construct()
    {
        parent::__construct();

        $this->label = esc_html__('Breadcrumb', 'listdom');
    }

    public function get($icon, $taxonomy)
    {
        ob_start();
        include lsd_template('elements/breadcrumb.php');

        return $this->content(
            ob_get_clean(),
            $this,
            [
                'icon' => $icon,
                'taxonomy' => $taxonomy,
            ]
        );
    }

    protected function general_settings(array $data): string
    {
        return '<div class="lsd-elements-section">
            <div class="lsd-elements-subsection">
                <h4 class="lsd-m-0">' . esc_html__('Navigation', 'listdom') . '</h4>
                <div class="lsd-elements-fields">
                    <div>
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_taxonomy">' . esc_html__('Second Layer', 'listdom') . '</label>
                        ' . LSD_Form::select([
                            'class' => 'lsd-admin-input',
                            'id' => 'lsd_elements_' . esc_attr($this->key) . '_taxonomy',
                            'name' => 'lsd[elements][' . esc_attr($this->key) . '][taxonomy]',
                            'value' => $data['taxonomy'] ?? 'category',
                            'options' => [
                                'listdom-category' => esc_html__('Category', 'listdom'),
                                'listdom-location' => esc_html__('Location', 'listdom'),
                                'listdom-label' => esc_html__('Label', 'listdom'),
                                LSD_Base::TAX_TAG => esc_html__('Tag', 'listdom'),
                                LSD_Base::TAX_FEATURE => esc_html__('Feature', 'listdom'),
                            ],
                        ]) . '
                    </div>
                    <div>
                        <label class="lsd-fields-label-tiny" for="lsd_elements_' . esc_attr($this->key) . '_icon">' . esc_html__('Show Home Icon', 'listdom') . '</label>
                        ' . LSD_Form::switcher([
                            'id' => 'lsd_elements_' . esc_attr($this->key) . '_icon',
                            'name' => 'lsd[elements][' . esc_attr($this->key) . '][icon]',
                            'value' => $data['icon'] ?? 1,
                        ]) . '
                    </div>
                </div>
            </div>
        </div>';
    }
}

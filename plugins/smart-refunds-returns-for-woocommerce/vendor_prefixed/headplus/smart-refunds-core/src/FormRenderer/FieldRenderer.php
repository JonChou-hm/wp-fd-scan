<?php

namespace SrwVendor\Core\FormRenderer;

use SrwVendor\Forms\Resolver\DefaultFormFieldResolver;
use SrwVendor\Persistence\Adapter\WordPress\WordpressOptionsContainer;
use SrwVendor\View\Renderer\Renderer;
use SrwVendor\View\Renderer\SimplePhpRenderer;
use SrwVendor\View\Resolver\ChainResolver;
use SrwVendor\View\Resolver\DirResolver;
use SrwVendor\Core\Helpers\FormBuilder;
use SrwVendor\Core\Settings\Tabs\RefundOrderTab;
class FieldRenderer {
    const FIELD_PREFIX = 'wpsp_srw_form';

    /**
     * @var WordpressOptionsContainer
     */
    private $settings;

    public function __construct() {
        $this->settings = new WordpressOptionsContainer(RefundOrderTab::SETTING_PREFIX);
    }

    /**
     * @return Renderer
     */
    private function get_renderer() : Renderer {
        $chain = new ChainResolver();
        $resolver_list = (array) apply_filters( 'fr/core/form_builder', [new DirResolver(trailingslashit( __DIR__ ) . 'Views'), new DefaultFormFieldResolver()] );
        foreach ( $resolver_list as $resolver ) {
            $chain->appendResolver( $resolver );
        }
        return new SimplePhpRenderer($chain);
    }

    /**
     * @param array<string,mixed> $values      Existing answers, keyed by field name.
     *                                         Used on the order screen so staff can
     *                                         correct or record a request.
     * @param bool                $skip_uploads Upload fields are left out of the admin
     *                                          form: the save goes through a serialised
     *                                          AJAX post, which cannot carry files.
     *
     * @return string
     */
    public function output( array $values = [], bool $skip_uploads = \false ) : string {
        $fields = $this->settings->get_fallback( 'form_builder', [] );
        $fields = ( is_array( $fields ) ? FormBuilder::get_supported_fields( $fields ) : [] );
        $field_factory = new FieldFactory($this->get_renderer());
        $output_fields = '';
        if ( is_array( $fields ) && !empty( $fields ) ) {
            foreach ( $fields as $name => $field ) {
                $field['name'] = $name;
                $data = FormBuilder::parse_field_args( $field );
                if ( $skip_uploads && 'upload' === $data['type'] ) {
                    continue;
                }
                if ( isset( $values[$name] ) ) {
                    $data['value'] = $values[$name];
                }
                if ( (int) $data['enable'] === 1 ) {
                    $output_fields .= $field_factory->get_field( $data['type'], $data );
                }
            }
        }
        //phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
        return (string) apply_filters(
            'wpsp_srw/form-builder/front/form-output',
            $output_fields,
            $fields,
            $field_factory
        );
    }

}

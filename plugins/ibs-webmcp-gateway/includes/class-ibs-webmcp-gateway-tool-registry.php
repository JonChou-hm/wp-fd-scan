<?php

if (! defined('ABSPATH')) {
    exit;
}
if (! class_exists('Ibs_Webmcp_Gateway_Tool_Registry')) {

    class Ibs_Webmcp_Gateway_Tool_Registry
    {
        private static $instance = null;

        private $ibs_Webmcp_Gateway_Tools = [];

        private $tools = [];

        public static function instance()
        {

            if (self::$instance === null) {
                self::$instance = new self();
            }

            return self::$instance;

        }

        public function register($ibs_webmcp_gateway_tool_id, $args)
        {

            $ibs_webmcp_gateway_tool_id = sanitize_key($ibs_webmcp_gateway_tool_id);

            if (empty($ibs_webmcp_gateway_tool_id)) {

                Ibs_Webmcp_Gateway_Logger::log(
                    'Tool registration failed. Invalid tool ID.',
                    'ERROR'
                );

                return false;
            }

            if (isset($this->tools[ $ibs_webmcp_gateway_tool_id ])) {
                return false;
            }

            if (empty($args['callback']) || ! is_callable($args['callback'])) {

                Ibs_Webmcp_Gateway_Logger::log(
                    'Tool registration failed. Invalid callback: ' . $ibs_webmcp_gateway_tool_id,
                    'ERROR'
                );

                return false;
            }

            if (empty($args['description'])) {

                Ibs_Webmcp_Gateway_Logger::log(
                    'Tool registration failed. Missing description: ' . $ibs_webmcp_gateway_tool_id,
                    'ERROR'
                );

                return false;
            }

            $args['description'] = sanitize_text_field($args['description']);

            // Store optional integration source metadata.
            if (!empty($args['source_plugin'])) {
                $args['source_plugin'] = sanitize_key($args['source_plugin']);
            }

            if (!empty($args['source_label'])) {
                $args['source_label'] = sanitize_text_field($args['source_label']);
            }

            if (empty($args['inputSchema'])) {
                $args['inputSchema'] = [];
            }

            $this->tools[ $ibs_webmcp_gateway_tool_id ] = $args;


            if (get_transient('ibs_webmcp_gateway_tools_cache')) {
                delete_transient('ibs_webmcp_gateway_tools_cache');
            }

            return true;
        }

        public function get_tools()
        {

            return $this->tools;

        }

        public function get_tool($ibs_webmcp_gateway_tool_id)
        {

            $ibs_webmcp_gateway_tool_id = sanitize_key($ibs_webmcp_gateway_tool_id);

            if (isset($this->tools[ $ibs_webmcp_gateway_tool_id ])) {
                return $this->tools[ $ibs_webmcp_gateway_tool_id ];
            }

            return null;

        }

        public function execute($ibs_webmcp_gateway_tool_id, $params = [])
        {

            $ibs_webmcp_gateway_tool_id = sanitize_key($ibs_webmcp_gateway_tool_id);

            $ibs_webmcp_gateway_tool = $this->get_tool($ibs_webmcp_gateway_tool_id);

            if (! $ibs_webmcp_gateway_tool) {

                return [
                    'error' => 'Tool not found'
                ];
            }

            if (empty($ibs_webmcp_gateway_tool['callback']) || ! is_callable($ibs_webmcp_gateway_tool['callback'])) {

                return [
                    'error' => 'Tool has no callback'
                ];
            }

            // Validate parameter structure.
            if (!is_array($params)) {
                return [
                    'success' => false,
                    'error'   => 'Tool parameters must be an object.',
                    'code'    => 'ibs_webmcp_invalid_custom_tool_params',
                ];
            }

            // Retrieve the registered JSON input schema.
            $schema = $ibs_webmcp_gateway_tool['inputSchema'] ?? [];

            if (is_object($schema)) {
                $schema = (array) $schema;
            }

            // Do not execute tools with parameters but no declared schema.
            if (empty($schema) && !empty($params)) {
                return [
                    'success' => false,
                    'error'   => 'This custom tool has no parameter schema.',
                    'code'    => 'ibs_webmcp_missing_custom_tool_schema',
                ];
            }

            // Validate against WordPress REST API schema.
            if (!empty($schema)) {

                if (!function_exists('rest_validate_value_from_schema')) {
                    return [
                        'success' => false,
                        'error'   => 'Schema validation is unavailable.',
                        'code'    => 'ibs_webmcp_schema_validation_unavailable',
                    ];
                }

                $validation = rest_validate_value_from_schema(
                    $params,
                    $schema,
                    'params'
                );

                if (is_wp_error($validation)) {
                    return [
                        'success' => false,
                        'error'   => 'Invalid parameters for this custom tool.',
                        'code'    => 'ibs_webmcp_invalid_custom_tool_params',
                    ];
                }
            }

            // Execute only after successful validation.
            return call_user_func(
                $ibs_webmcp_gateway_tool['callback'],
                $params
            );
        }

    }

}

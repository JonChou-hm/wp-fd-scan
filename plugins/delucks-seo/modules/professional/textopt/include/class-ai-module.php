<?php

class DPC_AI_Module
{

    private $dpc;
    private $settings;
    private $open_ai_api_key;
    private $open_ai_model;
    private $max_tokens;
    private $is_enabled;
    private $plugin_url;
    private $plugin_path;
    private $textopt_module;

    public function __construct($dpc, $textopt_module = null)
    {
        $this->dpc = $dpc;
        $this->textopt_module = $textopt_module;
        // Get settings from metadata module directly.
        $metadata_settings = $this->dpc->getModuleSettings('basic_metadata');
        $this->open_ai_api_key = $metadata_settings['dpc_open_ai_key'] ?? null;
        $this->open_ai_model = $metadata_settings['dpc_content_editor_ai'] ?? 'gpt-5.2';
        $this->max_tokens = !empty($metadata_settings['max_tokens']) ? (int)$metadata_settings['max_tokens'] : 1000;


        // Check if AI is enabled (default to true if key exists).
        $this->is_enabled = !empty($this->open_ai_api_key);

        // Get plugin URL and path.
        $this->plugin_url = plugins_url('', __FILE__);
        $this->plugin_path = plugin_dir_path(__FILE__);

        $this->init();
    }

    private function init()
    {
        // Enqueue scripts.
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('elementor/editor/before_enqueue_scripts', [$this, 'enqueue_elementor_scripts']);

        // Getlast token usage.
        add_action('wp_ajax_dpc_ai_get_last_tokens', [$this, 'ajax_get_last_tokens']);
    }

    public function enqueue_scripts()
    {
        // Only load on post edit pages.
        $screen = get_current_screen();

        if (!$screen || !in_array($screen->base, ['post', 'post-new'])) {
            return;
        }

        // Check API key status
        if (empty($this->open_ai_api_key)) {
            return;
        }

        // Get the correct asset paths.
        // Since this file is in /include/, we need to go up one level.
        $plugin_base_url = dirname(plugin_dir_url(__FILE__)); // Go up from /include/ to module root.
        $plugin_base_path = dirname(plugin_dir_path(__FILE__));

        // Gutenberg integration.
        wp_enqueue_script(
            'dpc-ai-gutenberg',
            $plugin_base_url . '/assets/js/gutenberg-integration.js',
            ['wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'wp-data', 'wp-plugins', 'wp-i18n', 'wp-compose'],
            DPC_VERSION,
            true
        );

        wp_enqueue_style(
            'dpc-ai-gutenberg',
            $plugin_base_url . '/assets/css/ai-gutenberg.css',
            [],
            DPC_VERSION
        );

        // Localize script.
        $this->localize_gutenberg_script();
    }

    private function localize_gutenberg_script()
    {
        wp_localize_script('dpc-ai-gutenberg', 'dpc_ai_settings', [
            'i18n' => $this->get_i18n_strings(),
            'api_key' => !empty($this->open_ai_api_key),
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('dpc_ai_generate_text'),
            'selected_model' => $this->open_ai_model,
            'debug' => true,
        ]);
    }

    public function enqueue_elementor_scripts()
    {
        // Get the correct path for Elementor.
        $plugin_base_url = dirname(plugin_dir_url(__FILE__));

        // Check if Elementor is loaded.
        if (!defined('ELEMENTOR_VERSION')) {
            return;
        }

        // Check if we're in Elementor editor.
        global $pagenow;
        $is_elementor_editor = ($pagenow === 'post.php' || $pagenow === 'post-new.php') &&
            isset($_GET['action']) && $_GET['action'] === 'elementor';

        if (!$is_elementor_editor) {
            return;
        }

        // Check if JS file exists.
        $js_file = dirname(plugin_dir_path(__FILE__)) . '/assets/js/elementor-integration.js';
        if (!file_exists($js_file)) {
            return;
        }

        wp_enqueue_script(
            'dpc-ai-elementor',
            $plugin_base_url . '/assets/js/elementor-integration.js',
            ['jquery', 'elementor-editor'],
            DPC_VERSION,
            true
        );

        // Localize elementor script.
        $this->localize_elementor_script();
    }

    private function localize_elementor_script()
    {
        // Get the nonce and settings.
        $nonce = wp_create_nonce('dpc_ai_generate_text');

        // Localize with debug info.
        wp_localize_script('dpc-ai-elementor', 'dpc_ai_settings', [
            'i18n' => $this->get_i18n_strings(),
            'api_key' => !empty($this->open_ai_api_key),
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => $nonce,
            'selected_model' => $this->open_ai_model,
            'debug' => true,
            'debug_info' => [
                'script_loaded' => true,
                'localization_time' => current_time('mysql'),
                'user_id' => get_current_user_id(),
            ]
        ]);
    }

    public function add_elementor_fallback_script()
    {
        // Only add fallback if we're in Elementor editor.
        if (!isset($_GET['action']) || $_GET['action'] !== 'elementor') {
            return;
        }

?>
        <script type="text/javascript">
            /* Fallback for Elementor if localization fails. */
            if (typeof window.dpc_ai_settings === 'undefined') {
                console.warn('DPC AI: Localization failed, creating fallback settings');
                window.dpc_ai_settings = <?php echo json_encode([
                                                'i18n' => $this->get_i18n_strings(),
                                                'api_key' => !empty($this->open_ai_api_key),
                                                'ajax_url' => admin_url('admin-ajax.php'),
                                                'nonce' => wp_create_nonce('dpc_ai_generate_text'),
                                                'selected_model' => $this->open_ai_model,
                                                'debug' => true,
                                            ]); ?>;

            }
        </script>
<?php
    }

    public function generate_text($prompt, $mode = 'generate', $selectedText = '')
    {
        if (empty($this->open_ai_api_key)) {
            throw new Exception('OpenAI API key not configured');
        }

        // Prepare the full prompt based on mode.
        $full_prompt = $this->prepare_prompt($prompt, $mode, $selectedText);

        // Call OpenAI API.
        $response = $this->call_openai_api($full_prompt, $this->open_ai_model);

        if (is_wp_error($response)) {
            $friendly = $this->get_curl_friendly_message( $response->get_error_message() );
            throw new Exception( $friendly['message'] );
        }

        $result = $response['content'];
        $usage  = $response['usage'];

        // Return generated text, usage, and any warnings.
        return [
            'text' => $result,
            'usage' => $usage,
            'finish_reason' => $response['finish_reason'] ?? '',
            'warning' => $response['warning'] ?? '',
        ];
    }

    private function prepare_prompt($prompt, $mode, $selectedText = '')
    {
        $modes = [
            'generate' => 'Generate content about: ',
            'rewrite' => 'Rewrite this text: ' . $selectedText . "\n\nImprove it while keeping the meaning: ",
            'expand' => 'Expand on this text: ' . $selectedText . "\n\nAdd more detail: ",
            'shorten' => 'Shorten this text: ' . $selectedText . "\n\nMake it more concise: ",
            'rephrase' => 'Rephrase this text: ' . $selectedText . "\n\nSay it differently: ",
        ];

        $prefix = isset($modes[$mode]) ? $modes[$mode] : '';

        return $prefix . $prompt;
    }

    private function call_openai_api($prompt, $model)
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->open_ai_api_key,
            'Content-Type' => 'application/json',
        ];

        // Proactive Routing: GPT-5 Family vs Legacy
        // Guide: If model is GPT-5 family -> /v1/responses
        // Guide: If model is GPT-3.5/4 -> /v1/chat/completions
        
        if (strpos($model, 'gpt-5') === 0) {
            $endpoint = 'https://api.openai.com/v1/responses';
            $payload_args = [
                'model' => $model,
                'input' => $prompt,
            ];
        } else {
            // Legacy / Standard Chat (GPT-3.5, GPT-4, o1)
            $endpoint = 'https://api.openai.com/v1/chat/completions';
            $payload_args = [
                'model' => $model,
                'messages' => [
                     [
                        'role' => 'system',
                        'content' => 'You are a helpful writing assistant for WordPress content creation.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ]
            ];

            // Specific settings for o1 models
            $trimmed_model = trim($model);
            if (strpos($trimmed_model, 'o1-') === 0 || $trimmed_model === 'o1') {
                $payload_args['max_completion_tokens'] = $this->max_tokens;
                $payload_args['temperature'] = 1; 
            } else {
                $payload_args['max_tokens'] = $this->max_tokens;
                $payload_args['temperature'] = 0.7;
            }
        }

        $response = wp_remote_post($endpoint, [
            'headers' => $headers,
            'body' => json_encode($payload_args),
            'timeout' => 300,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status_code !== 200) {
             $error_message = isset($data['error']['message']) ? $data['error']['message'] : 'OpenAI API error';
            return new WP_Error('openai_error', $error_message, ['status' => $status_code]);
        }

        // Parse Output
        $content = '';
        $finish_reason = '';

        if (strpos($model, 'gpt-5') === 0) {
             // GPT-5 parsing rules: Iteratively search for message content
             $content = '';
             
             // Check 'output' array for message type
             if (!empty($data['output']) && is_array($data['output'])) {
                 foreach ($data['output'] as $item) {
                     if (isset($item['type']) && $item['type'] === 'message' && !empty($item['content']) && is_array($item['content'])) {
                         foreach ($item['content'] as $contentItem) {
                             if (isset($contentItem['text']) && is_string($contentItem['text'])) {
                                 $content .= $contentItem['text'];
                             }
                         }
                     }
                     // Fallback: check for top-level text/content in array items if structure varies
                     if (empty($content) && isset($item['text']) && is_string($item['text'])) {
                         $content = $item['text'];
                     }
                 }
             }
             
             // Fallback to top-level fields if array parsing failed
             if (empty($content)) {
                 if (isset($data['output_text']) && is_string($data['output_text'])) {
                     $content = $data['output_text'];
                 } elseif (isset($data['text']) && is_string($data['text'])) {
                     $content = $data['text'];
                 }
             }

             // Ensure content is a string before trim
             if (is_string($content)) {
                 $content = trim($content);
             } else {
                 $content = '';
             }
             
             // Debug logging only if content is STILL empty (to avoid log spam on success)
             // Debug logging removed
        } else {
             // Legacy parsing rules: read output from response.choices[0].message.content
             $content = trim($data['choices'][0]['message']['content'] ?? '');
             $finish_reason = $data['choices'][0]['finish_reason'] ?? '';
        }

        if (empty($content)) {
            return new WP_Error('no_content', __('No content generated', 'delucks-seo'), ['status' => 400]);
        }

        // error_log("OpenAI API full usage data: " . print_r($data['usage'] ?? 'NO USAGE FIELD', true));

        $usage_raw = $data['usage'] ?? [];
        $response_data = [
            'content' => $content,
            'usage'   => [
                'prompt_tokens'     => $usage_raw['prompt_tokens'] ?? $usage_raw['input_tokens'] ?? 0,
                'completion_tokens' => $usage_raw['completion_tokens'] ?? $usage_raw['output_tokens'] ?? 0,
                'total_tokens'      => $usage_raw['total_tokens'] ?? 0,
            ],
            'finish_reason' => $finish_reason,
        ];

        if ($finish_reason === 'length') {
            $response_data['warning'] = __('Content generated partially due to token limits. Please increase limits or shorten prompt.', 'delucks-seo');
        }

        return $response_data;
    }

    /**
     * Return the last token usage for the current user.
     */
    public function ajax_get_last_tokens()
    {
        check_ajax_referer('dpc_ai_generate_text', 'nonce');

        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error('No user found');
        }

        // Check if the professional_textopt module exists and has get_last_history method.
        if ($this->textopt_module && method_exists($this->textopt_module, 'get_last_history')) {
            $last_entry = $this->textopt_module->get_last_history($user_id);

            if ($last_entry) {
                wp_send_json_success([
                    'prompt_tokens'     => $last_entry['prompt_tokens'] ?? 0,
                    'completion_tokens' => $last_entry['completion_tokens'] ?? 0,
                    'total_tokens'      => $last_entry['total_tokens'] ?? 0,
                ]);
            }
        }

        // Default response if no history found.
        wp_send_json_success([
            'prompt_tokens'     => 0,
            'completion_tokens' => 0,
            'total_tokens'      => 0,
        ]);
    }

    private function get_i18n_strings()
    {
        return [
            'ai_generation' => __('Delucks SEO AI Text Generation', 'delucks-seo'),
            'action' => __('Action', 'delucks-seo'),
            'generate' => __('Generate', 'delucks-seo'),
            'rewrite' => __('Rewrite', 'delucks-seo'),
            'expand' => __('Expand', 'delucks-seo'),
            'shorten' => __('Shorten', 'delucks-seo'),
            'rephrase' => __('Rephrase', 'delucks-seo'),
            'prompt' => __('Prompt', 'delucks-seo'),
            'prompt_placeholder' => __('Describe what you want to generate...', 'delucks-seo'),
            'selected_text_context' => __('Selected text will be used as context', 'delucks-seo'),
            'generate_text' => __('Generate Text', 'delucks-seo'),
            'generating' => __('Generating...', 'delucks-seo'),
            'generated_text' => __('Generated Text', 'delucks-seo'),
            'rewritten_text' => __('Rewritten Text', 'delucks-seo'),
            'expanded_text' => __('Expanded Text', 'delucks-seo'),
            'shortened_text' => __('Shortened Text', 'delucks-seo'),
            'rephrased_text' => __('Rephrased Text', 'delucks-seo'),
            'copy' => __('Copy', 'delucks-seo'),
            'replace_selection' => __('Replace Selection', 'delucks-seo'),
            'insert_below' => __('Insert Below', 'delucks-seo'),
            'enter_prompt' => __('Please enter a prompt', 'delucks-seo'),
            'generation_failed' => __('Generation failed', 'delucks-seo'),
            'api_error' => __('API error. Please check your API key.', 'delucks-seo'),
            'copied' => __('Copied to clipboard!', 'delucks-seo'),
            'no_api_key' => __('Please configure OpenAI API key in settings.', 'delucks-seo'),
            'text_generated_success' => __('Text generated successfully', 'delucks-seo'),
        ];
    }

	/**
	 * Map a raw cURL / WP_HTTP error message to a friendly, user-facing description.
	 *
	 * @param string $raw_message The raw error message from WP_Error::get_error_message().
	 * @return array { message: string, type: string }
	 */
	private function get_curl_friendly_message( $raw_message ) {

		$code = 0;
		if ( preg_match( '/cURL error (\d+):/i', $raw_message, $m ) ) {
			$code = (int) $m[1];
		}

		$messages = array(
			// URL / Protocol
			1  => array( __( 'Unsupported protocol. The OpenAI endpoint URL may be misconfigured.', 'delucks-seo' ), 'config_error' ),
			2  => array( __( 'Failed to initialise cURL. This is a server-side issue — please contact your host.', 'delucks-seo' ), 'server_error' ),
			3  => array( __( 'The OpenAI API URL is malformed. Please check plugin settings.', 'delucks-seo' ), 'config_error' ),
			4  => array( __( 'A feature required to reach OpenAI is not supported by this server\'s cURL build.', 'delucks-seo' ), 'server_error' ),
			5  => array( __( 'Could not resolve the proxy server. Check your server\'s proxy configuration.', 'delucks-seo' ), 'network_error' ),
			// DNS / Connection
			6  => array( __( 'Could not connect to OpenAI — the hostname could not be resolved. Please check your internet connection.', 'delucks-seo' ), 'no_connection_error' ),
			7  => array( __( 'Could not connect to OpenAI. The server was unable to reach api.openai.com — please check your internet connection or firewall.', 'delucks-seo' ), 'no_connection_error' ),
			9  => array( __( 'Access to the OpenAI API was denied by the server. Check your API key and account status.', 'delucks-seo' ), 'auth_error' ),
			// Data transfer
			18 => array( __( 'The response from OpenAI was incomplete (partial transfer). Please try again.', 'delucks-seo' ), 'transfer_error' ),
			23 => array( __( 'A server-side write error occurred while receiving the OpenAI response. Please try again.', 'delucks-seo' ), 'server_error' ),
			26 => array( __( 'A read error occurred while sending your request to OpenAI. Please try again.', 'delucks-seo' ), 'transfer_error' ),
			27 => array( __( 'The server ran out of memory while processing the OpenAI response. Please try again.', 'delucks-seo' ), 'server_error' ),
			// Timeout
			28 => array( __( 'The request to OpenAI timed out — the server may be under high load. Please try again in a moment.', 'delucks-seo' ), 'timeout_error' ),
			// Redirect / HTTP
			22 => array( __( 'OpenAI returned an HTTP error. This may be a temporary issue — please try again.', 'delucks-seo' ), 'api_error' ),
			47 => array( __( 'Too many redirects detected when connecting to OpenAI. This may indicate a network configuration issue.', 'delucks-seo' ), 'network_error' ),
			// SSL / TLS
			35 => array( __( 'An SSL/TLS handshake error occurred. Your server\'s SSL configuration may be outdated.', 'delucks-seo' ), 'ssl_error' ),
			51 => array( __( 'OpenAI\'s SSL certificate could not be verified. Your server\'s CA bundle may be outdated.', 'delucks-seo' ), 'ssl_error' ),
			52 => array( __( 'OpenAI returned an empty response. This may be a temporary server issue — please try again.', 'delucks-seo' ), 'api_error' ),
			53 => array( __( 'No SSL/TLS engine was found on this server. Please contact your host.', 'delucks-seo' ), 'server_error' ),
			54 => array( __( 'Could not set the SSL/TLS engine as default. Please contact your host.', 'delucks-seo' ), 'server_error' ),
			56 => array( __( 'The connection to OpenAI was reset or interrupted while receiving data. Please try again.', 'delucks-seo' ), 'transfer_error' ),
			58 => array( __( 'A local SSL certificate problem was detected. Please contact your host to check the server\'s SSL setup.', 'delucks-seo' ), 'ssl_error' ),
			59 => array( __( 'The requested SSL cipher is not available on this server. Please contact your host.', 'delucks-seo' ), 'ssl_error' ),
			60 => array( __( 'OpenAI\'s SSL certificate could not be verified — the CA certificate may be missing. Please contact your host.', 'delucks-seo' ), 'ssl_error' ),
			77 => array( __( 'The SSL CA certificate file could not be read on this server. Please contact your host.', 'delucks-seo' ), 'ssl_error' ),
			80 => array( __( 'SSL shutdown failed. This is likely a temporary network issue — please try again.', 'delucks-seo' ), 'ssl_error' ),
			// Proxy / HTTP/3
			97 => array( __( 'An HTTP/3 or QUIC error occurred connecting to OpenAI. Please try again, or contact your host.', 'delucks-seo' ), 'network_error' ),
		);

		if ( $code > 0 && isset( $messages[ $code ] ) ) {
			return array( 'message' => $messages[ $code ][0], 'type' => $messages[ $code ][1] );
		}

		return array(
			'message' => sprintf( __( 'Could not reach OpenAI: %s', 'delucks-seo' ), $raw_message ),
			'type'    => 'connection_error',
		);
	}
}

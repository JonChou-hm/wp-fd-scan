<?php
/**
 * 服务商抽象。
 *
 * 设计上必须支持"用户自带 key"（BYO key）：插件作者不经手任何图片和密钥，
 * 图片从用户的 WordPress 直接发到用户配置的服务商。这样插件作者就不是 GDPR 意义上的
 * 数据处理者，也不需要服务器和计费系统。
 *
 * 这里实现的是 OpenAI 兼容协议，一套代码可以覆盖 OpenAI、DashScope 兼容模式、
 * 以及大多数国内外兼容网关。
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Provider_Error extends \Exception {}

class Provider {

	/** @var string */
	private $endpoint;
	/** @var string */
	private $api_key;
	/** @var string */
	private $model;
	/** @var int */
	private $max_retries;

	/** 累计用量，用于成本统计。 */
	public $calls            = 0;
	public $prompt_tokens    = 0;
	public $completion_tokens = 0;

	public function __construct( $endpoint, $api_key, $model, $max_retries = 3 ) {
		$this->endpoint    = $endpoint;
		$this->api_key     = $api_key;
		$this->model       = $model;
		$this->max_retries = $max_retries;
	}

	public function model() {
		return $this->model;
	}

	/**
	 * 发一次多模态请求。
	 *
	 * @param string $prompt   提示词。
	 * @param string $daltmend_url data:image/jpeg;base64,... 形式的内联图片。
	 * @param float  $temperature 采样温度。
	 * @return string 模型输出的文本。
	 */
	public function chat( $prompt, $daltmend_url, $temperature = 0.2 ) {
		$body = array(
			'model'       => $this->model,
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type'      => 'image_url',
							'image_url' => array( 'url' => $daltmend_url ),
						),
						array(
							'type' => 'text',
							'text' => $prompt,
						),
					),
				),
			),
			'max_tokens'  => 400,
			'temperature' => $temperature,
		);

		$last = '';
		for ( $attempt = 0; $attempt < $this->max_retries; $attempt++ ) {
			if ( $attempt > 0 ) {
				sleep( 2 * $attempt );   // 退避：实测网关会偶发 404
			}
			$response = wp_remote_post(
				$this->endpoint,
				array(
					'timeout' => 120,
					'headers' => array(
						'Authorization' => 'Bearer ' . $this->api_key,
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode( $body ),
				)
			);

			if ( is_wp_error( $response ) ) {
				$last = $response->get_error_message();
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$raw  = wp_remote_retrieve_body( $response );
			if ( 200 !== $code ) {
				$last = "HTTP $code: " . mb_substr( $raw, 0, 200 );
				continue;
			}
			$data = json_decode( $raw, true );
			if ( ! isset( $data['choices'][0]['message']['content'] ) ) {
				$last = '响应结构异常：' . mb_substr( $raw, 0, 200 );
				continue;
			}
			$this->calls++;
			$usage = $data['usage'] ?? array();
			$this->prompt_tokens     += (int) ( $usage['prompt_tokens'] ?? 0 );
			$this->completion_tokens += (int) ( $usage['completion_tokens'] ?? 0 );
			return trim( $data['choices'][0]['message']['content'] );
		}

		throw new Provider_Error( "调用失败（重试 {$this->max_retries} 次）：$last" );
	}

	/**
	 * 把本地图片读成 data URL。
	 *
	 * 生产环境传的是 WordPress 的 large 尺寸缩略图而不是原图：实测 760px 宽足够，
	 * 图内文字、图表数值、装饰性判定都准确，而输入 token 是成本的大头。
	 */
	public static function daltmend_url( $path ) {
		if ( ! is_readable( $path ) ) {
			throw new Provider_Error( "图片不可读：$path" );
		}
		$mime = 'image/jpeg';
		$info = @getimagesize( $path );
		if ( $info && ! empty( $info['mime'] ) ) {
			$mime = $info['mime'];
		}
		return 'data:' . $mime . ';base64,' . base64_encode( file_get_contents( $path ) );
	}
}

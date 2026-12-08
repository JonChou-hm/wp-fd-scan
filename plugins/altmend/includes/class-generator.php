<?php
/**
 * 生成器：编排分类、生成、护栏三段。
 *
 * 注意这里是**两次**模型调用：
 *   1. 分类（temperature 0）—— 实测把分类和生成混在一个提示词里，判定会随别处措辞漂移，
 *      同一张大理石纹理在 v1 是 4/5、v2 是 5/5、v3 是 0/5。拆开并固定 temperature=0 后稳定 5/5。
 *   2. 生成（temperature 0.2）
 *
 * 另外一条硬规则：装饰性判定永远置 needs_human，必须人工确认。
 * 因为"这张图该不该留空 alt"取决于它在页面里的用途，模型无从判断。
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Generator {

	/** @var Provider */
	private $provider;

	public function __construct( Provider $provider ) {
		$this->provider = $provider;
	}

	/**
	 * 判断一张图是不是纯装饰性。
	 *
	 * @param string $daltmend_url 内联图片。
	 * @return string DECORATIVE 或 CONTENT。
	 */
	public function classify( $daltmend_url ) {
		$raw = strtoupper( $this->provider->chat( Prompt::CLASSIFY, $daltmend_url, 0 ) );
		return ( false !== strpos( $raw, 'DECORATIVE' ) ) ? 'DECORATIVE' : 'CONTENT';
	}

	/**
	 * 完整流程。
	 *
	 * @param string $image_path 本地图片路径。
	 * @param string $image_role 这张图在页面里的角色（只记录，不参与判断）。
	 * @return array 见 prompt_spec.md 的输出契约。
	 */
	public function analyze( $image_path, $image_role = null ) {
		$daltmend_url = Provider::daltmend_url( $image_path );

		if ( 'DECORATIVE' === $this->classify( $daltmend_url ) ) {
			$result                = Guardrails::clean( 'DECORATIVE', 'DECORATIVE' );
			$result['alt']         = '';
			$result['needs_human'] = true;   // 装饰性永远需要人确认
			$result['engine']      = $this->provider->model() . ':' . Prompt::VERSION;
			$result['image_role']  = $image_role;
			return $result;
		}

		$raw    = $this->provider->chat( Prompt::GENERATE, $daltmend_url, 0.2 );
		$result = Guardrails::clean( $raw, 'CONTENT' );

		$result['type']       = 'CONTENT';
		$result['engine']     = $this->provider->model() . ':' . Prompt::VERSION;
		$result['image_role'] = $image_role;
		return $result;
	}
}

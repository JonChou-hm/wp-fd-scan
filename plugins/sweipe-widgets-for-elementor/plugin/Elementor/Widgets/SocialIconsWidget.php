<?php
/**
 * Social Icons Widget
 *
 * Elementor widget for social media icon links.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Icons_Manager;

/**
 * Class SocialIconsWidget
 *
 * Social icons widget for Elementor.
 */
class SocialIconsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-social-icons';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Social Icons', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-social-icons';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'social', 'icons', 'facebook', 'twitter', 'instagram', 'linkedin' );
	}

	/**
	 * Available social platforms.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $platforms = array(
		'facebook'  => array(
			'label' => 'Facebook',
			'color' => '#1877f2',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>',
		),
		'twitter'   => array(
			'label' => 'X (Twitter)',
			'color' => '#000000',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
		),
		'instagram' => array(
			'label' => 'Instagram',
			'color' => '#e4405f',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C8.74 0 8.333.015 7.053.072 5.775.132 4.905.333 4.14.63c-.789.306-1.459.717-2.126 1.384S.935 3.35.63 4.14C.333 4.905.131 5.775.072 7.053.012 8.333 0 8.74 0 12s.015 3.667.072 4.947c.06 1.277.261 2.148.558 2.913.306.788.717 1.459 1.384 2.126.667.666 1.336 1.079 2.126 1.384.766.296 1.636.499 2.913.558C8.333 23.988 8.74 24 12 24s3.667-.015 4.947-.072c1.277-.06 2.148-.262 2.913-.558.788-.306 1.459-.718 2.126-1.384.666-.667 1.079-1.335 1.384-2.126.296-.765.499-1.636.558-2.913.06-1.28.072-1.687.072-4.947s-.015-3.667-.072-4.947c-.06-1.277-.262-2.149-.558-2.913-.306-.789-.718-1.459-1.384-2.126C21.319 1.347 20.651.935 19.86.63c-.765-.297-1.636-.499-2.913-.558C15.667.012 15.26 0 12 0zm0 2.16c3.203 0 3.585.016 4.85.071 1.17.055 1.805.249 2.227.415.562.217.96.477 1.382.896.419.42.679.819.896 1.381.164.422.36 1.057.413 2.227.057 1.266.07 1.646.07 4.85s-.015 3.585-.074 4.85c-.061 1.17-.256 1.805-.421 2.227-.224.562-.479.96-.899 1.382-.419.419-.824.679-1.38.896-.42.164-1.065.36-2.235.413-1.274.057-1.649.07-4.859.07-3.211 0-3.586-.015-4.859-.074-1.171-.061-1.816-.256-2.236-.421-.569-.224-.96-.479-1.379-.899-.421-.419-.69-.824-.9-1.38-.165-.42-.359-1.065-.42-2.235-.045-1.26-.061-1.649-.061-4.844 0-3.196.016-3.586.061-4.861.061-1.17.255-1.814.42-2.234.21-.57.479-.96.9-1.381.419-.419.81-.689 1.379-.898.42-.166 1.051-.361 2.221-.421 1.275-.045 1.65-.06 4.859-.06l.045.03zm0 3.678c-3.405 0-6.162 2.76-6.162 6.162 0 3.405 2.76 6.162 6.162 6.162 3.405 0 6.162-2.76 6.162-6.162 0-3.405-2.757-6.162-6.162-6.162zM12 16c-2.21 0-4-1.79-4-4s1.79-4 4-4 4 1.79 4 4-1.79 4-4 4zm7.846-10.405c0 .795-.646 1.44-1.44 1.44-.795 0-1.44-.646-1.44-1.44 0-.794.646-1.439 1.44-1.439.793-.001 1.44.645 1.44 1.439z"/></svg>',
		),
		'linkedin'  => array(
			'label' => 'LinkedIn',
			'color' => '#0a66c2',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>',
		),
		'youtube'   => array(
			'label' => 'YouTube',
			'color' => '#ff0000',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>',
		),
		'tiktok'    => array(
			'label' => 'TikTok',
			'color' => '#000000',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg>',
		),
		'pinterest' => array(
			'label' => 'Pinterest',
			'color' => '#e60023',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12.017 0C5.396 0 .029 5.367.029 11.987c0 5.079 3.158 9.417 7.618 11.162-.105-.949-.199-2.403.041-3.439.219-.937 1.406-5.957 1.406-5.957s-.359-.72-.359-1.781c0-1.663.967-2.911 2.168-2.911 1.024 0 1.518.769 1.518 1.688 0 1.029-.653 2.567-.992 3.992-.285 1.193.6 2.165 1.775 2.165 2.128 0 3.768-2.245 3.768-5.487 0-2.861-2.063-4.869-5.008-4.869-3.41 0-5.409 2.562-5.409 5.199 0 1.033.394 2.143.889 2.741.099.12.112.225.085.345-.09.375-.293 1.199-.334 1.363-.053.225-.172.271-.401.165-1.495-.69-2.433-2.878-2.433-4.646 0-3.776 2.748-7.252 7.92-7.252 4.158 0 7.392 2.967 7.392 6.923 0 4.135-2.607 7.462-6.233 7.462-1.214 0-2.354-.629-2.758-1.379l-.749 2.848c-.269 1.045-1.004 2.352-1.498 3.146 1.123.345 2.306.535 3.55.535 6.607 0 11.985-5.365 11.985-11.987C23.97 5.39 18.592.026 11.985.026L12.017 0z"/></svg>',
		),
		'github'    => array(
			'label' => 'GitHub',
			'color' => '#181717',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg>',
		),
		'whatsapp'  => array(
			'label' => 'WhatsApp',
			'color' => '#25d366',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>',
		),
		'telegram'  => array(
			'label' => 'Telegram',
			'color' => '#0088cc',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>',
		),
		'reddit'    => array(
			'label' => 'Reddit',
			'color' => '#ff4500',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0zm5.01 4.744c.688 0 1.25.561 1.25 1.249a1.25 1.25 0 0 1-2.498.056l-2.597-.547-.8 3.747c1.824.07 3.48.632 4.674 1.488.308-.309.73-.491 1.207-.491.968 0 1.754.786 1.754 1.754 0 .716-.435 1.333-1.01 1.614a3.111 3.111 0 0 1 .042.52c0 2.694-3.13 4.87-7.004 4.87-3.874 0-7.004-2.176-7.004-4.87 0-.183.015-.366.043-.534A1.748 1.748 0 0 1 4.028 12c0-.968.786-1.754 1.754-1.754.463 0 .898.196 1.207.49 1.207-.883 2.878-1.43 4.744-1.487l.885-4.182a.342.342 0 0 1 .14-.197.35.35 0 0 1 .238-.042l2.906.617a1.214 1.214 0 0 1 1.108-.701zM9.25 12C8.561 12 8 12.562 8 13.25c0 .687.561 1.248 1.25 1.248.687 0 1.248-.561 1.248-1.249 0-.688-.561-1.249-1.249-1.249zm5.5 0c-.687 0-1.248.561-1.248 1.25 0 .687.561 1.248 1.249 1.248.688 0 1.249-.561 1.249-1.249 0-.687-.562-1.249-1.25-1.249zm-5.466 3.99a.327.327 0 0 0-.231.094.33.33 0 0 0 0 .463c.842.842 2.484.913 2.961.913.477 0 2.105-.056 2.961-.913a.361.361 0 0 0 .029-.463.33.33 0 0 0-.464 0c-.547.533-1.684.73-2.512.73-.828 0-1.979-.196-2.512-.73a.326.326 0 0 0-.232-.095z"/></svg>',
		),
		// Round 5 (#136): creative/video/community platforms every agency, studio and
		// community demo asks for. Inline SVG (Simple Icons, 24×24, `currentColor`) — the
		// widget never loads an icon CDN, so a new platform must ship its own path here.
		'behance'   => array(
			'label' => 'Behance',
			'color' => '#1769ff',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M7.799 5.698c.589 0 1.12.051 1.606.156.482.102.897.273 1.243.507.344.235.612.545.804.93.187.386.281.867.281 1.44 0 .62-.141 1.132-.421 1.543-.284.41-.7.75-1.255 1.01.755.217 1.317.6 1.687 1.145.374.55.557 1.203.557 1.971 0 .62-.12 1.157-.359 1.61-.239.45-.564.82-.973 1.104-.409.286-.877.494-1.406.63-.526.13-1.068.196-1.632.196L0 18.918V5.698h7.799zm-.35 5.35c.481 0 .878-.114 1.192-.345.312-.228.463-.603.463-1.119 0-.286-.051-.522-.152-.707a1.113 1.113 0 0 0-.415-.436 1.68 1.68 0 0 0-.597-.216 3.98 3.98 0 0 0-.7-.06H3.291v2.883h4.158zm.225 5.638c.267 0 .521-.026.767-.077.24-.052.455-.14.638-.26.182-.121.331-.283.44-.494.106-.21.16-.482.16-.807 0-.635-.179-1.09-.533-1.36-.354-.273-.822-.407-1.404-.407H3.291v3.404l4.383.001zm8.279-.062c.44.428 1.075.643 1.902.643.593 0 1.104-.148 1.53-.447.427-.297.688-.612.783-.94h2.42c-.387 1.2-.98 2.06-1.784 2.575-.803.518-1.775.775-2.916.775-.79 0-1.503-.128-2.14-.382a4.712 4.712 0 0 1-1.616-1.084 4.83 4.83 0 0 1-1.02-1.68 6.128 6.128 0 0 1-.36-2.148c0-.756.124-1.462.373-2.113a5.09 5.09 0 0 1 1.05-1.686 4.88 4.88 0 0 1 1.622-1.12 5.147 5.147 0 0 1 2.09-.407c.856 0 1.6.166 2.236.497a4.53 4.53 0 0 1 1.564 1.34c.41.56.703 1.2.885 1.917.18.72.243 1.47.19 2.255h-7.128c0 .807.273 1.476.716 1.905zm3.375-5.194c-.35-.383-.936-.59-1.652-.59-.466 0-.855.078-1.164.236-.31.16-.56.354-.748.586-.192.23-.324.475-.4.734a3.32 3.32 0 0 0-.135.694h4.416c-.065-.692-.302-1.278-.317-1.66zM14.51 6.284h5.535v1.35H14.51z"/></svg>',
		),
		'dribbble'  => array(
			'label' => 'Dribbble',
			'color' => '#ea4c89',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 24C5.385 24 0 18.615 0 12S5.385 0 12 0s12 5.385 12 12-5.385 12-12 12zm10.12-10.358c-.35-.11-3.17-.953-6.384-.438 1.34 3.684 1.887 6.684 1.992 7.308 2.3-1.555 3.936-4.02 4.395-6.87zm-6.115 7.808c-.153-.9-.75-4.032-2.19-7.77l-.066.02c-5.79 2.015-7.86 6.025-8.04 6.4 1.73 1.358 3.92 2.166 6.29 2.166 1.42 0 2.77-.29 4-.816zm-11.62-2.58c.232-.4 3.045-5.055 8.332-6.765.135-.045.27-.084.405-.12-.26-.585-.54-1.167-.832-1.74C7.17 11.775 2.206 11.71 1.756 11.7l-.004.312c0 2.633.998 5.037 2.634 6.855zm-2.42-8.955c.46.008 4.683.026 9.477-1.248-1.698-3.018-3.53-5.558-3.8-5.928-2.868 1.35-5.01 3.99-5.676 7.17zM9.6 2.052c.282.38 2.145 2.914 3.822 6 3.645-1.365 5.19-3.44 5.373-3.702-1.81-1.61-4.19-2.586-6.795-2.586-.825 0-1.63.1-2.4.285zm10.335 3.483c-.218.29-1.935 2.493-5.724 4.04.24.49.47.985.68 1.486.08.18.15.36.22.53 3.41-.43 6.8.26 7.14.33-.02-2.42-.88-4.64-2.31-6.38z"/></svg>',
		),
		'vimeo'     => array(
			'label' => 'Vimeo',
			'color' => '#1ab7ea',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M23.977 6.416c-.105 2.338-1.739 5.543-4.894 9.609-3.268 4.247-6.026 6.37-8.29 6.37-1.409 0-2.578-1.294-3.553-3.881L5.322 11.4C4.603 8.816 3.834 7.522 3.01 7.522c-.179 0-.806.378-1.881 1.132L0 7.197a315.065 315.065 0 0 0 3.501-3.128C5.08 2.701 6.266 1.984 7.055 1.91c1.867-.18 3.016 1.1 3.447 3.838.465 2.953.789 4.789.971 5.507.539 2.45 1.131 3.674 1.776 3.674.502 0 1.256-.796 2.265-2.385 1.004-1.589 1.54-2.797 1.612-3.628.144-1.371-.395-2.061-1.614-2.061-.574 0-1.167.121-1.777.391 1.186-3.868 3.434-5.757 6.762-5.637 2.473.06 3.628 1.664 3.493 4.797l-.013.01z"/></svg>',
		),
		'threads'   => array(
			'label' => 'Threads',
			'color' => '#000000',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12.186 24h-.007c-3.581-.024-6.334-1.205-8.184-3.509C2.35 18.44 1.5 15.586 1.472 12.01v-.017c.03-3.579.879-6.43 2.525-8.482C5.845 1.205 8.6.024 12.18 0h.014c2.746.02 5.043.725 6.826 2.098 1.677 1.29 2.858 3.13 3.509 5.467l-2.04.569c-1.104-3.96-3.898-5.984-8.304-6.015-2.91.022-5.11.936-6.54 2.717C4.307 6.504 3.616 8.914 3.589 12c.027 3.086.718 5.496 2.057 7.164 1.43 1.783 3.631 2.698 6.54 2.717 2.623-.02 4.358-.631 5.8-2.045 1.647-1.613 1.618-3.593 1.09-4.798-.31-.71-.873-1.3-1.634-1.75-.192 1.352-.622 2.446-1.284 3.272-.886 1.102-2.14 1.704-3.73 1.79-1.202.065-2.361-.218-3.259-.801-1.063-.689-1.685-1.74-1.752-2.964-.065-1.19.408-2.285 1.33-3.082.88-.76 2.119-1.207 3.583-1.291a13.853 13.853 0 0 1 3.02.142c-.126-.742-.375-1.332-.75-1.757-.513-.586-1.308-.883-2.359-.89h-.029c-.844 0-1.992.232-2.721 1.32L7.734 7.847c.98-1.454 2.568-2.256 4.478-2.256h.044c3.194.02 5.097 1.975 5.287 5.388.108.046.216.094.32.142 1.487.7 2.575 1.761 3.147 3.07.797 1.82.871 4.79-1.548 7.158-1.85 1.81-4.094 2.628-7.277 2.65Zm1.003-11.69c-.242 0-.487.007-.739.021-1.836.103-2.98.946-2.916 2.143.067 1.256 1.452 1.839 2.784 1.767 1.224-.065 2.818-.543 3.086-3.71a10.5 10.5 0 0 0-2.215-.221z"/></svg>',
		),
		'bluesky'   => array(
			'label' => 'Bluesky',
			'color' => '#0285ff',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 10.8c-1.087-2.114-4.046-6.053-6.798-7.995C2.566.944 1.561 1.266.902 1.565.139 1.908 0 3.08 0 3.768c0 .69.378 5.65.624 6.479.815 2.736 3.713 3.66 6.383 3.364.136-.02.275-.039.415-.056-.138.022-.276.04-.415.056-3.912.58-7.387 2.005-2.83 7.078 5.013 5.19 6.87-1.113 7.823-4.308.953 3.195 2.05 9.271 7.733 4.308 4.267-4.308 1.172-6.498-2.74-7.078a8.741 8.741 0 0 1-.415-.056c.14.017.279.036.415.056 2.67.297 5.568-.628 6.383-3.364.246-.828.624-5.79.624-6.478 0-.69-.139-1.861-.902-2.206-.659-.298-1.664-.62-4.3 1.24C16.046 4.748 13.087 8.687 12 10.8Z"/></svg>',
		),
		'mastodon'  => array(
			'label' => 'Mastodon',
			'color' => '#6364ff',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M23.268 5.313c-.35-2.578-2.617-4.61-5.304-5.004C17.51.242 15.792 0 11.813 0h-.03c-3.98 0-4.835.242-5.288.309C3.882.692 1.496 2.518.917 5.127.64 6.412.61 7.837.661 9.143c.074 1.874.088 3.745.26 5.611.118 1.24.325 2.47.62 3.68.55 2.237 2.777 4.098 4.96 4.857 2.336.792 4.849.923 7.256.38.265-.061.527-.132.786-.213.585-.184 1.27-.39 1.774-.753a.057.057 0 0 0 .023-.043v-1.809a.052.052 0 0 0-.02-.041.053.053 0 0 0-.046-.01 20.282 20.282 0 0 1-4.709.545c-2.73 0-3.463-1.284-3.674-1.818a5.593 5.593 0 0 1-.319-1.433.053.053 0 0 1 .066-.054c1.517.363 3.072.546 4.632.546.376 0 .75 0 1.125-.01 1.57-.044 3.224-.124 4.768-.422.038-.008.077-.015.11-.024 2.435-.464 4.753-1.92 4.989-5.604.008-.145.03-1.52.03-1.67.002-.512.167-3.63-.024-5.545zm-3.748 9.195h-2.561V8.29c0-1.309-.55-1.976-1.67-1.976-1.23 0-1.846.79-1.846 2.35v3.403h-2.546V8.663c0-1.56-.617-2.35-1.848-2.35-1.112 0-1.668.668-1.67 1.977v6.218H4.822V8.102c0-1.31.337-2.35 1.011-3.12.696-.77 1.608-1.164 2.74-1.164 1.311 0 2.302.5 2.962 1.498l.638 1.06.638-1.06c.66-.999 1.65-1.498 2.96-1.498 1.13 0 2.043.395 2.74 1.163.675.77 1.012 1.812 1.012 3.121z"/></svg>',
		),
		'discord'   => array(
			'label' => 'Discord',
			'color' => '#5865f2',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M20.317 4.3698a19.7913 19.7913 0 0 0-4.8851-1.5152.0741.0741 0 0 0-.0785.0371c-.211.3753-.4447.8648-.6083 1.2495-1.8447-.2762-3.68-.2762-5.4868 0-.1636-.3933-.4058-.8742-.6177-1.2495a.077.077 0 0 0-.0785-.037 19.7363 19.7363 0 0 0-4.8852 1.515.0699.0699 0 0 0-.0321.0277C.5334 9.0458-.319 13.5799.0992 18.0578a.0824.0824 0 0 0 .0312.0561c2.0528 1.5076 4.0413 2.4228 5.9929 3.0294a.0777.0777 0 0 0 .0842-.0276c.4616-.6304.8731-1.2952 1.226-1.9942a.076.076 0 0 0-.0416-.1057c-.6528-.2476-1.2743-.5495-1.8722-.8923a.077.077 0 0 1-.0076-.1277c.1258-.0943.2517-.1923.3718-.2914a.0743.0743 0 0 1 .0776-.0105c3.9278 1.7933 8.18 1.7933 12.0614 0a.0739.0739 0 0 1 .0785.0095c.1202.099.246.1981.3728.2924a.077.077 0 0 1-.0066.1276 12.2986 12.2986 0 0 1-1.873.8914.0766.0766 0 0 0-.0407.1067c.3604.698.7719 1.3628 1.225 1.9932a.076.076 0 0 0 .0842.0286c1.961-.6067 3.9495-1.5219 6.0023-3.0294a.077.077 0 0 0 .0313-.0552c.5004-5.177-.8382-9.6739-3.5485-13.6604a.061.061 0 0 0-.0312-.0286zM8.02 15.3312c-1.1825 0-2.1569-1.0857-2.1569-2.419 0-1.3332.9555-2.4189 2.157-2.4189 1.2108 0 2.1757 1.0952 2.1568 2.419 0 1.3332-.9555 2.4189-2.1569 2.4189zm7.9748 0c-1.1825 0-2.1569-1.0857-2.1569-2.419 0-1.3332.9554-2.4189 2.1569-2.4189 1.2108 0 2.1757 1.0952 2.1568 2.419 0 1.3332-.946 2.4189-2.1568 2.4189Z"/></svg>',
		),
		'snapchat'  => array(
			'label' => 'Snapchat',
			'color' => '#111111', // brand yellow #fffc00 is unreadable as ink; see social-icons.css
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12.206.793c.99 0 4.347.276 5.93 3.821.529 1.193.403 3.219.299 4.847l-.003.06c-.012.18-.022.345-.03.51.075.045.203.09.401.09.3-.016.659-.12 1.033-.301.165-.088.344-.104.464-.104.182 0 .359.029.509.09.45.149.734.479.734.838.015.449-.39.839-1.213 1.168-.089.029-.209.075-.344.119-.45.135-1.139.36-1.333.81-.09.225-.061.524.12.868l.015.015c.06.136 1.526 3.475 4.791 4.014.255.044.435.27.42.509 0 .075-.015.149-.045.225-.24.569-1.273.988-3.146 1.271-.059.091-.12.375-.164.57-.045.194-.09.42-.15.653-.075.284-.285.464-.598.464h-.03c-.135 0-.316-.03-.539-.077-.345-.074-.778-.135-1.316-.135-.316 0-.645.03-.975.075-.645.104-1.213.51-1.858.981-.929.674-1.978 1.427-3.577 1.427-.07 0-.14-.006-.204-.008-.088.002-.174.008-.24.008-1.6 0-2.648-.752-3.578-1.427-.645-.463-1.213-.868-1.858-.981a6.635 6.635 0 0 0-.975-.075c-.539 0-.972.061-1.317.135-.223.045-.404.075-.539.075-.313 0-.523-.18-.598-.464-.06-.232-.105-.457-.15-.652-.045-.194-.105-.479-.164-.57-1.874-.284-2.907-.703-3.147-1.271a.735.735 0 0 1-.045-.225.481.481 0 0 1 .42-.509c3.265-.539 4.731-3.878 4.791-4.014l.015-.015c.181-.344.21-.643.12-.868-.194-.45-.883-.675-1.333-.81-.135-.044-.255-.09-.344-.119-1.049-.42-1.213-.899-1.153-1.243.09-.464.629-.809 1.093-.809.135 0 .255.029.36.074.404.194.764.299 1.063.299.209 0 .344-.06.404-.09a12.09 12.09 0 0 1-.03-.51l-.003-.06c-.104-1.628-.23-3.654.299-4.847C7.86 1.069 11.216.793 12.206.793z"/></svg>',
		),
		'spotify'   => array(
			'label' => 'Spotify',
			'color' => '#1db954',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.4 0 0 5.4 0 12s5.4 12 12 12 12-5.4 12-12S18.66 0 12 0zm5.521 17.34c-.24.359-.66.48-1.021.24-2.82-1.74-6.36-2.101-10.561-1.141-.418.122-.779-.179-.899-.539-.12-.421.18-.78.54-.9 4.56-1.021 8.52-.6 11.64 1.32.42.18.479.659.301 1.02zm1.44-3.3c-.301.42-.841.6-1.262.3-3.239-1.98-8.159-2.58-11.939-1.38-.479.12-1.02-.12-1.14-.6-.12-.48.12-1.021.6-1.141C9.6 9.9 15 10.561 18.72 12.84c.361.181.54.78.241 1.2zm.12-3.36C15.24 8.4 8.82 8.16 5.16 9.301c-.6.179-1.2-.181-1.38-.721-.18-.601.18-1.2.72-1.381 4.26-1.26 11.28-1.02 15.721 1.621.539.3.719 1.02.419 1.56-.299.421-1.02.599-1.559.3z"/></svg>',
		),
		'twitch'    => array(
			'label' => 'Twitch',
			'color' => '#9146ff',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M11.571 4.714h1.715v5.143H11.57zm4.715 0H18v5.143h-1.714zM6 0L1.714 4.286v15.428h5.143V24l4.286-4.286h3.428L22.286 12V0zm14.571 11.143l-3.428 3.428h-3.429l-3 3v-3H6.857V1.714h13.714Z"/></svg>',
		),
		'custom'    => array(
			'label' => 'Custom',
			'color' => '#666666',
			'icon'  => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>',
		),
	);

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_layout_style_controls();
		$this->register_icon_style_controls();
	}

	/**
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Social Icons', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$platform_options = array();
		foreach ( self::$platforms as $key => $platform ) {
			$platform_options[ $key ] = $platform['label'];
		}

		$repeater = new Repeater();

		$repeater->add_control(
			'platform',
			array(
				'label'   => esc_html__( 'Platform', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $platform_options,
				'default' => 'facebook',
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'default'     => array(
					'url'         => '#',
					'is_external' => true,
					'nofollow'    => false,
				),
			)
		);

		$repeater->add_control(
			'custom_icon',
			array(
				'label'     => esc_html__( 'Custom Icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-link',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'platform' => 'custom',
				),
			)
		);

		$this->add_control(
			'social_icons',
			array(
				'label'       => esc_html__( 'Social Icons', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'platform' => 'facebook',
						'link'     => array( 'url' => '#' ),
					),
					array(
						'platform' => 'twitter',
						'link'     => array( 'url' => '#' ),
					),
					array(
						'platform' => 'instagram',
						'link'     => array( 'url' => '#' ),
					),
					array(
						'platform' => 'linkedin',
						'link'     => array( 'url' => '#' ),
					),
				),
				'title_field' => '{{{ platform.charAt(0).toUpperCase() + platform.slice(1) }}}',
			)
		);

		$this->add_control(
			'icon_style',
			array(
				'label'     => esc_html__( 'Style', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'filled'  => esc_html__( 'Filled', 'sweipe-widgets-for-elementor' ),
					'outline' => esc_html__( 'Outline', 'sweipe-widgets-for-elementor' ),
					'rounded' => esc_html__( 'Rounded', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => 'filled',
				'separator' => 'before',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'inline' => esc_html__( 'Inline', 'sweipe-widgets-for-elementor' ),
					'grid'   => esc_html__( 'Grid', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'inline',
			)
		);

		$this->add_responsive_control(
			'grid_columns',
			array(
				'label'          => esc_html__( 'Columns', 'sweipe-widgets-for-elementor' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '4',
				'tablet_default' => '4',
				'mobile_default' => '3',
				'options'        => array(
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'selectors'      => array(
					'{{WRAPPER}} [data-sweipe-widget="social-icons"][data-layout="grid"]' => '--social-icons-columns: {{VALUE}};',
				),
				'condition'      => array(
					'layout' => 'grid',
				),
			)
		);

		$this->add_control(
			'open_in_new_tab',
			array(
				'label'        => esc_html__( 'Open in New Tab', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register layout style controls.
	 *
	 * @return void
	 */
	private function register_layout_style_controls(): void {
		$this->start_controls_section(
			'section_layout_style',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'                => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'                 => Controls_Manager::CHOOSE,
				'options'              => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'              => 'center',
				'selectors'            => array(
					'{{WRAPPER}} [data-sweipe-widget="social-icons"]' => 'justify-content: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'left'   => 'flex-start',
					'center' => 'center',
					'right'  => 'flex-end',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="social-icons"]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register icon style controls.
	 *
	 * @return void
	 */
	private function register_icon_style_controls(): void {
		$this->start_controls_section(
			'section_icon_style',
			array(
				'label' => esc_html__( 'Icons', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'color_mode',
			array(
				'label'   => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'official' => esc_html__( 'Official Colors', 'sweipe-widgets-for-elementor' ),
					'custom'   => esc_html__( 'Custom', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'official',
			)
		);

		$this->add_control(
			'custom_icon_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'condition' => array(
					'color_mode' => 'custom',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-social-icon]' => '--social-icon-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'custom_bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'condition' => array(
					'color_mode' => 'custom',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-social-icon]' => '--social-bg-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'custom_icon_hover_color',
			array(
				'label'     => esc_html__( 'Icon Hover Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'condition' => array(
					'color_mode' => 'custom',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-social-icon]' => '--social-icon-hover-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'custom_bg_hover_color',
			array(
				'label'     => esc_html__( 'Background Hover Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'condition' => array(
					'color_mode' => 'custom',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-social-icon]' => '--social-bg-hover-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 60,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-social-icon] [data-icon]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-social-icon] i'           => 'font-size: {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'button_size',
			array(
				'label'      => esc_html__( 'Button Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 44,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-social-icon]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
					'%'  => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 8,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-social-icon]' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'icon_style!' => 'rounded',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$icon_style    = $settings['icon_style'] ?? 'filled';
		$layout        = $settings['layout'] ?? 'inline';
		$color_mode    = $settings['color_mode'] ?? 'official';
		$open_new_tab  = 'yes' === ( $settings['open_in_new_tab'] ?? 'yes' );
		$social_icons  = $settings['social_icons'] ?? array();

		?>
		<div data-sweipe-widget="social-icons" data-style="<?php echo esc_attr( $icon_style ); ?>" data-layout="<?php echo esc_attr( $layout ); ?>" data-color-mode="<?php echo esc_attr( $color_mode ); ?>">
			<?php foreach ( $social_icons as $item ) :
				$platform_key = $item['platform'] ?? 'custom';

				// Round 5 (#136): an unknown platform used to render nothing AND say nothing,
				// so a spec asking for a platform the widget does not ship (e.g. `behance`
				// before this round) silently lost an icon. Still render nothing — a broken
				// glyph is worse — but make the omission findable.
				if ( ! isset( self::$platforms[ $platform_key ] ) ) {
					_doing_it_wrong(
						__METHOD__,
						sprintf(
							/* translators: 1: requested platform key, 2: comma-separated list of supported keys. */
							esc_html__( 'Unknown social platform "%1$s" — nothing rendered. Supported platforms: %2$s.', 'sweipe-widgets-for-elementor' ),
							esc_html( (string) $platform_key ),
							esc_html( implode( ', ', array_keys( self::$platforms ) ) )
						),
						'1.0.0'
					);
					continue;
				}

				$platform      = self::$platforms[ $platform_key ];
				$label         = $platform['label'];
				$link          = $item['link']['url'] ?? '#';
				$platform_color = 'official' === $color_mode ? $platform['color'] : '';

				// Determine target and rel attributes.
				$open_external = $open_new_tab || ( isset( $item['link']['is_external'] ) && $item['link']['is_external'] );
				$rel_attr      = 'noopener noreferrer';

				if ( isset( $item['link']['nofollow'] ) && $item['link']['nofollow'] ) {
					$rel_attr .= ' nofollow';
				}

				?>
				<a href="<?php echo esc_url( $link ); ?>"
					data-social-icon="<?php echo esc_attr( $platform_key ); ?>"
					<?php echo $open_external ? 'target="_blank"' : ''; ?>
					rel="<?php echo esc_attr( $rel_attr ); ?>"
					<?php echo '' !== $platform_color ? 'style="--social-platform-color: ' . esc_attr( $platform_color ) . ';"' : ''; ?>
					aria-label="<?php echo esc_attr( $label ); ?>">
					<?php if ( 'custom' === $platform_key && ! empty( $item['custom_icon']['value'] ) ) : ?>
						<?php Icons_Manager::render_icon( $item['custom_icon'], array( 'aria-hidden' => 'true' ) ); ?>
					<?php else : ?>
						<span data-icon><?php echo wp_kses( $platform['icon'], self::svg_allowed() ); ?></span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</div>
		<?php
	}
}

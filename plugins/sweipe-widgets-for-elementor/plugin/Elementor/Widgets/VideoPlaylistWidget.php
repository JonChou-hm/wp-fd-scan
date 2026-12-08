<?php
/**
 * Video Playlist Widget
 *
 * Elementor widget for video playlists with YouTube/Vimeo support.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class VideoPlaylistWidget
 *
 * Video playlist widget for Elementor.
 */
class VideoPlaylistWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-video-playlist';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Video Playlist', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-video-playlist';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'video', 'playlist', 'youtube', 'vimeo', 'gallery' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_videos_controls();
		$this->register_layout_controls();
		$this->register_player_controls();
		$this->register_player_style_controls();
		$this->register_playlist_style_controls();
		$this->register_item_style_controls();
	}

	/**
	 * Register videos controls.
	 *
	 * @return void
	 */
	private function register_videos_controls(): void {
		$this->start_controls_section(
			'section_videos',
			array(
				'label' => esc_html__( 'Videos', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'video_url',
			array(
				'label'       => esc_html__( 'Video URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://www.youtube.com/watch?v=...', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'YouTube or Vimeo URL', 'sweipe-widgets-for-elementor' ),
				'options'     => false,
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Video Title', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'duration',
			array(
				'label'       => esc_html__( 'Duration', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( '5:32', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'custom_thumbnail',
			array(
				'label'       => esc_html__( 'Custom Thumbnail', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'description' => esc_html__( 'Leave empty to auto-fetch from video URL', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'videos',
			array(
				'label'       => esc_html__( 'Videos', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'video_url' => array( 'url' => 'https://www.youtube.com/watch?v=XHOmBV4js_E' ),
						'title'     => esc_html__( 'Introduction Video', 'sweipe-widgets-for-elementor' ),
						'duration'  => '3:45',
					),
					array(
						'video_url' => array( 'url' => 'https://www.youtube.com/watch?v=YE7VzlLtp-4' ),
						'title'     => esc_html__( 'Getting Started', 'sweipe-widgets-for-elementor' ),
						'duration'  => '5:12',
					),
					array(
						'video_url' => array( 'url' => 'https://www.youtube.com/watch?v=9bZkp7q19f0' ),
						'title'     => esc_html__( 'Advanced Features', 'sweipe-widgets-for-elementor' ),
						'duration'  => '4:33',
					),
				),
				'title_field' => '{{{ title || "Video" }}}',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register layout controls.
	 *
	 * @return void
	 */
	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'sidebar-right' => esc_html__( 'Sidebar Right', 'sweipe-widgets-for-elementor' ),
					'sidebar-left'  => esc_html__( 'Sidebar Left', 'sweipe-widgets-for-elementor' ),
					'tabs-bottom'   => esc_html__( 'Tabs Bottom', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'sidebar-right',
			)
		);

		$this->add_responsive_control(
			'playlist_width',
			array(
				'label'      => esc_html__( 'Playlist Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 500,
					),
					'%'  => array(
						'min' => 20,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 300,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="video-playlist"][data-layout^="sidebar"] [data-playlist-sidebar]' => 'width: {{SIZE}}{{UNIT}}; flex-shrink: 0;',
				),
				'condition'  => array(
					'layout' => array( 'sidebar-right', 'sidebar-left' ),
				),
			)
		);

		$this->add_control(
			'aspect_ratio',
			array(
				'label'   => esc_html__( 'Aspect Ratio', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'16-9' => esc_html__( '16:9', 'sweipe-widgets-for-elementor' ),
					'4-3'  => esc_html__( '4:3', 'sweipe-widgets-for-elementor' ),
					'21-9' => esc_html__( '21:9 Cinematic', 'sweipe-widgets-for-elementor' ),
					'1-1'  => esc_html__( '1:1 Square', 'sweipe-widgets-for-elementor' ),
				),
				'default' => '16-9',
			)
		);

		$this->add_control(
			'show_thumbnail',
			array(
				'label'        => esc_html__( 'Show Thumbnails', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_duration',
			array(
				'label'        => esc_html__( 'Show Duration', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register player controls.
	 *
	 * @return void
	 */
	private function register_player_controls(): void {
		$this->start_controls_section(
			'section_player',
			array(
				'label' => esc_html__( 'Player Settings', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'autoplay_first',
			array(
				'label'        => esc_html__( 'Autoplay First Video', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'May be blocked by browser autoplay policies', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'muted',
			array(
				'label'        => esc_html__( 'Start Muted', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'loop',
			array(
				'label'        => esc_html__( 'Loop Videos', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'lazy_load',
			array(
				'label'        => esc_html__( 'Lazy Load (Show Thumbnail First)', 'sweipe-widgets-for-elementor' ),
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
	 * Register player style controls.
	 *
	 * @return void
	 */
	private function register_player_style_controls(): void {
		$this->start_controls_section(
			'section_player_style',
			array(
				'label' => esc_html__( 'Player', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_border_radius_control(
			'player_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-video-player]'
		);

		$this->add_box_shadow_control( 'player_shadow', '[data-video-player]' );

		$this->add_heading( 'play_button_heading', esc_html__( 'Play Button', 'sweipe-widgets-for-elementor' ) );

		$this->add_responsive_control(
			'play_button_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 40,
						'max' => 120,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 68,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-play-button]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'play_button_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-play-button]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'play_button_bg',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.7)',
				'selectors' => array(
					'{{WRAPPER}} [data-play-button]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register playlist style controls.
	 *
	 * @return void
	 */
	private function register_playlist_style_controls(): void {
		$this->start_controls_section(
			'section_playlist_style',
			array(
				'label' => esc_html__( 'Playlist', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'playlist_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-sidebar]',
			'#1a1a1a'
		);

		$this->add_padding_control(
			'playlist_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-sidebar]'
		);

		$this->add_border_control( 'playlist_border', '[data-playlist-sidebar]' );

		$this->add_responsive_control(
			'playlist_max_height',
			array(
				'label'      => esc_html__( 'Max Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 800,
					),
					'vh' => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-playlist-items]' => 'max-height: {{SIZE}}{{UNIT}}; overflow-y: auto;',
				),
			)
		);

		$this->add_heading( 'playlist_header_heading', esc_html__( 'Header', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'playlist_header_color',
			esc_html__( 'Header Color', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-header]',
			'color',
			'#ffffff'
		);

		$this->add_typography_section(
			'playlist_header',
			esc_html__( 'Header Typography', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-header]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register playlist item style controls.
	 *
	 * @return void
	 */
	private function register_item_style_controls(): void {
		$this->start_controls_section(
			'section_item_style',
			array(
				'label' => esc_html__( 'Playlist Items', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'item_tabs' );

		$this->start_controls_tab(
			'item_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_background_control(
			'item_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-item]',
			'transparent'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'item_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_background_control(
			'item_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-item]:hover',
			'rgba(255, 255, 255, 0.05)'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'item_active_tab',
			array(
				'label' => esc_html__( 'Active', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_background_control(
			'item_active_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-item][data-active]',
			'rgba(255, 255, 255, 0.1)'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_padding_control(
			'item_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-item]'
		);

		$this->add_border_radius_control(
			'item_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-playlist-item]'
		);

		$this->add_responsive_control(
			'item_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 20,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 5,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-playlist-items]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_heading( 'thumbnail_heading', esc_html__( 'Thumbnail', 'sweipe-widgets-for-elementor' ) );

		$this->add_responsive_control(
			'thumbnail_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 60,
						'max' => 200,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 100,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-item-thumbnail]' => 'width: {{SIZE}}{{UNIT}}; flex-shrink: 0;',
				),
			)
		);

		$this->add_border_radius_control(
			'thumbnail_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-item-thumbnail]'
		);

		$this->add_heading( 'title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'item_title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-item-title]',
			'color',
			'#ffffff'
		);

		$this->add_typography_section(
			'item_title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-item-title]'
		);

		$this->add_heading( 'duration_heading', esc_html__( 'Duration', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'duration_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-item-duration]',
			'color',
			'rgba(255, 255, 255, 0.7)'
		);

		$this->add_control(
			'duration_bg_color',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.8)',
				'selectors' => array(
					'{{WRAPPER}} [data-item-duration]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_heading( 'now_playing_heading', esc_html__( 'Now Playing Label', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'now_playing_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-now-playing]',
			'color',
			''
		);

		$this->end_controls_section();
	}

	/**
	 * Parse video URL to get provider and ID.
	 *
	 * @param string $url Video URL.
	 * @return array{provider: string, id: string}|null
	 */
	private function parse_video_url( string $url ): ?array {
		// YouTube patterns.
		if ( preg_match( '/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/', $url, $matches ) ) {
			return array(
				'provider' => 'youtube',
				'id'       => $matches[1],
			);
		}

		// Vimeo patterns.
		if ( preg_match( '/vimeo\.com\/(\d+)/', $url, $matches ) ) {
			return array(
				'provider' => 'vimeo',
				'id'       => $matches[1],
			);
		}

		return null;
	}

	/**
	 * Get YouTube thumbnail URL.
	 *
	 * @param string $video_id YouTube video ID.
	 * @return string
	 */
	private function get_youtube_thumbnail( string $video_id ): string {
		return 'https://img.youtube.com/vi/' . $video_id . '/maxresdefault.jpg';
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$videos        = $settings['videos'] ?? array();
		$layout        = $settings['layout'] ?? 'sidebar-right';
		$aspect_ratio  = $settings['aspect_ratio'] ?? '16-9';
		$show_thumb    = 'yes' === $settings['show_thumbnail'];
		$show_duration = 'yes' === $settings['show_duration'];
		$lazy_load     = 'yes' === $settings['lazy_load'];
		$autoplay      = 'yes' === $settings['autoplay_first'];
		$muted         = 'yes' === $settings['muted'];
		$loop          = 'yes' === $settings['loop'];

		if ( empty( $videos ) ) {
			return;
		}

		// Process first video.
		$first_video = $videos[0];
		$first_url   = $first_video['video_url']['url'] ?? '';
		$first_data  = $this->parse_video_url( $first_url );

		$first_thumbnail = '';
		if ( ! empty( $first_video['custom_thumbnail']['url'] ) ) {
			$first_thumbnail = $first_video['custom_thumbnail']['url'];
		} elseif ( $first_data && 'youtube' === $first_data['provider'] ) {
			$first_thumbnail = $this->get_youtube_thumbnail( $first_data['id'] );
		}

		?>
		<div data-sweipe-widget="video-playlist"
			data-layout="<?php echo esc_attr( $layout ); ?>"
			data-autoplay="<?php echo $autoplay ? 'true' : 'false'; ?>"
			data-muted="<?php echo $muted ? 'true' : 'false'; ?>"
			data-loop="<?php echo $loop ? 'true' : 'false'; ?>"
			data-lazy="<?php echo $lazy_load ? 'true' : 'false'; ?>">

			<div data-video-player>
				<div data-video-wrapper data-aspect="<?php echo esc_attr( $aspect_ratio ); ?>">
					<?php if ( $lazy_load && $first_thumbnail ) : ?>
						<div data-video-thumbnail
							data-video-id="<?php echo esc_attr( $first_data['id'] ?? '' ); ?>"
							data-provider="<?php echo esc_attr( $first_data['provider'] ?? '' ); ?>">
							<img src="<?php echo esc_url( $first_thumbnail ); ?>" alt="<?php echo esc_attr( $first_video['title'] ?? '' ); ?>" />
							<button data-play-button aria-label="<?php esc_attr_e( 'Play video', 'sweipe-widgets-for-elementor' ); ?>">
								<svg viewBox="0 0 24 24" fill="currentColor" width="24" height="24">
									<path d="M8 5v14l11-7z"/>
								</svg>
							</button>
						</div>
					<?php elseif ( $first_data ) : ?>
						<?php $this->render_iframe( $first_data, $autoplay, $muted, $loop ); ?>
					<?php endif; ?>
				</div>
			</div>

			<div data-playlist-sidebar>
				<div data-playlist-header>
					<span data-playlist-title><?php esc_html_e( 'Playlist', 'sweipe-widgets-for-elementor' ); ?></span>
					<span data-playlist-count>
						<?php
						printf(
							/* translators: %d: number of videos */
							esc_html( _n( '%d video', '%d videos', count( $videos ), 'sweipe-widgets-for-elementor' ) ),
							count( $videos )
						);
						?>
					</span>
				</div>
				<ul data-playlist-items>
					<?php foreach ( $videos as $index => $video ) : ?>
						<?php
						$video_url  = $video['video_url']['url'] ?? '';
						$video_data = $this->parse_video_url( $video_url );
						$title      = $video['title'] ?? '';
						$duration   = $video['duration'] ?? '';

						$thumbnail_url = '';
						if ( ! empty( $video['custom_thumbnail']['url'] ) ) {
							$thumbnail_url = $video['custom_thumbnail']['url'];
						} elseif ( $video_data && 'youtube' === $video_data['provider'] ) {
							$thumbnail_url = $this->get_youtube_thumbnail( $video_data['id'] );
						}
						?>
						<li data-playlist-item
							data-index="<?php echo esc_attr( $index ); ?>"
							data-video-id="<?php echo esc_attr( $video_data['id'] ?? '' ); ?>"
							data-provider="<?php echo esc_attr( $video_data['provider'] ?? '' ); ?>"
							<?php echo 0 === $index ? 'data-active' : ''; ?>>

							<?php if ( $show_thumb && $thumbnail_url ) : ?>
								<div data-item-thumbnail>
									<img src="<?php echo esc_url( $thumbnail_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" />
									<?php if ( $show_duration && $duration ) : ?>
										<span data-item-duration><?php echo esc_html( $duration ); ?></span>
									<?php endif; ?>
								</div>
							<?php endif; ?>

							<div data-item-content>
								<?php if ( 0 === $index ) : ?>
									<span data-now-playing><?php esc_html_e( 'Now Playing', 'sweipe-widgets-for-elementor' ); ?></span>
								<?php endif; ?>
								<?php if ( $title ) : ?>
									<h4 data-item-title><?php echo esc_html( $title ); ?></h4>
								<?php endif; ?>
								<?php if ( ! $show_thumb && $show_duration && $duration ) : ?>
									<span data-item-duration-text><?php echo esc_html( $duration ); ?></span>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Render video iframe.
	 *
	 * @param array  $video_data Video provider and ID.
	 * @param bool   $autoplay   Whether to autoplay.
	 * @param bool   $muted      Whether to start muted.
	 * @param bool   $loop       Whether to loop.
	 * @return void
	 */
	private function render_iframe( array $video_data, bool $autoplay = false, bool $muted = false, bool $loop = false ): void {
		$params = array();

		if ( 'youtube' === $video_data['provider'] ) {
			$base_url = 'https://www.youtube.com/embed/' . $video_data['id'];

			if ( $autoplay ) {
				$params['autoplay'] = '1';
			}
			if ( $muted ) {
				$params['mute'] = '1';
			}
			if ( $loop ) {
				$params['loop']     = '1';
				$params['playlist'] = $video_data['id'];
			}
			$params['rel'] = '0';
		} elseif ( 'vimeo' === $video_data['provider'] ) {
			$base_url = 'https://player.vimeo.com/video/' . $video_data['id'];

			if ( $autoplay ) {
				$params['autoplay'] = '1';
			}
			if ( $muted ) {
				$params['muted'] = '1';
			}
			if ( $loop ) {
				$params['loop'] = '1';
			}
		} else {
			return;
		}

		$src = add_query_arg( $params, $base_url );

		printf(
			'<iframe data-video-iframe src="%s" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>',
			esc_url( $src )
		);
	}
}

<?php
namespace EssentialBlocks\Blocks;

use EssentialBlocks\Core\Block;

class ParallaxSlider extends Block
{
    protected $frontend_scripts = [ 'essential-blocks-parallax-slider-frontend' ];
    /**
     * Unique name of the block.
     *
     * @return string
     */
    public function get_name()
    {
        return 'parallax-slider';
    }

    protected function __construct()
    {
        add_filter( 'render_block_essential-blocks/parallax-slider', [ $this, 'skip_empty_block' ], 5, 2 );
    }

    /**
     * Render nothing for a slider saved before images were chosen.
     *
     * Such blocks were saved without a blockId and break the page layout.
     *
     * @param string $block_content
     * @param array  $block
     *
     * @return string
     */
    public function skip_empty_block( $block_content, $block )
    {
        if ( empty( $block[ 'attrs' ][ 'sliderData' ] ) ) {
            return '';
        }
        return $block_content;
    }

    /**
     * Register all other scripts
     *
     * @return void
     */
    public function register_scripts()
    {
        $this->assets_manager->register(
            'parallax-slider-frontend',
            $this->path() . '/frontend.js',
            [ 'essential-blocks-babel-bundle' ]
        );
    }
}

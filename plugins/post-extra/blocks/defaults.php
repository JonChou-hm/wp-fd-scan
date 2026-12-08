<?php
$defaultValues = array(
    'post-extra/post-blog-2' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'layouts' => array(
                'type'    => 'string',
                'default' => 'layout-one',
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 3,
            ),
            'columns' => array(
                'type'    => 'number',
                'default' => 3,
            ),
            'columnsGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAavtars'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostComment' => array(
                'type'    => 'boolean',
                'default' => false,
            ), 
            'checkPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'excerptLength' => array(
                'type'    => 'number',
                'default' => 20,
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'contentPosition' => array(
                'type' => 'string',
                'default' => 'flex-end',
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'overlayColor' => array(
                'type' => 'object',
                'default' => array(
                    'colorOne' => array(
                        'enable' => false,
                        'color' => '#090947',
                    ),
                    'colorTwo' => array(
                        'enable' => false,
                        'color' => '#5a585a',
                    ),
                    'colorOpt' => 'gradient',
                    'locationOne' => '0',
                    'locationTwo' => '74',
                    'type' => 'linear-gradient',
                    'position' => 'center center',
                    'angle' => '315',
                )
            ),
            'overlayOpacity' => array(
                'type'    => 'number',
                'default' => 0.7,
            ),
            'postLargeImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "450",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "450",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postSmallImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "225",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "225",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "225",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'categoryPosition' => array(
                'type'    => 'string',
                'default' => 'category-bottom',
            ),
            'categoryPositionRight' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPositionLeft' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleTypographySmall' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'metaColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
        )
    ),
    'post-extra/post-blog-1' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'layouts' => array(
                'type'    => 'string',
                'default' => 'layout-one',
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 4,
            ),
            'postOffset' => array(
                'type'    => 'number',
                'default' => 0,
            ),
            'columnsGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAavtars'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostComment' => array(
                'type'    => 'boolean',
                'default' => false,
            ), 
            'checkPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'excerptLength' => array(
                'type'    => 'number',
                'default' => 20,
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'contentPosition' => array(
                'type' => 'string',
                'default' => 'flex-end',
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'overlayColor' => array(
                'type' => 'object',
                'default' => array(
                    'colorOne' => array(
                        'enable' => false,
                        'color' => '#090947',
                    ),
                    'colorTwo' => array(
                        'enable' => false,
                        'color' => '#5a585a',
                    ),
                    'colorOpt' => 'gradient',
                    'locationOne' => '0',
                    'locationTwo' => '74',
                    'type' => 'linear-gradient',
                    'position' => 'center center',
                    'angle' => '315',
                )
            ),
            'overlayOpacity' => array(
                'type'    => 'number',
                'default' => 0.7,
            ),
            'postLargeImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "450",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "450",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'categoryPosition' => array(
                'type'    => 'string',
                'default' => 'category-bottom',
            ),
            'categoryPositionRight' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPositionLeft' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleTypographySmall' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'metaColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
        )
    ),
    'post-extra/post-list-1' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 3,
            ),
            'paginationType' => array(
                'type' => 'string',
                'default' => 'numbers',
            ),
            'showAllNum' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'columns' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '1',
                    ),
                    'tablet' => array(
                        'val' => '1',
                    ),
                    'mobile' => array(
                        'val' => '1',
                    ),
                ),
            ),
            'columnsGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'titleLength' => array(
                'type'    => 'number',
                'default' => 10,
            ),
            'checkPostExcerpt' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'excerptLength' => array(
                'type'    => 'number',
                'default' => 20,
            ),
            'checkPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAavtars'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostButton'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostComment' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'checkNewTab' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'linkText' => array(
                'type' => 'string',
                'default' => 'Read More ',
            ),
            'readMoreicon' => array(
                'type' => 'string',
                'default' => 'fa fa-arrow-right',
            ),
            'iconPosition' => array(
                'type' => 'string',
                'default' => 'after',
            ),
            'beforeIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'afterIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'contentPosition' => array(
                'type' => 'string',
                'default' => 'center',
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'overlayColor' => array(
                'type' => 'object',
                'default' => array(
                    'colorOne' => array(
                        'enable' => false,
                        'color' => '#000000',
                    ),
                    'colorTwo' => array(
                        'enable' => false,
                        'color' => '#5a585a',
                    ),
                    'colorOpt' => 'color',
                    'locationOne' => '0',
                    'locationTwo' => '74',
                    'type' => 'linear-gradient',
                    'position' => 'center center',
                    'angle' => '315',
                )
            ),
            'overlayOpacity' => array(
                'type'    => 'number',
                'default' => 0.5,
            ),
            'postImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '50',
                    ),
                    'tablet' => array(
                        'val' => '50',
                    ),
                    'mobile' => array(
                        'val' => '100',
                    ),
                ),
            ),
            'postImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'categoryPosition' => array(
                'type'    => 'string',
                'default' => 'category-top-right',
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'metaColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'desAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'desColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'desTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'desMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'btnBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'btnBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnIconBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnIconBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'btnBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'btnHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'btnTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ),
            'paginationBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'paginationHoverBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'paginationBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'paginationHoverBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'paginationTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationActiveColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveBorderColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverBorderColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
        )
    ),
    'post-extra/post-list-2' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 3,
            ),
            'titleLength' => array(
                'type'    => 'number',
                'default' => 10,
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkSmallPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostExcerpt' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkSmallPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAavtars'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostComment' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkSmallPostComment' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkSmallPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'excerptLength' => array(
                'type'    => 'number',
                'default' => 20,
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'smallPostBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'smallPostBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'smallPostBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'smallPostHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'smallPostBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'smallPostHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'smallPostPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'smallPostHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'smallPostInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'smallPostInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'smallPostShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'smallPostHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'overlayColor' => array(
                'type' => 'object',
                'default' => array(
                    'colorOne' => array(
                        'enable' => false,
                        'color' => '#000000',
                    ),
                    'colorTwo' => array(
                        'enable' => false,
                        'color' => '#5a585a',
                    ),
                    'colorOpt' => 'color',
                    'locationOne' => '0',
                    'locationTwo' => '74',
                    'type' => 'linear-gradient',
                    'position' => 'center center',
                    'angle' => '315',
                )
            ),
            'overlayOpacity' => array(
                'type'    => 'number',
                'default' => 0.5,
            ),
            'postImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "300",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postSmallImageWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "100",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "100",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "100",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postSmallImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "100",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "100",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "100",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPosition' => array(
                'type'    => 'string',
                'default' => 'category-bottom',
            ),
            'categoryPositionRight' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPositionLeft' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'categoryPosition' => array(
                'type'    => 'string',
                'default' => 'category-top-right',
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'smallTitleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'metaColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'desAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'desColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'desTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'desMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
        )
    ),
    'post-extra/news-ticker' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 4,
            ),
            'tickerType' => array(
                'type' => 'string',
                'default' => 'marquee',
            ),
            'tickerDirection' => array(
                'type' => 'string',
                'default' => 'left',
            ),
            'speedTicker' => array(
                'type'    => 'number',
                'default' => 0.15,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'titleLength' => array(
                'type'    => 'number',
                'default' => 10,
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'checkNewTab' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'headingText' => array(
                'type' => 'string',
                'default' => 'News',
            ),
            'headingIcon' => array(
                'type' => 'string',
                'default' => 'fas fa-bolt',
            ),
            'headingPosition' => array(
                'type' => 'string',
                'default' => 'before',
            ),
            'beforeIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'afterIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '8',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'tickerHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '45',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '45',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '45',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'headingBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'headingBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'headingBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'headingPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'headingColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'headingTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'imageWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'imageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imageSpacing' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '10',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '10',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '10',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'navBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '40',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navIconSize' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '15',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '15',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '15',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'navBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
        )
    ),
    'post-extra/post-grid-1' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'layouts' => array(
                'type'    => 'string',
                'default' => 'layout-one',
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 3,
            ),
            'paginationType' => array(
                'type' => 'string',
                'default' => 'numbers',
            ),
            'showAllNum' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'titleLength' => array(
                'type'    => 'number',
                'default' => 10,
            ),
            'columns' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => 3,
                    ),
                    'tablet' => array(
                        'val' => '2',
                    ),
                    'mobile' => array(
                        'val' => '1',
                    ),
                ),
            ),
            'columnsGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostExcerpt' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAavtars'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostButton'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostComment' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'excerptLength' => array(
                'type'    => 'number',
                'default' => 20,
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'checkNewTab' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'linkText' => array(
                'type' => 'string',
                'default' => 'Read More ',
            ),
            'readMoreicon' => array(
                'type' => 'string',
                'default' => 'fa fa-arrow-right',
            ),
            'iconPosition' => array(
                'type' => 'string',
                'default' => 'after',
            ),
            'beforeIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'afterIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postImageWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postImageHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'categoryHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'metaColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'descriptionAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'descriptionTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'descriptionMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'descriptionColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'btnBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnBgColorHover' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnColorHover' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'btnBorderHover' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'btnBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnBorderRadiusHover' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnMarginHover' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnPaddingHover' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'btnBoxShadowHover' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'btnTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'btnTypographyHover' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ),
            'paginationBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'paginationHoverBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'paginationBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'paginationHoverBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'paginationTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationActiveColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveBorderColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverBorderColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
        )
    ),
    'post-extra/post-grid-2' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 3,
            ),
            'paginationType' => array(
                'type' => 'string',
                'default' => 'numbers',
            ),
            'showAllNum' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'titleLength' => array(
                'type'    => 'number',
                'default' => 10,
            ),
            'columns' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => 3,
                    ),
                    'tablet' => array(
                        'val' => '2',
                    ),
                    'mobile' => array(
                        'val' => '1',
                    ),
                ),
            ),
            'columnsGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostExcerpt' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'checkPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAavtars'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostComment' => array(
                'type'    => 'boolean',
                'default' => false,
            ), 
            'checkPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'excerptLength' => array(
                'type'    => 'number',
                'default' => 20,
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'overlayColor' => array(
                'type' => 'object',
                'default' => array(
                    'colorOne' => array(
                        'enable' => false,
                        'color' => '#090947',
                    ),
                    'colorTwo' => array(
                        'enable' => false,
                        'color' => '#5a585a',
                    ),
                    'colorOpt' => 'gradient',
                    'locationOne' => '0',
                    'locationTwo' => '74',
                    'type' => 'linear-gradient',
                    'position' => 'center center',
                    'angle' => '315',
                )
            ),
            'overlayOpacity' => array(
                'type'    => 'number',
                'default' => 0.7,
            ),
            'postImageWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '290',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '290',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '290',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postImageHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'categoryPosition' => array(
                'type'    => 'string',
                'default' => 'category-bottom',
            ),
            'categoryPositionRight' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPositionLeft' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '20',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'categoryHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'metaColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'descriptionAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'descriptionTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'descriptionMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'descriptionColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ),
            'paginationBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'paginationHoverBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'paginationBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'paginationHoverBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'paginationTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'paginationActiveColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveBorderColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'paginationActiveHoverBorderColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
        )
    ),
    'post-extra/taxonomy' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'layouts' => array(
                'type'    => 'string',
                'default' => 'style-one',
            ),
            'columns' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '1',
                    ),
                    'tablet' => array(
                        'val' => '1',
                    ),
                    'mobile' => array(
                        'val' => '1',
                    ),
                ),
            ),
            'columnsGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkTitle' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkCount' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'contBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'contBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'contBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'contHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'contBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'contHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'contPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'contHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'contShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'contHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'countHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "26",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "26",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "26",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'countWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => "26",
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => "26",
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => "26",
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'contSeperator' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'contTickness' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '1',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '1',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '1',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'start',
                    'tablet' => 'start',
                    'mobile' => 'start',
                ),
            ),
            'countBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'countColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'countBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'countBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'countHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'countHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'countBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'countHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'countShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'countHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'countTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'titleBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'titleBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titlePadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'titleHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
        )
    ),
	
	// Single Post builder Blocks 
    'post-extra/post-title' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'htmlTag' => [
                'type' => 'string',
                'default' => 'h2',
            ],
            'titleAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-content' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'textAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'textColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'linkColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'linkHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'textTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'textMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'headingColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'headingTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'heading1Fontsize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'heading2Fontsize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'heading3Fontsize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'heading4Fontsize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'heading5Fontsize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'heading6Fontsize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-img' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'imgResulation' => [
                'type' => 'string',
                'default' => 'full',
            ],
            'imgAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'imgHeight' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imgWidth' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imgMaxWidth' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imgOpacity' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imgBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'imgBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imgMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'imgShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-categories' => array(    
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-meta' => array(    
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'chooseMeta' => array(
                'type'    => 'string',
                'default' => json_encode([
                    ['value' => 'author', 'label' => 'Author'],
                    ['value' => 'date', 'label' => 'Date'],
                    ['value' => 'time', 'label' => 'Time'],
                    ['value' => 'comment', 'label' => 'Comment'],
                ]),
            ),
            'metaGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'dateFormat' => array(
                'type'    => 'string',
                'default' => 'default',
            ),
            'timeFormat' => array(
                'type'    => 'string',
                'default' => 'g:i a',
            ),
            'byAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ),
            'authorImageSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'authorImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'authorImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImageMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImageShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'authorColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'authorBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'authorBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'authorHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'authorHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'authorHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'dateIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'dateIconSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'dateSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'dateColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'dateTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'dateMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'dateHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'dateHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'timeIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'timeIconSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'timeSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'timeColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'timeTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'timeMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'timeHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'timeHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentIconSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'commentSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'commentColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-social-share' => array(    
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'chooseIcons' => array(
                'type'    => 'string',
                'default' => json_encode([
                    ['value' => 'Facebook', 'label' => 'Facebook'],
                    ['value' => 'Twitter', 'label' => 'Twitter'],
                    ['value' => 'Mail', 'label' => 'Mail'],
                    ['value' => 'Linkedin', 'label' => 'Linkedin'],
                    ['value' => 'Pinterest', 'label' => 'Pinterest'],
                    ['value' => 'Telegram', 'label' => 'Telegram'],
                    ['value' => 'Whatsapp', 'label' => 'Whatsapp'],
                    ['value' => 'Reddit', 'label' => 'Reddit'],
                    ['value' => 'Print', 'label' => 'Print'],
                ]),
            ),
            'iconsAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ),
            'colorType' => array(
                'type'    => 'string',
                'default' => 'default',
            ),
            'iconCustomColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'iconCustomBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'iconSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'iconWidth' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'iconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'iconBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'iconBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'iconMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'iconShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-navigation' => array(    
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'navigationIconToggle' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'navigationIcons' => array(
                'type'    => 'string',
                'default' => 'fas fa-angle-double-',
            ),
            'navigationSameTerm' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'navigationAlignment' => array(
                'type' => 'string',
                'default' => 'space-between',
            ),
            'navigationAreaBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationAreaBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'navigationAreaBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationAreaPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationAreaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationAreaShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'navigationAreaHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationAreaHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'navigationAreaHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationAreaHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationAreaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationAreaHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'navigationIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationIconBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationIconSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'navigationIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'navigationIconBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'navigationIconBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationIconPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationIconMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationIconShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'navigationIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationIconHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationIconHoverSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'navigationIconHoverSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'navigationIconHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'navigationIconHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationIconHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationIconHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationIconHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'navigationTextColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationTextTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'navigationTextMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'navigationTextHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'navigationTextHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'navigationTextHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-author' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'byAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'authorAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'authorVerticalAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'authorImgAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'column',
                    'tablet' => 'column',
                    'mobile' => 'column',
                ),
            ],
            'authorBoxBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorBoxBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'authorBoxBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorBoxPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorBoxMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'authorImgSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImgBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'authorImgBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImgMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImgShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'authorImgHoverSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImgHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'authorImgHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImgHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorImgHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'authorNameColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorNameTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'authorNameMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorNameHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorNameHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'authorNameHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'authorDescColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'authorDescTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'authorDescMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/post-comment' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'commentAreaBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentAreaBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentAreaBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentAreaPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentAreaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentAreaShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentAreaTitleAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'commentAreaTitleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentAreaTitleBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentAreaTitleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentAreaTitleBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentAreaTitleBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentAreaTitlePadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentAreaTitleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentAreaTitleShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentUserNameColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserNameTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentUserDateColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserDateTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentUserTextColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserTextTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'authorNameHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBoxBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserBoxBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentUserBoxBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBoxPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBoxMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentUserImgSize' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => "px"
                    ),
                    'resOption' => "Desktop",
                ),
            ),
            'commentUserImgBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentUserImgBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserImgMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserImgShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentUserBtnAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'commentUserBtnColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserBtnBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserBtnTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentUserBtnBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentUserBtnBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBtnPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBtnMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBtnShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentUserBtnHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserBtnHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentUserBtnHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentUserBtnHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentUserBtnHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBtnHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBtnHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentUserBtnHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentFormTitleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormTitleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentFormlabelColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormRequiredColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormlabelTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentFormBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormTextColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormTextTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentFormTextBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentFormTextBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormTextPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormTextMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormTextShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentFormBtnColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormBtnBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormBtnTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentFormBtnBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentFormBtnBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormBtnPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormBtnMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormBtnShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'commentFormBtnHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormBtnHoverBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'commentFormBtnHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'commentFormBtnHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'commentFormBtnHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormBtnHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormBtnHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'commentFormBtnHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    // Archive Post Builder Blocks
    'post-extra/archive-title' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'catBeforeToggle' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'catBeforeText' => [
                'type' => 'string',
                'default' => 'Category:',
            ],
            'tagBeforeToggle' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'tagBeforeText' => [
                'type' => 'string',
                'default' => 'Tag:',
            ],
            'authorBeforeToggle' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'authorBeforeText' => [
                'type' => 'string',
                'default' => 'Author:',
            ],
            'dateBeforeToggle' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'dateBeforeText' => [
                'type' => 'string',
                'default' => 'Date:',
            ],
            'searchBeforeToggle' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'searchBeforeText' => [
                'type' => 'string',
                'default' => 'Search Results for:',
            ],
            'htmlTag' => [
                'type' => 'string',
                'default' => 'h2',
            ],
            'titleAlignment' => [
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ],
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
    'post-extra/archive-post-grid-1' => array(
        'attributes' => array(
            'yourId' => array(
                'type'    => 'string',
                'default' => '',
            ),
            'align' => [
                'type' => 'string',
                'default' => '',
            ],
            'allowStickyPost' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'numberOfItem' => array(
                'type'    => 'number',
                'default' => 3,
            ),
            'titleLength' => array(
                'type'    => 'number',
                'default' => 10,
            ),
            'columns' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => 3,
                    ),
                    'tablet' => array(
                        'val' => '2',
                    ),
                    'mobile' => array(
                        'val' => '1',
                    ),
                ),
            ),
            'columnsGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'rowGap' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '24',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'checkPostDate' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostExcerpt' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAuthor' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'checkPostAavtars'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostButton'=> array(
                'type'=>'boolean',
                'default'=> true,
            ),
            'checkPostImage' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'checkPostComment' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'searchQueryList' => array(
                'type'    => 'string',
                'default' => json_encode([
                    ['value' => 'post', 'label' => 'Post'],
                ]),
            ),
            'nothingFoundTitle' => array(
                'type'    => 'string',
                'default' => 'Nothing Found',
            ),
            'nothingFoundDesc' => array(
                'type'    => 'string',
                'default' => 'Sorry, but nothing matched your search criteria. Please try again with some different keywords',
            ),
            'checkPostCat' => array(
                'type'    => 'boolean',
                'default' => true,
            ), 
            'order' => array(
                'type'    => 'string',
                'default' => 'desc',
            ),
            'orderBy' => array(
                'type'    => 'string',
                'default' => 'date',
            ),
            'categories' => array(
                'type' => 'string',
                'default' => ''
            ),
            'categoryArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'excerptLength' => array(
                'type'    => 'number',
                'default' => 20,
            ),
            'tagArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'authorArray' => array(
                'type' => 'string',
                'default' => '',
            ),
            'checkNewTab' => array(
                'type'    => 'boolean',
                'default' => true,
            ),
            'linkText' => array(
                'type' => 'string',
                'default' => 'Read More ',
            ),
            'readMoreicon' => array(
                'type' => 'string',
                'default' => 'fa fa-arrow-right',
            ),
            'iconPosition' => array(
                'type' => 'string',
                'default' => 'after',
            ),
            'beforeIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'afterIconSpacing' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'val' => '',
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'paginationType' => array(
                'type' => 'string',
                'default' => 'numbers',
            ),
            'showAllNum' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'paginationAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => 'center',
                    'tablet' => 'center',
                    'mobile' => 'center',
                ),
            ),
            'postBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'postHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postInnerHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postImageWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverWidth' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverHeight' => array(
                'type'    => 'object',
                'default' => array(
                    'desktop' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'tablet' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'mobile' => array(
                        'val' => '',
			            'unit' => "px"
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'postImageBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'postImageShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'postImageHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'categoryBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBgHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'categoryHoverBorderType' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'categoryBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'categoryShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryHoverShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'categoryTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'categoryHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'titleColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'titleTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'titleMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'titleHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'metaColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaIconHoverColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'metaTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaHoverTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'metaMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'metaHoverMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'descriptionAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'descriptionTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'descriptionMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'descriptionColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnAlignment' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => '',
                    'tablet' => '',
                    'mobile' => '',
                ),
            ),
            'btnBgColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnBgColorHover' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnColor' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnColorHover' => array(
                'type'    => 'object',
                'default' => array(
                    'enable' => false,
                    'color' => '',
                ),
            ),
            'btnBorder' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'btnBorderHover' => array(
                'type'    => 'object',
                'default' => array(
                    'type'    => 'default',
                    'width' => array(
                        'desktop' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'tablet' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'mobile' => array(
                            'top' => '',
                            'left' => '',
                            'right' => '',
                            'bottom' => '',
                            'link' => true,
                            'unit' => 'px',
                        ),
                        'resOption'    => 'Desktop',
                    ),
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                ),
            ),
            'btnBorderRadius' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnBorderRadiusHover' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnMarginHover' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnPaddingHover' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'btnBoxShadow' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'btnBoxShadowHover' => array(
                'type' => 'object',
                'default' => array(
                    'color' => array(
                        'enable' => false,
                        'color' => '',
                    ),
                    'horizontal' => 'undefined',
                    'vertical' => 'undefined',
                    'blur' => 'undefined',
                    'spread' => 'undefined',
                    'position' => '',
                    'enable' => false,
                )
            ),
            'btnTypography' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'btnTypographyHover' => array(
                'type' => 'object',
                'default' => array(
                    'fontSize' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'letterSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'wordSpacing' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'lineHeight' => array(
                        'desktop' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'tablet' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                        'mobile' => array(
                            'val' => '',
                            'unit' => "px"
                        ),
                    ),
                    'enable'    => false,
                    'fontFamily'    => '',
                    'fontWeight'    => '',
                    'fontStyle'    => 'normal',
                    'fontTransform'    => 'none',
                    'fontDecoration'    => 'none',
                ),
            ),
            'advMargin' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advPadding' => array(
                'type' => 'object',
                'default' => array(
                    'desktop' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'tablet' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'mobile' => array(
                        'top' => '',
                        'left' => '',
                        'right' => '',
                        'bottom' => '',
                        'link' => true,
                        'unit' => 'px',
                    ),
                    'resOption'    => 'Desktop',
                ),
            ),
            'advZindex' => array(
                'type'    => 'number',
                'default' => '',
            ),
            'hideDesktop' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideTablet' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
            'hideMobile' => array(
                'type'    => 'boolean',
                'default' => false,
            ),
        )
    ),
);
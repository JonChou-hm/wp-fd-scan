<?php

namespace KiosqueComponent\Products;

use KiosqueComponent\Interfaces\KiosqueElement;

class WebappAec implements KiosqueElement
{
	public function createHtmlTag( array $attributes ): string
	{
		$html = "<div class='kiosque-aec'><div";
		foreach( $attributes as $name => $value )
		{
			$name = preg_replace( '/[^a-zA-Z0-9_-]/', '', $name );
			$value = function_exists( 'esc_attr' ) ? esc_attr( $value ) : htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );

			switch( $name )
			{
				case 'selector':
					break;
				case 'action':
				case 'module':
					$html .= "\n data-$name='$value'";
					break;
				case 'class':
					$html .= "\n class='$value'";
					break;
				default:
					$html .= "\n data-param-$name='$value'";
			}
		}
		$html .= '></div></div>';
		return $html;
	}
}

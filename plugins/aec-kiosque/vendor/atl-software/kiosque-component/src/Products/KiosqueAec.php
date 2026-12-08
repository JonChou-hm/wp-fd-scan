<?php

namespace KiosqueComponent\Products;

use KiosqueComponent\Interfaces\KiosqueElement;

class KiosqueAec implements KiosqueElement
{
	public function createHtmlTag( array $attributes ): string
	{
		$html = "<div class='kiosque-aec'><ngx-element";
		foreach( $attributes as $name => $value )
		{
			$name = preg_replace( '/[^a-zA-Z0-9_-]/', '', $name );
			$value = function_exists( 'esc_attr' ) ? esc_attr( $value ) : htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );

			switch( $name )
			{
				case 'action':
				case 'module':
					break;
				case 'selector':
					$html .= "\n $name='$value'";
					break;
				case 'class':
					$html .= "\n class='$value'";
					break;
				default:
					$html .= "\n data-$name='$value'";
			}
		}
		$html .= "></ngx-element></div>";
		return $html;
	}
}

<?php

namespace KiosqueComponent\Factory;

use InvalidArgumentException;
use KiosqueComponent\Interfaces\KiosqueElement;
use KiosqueComponent\Enum\KiosqueComponentTypes;
use KiosqueComponent\Products\KiosqueAec;
use KiosqueComponent\Products\WebappAec;

class KiosqueElementFactory
{
	public static function createKiosqueElement( string $type ): KiosqueElement
	{
		switch( strtolower( $type ) )
		{
			case KiosqueComponentTypes::WEBAPP_AEC:
				$kiosqueElement = new WebappAec();
				break;
			case KiosqueComponentTypes::KIOSQUE_AEC:
				$kiosqueElement = new KiosqueAec();
				break;
			default:
				throw new InvalidArgumentException( "Invalid Kiosque element type $type" );
		}

		return $kiosqueElement;
	}
}

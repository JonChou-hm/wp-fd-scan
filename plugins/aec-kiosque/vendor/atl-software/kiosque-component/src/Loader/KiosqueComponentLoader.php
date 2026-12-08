<?php

namespace KiosqueComponent\Loader;

use KiosqueComponent\Factory\KiosqueElementFactory;
use KiosqueComponent\KiosqueComponent;

class KiosqueComponentLoader
{
	public static function getComponentLoader( string $type ): KiosqueComponent
	{
		$factory = KiosqueElementFactory::createKiosqueElement( $type );
		return new KiosqueComponent( $factory );
	}
}

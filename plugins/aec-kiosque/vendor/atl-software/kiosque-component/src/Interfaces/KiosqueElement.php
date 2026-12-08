<?php

namespace KiosqueComponent\Interfaces;

interface KiosqueElement
{
	public function createHtmlTag( array $attributes ): string;
}

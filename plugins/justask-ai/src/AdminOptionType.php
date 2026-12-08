<?php
namespace ChatmanDesign\JustAskWP;

enum AdminOptionType: string {
	case checkbox       = 'checkbox';
	case checkbox_array = 'checkbox_array';
	case text           = 'text';
	case textarea       = 'textarea';
	case number         = 'number';

	public function to_register_type(): string {
		$register_type_map = [
			self::checkbox->value       => 'boolean',
			self::checkbox_array->value => 'array',
			self::text->value           => 'string',
			self::textarea->value       => 'string',
			self::number->value         => 'integer',
		];

		return $register_type_map[ $this->value ] ?? throw new \InvalidArgumentException( 'AdminOptionType is not mapped to a register type.' );
	}
} // enum

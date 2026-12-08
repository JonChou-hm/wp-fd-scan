<?php

class WPCSP_Data {

	public function getLanguageOptions()
	{
		$options = [
			"0c01" => "Arabic",
			"0004" => "Chinese (simplified)",
			"0404" => "Chinese (traditional)",
			"041a" => "Croatian",
			"0405" => "Czech",
			"0413" => "Dutch",
			"" => "English",
			"0464" => "Filipino",
			"000c" => "French",
			"0007" => "German",
			"0408" => "Greek",
			"040d" => "Hebrew",
			"0439" => "Hindi",
			"000e" => "Hungarian",
			"0421" => "Indonesian",
			"0410" => "Italian",
			"0411" => "Japanese",
			"0412" => "Korean",
			"043e" => "Malay",
			"0415" => "Polish",
			"0416" => "Portuguese (BR)",
			"0816" => "Portuguese (PT)",
			"0419" => "Russian",
			"0c0a" => "Spanish",
			"041e" => "Thai",
			"041f" => "Turkish",
			"002a" => "Vietnamese",
		];

		return $options;
	}

	public function getLanguage($language)
	{
		$default = '';
		$options = $this->getLanguageOptions();

		return isset($options[$language]) ? $language : $default;
	}
}
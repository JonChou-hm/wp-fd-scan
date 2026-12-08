<?php
declare(strict_types=1);

namespace SlopeWidgets\Helpers;

class LanguageResolver
{
    const SUPPORTED_LANGUAGES = ['en', 'it', 'fr', 'de'];

    const DEFAULT_LANGUAGE = 'en';

    /**
     * Tries to resolve the language code based on the provided language in a best effort way.
     *
     * @param string|null $language
     */
    public function resolveLanguage($language): string
    {
        // As a first attempt we try to determine whether the language passed is valid
        if ($language !== null && trim($language) !== '' && trim($language) !== 'null') {
            $lang = $this->sanitizeLanguage($language);
            if ($lang) {
                return $lang;
            }
        }

        // If provided language is not valid, we try to determine the language using ACCEPT_LANGUAGE header
        $lang = $this->getLanguageFromHeader();
        if ($lang) {
            return $lang;
        }

        // If header language is not valid, we try to determine the language using WordPress settings
        $lang = $this->getLanguageFromWordPress();
        if ($lang) {
            return $lang;
        }

        return self::DEFAULT_LANGUAGE;
    }

    /**
     * @return string|null
     */
    private function getLanguageFromHeader()
    {
        if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $browserLang = substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE'])), 0, 2);
            return $this->sanitizeLanguage($browserLang);
        }
        return null;
    }

    /**
     * @return string|null
     */
    private function getLanguageFromWordPress()
    {
        $locale = get_locale();
        $wpLang = substr($locale, 0, 2);
        return $this->sanitizeLanguage($wpLang);
    }

    /**
     * @return string|null
     */
    private function sanitizeLanguage(string $lang)
    {
        if (in_array(strtolower($lang), self::SUPPORTED_LANGUAGES, true)) {
            return strtolower($lang);
        }
        return null;
    }
}

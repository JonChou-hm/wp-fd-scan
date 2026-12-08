<?php
/**
 * A count message for a script, in the plural form the site's language gives its number.
 *
 * The admin scripts have no gettext of their own: a message they fill in with a number only they know (the posts picked
 * for a bulk fix, the issues of a Fix all, the pages of an audit group, the HowTo steps of a post) came to them as one
 * English sentence, so every language read "1 posts" in the form of many, and Russian, Ukrainian and Polish (three forms),
 * Arabic (six) or 21 (the form of 1 in Russian) could not be written at all. PHP does the choosing instead, the way the
 * shared credits widget does (Forge_Wporg_Disabled_Credits::js_plural): table hands the script every distinct form _n
 * answers with and, for every n below 200, which of them that n takes. The script picks forms[index[k]] for k below 200
 * and forms[index[100 + k % 100]] above: every Plural-Forms rule of the fifteen catalogues reads only n % 10 and n % 100
 * there. The readers are sfPlural in assets/js/admin.js and plural / pluralOf beside the helpers of the inline
 * scripts that use a table.
 */
if (!defined('ABSPATH')) exit;

class RANKFORGE_JS_Plural {

    /**
 * @param callable $message fn(int $n): string — the _n call itself, so its literals stay where the extractor and
 * the catalogue test read them.
 * @return array{forms: string, index: int}
 */
    public static function table(callable $message): array {
        $forms = [];
        $index = [];
        for ($n = 0; $n < 200; $n++) {
            $form = (string) $message($n);
            $at   = array_search($form, $forms, true);
            if ($at === false) {
                $at      = count($forms);
                $forms[] = $form;
            }
            $index[] = $at;
        }
        return ['forms' => $forms, 'index' => $index];
    }
}

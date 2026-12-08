<?php
/** Per-run usage and list-price estimates; unknown rates deliberately suppress totals. */
class D2P_Run_Usage {
    const PRICE_DATE = '2026-11-14';
    public static function get_model_price_table() {
        // Standard list rates checked 2026-11-14: https://ai.google.dev/gemini-api/docs/pricing/
        $prices = array(
            'gemini-3.8-flash'=>array('in'=>0.75,'out'=>3.75),
            'gemini-3.5-flash-lite'=>array('in'=>0.30,'out'=>2.50),
            'gemini-2.5-flash'=>array('in'=>0.30,'out'=>2.50),
            // Gemini 3.1 Flash Image output at the default 1K size, USD per image.
            'gemini-3.1-flash-image'=>array('image'=>0.067),
        );
        return function_exists('apply_filters') ? apply_filters('d2p_model_prices', $prices) : $prices;
    }
    public static function totals($usage) {
        $in=0; $out=0; $calls=0; $images=0; $cost=0.0; $complete=true; $prices=self::get_model_price_table();
        foreach ((array)($usage['models'] ?? array()) as $model=>$row) {
            $a=max(0,(int)($row['in'] ?? 0)); $b=max(0,(int)($row['out'] ?? 0));
            $in+=$a; $out+=$b; $calls+=max(0,(int)($row['calls'] ?? 0));
            if ((($a || $b || !empty($row['calls'])) && (!isset($prices[$model]['in']) || !isset($prices[$model]['out']))) || (!empty($row['calls']) && !$a && !$b)) $complete=false;
            else $cost+=($a*(float)($prices[$model]['in'] ?? 0)+$b*(float)($prices[$model]['out'] ?? 0))/1000000;
        }
        foreach ((array)($usage['images'] ?? array()) as $model=>$count) {
            $count=max(0,(int)$count); $images+=$count;
            if ($count && !isset($prices[$model]['image'])) $complete=false;
            else $cost+=$count*(float)($prices[$model]['image'] ?? 0);
        }
        return array('in'=>$in,'out'=>$out,'calls'=>$calls,'images'=>$images,'cost'=>$complete ? $cost : null);
    }
    public static function describe($usage) {
        $t=self::totals($usage);
        $text=sprintf(_n('This article used about %s input and %s output tokens and %s image.', 'This article used about %s input and %s output tokens and %s images.', $t['images'], 'draft2publish'), number_format($t['in']), number_format($t['out']), number_format($t['images']));
        if ($t['cost'] !== null) $text.=sprintf(' Estimated cost: $%.2f (estimate from list prices on %s; search and other tool fees are excluded; your invoice can differ).', $t['cost'], self::PRICE_DATE);
        return $text;
    }
}

<?php
/** Versioned country-calling-code data and server-safe phone normalization. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class IntentWay_Phone_Countries {
    /** ISO 3166-1 regions and E.164 calling codes from Google libphonenumber metadata. */
    const DATA = 'AC:247,AD:376,AE:971,AF:93,AG:1,AI:1,AL:355,AM:374,AO:244,AR:54,AS:1,AT:43,AU:61,AW:297,AX:358,AZ:994,BA:387,BB:1,BD:880,BE:32,BF:226,BG:359,BH:973,BI:257,BJ:229,BL:590,BM:1,BN:673,BO:591,BQ:599,BR:55,BS:1,BT:975,BW:267,BY:375,BZ:501,CA:1,CC:61,CD:243,CF:236,CG:242,CH:41,CI:225,CK:682,CL:56,CM:237,CN:86,CO:57,CR:506,CU:53,CV:238,CW:599,CX:61,CY:357,CZ:420,DE:49,DJ:253,DK:45,DM:1,DO:1,DZ:213,EC:593,EE:372,EG:20,EH:212,ER:291,ES:34,ET:251,FI:358,FJ:679,FK:500,FM:691,FO:298,FR:33,GA:241,GB:44,GD:1,GE:995,GF:594,GG:44,GH:233,GI:350,GL:299,GM:220,GN:224,GP:590,GQ:240,GR:30,GT:502,GU:1,GW:245,GY:592,HK:852,HN:504,HR:385,HT:509,HU:36,ID:62,IE:353,IL:972,IM:44,IN:91,IO:246,IQ:964,IR:98,IS:354,IT:39,JE:44,JM:1,JO:962,JP:81,KE:254,KG:996,KH:855,KI:686,KM:269,KN:1,KP:850,KR:82,KW:965,KY:1,KZ:7,LA:856,LB:961,LC:1,LI:423,LK:94,LR:231,LS:266,LT:370,LU:352,LV:371,LY:218,MA:212,MC:377,MD:373,ME:382,MF:590,MG:261,MH:692,MK:389,ML:223,MM:95,MN:976,MO:853,MP:1,MQ:596,MR:222,MS:1,MT:356,MU:230,MV:960,MW:265,MX:52,MY:60,MZ:258,NA:264,NC:687,NE:227,NF:672,NG:234,NI:505,NL:31,NO:47,NP:977,NR:674,NU:683,NZ:64,OM:968,PA:507,PE:51,PF:689,PG:675,PH:63,PK:92,PL:48,PM:508,PR:1,PS:970,PT:351,PW:680,PY:595,QA:974,RE:262,RO:40,RS:381,RU:7,RW:250,SA:966,SB:677,SC:248,SD:249,SE:46,SG:65,SH:290,SI:386,SJ:47,SK:421,SL:232,SM:378,SN:221,SO:252,SR:597,SS:211,ST:239,SV:503,SX:1,SY:963,SZ:268,TA:290,TC:1,TD:235,TG:228,TH:66,TJ:992,TK:690,TL:670,TM:993,TN:216,TO:676,TR:90,TT:1,TV:688,TW:886,TZ:255,UA:380,UG:256,US:1,UY:598,UZ:998,VA:39,VC:1,VE:58,VG:1,VI:1,VN:84,VU:678,WF:681,WS:685,XK:383,YE:967,YT:262,ZA:27,ZM:260,ZW:263';

    public static function all() {
        static $countries = null;
        if ( null !== $countries ) return $countries;
        $countries = array();
        foreach ( explode( ',', self::DATA ) as $pair ) {
            list( $iso, $dial ) = explode( ':', $pair, 2 );
            $countries[ $iso ] = $dial;
        }
        return $countries;
    }

    public static function public_list() {
        $result = array();
        foreach ( self::all() as $iso => $dial ) $result[] = array( 'iso' => $iso, 'dial' => $dial );
        return $result;
    }

    /** Uses the WordPress site locale, never visitor IP, to select the initial country. */
    public static function default_country() {
        $locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';
        if ( preg_match( '/[_-]([A-Za-z]{2})(?:$|[.@])/', $locale, $match ) ) {
            $country = strtoupper( $match[1] );
            if ( isset( self::all()[ $country ] ) ) return $country;
        }
        return 'BR';
    }

    /** Validates local input against the selected country and returns a complete E.164-style value. */
    public static function normalize( $country, $value, $allow_empty = false ) {
        $country = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country ) );
        $display = trim( wp_strip_all_tags( (string) $value ) );
        if ( '' === $display ) return $allow_empty ? array( 'display' => '', 'normalized' => '' ) : null;
        $countries = self::all();
        if ( ! isset( $countries[ $country ] ) || strlen( $display ) > 32 || ! preg_match( '/^\+?[0-9()\-\s]+$/D', $display )
            || substr_count( $display, '+' ) > 1 || ( false !== strpos( $display, '+' ) && 0 !== strpos( $display, '+' ) )
            || substr_count( $display, '(' ) !== substr_count( $display, ')' ) ) return null;

        $dial = $countries[ $country ];
        $digits = preg_replace( '/\D+/', '', $display );
        $explicit = '+' === substr( $display, 0, 1 );
        if ( $explicit ) {
            if ( 0 !== strpos( $digits, $dial ) ) return null;
            $national = substr( $digits, strlen( $dial ) );
        } elseif ( 'BR' === $country && preg_match( '/^55[0-9]{10,11}$/D', $digits ) ) {
            $national = substr( $digits, 2 );
        } else {
            $national = $digits;
        }

        if ( ! preg_match( '/^[1-9][0-9]{5,13}$/D', $national ) ) return null;
        $normalized = $dial . $national;
        if ( strlen( $normalized ) > 15 ) return null;

        if ( 'BR' === $country ) {
            if ( ! preg_match( '/^([0-9]{2})([0-9]{8,9})$/D', $national, $brazil ) ) return null;
            $area_codes = ',11,12,13,14,15,16,17,18,19,21,22,24,27,28,31,32,33,34,35,37,38,41,42,43,44,45,46,47,48,49,51,53,54,55,61,62,63,64,65,66,67,68,69,71,73,74,75,77,79,81,82,83,84,85,86,87,88,89,91,92,93,94,95,96,97,98,99,';
            if ( false === strpos( $area_codes, ',' . $brazil[1] . ',' )
                || ( ! preg_match( '/^[2-5][0-9]{7}$/D', $brazil[2] ) && ! preg_match( '/^9[0-9]{8}$/D', $brazil[2] ) ) ) return null;
        }
        if ( '1' === $dial && ! preg_match( '/^[2-9][0-9]{9}$/D', $national ) ) return null;
        if ( '7' === $dial && ! preg_match( '/^[0-9]{10}$/D', $national ) ) return null;

        $national_display = $display;
        if ( $explicit ) $national_display = trim( substr( $display, 1 + strlen( $dial ) ) );
        elseif ( 'BR' === $country && preg_match( '/^55[0-9]{10,11}$/D', $digits ) ) $national_display = substr( $digits, 2 );
        return array( 'display' => '+' . $dial . ' ' . $national_display, 'normalized' => $normalized );
    }
}

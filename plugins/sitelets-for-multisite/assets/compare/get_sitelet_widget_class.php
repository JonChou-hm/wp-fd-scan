<?php

namespace SiteletsWP;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

require_once( __DIR__ . '/sitelet-widget-functions.php' );

function get_sitelet_widget_class($index, $className) {

    $widget_extended = null;

    class_alias($className, 'SiteletsWP\Sitelet_Widget_Extended_' . $index);

    switch($index) {
        case 1:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_1 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 2:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_2 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 3:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_3 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 4:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_4 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 5:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_5 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 6:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_6 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 7:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_7 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 8:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_8 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 9:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_9 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 10:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_10 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 11:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_11 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 12:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_12 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 13:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_13 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 14:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_14 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 15:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_15 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 16:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_16 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 17:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_17 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 18:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_18 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 19:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_19 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 20:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_20 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 21:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_21 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 22:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_22 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 23:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_23 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 24:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_24 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 25:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_25 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 26:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_26 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 27:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_27 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 28:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_28 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 29:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_29 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 30:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_30 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 31:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_31 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 32:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_32 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 33:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_33 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 34:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_34 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 35:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_35 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 36:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_36 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 37:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_37 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 38:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_38 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 39:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_39 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 40:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_40 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 41:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_41 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 42:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_42 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 43:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_43 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 44:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_44 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 45:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_45 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 46:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_46 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 47:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_47 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 48:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_48 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 49:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_49 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 50:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_50 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 51:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_51 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 52:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_52 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 53:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_53 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 54:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_54 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 55:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_55 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 56:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_56 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 57:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_57 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 58:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_58 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 59:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_59 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 60:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_60 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 61:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_61 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 62:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_62 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 63:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_63 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 64:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_64 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 65:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_65 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 66:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_66 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 67:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_67 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 68:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_68 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 69:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_69 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 70:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_70 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 71:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_71 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 72:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_72 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 73:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_73 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 74:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_74 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 75:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_75 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 76:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_76 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 77:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_77 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 78:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_78 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 79:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_79 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 80:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_80 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 81:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_81 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 82:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_82 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 83:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_83 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 84:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_84 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 85:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_85 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 86:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_86 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 87:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_87 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 88:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_88 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 89:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_89 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 90:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_90 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 91:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_91 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 92:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_92 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 93:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_93 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 94:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_94 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 95:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_95 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 96:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_96 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 97:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_97 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 98:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_98 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 99:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_99 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 100:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_100 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 101:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_101 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 102:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_102 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 103:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_103 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 104:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_104 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 105:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_105 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 106:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_106 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 107:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_107 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 108:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_108 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 109:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_109 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 110:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_110 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 111:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_111 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 112:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_112 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 113:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_113 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 114:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_114 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 115:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_115 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 116:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_116 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 117:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_117 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 118:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_118 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 119:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_119 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 120:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_120 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 121:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_121 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 122:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_122 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 123:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_123 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 124:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_124 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 125:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_125 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 126:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_126 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 127:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_127 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 128:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_128 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 129:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_129 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 130:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_130 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 131:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_131 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 132:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_132 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 133:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_133 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 134:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_134 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 135:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_135 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 136:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_136 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 137:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_137 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 138:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_138 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 139:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_139 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 140:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_140 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 141:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_141 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 142:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_142 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 143:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_143 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 144:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_144 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 145:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_145 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 146:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_146 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 147:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_147 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 148:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_148 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 149:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_149 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 150:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_150 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 151:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_151 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 152:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_152 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 153:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_153 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 154:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_154 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 155:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_155 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 156:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_156 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 157:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_157 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 158:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_158 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 159:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_159 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 160:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_160 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 161:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_161 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 162:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_162 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 163:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_163 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 164:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_164 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 165:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_165 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 166:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_166 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 167:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_167 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 168:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_168 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 169:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_169 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 170:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_170 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 171:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_171 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 172:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_172 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 173:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_173 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 174:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_174 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 175:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_175 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 176:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_176 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 177:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_177 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 178:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_178 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 179:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_179 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 180:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_180 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 181:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_181 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 182:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_182 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 183:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_183 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 184:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_184 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 185:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_185 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 186:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_186 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 187:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_187 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 188:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_188 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 189:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_189 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 190:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_190 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 191:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_191 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 192:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_192 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 193:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_193 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 194:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_194 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 195:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_195 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 196:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_196 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 197:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_197 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 198:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_198 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 199:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_199 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;
        case 200:
            $widget_extended = new class() extends \SiteletsWP\Sitelet_Widget_Extended_200 {
                use \SiteletsWP\Sitelet_Widget_Functions;
            };
            break;   
    }

    return $widget_extended;
}
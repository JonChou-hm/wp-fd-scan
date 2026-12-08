<?php
/**
 * Serialization-safe search/replace for SBA Site Backup.
 *
 * Plain str_replace corrupts PHP serialized data because string lengths
 * change. This walks the serialized structure, replaces inside string
 * payloads only, and rebuilds with corrected lengths.
 *
 * Pure PHP, no WordPress dependencies: safe to unit test on the CLI.
 */

if (!defined('ABSPATH')) {
    define('AIOB_ABSPATH', true);
}

class AIOB_Replace {

    /**
     * Replace $search with $replace inside $data. If $data is a serialized
     * string it is rebuilt with fixed lengths; anything else gets a plain
     * str_replace.
     */
    public static function replace($data, $search, $replace) {
        if ($search === '' || $search === $replace) {
            return $data;
        }
        if (!is_string($data)) {
            return $data;
        }
        if (strpos($data, $search) === false) {
            return $data;
        }
        if (!self::is_serialized($data)) {
            return str_replace($search, $replace, $data);
        }
        $parser = new AIOB_Serialized_Parser($data, $search, $replace);
        $out = $parser->run();
        return $out === null ? $data : $out;
    }

    public static function is_serialized($data) {
        if (!is_string($data) || strlen($data) < 4) {
            return false;
        }
        $data = trim($data);
        if ($data === 'N;') {
            return true;
        }
        if (!preg_match('/^([adObis]):/', $data, $m)) {
            return false;
        }
        switch ($m[1]) {
            case 'a':
            case 'O':
            case 's':
                return (bool) preg_match("/^{$m[1]}:[0-9]+:/s", $data);
            case 'b':
            case 'i':
            case 'd':
                return (bool) preg_match("/^{$m[1]}:[0-9.E-]+;/", $data);
        }
        return false;
    }
}

class AIOB_Serialized_Parser {

    private $str;
    private $len;
    private $pos = 0;
    private $search;
    private $replace;
    private $failed = false;

    public function __construct($str, $search, $replace) {
        $this->str = $str;
        $this->len = strlen($str);
        $this->search = $search;
        $this->replace = $replace;
    }

    public function run() {
        $out = $this->parse_value();
        if ($this->failed || $out === null) {
            return null;
        }
        return $out;
    }

    private function parse_value() {
        if ($this->pos >= $this->len) {
            $this->failed = true;
            return null;
        }
        $type = $this->str[$this->pos];
        switch ($type) {
            case 'N':
                $this->expect('N;');
                return 'N;';
            case 'b':
            case 'i':
            case 'd':
                return $this->parse_scalar($type);
            case 's':
                return $this->parse_string();
            case 'a':
                return $this->parse_array();
            case 'O':
                return $this->parse_object();
            default:
                $this->failed = true;
                return null;
        }
    }

    private function expect($literal) {
        if (substr($this->str, $this->pos, strlen($literal)) !== $literal) {
            $this->failed = true;
            return false;
        }
        $this->pos += strlen($literal);
        return true;
    }

    private function parse_scalar($type) {
        // b:0; i:123; d:1.5;  (doubles may be INF/-INF/NAN)
        if (!$this->expect($type . ':')) {
            return null;
        }
        $end = strpos($this->str, ';', $this->pos);
        if ($end === false) {
            $this->failed = true;
            return null;
        }
        $val = substr($this->str, $this->pos, $end - $this->pos);
        $this->pos = $end + 1;
        return $type . ':' . $val . ';';
    }

    private function parse_string() {
        // s:<bytes>:"<payload>";
        if (!$this->expect('s:')) {
            return null;
        }
        $colon = strpos($this->str, ':', $this->pos);
        if ($colon === false) {
            $this->failed = true;
            return null;
        }
        $blen = (int) substr($this->str, $this->pos, $colon - $this->pos);
        $this->pos = $colon + 2; // skip :"
        $payload = substr($this->str, $this->pos, $blen);
        if (strlen($payload) !== $blen) {
            $this->failed = true;
            return null;
        }
        $this->pos += $blen;
        if (!$this->expect('";')) {
            return null;
        }
        if (strpos($payload, $this->search) !== false) {
            $payload = str_replace($this->search, $this->replace, $payload);
        }
        return 's:' . strlen($payload) . ':"' . $payload . '";';
    }

    private function parse_array() {
        // a:<count>:{<key><value>...}
        if (!$this->expect('a:')) {
            return null;
        }
        $colon = strpos($this->str, ':', $this->pos);
        $count = (int) substr($this->str, $this->pos, $colon - $this->pos);
        $this->pos = $colon + 2; // skip :{
        $out = 'a:' . $count . ':{';
        for ($i = 0; $i < $count; $i++) {
            $k = $this->parse_value();
            if ($this->failed) {
                return null;
            }
            $v = $this->parse_value();
            if ($this->failed) {
                return null;
            }
            $out .= $k . $v;
        }
        if (!$this->expect('}')) {
            return null;
        }
        return $out . '}';
    }

    private function parse_object() {
        // O:<classlen>:"<class>":<propcount>:{...}
        if (!$this->expect('O:')) {
            return null;
        }
        $colon = strpos($this->str, ':', $this->pos);
        $clen = (int) substr($this->str, $this->pos, $colon - $this->pos);
        $this->pos = $colon + 2;
        $class = substr($this->str, $this->pos, $clen);
        $this->pos += $clen;
        if (!$this->expect('":')) {
            return null;
        }
        $colon2 = strpos($this->str, ':', $this->pos);
        $pcount = (int) substr($this->str, $this->pos, $colon2 - $this->pos);
        $this->pos = $colon2 + 2; // skip :{
        $out = 'O:' . $clen . ':"' . $class . '":' . $pcount . ':{';
        for ($i = 0; $i < $pcount; $i++) {
            $k = $this->parse_value();
            if ($this->failed) {
                return null;
            }
            $v = $this->parse_value();
            if ($this->failed) {
                return null;
            }
            $out .= $k . $v;
        }
        if (!$this->expect('}')) {
            return null;
        }
        return $out . '}';
    }
}

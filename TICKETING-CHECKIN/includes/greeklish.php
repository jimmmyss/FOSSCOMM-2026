<?php
/**
 * Greek to Greeklish / Latin converter
 * Handles Greek diphthongs (αυ, ευ, ου), accents, and uppercase/lowercase.
 */

class Greeklish {
    public static function convert(string $text): string {
        if (empty(trim($text))) {
            return '';
        }

        // Normalize Greek names before transliteration. Forms can contain all
        // caps or inconsistent casing; title-case each whitespace-delimited
        // name token so Greek digraphs transliterate consistently. Leave Latin
        // and mixed-script text untouched.
        if (function_exists('mb_convert_case') && preg_match('/\p{Greek}/u', $text)) {
            $text = preg_replace_callback('/[^\s]+/u', static function (array $match): string {
                $token = $match[0];
                if (!preg_match('/\p{Greek}/u', $token)) {
                    return $token;
                }

                return mb_convert_case(mb_strtolower($token, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
            }, $text);
        }

        // Clean accents and normalise
        $accents = [
            'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω',
            'ϊ' => 'ι', 'ΐ' => 'ι', 'ϋ' => 'υ', 'ΰ' => 'υ',
            'Ά' => 'Α', 'Έ' => 'Ε', 'Ή' => 'Η', 'Ί' => 'Ι', 'Ό' => 'Ο', 'Ύ' => 'Υ', 'Ώ' => 'Ω',
            'Ϊ' => 'Ι', 'Ϋ' => 'Υ'
        ];
        $text = strtr($text, $accents);

        // Special diphthongs and letter combinations (e.g. μπ -> b/mp, ντ -> nt/d, γγ -> ng, γκ -> gk)
        $rules = [
            // Combinations
            'μπ' => 'mp', 'Μπ' => 'Mp', 'ΜΠ' => 'MP',
            'ντ' => 'nt', 'Ντ' => 'Nt', 'ΝΤ' => 'NT',
            'γγ' => 'ng', 'Γγ' => 'Ng', 'ΓΓ' => 'NG',
            'γκ' => 'gk', 'Γκ' => 'Gk', 'ΓΚ' => 'GK',
            'τσ' => 'ts', 'Τσ' => 'Ts', 'ΤΣ' => 'TS',
            'τζ' => 'tz', 'Τζ' => 'Tz', 'ΤΖ' => 'TZ',
            'ου' => 'ou', 'Ου' => 'Ou', 'ΟΥ' => 'OU',
            'αυ' => 'av', 'Αυ' => 'Av', 'ΑΥ' => 'AV',
            'ευ' => 'ev', 'Ευ' => 'Ev', 'ΕΥ' => 'EV',
            'ψ'  => 'ps', 'Ψ'  => 'Ps',
            'ξ'  => 'x',  'Ξ'  => 'X',
            'θ'  => 'th', 'Θ'  => 'Th',
            'ch' => 'ch', 'χ'  => 'ch', 'Χ' => 'Ch',
        ];
        $text = strtr($text, $rules);

        // Individual letters mapping
        $charMap = [
            'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z',
            'η' => 'i', 'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n',
            'ο' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't',
            'υ' => 'y', 'φ' => 'f', 'ω' => 'o',
            'Α' => 'A', 'Β' => 'V', 'Γ' => 'G', 'Δ' => 'D', 'Ε' => 'E', 'Ζ' => 'Z',
            'Η' => 'I', 'Ι' => 'I', 'Κ' => 'K', 'Λ' => 'L', 'Μ' => 'M', 'Ν' => 'N',
            'Ο' => 'O', 'Π' => 'P', 'Ρ' => 'R', 'Σ' => 'S', 'Τ' => 'T',
            'Υ' => 'Y', 'Φ' => 'F', 'Ω' => 'O'
        ];

        return strtr($text, $charMap);
    }
}

<?php
/**
 * Práce s českým textem.
 */
declare(strict_types=1);

/**
 * Malá písmena bez diakritiky – pro vyhledávání (máma nemusí psát háčky).
 * Nezávisí na rozšíření intl, které na VPS nemusí být.
 */
function text_fold(string $text): string
{
    static $map = [
        'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n',
        'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y',
        'ž' => 'z', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ľ' => 'l', 'ĺ' => 'l', 'ŕ' => 'r',
        'ô' => 'o', 'ß' => 'ss',
    ];
    $text = strtr(mb_strtolower($text), $map);
    $text = preg_replace('/[^a-z0-9]+/u', ' ', $text) ?? '';
    return trim($text);
}

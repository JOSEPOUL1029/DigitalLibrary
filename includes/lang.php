<?php
declare(strict_types=1);
// Lugha: English ni default; chaguo linahifadhiwa kwenye cookie.
$lang = $_GET['lang'] ?? $_COOKIE['lang'] ?? 'en';
define('LANG', $lang === 'sw' ? 'sw' : 'en');
if (isset($_GET['lang'])) {
    setcookie('lang', LANG, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
}

function t(string $en, string $sw): string
{
    return LANG === 'sw' ? $sw : $en;
}

function langSwitch(): string
{
    $html = '<span class="lang" style="white-space:nowrap">';
    foreach (['en' => 'English', 'sw' => 'Kiswahili'] as $code => $name) {
        $url = '?' . http_build_query(array_merge($_GET, ['lang' => $code]));
        $style = $code === LANG ? 'font-weight:700;text-decoration:underline' : 'text-decoration:none';
        $html .= '<a class="mx-1" style="' . $style . '" href="' . escapeHtml($url) . '">' . $name . '</a>';
    }
    return $html . '</span>';
}

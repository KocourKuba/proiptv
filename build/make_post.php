<?php
/**
 * Creates the Telegram post about a release from the russian changelog.
 * Usage: php -f build/make_post.php <full version>
 *
 * post.txt  - plain text, Telegram converts **bold** when the message is sent
 * post.html - the same with a heading, a link and a list: open it in a browser, copy all and paste
 */

$changelog = './build/changelog.russian.md';
$title = 'Обновление для плагина ProIPTV';

function fail($message)
{
    fwrite(STDERR, "ERROR: $message" . PHP_EOL);
    exit(1);
}

$version = isset($argv[1]) ? $argv[1] : '';
if ($version === '') {
    fail('usage: php -f build/make_post.php <full version>');
}

$lines = file($changelog, FILE_IGNORE_NEW_LINES);
if ($lines === false) {
    fail("can't read $changelog");
}

$entries = array();
$found = false;
foreach ($lines as $line) {
    $line = rtrim($line);
    if (strpos($line, '### ') === 0) {
        if ($found) {
            break;
        }
        $found = substr($line, -strlen(" $version")) === " $version";
    } else if ($found && $line !== '') {
        $entries[] = preg_replace('/^\s*-\s+/', '', $line);
    }
}

if (empty($entries)) {
    fail("no entries for version $version in $changelog");
}

$url = "https://github.com/KocourKuba/proiptv/releases/download/$version/dune_plugin_proiptv.$version.zip";

$text = "**$title**\r\n**Версия $version** ($url)\r\n";
$html = "<!DOCTYPE html>\n<html lang=\"ru\">\n<head><meta charset=\"utf-8\"><title>$title $version</title></head>\n<body>\n"
    . "<h3>$title</h3>\n<p><a href=\"$url\"><b>Версия $version</b></a></p>\n<ul>\n";
foreach ($entries as $entry) {
    $text .= "- $entry\r\n";
    $html .= '<li>' . htmlspecialchars($entry, ENT_NOQUOTES) . "</li>\n";
}
$html .= "</ul>\n</body>\n</html>\n";

if (file_put_contents('post.txt', $text) === false || file_put_contents('post.html', $html) === false) {
    fail("can't write the post");
}

echo 'telegram post: post.txt, post.html' . PHP_EOL;

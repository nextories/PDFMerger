<?php

error_reporting(E_ERROR | E_PARSE);

require_once __DIR__ . '/../PDFMerger.php';
require_once __DIR__ . '/../tcpdf/tcpdf.php';
require_once __DIR__ . '/../tcpdf/tcpdi.php';

use PDFMerger\PDFMerger;

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function closeEnough($actual, $expected)
{
    return abs($actual - $expected) < 0.01;
}

function pageSizes($pdf)
{
    $reader = new TCPDI();
    $count = $reader->setSourceData($pdf);
    check($count > 0, 'PDF should contain at least one page');

    $sizes = array();
    for ($page = 1; $page <= $count; $page++) {
        $template = $reader->importPage($page);
        $size = $reader->getTemplateSize($template);
        $sizes[] = array($size['w'], $size['h']);
    }
    return $sizes;
}

function checkPortraitLandscape($sizes, $message)
{
    check(closeEnough($sizes[0][0], 200 / 2.834645669) && closeEnough($sizes[0][1], 300 / 2.834645669), $message . ': first page');
    check(closeEnough($sizes[1][0], 400 / 2.834645669) && closeEnough($sizes[1][1], 200 / 2.834645669), $message . ': second page');
}

function checkFixturePageSizes($sizes, $message)
{
    check(count($sizes) === 4, $message . ': expected four pages');
    checkPortraitLandscape(array($sizes[0], $sizes[1]), $message . ' first source');
    checkPortraitLandscape(array($sizes[2], $sizes[3]), $message . ' second source');
}

$fixtureDir = __DIR__ . '/fixtures';
$classic = $fixtureDir . '/classic.pdf';
$xrefStream = $fixtureDir . '/xref-stream.pdf';
check(strpos(file_get_contents($xrefStream), '/Index [0 9]') !== false, 'xref-stream fixture must contain /Index [0 9]');
check(strpos(file_get_contents($classic), "xref\n0 8\n") !== false, 'classic fixture must contain a classic xref table');

$merged = (new PDFMerger())
    ->addPDF($classic)
    ->addPDF($xrefStream)
    ->merge('string');
check(is_string($merged), 'String merge should return PDF data');
$mergedSizes = pageSizes($merged);
checkFixturePageSizes($mergedSizes, 'String merge');

$output = tempnam(sys_get_temp_dir(), 'pdfmerger-');
try {
    check((new PDFMerger())->addPDF($xrefStream)->merge('file', $output) === true, 'File merge should return true');
    check(is_file($output), 'File merge should create the requested file');
    $fileSizes = pageSizes(file_get_contents($output));
    check(count($fileSizes) === 2, 'File merge should preserve both pages');
    checkPortraitLandscape($fileSizes, 'File merge');
} finally {
    if (is_file($output)) {
        unlink($output);
    }
}

$selected = (new PDFMerger())->addPDF($xrefStream, '2,1')->merge('string');
$selectedSizes = pageSizes($selected);
check(count($selectedSizes) === 2, 'Page selection should preserve both requested pages');
check(closeEnough($selectedSizes[0][0], 400 / 2.834645669) && closeEnough($selectedSizes[0][1], 200 / 2.834645669), 'Page selection 2,1 should put landscape first');
check(closeEnough($selectedSizes[1][0], 200 / 2.834645669) && closeEnough($selectedSizes[1][1], 300 / 2.834645669), 'Page selection 2,1 should put portrait second');

check(TCPDF_FONTS::unichr(0x20AC) === "\xE2\x82\xAC", 'unichr should encode the euro codepoint');
check(TCPDF_FONTS::unichr(0x1F600) === "\xF0\x9F\x98\x80", 'unichr should encode a supplementary codepoint');
check(TCPDF_FONTS::unichr('') === "\0", "unichr('') should remain NUL for PHP 7.4 compatibility");

echo "PDFMerger regression tests passed\n";

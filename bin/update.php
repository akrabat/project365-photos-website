#!/usr/bin/env php
<?php declare(strict_types=1);

use Project365\PageCreator;
use Project365\PhotoFetcher;
use Project365\Publisher;

require __DIR__ . '/../vendor/autoload.php';

$usage = "Usage: bin/update.php [--env-file=PATH] [YEAR ...]\n";

$options = getopt('', ['env-file:'], $restIndex);
$years = array_slice($argv, $restIndex) ?: [date('Y')];

foreach ($years as $year) {
    if (!preg_match('/^\d{4}$/', $year)) {
        fwrite(STDERR, "Invalid year: $year\n" . $usage);
        exit(1);
    }
}

if (isset($options['env-file'])) {
    $vars = parse_ini_file($options['env-file'], false, INI_SCANNER_RAW);
    if ($vars === false) {
        fwrite(STDERR, "Cannot read env file {$options['env-file']}\n");
        exit(1);
    }
    foreach ($vars as $name => $value) {
        putenv("$name=$value");
    }
}

foreach (['FLICKR_API_KEY', 'FLICKR_USER_ID', 'OUTPUT_DIR'] as $name) {
    if ((string)getenv($name) === '') {
        fwrite(STDERR, "Missing $name\n" . $usage);
        exit(1);
    }
}

$appDir = dirname(__DIR__);

try {
    $publisher = new Publisher((string)getenv('OUTPUT_DIR'));
    $publisher->copyFilesFromDirectory("$appDir/assets");
    $fetcher = new PhotoFetcher();

    foreach ($years as $year) {
        try {
            $photos = $fetcher->fetchPhotosForYear($year, (string)getenv('FLICKR_USER_ID'));
        } catch (Exception $e) {
            error_log("Could not fetch photos for $year: " . $e->getMessage());
            if ($publisher->hasFile("$year.html")) {
                continue;
            }
            $photos = ['photo' => []];
        }

        $html = (new PageCreator())->createYearPage($year, $photos, "$appDir/templates");
        $publisher->writeFile("$year.html", $html);

        echo date('Y-m-d H:i:s') . " Wrote $year.html (" . count($photos['photo']) . " photos)\n";
    }
} catch (Exception $e) {
    error_log('Failed: ' . $e->getMessage());
    exit(1);
}

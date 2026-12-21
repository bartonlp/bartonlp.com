#!/usr/bin/php
<?php
// If $argv[1] is 'remove' and the file exists then it is rewritten.
// if $argv[1] or $argv[2] is 'echo' then the new sitemap.xml is echoed to stdout.

$_site = require_once '/var/www/vendor/bartonlp/site-class/src/autoload.php';
$path = $_site->path ?? null;
$other = "$path/other";
date_default_timezone_set('America/New_York');
$date = date("Y-m-d");

// If the gz file already exists check to see if $argv[1] == 'remove' if it is not then we exit and
// do nothing. Otherwise we do the rest of the program and create a new gz file.

if(is_file("$other/Sitemap.$date.xml.gz")) {
  if(($argv[1] ?? null) !== 'remove') {
    echo "The Sitemap.xml file is up to date. Exiting and doing nothing\n";
    exit();
  }
}

$files = file_get_contents($path . "/sitemap-new.txt") ?? false;
$files = json_decode($files);
if($files === null) exit("Can not json_decode, the value is zero\n");

$sitemap = <<<EOF
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
    xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9
        http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd">

EOF;

foreach($files as $file) {
  $thisfile = $file->item;
  $frequency = $file->frequency ?? 'monthly';
  $priority = $file->priority ?? '0.5';

  if($thisfile === '') {
    continue;
  }

  $sitemap .= "\t<url>\n\t\t<loc>https://www.{$_site->siteDomain}/{$thisfile}</loc>\n";

  $filename = $path . "/$thisfile";
  
  if(is_file($filename)) {
    $modified = filemtime($filename);

    if($modified !== false) {
      $time = gmdate("Y-m-d\TH:i:s\Z", $modified);
      $sitemap .= "\t\t<lastmod>$time</lastmod>\n";
    }
  }

  $sitemap .= "\t\t<changefreq>$frequency</changefreq>\n";
  $sitemap .= "\t\t<priority>$priority</priority>\n";
  $sitemap .= "\t</url>\n";
}
$sitemap .= "</urlset>\n";

function create_gzip($file_path) {
  // Name of the file we're compressing
  $file = $file_path;

  // Name of the gz file we're creating
  $gzfile = $file_path . '.gz';

  // Open the gz file (w9 is the highest compression)
  $fp = gzopen($gzfile, 'w9');

  // Compress the file
  gzwrite($fp, file_get_contents($file));

  // Close the gz file and we're done
  gzclose($fp);
}

rename("$path/Sitemap.xml", "$other/Sitemap.$date.xml");
create_gzip("$other/Sitemap.$date.xml");
unlink("$other/Sitemap.$date.xml");

file_put_contents("$path/Sitemap.xml", $sitemap);

// Cull the field to only three

exec("find $other -mtime +3 -exec rm '{}' \;");

// If $argv[1] or $argv[2] is 'echo' display the $sitemap.
// Note $argv[1] could be 'remove'.

if(($argv[1] ?? '') == "echo" || ($argv[2] ?? '') == "echo") {
  echo $sitemap;
}

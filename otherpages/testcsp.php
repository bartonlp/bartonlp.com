<?php
$_site = require_once "/var/www/vendor/bartonlp/site-class/src/autoload.php";
//vardump("site", $_site);
$S = new SiteClass($_site);
//vardump("S", $S);

$logfile = "https://bartonlp.com/otherpages/csp-errors.log";
$content = file_get_contents($logfile);

if($content === false) {
  exit("Could not read $logfile");
}

$entries = preg_split(
  '/(?=^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}: ip=)/m',
  trim($content),
  -1,
  PREG_SPLIT_NO_EMPTY
);

$output = [];

foreach($entries as $entry) {
  $lines = preg_split('/\R/', $entry);
  $firstLine = trim($lines[0] ?? "");
  //echo "first: $firstLine<br>";
  $firstLine = preg_replace(
                            ['/,\s*agent=/', '~,\s*page=~'],
                            ["\nagent=", "\npage="],
                            $firstLine
                           );
  /*
   * Find lines such as:
   * [document-uri] => https://www.bartonphillips.com/
   */
  preg_match_all(
    '/^\s*\[([^\]]+)\]\s*=>\s*(.*?)\s*$/m',
    $entry,
    $matches,
    PREG_SET_ORDER
  );

  $items = [];

  foreach($matches as $match) {
    $key = trim($match[1]);
    $value = trim($match[2]);

    if($key === "csp-report" || $value === "stdClass Object") {
      continue;
    }

    if($key === "original-policy") {
      $items[] = "\toriginal-policy:";

      $directives = array_filter(
                                 array_map("trim", explode(";", $value))
                                );

      foreach($directives as $directive) {
        $items[] = "\t\t$directive;";
      }

      continue;
    }

    $items[] = "\t$key: $value";
  }

  if(empty($items)) {
    continue;
  }

  $output[] =
    "$firstLine\n" .
    implode("\n", $items);
}

$S->css = <<<EOF
.csp-output {
  font-family: monospace;
  font-size: 16px;
  line-height: 1.5;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
EOF;
$S->title = "CSR Report";
$S->banner = "<h1>{$S->title}</h1>";

if($output === []) {
  $mylog = "<span style='font-size: 35px;'>No CSP Errors</span>";
} else {
  $mylog = htmlspecialchars(
                            implode("\n\n", $output),
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            "UTF-8"
                           );
}

[$top, $bottom] = $S->getPageTopBottom();

echo <<<EOF
$top
<hr>
<pre class="csp-output">
$mylog
</pre>
<hr>
$bottom
EOF;

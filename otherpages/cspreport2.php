<?php

$_site = require_once "/var/www/vendor/bartonlp/site-class/src/autoload.php";
//vardump("site", $_site);
$S = new SiteClass($_site);
//vardump("S", $S);
if($_POST['start']) {
  $csp = file_get_contents("https://bartonlp.com/otherpages/csp-errors.log");
  
  $log = explode(", ", $csp);
  foreach($log as $v) {
    $x .= "<tr><td>$v</td></tr>";
  }
  $log = "<table border='1'>$x</table>";
  echo $log;
  exit;
}

$S->title = "CSP";
$S->banner = "<h1>CSP Report</h1>";
$S->b_inlineScript = <<<EOF

function startUp() {
  //console.log("this is start");
  $.ajax({
    url: "cspreport2.php",
    data: {start: "start"},
    type: 'post',
    success: function(data) {
      console.log("data: ", data);
      $("#mytable").html(data);
    },
    error: function(err) {
      console.log("ERROR: ", err);
    }
  });
}
EOF;

[$top, $bottom] = $S->getPageTopBottom();

echo <<<EOF
$top
<button onclick="startUp()">Start</button>
<div id="mytable"></div>
$bottom
EOF;

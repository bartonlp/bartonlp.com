<?php
// This now is in https://bartonlp.com/otherpages/webstats.php. I no
// longer use symlinks and the cumbersom rerouting logic is gone. Now webstats.php is called with
// ?blp=8653&site={siteDomain}. The GET grabs the site and puts it into $site. The post is called via
// the <select> and grabs the site a location header call which in turn does a new GET.
// This file still uses webstats.js and webstats-ajax.php.
// This uses setupjava.i.php to pass the variable needed to the javascript.
// setupjava.i.php loads defines.php which has all the defines.

// IMPORTANT: we force 'noGeo' true so we do not load it in SiteClass::getPageHead()
// We use map.js instead of geo.js
// NOTE: I have made webstats.json to add $_site. // BLP 2026-09-09 - this is a REAL json!

$WEBSTATS_DEBUG = false;

$_site = require_once getenv("SITELOADNAME");
ErrorClass::setDevelopment(true);

// Gather info in case of an error.

$S = new SiteClass($_site);

// Handle the POST from the selection form.

if(isset($_POST['submit'])) {
  $site = $_POST['site'];
  header("location: webstats.php?blp=8653&site=$site");
  exit();
}

// Check for magic 'blp'.

$blp = $_GET['blp'] ?? '';

if($blp !== '8653') {
  throw new \RuntimeException("webstats.php: NO SECRET ($blp), line=" . __LINE__);
}

// Check for $_GET['site'] 

$allowedSites = [
                 'bartonlp.org',
                 'bartonphillips.com',
                 'swam.us',
                 'bonnieburch.com',
                 'bonnieburch.com/marathon',
                 'bartonphillips.net',
                 'jt-lawnservice.com'
                ];

$site = $_GET['site'] ?? '';

if(!in_array($site, $allowedSites, true)) {
  throw new \RuntimeException("webstats.php: Invalid site ($site), line=" . __LINE__);
}

$site = "/var/www/$site";

$s = json_decode(stripComments(file_get_contents("$site/mysitemap.json")));

$_site->siteName = $s->siteName ?? null;
$_site->memberTable = $s->memberTable ?? null;

$specialDate = $_GET['date'] ?? null;

if($WEBSTATS_DEBUG) $hrStart = hrtime(true);

// Now make the webstats.json ->cspMode
$_site->cspMode = (json_decode(file_get_contents("webstats.json")))->cspMode;

// Wrap this in a try to see if the constructor fails

try {
  $_site->noGeo = true; // Don't do geo.js

  unset($S);
  
  $S = new SiteClass($_site);
} catch(\Throwable $e) {
  throw new \RuntimeException("webstats.php: constructor FAILED, ".
                              " line=". __LINE__);
}

$T = new dbTables($S); // My table class

$today = date("Y-m-d");

// Get the fingerprints from the myfingerprints.php file.

$myfingerprints = require_once "/var/www/bartonphillips.net/myfingerprints.php";

// The geo fix up.
$mygeofixup = function(&$cellStr, &$row) use ($today, $myfingerprints) {
  foreach($myfingerprints as $key=>$val) {
    if($row['finger'] == $key) {
      $cellStr = preg_replace("~(<td class='geo_finger)'>~", "$1 ME'>", $cellStr);
    }
  }

  if(strpos($row['lasttime'], $today) === false) {
    $age = 'OLD';
  } else {
    $age = 'TODAY';
  }

  $cellStr = preg_replace("~(<td class='geo_lasttime)'>~", "$1 $age'>", $cellStr);
};

$sql = "select lat, lon, finger, ip, created, lasttime ".
       "from $S->masterdb.geo ".
       "where site=:site order by lasttime desc";

$params = [':site'=>$S->siteName];

$mygeo = $T->maketable($sql, ['callback'=>$mygeofixup,
                            'prefix'=>'geo_',
                            'attr'=>['id'=>'mygeo', 'border'=>'1'],
                           ], true, $params
                    );

if($mygeo === false) {
  $mygeo = "<h3 class='noNewData'>No Geographic Data</h3>";
} else {
  $mygeo = $mygeo[0] ?? '';
  $mygeo =<<<EOF
<div class="scrolling">
$mygeo
</div>
EOF;
}

$geotbl = <<<EOF
<h2 id="table6">From table <i>geo</i></h2>
<a href="#analysis-info">Next</a>
<div id="geotable">
  <div id="outer">
    <div id="geocontainer"></div>
    <button id="removemsg">Click to remove map image</button>
  </div>
  <p id="geomsg"></p>
  $mygeo
</div>
EOF;

// blpphone fix up
$blpphone = function(&$cellStr, &$row) {
  $home = ($row['myIp'] == '195.252.232.86') ? 'home' : 'inmyip';
  $cellStr = preg_replace("~(<td class='blp_myIp)'>~", "$1 $home'>", $cellStr);
};

$sql = "select myip as myIp, createtime as Created, lasttime as Last from $S->masterdb.myip order by lasttime";

$myip = $T->maketable($sql, ['callback'=>$blpphone, 'prefix'=>'blp_', 'attr'=>['id'=>'blpid', 'border'=>'1']], true);

if($myip === false) {
  throw new \RuntimeException("webstats.php: \$myip === false, " . __LINE__);
}

$myip = $myip[0] ?? '';

$creationDate = date("Y-m-d H:i:s T");

if(!$myip) {
  $myip = "<h2 class='noNewData'>No New Data Today</h2>";
}

$page = <<<EOF
<hr/>
<h2 id="table1">From table <i>myip</i></h2>
<a href="#table2">Next</a>
<p>These are the IP Addresses used by the Webmaster.<br>
When these addresses appear in the other tables they are in
<span class="black-green">BLACK</span>
or <span id="white-green">WHITE</span> if my home IP.</p>
$myip
EOF;

// logagentCallback
$logagentCallback = function(&$cellStr, &$row) {
$ip = escapeapos($row['IP']);

$cellStr = preg_replace("~(<td class='log_IP'>)~", "$1<span>$ip</span><", $cellStr);
};

$sql = "select ip as IP, agent as Agent, finger as Finger, ".
       "count as Count, lasttime as LastTime ".
       "from $S->masterdb.logagent ".
       "where site=:site and lasttime>=current_date() ".
       "order by lasttime desc";

$params = [':site'=>$S->siteName];

$logagent = $T->maketable($sql, ['callback'=>$logagentCallback,
                                 'prefix'=>'log_',
                                 'attr'=>['id'=>'logagent', 'border'=>'1'],
                                ], true, $params
                         );

if($logagent === false) {
  throw new \RuntimeException("webstats.php: \$logagent === false, " . __LINE__);
}

$logagent = $logagent[0] ?? '';

if(!$logagent) {
  $logagent = "<h2 class='noNewData'>No New Data Today</h2>";
} else {
  $logagent = <<<EOF
<div class="scrolling">
$logagent
</div>
EOF;
}

$page .= <<<EOF
<h2 id="table2">From table <i>logagent</i> for today</h2>
<a href="#table3">Next</a>
<h4>Showing $S->siteName for today</h4>
$logagent
EOF;

$sql = "select filename as Page, realcnt as 'Real', ".
"(count - realcnt) as 'Bots', lasttime as LastTime ".
"from $S->masterdb.counter ".
"where site=:site and lasttime>=current_date() ".
"order by lasttime desc";

$params = [':site'=>$S->siteName];

$counter = $T->maketable($sql, ['attr'=>['id'=>'counter', 'border'=>'1'],
                               ], true, $params
                        );

$counter = $counter[0] ?? '';

if($counter === '') {
  $counter = "<h3 class='noNewData'>No New Data Today</h2>";
} else {
  $counter =<<<EOF
<div class="scrolling">
$counter
</div>
EOF;
}

$page .= <<<EOF
<h2 id="table3">From table <i>counter</i> for today</h2>
<a href="#table4">Next</a>
<h4>Showing $S->siteName grand TOTAL hits since last reset for pages viewed today</h4>
<p>'real' is the number of non-bots and 'bots' is the number of robots.</p>
$counter
EOF;

if($S->siteName !== "bartonphillips.net") {
  // Start make daycount

  $mask = TRACKER_START | TRACKER_LOAD | TRACKER_TIMER | BEACON_VISIBILITYCHANGE
        | BEACON_PAGEHIDE | BEACON_BEFOREUNLOAD;

  $sql = "select date(lasttime) as Day, count(*) as Total, ".
         "sum(case when difftime is not null and difftime != '' and difftime != '0' then 1 else 0 end) as `Real`, ".
         "sum(case when difftime is null or difftime = '' or difftime = '0' then 1 else 0 end) as Bots, ".
         "sum(case when (isJavaScript & $mask) != 0 then 1 else 0 end) as Ajax, ".
         "count(distinct case when (isJavaScript & ". TRACKER_BOT .") = 0 ".
         "and isJavaScript != ". TRACKER_ZERO ." then ip end) as Visitors ".
         "from $S->masterdb.tracker ".
         "where site=:site ".
         "and lasttime >= current_date() - interval 6 day ".
         "and lasttime < current_date() + interval 1 day ".
         "and ip not in(select myIp from $S->masterdb.myip) ".
         "group by date(lasttime) order by Day desc";

  $S->sql($sql, [':site'=>$S->siteName]);

  $countTotal = $real = $bots = $ajax = $Visitors = 0;
  $strAr = [];

  while($row = $S->fetchrow('num')) {
    [$day, $total, $cntReal, $cntBots, $cntAjax, $visitor] = $row;

    $countTotal += $total;
    $real += $cntReal;
    $bots += $cntBots;
    $ajax += $cntAjax;
    $Visitors += $visitor;

    $strAr[] = "<tr><td>$day</td><td>$total</td><td>$cntReal</td>".
               "<td>$cntBots</td><td>$cntAjax</td><td>$visitor</td></tr>";
  }

  $str = implode("\n", $strAr);

  $hdr =<<<EOF
<table id='daycount' border='1'>
<thead>
<tr><th>Date</th><th>COUNT</th><th>REAL</th><th>BOTS</th><th>AJAX</th><th>VISITORS</th></tr>
</thead>
<tbody>
EOF;

  $ftr =<<<EOF
</tbody>
<tfoot>
<tr><th>Totals</th><td>$countTotal</td><td>$real</td><td>$bots</td><td>$ajax</td><td>$Visitors</td></tr>
</tfoot>
</table>
EOF;

  // Make the table from the head, body, and footer.

  $sevenday = $hdr . $str . $ftr;

  $page .= <<<EOF
<h2 id="table5">From table <i>tracker</i> for seven days</h2>
<a href="#table6">Next</a>
<h4>Showing $S->siteName for seven days</h4>
<p>Webmaster (me) is <span class="red">NEVER</span> counted.</p>
<ul>
<li><b>COUNT</b> is the sum of <b>REAL</b> and <b>BOTS</b>, the total number of accesses (HITS).
<li><b>REAL</b> is the number of accesses that actually spent some time on our site (\$diff not empty).
<li><b>BOTS</b> is the number of robots.
<li><b>AJAX</b> is the number of accesses that came via <i>JavaScript</i> (via the 'tracker' table).
This does not count <b>BOTS</b>.
<li><b>VISITORS</b> is the number of distinct IP addresses that are not <b>BOTS</b> (via the 'tracker' table <b>AJAX</b>).
</ul>
<p><b>AJAX</b> counts only non <b>BOTS</b> accesses (POST) from <i>JavaScript</i>. <b>Visitors</b>
 is the number of unique IP addresses.</p>
$sevenday
EOF;
} else {
  $page .= <<<EOF
<h2 id="table4">From table <i>daycount</i> for today</h2>
<h3 class="red">We Do Not Count <i>daycount</i> For $S->siteName</h3>
<a href="#table5">Next</a>
EOF;
}
// End make daycount

try {
  $analysis = file_get_contents("/var/www/bartonphillips.net/analysis/$S->siteName-analysis.i.txt");
} catch(\Throwable $e) {
  throw new \RuntimeException("webstats.php: $S->siteName-analysis.i.txt NOT FOUND, " . __LINE__);
}

$tracker = <<<EOF
<div id='trackerdiv' class="scrolling">
</div>
EOF;
  
$date = date("Y-m-d H:i:s T");

$form = <<<EOF
<form action="webstats.php" method="post">
  Select Site:
  <select id="select" name='site'>
    <option value="bartonlp.org">BartonlpOrg</option>
    <option value="bartonphillips.com">Bartonphillips</option>
    <option value="swam.us">Swam</option>
    <option value="bonnieburch.com">Bonnieburch</option>
    <option value="bonnieburch.com/marathon">Marathon</option>
    <option value="bartonphillips.net">Bartonphillips.net</option>
    <option value="jt-lawnservice.com">JT-Lawnservice</option>
  </select>

  <button type="submit" name='submit'>Submit</button>
</form>
EOF;

if($WEBSTATS_DEBUG) {
  $hrEnd = hrtime(true);
  $serverdate = date("Y-m-d_H_i_s");
  header("Server-Timing: date;desc=$serverdate");
  header("Server-Timing: time;desc=Test_Timing;dur=" . ($hrEnd - $hrStart), false);
}

$S->cssLink = ["https://bartonphillips.net/css/newtblsort.css", "/otherpages/css/webstats.css"];

// This require sets up the constants needed by webstats.js.

require "/var/www/bartonlp.com/otherpages/setupjava.i.php";
// NOTE: $S->h_inlineScript has already been set in setupjava.i.php
// so this must be an addition ".=".
$S->h_inlineScript .= <<<EOF
var thedate = "$specialDate";
EOF;

$S->h_script = <<<EOF
<script src="https://bartonphillips.net/tablesorter-master/dist/js/jquery.tablesorter.min.js"></script>
EOF;

$S->b_script = <<<EOF
<script src='https://bartonlp.com/otherpages/js/webstats.js'></script>
<script src="https://bartonphillips.net/js/maps.js"></script>
<script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyA6GtUwyWp3wnFH1iNkvdO9EO6ClRr_pWo&callback=initMap&libraries=marker"></script>
EOF;

$S->title = "Web Statistics";
$S->banner = "<h1>Web Stats For <b>$S->siteName</b></h1>";

// At this point $page has everything up to tracker info.
// Render the page.

[$top, $bottom] = $S->getPageTopBottom();

echo <<<EOF
$top
$form
<main>
<p>$date</p>
<ul>
  <li><a href="#table1">Goto table: myip</a></li>
  <li><a href="#table2">Goto Table: logagent</a></li>
  <li><a href="#table3">Goto Table: counter</a></li>
  <li><a href="#table4">Goto Table: daycount Info</a></li>
  <li><a href="#table5">Goto Table: tracker</a></li>
  <li><a href='#table6'>Goto Table: geo</a></li>
  <li><a href='#analysis-info'>Goto Analysis Info</a></li>
</ul>

<div id='tables'> <!-- tables -->

$page

<h2 id="table5">From table <i>tracker</i> today</h2>
<a href="#table6">Next</a>
<h4>Only Showing $S->siteName</h4>
<details>
<summary>Tracker and Bot Information</summary>
<div>The header column <b>js</b> is hex.
<span class="red">Red</span> indicates that items were via <i>JavaScript</i>.
<ul>
<li>1=<b>Start</b>, 2=<b>Load</b> : via <i>JavaScript</i>
<li>4=<b>Normal</b> : <i>JavaScript</i> puts the image into the &lt;header&gt; which causes a GET of the image.
<li>8=<b>NoScript</b> : via <i>JavaScript</i>
<li>0x10=<b>PageHide</b>, 0x20=<b>Unload</b>, 0x40=<b>BeforeUnload</b> : 0x80=<b>VisChange</b> : via <i>JavaScript</i> (beacon.php)
<li>0x100=<b>Timer</b> hits once every 10 seconds via ajax : via <i>JavaScript</i>
<li>0x200=<b>BOT</b> : <i>via SiteClass</i>
<li>0x400=<b>Csstest</b> : <i>via .htaccess RewriteRule</i>
<li>0x800=<b>isMe</b> : <i>via SiteClass</i>
<li>0x1000=<b>Proxy</b> : <i>via goto.php</i>
<li>0x2000=<b>GoAway</b> : <i>via tracker.php</i> (Unexpected event)
<li>0x8000=<b>ADDED</b> : <i>via CRON</i> (checktracker2.php. Always with <b>BOT</b>)
<li>0x10000=<b>ROBOT</b> : <i>via robots.php</i>
<li>0x20000=<b>SITEMAP</b> : <i>via sitemap.php</i>
</ul>
<p>All of the items marked (via <i>JavaScript</i>) are events.<br>
The 'starttime' field is done via PHP when the file is loaded.</p>
</div>
<div>
The 'botAsBits' field has the following values:
<ul>
<li><b>Robots</b>: the 'robots'
<li><b>Sitemap</b>: the 'sitemap'
<li><b>Siteclass</b>: the 'siteclass'
<li><b>ZBot</b>: the 'zbot'
<li><b>Goodbot</b>: the 'good bot'
<li><b>Counted</b>: the 'counted'
<li><b>Match</b>: the 'match'
<li><b>NoAgent</b>: the 'no agent'
<li><b>VisChange</b>: the 'vis change'
<li><b>PageHide</b>: the 'page hide'
<li><b>BeforeUnload</b>: the 'before unload'
<li><b>Unload</b>: the 'unload'
<li><b>CronZero</b>: the 'cron zero'
<li><b>CronVischange</b>: the 'cron vis change'
<li><b>HasDifftime</b>: the 'has diff time'
<li><b>HasFinger</b>: the 'has finger'
<li><b>HasInteraction</b>: the 'has interaction'
<li><b>IsMeFalse</b>: the 'is me false'
<li><b>BotsForced</b>: the 'bots forced'
<li><b>BOT</b>: the 'bot'
</ul>
<p>The above can be a comma seperated list like: 'robot,sitemap,counted'.<br>
If the Database class does not find that the client was a robot (and the client was not ME) it sets the 'isJavaScript' field in the database
as TRACKER_ZERO (0). Every 15 minutes a cron job, checktracker.php, looks at the tracker table to see if there are any TRACKER_ZEROs.
If there are it changes them to TRACKER_CHECKTRACKER ored with TRACKER_BOT (0x8000 | 0x200).<br>
Header column <b>js</b> with TRACKER_ZERO will be changed to 0x8200 after 15 minutes.
These are show as <b>ADDED</b> items in the <b>js</b> columb and are <b>curl</b> or something like <b>curl</b> (wget, lynx, etc)
and counted as a <b>BOT</b>.
Such items have no header image or csstest interaction. They simply grab the
file and disect it. They don't try to get images or any css and they definetly don't use <i>JavaScript</i>.
</p>
</div>
</details>
$tracker

$geotbl

</div> <!-- tables -->
<div id="analysis-info">
<hr>
$analysis
</div>
<hr>
</main>
</div>
$bottom
EOF;

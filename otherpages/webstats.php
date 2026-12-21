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
$S = new SiteClass($_site);

// Gather info in case of an error.

if(isset($_POST['submit'])) {
  $site = $_POST['site']; // site is the siteName!
  header("location: webstats.php?blp=8653&site=$site");
  exit();
}

// Check for $_GET['site'] 

if($site = ($_GET['site'] ?? null)) { 
  if(str_contains($site, "http")) { 
    $site = basename($site);
    throw new \RuntimeException("webstat.php ERROR: 'site' should not have http, site=$site, REMOVED line=". __LINE__);
  }
  
  $site = "/var/www/$site";

  // Get the mysitemap.json from the siteDomain that called webstats.
  // We want the siteName and memberTable info only.
  // This sets up the siteName for the selected site.

  // This can be an error due to file_get_contents.
  $s = json_decode(stripComments(file_get_contents("$site/mysitemap.json")));

  $_site->siteName = $s->siteName ?? null; // Get the siteName
  $_site->memberTable = $s->memberTable ?? null; // and memberTable

  $specialDate = $_GET['date'] ?? null;
} else {
  // $_GET['site'] not set. NO $site
  
  throw new \RuntimeException("webstats.php: no site, line=". __LINE__);
}

// Check for magic 'blp'. If not found check if one of my recent ips. If not justs 'Go Away'
// The magic comes only from adminsites.php or aboutwebsite.php

if(($_GET['blp'] ?? '') !== '8653') {
  throw new \RuntimeException("webstats.php: NO SECRET ({$_GET['blp']}), line= " . __LINE__);
} 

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

// Now we finally have $S from SiteClass so we can check if this is a bot.
// At this point I know that blp==8653

if($_GET['blp'] != '8653' && $S->isBot) {
  $hexBotAsBits = dechex($S->botAsBits);
  throw new \RuntimeException("webstats.php: BOT_RESTRICTED: ".
                              "blp={$_GET['blp']}, botAsBits=$hexBotAsBits, line=" . __LINE__);
}

$today = date("Y-m-d");

// Get the fingerprints from the myfingerprints.php file.

$myfingerprints = require_once "/var/www/bartonphillips.net/myfingerprints.php";

$T = new dbTables($S); // My table class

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

$tbl = $T->maketable($sql, ['callback'=>$mygeofixup,
                            'prefix'=>'geo_',
                            'attr'=>['id'=>'mygeo', 'border'=>'1'],
                           ], true, $params
                    );

if($tbl === false) {
  throw new \RuntimeException("webstats.php: geo \$T === false, line=" . __LINE__);
}
$tbl = $tbl[0] ?? '';

$geotbl = <<<EOF
<h2 id="table9">From table <i>geo</i></h2>
<a href="#analysis-info">Next</a>
<div id="geotable">
  <div id="outer">
    <div id="geocontainer"></div>
    <button id="removemsg">Click to remove map image</button>
  </div>
  <p id="geomsg"></p>
  <div class="scrolling">
  $tbl
  </div>
</div>
EOF;

$geoTable = "<li><a href='#table9'>Goto Table: geo</a></li>";

// blpphone fix up
$blpphone = function(&$cellStr, &$row) {
  $home = ($row['myIp'] == '195.252.232.86') ? 'home' : 'inmyip';

  $cellStr = preg_replace("~(<td class='blp_myIp)'>~", "$1 $home'>", $cellStr);
};

$sql = "select myip as myIp, createtime as Created, lasttime as Last from $S->masterdb.myip order by lasttime";

$tbl = $T->maketable($sql, ['callback'=>$blpphone, 'prefix'=>'blp_', 'attr'=>['id'=>'blpid', 'border'=>'1']], true);

if($tbl === false) {
  throw new \RuntimeException("webstats.php: \$tbl === false, " . __LINE__);
}

$tbl = $tbl[0] ?? '';

$creationDate = date("Y-m-d H:i:s T");

if(!$tbl) {
  $tbl = "<h2 class='noNewData'>No New Data Today</h2>";
}
            
$page = <<<EOF
<hr/>
<h2>From table <i>myip</i></h2>
<p>These are the IP Addresses used by the Webmaster.<br>
When these addresses appear in the other tables they are in
<span class="black-green">BLACK</span>
or <span id="white-green">WHITE</span> if my home IP.</p>
$tbl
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

$tbl = $T->maketable($sql, ['callback'=>$logagentCallback,
                            'prefix'=>'log_',
                            'attr'=>['id'=>'logagent', 'border'=>'1'],
                           ], true, $params
                    );

if($tbl === false) {
  throw new \RuntimeException("webstats.php: \$tbl === false, " . __LINE__);
}

$tbl = $tbl[0] ?? '';

if(!$tbl) {
  $tbl = "<h2 class='noNewData'>No New Data Today</h2>";
} else {
  $tbl = <<<EOF
<div class="scrolling">
$tbl
</div>
EOF;
}

$page .= <<<EOF
<h2 id="table3">From table <i>logagent</i> for today</h2>
<a href="#table4">Next</a>
<h4>Showing $S->siteName for today</h4>
$tbl
EOF;

$sql = "select filename as Page, realcnt as 'Real', ".
       "(count - realcnt) as 'Bots', lasttime as LastTime ".
       "from $S->masterdb.counter ".
       "where site=:site and lasttime>=current_date() ".
       "order by lasttime desc";

$params = [':site'=>$S->siteName];

$tbl = $T->maketable($sql, ['attr'=>['id'=>'counter', 'border'=>'1'],
                           ], true, $params
                    );

$tbl = $tbl[0] ?? '';

if($tbl === '') {
  $tbl = "<h3 class='noNewData'>No New Data Today</h2>";
} else {
  $tbl =<<<EOF
<div class="scrolling">
$tbl
</div>
EOF;
}

$page .= <<<EOF
<h2 id="table4">From table <i>counter</i> for today</h2>
<a href="#table6">Next</a>
<h4>Showing $S->siteName grand TOTAL hits since last reset for pages viewed today</h4>
<p>'real' is the number of non-bots and 'bots' is the number of robots.</p>
$tbl
EOF;

// Start make daycount

$mask = TRACKER_START | TRACKER_LOAD | TRACKER_TIMER | BEACON_VISIBILITYCHANGE
        | BEACON_PAGEHIDE | BEACON_BEFOREUNLOAD;

$myIp = implode(",", preg_replace("~(\S+)~", "'$1'", $S->myIp));

$real = $bots = $ajax = $countTotal = 0;
$strAr = [];

$S->sql("select date(lasttime) ".
        "from $S->masterdb.tracker ".
        "where starttime>=current_date() - interval 7 day ".
        "and site=:site and not isJavaScript & ". TRACKER_BOT .
        " and isJavaScript != ".  TRACKER_ZERO .
        " and ip not in(:myIp) group by ip,date(lasttime)",
        [':site'=>$S->siteName, ':myIp'=>$myIp]
       );

// There should be ONE UNIQUE ip per row. So count them into the date.

$Visitors = 0;
$visitorsAr = [];
$i=0;

while([$date] = $S->fetchrow('num')) {
  $visitorsAr[$date] = ($visitorsAr[$date] ?? 0) + 1;
  ++$Visitors;
}

for($i=0; $i<7; ++$i) {
  $cntBots = $cntReal = $cntAjax = 0; // Local accumulators are reset each iteration.

  // Get the info for day number $i.
  
  $sql = "select difftime, date(lasttime), id, ip, isJavaScript from $S->masterdb.tracker where site=:site ".
         "and ip not in(:myIp) and date(lasttime)=current_date() - interval $i day order by ip desc";
  
  $S->sql($sql, [':site'=>$S->siteName, ':myIp'=>$myIp]);

  $cntAjax = $ajax = 0;
  
  while([$diff, $d, $id, $ip, $java] = $S->fetchrow('num')) {
    $dd = $d; // NOTE: save $d in $dd because when $S->fetchrow('num') returns NULL all of the array items are zero.
    
    if($java & $mask) {
      ++$cntAjax; // Ajax for date
      ++$ajax; // Total Ajax
    }

    // If $diff then count as real else count as bot.
    // $bots and $real are the footer totals.
    
    if(!$diff) {
      ++$cntBots;
      ++$bots;
    } else {
      ++$cntReal;
      ++$real;
    }
  }

  $visitor = $visitorsAr[$dd] ?? 0;

  $count = $cntBots + $cntReal;
  $countTotal += $count;
  $strAr[] = "<tr><td>$dd</td><td>$count</td><td>$cntReal</td><td>$cntBots</td><td>$cntAjax</td><td>$visitor</td></tr>";
}

$str = implode("\n", $strAr); // Turn the array into a string seperated by cr. This is the body of daycount.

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

$tbl = $hdr . $str . $ftr;
// End make daycount

if($S->siteName === "Bartonphillips.net") {
  $page .= <<<EOF
<h2 id="table6">We Do Not Count <i>daycount</i> For $S->siteName</h2>
<a href="#table7">Next</a>
EOF;
} else {
  $page .= <<<EOF
<h2 id="table6">From table <i>tracker</i> for seven days</h2>
<a href="#table7">Next</a>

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
 is the number of unique IP addresses that are not <b>BOTS3</b>.</p>
$tbl
EOF;
}

try {
  $analysis = file_get_contents("/var/www/bartonphillips.net/analysis/$S->siteName-analysis.i.txt");
} catch(\Throwable $e) {
  throw new \RuntimeException("webstats.php: $S->siteName-analysis.i.txt NOT FOUND, " . __LINE__);
}

$analysisGoto = "<li><a href='#analysis-info'>Goto Analysis Info</a></li>";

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

$botsnext = "<a href='#table9'>Next</a>";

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
   <li><a href="#table3">Goto Table: logagent</a></li>
   <li><a href="#table4">Goto Table: counter</a></li>
   <li><a href="#table6">Goto daycount Info</a></li>
   <li><a href="#table7">Goto Table: tracker</a></li>
$geoTable
$analysisGoto
</ul>

<div id='tables'> <!-- tables -->

$page
<h2 id="table7">From table <i>tracker</i> today</h2>
<a href="#table8">Next</a>
<h4>Only Showing $S->siteName</h4>
<div>The header column <b>js</b> is hex. <span class="red">Red</span> indicates that items were via <i>JavaScript</i>.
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
</dir>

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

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

//$DEBUG = true;

// This function does a RAW PDO insert (or what ever is in $sql) but it does not return anything.

function insertPdo($sql):void {
  global $_site;

  if($_site) {
    // Get the information from dbinfo: $envine, $database, $host, $user.

    extract((array)$_site->dbinfo);
  } else {
    $engine = "mysql";
    $database = $user = "barton";
    $host = "localhost";
  }

  error_log("webstats insertPdo: sql=$sql, line=". __LINE__);

  // Get the password from our secret location. This is the same location for the server and my HP
  // and rpi.

  $p = require("/home/barton/database-password");

  try {
    $pdo = new PDO("$engine:dbname=$database; host=$host; user=$user; password=$p");
    $pdo->query($sql);
  } catch(Exception $e) {
    $err = $e->getCode();
    $errmsg = $e->getMessage();
    error_log("webstats insertPdo: err=$err, errmsg=$errmsg, pdo=$pdo, sql=$sql, line=". __LINE__);
    throw($e);
  }
}

// Gather info in case of an error.

$xsite = $_SERVER['HTTP_HOST'];
$xagent = $_SERVER['HTTP_USER_AGENT'] ?? 'CLI'; // BLP 2022-01-28 -- CLI agent is NULL so make it 'CLI'
//$xref = $_SERVER['HTTP_REFERER'];
$xip = $_SERVER['REMOTE_ADDR'];
$xpage = $_SERVER['PHP_SELF'];

// From form. If someone does a <select> below of a siteName it comes here. I then do a GET with the sitename.

if(isset($_POST['submit'])) {
  $site = $_POST['site']; // site is the siteName!
  header("location: webstats.php?blp=8653&site=$site");
  exit();
}

// Check for $_GET['site'] 

if($site = $_GET['site']) { // $_GET['site'] is the siteDomain from mysitemap.json
  $_site = require_once getenv("SITELOADNAME"); // Get the $_site for bartonlp.com/otherpages
  
  if(str_contains($site, "http")) { // BLP 2025-04-22 - 
    error_log("webstat.php ERROR: xip=$xip, xsite=$xsite, 'site' should not have http, site=$site, REMOVED line=". __LINE__);
    echo "<h1>Site should not have a html protical header</h1>";
    $site = basename($site);
  }
  
  $site = "/var/www/$site";
  
  // Get the mysitemap.json from the siteDomain that called webstats.
  // We want the siteName and memberTable info only.
  // This sets up the siteName for the selected site.

  $s = json_decode(stripComments(file_get_contents("$site/mysitemap.json")));

  if(json_last_error() !== JSON_ERROR_NONE) {
    error_log("webstats JSON " . json_last_error_msg() . ": xip=$xip, xsite=$xsite, line=". __LINE__);
    echo "<h1>JSON decode error</h1><p>The webmaster has been notified and will look into it ASAP. Sorry for the inconvenience. Try again later</p>";
    exit();
  }

  $_site->siteName = $s->siteName; // Get the siteName
  $_site->memberTable = $s->memberTable; // and memberTable

  $specialDate = $_GET['date'];
} else {
  // $_GET['site'] not set. NO $site
  
  error_log("webstats.php \$site empty: xip=$xip, xsite=$xsite, xpage=$xpage, /*ref=$xref, */line=". __LINE__);

  // We do not have $S so we must use insertPdo() 

  insertPdo("insert into barton.badplayer (ip, site, page, botAs, type, errno, errmsg, agent, created, lasttime) 
            values('$xip', '$xsite', 'webstats', 'counted', 'NO_SITE', -200, 'NO site', '$xagent', now(), now())");
  
  $errmsg = "(site empty)";
  $error = true; // Set $error to true. It is checked below the check for 'blp'.
}

// Check for magic 'blp'. If not found check if one of my recent ips. If not justs 'Go Away'
// The magic comes only from adminsites.php or aboutwebsite.php

if($_GET['blp'] != '8653') {
  error_log("webstats.php No secret: ip=$xip, site=$xsite, xpage=$xpage, blp={$_GET['blp']}, line=". __LINE__);

  insertPdo("insert into barton.badplayer (ip, site, page, botAs, type, errno, errmsg, agent, created, lasttime)
            values('$xip', '$xsite', 'webstats', 'counted', 'ERROR_BLP', -300, 'NO secret', '$xagent', now(), now())");
    
  $errmsg .= "(secret error)"; 
  $error = true;
} 

// If $error is true output message and exit.

if($error) {
  echo "<h1>This Page is Restricted $errmsg</h1>";
  $errmsg = "Page Restricted $errmsg";
  error_log("webstats restricted exit: xip=$xip, xsite=$xsite, xpage=$xpage, errmsg=$errmsg, line=". __LINE__);
  exit();
}

if($DEBUG) $hrStart = hrtime(true);

// Wrap this in a try to see if the constructor fails

try {
  $_site->noGeo = true; // Don't do geo.js

  ErrorClass::setDevelopment(true);
  
  $S = new SiteClass($_site);

  // This require sets up the constants needed by webstats.js.

  require_once("/var/www/bartonlp.com/otherpages/setupjava.i.php");

  // NOTE: $S->h_inlineScript has already been set in setupjava.i.php
  // so this must be an addition ".=".

  $S->h_inlineScript .= <<<EOF
var thedate = "$specialDate";
EOF;
} catch(Exception $e) {
  $errno = $e->getCode();
  $errmsg = $e->getMessage();

  error_log("webstat.php constructor FAILED: errno=$errno, errmsg=$errmsg,
xip=$xip, xsite=$xsite, site=$site, xpage=$xpage, /*ref=$xref, */line=". __LINE__);

  // We do not have a $S so use the database name here and the x* items.
  
  insertPdo("insert into barton.badplayer (ip, site, page, botAs, type, errno, errmsg, agent, created, lasttime)
            values('$xip', '$xsite', 'webstats', 'counted', 'CONSTRUCTOR_ERROR',
            $errno, '$errmsg', '$xagent', now(), now())");
  
  echo "<h1><i>This Page is Restricted (constructor FAILED).</i></h1>"; // These are all different so I can find them.
  exit();
}

// Now we finally have $S from SiteClass so we can check if this is a bot.
// At this point I know that blp==8653

if($S->isBot) {
  $hexBotAsBits = dechex($S->botAsBits);
  error_log("webstats.php BOT_RESTRICTED: xip=$xip, xsite=$xsite, xpage=$xpage,
blp={$_GET['blp']}, botAsBits=$hexBotAsBits, line=" . __LINE__);

  echo "<h1>This Page is Restricted (isBot)</h1>"; // These are all different so I can find them.
  exit();  
}

$S->cssLink = ["https://bartonphillips.net/css/newtblsort.css", "/otherpages/css/webstats.css"];

$S->h_script = <<<EOF
<script src="https://bartonphillips.net/tablesorter-master/dist/js/jquery.tablesorter.min.js"></script>
EOF;

// IMPORTANT NOTE: BLP 2024-04-28 - 
//   We have restricted the google maps key to our websites. The information on the credentials
//   page is WRONG! You can NOT do '*.example.com". It doesn't seem to work. I have the base URL
//   and then the CNAME www.
//   The gooble maps page is: https://console.cloud.google.com/apis/credentials?project=barton-1324

$S->b_script = <<<EOF
<script src='https://bartonlp.com/otherpages/js/webstats.js'></script>
<script src="https://bartonphillips.net/js/maps.js"></script>
<script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyA6GtUwyWp3wnFH1iNkvdO9EO6ClRr_pWo&loading=async&callback=initMap&v=weekly" async></script>
EOF;

$today = date("Y-m-d");

// Get the fingerprints from the myfingerprints.php file.

$myfingerprints = require_once "/var/www/bartonphillips.net/myfingerprints.php";

$T = new dbTables($S); // My table class

$mygeofixup = function(&$cellStr, &$row) use ($today, $myfingerprints) {
  foreach($myfingerprints as $key=>$val) {
    if($row['finger'] == $key) {
      $cellStr = preg_replace("~(<td class='geo_finger)'>~", "$1 ME' style='color: red'>", $cellStr);
    }
  }

  if(strpos($row['lasttime'], $today) === false) {
    $age = 'OLD';
  } else {
    $age = 'TODAY';
  }

  $cellStr = preg_replace("~(<td class='geo_lasttime)'>~", "$1 $age'>", $cellStr);
};

$sql = "select lat, lon, finger, ip, created, lasttime from $S->masterdb.geo
        where site = '$S->siteName' order by lasttime desc";

$tbl = $T->maketable($sql, ['callback'=>$mygeofixup, 'prefix'=>'geo_', 'attr'=>['id'=>'mygeo', 'border'=>'1']], true)[0];

// BLP 2021-10-12 -- add geo logic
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

$S->title = "Web Statistics";

$S->banner = "<h1>Web Stats For <b>$S->siteName</b></h1>";

[$top, $bottom] = $S->getPageTopBottom();

$blpphone = function(&$cellStr, &$row) {
  $home = ($row['myIp'] == '195.252.232.86') ? 'home' : 'inmyip';

  $cellStr = preg_replace("~(<td class='blp_myIp)'>~", "$1 $home'>", $cellStr);
};


$sql = "select myip as myIp, createtime as Created, lasttime as Last from $S->masterdb.myip order by lasttime";

$tbl = $T->maketable($sql, ['callback'=>$blpphone, 'prefix'=>'blp_', 'attr'=>['id'=>'blpid', 'border'=>'1']], true)[0];
  
$creationDate = date("Y-m-d H:i:s T");

$page = <<<EOF
<hr/>
<h2>From table <i>myip</i></h2>
<p>These are the IP Addresses used by the Webmaster.<br>
When these addresses appear in the other tables they are in
<span style="color: black; background: lightgreen; padding: 0 5px;">BLACK</span>
or <span style="color: white; background: green; padding: 0 5px;">WHITE</span> if my home IP.</p>
$tbl
EOF;

$logagentCallback = function($cellStr, &$row) {
  $ip = escapeapos($row['IP']);

  $cellStr = preg_replace("~(<td class='log_IP'>)~", "$1<span>$ip</span><", $cellStr);
};

$sql = "select ip as IP, agent as Agent, finger as Finger, count as Count, lasttime as LastTime
       from $S->masterdb.logagent 
       where site='$S->siteName' and lasttime >= current_date() order by lasttime desc";

$tbl = $T->maketable($sql, ['callback'=>$logagentCallback, 'perfix'=>'log_', 'attr'=>['id'=>"logagent", 'border'=>"1"]],
                     true)[0];
if(!$tbl) {
  $tbl = "<h3 class='noNewData'>No New Data Today</h2>";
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

// BLP 2021-08-20 -- 
// Here 'count' is total number of hits (bots and real) so count-realcnt is the number of Bots.
// 'realcnt' is used in $this->hitCount which is the hit counter at the bottom of some pages.
// We do not count BOTS in the hitCount.
// Also we do NOT count me! If isMe() is true we do not count. See myUri.json and mysitemap.json.
// In myUri.json "/ HOME" is bartonphillips.dyndns.org. I have added the DynDns updater to my
// home computer's systemd so the IP address should always be the current IP at DynDns.
  
$sql = "select filename as Page, realcnt as 'Real', (count-realcnt) as 'Bots', lasttime as LastTime 
       from $S->masterdb.counter
       where site='$S->siteName' and lasttime>=current_date() order by lasttime desc";

$tbl = <<<EOF
<table id="counter" border="1">
<thead>
<tr><th>Page</th><th>Real</th><th>Bots</th><th>Lasttime</th></tr>
</thead>
<tbody>
EOF;

$tbl = $T->maketable($sql, array('attr'=>array('border'=>'1', 'id'=>'counter')))[0];

if(!$tbl) {
  $tbl = "<h3 class='noNewData'>No New Data Today</h2>";
} else {
  $tbl =<<<EOF
<div class="scrolling">
$tbl
</div>
EOF;
}

if($S->reset) {
  $reset = " <span style='font-size: 16px;'>(Reset Date: $S->reset)</span>";
}
    
$page .= <<<EOF
<h2 id="table4">From table <i>counter</i> for today</h2>
<a href="#table6">Next</a>
<h4>Showing $S->siteName grand TOTAL hits since last reset $reset for pages viewed today</h4>
<p>'real' is the number of non-bots and 'bots' is the number of robots.</p>
$tbl
EOF;

/**** Start make daycount */
// mask are the things that are done via AJAX.

$mask = TRACKER_START | TRACKER_LOAD | TRACKER_TIMER | BEACON_VISIBILITYCHANGE
        | BEACON_PAGEHIDE | BEACON_UNLOAD | BEACON_BEFOREUNLOAD;

$myIp = implode(",", preg_replace("~(\S+)~", "'$1'", $S->myIp));

$real = $bots = $ajax = $countTot = 0; // Total accumulators.
$strAr = [];

$S->sql("select date(lasttime) 
        from $S->masterdb.tracker 
        where starttime>=current_date() - interval 7 day 
        and site=? and not isJavaScript & ". TRACKER_BOT .
        " and isJavaScript != ".  TRACKER_ZERO .
        " and ip not in(?) group by ip,date(lasttime)",
        [$S->siteName, $myIp]);

// There should be ONE UNIQUE ip per row. So count them into the date.

$Visitors = 0;
$visitorsAr = [];
$i=0;

while([$date] = $S->fetchrow('num')) {
  ++$visitorsAr[$date];
  ++$Visitors;
}

for($i=0; $i<7; ++$i) {
  $cntBots = $cntReal = $cntAjax = 0; // Local accumulators are reset each iteration.

  // Get the info for day number $i.
  
  $sql = "select difftime, date(lasttime), id, ip, isJavaScript from $S->masterdb.tracker where site=?
         and ip not in(?) and date(lasttime)=current_date() - interval $i day order by ip desc";
  
  $S->sql($sql, [$S->siteName, $myIp]);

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

/**** End make daycount */

if($S->siteName == "Bartonphillips.net") {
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
} catch(Exception $e) {
  $errMsg = "<p>/var/www/bartonphillips.net/analysis/$S->siteName-analysis.i.txt: NOT FOUND</p>";
  $analysis = null;
}

$analysisGoto = "<li><a href='#analysis-info'>Goto Analysis Info</a></li>";

$tracker = <<<EOF
<div id='trackerdiv' class="scrolling">
</div>
EOF;
  
$botsCallback = function(&$cellStr, &$row) {
  $ip = escapeapos($row['ip']);
  $cellStr = preg_replace_callback("~(<td class='bot_ip'>)~",
                                   function($m) {
    return "$m[1]<span class='bots-ip'>$ip</span>";
  }, $cellStr);
};

// 'site' is NOT a string but rather a bitmap. So for this to work I have to look up the siteName
// and then use the return integer value to do 'like & $bitMapSite'.
$bitMapSite = BOTS_SITEBITMAP[$S->siteName];

$sql = "select ip, agent, count, page, hex(robots) as botAsBits, site, created, lasttime 
       from $S->masterdb.bots3 
       where site & $bitMapSite and lasttime >= current_date() and count !=0 order by lasttime desc";

$bots = $T->maketable($sql, ['callback'=>$botsCallback, 'prefix'=>'bot_', 'attr'=>['id'=>'robots', 'border'=>'1']], true)[0];

$bots = <<<EOF
<div class="scrolling">
$bots
</div>
EOF;
  
$date = date("Y-m-d H:i:s T");

$form = <<<EOF
<form action="webstats.php" method="post">
  Select Site:
  <select id="select" name='site'>
    <option value="bartonlp.org">BartonlpOrg</option>
    <option value="bartonphillips.com">Bartonphillips</option>
    <option value="newbern-nc.info">Tysonweb</option>
    <option value="newbernzig.com">Newbernzig</option>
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

if($DEBUG) {
  $hrEnd = hrtime(true);
  $serverdate = date("Y-m-d_H_i_s");
  header("Server-Timing: date;desc=$serverdate");
  header("Server-Timing: time;desc=Test_Timing;dur=" . ($hrEnd - $hrStart), false);
}

// At this point $page has everything up to tracker info.
// Render the page.

echo <<<EOF
$top
$errMsg
$form
<main>
<p>$date</p>
<ul>
   <li><a href="#table3">Goto Table: logagent</a></li>
   <li><a href="#table4">Goto Table: counter</a></li>
   <li><a href="#table6">Goto daycount Info</a></li>
   <li><a href="#table7">Goto Table: tracker</a></li>
   <li><a href="#table8">Goto Table: bots3</a></li>
$geoTable
$analysisGoto
</ul>
<tables>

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
<h2 id="table8">From table <i>bots3</i> for Today</h2>
<a href="#table9">Next</a>
<h4>Showing ALL <i>bots</i> for today</h4>
<div>The 'bots' field is hex.
<ul>
<li>The 'count' field is the total count since 'created'.
<li>From 'rotots.php': Robots.
<li>From 'Sitemap.php': Sitemap.
<li>From 'Database::checkIfBot(): BOT.
<li>From 'crontab' indicates a Zero in the 'tracker' table: Zero.<br>
This can be curl, wget, lynx and several others.
</ul>
$bots
$geotbl
</tables>
<div id="analysis-info">
<hr>
$analysis
</div>
<hr>
</main>
</div>
$bottom
EOF;

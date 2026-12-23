<?php
// This program is run from crontab /var/www/bartonlp/scripts/update-analysis.sh
// NOTE: this file is not called directly by anything other than a cron. All of the
// info in webstats.php comes from https:bartonphillips.net/analysis/ where we have the
// $site-analysis.i.txt files that this program creates.
// IMPORTANT NOTE
//  This file uses bartonlp.com/otherpages/js/webstats.css.
//  This keeps anyone using the browser.

$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
  http_response_code(403);
  echo "<h1>You can't do this!</h1>";
  exit('Forbidden');
}

// Read the rest of the code.

$_site = require_once(getenv("SITELOADNAME"));
// We do not use noTrack or noGeo!
$_site->noTrack = true;
$_site->noGeo = true;

ErrorClass::setDevelopment(true);

// Ajax from CRON job /var/www/bartonlp/scrits/update-analysis.sh which is run via crontab.

if($thisSite = $_GET['siteupdate']) {
  //error_log("_site: " . print_r($_site, true));

  $S = new Database($_site);

  $oldMask = error_reporting();
  error_reporting($oldMask & ~E_WARNING);

  $S->isMeFalse = true; // BLP 2022-08-06 - This is because isBot() does an isMe()
  getAnalysis($S, $thisSite);
  exit();
}

// This is run the table. It is run two times.

function maketable(string $sql, Database $S):array {
  $total = [];
  $counts = [];
  
  if(!$S->sql($sql)) {
    error_log("analysis.php NO RECORDS: sql=$sql, line=". __LINE__);
    return [0, 0, 0]; // Nothing.
  }
  
  $r = $S->getResult();

  // Look at the records from logagent. This is done two time first with ALL of the records and
  // then with 60 days of records: select agent, count, ip from $S->masterdb.logagent where ip not
  // in($ips) site='..'
  // The second time there is minus an interval of n days.
  // The logagent table should have everyone who came to out site.

  while([$agent, $count, $ip] = $S->fetchrow($r, 'num')) {
    $total['os'][0] += $count; // these are the total counts
    $total['browser'][0] += $count;

    // BLP 2023-10-29 - if there is NO AGENT then this is a bot.
    
    if(empty($agent) || isBot($agent)) {
      // Yes so this is a bot.

      $counts['os']['ROBOT'] += $count;
      $counts['browser']['ROBOT'] += $count;
      continue;
    }
    
    $pat1 = "~blackberry|windows|android|ipad|iphone|darwin|macintosh|x11|linux|bsd|cros|msie~i";

    if(preg_match_all($pat1, $agent, $m)) {
      $mm = array_map('strtolower', $m[0]);

      switch($mm[0]) {
        case 'blackberry':
          $val = 'BlackBerry';
          break;
        case 'darwin':
          $val = 'Darwin';
          break;
        case 'android':
          if($mm[1] == 'linux') {
            $val = 'AndroidPhone';
          } else {
            $val = 'Android';
          }
          break;
        case 'windows':
        case 'msie':
          $val = 'Windows';
          break;
        case 'ipad':
          $val = 'iPad';
          break;
        case 'iphone':
          $val = 'iPhone';
          break;
        case 'macintosh':
          $val = 'Macintosh';
          break;
        case 'cros':
          $val = 'CrOS';
          break;
        case 'x11':
        case 'linux':
        case 'bsd':
          if($mm[1] == 'android') {
            $val = 'AndroidPhone';
          } elseif($mm[1] == 'cros') {
            $val = 'CrOS';
          } else {
            $val = 'Unix/Linux/BSD';
          }
          break;
        default:
          error_log("analysis: not in OS pattern: $mm[0]");
          continue;
      }
      $counts['os'][$val] += $count;
    } else {
      // Not one of the pattern so this is an 'Other'. Note it is NOT a bot.
      $counts['os']['Other'] += $count;
    }

    $total['os'][1] += $count;

    $pat2 = "~ Edge/| Edg/|firefox|chrome|crios|safari|trident|msie|opera|konqueror~i";

    if(preg_match_all($pat2, $agent, $m)) {
       $m = array_map('strtolower', $m[0]);
       $mm = $m[count($m)-1];
       //echo "mm=$mm, ". print_r($m, true);

       switch($mm) {
        case 'opera':
          $name = 'Opera';
          break;
        case ' edg/':
        case ' edge/':
          $name = 'MS-Edge';
          break;
        case 'trident':
        case 'msie':
          $name = 'MsIe';
          break;
        case 'chrome':
          $name = 'Chrome';
          break;
        case 'safari':
          // BLP 2023-10-03 - add crios. If it says safari but says crios it is chrome.
          if(($m[count($m)-2] == 'chrome') || ($m[count($m)-2] == 'crios')) {
            $name = 'Chrome';
          } else {
            $name = 'Safari';
          }
          break;
        case 'firefox':
          $name = 'Firefox';
          break;
        case 'konqueror':
          $name = 'Konqueror';
          break;
        default:
          error_log("analysis: not in BROWSER pattern: $mm[0]");
          continue;
      }
       $counts['browser'][$name] += $count;
    } else {
      $counts['browser'][$name] += $count;
    }
    $total['browser'][1] += $count; // total for non-robots
  }

  return [$total, $counts];
}

// Main function to get analysis

function getAnalysis(Database $S, string $site='ALL'):void {
  $ips = implode(",", preg_replace("~(\S+)~", "'$1'", $S->myIp));
  //echo "<p>*****IPs: $ips</p>";
  //echo "site=$site<br>";
  
  $where1 = '';

  if($site && $site != 'ALL') {
    $where1 = " and site='$site'";
  }

  // get startDate. Limit 1 will get the OLDEST date
  
  $S->sql("select created from $S->masterdb.logagent ".
            "where ip not in ($ips)$where1 order by created limit 1");

  $startDate = $S->fetchrow('num')[0]; // Header date for left hand section, all entried since the start of time.

  // Now select agent and count from logagent where it is not Me and the site if not ALL
  // This gets all of the records since the last time the table was truncated. Now it is truncated
  // in cleanuptables.php which is run from cron. See crontab -l and
  // /var/www/bartonlp/scripts/cleanuptables.php for details.

  // Set up $sql for maketable.
  
  $sql = "select agent, count, ip from $S->masterdb.logagent where ip not in($ips)$where1";
  
  [$totals, $counts] = maketable($sql, $S); // Uses $sql from above!

  // Now we get only 60 days worth of data.
  
  $days = 60;

  $S->sql("select created from $S->masterdb.logagent ".
          "where created >= current_date() - interval $days day ".
          "and ip not in ($ips)$where1 order by created limit 1");
  
  $sinceDate = $S->fetchrow('num')[0]; // Header date for the right hand section, entries from 60 days ago till now.

  // Set up for maketable.
  
  $sql = "select agent, count, ip from $S->masterdb.logagent ".
         "where created >= current_date() - interval $days day and ip not in ($ips)$where1";

  [$totals2, $counts2] = maketable($sql, $S); // Uses $sql from above!

  // These two arrays will hold the html. The rows are added to ${$k} where $k is 'os' or 'browser'
  
  $os = [];
  $browser = [];

  // Make the tables.
  
  for($i=1; $i<3; ++$i) {
    // For 'os' and 'browser'
    
    foreach(['os','browser'] as $v) {
      // here $v is 'os' or 'browser'
      
      $V = ucwords($v);

      // like below we are adding the table html to $os or $browser.
      
      ${$v}[$i-1] = <<<EOF
<table id='$v$i' class='pure-table pure-table-bordered pure-table-striped'>
<thead>
<tr><th>$V</th><th>Count</th><th>%</th><th>% less Bots</th></tr>  
</thead>  
<tbody>  
EOF;
    }
  }

  // $k is 'os' or 'browser'
  // $v is the name (or val).
  
  foreach($counts as $k=>$v) {
    // Take $v apart into $kk is name and $vv is count.

    foreach($v as $kk=>$vv) {
      // avoid divide by zero.

      if(empty($totals[$k][0])) {
        $percent = number_format(0, 2);
      } else {
        $percent = number_format($vv/($totals[$k][0])*100, 2); // Percent of count divided by totals (os or browser)
      }
      if(empty($totals[$k][1])) {
        $percent2 = number_format(0, 2);
      } else {
        $percent2 = number_format($vv/($totals[$k][1])*100, 2);
      }

      $vv = number_format($vv, 0);
 
      // If this is ROBOT disregard the difference.

      if($kk == "ROBOT") {
        $percent2 = '';
      }

      // make 'os' or 'browser' into a variable and append the html to it.
      
      ${$k}[0] .= "<tr><td>{$kk}</td><td>{$vv}</td><td>$percent</td><td>$percent2</td></tr>";
    }
  }

  // The same for counts2 and totals2
  
  foreach($counts2 as $k=>$v) {
    foreach($v as $kk=>$vv) {
      // Fix div zero.
      
      if($totals[$k][0] == 0) {
        $percent = number_format(0, 2);
      } else {
        $percent = number_format($vv/($totals2[$k][0])*100, 2);
      }
      if($totals2[$k][1] == 0) {
        $percent2 = number_format(0, 2);
      } else {
        $percent2 = number_format($vv/($totals2[$k][1])*100, 2);
      }
      
      $vv = number_format($vv, 0);
      if($kk == "ROBOT") {
        $percent2 = '';
      }
      ${$k}[1] .= "<tr><td>{$kk}</td><td>{$vv}</td><td>$percent</td><td>$percent2</td></tr>";
    }
  }

  // use the two created variable and add the table end. $os[0] is All and $os[1] is 60 days. Same
  // for browser.
  
  $os[0] .= "</tbody></table>";
  $os[1] .= "</tbody></table>";
  $browser[0] .= "</tbody></table>";
  $browser[1] .= "</tbody></table>"; 

  $creationDate = date("Y-m-d H:i:s T");

  // Make this function into a string so we can use it in the echo within {}
  $number_format = 'number_format';

  // BLP 2021-03-24 -- removed extranious divs where pure stuff was.
  
  $analysis = <<<EOF
<h2>Analysis Information for $site</h2>
<p class="h-update">Last updated $creationDate.</p>
<p>These tables show the number and percentage of Operating Systems and Browsers.<br>
The Totals show the number of Records and Counts for the entire table and the last N days.<br>
The two sets of tables give you an idea
of how the market is trending.</p>
<p>These table are created from the 'logagent' table and ROBOTs are via the 'bots' table.</p>
<div class="scrolling">
<table id="CompareTbl">
<thead>
  <tr>
    <th>
      From: $startDate<br>
      Total Count: {$number_format($totals['os'][0])}
    </th>
    <th>
      First Record: $sinceDate<br>
      Total Count: {$number_format($totals2['browser'][0])}
    </th>
  </tr>
</thead>
<tbody>
  <!-- OS rows -->
  <tr class="HeaderRow"><th>OS All</th><th>OS Last $days Days</th></tr>
  <tr>
    <td class="AlignTop">
$os[0]
    </td>

    <td class="AlignTop">
$os[1]
    </td>
  </tr>
  <!-- Browser rows -->
  <tr class="HeaderRow"><th>Browser All</th><th>Browser Last $days Days</th></tr>
  <tr>
    <td class="AlignTop">
$browser[0]
    </td>

    <td class="AlignTop">
$browser[1]
    </td>
  </tr>
</tbody>
</table>
</div>
EOF;

  $analysis_dir = "/var/www/bartonphillips.net/analysis/";

  // If the directory does not exist create it.
    
  if(file_exists($analysis_dir) === false) {
    if(mkdir($analysis_dir, 0770) === false) {
      debug("analysis.php $site: mkdir($analysis_dir, 0770) Failed");
    }
  }

  if(file_put_contents("/var/www/bartonphillips.net/analysis/$site-analysis.i.txt", $analysis) === false) {
    $e = error_get_last();
    $err = getErrorConstantName($e['type'], 'E_', 'Core');
    $errmsg = $e['message'];
    $errfile = $e['file'];
    $errline = $e['line'];
    
    debug("analysis $site: file_put_content('/var/www/bartonphillips.net/analysis/$site-analysis.i.txt') ".
          "Failed err=$err, errmsg=$errmsg, errfile=$errfile, errline=$errline");
  }
}

// Debug function. send message to error_log() and exit.

function debug($msg) {
  error_log("$msg");
  exit();
}

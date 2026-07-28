<?php
// Does all of the AJAX for webstats.js
// The main program is webstats.php

// https://ipinfo.io/account/home for access key etc.
// https://ipinfo.io/developers for developer api information.

use ipinfo\ipinfo\IPinfo; // This package was loaded via 'composer ipinfo/ipinfo'

$_site = require_once(getenv("SITELOADNAME")); // This will get all of the classes including any others loaded by composer. It also gets helper-function.php
ErrorClass::setDevelopment(true);
// Don't track or geo!

$_site->noTrack = $_site->noGeo = true;

// Ajax via list='json string of ips', like ["123.123.123.123", "..."', ...].
// Given a list of ip addresses get a list of countries as $ar[$ip] = $name of country.

if($list = $_POST['list']) {
  $S = new Database($_site);
 
  $list = json_decode($list); // turn json string backinto an array.

  $ar = array();

  $key = require_once "/home/barton/PASSWORDS/Ip2Location-key";
  
  foreach($list as $ip) {
    if(($json = file_get_contents("https://api.ip2location.io/?key=$key&ip=$ip")) === false) exit("ip2location failed");
    $info = json_decode($json, true);

    $ar[$ip] = "{$info['country_code']}<p class='country-name'>{$info['country_name']}<br>region: {$info['region_name']}<br>city: {$info['city_name']}</p>";
  }
  
  $ret = json_encode($ar);
  echo $ret;
  exit();
}

// Ajax via page=curl, proxy for curl http://ipinfo.io/<ip>

if($_POST['page'] == 'curl') {
  $ip = $_POST['ip'];

  $access_token = require_once "/home/barton/PASSWORDS/IPinfo-access-token";
  $client = new IPinfo($access_token);
  $ip_address = "$ip";
  $loc = $client->getDetails($ip_address);

  //$loc = json_decode(file_get_contents("https://ipinfo.io/$ip")); // this works too if I lose the
  //class ipinfo\ipinfo\IPinfo; 

  $locstr = "Hostname: $loc->hostname<br>$loc->city, $loc->region $loc->postal $loc->country<br>Location: <span class='location'>$loc->loc</span><br>ISP: $loc->org<br>Timezone: $loc->timezone<br>";

  echo $locstr;
  exit();
}

// Ajax via page=findbot. Search the bots table looking for all the records with ip

if($_POST['page'] == 'findbot') {
  $S = new Database($_site);
  
  $ip = $_POST['ip'];

  // This needs to be expanded
  $human = [BOTS_ROBOTS=>"robot", BOTS_SITECLASS=>"BOT",
            BOTS_SITEMAP=>"sitemap", BOTS_CRON_CHECKTRACKER=>"Zero"];

  $S->sql("select agent, site, page, robots, count, created from $S->masterdb.bots3 where ip=?",
         [$ip]);

  $ret = '';

  while(list($agent, $who, $page, $robots, $count, $created) = $S->fetchrow('num')) {
    $h = '';
    
    foreach($human as $k=>$v) {
      $h .= $robots & $k ? "$v " : '';
    }

    $bot = sprintf("%X", $robots);
    $ret .= "<tr><td>$ip</td><td>$who</td><td>$page</td><td>$agent</td><td>$h</td><td>$created</td><td>$count</td></tr>";
  }

  if(empty($ret)) {
    $ret = "<div style='background-color: pink; padding: 10px'>$ip Not In Bots3</div>";
  } else {
    $ret = <<<EOF
<style>
#FindBot table {
  width: 100%;
}
#FindBot table td:first-child {
  width: 10rem;
}
#FindBot table td:nth-child(2) {
  word-break: break-all;
}
#FindBot table td:nth-child(3) {
  width: 5rem;
}
#FindBot table td:nth-child(4) {
  width: 7rem;
}
#FindBot table * {
  border: 1px solid black;
}
</style>
<table>
<thead>
  <tr><th>IP</th><th>Site</th><th>Page</th><th>Agent</th><th>Human</th><th>Created</th><th>Count</th></tr>
</thead>
<tbody>
$ret
</tbody>
</table>
EOF;
  }
  echo $ret; 
  exit();
}

// AJAX via page=gettrackedr. site=thesite ($S->siteName)
// Get the info form the tracker table again.

if($_POST['page'] == 'gettracker') {
  $S = new Database($_site);
  $T = new dbTables($S);
  $site = $_POST['site'];
  $mask = $_POST['mask'];
  $thedate = $_POST['thedate'];
  
  // Callback function for maketable()

  $mask = (int)$mask; // This is passed as a string
  $me = require_once "/var/www/bartonphillips.net/myfingerprints.php";
  
  $callback = function(&$cellStr, &$row) use ($me, $mask) {
    foreach($me as $key=>$val) {
      if($row['finger'] == $key) {
        $cellStr = preg_replace_callback("~(<td class='trk_finger'>)(.*?)<~",
                                         function($m) use ($val) {
          return "$m[1]<span class='ME' style='color: red'>$m[2]:$val</span><";
        }, $cellStr); 
      }
    }

    $ip = escapeapos($row['ip']);

    $cellStr = preg_replace_callback("~(<td class='trk_ip'>).*?<~",
                                     function($m) use ($ip) {
      return"$m[1]<span class='co-ip'>$ip</span><";
    }, $cellStr);
    
    // Use the $rowdesc to modify the <tr> tag.
    
    if($row['js'] & TRACKER_BOT) {
      $cellStr = preg_replace("~(<tr)>~", "$1 class='bots'>", $cellStr);
    }

    // Show in AJAX

    $x = (int)$row['js']; // $row['js'] is a string make it an int for test below.
    $hex = dechex($x);
    
    if(($x & $mask) != 0) {
      $cellStr = preg_replace_callback("~(<td class='trk_js'>).*?<~",
                                       function($m) use ($hex) {
        return "$m[1]<span id='ajax'>$hex</span><";
      }, $cellStr);
    } else {
      $cellStr = preg_replace_callback("~(<td class='trk_js'>).*?<~",
                                       function($m) use ($hex) {
        return "$m[1]$hex<";
      }, $cellStr);
    }

    $t = (int)$row['difftime'];
    if(is_null($t)) {
      return;
    }
    
    $hr = $t/3600;
    $min = ($t%3600)/60;
    $sec = ($t%3600)%60;
    
    $time = sprintf("%u:%02u:%02u", $hr, $min, $sec);

    $cellStr = preg_replace_callback("~(<td class='trk_difftime'>).*?<~",
                                     function($m) use ($time) {
      return "$m[1]$time<";
    }, $cellStr);
    
    $hex = dechex($row['botAsBits']);
    $cellStr = preg_replace_callback("~(<td class='trk_botAsBits'>).*?<~",
                                     function($m) use ($hex) {
      return "$m[1]$hex<";
    }, $cellStr);
  }; // End callback closure.

  if(empty($thedate)) {
    $thedate = "current_date()";
   } else {
     $lasttime = ", lasttime";
     $thedate = "'$thedate'";
  }
    
  $sql = "select ip, page, finger, agent, botAsBits, starttime, endtime, difftime, isJavaScript as js, id, browser$lasttime ".
         "from $S->masterdb.tracker " .
         "where site='$site' and lasttime>=$thedate " .
         "order by lasttime desc";

  $tracker = $T->maketable($sql, ['callback'=>$callback, 'prefix'=>'trk_',
                                  'attr'=>['id'=>'tracker', 'border'=>'1']], true)[0];
  echo $tracker;
  exit();
}

if($_POST['page'] == "fingerToGps") {
  $S = new Database($_site);
  $finger = $_POST['finger'];
  $ip = $_POST['ip'];
  $site = $_POST['site'];

  if($S->sql("select lat, lon from $S->masterdb.geo where finger=?
              and site=? and ip=? order by lasttime",
            [$finger, $site, $ip]))
  {
    while([$lat, $lon] = $S->fetchrow('num')) {
      $ar[] = "$lat,$lon";
    }
    echo json_encode($ar);
    exit();
  }
  echo "NOT FOUND";
  exit();
}

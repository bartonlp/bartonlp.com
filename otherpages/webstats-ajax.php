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

if(isset($_POST['list'])) {
  $S = new Database($_site);

  header("Content-Type: application/json; charset=UTF-8");

  $list = is_string($_POST['list']) ? json_decode($_POST['list']) : null;

  if(!is_array($list)) {
    http_response_code(400);
    echo "{}";
    exit();
  }

  $ar = [];
  $key = require "/home/barton/PASSWORDS/Ip2Location-key";

  $escape = static fn($value) => htmlspecialchars(
    (string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
    );

  $ch = curl_init();

  curl_setopt_array($ch, [
                          CURLOPT_RETURNTRANSFER => true,
                          CURLOPT_CONNECTTIMEOUT => 3,
                          CURLOPT_TIMEOUT => 8,
                          CURLOPT_HTTPHEADER => ["Authorization: Bearer $key"]
                                              ]);

  foreach($list as $ip) {
    if(!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
      continue;
    }

    if(isset($ar[$ip])) {
      continue;
    }

    $ar[$ip] = "Unknown";

    $info = null;

    if($S->sql("select info from $S->masterdb.ip2location_cache where ip=:ip and fetched_at >= now() - interval 7 day",
               [':ip'=>$ip])) {
      $row = $S->fetchrow('num');
      $info = json_decode($row[0] ?? 'null', true);
    }

    if(!isset($info['country_code'])) {
      curl_setopt($ch, CURLOPT_URL,
                  "https://api.ip2location.io/?ip=" . rawurlencode($ip));

      $json = curl_exec($ch);
      $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

      if($json === false || $status !== 200) {
        error_log("IP2Location failed: HTTP $status, ip=$ip");

        if($json === false || in_array($status, [401, 403, 429], true) || $status >= 500) {
          break;
        }

        continue;
      }

      $info = json_decode($json, true);

      if(!is_array($info) || !isset($info['country_code'])) {
        continue;
      }

      // Store only the information we need.

      $info = array_intersect_key($info, array_flip([
        'country_code', 'country_name', 'region_name', 'city_name'
        ]));

      $json = json_encode($info);

      $S->sql("insert into $S->masterdb.ip2location_cache (ip, info, fetched_at) values(:ip, :info, now()) on duplicate key update info=:newinfo, fetched_at=now()",
              [':ip'=>$ip, ':info'=>$json, ':newinfo'=>$json]);
    }

    $info = json_decode($json, true);

    if(!is_array($info) || !isset($info['country_code'])) {
      continue;
    }

    $ar[$ip] = $escape($info['country_code']).
               "<p class='country-name'>".
               $escape($info['country_name'] ?? 'Unknown').
               "<br>region: ".
               $escape($info['region_name'] ?? 'Unknown').
               "<br>city: ".
               $escape($info['city_name'] ?? 'Unknown').
               "</p>";
  }

  curl_close($ch);

  echo json_encode((object)$ar);
  exit();
}

// Ajax via page=curl, proxy for curl http://ipinfo.io/<ip>

if(($_POST['page'] ?? null) === 'curl') {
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

// AJAX via page=gettrackedr. site=thesite ($S->siteName)
// Get the info form the tracker table again.

if(($_POST['page'] ?? null) === 'gettracker') {
  $S = new Database($_site);
  $T = new dbTables($S);
  $site = $_POST['site'] ?? null;
  $mask = $_POST['mask'] ?? null;
  $thedate = $_POST['thedate'] ?? null;
  
  // Callback function for maketable()

  $mask = (int)$mask; // This is passed as a string
  $me = require_once "/var/www/bartonphillips.net/myfingerprints.php";
  
  $callback = function(&$cellStr, &$row) use ($me, $mask) {
    foreach($me as $key=>$val) {
      if($row['finger'] == $key) {
        $cellStr = preg_replace_callback("~(<td class='trk_finger'>)(.*?)<~",
                                         function($m) use ($val) {
          return "$m[1]<span class='ME'>$m[2]:$val</span><";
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
        return "$m[1]<span class='ajax'>$hex</span><";
      }, $cellStr);
    } else {
      $cellStr = preg_replace_callback("~(<td class='trk_js'>).*?<~",
                                       function($m) use ($hex) {
        return "$m[1]$hex<";
      }, $cellStr);
    }

    $t = (int)$row['difftime'];
    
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

  $lasttime = '';
  $params = [':site'=>$site];

  if(empty($thedate)) {
    $dateCondition = "current_date()";
  } else {
    $lasttime = ", lasttime";
    $dateCondition = ":lasttime";
    $params[':lasttime'] = $thedate;
  }

  $sql = "select ip, page, finger, agent, botAsBits, ".
         "starttime, endtime, difftime, isJavaScript as js, ".
         "id, browser$lasttime ".
         "from $S->masterdb.tracker ".
         "where site=:site and lasttime>=$dateCondition ".
         "order by lasttime desc";

  $tracker = $T->maketable($sql, [
                                  'callback'=>$callback,
                                  'prefix'=>'trk_',
                                  'attr'=>['id'=>'tracker', 'border'=>'1'],
                                 ], true, $params);

  if($tracker === false) {
    throw new \RuntimeException("webstats-ajax.php: \$tracker === false, " . __LINE__);
  }
  echo $tracker[0] ?? '';
  exit();
}

if(($_POST['page'] ?? null) === "fingerToGps") {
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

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
$allowedSites = [
                 'bartonlp.com',
                 'bartonlp.com/otherpages',
                 'bartonlp.org',
                 'bartonphillips.com',
                 'bartonphillips.net',
                 'bonnieburch.com',
                 'bonnieburch.com/mitchell',
                 'jt-lawnservice.com',
                 'swam.us'
                ];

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
  $ip = $_POST['ip'] ?? '';

  if(!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
    http_response_code(400);
    exit("Invalid IP address");
  }

  try {
    $access_token = require "/home/barton/PASSWORDS/IPinfo-access-token";
    $client = new IPinfo($access_token);
    $info = $client->getDetails($ip)->all;
  } catch(\Throwable $e) {
    error_log("IPinfo lookup failed: ip=$ip");
    http_response_code(502);
    exit("IPinfo lookup failed");
  }

  $escape = static fn($value) => htmlspecialchars(
    (string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
    );

  $gps = $info['loc'] ?? '';

  $location = $gps !== ''
              ? "<span class='location'>" . $escape($gps) . "</span>"
              : "Unknown";

  echo "Hostname: " . $escape($info['hostname'] ?? 'Unknown') . "<br>" .
      $escape($info['city'] ?? 'Unknown') . ", " .
      $escape($info['region'] ?? '') . " " .
      $escape($info['postal'] ?? '') . " " .
      $escape($info['country'] ?? '') . "<br>" .
      "Location: $location<br>" .
      "ISP: " . $escape($info['org'] ?? 'Unknown') . "<br>" .
      "Timezone: " . $escape($info['timezone'] ?? 'Unknown') . "<br>";

  exit();
}

// AJAX via page=gettrackedr. site=thesite ($S->siteName)
// Get the info form the tracker table again.

if(($_POST['page'] ?? null) === 'gettracker') {
  $S = new Database($_site);
  $T = new dbTables($S);
  $site = $_POST['site'] ?? '';

  if(!in_array($site, $allowedSites, true)) {
    http_response_code(400);
    exit("Invalid site");
  }
  $mask = TRACKER_START | TRACKER_LOAD | TRACKER_TIMER |
          BEACON_VISIBILITYCHANGE | BEACON_PAGEHIDE | BEACON_BEFOREUNLOAD;

  $thedate = $_POST['thedate'] ?? '';

  if($thedate !== '') {
    if(!is_string($thedate) ||
       !preg_match('~\A(\d{4})-(\d{2})-(\d{2})\z~', $thedate, $m) ||
       !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
      http_response_code(400);
      exit("Invalid date");
    }
  }
  
  // Callback function for maketable()

  $me = require_once "/var/www/bartonphillips.net/myfingerprints.php";
  
  $callback = function(&$cellStr, &$row) use ($me, $mask) {
    $finger = $row['finger'] ?? '';

    if(isset($me[$finger])) {
      $val = htmlspecialchars($me[$finger], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

      $cellStr = preg_replace_callback(
                                       "~(<td class='trk_finger'>)(.*?)<~",
                                       function($m) use ($val) {
        return "$m[1]<span class='ME'>$m[2] :$val</span><";
      },
                                       $cellStr
                                      );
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
    
    $hex = dechex((int)($row['botAsBits'] ?? 0));
    $cellStr = preg_replace_callback("~(<td class='trk_botAsBits'>).*?<~",
                                     function($m) use ($hex) {
      return "$m[1]$hex<";
    }, $cellStr);
  }; // End callback closure.

  $lasttime = '';
  $params = [':site'=>$site];

  if($thedate === '') {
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

if(($_POST['page'] ?? null) === 'fingerToGps') {
  $finger = $_POST['finger'] ?? '';
  $ip = $_POST['ip'] ?? '';
  $site = $_POST['site'] ?? '';

  if(!in_array($site, $allowedSites, true)) {
    http_response_code(400);
    exit("Invalid site");
  }

  if(!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
    http_response_code(400);
    exit("Invalid IP address");
  }

  if(!is_string($finger) || $finger === '') {
    http_response_code(400);
    exit("Invalid fingerprint");
  }

  $S = new Database($_site);
  $ar = [];

  if($S->sql("select lat, lon from $S->masterdb.geo ".
             "where finger=? and site=? and ip=? ".
             "order by lasttime",
             [$finger, $site, $ip])) {
    while([$lat, $lon] = $S->fetchrow('num')) {
      $ar[] = "$lat,$lon";
    }
  }

  if($ar) {
    header('Content-Type: application/json');
    echo json_encode($ar);
    exit();
  }

  exit("NOT FOUND");
}

http_response_code(400);
exit("Unknown AJAX request");

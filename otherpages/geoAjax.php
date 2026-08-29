<?php
// This is the Ajax for webstats.js, getcookie.php and geo.js
// BLP 2023-08-12 - We do not need to symlink this file!
// BLP 2023-09-10 - IMPORTANT: This file does noTrack=true so we do not do tracker.js and therefore
// no tracker.php or beacon.php.
// BLP 2025-04-27 - removed 'finger' logic. 'geo' does everything.

$_site = require_once(getenv("SITELOADNAME"));

// *** Remember, this does not happen untill the entire page has been rendored so the
// fingerprint and tracker info are not available for the PHP files!

if(!$_POST['mysitemap']) {
  error_log("geoAjax: No 'mysitemap' this is probably someone trying to run this by itself ip={$_SERVER['REMOTE_ADDR']}");
  echo "<h1>Not Authorized</h1><p>This file is not to be run standalone.</p>";
  exit();
}

$mysite = $_POST['mysitemap'];

//$ip = $_SERVER['REMOTE_ADDR'];
//if($ip != "195.252.232.86") logInfo("*** geoAjax.php: mysite=$mysite, site=$_site->siteName, ip=$ip, host=$tmp");

$_site->noTrack = true; // BLP 2023-09-10 - DO NOT TRACK. We will not load tracker.js and therefore not do tracker.php or beacon.php

$S = new SiteClass($_site);

//$DEBUG = true;

// BLP 2021-10-07 -- AJAX for geo.js used in index.php for bartonphillips.com, tysonweb and
// newbernzig.com (also bartonphillips.org on HP).
/*
CREATE TABLE `geo` (
  `lat` varchar(50) NOT NULL,
  `lon` varchar(50) NOT NULL,
  `finger` varchar(100) DEFAULT NULL,
  `site` varchar(100) DEFAULT NULL,
  `ip` varchar(20) DEFAULT NULL,
  `created` datetime DEFAULT NULL,
  `lasttime` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
*/

if($_POST['page'] == 'geo') {
  $lat = $_POST['lat'];
  $lon = $_POST['lon'];
  $finger = $_POST['finger'];
  $id = $_POST['id'];
  $site = $_POST['site']; // This is the site that actually made the request
  $ip = $_POST['ip'];

  if(empty($site)) {
    logInfo("geoAjax Error: no site. id=$id, ip=$ip, $lat=$lat, lon=$lon, finger=$finger, line=". __LINE__);
  }
  
  $S->sql("update $S->masterdb.tracker set nogeo=0, botAsBits=botAsBits|". BOTS_HAS_FINGER. ", count=count+1 where id='$id'");
  
  $exp = time() + 60*60*24*365;

  if($S->setSiteCookie("BLP-geo", "$lat:$lon", $exp) === false) {
    logInfo("geoAjax setSiteCookie geo Error, lat/lon=$lat/$lon, exp=$exp, line=". __LINE__);
    echo "geoAjax: setSiteCookie geo Error";
    exit();
  }

  if($S->setSiteCookie("BLP-Finger", $finger, $exp) === false) {
    logInfo("geoAjax setSiteCookie geo Error: setSiteCookie id=$id, ip=$ip, finger=$finger, line=". __LINE__);
    echo "geoAjax: setSiteCookie Finger Error"; // This is returned to the javascript that called this.
    exit();
  }

  if(!$S->sql("select lat, lon, finger, site from $S->masterdb.geo where ip='$ip'")) {
    // No record for this ip so add it.
    $S->sql("insert into $S->masterdb.geo (lat, lon, finger, site, ip, created) ".
            "values('$lat', '$lon', '$finger', '$site', '$ip', now())");

    if($DEBUG) logInfo("geoAjax: id=$id, ip=$ip, site=$site, geo Insert new, lat=$lat, lon=$lon, finger=$finger, line=". __LINE__);
    $doneMsg = "$finger, Insert: $id, $site, $ip, lat=$lat, lon=$lon, finger=$";
  } else {
    $doneMsg = "$finger, Already in geo table. $id, $site, $ip, lat=$lat, lon=$lon";
  }
  
  $S->sql("update $S->masterdb.tracker set botAsBits=botAsBits|". BOTS_HAS_FINGER . ", count=count+1 where id=$id");

  if($DEBUG) logInfo("geoAjax Done geo: id=$id, ip=$ip, site=$site, lat=$lat, lon=$lon, finger=$finger, line=". __LINE__);
  echo $doneMsg;
  exit();
}

if($_POST['page'] == 'geoFail') {
  $id = $_POST['id'];
  
  $S->sql("update $S->masterdb.tracker set nogeo=1, count=count+1 where id='$id'");

  if($DEBUG) logInfo("geoAjax geoFail: id=$id, ip=$ip, site=$site, User denied geolocation, line=". __LINE__);
  echo "geoFail: id=$id";
  exit();
}

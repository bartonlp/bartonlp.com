<?php
// BLP 2025-04-04 - added the new robots data.
// BLP 2023-10-18 - this does the javascript setup for webstats.php, findip.php and anything else
// that needs these values.

// This should not be called from a browser.
// $S must already by instantiated

if(!class_exists("dbPdo")) header("location: https://bartonlp.com/otherpages/NotAuthorized.php");

// ********************************************
// BLP 2023-10-17 - START Set up the JavaScript

$myIp = implode(",", $S->myIp);
$homeIp = gethostbyname("bartonphillips.org"); // bartonphillips.org is my ip for Metronet at 1230 Pine Valley Dr.

$myIp1 = '"'.$myIp.'"'; // BLP 2023-10-17 - make $myIp and $homeIp have quotes around them for javascript.
$homeIp1 = '"'.$homeIp.'"';

$mask = TRACKER_BOT | TRACKER_NORMAL | TRACKER_NOSCRIPT | TRACKER_CSS | TRACKER_ME | TRACKER_GOTO | TRACKER_GOAWAY;

$robots = BOTS_ROBOTS;
$sitemap = BOTS_SITEMAP;
$siteclass = BOTS_SITECLASS;
$cronchecktracker = BOTS_CRON_CHECKTRACKER;
$zbot = BOTS_ZBOT;
$goodbot = BOTS_GOODBOT;
$counted = BOTS_COUNTED;
$match = BOTS_MATCH;
$noagent = BOTS_NOAGENT;
$vischange = BOTS_VISIBILITYCHANGE;
$pagehide = BOTS_PAGEHIDE;
$beforeunload = BOTS_BEFOREUNLOAD;
$unload = BOTS_UNLOAD;
$cronchvis = BOTS_CRON_CHECKVISIBILITY;
$hasinteraction = BOTS_HAS_INTERACTION;
$hasdifftime = BOTS_HAS_DIFFTIME;
$hasfinger = BOTS_HAS_FINGER;
$ismefalse = BOTS_ISMEFALSE;
$botsforce = BOTS_FORCE;
$botsbot = BOTS_BOT;

$start = TRACKER_START;
$load = TRACKER_LOAD;
$normal = TRACKER_NORMAL;
$noscript = TRACKER_NOSCRIPT;
$bvisibilitychange = BEACON_VISIBILITYCHANGE;
$bpagehide = BEACON_PAGEHIDE;
$bunload = BEACON_UNLOAD;
$bbeforeunload = BEACON_BEFOREUNLOAD;
$timer = TRACKER_TIMER;
$bot = TRACKER_BOT;
$css = TRACKER_CSS;
$me = TRACKER_ME;
$goto = TRACKER_GOTO; // Proxy
$goaway = TRACKER_GOAWAY; // unusal tracker.
$checktracker = TRACKER_CHECKTRACKER; // BLP 2023-10-20 - Added by checktracker2.php
$checkvischange = TRACKER_ADDED; // BLP 2025-03-08 - Added by checkvischange.php
$trackerRobots = TRACKER_ROBOTS; // BLP 2025-01-11 - new
$trackerSitemap = TRACKER_SITEMAP; // BLP 2025-01-11 -

// BLP 2023-10-17 - inlineScript to set up the javascript constants

$S->h_inlineScript = <<<EOF
// Start h_inlineScript from setupjava.i.php
const myIp = $myIp1;
const homeIp = $homeIp1;
const mask = $mask;
const robots = {
  "$robots": "Robots", "$sitemap": "Sitemap", "$siteclass": "Siteclass", "$cronchecktracker": "CronZero",
  "$zbot": "ZBot", "$goodbot": "Goodbot", "$counted": "Counted", "$match": "Match", "$noagent": "NoAgent",
  "$vischange": "VisChange", "$pagehide": "PageHide", "$beforeunload": "BeforeUnload",
  "$unload": "Unload", "$cronchvis": "CronVischange", "$hasinteraction": "HasInteraction",
  "$hasdifftime": "HasDifftime", "$hasfinger": "HasFinger", "$ismefalse": "IsMeFalse",
  "$botsforce": "BotsForced", "$botsbot": "BOT"
};

const tracker = {
  "$start": "Start", "$load": "Load", "$normal": "Normal", "$noscript": "NoScript",
  "$bvisibilitychange": "VisChange", "$checkvischange" : "VIS_EXIT", "$bpagehide": "PageHide", "$bunload": "Unload", "$bbeforeunload": "BeforeUnload",
  "$timer": "Timer", "$bot": "BOT", "$css": "Csstest", "$me": "isMe", "$goto": "Proxy", "$goaway": "GoAway", "$checktracker": "ADDED",
  "$trackerRobots": "robots.txt", "$trackerSitemap": "sitemap.xml"
};
// End setupjava.i.php
EOF;

// BLP 2023-10-17 - END Set up the JavaScript
// ******************************************


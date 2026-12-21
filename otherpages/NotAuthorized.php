<?php
// This is the catch all file when someone tries to run one of my include file
// directly from the browser.

$_site = require_once getenv("SITELOADNAME");
$S = new SiteClass($_site);

// Some times these are supplied as parameters, but not always.
// $_GET['site'] should be the $S->siteDomain not $S->siteName!

$site = $_GET['site'] ?? $_GET['host'] ?? $S->siteDomain;
$page = $_GET['page'] ?? $S->self;
$ip = $_GET['ip'] ?? $S->ip;
$agent = $_GET['agent'] ?? $S->agent;
if(empty($agent)) $agent = "NO_AGENT";
$id = $_GET['LAST_ID'] ?? $S->LAST_ID;

error_log("NotAuthorized.php Call from browser, Go Away: id=$id, ip=$ip, site=$site, page=$page, ".
          "agent=$agent, line=". __LINE__);

echo <<<EOF
<h1>Not Authorized</h1>
<p>This page should only be referenced from another page on our site.</p>
<a href="https://bartonphillips.com">Return to our home page</a>
EOF;

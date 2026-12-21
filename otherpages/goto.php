<?php
// Proxy by passes all of the tracker.php and tracker.js logic. It writes a
// special string into the 'site' field ("$S->siteName-Proxy") to identify this behavior.
// This is a proxy for the gitHub and others. It takes the query string and logs 
// tracker info and then redirects to the query string.
$_site = require_once getenv("SITELOADNAME");

$_site->count = false; // Don't count
$_site->noTrack = true; // don't track anything as we do it here.
$_site->nofooter = true;; // we want the no footer.
$_site->noGeo = true; // No geo as we do it here in inlineScript.

$S = new SiteClass($_site);
header('Cache-Control: no-store'); // Not used $S->checkPageVersion();

function handlePost($S): void {
  $tracker = $_POST['tracker'] ?? '';
  $visitor = $_POST['visitor'] ?? '';
  $err = $_POST['err'] ?? '';
  $query = $_POST['query'] ?? '';

  $agent = $S->agent;
  $ip = $S->ip;

  // Put info into tracker.
  $java = TRACKER_GOTO;

  if($visitor) { // This could be a finger or '' if a bot.
    if($S->isBot) {
      $java |= TRACKER_BOT;
    }
    $visitor = $visitor ?? "BOT";
  } 

  $sql = "insert into $S->masterdb.tracker (site, page, finger, ip, agent, isJavaScript, starttime) ".
         "values(:name, :page, :finger, :ip, :agent, :java, now())";

  $params = [
             ":name"=>$S->siteName,
             ":page"=>$tracker,
             ":finger"=>$visitor,
             ":ip"=>$ip,
             ":agent"=>$agent,
             ":java"=>$java,
            ];
  
  $S->sql($sql, $params);
  
  echo "OK";
  exit();
}

// Check if secret code is set.

function checkUser($S) {
  // Check the secret code.

  $c = ($_GET['blp'] ?? '') === 'ingrid';

  // Get the destination URL.

  if(isset($_GET['url'])) {
    // New format.
    $query = $_GET['url'];
  } else {
    // Original format.
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $query = preg_replace('~^blp=ingrid&~', '', $query);
  }

  // Validate the destination.

  $c = $c &&
       is_string($query) &&
       filter_var($query, FILTER_VALIDATE_URL) !== false &&
       in_array(parse_url($query, PHP_URL_SCHEME), ['http', 'https'], true);

  if(!is_string($query)) {
    $query = '';
  }
  
  if(!$c) { // $c is not 1
    $java = TRACKER_GOTO | TRACKER_GOAWAY;
    
    $sql = "insert into $S->masterdb.tracker (site, page, ip, agent, referer, isJavaScript, error, starttime) ".
           "values(:site, :page, :ip, :agent, :query, :java, 'Incorece secret', now())";

    $params = [
               ":site"=>$S->siteName,
               ":page"=>$S->self,
               ":ip"=>$S->ip,
               ":agent"=>$S->agent,
               ":referer"=>$query,
               ":java"=>$java,
              ];

    $S->sql($sql, $params);
    
    $msg = "<h1>Go to our <a href='https://www.bartonphillips.com'>Home Page</a> or just Go Way.</h1>";
    $err = "GoAway";
    error_log("goto.php $S->siteName: ip=$S->ip secret blp string incorrect, query=$query");
  } else { // $c is 1
    $msg = null;
    $err = "OK";
  }
  return [$query, $msg, $err];
};

function handleGet($S): void {
  [$query, $msg, $err] = checkUser($S);
  $query = substr($query, 0, 254); // Make sure it is only 254 character long
  $trackersite = substr($_SERVER['REQUEST_URI'], 0, 250);
  
  // Because 'count' and 'noTrack' SiteClass does not count. We do the counting for
  // counter and tracker here.
  // The 'site' in counter will have Proxy added to the $S->siteName.

  $site = "$S->siteName-Proxy"; // Add Proxy to the site name.

  $real = $S->isBot ? 0 : 1;

  $sql = "insert into $S->masterdb.counter (filename, site, count, realcnt, lasttime) ".
         "values(:filename, :site, 1, :realcnt, now()) ".
         "on duplicate key update count=count+1, realcnt=realcnt+:increment, lasttime=now()";

  $params = [
             ":filename"=>$trackersite,
             ":site"=>$site,
             ":realcnt"=>$real,
             ":increment"=>$real,
            ];

  $S->sql($sql, $params);

  $S->title = "GOTO";
  $S->banner = $err == "OK" ? "<h1>Redirect Page</h1>" : "<h1>You Did Not Come From My Home Page</h1>";
  $S->css = "h1 { text-align: center }";

  // Set up javascript. Add the variables. Do the promise then do it and ajax to this file.

  $jsData = json_encode([
                         'tracker' => $trackersite,
                         'err' => $err,
                         'query' => $query,
                        ],
                        JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
                       );

  $S->h_inlineScript = <<<EOF
const {tracker, err, query} = $jsData;

async function gotoPage() {
  try {
    // Get the browser fingerprint.

    const FingerprintJS = await import('https://openfpcdn.io/fingerprintjs/v3');
    const fp = await FingerprintJS.load();
    const result = await fp.get();
    const visitorId = result.visitorId || '';

    console.log("Visitor:", visitorId);

    // Send the tracking information to PHP.

    const params = new URLSearchParams({
      page: 'finger',
      tracker: tracker,
      visitor: visitorId,
      err: err,
      query: query
    });

    const response = await fetch("goto.php", {
      method: "POST",
      body: params
    });

    if(!response.ok) {
      throw new Error("HTTP Error: " + response.status);
    }

    const data = await response.text();

    console.log("Return:", data);

    // Redirect to the destination.

    if(err === "OK") {
      window.location.href = query;
    }
  } catch(error) {
    console.error("GOTO Error:", error);
    document.querySelector("header h1").textContent = "GOTO Error";
  }
}

gotoPage();
EOF;

  [$top, $footer] = $S->getPageTopBottom();

  echo <<<EOF
$top
$msg
$footer
EOF;
};

// Main program.

if(($_POST['page'] ?? null) === 'finger') {
  handlePost($S);
} else {
  handleGet($S);
}

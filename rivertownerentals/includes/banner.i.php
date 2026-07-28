<?php
//if(!class_exists('dbPdo')) header("location: https://bartonlp.com/otherpages/NotAuthorized.php");

return <<<EOF
<header>
  <!-- rpi.rivertownerentals/rivertownrentals/includes/banner.i.php -->
  <a href="$b->logoAnchor">
    <!-- The logo line is changes by tracker.js -->
    $b->image1</a>
  $b->image2
  $b->mainTitle
  <noscript>
    <p style='color: red; background-color: #FFE4E1; padding: 10px'>
      $b->image3
      Your browser either does not support <b>JavaScripts</b> or you have JavaScripts disabled, in either case your browsing
      experience will be significantly impaired. If your browser supports JavaScripts but you have it disabled consider enabaling
      JavaScripts conditionally if your browser supports that. Sorry for the inconvienence.</p>
  </noscript>
</header>
EOF;

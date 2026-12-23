/*
 * webstats.js for http://www.bartonphillips.net/webstats.php. Uses
 * webstats-ajax.php for AJAX calls.
 */

'use strict';

const DEBUG = false; // If true we do the debug_performanceObserver function.

const flags = {all: false, webmaster: false, bots: false, ip6: true};
const ajaxurl = 'https://bartonlp.com/otherpages/webstats-ajax.php'; // URL for all ajax calls.

var thedate; // This is defined in the webstate.php h_inlineScript.

function removeAll() {
  document.getElementById("Overflow")?.remove();
  document.getElementById("FindBot")?.remove();

  const outer = document.getElementById("outer");

  if(outer) {
    outer.style.display = "none";
  }
}

function debug_performanceObserver() {
  try {
    // Create the performance observer.
    const po = new PerformanceObserver((list) => {
      for(const entry of list.getEntries()) {
        let date = entry.serverTiming[0];
        let time = entry.serverTiming[1];
        console.log('Server Timing: date='+ date.description + ', time=' + time.duration / 1e6);
      }
    });
    // Start listening for navigation entries to be dispatched.
    po.observe({type: 'navigation', buffered: true});
  } catch (e) {
    // Do nothing if the browser doesn't support this API.
    console.log("ERROR PerformanceObserver: ", e);
  }
  try {
    const po1 = new PerformanceObserver(list => {
      for(const entry of list.getEntries()) {
        console.log("Name: " + entry.name + `
                    Type: `
                    + entry.entryType +
                    ", Start: " + entry.startTime +
                    ", Duration: " + entry.duration
                   );
      }
    });
    po1.observe({type: 'resource', buffered: true});
  } catch(e) {}
}

// For 'tracker'
// The .bots class is set in webstats-ajax.php.
// homeIp, thesite, myIp, robots and tracker are set in
// webstats.php in the inlineScript.

function hideIt(f) {
  switch(f) {
    case 'all':
      $(".all, .webmaster, .bots").hide();
      $(".normal").show();
      $("#webmaster").text("Show webmaster");
      $("#bots").text("Show bots");
      break;
    case 'webmaster': // default is don't show
      $(".webmaster").hide();
      break;
    case 'bots': // true means we are showing robots
      $('.bots').hide();
      break;
  }
  flags[f] = false;
  const msg = "Show ";
  $("#"+ f).text(msg + f);
  calcAv();
  return;
}   

function showIt(f) {
  switch(f) {
    case 'all':
        // bots and all can be together
      $(".all").show();
      $(".bots").hide();
      break;
    case 'webmaster':
      $(".webmaster").show();
      break;
    case 'bots':
      $(".bots").show();
      break;
  }
  flags[f] = true;
  const msg = "Hide ";
  $("#"+ f).text(msg + f);
  calcAv();
  return;
}

function secondsToTime(secs) {
  secs = Math.ceil(secs);

  const hours = Math.floor(secs / 3600);
  const minutes = Math.floor(secs % 3600 / 60);
  const seconds = secs % 60;

  return [hours, minutes, seconds]
  .map(n => String(n).padStart(2, "0"))
  .join(":");
}

function calcAv() {
  let secs = 0, cnt = 0;

  document.querySelectorAll("#tracker tbody .trk_difftime")
  .forEach(cell => {
    if(!cell.getClientRects().length) {
      return;
    }

    const seconds = timeToSeconds(cell.textContent);

    if(!Number.isFinite(seconds) || seconds <= 0 || seconds > 7200) {
      return;
    }

    cnt++;
    secs += seconds;
  });

  const tm = secondsToTime(cnt ? secs / cnt : 0);

  document.getElementById("average").textContent = tm;
}

async function getcountry() {
  const cells = document.querySelectorAll("#tracker tbody td:first-child");
  const ips = [...new Set(Array.from(cells, cell => cell.textContent.trim()))];

  if(!ips.length) {
    return;
  }

  let countries = {};

  try {
    const response = await fetch(ajaxurl, {
      method: "POST",
      body: new URLSearchParams({
        list: JSON.stringify(ips)
      })
    });

    if(!response.ok) {
      throw new Error(`HTTP ${response.status}`);
    }

    countries = await response.json();
  } catch(err) {
    console.error("ERROR list:", err);
  }

  cells.forEach(cell => {
    const ip = cell.textContent.trim();

    const span = document.createElement("span");
    span.className = "co-ip";
    span.textContent = ip;

    const country = document.createElement("div");
    country.className = "country";
    country.innerHTML = countries?.[ip] ?? "Unknown";

    cell.replaceChildren(span, document.createElement("br"), country);
  });
}

function dotracker() {
  // Set webmaster colors in logagent.

  document.querySelectorAll("#logagent tbody td:first-child")
  .forEach(cell => {
    const ip = cell.textContent.trim();

    if(myIp.includes(ip)) {
      cell.style.color = ip === homeIp ? "white" : "black";
      cell.style.background = ip === homeIp ? "green" : "lightgreen";
    }
  });

  // Set webmaster colors in tracker and hide webmaster rows.

  document.querySelectorAll("#tracker tbody .co-ip")
  .forEach(span => {
    const ip = span.textContent.trim();

    if(myIp.includes(ip)) {
      const cell = span.closest("td");
      const row = span.closest("tr");

      cell.style.color = ip === homeIp ? "white" : "black";
      cell.style.background = ip === homeIp ? "green" : "lightgreen";

      row.classList.add("webmaster");
      row.style.display = "none";
    }
  });

  // Hide bots and color the agent red.

  document.querySelectorAll("#tracker tbody tr.bots")
  .forEach(row => {
    row.cells[3].style.color = "red";
    row.style.display = "none";
  });

  // Whatever is left is normal.

  document.querySelectorAll("#tracker tbody tr")
  .forEach(row => {
    if(row.getClientRects().length) {
      row.classList.add("normal");
    }
  });

  calcAv();
}

function ipaddress(e, self) {
  const ip = $("span", self).text();
  const bottom = $(self).offset()['top'] + $(self).height();
  const pos = $(self).position();
  const xpos = pos.left + $(self).width() + 10;
  const ypos = pos.top;
  const table = $(self).closest('table');

  console.log("IP: "+ip);

  if(e.ctrlKey) {
    const id = $(self).closest("table").attr('id');
    console.log("id: " + id);

    if(id == 'tracker') {
      let msg;
      
      if(flags.ip) {
        flags.ip = false;
        //$(".ip").removeClass("ip").hide();
        for(let f in flags) {
          if(flags[f] == true) {
            $("."+f).show();
          }
        }
        $(".normal").show();
        msg = "Show Only ID";
      } else {
        flags.ip = true;
        let ip = $(self).text();
        $("#tracker td:first-child").each(function(i, v) { // 1 is ip
          if($(v).text() == ip) {
            $(v).parent().addClass('ip');
          }
        });
        $("#tracker tbody tr").not(".ip").hide();
        msg = "Show All ID";
      }
      $("#ip").text(msg);
    }
  } else if(e.shiftKey) {
    $.ajax(ajaxurl, {
      data: {page: 'curl', ip: ip},
      type: "post",
      success: function(data) {
        console.log(data);
        // For mobile devices there is NO ctrKey! so we don't
        // need to worry about position fixed not working!

        removeAll();

        table.append("<div id='FindBot'>"+data+"</div>");
        $("#FindBot").css({
          top: ypos+"px",
          left: xpos+"px"
        });
      },
      error: function(err) {
        console.log("ERROR curl: ", err);
      }
    });
  }
  e.stopPropagation();
}

function gettracker() {
  $.ajax(ajaxurl, {
    data: {page: 'gettracker', site: thesite, mask: mask, thedate: thedate}, // thedate is set in webstats via inlineScript
    type: 'post',
    success: async function(data) {
      $("#trackerdiv").html(data);
      $("#tracker").tablesorter({theme: 'blue', headers: {6: {sorter: 'hex'}}});

      // Put a couple of buttons before the tracker table

      $("#tracker").parent().before("<div id='beforetracker'>Ctrl Click on the 'ip' items to <span id='ip'>Show Only ip</span>.<br>"+
                                    "Ctrl Click on the 'ip' to popup 'bots' information."+
                                    "Shift Click on the 'ip' items to <span class='red'>Show http://ipinfo.io info</span><br>"+
                                    "Click on 'page' or 'agent' items to see the full field, or scroll the fields if needed.<br>"+
                                    "Ctrl Click on the 'page' items to <span id='page'>Show Only page</span>.<br>"+
                                    "Click on the 'js' items to see human readable info.<br>"+
                                    "Average stay time: <span id='average'></span> (times over two hours are discarded.)<br>"+
                                    "<button id='webmaster'>Show webmaster</button>"+
                                    "<button id='bots'>Show bots</button>"+
                                    "<button id='all'>Show All</button><br>"+
                                    "<button id='update'>Update Fields</button>"+
                                    "<button id='ip6only'>Hide IPV6</button>"+
                                    "</div>"
                                   );

      await getcountry();
      dotracker();

      for(let f in flags) {
        if(flags[f]) { // if true
          switch(f) {
            case 'all':
              showIt('all');
              break;
            case 'webmaster':
              showIt('webmaster');
              break;
            case 'bots':
              showIt('bots');
              break;
          }
        }
      }

      // ShowHide all where js == 0

      $("#all").on("click", function(e) {
        if(flags.all) {
          hideIt('all');
        } else {
          // Show
          showIt('all');
          showIt('webmaster');
          showIt('bots');
        }
      });

      // ShwoHide Webmaster

      $("#webmaster").on("click", function(e) {
        if(flags.webmaster) {
          hideIt('webmaster');
        } else {
          // Show
          showIt('webmaster');
        }
      });

      // Ip6only

      $("#ip6only").on("click", function(e) {
        $("#tracker tbody tr td:nth-child(1)").each(function(i, v) { // 1 is id
          if($(this).text().match(/:/) != null ) {
            if(flags.ip6 === true) {
              $(this).parent().show();
            } else {
              $(this).parent().hide();
            }
          }
        });
        if(flags.ip6 === false) {
          $("#ip6only").text("Hide IPV6");
        } else {
          $("#ip6only").text("Show IPV6")
        }
        flags.ip6 = !flags.ip6;
      });

      // ShowHideBots

      $("#bots").on("click", function() {
        if(flags.bots) {
          // hide
          hideIt('bots');
        } else {
          // show
          showIt('bots');
        }
      });

      // Update the tracker info by getting the latest stuff.

      $("#update").on("click", function() {
        $("#beforetracker").remove();
        gettracker();
      });

      $("#tracker td:first-of-type").on("dblclick", function(e) {
        ipaddress(e, this);
      });
      
      $("#tracker td:first-of-type").on("click", function(e) { 
        ipaddress(e, this);
      });
      
    }, error: function(err) {
      console.log("ERROR gettracker: ", err);
    }
  });
}

function timeToSeconds(timeStr) {
  return String(timeStr).split(':').map(Number)
  .reduce((total, n) => total * 60 + n, 0);
}

// After the DOM is complete.

jQuery(document).ready(function($) {
  if(DEBUG) debug_performanceObserver();
  $("#outer").hide();
  
  $("body").on("click", function(e) {
    removeAll();
  });

  $("#logip, #logagent, #counter, #counter2, #robots").tablesorter({
    theme: 'blue',
    sortList: [[0][1]]
  });
  
  // Add two special tablesorter functions: hex and strnum
  
  $.tablesorter.addParser({
    id: 'hex',
    is: function(s) {
          return false;
    },
    format: function(s) {
          return parseInt(s, 16);
    },
    type: 'numeric'
  });

  $.tablesorter.addParser({
    id: 'strnum',
    is: function(s) {
          return false;
        },
        format: function(s) {
          s = s.replace(/,/g, "");
          return parseInt(s, 10);
        },
        type: 'numeric'
  });

  // Set up analysis tables for tablesorter
  
  $("#os1, #os2, #browser1, #browser2")
  .tablesorter({ headers: { 1: {sorter: 'strnum'}, 2: {sorter: false}, 3: {sorter: false}}, sortList: [[1,1]]});

  // Set up robots for tablesorter
  
  $("#robots").tablesorter({headers: {3: {sorter: 'hex'}}});
 
  // Do this after the 'average' id is set.

  gettracker();

  // The robots tables doesn't need to be deligated.
  
  $("#robots").parent().before("Double Click the 'agent' items to <span class='botsshowhide'>Show Only</span> Agent<br>" +
                      "Click the 'bots' items for human readable info.");

  // This is the agent fiels on both tables. If we double click it
  // toggles between showing all and showing only the one you double
  // clicked on.
  
  //$("#robots td:nth-child(2), #robots2
  //td:nth-child(2)").on("dblclick", function() {
  
  $(".bot_agent").on("dblclick", function() {
    let tr = $(this).closest('table').find('tr');
    let showhide = $(this).closest('table').prev().find('.botsshowhide');

    if(!this.flag) {
      let agent = $(this).text();
      tr.each(function(i, v) {
        if($("td:nth-of-type(2)", v).text() != agent) {
          $(v).hide();
        }
      });
      showhide.text("Show All");
    } else {
      tr.show();
      showhide.text("Show Only");
    }
    this.flag = !this.flag;
  });

  // Click on the ip address of any of the tables.
  // Look for ctrlKey and does show only ip.
  // Looks for altKey and does http://ipinfo.io via curl to get info on
  // ip.

  // "td:first-child"
  
  $("#logagent").on("click", ".trk_ip", function(e) {
    ipaddress(e, this);
  });

  // Popup a human version of 'isJavaScript' for tracker table and
  // 'robots' in bots table. Tracker table is column 9 and bots table
  // is column 4

  $("body").on("click", ".trk_js, .trk_botAsBits, .bot_botAsBits", function(e) {
    let js = parseInt($(this).text(), 16),
    h = '', ypos, xpos,
    human;

    let table = $(this).closest("table");
    let pos = $(this).position(); // get the top and left

    // The td is in a tr which in in a tbody, so table is three
    // prents up.

    if($(this).hasClass('trk_js')) {
      human = tracker; // tracker was set in webstats.php in the inlineScript
      xpos = pos.left - 300;
    } else if($(this).hasClass('trk_botAsBits')) {
      human = robots; 
      xpos = pos.left - 300; // Push this to the left so it will render full size
    } else if($(this).hasClass('bot_botAsBits')) {
      human = robots;
      xpos = pos.left + 150;
    } else {
      console.log("ERROR human:", human);
      e.stopPropagation();
      return;
    }
    
    ypos = pos.top;

    console.log("human:", human);
    for(let [k, v] of Object.entries(human)) {
      h += (js & k) ? v + "<br>" : '';
    }

    removeAll();

    // Now append FindBot to the table.

    table.append("<div id='FindBot'>"+h+"</div>");
    $("#FindBot").css({
      top: ypos+"px",
      left: xpos+"px"
    });
    
    if(table.attr('id') == "tracker") {
      // For tracker recalculate the xpos based on the size of the
      // FindBot item.

      xpos = pos.left - ($("#FindBot").width() + 35); // we add the border and padding (30px) plus a mig.
      $("#FindBot").css("left", xpos + "px");
    }

    e.stopPropagation();
  });

  // Columns 2, 3 and 4 are page, finger and agent.
  // If just a click then show a popup with the full text.
  // If ctrl-click on agent with a 'http' prefix brings up the
  // website of the good-bot.
  // If ctrl-click on page (cellIndex 1) shows only that page (toggle).
  // There is no ctrl-click for finger.  
  
  $("body").on("click", ".trk_page, .trk_finger, .trk_agent", function(e) {
    removeAll();

    // Ctrl-click on agent shows a new tab with the http
    // information about the agent. 
    // Ctrl-click on page toggles the display from all pages to just
    // the page ctrl-clicked on and back.
    // Finger has no ctrl-click.
    
    if(e.ctrlKey) {
      if($(this)[0].cellIndex == 3) { // cellIndex 3 is td 4
        if($(this).css("color") == "rgb(255, 0, 0)") { // RED means it is a bot and may have information.
          const txt = $(this).text();
          const pat = /(http.?:\/\/.*?)\)/;
          const found = txt.match(pat);

          if(found) {
            window.open(found[1], "bot");
          }
        }
        e.stopPropagation();
      } else if($(this)[0].cellIndex == 2) { // cellIndex 2 is td 3
        let finger = ($(this).text()).split(' :')[0];
        let ip = $(this).closest('tr').find('.co-ip').text();
        let pos = $(this).position();
        let xpos = pos.left; // + $(this).width();
        let ypos = pos.top + 50;
        let table = $(this).closest("table");

        $.ajax(ajaxurl, {
          type: 'post',
          data: {page: 'fingerToGps', finger: finger, site: thesite, ip: ip},
          success: function(data) {
            console.log("data: ", data);
            let items = '';
            let cnt = 0;

            if(data != "NOT FOUND") {
              const ar = JSON.parse(data).sort();
              let last = '';

              for(let item in ar) {
                if(last == ar[item]) {
                  continue;
                }
                cnt++;
                last = ar[item];
                items += "<span class='item'>"+ar[item]+"</span><br>";
              }
            } else {
              items = data;
            }
            removeAll();

            table.append("<div id='FindBot'>"+items+"</div>");
            $("#FindBot").css({
              top: ypos+"px",
              left: xpos+"px"
            });
            if(cnt == 1) {
              $("#FindBot .item").trigger('click');
            }
          },
          error: function(err) {
            console.log("ERROR fingerToGps:", err);
          }
        });
        e.stopPropagation();
      } else if($(this)[0].cellIndex == 1) { // cellIndex 1 is td 2
        // Second field 'page' ctrl clicked

        let msg;

        if(flags.page) { // toggle flag
          flags.page = false;

          // flag is false so show all of the pages.
          
          $("#tracker tr").removeClass('page');

          for(let f in flags) {
            if(flags[f] == true) {
              $("."+f).show();
            }
          }
          $(".normal").show();
          msg = "Show Only Page";
        } else {
          // Show only the page. All information is just for this page.
          
          flags.page = true;
          let page = $(this).text();
          $("#tracker td:nth-child(2)").each(function(i, v) { // 2 is page
            if($(v).text() == page) {
              $(v).parent().addClass('page');
            }
          });
          $("#tracker tr").not(".page").hide();
          msg = "Show All Page";
        }
        $("#page").text(msg);
        e.stopPropagation();
      }
    } else {
      // This was NOT a ctrlKay. Just a normal 'click' show popup a
      // full display of the field.
      
      let ypos, xpos;
      let pos = $(this).position();
      xpos = pos.left - 200;
      ypos = pos.top;

      if($(this).text()) {
        // Display a pop up to show the full text of the field.
        
        $("#tracker").append("<div id='Overflow'>"+$(this).text()+"</div>");
        $("#Overflow").css({
          top: ypos+"px",
          left: xpos+"px"
        });
        e.stopPropagation()
      };
    };
  });

  // ipinfo. Get gps and display the google map.

  $("body").on("click", "#FindBot .location, #FindBot .item", function(e) {
    let t = $("#FindBot").position().top + $(this).height() + 10;

    removeAll();
    
    let gps = ($(this).text()).split(",");
    const pos = {
      lat: parseFloat(gps[0]),
      lng: parseFloat(gps[1])
    }

    let h, w, l;

    if(resized) {
      h = uiheight;
      w = uiwidth;
      t = uitop;
      l = uileft;
    } else {
      if(isMobile()) {
        h = "360px";
        w = "360px";
        l= "25%";
      } else {
        h = "500px";
        w = "500px";
        l = "50%";
      }
    }
    //console.log("top="+t+", left="+l);

    if($("#tracker #outer").length == 0) {
      $("#tracker tbody").append($("#outer"));
    }
    
    marker.setOptions( {
      position: pos,
      map,
      visible: true
    });


    map.setOptions( {center: pos, zoom: 9, mapTypeId: google.maps.MapTypeId.HYBRID} );

    $("#outer").css({top: t, left: l, width: w, height: h}).show();

    e.stopPropagation();
  });
});

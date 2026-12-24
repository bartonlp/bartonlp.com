/*
 * webstats.js for bartonlp.com/otherpages/webstats.php.
 * Native JavaScript; no jQuery or Tablesorter dependency in this file.
 *
 * Existing PHP globals: homeIp, myIp, thesite, mask, thedate,
 * tracker and robots (setupjava.i.php / webstats.php).
 * Google Maps globals: map, marker, resized, uiwidth, uiheight,
 * and isMobile() (maps.js / SiteClass).
 */

'use strict';

const DEBUG = false;
const ajaxurl = 'https://bartonlp.com/otherpages/webstats-ajax.php';

const flags = {
  all: false,
  webmaster: false,
  bots: false,
  ip6: true
};

var thedate; // Set by webstats.php; this declaration does not reset it.

// Store the actual values, not just true/false, of the two filters.
let selectedIp = null;
let selectedPage = null;
let loadingTracker = false;
let popupRequest = 0;

const sorterState = new WeakMap();

// Common DOM and AJAX helpers.

function setWebstatsText(id, value) {
  const el = document.getElementById(id);
  if(el) {
    el.textContent = value;
  }
}

async function webstatsPost(data) {
  const response = await fetch(ajaxurl, {
    method: 'POST',
    headers: new URL(ajaxurl).origin === location.origin
      ? {'X-Requested-With': 'XMLHttpRequest'} : {},
    body: new URLSearchParams(data)
  });
  if(!response.ok) {
    throw new Error(`HTTP ${response.status}`);
  }
  return response;
}

// The existing PHP endpoint returns formatted HTML, including country
// details and GPS links. Keep its markup and classes. PHP must still
// escape all untrusted database and external-service values.
function setServerHtml(element, html) {
  const template = document.createElement('template');
  template.innerHTML = html;

  // Basic defense in depth, NOT a general-purpose HTML sanitizer.
  template.content.querySelectorAll('script, iframe, object, embed, base, meta, link, style, svg, math, template')
    .forEach(el => el.remove());

  template.content.querySelectorAll('*').forEach(el => {
    for(const attr of [...el.attributes]) {
      const name = attr.name.toLowerCase();
      const value = attr.value.replace(/[\s\u0000-\u001f]/g, '');

      if(name.startsWith('on') || name === 'srcdoc' ||
         (['href', 'src', 'action', 'formaction', 'xlink:href'].includes(name) &&
          /^(?:javascript|vbscript|data):/i.test(value))) {
        el.removeAttribute(attr.name);
      }
    }
  });

  element.replaceChildren(template.content);
}

function removeAll() {
  // Invalidate any outstanding popup request.
  popupRequest++;
  document.getElementById('Overflow')?.remove();
  document.getElementById('FindBot')?.remove();
  const outer = document.getElementById('outer');
  if(outer) {
    outer.style.display = 'none';
  }
}

// Display popups in the viewport, never inside a table or scrolling div.
// The anchor is the cell that was clicked.
function showWebstatsPopup(id, anchor, content, html = false) {
  removeAll();
  const popup = document.createElement('div');
  popup.id = id;
  if(content instanceof Node) {
    popup.append(content);
  } else if(html) {
    setServerHtml(popup, content);
  } else {
    popup.textContent = content;
  }
  popup.querySelectorAll('.location, .item').forEach(item => {
    item.style.cursor = 'pointer';
  });
  document.body.append(popup);

  Object.assign(popup.style, {
    position: 'fixed',
    zIndex: '9998',
    maxWidth: 'calc(100vw - 16px)',
    maxHeight: 'calc(100vh - 16px)',
    boxSizing: 'border-box',
    overflow: 'auto',
    overflowWrap: 'anywhere',
    backgroundColor: 'white',
    color: 'black',
    border: '2px solid black',
    padding: '10px'
  });
  const rect = anchor.getBoundingClientRect();
  const width = popup.offsetWidth;
  const height = popup.offsetHeight;
  let left = rect.right + 10;
  if(left + width > window.innerWidth - 8) {
    left = rect.left - width - 10;
  }

  popup.style.left = Math.max(8, Math.min(left, window.innerWidth - width - 8)) + 'px';
  popup.style.top = Math.max(8, Math.min(rect.top, window.innerHeight - height - 8)) + 'px';
  return popup;
}

function debug_performanceObserver() {
  try {
    const observer = new PerformanceObserver(list => {
      for(const entry of list.getEntries()) {
        if(entry.entryType === 'navigation') {
          const date = entry.serverTiming.find(t => t.name === 'date');
          const time = entry.serverTiming.find(t => t.name === 'time');

          if(date && time) {
            // webstats.php supplies nanoseconds in this Server-Timing field.
            console.log('Server Timing: date=' + date.description +
                        ', time=' + time.duration / 1e6);
          }
        } else {
          console.log('Name:', entry.name, 'Type:', entry.entryType,
                      'Start:', entry.startTime, 'Duration:', entry.duration);
        }
      }
    });

    observer.observe({type: 'navigation', buffered: true});
    const resources = new PerformanceObserver(list => {
      for(const entry of list.getEntries()) {
        console.log('Name:', entry.name, 'Type:', entry.entryType,
                    'Start:', entry.startTime, 'Duration:', entry.duration);
      }
    });

    resources.observe({type: 'resource', buffered: true});
  } catch(err) {
    console.log('ERROR PerformanceObserver:', err);
  }
}

// Time calculations.

function timeToSeconds(timeStr) {
  return String(timeStr).split(':').map(Number)
    .reduce((total, n) => total * 60 + n, 0);
}

function secondsToTime(secs) {
  secs = Math.ceil(secs);
  const hours = Math.floor(secs / 3600);
  const minutes = Math.floor(secs % 3600 / 60);
  const seconds = secs % 60;
  return [hours, minutes, seconds]
    .map(n => String(n).padStart(2, '0')).join(':');
}

function calcAv() {
  let secs = 0, cnt = 0;
  document.querySelectorAll('#tracker tbody .trk_difftime').forEach(cell => {
    if(!cell.getClientRects().length) {
      return;
    }
    const seconds = timeToSeconds(cell.textContent);
    if(Number.isFinite(seconds) && seconds > 0 && seconds <= 7200) {
      secs += seconds;
      cnt++;
    }
  });
  setWebstatsText('average', secondsToTime(cnt ? secs / cnt : 0));
}

// Tracker filters. Every filter is applied in the same place.

function cellIp(cell) {
  return (cell?.querySelector('.co-ip')?.textContent ??
          cell?.querySelector('span')?.textContent ??
          cell?.textContent ?? '').trim();
}

function trackerRows() {
  return document.querySelectorAll('#tracker tbody tr');
}

function applyFilters() {
  trackerRows().forEach(row => {
    if(!row.cells[0] || row.cells[0].colSpan !== 1) {
      return;
    }
    const ip = cellIp(row.cells[0]);
    const page = row.cells[1]?.textContent.trim() ?? '';
    const webmaster = row.classList.contains('webmaster');
    const bot = row.classList.contains('bots');

    // A row that belongs to both groups is visible if either is enabled.
    let show = webmaster || bot
      ? (webmaster && flags.webmaster) || (bot && flags.bots)
      : row.classList.contains('normal') ||
        (flags.all && row.classList.contains('all'));
    if(!flags.ip6 && ip.includes(':')) {
      show = false;
    }
    if(selectedIp !== null && ip !== selectedIp) {
      show = false;
    }
    if(selectedPage !== null && page !== selectedPage) {
      show = false;
    }
    row.classList.toggle('ip', selectedIp !== null && ip === selectedIp);
    row.classList.toggle('page', selectedPage !== null && page === selectedPage);
    row.style.display = show ? 'table-row' : 'none';
  });
  setWebstatsText('all', flags.all && flags.webmaster && flags.bots ? 'Hide All' : 'Show All');
  setWebstatsText('webmaster', flags.webmaster ? 'Hide webmaster' : 'Show webmaster');
  setWebstatsText('bots', flags.bots ? 'Hide bots' : 'Show bots');
  setWebstatsText('ip6only', flags.ip6 ? 'Hide IPV6' : 'Show IPV6');
  setWebstatsText('ip', selectedIp === null ? 'Show Only IP' : 'Show All IP');
  setWebstatsText('page', selectedPage === null ? 'Show Only Page' : 'Show All Page');

  calcAv();
}

function hideIt(f) {
  flags[f] = false;
  if(f === 'all') {
    flags.webmaster = false;
    flags.bots = false;
  }

  applyFilters();
}

function showIt(f) {
  flags[f] = true;
  if(f === 'all') {
    flags.webmaster = true;
    flags.bots = true;
  }

  applyFilters();
}

// Get country information. Await this before classifying tracker rows.

async function getcountry() {
  const cells = [...document.querySelectorAll('#tracker tbody td.trk_ip')]
    .filter(cell => cell.colSpan === 1);
  const entries = cells.map(cell => ({cell, ip: cellIp(cell)}));
  const ips = [...new Set(entries.map(entry => entry.ip).filter(Boolean))];
  if(!ips.length) {
    return;
  }
  let countries = {};

  try {
    const response = await webstatsPost({list: JSON.stringify(ips)});
    countries = await response.json();
  } catch(err) {
    console.error('ERROR list:', err);
  }
  for(const {cell, ip} of entries) {
    const span = document.createElement('span');
    span.className = 'co-ip';
    span.textContent = ip;
    const country = document.createElement('div');
    country.className = 'country';

    // The endpoint returns HTML, not just a plain country name.
    setServerHtml(country, countries?.[ip] ?? 'Unknown');

    cell.replaceChildren(span, document.createElement('br'), country);
  }
}

function isWebmaster(ip) {
  if(typeof myIp === 'undefined' || !ip) {
    return false;
  }
  const ips = Array.isArray(myIp) ? myIp : String(myIp).split(/[\s,]+/);
  return ips.includes(ip);
}

function colorWebmaster(cell, ip) {
  const home = typeof homeIp !== 'undefined' && ip === homeIp;

  cell.style.color = home ? 'white' : 'black';
  cell.style.backgroundColor = home ? 'green' : 'lightgreen';
}

function dotracker() {
  document.querySelectorAll('#logagent tbody td.log_IP').forEach(cell => {
    const ip = cellIp(cell);
    if(isWebmaster(ip)) {
      colorWebmaster(cell, ip);
    }
  });

  // Preserve the server's initial normal/all classification. Do this
  // once for each freshly downloaded table, before applying any filters.
  trackerRows().forEach(row => {
    const cell = row.cells[0];
    if(!cell || cell.colSpan !== 1) {
      return;
    }
    const ip = cellIp(cell);
    const webmaster = isWebmaster(ip) || row.classList.contains('webmaster');
    const bot = row.classList.contains('bots');
    if(webmaster) {
      row.classList.add('webmaster');
      colorWebmaster(cell, ip);
    }
    if(bot && row.cells[3]) {
      row.cells[3].style.color = 'red';
    }
    const wasVisible = getComputedStyle(row).display !== 'none';
    row.classList.toggle('normal', !webmaster && !bot && wasVisible);
  });

  applyFilters();
}

// Native table sorting. Header clicks or Enter/Space toggle ascending
// and descending. Footers are never sorted. Preserve hidden rows.

const sortCollator = new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});

function sortValue(cell, type) {
  if(!cell) {
    return '';
  }
  if(cell.dataset.sort === undefined && cell.querySelector('.co-ip')) {
    return cellIp(cell);
  }
  const value = (cell.dataset.sort ?? cell.textContent).trim();
  if(type === 'hex') {
    return /^[\da-f]+$/i.test(value.replace(/^0x/i, ''))
      ? parseInt(value, 16) : '';
  }
  if(type === 'strnum') {
    const n = Number(value.replace(/,/g, ''));
    return value && Number.isFinite(n) ? n : '';
  }
  if(cell.classList.contains('trk_difftime') && value) {
    const n = timeToSeconds(value);
    return Number.isFinite(n) ? n : '';
  }
  const number = value.replace(/,/g, '');
  return /^[-+]?\d+(?:\.\d+)?$/.test(number) ? Number(number) : value;
}

function sortWebstatsTable(table, index, direction = 1) {
  const state = sorterState.get(table);
  if(!state || state.types[index] === false) {
    return;
  }
  const type = state.types[index];
  for(const tbody of table.tBodies) {
    const rows = [...tbody.rows];

    rows.sort((a, b) => {
      const av = sortValue(a.cells[index], type);
      const bv = sortValue(b.cells[index], type);

      // Empty values go last in both directions.
      if(av === '' || bv === '') {
        return av === bv ? 0 : av === '' ? 1 : -1;
      }

      const cmp = typeof av === 'number' && typeof bv === 'number'
        ? av - bv : sortCollator.compare(String(av), String(bv));

      return direction * cmp;
    });

    tbody.append(...rows);
  }

  state.index = index;
  state.direction = direction;
  for(const header of state.headers) {
    const active = header.cellIndex === index;
    header.classList.toggle('tablesorter-headerAsc', active && direction === 1);
    header.classList.toggle('tablesorter-headerDesc', active && direction === -1);
    header.classList.toggle('headerSortUp', active && direction === 1);
    header.classList.toggle('headerSortDown', active && direction === -1);
    header.classList.toggle('tablesorter-headerUnSorted', !active);
    header.setAttribute('aria-sort', active
      ? (direction === 1 ? 'ascending' : 'descending') : 'none');
  }
}

function setupSorter(table, types = {}, initial = null) {
  if(!table || sorterState.has(table)) {
    return;
  }
  const headerRow = table.tHead?.rows[table.tHead.rows.length - 1];
  if(!headerRow) {
    return;
  }
  const headers = [...headerRow.cells];
  const state = {headers, types, index: -1, direction: 1};
  sorterState.set(table, state);

  table.classList.add('tablesorter', 'tablesorter-blue');

  headers.forEach(header => {
    const index = header.cellIndex;
    if(types[index] === false || header.colSpan !== 1) {
      return;
    }

    header.classList.add('header', 'tablesorter-header', 'tablesorter-headerUnSorted');
    header.setAttribute('aria-sort', 'none');
    header.tabIndex = 0;
    header.style.cursor = 'pointer';

    function toggleSort() {
      const direction = state.index === index ? -state.direction : 1;
      sortWebstatsTable(table, index, direction);
    }

    header.addEventListener('click', e => {
      if(!e.target.closest('a, button, input, select')) {
        toggleSort();
      }
    });

    header.addEventListener('keydown', e => {
      if(e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        toggleSort();
      }
    });
  });
  if(initial) {
    sortWebstatsTable(table, initial[0], initial[1]);
  }
}

function setupSorters() {
  for(const id of ['logip', 'logagent', 'counter', 'counter2']) {
    setupSorter(document.getElementById(id));
  }

  for(const id of ['robots', 'robots2']) {
    setupSorter(document.getElementById(id), {3: 'hex'});
  }
  for(const id of ['os1', 'os2', 'browser1', 'browser2']) {
    setupSorter(document.getElementById(id), {1: 'strnum', 2: false, 3: false}, [1, -1]);
  }
}

// Tracker load and refresh.

function makeTrackerControls() {
  let controls = document.getElementById('beforetracker');
  if(controls) {
    return controls;
  }

  controls = document.createElement('div');
  controls.id = 'beforetracker';

  // Fixed application HTML; no database or user-supplied values here.
  controls.innerHTML = `
    Ctrl Click on the 'ip' items to <span id="ip">Show Only IP</span>.<br>
    Shift Click on the 'ip' items to <span class="red">Show ipinfo.io info</span>.<br>
    Click on GPS coordinates to show the map.<br>
    Click on 'page', 'finger' or 'agent' to see the full field.<br>
    Ctrl Click on 'page' to <span id="page">Show Only Page</span>.<br>
    Ctrl Click on 'finger' for GPS; Ctrl Click on a bot agent for its website.<br>
    Click on the 'js' or bot bits to see human readable info.<br>
    Average stay time: <span id="average">00:00:00</span>
    (times over two hours are discarded.)<br>
    <button type="button" id="webmaster">Show webmaster</button>
    <button type="button" id="bots">Show bots</button>
    <button type="button" id="all">Show All</button><br>
    <button type="button" id="update">Update Fields</button>
    <button type="button" id="ip6only">Hide IPV6</button>
    <span id="trackerstatus" role="status"></span>
  `;
  document.getElementById('trackerdiv').before(controls);

  // These labels can also be clicked to clear a filter, even if no
  // matching rows remain after refreshing.
  for(const id of ['ip', 'page']) {
    const label = document.getElementById(id);
    label.tabIndex = 0;
    label.setAttribute('role', 'button');
    label.style.cursor = 'pointer';
    label.addEventListener('keydown', e => {
      if(e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        label.click();
      }
    });
  }
  return controls;
}

async function gettracker() {
  const container = document.getElementById('trackerdiv');
  if(!container || loadingTracker) {
    return;
  }

  loadingTracker = true;
  makeTrackerControls();
  removeAll();
  const buttons = document.querySelectorAll('#beforetracker button');
  buttons.forEach(button => button.disabled = true);
  setWebstatsText('trackerstatus', 'Loading tracker...');

  // Remember the current sort order on refresh.
  const previous = sorterState.get(document.getElementById('tracker'));
  const initial = previous && previous.index !== -1
    ? [previous.index, previous.direction] : null;

  try {
    const response = await webstatsPost({
      page: 'gettracker',
      site: thesite,
      thedate: thedate ?? ''
    });

    setServerHtml(container, await response.text());

    await getcountry();
    dotracker();
    const table = document.getElementById('tracker');
    if(table) {
      // The original tracker sorter used column 7 for the hex JS value.
      // Also identify the bot bit column by its PHP-generated class.
      const types = {6: 'hex'};
      const first = table.tBodies[0]?.rows[0];

      if(first) {
        for(const cell of first.cells) {
          if(cell.matches('.trk_js, .trk_botAsBits')) {
            types[cell.cellIndex] = 'hex';
          }
        }
      }

      setupSorter(table, types, initial);
    }
    setWebstatsText('trackerstatus', '');
  } catch(err) {
    console.error('ERROR gettracker:', err);
    setWebstatsText('trackerstatus', 'Unable to update tracker: ' + err.message);
  } finally {
    loadingTracker = false;
    buttons.forEach(button => button.disabled = false);
  }
}

// IP, page, agent and fingerprint actions.

async function ipaddress(e, self) {
  const ip = cellIp(self);
  if(!ip) {
    return;
  }
  if(e.ctrlKey) {
    if(self.closest('table')?.id === 'tracker') {
      removeAll();
      selectedIp = selectedIp === ip ? null : ip;
      applyFilters();
    }
    return;
  }
  if(e.shiftKey) {
    removeAll();
    const request = popupRequest;

    try {
      const response = await webstatsPost({page: 'curl', ip});
      const data = await response.text();

      if(request === popupRequest && self.isConnected) {
        showWebstatsPopup('FindBot', self, data, true);
      }
    } catch(err) {
      console.error('ERROR curl:', err);
      if(request === popupRequest && self.isConnected) {
        showWebstatsPopup('FindBot', self, 'IP lookup failed: ' + err.message);
      }
    }

    return;
  }

  removeAll();
}

function showBits(cell) {
  const value = parseInt(cell.textContent.trim(), 16);
  const human = cell.classList.contains('trk_js')
    ? (typeof tracker === 'undefined' ? {} : tracker)
    : (typeof robots === 'undefined' ? {} : robots);
  const content = document.createDocumentFragment();
  for(const [key, label] of Object.entries(human)) {
    if(value & Number(key)) {
      content.append(document.createTextNode(String(label)), document.createElement('br'));
    }
  }
  if(!content.childNodes.length) {
    content.append(document.createTextNode('No flags set'));
  }

  showWebstatsPopup('FindBot', cell, content);
}

async function fingerprintGps(cell) {
  const finger = cell.textContent.trim().split(' :')[0];
  const ip = cellIp(cell.closest('tr')?.cells[0]);

  removeAll();
  const request = popupRequest;

  try {
    const response = await webstatsPost({
      page: 'fingerToGps',
      finger,
      site: thesite,
      ip
    });
    const data = await response.text();
    if(request !== popupRequest || !cell.isConnected) {
      return;
    }
    if(data.trim() === 'NOT FOUND') {
      showWebstatsPopup('FindBot', cell, 'NOT FOUND');
      return;
    }
    const items = [...new Set(JSON.parse(data))].sort();
    const content = document.createDocumentFragment();
    if(!items.length) {
      showWebstatsPopup('FindBot', cell, 'No GPS coordinates found');
      return;
    }
    for(const gps of items) {
      const item = document.createElement('span');
      item.className = 'item';
      item.textContent = gps;
      item.style.cursor = 'pointer';
      content.append(item, document.createElement('br'));
    }

    showWebstatsPopup('FindBot', cell, content);
    if(items.length === 1) {
      showWebstatsMap(items[0]);
    }
  } catch(err) {
    console.error('ERROR fingerToGps:', err);
    if(request === popupRequest && cell.isConnected) {
      showWebstatsPopup('FindBot', cell, 'GPS lookup failed: ' + err.message);
    }
  }
}

function trackerField(e, cell) {
  if(!e.ctrlKey) {
    const text = cell.textContent.trim();
    if(text) {
      showWebstatsPopup('Overflow', cell, text);
    }
    return;
  }
  if(cell.classList.contains('trk_page')) {
    removeAll();
    const page = cell.textContent.trim();
    selectedPage = selectedPage === page ? null : page;
    applyFilters();
  } else if(cell.classList.contains('trk_finger')) {
    void fingerprintGps(cell);
  } else if(cell.classList.contains('trk_agent')) {
    removeAll();
    if(cell.closest('tr')?.classList.contains('bots') ||
       getComputedStyle(cell).color === 'rgb(255, 0, 0)') {
      const found = cell.textContent.match(/(https?:\/\/[^\s)]+)/i);

      if(found) {
        window.open(found[1], 'bot', 'noopener');
      }
    }
  }
}

// Google Maps. Keep the existing map and marker from maps.js.

function showWebstatsMap(gps) {
  const parts = String(gps).trim().split(',');
  const pos = {
    lat: Number(parts[0]),
    lng: Number(parts[1])
  };
  if(parts.length !== 2 || parts.some(part => !part.trim()) ||
     !Number.isFinite(pos.lat) || !Number.isFinite(pos.lng) ||
     Math.abs(pos.lat) > 90 || Math.abs(pos.lng) > 180) {
    console.error('Invalid GPS coordinates:', gps);
    return;
  }
  const outer = document.getElementById('outer');
  if(!outer || typeof map === 'undefined' || !map ||
     typeof marker === 'undefined' || !marker) {
    console.error('Google Maps is not ready');
    return;
  }

  removeAll();
  const mobile = typeof isMobile === 'function' ? isMobile() : window.innerWidth < 600;
  const size = mobile ? 360 : 500;
  const wasResized = typeof resized !== 'undefined' && resized;
  const savedWidth = wasResized && typeof uiwidth !== 'undefined' ? parseFloat(uiwidth) : size;
  const savedHeight = wasResized && typeof uiheight !== 'undefined' ? parseFloat(uiheight) : size;
  const w = Math.min(savedWidth > 0 ? savedWidth : size, window.innerWidth - 16);
  const h = Math.min(savedHeight > 0 ? savedHeight : size, window.innerHeight - 16);

  // Fixed coordinates are relative to the window, not the huge table.
  // Do not put the map inside a table or tbody.
  Object.assign(outer.style, {
    position: 'fixed',
    top: Math.max(8, Math.min(100, window.innerHeight - h - 8)) + 'px',
    left: Math.max(8, Math.min(window.innerWidth * 0.25, window.innerWidth - w - 8)) + 'px',
    width: w + 'px',
    height: h + 'px',
    zIndex: '9999',
    display: 'block'
  });

  // AdvancedMarkerElement has no setOptions().
  if(typeof marker.setOptions === 'function') {
    marker.setOptions({position: pos, map, visible: true});
  } else {
    marker.position = pos;
    marker.map = map;
  }

  map.setOptions({
    center: pos,
    zoom: 9,
    mapTypeId: google.maps.MapTypeId.HYBRID
  });

  // Give the browser a chance to lay out the previously hidden map.
  requestAnimationFrame(() => {
    if(outer.style.display !== 'none') {
      google.maps.event?.trigger(map, 'resize');
      if(typeof map.setCenter === 'function') {
        map.setCenter(pos);
      }
    }
  });
}

// Robot agent double-click filter (per table, never hide the header).

function setupRobotFilter() {
  const tables = new Set([...document.querySelectorAll('.bot_agent')]
    .map(cell => cell.closest('table')).filter(Boolean));

  for(const table of tables) {
    const info = document.createElement('div');
    info.innerHTML = "Double Click the 'agent' items to <span class='botsshowhide'>Show Only</span> Agent<br>" +
                     "Click the 'bots' items for human readable info.";

    (table.parentElement?.classList.contains('scrolling') ? table.parentElement : table).before(info);
    let selectedAgent = null;

    table.addEventListener('dblclick', e => {
      const cell = e.target.closest('.bot_agent');

      if(!cell) {
        return;
      }

      const agent = cell.textContent.trim();
      selectedAgent = selectedAgent === agent ? null : agent;

      table.querySelectorAll('tbody tr').forEach(row => {
        const value = row.querySelector('.bot_agent')?.textContent.trim() ??
                      row.cells[1]?.textContent.trim();

        row.style.display = selectedAgent === null || value === selectedAgent
          ? 'table-row' : 'none';
      });

      info.querySelector('.botsshowhide').textContent =
        selectedAgent === null ? 'Show Only' : 'Show All';
    });
  }
}

// One delegated click handler works on both original and Ajax-created rows.
// Handle specific actions BEFORE the general outside-click dismissal.

function handleWebstatsClick(e) {
  if(!(e.target instanceof Element)) {
    return;
  }
  const target = e.target;
  const item = target.closest('#FindBot .location, #FindBot .item');
  if(item) {
    showWebstatsMap(item.textContent);
    return;
  }
  if(target.closest('#removemsg')) {
    removeAll();
    return;
  }

  // Google Maps and popups must remain open while they are being used.
  // Keep Google Maps open while it is being used.
  if(target.closest('#outer')) {
    return;
  }

  // Close a popup when clicked.
  if(target.closest('#FindBot, #Overflow')) {
    removeAll();
    return;
  }
  const control = target.closest('#beforetracker button, #beforetracker #ip, #beforetracker #page');
  if(control) {
    removeAll();

    switch(control.id) {
      case 'all':
        flags.all && flags.webmaster && flags.bots ? hideIt('all') : showIt('all');
        break;
      case 'webmaster':
      case 'bots':
        flags[control.id] ? hideIt(control.id) : showIt(control.id);
        break;
      case 'ip6only':
        flags.ip6 = !flags.ip6;
        applyFilters();
        break;
      case 'update':
        void gettracker();
        break;
      case 'ip':
        selectedIp = null;
        applyFilters();
        break;
      case 'page':
        selectedPage = null;
        applyFilters();
        break;
    }

    return;
  }
  const cell = target.closest('td');
  if(cell) {
    const table = cell.closest('table');
    if(cell.matches('.trk_js, .trk_botAsBits, .bot_botAsBits')) {
      showBits(cell);
      return;
    }
    if(!loadingTracker && table?.id === 'tracker') {
      if(cell.cellIndex === 0) {
        void ipaddress(e, cell);
        return;
      }

      if(cell.matches('.trk_page, .trk_finger, .trk_agent')) {
        trackerField(e, cell);
        return;
      }
    }
    if(table?.id === 'logagent' && cell.cellIndex === 0) {
      void ipaddress(e, cell);
      return;
    }

    // Let the separate maps.js handle the geographic table. Do not
    // immediately hide a map it may have opened during this click.
    if(table?.id === 'mygeo') {
      document.getElementById('Overflow')?.remove();
      document.getElementById('FindBot')?.remove();
      popupRequest++;
      return;
    }
  }

  removeAll();
}

function initializeWebstats() {
  if(DEBUG) {
    debug_performanceObserver();
  }

  removeAll();
  setupSorters();
  setupRobotFilter();
  document.body.addEventListener('click', handleWebstatsClick);

  void gettracker();
}

// Native replacement for jQuery(document).ready().
if(document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initializeWebstats, {once: true});
} else {
  initializeWebstats();
}

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function makeElement(id, initialValue = '') {
  const listeners = {};
  const attrs = {};
  const classes = new Set();
  const el = {
    id,
    value: initialValue,
    textContent: '',
    innerHTML: '',
    disabled: false,
    options: [],
    selectedIndex: 0,
    classList: {
      add: (...c) => c.forEach((x) => classes.add(x)),
      remove: (...c) => c.forEach((x) => classes.delete(x)),
      toggle: (c, force) => {
        if (force === undefined) {
          if (classes.has(c)) classes.delete(c); else classes.add(c);
        } else if (force) {
          classes.add(c);
        } else {
          classes.delete(c);
        }
      },
      contains: (c) => classes.has(c)
    },
    addEventListener(type, fn) {
      if (!listeners[type]) listeners[type] = [];
      listeners[type].push(fn);
    },
    dispatch(type, extra = {}) {
      const evt = Object.assign({
        type,
        target: el,
        defaultPrevented: false,
        preventDefault() { this.defaultPrevented = true; }
      }, extra);
      (listeners[type] || []).forEach((fn) => fn.call(el, evt));
      return evt;
    },
    setAttribute(k, v) { attrs[k] = String(v); },
    getAttribute(k) { return attrs[k] ?? null; },
    querySelectorAll() { return []; },
    querySelector() { return null; },
    focus() {}
  };
  return el;
}

function createOperasiFormHarness() {
  const elements = {};
  const ids = [
    'dms_lat_deg', 'dms_lat_min', 'dms_lat_sec', 'dms_lat_dir',
    'dms_lng_deg', 'dms_lng_min', 'dms_lng_sec', 'dms_lng_dir',
    'koordinat', 'dms_preview_text', 'strip-summary-lkp',
    'lkp_lat', 'lkp_lng', 'origin_lat', 'origin_lng', 'origin_name',
    'jarak_angka', 'jarak_unit', 'radial_angka', 'eta_lokasi',
    'manual_route_json', 'route_geometry', 'route_meta_json', 'vessel_speed_knots',
    'auto-route-controls', 'auto-route-profile', 'auto-route-transition-wrap', 'auto-route-transition',
    'auto-route-loading-pill', 'btn-recalc-auto-route', 'auto-route-status-line', 'auto-route-warning-banner',
    'hybrid-land-speed-wrap', 'btn-mode-direct', 'btn-mode-auto', 'btn-mode-manual',
    'form-inisiasi-ops'
  ];
  ids.forEach((id) => { elements[id] = makeElement(id); });
  elements.dms_lat_deg.value = '4';
  elements.dms_lat_min.value = '6';
  elements.dms_lat_sec.value = '0';
  elements.dms_lat_dir.value = 'S';
  elements.dms_lng_deg.value = '122';
  elements.dms_lng_min.value = '36';
  elements.dms_lng_sec.value = '0';
  elements.dms_lng_dir.value = 'E';
  elements.jarak_unit.value = 'KM';

  let submitCalls = 0;
  let actualSubmits = 0;
  elements['form-inisiasi-ops'].requestSubmit = function () {
    submitCalls++;
    const evt = this.dispatch('submit');
    if (!evt.defaultPrevented) {
      actualSubmits++;
    }
    return evt;
  };
  elements['form-inisiasi-ops'].submit = function () {
    actualSubmits++;
  };

  // Controlled virtual timers
  let now = 0;
  let nextTimerId = 1;
  const timers = new Map();
  function fakeSetTimeout(fn, ms) {
    const id = nextTimerId++;
    timers.set(id, { id, fn, runAt: now + (ms || 0) });
    return id;
  }
  function fakeClearTimeout(id) {
    timers.delete(id);
  }
  async function advanceTime(ms) {
    const target = now + ms;
    while (true) {
      let next = null;
      for (const t of timers.values()) {
        if (t.runAt <= target && (!next || t.runAt < next.runAt)) {
          next = t;
        }
      }
      if (!next) break;
      timers.delete(next.id);
      now = next.runAt;
      next.fn();
      await flushMicrotasks();
    }
    now = target;
    await flushMicrotasks();
  }
  async function flushMicrotasks() {
    for (let i = 0; i < 4; i++) {
      await new Promise((resolve) => setImmediate(resolve));
    }
  }

  // Deferred fetch queue
  const fetchCalls = [];
  function fakeFetch(url, options = {}) {
    let resolveFn, rejectFn;
    let aborted = false;
    const p = new Promise((res, rej) => {
      resolveFn = res;
      rejectFn = rej;
    });
    if (options.signal) {
      options.signal.addEventListener('abort', () => {
        aborted = true;
        const err = new Error('Aborted');
        err.name = 'AbortError';
        rejectFn(err);
      });
    }
    const entry = {
      url,
      options,
      body: options.body ? JSON.parse(options.body) : null,
      get aborted() { return aborted; },
      resolveJson(obj, ok = true, status = 200) {
        resolveFn({
          ok,
          status,
          json: async () => obj
        });
      },
      reject(err) { rejectFn(err); }
    };
    fetchCalls.push(entry);
    return p;
  }

  class FakeAbortController {
    constructor() {
      const listeners = [];
      this.signal = {
        aborted: false,
        addEventListener(type, fn) { if (type === 'abort') listeners.push(fn); }
      };
      this.abort = () => {
        if (this.signal.aborted) return;
        this.signal.aborted = true;
        listeners.forEach((fn) => fn());
      };
    }
  }

  const docListeners = {};
  const fakeDocument = {
    getElementById: (id) => elements[id] || null,
    querySelector: () => null,
    querySelectorAll: () => [],
    createElement: (tag) => makeElement(tag),
    addEventListener(type, fn) {
      if (!docListeners[type]) docListeners[type] = [];
      docListeners[type].push(fn);
    }
  };

  const sandbox = {
    window: null,
    globalThis: null,
    document: fakeDocument,
    localStorage: { getItem: () => null, setItem: () => {}, removeItem: () => {} },
    console: { log: () => {}, warn: () => {}, error: () => {} },
    setTimeout: fakeSetTimeout,
    clearTimeout: fakeClearTimeout,
    setInterval: () => 0,
    clearInterval: () => {},
    fetch: fakeFetch,
    AbortController: FakeAbortController,
    L: {
      divIcon: () => ({}),
      polyline: () => ({ addTo() { return this; }, remove() {} }),
      featureGroup: () => ({ addTo() { return this; }, remove() {}, addLayer() {} }),
      marker: () => ({ addTo() { return this; }, setLatLng() {}, setIcon() {}, remove() {} }),
      latLngBounds: () => ({ isValid: () => true })
    },
    URL,
    AlutKategoriUI: { bindInput: () => {} },
    escapeHtml: (s) => String(s || ''),
    __OPS_FORM_CONFIG__: { isEditMode: false, sarUnits: [], satkerKode: 'KDI' }
  };
  sandbox.window = sandbox;
  sandbox.globalThis = sandbox;

  vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../assets/js/gis/geodesy.js'), 'utf8'), sandbox);
  vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../assets/js/pages/operasi_form.js'), 'utf8'), sandbox);

  // Fire DOMContentLoaded to bind jarak_angka input and form submit listeners
  (docListeners.DOMContentLoaded || []).forEach((fn) => fn());

  // Expose internal state inspector via eval in same context
  const inspect = () => vm.runInContext(
    '({ tacticalState, autoRouteDebounceTimer, autoRouteInFlightPromise, isAwaitingAutoRouteBeforeSubmit })',
    vm.createContext ? sandbox : sandbox
  );
  // Note: vm.runInNewContext already created a contextified sandbox!
  const evalInSandbox = (code) => vm.runInContext(code, sandbox);

  return {
    sandbox,
    elements,
    fetchCalls,
    advanceTime,
    flushMicrotasks,
    evalInSandbox,
    getSubmitCounts: () => ({ submitCalls, actualSubmits })
  };
}

test('Fix 2: manual #jarak_angka edit while auto-route is debouncing or in-flight is NOT overwritten on response', async () => {
  const h = createOperasiFormHarness();
  const Geodesy = h.sandbox.QrSarGis.Geodesy;

  const roadPts = [
    { lat: -4.037857, lng: 122.486653 },
    { lat: -4.070000, lng: 122.540000 },
    { lat: -4.100000, lng: 122.600000 }
  ];
  const encoded = Geodesy.encodePolyline(roadPts, 5);

  // Enter auto mode without triggering initial fetch
  h.evalInSandbox("setRoutingMode('auto', false); tacticalState.jarakManuallyEdited = false;");

  // Trigger DMS change -> arms 500ms debounce
  h.elements.dms_lat_deg.value = '4';
  h.elements.dms_lat_min.value = '6';
  h.elements.dms_lat_sec.value = '0';
  h.evalInSandbox('syncDmsToTacticalMap();');

  // Operator manually types custom distance BEFORE debounce fires
  h.elements.jarak_angka.value = '99.50';
  h.elements.jarak_angka.dispatch('input');

  // Advance 500ms so debounced fetch fires
  await h.advanceTime(500);
  assert.equal(h.fetchCalls.length, 1, 'debounced auto-route fetch should fire at 500ms');

  // Resolve slow fetch response with a ~15 km route
  h.fetchCalls[0].resolveJson({
    success: true,
    mode: 'auto_land',
    mode_label: 'Jalur Darat (OSRM)',
    encoded_polyline: encoded,
    anchors: [
      { lat: -4.037857, lng: 122.486653, label: 'Kantor SAR Kendari' },
      { lat: -4.100000, lng: 122.600000, label: 'LKP' }
    ],
    segments: [{ type: 'land', distance_km: 15.20 }]
  });
  await h.flushMicrotasks();

  assert.equal(h.elements.jarak_angka.value, '99.50', 'manual #jarak_angka entered during debounce must NOT be overwritten');
  assert.equal(h.evalInSandbox('tacticalState.jarakManuallyEdited'), true);

  // Also test edit DURING in-flight immediate fetch (e.g. handleAutoProfileChange)
  h.evalInSandbox('tacticalState.jarakManuallyEdited = false;');
  h.elements.jarak_angka.value = '10.00';
  h.evalInSandbox("handleAutoProfileChange('land');");
  assert.equal(h.fetchCalls.length, 2, 'profile change should fire immediate fetch');

  // User types manual value while fetch #2 is still in-flight!
  h.elements.jarak_angka.value = '77.25';
  h.elements.jarak_angka.dispatch('input');

  h.fetchCalls[1].resolveJson({
    success: true,
    mode: 'auto_land',
    mode_label: 'Jalur Darat (OSRM)',
    encoded_polyline: encoded,
    anchors: [
      { lat: -4.037857, lng: 122.486653, label: 'Kantor SAR Kendari' },
      { lat: -4.100000, lng: 122.600000, label: 'LKP' }
    ],
    segments: [{ type: 'land', distance_km: 15.20 }]
  });
  await h.flushMicrotasks();

  assert.equal(h.elements.jarak_angka.value, '77.25', 'manual #jarak_angka entered while fetch is in-flight must NOT be overwritten');
  assert.equal(h.evalInSandbox('tacticalState.jarakManuallyEdited'), true);
});

test('Fix 1A: fast submit during <500ms debounce flushes auto-route immediately and saves NEW LKP polyline (not stale)', async () => {
  const h = createOperasiFormHarness();
  const Geodesy = h.sandbox.QrSarGis.Geodesy;

  const oldPts = [
    { lat: -4.037857, lng: 122.486653 },
    { lat: -4.060000, lng: 122.550000 },
    { lat: -4.100000, lng: 122.600000 }
  ];
  const newPts = [
    { lat: -4.037857, lng: 122.486653 },
    { lat: -4.150000, lng: 122.660000 },
    { lat: -4.250000, lng: 122.700000 }
  ];
  const oldPoly = Geodesy.encodePolyline(oldPts, 5);
  const newPoly = Geodesy.encodePolyline(newPts, 5);

  // Seed existing autoRoute for Old LKP
  h.evalInSandbox(`
    setRoutingMode('auto', false);
    tacticalState.autoRoute = {
      encodedPolyline: ${JSON.stringify(oldPoly)},
      decodedPoints: ${JSON.stringify(oldPts)},
      meta: { mode: 'auto_land', modeLabel: 'Jalur Darat' },
      anchors: [
        { lat: -4.037857, lng: 122.486653, label: 'Kantor SAR Kendari' },
        { lat: -4.100000, lng: 122.600000, label: 'LKP' }
      ],
      segments: [{ type: 'land', distance_km: 15.0 }],
      mode: 'auto_land',
      modeLabel: 'Jalur Darat'
    };
    recalculateTacticalMetrics(false);
  `);
  assert.equal(h.elements.route_geometry.value, oldPoly);

  // User edits DMS to New LKP (-4.25, 122.70) -> arms 500ms debounce
  h.elements.dms_lat_deg.value = '4';
  h.elements.dms_lat_min.value = '15';
  h.elements.dms_lat_sec.value = '0';
  h.elements.dms_lng_deg.value = '122';
  h.elements.dms_lng_min.value = '42';
  h.elements.dms_lng_sec.value = '0';
  h.evalInSandbox('updateDmsCoordinate();');
  assert.equal(h.fetchCalls.length, 0, 'debounce should not have fired yet at t=0');

  // Operator clicks Submit only 50ms later!
  await h.advanceTime(50);
  const firstEvt = h.elements['form-inisiasi-ops'].requestSubmit();
  assert.equal(firstEvt.defaultPrevented, true, 'fast submit during debounce must pause to flush fresh auto-route');
  assert.equal(h.fetchCalls.length, 1, 'fast submit must flush pending debounce into immediate fetch');
  assert.equal(h.getSubmitCounts().actualSubmits, 0, 'form must not submit stale oldPoly before fetch resolves');

  // Backend returns fresh route for New LKP within 200ms
  h.fetchCalls[0].resolveJson({
    success: true,
    mode: 'auto_land',
    mode_label: 'Jalur Darat (OSRM)',
    encoded_polyline: newPoly,
    anchors: [
      { lat: -4.037857, lng: 122.486653, label: 'Kantor SAR Kendari' },
      { lat: -4.250000, lng: 122.700000, label: 'LKP' }
    ],
    segments: [{ type: 'land', distance_km: 35.0 }]
  });
  await h.flushMicrotasks();

  assert.equal(h.getSubmitCounts().actualSubmits, 1, 'form must proceed to submit once fresh route resolves');
  assert.equal(h.elements.route_geometry.value, newPoly, 'submitted route_geometry must be NEW LKP polyline, never stale oldPoly');
  const submittedAnchors = JSON.parse(h.elements.manual_route_json.value);
  assert.ok(Math.abs(submittedAnchors[submittedAnchors.length - 1].lat - (-4.25)) < 0.001, 'submitted LKP anchor must match new LKP');
});

test('Fix 1B: slow upstream (>3s) times out cleanly, submits ONCE without retry loop, and clears stale polyline', async () => {
  const h = createOperasiFormHarness();
  const Geodesy = h.sandbox.QrSarGis.Geodesy;

  const oldPts = [
    { lat: -4.037857, lng: 122.486653 },
    { lat: -4.100000, lng: 122.600000 }
  ];
  const oldPoly = Geodesy.encodePolyline(oldPts, 5);

  h.evalInSandbox(`
    setRoutingMode('auto', false);
    tacticalState.autoRoute = {
      encodedPolyline: ${JSON.stringify(oldPoly)},
      decodedPoints: ${JSON.stringify(oldPts)},
      meta: { mode: 'auto_land', modeLabel: 'Jalur Darat' },
      anchors: [
        { lat: -4.037857, lng: 122.486653, label: 'Kantor SAR Kendari' },
        { lat: -4.100000, lng: 122.600000, label: 'LKP' }
      ],
      segments: [{ type: 'land', distance_km: 15.0 }],
      mode: 'auto_land',
      modeLabel: 'Jalur Darat'
    };
    recalculateTacticalMetrics(false);
  `);

  // Move LKP to -4.30, 122.75 and start in-flight fetch that hangs > 3s
  h.elements.dms_lat_deg.value = '4';
  h.elements.dms_lat_min.value = '18';
  h.elements.dms_lat_sec.value = '0';
  h.elements.dms_lng_deg.value = '122';
  h.elements.dms_lng_min.value = '45';
  h.elements.dms_lng_sec.value = '0';
  h.evalInSandbox('updateDmsCoordinate();');
  await h.advanceTime(500);
  assert.equal(h.fetchCalls.length, 1);

  // User clicks Submit while fetch #1 hangs
  const evt1 = h.elements['form-inisiasi-ops'].requestSubmit();
  assert.equal(evt1.defaultPrevented, true, 'first submit waits up to 3s');
  assert.equal(h.getSubmitCounts().actualSubmits, 0);

  // Advance 3000ms -> timeout fires; must NOT re-enter another 3s loop!
  await h.advanceTime(3000);
  assert.equal(h.getSubmitCounts().actualSubmits, 1, 'after 3s timeout, form must actually submit without looping');
  assert.equal(h.fetchCalls[0].aborted, true, 'hanging fetch should be aborted on submit timeout');
  assert.equal(h.elements.route_geometry.value, '', 'stale oldPoly for Old LKP must be cleared on timeout rather than submitted with New LKP');
  const submittedAnchors = JSON.parse(h.elements.manual_route_json.value);
  assert.ok(Math.abs(submittedAnchors[submittedAnchors.length - 1].lat - (-4.30)) < 0.001, 'fallback anchor must point to current New LKP');

  // Ensure no extra debounce timer was re-armed during final submit sync
  await h.advanceTime(1000);
  assert.equal(h.fetchCalls.length, 1, 'final submit sync must not schedule a new background auto-route fetch');
});

test('Master Bases & Dermaga SAR auto-render on Laporan Awal tactical map and support quick Hybrid selection', async () => {
  const elements = {};
  const ids = [
    'dms_lat_deg', 'dms_lat_min', 'dms_lat_sec', 'dms_lat_dir',
    'dms_lng_deg', 'dms_lng_min', 'dms_lng_sec', 'dms_lng_dir',
    'koordinat', 'dms_preview_text', 'strip-summary-lkp',
    'lkp_lat', 'lkp_lng', 'origin_lat', 'origin_lng', 'origin_name', 'origin_icon', 'origin_point_type',
    'origin_base_select', 'jarak_angka', 'jarak_unit', 'radial_angka', 'eta_lokasi',
    'manual_route_json', 'route_geometry', 'route_meta_json', 'vessel_speed_knots',
    'auto-route-controls', 'auto-route-profile', 'auto-route-transition-wrap', 'auto-route-transition',
    'auto-route-loading-pill', 'btn-recalc-auto-route', 'auto-route-status-line', 'auto-route-warning-banner',
    'hybrid-land-speed-wrap', 'btn-mode-direct', 'btn-mode-auto', 'btn-mode-manual',
    'lkp_inline_map', 'form-inisiasi-ops'
  ];
  ids.forEach((id) => { elements[id] = makeElement(id); });
  elements.dms_lat_deg.value = '5';
  elements.dms_lat_min.value = '19';
  elements.dms_lat_sec.value = '12';
  elements.dms_lat_dir.value = 'S';
  elements.dms_lng_deg.value = '123';
  elements.dms_lng_min.value = '25';
  elements.dms_lng_sec.value = '12';
  elements.dms_lng_dir.value = 'E';
  elements.jarak_unit.value = 'NM';

  const sarUnits = [
    { id: 'pt-kansar', label: 'Kantor SAR Kendari', nama_unit: 'Kantor SAR Kendari', category: 'Kantor SAR', lat: -4.037857, lng: 122.486653, latitude: -4.037857, longitude: 122.486653, koordinat_dms: "04° 02' 16.3\" S - 122° 29' 11.9\" E", customIconUrl: '' },
    { id: 'pt-pos-wakatobi', label: 'POS SAR WAKATOBI', nama_unit: 'POS SAR WAKATOBI', category: 'POS SAR', lat: -5.353917, lng: 123.551500, latitude: -5.353917, longitude: 123.551500, koordinat_dms: "05° 21' 14.1\" S - 123° 33' 05.4\" E", customIconUrl: '' },
    { id: 'pt-dermaga-waka', label: 'Dermaga RIB Wakatobi', nama_unit: 'Dermaga RIB Wakatobi', category: 'Dermaga SAR', lat: -5.323791, lng: 123.532385, latitude: -5.323791, longitude: 123.532385, koordinat_dms: "05° 19' 25.6\" S - 123° 31' 56.6\" E", customIconUrl: '' }
  ];

  elements.origin_base_select.options = sarUnits.map((u) => {
    const opt = makeElement('opt-' + u.id, u.id);
    opt.textContent = `[${u.category}] ${u.label} · ${u.koordinat_dms}`;
    opt.setAttribute('data-lat', String(u.lat));
    opt.setAttribute('data-lng', String(u.lng));
    opt.setAttribute('data-category', u.category);
    opt.setAttribute('data-icon', '');
    opt.setAttribute('data-point-type', 'custom_upload');
    return opt;
  });
  elements.origin_base_select.selectedIndex = 1; // POS SAR WAKATOBI active

  const layerGroups = [];
  const controlOverlays = [];
  const fetchBodies = [];
  const fakeL = {
    map: () => ({
      on() {},
      fitBounds() {},
      invalidateSize() {},
      flyTo() {},
      hasLayer() { return true; }
    }),
    tileLayer: () => ({ addTo() { return this; } }),
    control: {
      layers: (_base, overlays) => {
        controlOverlays.push(overlays);
        return { addTo() { return this; } };
      }
    },
    layerGroup: () => {
      const grp = {
        layers: [],
        addTo() { return this; },
        clearLayers() { this.layers = []; return this; },
        addLayer(l) { this.layers.push(l); return this; },
        getLayers() { return this.layers; }
      };
      layerGroups.push(grp);
      return grp;
    },
    divIcon: (opts) => opts,
    marker: (latlng, opts = {}) => ({
      latlng,
      opts,
      popupHtml: '',
      tooltipText: '',
      addTo(target) {
        if (target && typeof target.addLayer === 'function') target.addLayer(this);
        return this;
      },
      bindTooltip(txt) { this.tooltipText = txt; return this; },
      bindPopup(html) { this.popupHtml = html; return this; },
      on() { return this; },
      setLatLng(ll) { this.latlng = ll; },
      setIcon(ic) { this.opts.icon = ic; },
      remove() {}
    }),
    polyline: () => ({ addTo() { return this; }, setLatLngs() {}, setStyle() {}, remove() {} }),
    latLngBounds: () => ({ isValid: () => true }),
    DomEvent: { stopPropagation() {} }
  };

  const docListeners = {};
  const sandbox = {
    window: null,
    globalThis: null,
    document: {
      getElementById: (id) => elements[id] || null,
      querySelector: () => null,
      querySelectorAll: () => [],
      createElement: (tag) => makeElement(tag),
      addEventListener(type, fn) {
        if (!docListeners[type]) docListeners[type] = [];
        docListeners[type].push(fn);
      }
    },
    localStorage: { getItem: () => null, setItem: () => {}, removeItem: () => {} },
    console: { log: () => {}, warn: () => {}, error: () => {} },
    setTimeout: (fn) => { fn(); return 1; },
    clearTimeout: () => {},
    setInterval: () => 0,
    clearInterval: () => {},
    fetch: (url, opts) => {
      if (opts && opts.body) fetchBodies.push(JSON.parse(opts.body));
      return Promise.resolve({ ok: true, status: 200, json: async () => ({ success: true, mode: 'auto_hybrid', encoded_polyline: '', anchors: [], segments: [] }) });
    },
    AbortController: class { constructor() { this.signal = {}; } abort() {} },
    L: fakeL,
    URL,
    AlutKategoriUI: { bindInput: () => {} },
    escapeHtml: (s) => String(s || ''),
    __OPS_FORM_CONFIG__: { isEditMode: false, sarUnits, satkerKode: 'KDI' }
  };
  sandbox.window = sandbox;
  sandbox.globalThis = sandbox;

  vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../assets/js/gis/geodesy.js'), 'utf8'), sandbox);
  vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../assets/js/pages/operasi_form.js'), 'utf8'), sandbox);
  (docListeners.DOMContentLoaded || []).forEach((fn) => fn());

  const inlineMasterLayer = vm.runInContext('tacticalState.inlineLayers.masterBasesLayer', sandbox);
  assert.ok(inlineMasterLayer, 'inlineMap must create masterBasesLayer for all Kantor/Pos/Dermaga SAR');
  const markers = inlineMasterLayer.getLayers();
  // Active Origin is POS SAR WAKATOBI -> masterBasesLayer must show Kantor SAR Kendari + Dermaga RIB Wakatobi (2 passive markers, zero duplicate of Origin)
  assert.equal(markers.length, 2, 'masterBasesLayer must render all non-active master bases & piers without duplicating active Origin');
  const dermagaMarker = markers.find((m) => String(m.tooltipText || m.opts?.icon?.html || '').includes('Dermaga RIB Wakatobi'));
  assert.ok(dermagaMarker, 'Dermaga RIB Wakatobi must be visibly rendered on Laporan Awal tactical map');
  assert.ok(controlOverlays[0] && Object.keys(controlOverlays[0]).some((k) => k.includes('Dermaga')), 'Leaflet layer switcher must include Pangkalan & Dermaga SAR overlay toggle');

  // When transitionPoint activates on Dermaga RIB Wakatobi, passive marker is suppressed to avoid duplicate overlap
  vm.runInContext(`
    tacticalState.routingMode = 'auto';
    tacticalState.autoRoute = {
      mode: 'auto_hybrid',
      decodedPoints: [{ lat: -5.353917, lng: 123.5515 }, { lat: -5.323791, lng: 123.532385 }, { lat: -5.32, lng: 123.42 }],
      segments: [{ type: 'land', start_index: 0, end_index: 1 }, { type: 'sea', start_index: 1, end_index: 2 }],
      transitionPoint: { id: 'pt-dermaga-waka', lat: -5.323791, lng: 123.532385, label: 'Dermaga RIB Wakatobi' }
    };
    redrawTacticalRoute();
  `, sandbox);
  assert.equal(inlineMasterLayer.getLayers().length, 1, 'passive marker for active Hybrid transitionPoint must be hidden to avoid duplicate pin');

  // Quick action: selectHybridTransitionById triggers auto-route with chosen pier ID
  assert.equal(typeof sandbox.selectHybridTransitionById, 'function', 'selectHybridTransitionById helper must be exposed');
  sandbox.selectHybridTransitionById('pt-dermaga-waka');
  assert.ok(fetchBodies.some((b) => b.preference === 'hybrid' && b.transition_point_id === 'pt-dermaga-waka'), 'selectHybridTransitionById must request hybrid auto-route via chosen Dermaga SAR');
});

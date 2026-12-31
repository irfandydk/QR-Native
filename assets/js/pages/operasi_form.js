// Page Configuration from window.__OPS_FORM_CONFIG__
const opsFormCfg = window.__OPS_FORM_CONFIG__ || {};
const isOpsEditMode = !!opsFormCfg.isEditMode;
window.sarUnits = opsFormCfg.sarUnits || [];
window.satkerKode = opsFormCfg.satkerKode || '';

// Helper Presets
function setPresetOps(prefix, jenisKejadian = '') {
  const el = document.getElementById('nama_operasi');
  if (el) {
    el.value = prefix;
    el.focus();
  }
  if (jenisKejadian && typeof setJenisKejadian === 'function') {
    setJenisKejadian(jenisKejadian);
  }
}

// ── Interactive Unsur SAR Terlibat Editor (Reorderable + Master Data Reference) ──
let currentUnsurList = opsFormCfg.initialUnsurData || [];
let unsurSortable = null;

// Drag-reorder (SortableJS, mouse & sentuh): urutan baru dibaca dari atribut indeks di DOM.
function reorderFromDom(container, attr, list) {
  return Array.from(container.querySelectorAll(`[${attr}]`)).map((el) => list[parseInt(el.getAttribute(attr), 10)]).filter(Boolean);
}

function renderUnsurList() {
  const container = document.getElementById('unsur-items-container');
  if (!container) return;
  if (unsurSortable) { unsurSortable.destroy(); unsurSortable = null; }
  container.innerHTML = '';

  let totalPersonil = 0;

  if (currentUnsurList.length === 0) {
    container.innerHTML = `
      <div class="p-4 text-center rounded-xl border border-dashed border-slate-300 dark:border-slate-800 text-xs text-slate-400">
        Belum ada unsur SAR.
      </div>
    `;
  } else {
    currentUnsurList.forEach((item, idx) => {
      const jml = parseInt(item.jumlah_personil, 10) || 1;
      totalPersonil += jml;
      const row = document.createElement('div');
      row.className = 'p-2.5 rounded-xl border flex items-center justify-between gap-2.5 bg-white dark:bg-slate-900/80 border-slate-200/80 dark:border-slate-800 hover:border-orange-500/40 transition-colors';
      row.setAttribute('data-unsur-idx', String(idx));
      row.innerHTML = `
        <div class="flex items-center gap-2 flex-1 min-w-0">
          <span class="drag-handle text-slate-400 hover:text-slate-700 dark:hover:text-white px-0.5 select-none" style="cursor:grab;touch-action:none" title="Geser untuk mengubah urutan">⋮⋮</span>
          <span class="w-5 h-5 rounded-md bg-orange-500/10 text-orange-600 dark:text-orange-400 font-mono font-bold tabular-nums text-[11px] flex items-center justify-center shrink-0">
            ${idx + 1}
          </span>
          <input type="text" value="${escapeHtml(item.nama_unsur || '')}" onchange="updateUnsurItem(${idx}, 'nama_unsur', this.value)" class="flex-1 text-xs font-semibold px-2 py-1 rounded bg-transparent border border-transparent hover:border-slate-300 dark:hover:border-slate-700 focus:border-orange-500 focus:outline-none text-slate-900 dark:text-white" />
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <input type="number" min="1" max="999" value="${jml}" onchange="updateUnsurItem(${idx}, 'jumlah_personil', parseInt(this.value, 10) || 1)" class="control control-sm w-12 font-bold font-mono tabular-nums text-center text-orange-600 dark:text-orange-400" />
          <span class="text-xs font-medium text-slate-500 dark:text-slate-400">Org</span>
          <div class="flex items-center gap-0.5 border-l border-slate-200 dark:border-slate-800 pl-2">
            <button type="button" onclick="removeUnsurRow(${idx})" class="p-1 rounded text-slate-400 hover:text-red-500 cursor-pointer" title="Hapus Unsur">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
          </div>
        </div>
      `;
      container.appendChild(row);
    });
    if (typeof Sortable !== 'undefined') {
      unsurSortable = new Sortable(container, {
        handle: '.drag-handle',
        animation: 150,
        onEnd: () => {
          currentUnsurList = reorderFromDom(container, 'data-unsur-idx', currentUnsurList);
          renderUnsurList();
        },
      });
    }
  }

  const badgeEl = document.getElementById('ops-total-personil');
  if (badgeEl) badgeEl.textContent = `Total: ${totalPersonil} Org`;

  syncUnsurFields();
}

function handleSelectTimBerangkat(sel) {
  const customWrapper = document.getElementById('wrapper_custom_tim');
  const customInput = document.getElementById('tim_berangkat');
  const idInput = document.getElementById('id_tim_berangkat');
  if (!sel || !customInput) return;
  const opt = sel.options[sel.selectedIndex];

  if (sel.value === '__CUSTOM__') {
    if (customWrapper) customWrapper.classList.remove('hidden');
    customInput.focus();
    if (idInput) idInput.value = '0';
  } else if (sel.value !== '') {
    if (customWrapper) customWrapper.classList.add('hidden');
    customInput.value = sel.value;
    if (idInput) idInput.value = opt ? (opt.getAttribute('data-id') || '0') : '0';
    matchTeamToOriginBase(sel.value);
  } else {
    if (customWrapper) customWrapper.classList.add('hidden');
    customInput.value = '';
    if (idInput) idInput.value = '0';
  }
  if (typeof updateWaPreview === 'function') {
    updateWaPreview();
  }
}

function pickMasterTim(jsonStr) {
  if (!jsonStr) return;
  try {
    const item = JSON.parse(jsonStr);
    if (item && item.nama_tim) {
      document.getElementById('unsur-input-nama').value = item.nama_tim;
      document.getElementById('unsur-input-jml').value = '1';
      const idEl = document.getElementById('unsur-input-id');
      if (idEl) idEl.value = item.id_tim || '';
      document.getElementById('unsur-input-nama').focus();
    }
  } catch (e) {}
}

function handleAddUnsurClick() {
  const namaInput = document.getElementById('unsur-input-nama');
  const jmlInput = document.getElementById('unsur-input-jml');
  const idInput = document.getElementById('unsur-input-id');

  const nama = namaInput.value.trim();
  const jml = parseInt(jmlInput.value, 10) || 1;
  const idTim = idInput ? (parseInt(idInput.value, 10) || null) : null;

  if (!nama) {
    namaInput.focus();
    return;
  }

  currentUnsurList.push({
    id_tim: idTim,
    nama_unsur: nama,
    jumlah_personil: jml
  });

  namaInput.value = '';
  jmlInput.value = '1';
  if (idInput) idInput.value = '';
  const sel = document.getElementById('select-master-tim');
  if (sel) sel.value = '';

  renderUnsurList();
}

function removeUnsurRow(idx) {
  currentUnsurList.splice(idx, 1);
  renderUnsurList();
}

function updateUnsurItem(idx, key, val) {
  if (currentUnsurList[idx]) {
    currentUnsurList[idx][key] = val;
    syncUnsurFields();
  }
}

function syncUnsurFields() {
  const jsonEl = document.getElementById('detail_unsur_json');
  const textEl = document.getElementById('unsur_terlibat');
  if (jsonEl) jsonEl.value = JSON.stringify(currentUnsurList);

  if (textEl) {
    if (currentUnsurList.length === 0) {
      textEl.value = '';
    } else {
      textEl.value = currentUnsurList.map(u => `• ${u.nama_unsur} : ${u.jumlah_personil || 1} Org`).join('\n');
    }
  }

  if (typeof updateLiveWa === 'function') {
    updateLiveWa();
  }
}

// ── DMS Coordinates Auto-Formatter (No special symbol input required) ──
function padZero(num, size = 2) {
  let s = String(num === null || num === undefined ? 0 : num);
  while (s.length < size) s = "0" + s;
  return s;
}

function updateDmsCoordinate() {
  const latDeg = parseInt(document.getElementById('dms_lat_deg')?.value || '0', 10);
  const latMin = parseInt(document.getElementById('dms_lat_min')?.value || '0', 10);
  const latSecVal = parseFloat(document.getElementById('dms_lat_sec')?.value || '0');
  const latDir = document.getElementById('dms_lat_dir')?.value || 'S';

  const lngDeg = parseInt(document.getElementById('dms_lng_deg')?.value || '0', 10);
  const lngMin = parseInt(document.getElementById('dms_lng_min')?.value || '0', 10);
  const lngSecVal = parseFloat(document.getElementById('dms_lng_sec')?.value || '0');
  const lngDir = document.getElementById('dms_lng_dir')?.value || 'E';

  const latSecStr = isNaN(latSecVal) ? '00' : (latSecVal % 1 === 0 ? padZero(Math.floor(latSecVal), 2) : latSecVal.toFixed(1));
  const lngSecStr = isNaN(lngSecVal) ? '00' : (lngSecVal % 1 === 0 ? padZero(Math.floor(lngSecVal), 2) : lngSecVal.toFixed(1));

  const latStr = `${padZero(latDeg, 2)}° ${padZero(latMin, 2)}' ${latSecStr}" ${latDir}`;
  const lngStr = `${padZero(lngDeg, 3)}° ${padZero(lngMin, 2)}' ${lngSecStr}" ${lngDir}`;
  const formatted = `${latStr} - ${lngStr}`;

  const coordInput = document.getElementById('koordinat');
  if (coordInput) coordInput.value = formatted;

  const previewEl = document.getElementById('dms_preview_text');
  if (previewEl) previewEl.textContent = formatted;

  const stripLkpEl = document.getElementById('strip-summary-lkp');
  if (stripLkpEl) stripLkpEl.textContent = formatted;

  if (typeof syncDmsToTacticalMap === 'function') {
    syncDmsToTacticalMap();
  } else if (typeof calculateDistanceAndRadial === 'function') {
    calculateDistanceAndRadial(false);
  }

  if (typeof updateLiveWa === 'function') {
    updateLiveWa();
  }
}

function bindDmsInputEvents() {
  ['dms_lat_deg', 'dms_lat_min', 'dms_lat_sec', 'dms_lat_dir', 'dms_lng_deg', 'dms_lng_min', 'dms_lng_sec', 'dms_lng_dir'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', updateDmsCoordinate);
      el.addEventListener('change', updateDmsCoordinate);
    }
  });
}

// ── Interactive Alut & Palsar Editor (Reorderable + Master Data Reference) ──
let currentAlutList = opsFormCfg.initialAlutData || [];
let alutSortables = [];

function renderAlutList() {
  const container = document.getElementById('alut-items-container');
  if (!container) return;
  alutSortables.forEach((sb) => sb.destroy());
  alutSortables = [];
  container.innerHTML = '';

  let totalAlut = 0;

  if (currentAlutList.length === 0) {
    container.innerHTML = `
      <div class="p-4 text-center rounded-xl border border-dashed border-slate-300 dark:border-slate-800 text-xs text-slate-400">
        Belum ada alut atau palsar.
      </div>
    `;
  } else {
    // Urutan simpan = urutan tampil: per kategori (Darat -> Laut -> Udara -> PALSAR), sama dengan naskah WA.
    currentAlutList.forEach((item) => {
      if (!AlutKategoriUI.normalize(item.kategori)) item.kategori = AlutKategoriUI.kategoriOf(item);
      totalAlut += (parseInt(item.jumlah_alut, 10) || 1);
    });
    currentAlutList = AlutKategoriUI.sort(currentAlutList);
    AlutKategoriUI.groups(currentAlutList).forEach((grp) => {
      const head = document.createElement('div');
      head.className = 'text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400 pt-1';
      head.textContent = grp.label;
      container.appendChild(head);
      const box = document.createElement('div');
      box.className = 'space-y-2';
      box.setAttribute('data-alut-group', grp.kode);
      grp.items.forEach(({ item, idx }) => {
        const jml = parseInt(item.jumlah_alut, 10) || 1;
        const row = document.createElement('div');
        row.className = 'p-2.5 rounded-xl border flex items-center justify-between gap-2.5 bg-white dark:bg-slate-900/80 border-slate-200/80 dark:border-slate-800 hover:border-orange-500/40 transition-colors';
        row.setAttribute('data-alut-idx', String(idx));
        row.innerHTML = `
        <div class="flex items-center gap-2 flex-1 min-w-0">
          <span class="drag-handle text-slate-400 hover:text-slate-700 dark:hover:text-white px-0.5 select-none" style="cursor:grab;touch-action:none" title="Geser untuk mengubah urutan">⋮⋮</span>
          <span class="w-5 h-5 rounded-md bg-orange-500/10 text-orange-600 dark:text-orange-400 font-mono font-bold tabular-nums text-[11px] flex items-center justify-center shrink-0">
            ${idx + 1}
          </span>
          <input type="text" value="${escapeHtml(item.nama_alut || '')}" onchange="updateAlutItem(${idx}, 'nama_alut', this.value)" class="flex-1 text-xs font-semibold px-2 py-1 rounded bg-transparent border border-transparent hover:border-slate-300 dark:hover:border-slate-700 focus:border-orange-500 focus:outline-none text-slate-900 dark:text-white" />
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <input type="number" min="1" max="999" value="${jml}" onchange="updateAlutItem(${idx}, 'jumlah_alut', parseInt(this.value, 10) || 1)" class="control control-sm w-12 font-bold font-mono tabular-nums text-center text-orange-600 dark:text-orange-400" />
          <select onchange="updateAlutItem(${idx}, 'satuan', this.value)" class="control control-sm">
            <option value="Unit" ${item.satuan === 'Unit' ? 'selected' : ''}>Unit</option>
            <option value="Set" ${item.satuan === 'Set' ? 'selected' : ''}>Set</option>
            <option value="Buah" ${item.satuan === 'Buah' ? 'selected' : ''}>Buah</option>
            <option value="Paket" ${item.satuan === 'Paket' ? 'selected' : ''}>Paket</option>
            <option value="Batang" ${item.satuan === 'Batang' ? 'selected' : ''}>Batang</option>
            <option value="Orang" ${item.satuan === 'Orang' ? 'selected' : ''}>Orang</option>
          </select>
          <select onchange="updateAlutItem(${idx}, 'kategori', this.value)" class="control control-sm" title="Kategori">${AlutKategoriUI.options(AlutKategoriUI.kategoriOf(item))}</select>
          <div class="flex items-center gap-0.5 border-l border-slate-200 dark:border-slate-800 pl-2">
            <button type="button" onclick="removeAlutRow(${idx})" class="p-1 rounded text-slate-400 hover:text-red-500 cursor-pointer" title="Hapus Alut">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
          </div>
        </div>
      `;
        box.appendChild(row);
      });
      container.appendChild(box);
      if (typeof Sortable !== 'undefined') {
        // Satu instance per kelompok tanpa opsi group: drag hanya di dalam kategorinya.
        alutSortables.push(new Sortable(box, {
          handle: '.drag-handle',
          animation: 150,
          onEnd: () => {
            currentAlutList = reorderFromDom(container, 'data-alut-idx', currentAlutList);
            renderAlutList();
          },
        }));
      }
    });
  }

  const badgeEl = document.getElementById('ops-total-alut');
  if (badgeEl) badgeEl.textContent = `Total: ${totalAlut} Alut`;

  syncAlutFields();
}

function pickMasterAlut(jsonStr) {
  if (!jsonStr) return;
  try {
    const item = JSON.parse(jsonStr);
    if (item && item.nama_alut) {
      document.getElementById('alut-input-nama').value = item.nama_alut;
      document.getElementById('alut-input-jml').value = '1';
      if (item.satuan) {
        document.getElementById('alut-input-satuan').value = item.satuan;
      }
      document.getElementById('alut-input-kategori').value = AlutKategoriUI.normalize(item.kategori) || AlutKategoriUI.tebak(item.nama_alut);
      document.getElementById('alut-input-kategori').dataset.manual = '1';
      const idEl = document.getElementById('alut-input-id');
      if (idEl) idEl.value = item.id_alut || '';
      document.getElementById('alut-input-nama').focus();
    }
  } catch (e) {}
}

function handleAddAlutClick() {
  const namaInput = document.getElementById('alut-input-nama');
  const jmlInput = document.getElementById('alut-input-jml');
  const satInput = document.getElementById('alut-input-satuan');
  const idInput = document.getElementById('alut-input-id');

  const nama = namaInput.value.trim();
  const jml = parseInt(jmlInput.value, 10) || 1;
  const sat = satInput.value.trim() || 'Unit';
  const idAlut = idInput ? (parseInt(idInput.value, 10) || null) : null;

  if (!nama) {
    namaInput.focus();
    return;
  }

  currentAlutList.push({
    id_alut: idAlut,
    nama_alut: nama,
    jumlah_alut: jml,
    satuan: sat,
    kategori: AlutKategoriUI.normalize(document.getElementById('alut-input-kategori').value) || AlutKategoriUI.tebak(nama)
  });

  namaInput.value = '';
  jmlInput.value = '1';
  if (idInput) idInput.value = '';
  document.getElementById('select-master-alut').value = '';
  AlutKategoriUI.resetInput('alut-input-kategori');

  renderAlutList();
}

function removeAlutRow(idx) {
  currentAlutList.splice(idx, 1);
  renderAlutList();
}

function updateAlutItem(idx, key, val) {
  if (currentAlutList[idx]) {
    currentAlutList[idx][key] = val;
    if (key === 'kategori') {
      // Pindah ke akhir kelompok kategori barunya (sort stabil), lalu render ulang.
      renderAlutList();
      return;
    }
    syncAlutFields();
  }
}

function syncAlutFields() {
  const jsonEl = document.getElementById('detail_alut_json');
  const textEl = document.getElementById('alut_palsar');
  if (jsonEl) jsonEl.value = JSON.stringify(currentAlutList);

  if (textEl) {
    if (currentAlutList.length === 0) {
      textEl.value = '';
    } else {
      textEl.value = AlutKategoriUI.sort(currentAlutList).map(a => `• ${a.jumlah_alut} ${a.satuan || 'Unit'} ${a.nama_alut}`).join('\n');
    }
  }

  if (typeof updateLiveWa === 'function') {
    updateLiveWa();
  }
}

// Data Injections from Backend
// sarUnits and satkerKode initialized above from opsFormCfg

// Helper escapeHtml (Unified with QrSarUtils)
const escapeHtml = (window.QrSarUtils && window.QrSarUtils.escapeHtml) || function(str) {
  if (!str) return '';
  return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
};

// ── Tactical LKP & Nautical Route Planner Engine ──
const tacticalState = {
  inlineMap: null,
  modalMap: null,
  routingMode: 'direct', // 'direct' | 'auto' | 'manual'
  originLat: -4.037857,
  originLng: 122.486653,
  originName: 'Kantor SAR Kendari',
  originIconUrl: '',
  originPointType: 'custom_upload',
  originCategory: 'Kantor SAR',
  lkpLat: -3.976387,
  lkpLng: 122.588475,
  manualWaypoints: [], // Array of { lat, lng, label }
  vesselSpeedKnots: 20.0,
  landSpeedKmh: 50.0,
  speedUnit: 'knots', // 'knots' | 'kmh'
  lastAutoUiMode: null,
  autoProfile: 'auto', // 'auto' | 'land' | 'sea' | 'hybrid'
  autoTransitionId: '',
  autoRoute: null, // { encodedPolyline, decodedPoints, meta, anchors, segments, splitIndex, transitionPoint, availableTransitions, mode, modeLabel, warning, degraded }
  jarakManuallyEdited: false,
  tacticalDistanceNm: 0.0,
  tacticalDistanceKm: 0.0,
  tacticalRadial: 0,
  tacticalEtaMinutes: 0,
  etaStr: '',
  isUpdatingFromMap: false,
  isUpdatingFromInput: false,
  inlineLayers: {
    originMarker: null,
    lkpMarker: null,
    routeLine: null,
    routeSeaLine: null,
    transitionMarker: null,
    masterBasesLayer: null,
    waypointMarkers: []
  },
  modalLayers: {
    originMarker: null,
    lkpMarker: null,
    routeLine: null,
    routeSeaLine: null,
    transitionMarker: null,
    masterBasesLayer: null,
    waypointMarkers: []
  }
};

let autoRouteAbortController = null;
let autoRouteRequestSeq = 0;
let autoRouteDebounceTimer = null;
let autoRouteInFlightPromise = null;
let isAwaitingAutoRouteBeforeSubmit = false;
let bypassAutoRouteSubmitWait = false;
let isFinalizingFormSubmit = false;

function isAutoRouteStaleForCurrentEndpoints() {
  const ar = tacticalState.autoRoute;
  if (!ar) return false;
  const eps = 0.00015;
  if (ar.requestedEndpoints) {
    const req = ar.requestedEndpoints;
    if (
      Math.abs(Number(req.originLat) - Number(tacticalState.originLat)) > eps ||
      Math.abs(Number(req.originLng) - Number(tacticalState.originLng)) > eps ||
      Math.abs(Number(req.lkpLat) - Number(tacticalState.lkpLat)) > eps ||
      Math.abs(Number(req.lkpLng) - Number(tacticalState.lkpLng)) > eps
    ) {
      return true;
    }
    return false;
  }
  if (Array.isArray(ar.anchors) && ar.anchors.length >= 2) {
    const first = ar.anchors[0];
    const last = ar.anchors[ar.anchors.length - 1];
    if (
      Math.abs(Number(first.lat) - Number(tacticalState.originLat)) > eps ||
      Math.abs(Number(first.lng) - Number(tacticalState.originLng)) > eps ||
      Math.abs(Number(last.lat) - Number(tacticalState.lkpLat)) > eps ||
      Math.abs(Number(last.lng) - Number(tacticalState.lkpLng)) > eps
    ) {
      return true;
    }
  }
  return false;
}

function getLkpDecimalCoordinates() {
  const latDeg = parseInt(document.getElementById('dms_lat_deg')?.value || '0', 10);
  const latMin = parseInt(document.getElementById('dms_lat_min')?.value || '0', 10);
  const latSec = parseFloat(document.getElementById('dms_lat_sec')?.value || '0');
  const latDir = document.getElementById('dms_lat_dir')?.value || 'S';

  const lngDeg = parseInt(document.getElementById('dms_lng_deg')?.value || '0', 10);
  const lngMin = parseInt(document.getElementById('dms_lng_min')?.value || '0', 10);
  const lngSec = parseFloat(document.getElementById('dms_lng_sec')?.value || '0');
  const lngDir = document.getElementById('dms_lng_dir')?.value || 'E';

  let lat = latDeg + (latMin / 60) + ((isNaN(latSec) ? 0 : latSec) / 3600);
  if (latDir === 'S') lat = -lat;

  let lng = lngDeg + (lngMin / 60) + ((isNaN(lngSec) ? 0 : lngSec) / 3600);
  if (lngDir === 'W') lng = -lng;

  return { lat, lng };
}

function decimalToDmsParts(lat, lng) {
  const isLatS = lat < 0;
  const absLat = Math.abs(lat);
  let latDeg = Math.floor(absLat);
  let latMinFloat = (absLat - latDeg) * 60;
  let latMin = Math.floor(latMinFloat);
  let latSec = Math.round((latMinFloat - latMin) * 60 * 10) / 10;
  if (latSec >= 60) {
    latSec = 0;
    latMin += 1;
    if (latMin >= 60) {
      latMin = 0;
      latDeg += 1;
    }
  }

  const isLngW = lng < 0;
  const absLng = Math.abs(lng);
  let lngDeg = Math.floor(absLng);
  let lngMinFloat = (absLng - lngDeg) * 60;
  let lngMin = Math.floor(lngMinFloat);
  let lngSec = Math.round((lngMinFloat - lngMin) * 60 * 10) / 10;
  if (lngSec >= 60) {
    lngSec = 0;
    lngMin += 1;
    if (lngMin >= 60) {
      lngMin = 0;
      lngDeg += 1;
    }
  }

  return {
    latDeg,
    latMin,
    latSec,
    latDir: isLatS ? 'S' : 'N',
    lngDeg,
    lngMin,
    lngSec,
    lngDir: isLngW ? 'W' : 'E'
  };
}

function getGeodesySSOT() {
  return (window.QrSarGis && window.QrSarGis.Geodesy) ? window.QrSarGis.Geodesy : null;
}

function calculateDistanceAndBearing(lat1, lon1, lat2, lon2) {
  const geo = getGeodesySSOT();
  if (geo && typeof geo.calculateDistanceHaversine === 'function') {
    const res = geo.calculateDistanceHaversine(lat1, lon1, lat2, lon2);
    return {
      km: res.kmRaw,
      nm: res.nmRaw,
      bearing: res.bearing,
      headingName: res.headingName
    };
  }
  const R = 6371.0088; // WGS84/IUGG mean Earth radius in km
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const aRaw =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
    Math.sin(dLon / 2) * Math.sin(dLon / 2);
  const a = Math.max(0, Math.min(1, aRaw));
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  const km = R * c;
  const nm = km / 1.852;

  const y = Math.sin(dLon) * Math.cos(lat2 * Math.PI / 180);
  const x = Math.cos(lat1 * Math.PI / 180) * Math.sin(lat2 * Math.PI / 180) -
            Math.sin(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.cos(dLon);
  let brng = Math.atan2(y, x) * 180 / Math.PI;
  brng = (brng + 360) % 360;

  return { km, nm, bearing: Math.round(brng) % 360 };
}

// ── SVG Icons for Leaflet ──
function createLkpDivIcon() {
  return L.divIcon({
    className: 'sar-marker-lkp-container',
    html: `
      <div style="position: relative; width: 44px; height: 52px; cursor: grab;">
        <div style="position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); margin-bottom: 3px; background: rgba(220, 38, 38, 0.95); color: #fff; font-size: 10px; font-weight: 800; padding: 1.5px 7px; border-radius: 6px; white-space: nowrap; box-shadow: 0 2px 6px rgba(0,0,0,0.5); border: 1px solid rgba(255,255,255,0.8);">LKP</div>
        <svg width="44" height="52" viewBox="0 0 44 52">
          <circle cx="22" cy="18" r="17" fill="none" stroke="#dc2626" stroke-width="2" opacity="0.8">
            <animate attributeName="r" values="13;22;13" dur="2s" repeatCount="indefinite" />
            <animate attributeName="opacity" values="0.9;0.1;0.9" dur="2s" repeatCount="indefinite" />
          </circle>
          <path d="M22 48 C20 41, 7 27, 7 18 A15 15 0 1 1 37 18 C37 27, 24 41, 22 48 Z" fill="#dc2626" stroke="#ffffff" stroke-width="2.2" />
          <circle cx="22" cy="18" r="10" fill="#ffffff" />
          <circle cx="22" cy="18" r="7.5" fill="#dc2626" />
          <circle cx="22" cy="18" r="3" fill="#ffffff" />
          <line x1="12" y1="18" x2="32" y2="18" stroke="#ffffff" stroke-width="1.8" />
          <line x1="22" y1="8" x2="22" y2="28" stroke="#ffffff" stroke-width="1.8" />
        </svg>
      </div>
    `,
    iconSize: [44, 52],
    iconAnchor: [22, 50]
  });
}

function normalizeOriginIconUrl(url) {
  if (!url) return '';
  const u = String(url).trim();
  if (!u) return '';
  const origin = (window.BASE_URL || window.location.origin || '').replace(/\/+$/, '');
  const idx = u.indexOf('/uploads/icons/');
  if (idx !== -1) {
    return origin + u.substring(idx);
  }
  if (u.startsWith('/uploads/')) {
    return origin + u;
  }
  return u;
}

function createOriginDivIcon(labelName, customUrl, pointType, category) {
  const shortName = labelName ? (labelName.length > 25 ? labelName.substring(0, 23) + '...' : labelName) : 'PANGKALAN';
  const normUrl = normalizeOriginIconUrl(customUrl || tacticalState.originIconUrl);
  
  // Dynamic pin color based on GIS category
  let pinColor = '#ea580c'; // Basarnas Orange default
  let badgeBg = 'rgba(234, 88, 12, 0.95)';
  const cat = (category || tacticalState.originCategory || '').toLowerCase();
  if (cat.includes('kantor')) {
    pinColor = '#c2410c'; // Deep Orange Kansar
    badgeBg = 'rgba(194, 65, 12, 0.95)';
  } else if (cat.includes('dermaga')) {
    pinColor = '#0284c7'; // Marine Blue
    badgeBg = 'rgba(2, 132, 199, 0.95)';
  } else if (cat.includes('siaga')) {
    pinColor = '#059669'; // Emerald
    badgeBg = 'rgba(5, 150, 105, 0.95)';
  }

  let innerSvgContent = '';
  if (normUrl) {
    const safeUrl = escapeHtml(normUrl);
    innerSvgContent = `
      <circle cx="19" cy="16" r="11" fill="#ffffff" />
      <image href="${safeUrl}" xlink:href="${safeUrl}" x="9" y="6" width="20" height="20" preserveAspectRatio="xMidYMid slice" />
    `;
  } else {
    innerSvgContent = `
      <circle cx="19" cy="16" r="10" fill="#ffffff" />
      <text x="19" y="16.5" font-family="'Segoe UI Emoji', Arial" font-size="11" text-anchor="middle" dominant-baseline="central">🏢</text>
    `;
  }

  return L.divIcon({
    className: 'sar-marker-origin-container',
    html: `
      <div style="position: relative; width: 38px; height: 46px; user-select: none;">
        <div style="position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); margin-bottom: 3px; background: ${badgeBg}; color: #fff; font-size: 10px; font-weight: 800; padding: 2px 7px; border-radius: 6px; white-space: nowrap; box-shadow: 0 2px 6px rgba(0,0,0,0.6); border: 1px solid rgba(255,255,255,0.7); pointer-events: none; max-width: 200px; overflow: hidden; text-overflow: ellipsis; z-index: 10;">
          ${escapeHtml(shortName)}
        </div>
        <svg xmlns="http://www.w3.org/2000/svg" width="38" height="46" viewBox="0 0 38 46" style="display:block;">
          <defs>
            <filter id="origin_shadow" x="-20%" y="-20%" width="140%" height="140%">
              <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="#000000" flood-opacity="0.45" />
            </filter>
          </defs>
          <g>
            <path d="M19 42 C17 36, 5 24, 5 16 A14 14 0 1 1 33 16 C33 24, 21 36, 19 42 Z" fill="${pinColor}" stroke="#ffffff" stroke-width="2" />
            ${innerSvgContent}
          </g>
        </svg>
      </div>
    `,
    iconSize: [38, 46],
    iconAnchor: [19, 44]
  });
}

function createWaypointDivIcon(idx) {
  return L.divIcon({
    className: 'sar-marker-wp-container',
    html: `
      <div style="position: relative; width: 32px; height: 38px; cursor: grab;">
        <div style="position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); margin-bottom: 2px; background: rgba(217, 119, 6, 0.95); color: #fff; font-size: 9px; font-weight: 800; padding: 1px 5px; border-radius: 4px; white-space: nowrap; box-shadow: 0 2px 4px rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.8);">WP ${idx}</div>
        <svg width="32" height="38" viewBox="0 0 32 38">
          <path d="M16 35 C14 29, 5 20, 5 13 A11 11 0 1 1 27 13 C27 20, 18 29, 16 35 Z" fill="#d97706" stroke="#ffffff" stroke-width="2" />
          <circle cx="16" cy="13" r="8" fill="#ffffff" />
          <text x="16" y="16.5" font-family="Arial, sans-serif" font-size="10" font-weight="900" fill="#92400e" text-anchor="middle">${idx}</text>
        </svg>
      </div>
    `,
    iconSize: [32, 38],
    iconAnchor: [16, 36]
  });
}

function createMasterBaseDivIcon(unit) {
  const rawName = String(unit.label || unit.nama_unit || 'Pangkalan SAR').trim();
  const shortName = rawName.length > 26 ? rawName.substring(0, 24) + '...' : rawName;
  const cat = String(unit.category || unit.jenis_unit || '').toLowerCase();
  const isPier = cat.includes('dermaga') || cat.includes('pelabuhan');
  const normUrl = normalizeOriginIconUrl(unit.customIconUrl || '');

  let pinColor = '#ea580c';
  let badgeBg = 'rgba(15, 23, 42, 0.88)';
  let borderCol = 'rgba(255, 255, 255, 0.85)';
  if (isPier) {
    pinColor = '#0284c7';
    badgeBg = 'rgba(2, 132, 199, 0.94)';
  } else if (cat.includes('kantor')) {
    pinColor = '#c2410c';
  } else if (cat.includes('siaga')) {
    pinColor = '#059669';
  }

  let innerSvg = '';
  if (normUrl) {
    const safeUrl = escapeHtml(normUrl);
    innerSvg = `
      <circle cx="15" cy="13" r="8.5" fill="#ffffff" />
      <image href="${safeUrl}" xlink:href="${safeUrl}" x="7.5" y="5.5" width="15" height="15" preserveAspectRatio="xMidYMid slice" />
    `;
  } else if (isPier) {
    innerSvg = `
      <circle cx="15" cy="13" r="8" fill="#ffffff" />
      <path d="M15 8.5v7.5M12 11h6M11 14.5c0 2.2 1.8 3.5 4 3.5s4-1.3 4-3.5" fill="none" stroke="${pinColor}" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
    `;
  } else {
    innerSvg = `
      <circle cx="15" cy="13" r="8" fill="#ffffff" />
      <rect x="11.5" y="9.5" width="7" height="7" rx="1.2" fill="none" stroke="${pinColor}" stroke-width="1.6" />
      <circle cx="15" cy="13" r="1.4" fill="${pinColor}" />
    `;
  }

  return L.divIcon({
    className: 'sar-marker-master-base',
    html: `
      <div style="position: relative; width: 30px; height: 36px; user-select: none; opacity: ${isPier ? '0.96' : '0.88'};">
        <div style="position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); margin-bottom: 2px; background: ${badgeBg}; color: #fff; font-size: 9px; font-weight: 700; padding: 1px 6px; border-radius: 5px; white-space: nowrap; box-shadow: 0 2px 5px rgba(0,0,0,0.45); border: 1px solid ${borderCol}; pointer-events: none; max-width: 175px; overflow: hidden; text-overflow: ellipsis;">
          ${escapeHtml(shortName)}
        </div>
        <svg xmlns="http://www.w3.org/2000/svg" width="30" height="36" viewBox="0 0 30 36" style="display:block;">
          <path d="M15 33 C13.4 28.2, 4 19, 4 13 A11 11 0 1 1 26 13 C26 19, 16.6 28.2, 15 33 Z" fill="${pinColor}" stroke="#ffffff" stroke-width="1.8" />
          ${innerSvg}
        </svg>
      </div>
    `,
    iconSize: [30, 36],
    iconAnchor: [15, 34]
  });
}

function selectOriginBaseById(unitId) {
  const sel = document.getElementById('origin_base_select');
  if (!sel || !unitId) return false;
  const target = String(unitId);
  for (let i = 0; i < sel.options.length; i++) {
    if (String(sel.options[i].value) === target) {
      sel.selectedIndex = i;
      if (tacticalState.inlineMap && typeof tacticalState.inlineMap.closePopup === 'function') {
        tacticalState.inlineMap.closePopup();
      }
      if (tacticalState.modalMap && typeof tacticalState.modalMap.closePopup === 'function') {
        tacticalState.modalMap.closePopup();
      }
      handleOriginBaseChange();
      return true;
    }
  }
  return false;
}
window.selectOriginBaseById = selectOriginBaseById;

function selectHybridTransitionById(unitId) {
  if (!unitId) return false;
  const target = String(unitId);
  tacticalState.autoProfile = 'hybrid';
  tacticalState.autoTransitionId = target;
  const profSel = document.getElementById('auto-route-profile');
  if (profSel) profSel.value = 'hybrid';
  if (tacticalState.inlineMap && typeof tacticalState.inlineMap.closePopup === 'function') {
    tacticalState.inlineMap.closePopup();
  }
  if (tacticalState.modalMap && typeof tacticalState.modalMap.closePopup === 'function') {
    tacticalState.modalMap.closePopup();
  }
  if (tacticalState.routingMode !== 'auto') {
    setRoutingMode('auto', false);
  } else {
    updateAutoRouteControlsUi();
  }
  requestAutoRoute({ forceApply: false, immediate: true });
  return true;
}
window.selectHybridTransitionById = selectHybridTransitionById;

function renderMasterBasesOnLayer(layerGroup) {
  if (!layerGroup || typeof L === 'undefined') return;
  if (typeof layerGroup.clearLayers === 'function') {
    layerGroup.clearLayers();
  }
  const units = Array.isArray(window.sarUnits) ? window.sarUnits : [];
  if (units.length === 0) return;

  const activeTrans = (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.transitionPoint)
    ? tacticalState.autoRoute.transitionPoint
    : null;

  units.forEach((u) => {
    const uLat = parseFloat(u.lat !== undefined ? u.lat : u.latitude);
    const uLng = parseFloat(u.lng !== undefined ? u.lng : u.longitude);
    if (isNaN(uLat) || isNaN(uLng) || (uLat === 0 && uLng === 0)) return;

    // Skip duplicating active Origin marker or active Hybrid Transition marker
    if (Math.abs(uLat - tacticalState.originLat) < 0.0002 && Math.abs(uLng - tacticalState.originLng) < 0.0002) {
      return;
    }
    if (activeTrans && Number.isFinite(Number(activeTrans.lat)) && Number.isFinite(Number(activeTrans.lng))) {
      if (Math.abs(uLat - Number(activeTrans.lat)) < 0.0002 && Math.abs(uLng - Number(activeTrans.lng)) < 0.0002) {
        return;
      }
    }

    const label = String(u.label || u.nama_unit || 'Pangkalan SAR');
    const category = String(u.category || u.jenis_unit || 'POS SAR');
    const unitId = String(u.id || u.id_unit || '');
    const catLower = category.toLowerCase();
    const isPier = catLower.includes('dermaga') || catLower.includes('pelabuhan');
    const dms = String(u.koordinat_dms || `${uLat.toFixed(5)}, ${uLng.toFixed(5)}`);

    const marker = L.marker([uLat, uLng], {
      icon: createMasterBaseDivIcon(u),
      zIndexOffset: isPier ? 420 : 380
    });

    if (typeof marker.bindTooltip === 'function') {
      marker.bindTooltip(`${label} (${category})`, { direction: 'top', offset: [0, -32] });
    }

    if (typeof marker.bindPopup === 'function') {
      const hybridBtnHtml = isPier
        ? `<button type="button" data-sar-action="set-hybrid" data-unit-id="${escapeHtml(unitId)}" style="display:block;width:100%;margin-top:6px;padding:5px 8px;border:none;border-radius:6px;background:#0284c7;color:#fff;font-size:11px;font-weight:700;cursor:pointer;">Lewat Dermaga Ini (Hybrid)</button>`
        : '';
      const popupHtml = `
        <div style="min-width:185px;font-family:system-ui,-apple-system,sans-serif;">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:${isPier ? '#0284c7' : '#ea580c'};">${escapeHtml(category)}</div>
          <div style="font-size:12px;font-weight:800;color:#0f172a;margin-top:1px;">${escapeHtml(label)}</div>
          <div style="font-size:10px;font-family:monospace;color:#475569;margin-top:3px;">${escapeHtml(dms)}</div>
          <button type="button" data-sar-action="set-origin" data-unit-id="${escapeHtml(unitId)}" style="display:block;width:100%;margin-top:7px;padding:5px 8px;border:none;border-radius:6px;background:#ea580c;color:#fff;font-size:11px;font-weight:700;cursor:pointer;">Jadikan Pangkalan Asal</button>
          ${hybridBtnHtml}
        </div>
      `;
      marker.bindPopup(popupHtml);
    }

    if (typeof marker.on === 'function') {
      marker.on('click', function(ev) {
        if (L.DomEvent && typeof L.DomEvent.stopPropagation === 'function') {
          L.DomEvent.stopPropagation(ev);
        }
      });
      marker.on('popupopen', function(ev) {
        const el = ev && ev.popup && typeof ev.popup.getElement === 'function' ? ev.popup.getElement() : null;
        if (!el) return;
        const originBtn = el.querySelector('[data-sar-action="set-origin"]');
        if (originBtn) {
          originBtn.addEventListener('click', function(ce) {
            ce.preventDefault();
            ce.stopPropagation();
            selectOriginBaseById(originBtn.getAttribute('data-unit-id'));
          });
        }
        const hybridBtn = el.querySelector('[data-sar-action="set-hybrid"]');
        if (hybridBtn) {
          hybridBtn.addEventListener('click', function(ce) {
            ce.preventDefault();
            ce.stopPropagation();
            selectHybridTransitionById(hybridBtn.getAttribute('data-unit-id'));
          });
        }
      });
    }

    marker.addTo(layerGroup);
  });
}

function refreshMasterBasesLayers() {
  if (tacticalState.inlineLayers.masterBasesLayer) {
    renderMasterBasesOnLayer(tacticalState.inlineLayers.masterBasesLayer);
  }
  if (tacticalState.modalLayers.masterBasesLayer) {
    renderMasterBasesOnLayer(tacticalState.modalLayers.masterBasesLayer);
  }
}

function addStandardTileLayers(map, overlayLayers = null) {
  // 1. Google Maps Hybrid (Satelit Resolusi Tinggi + Label Garis Pantai/Jalan) — 100% Tanpa API Key
  const googleHybrid = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
    maxNativeZoom: 20,
    maxZoom: 22,
    subdomains: ['0', '1', '2', '3'],
    attribution: 'Google Hybrid Satelit'
  });

  // 2. OpenStreetMap Standard (Peta Terbuka / Navigasi Darat & Pesisir) — 100% Tanpa API Key
  const osm = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxNativeZoom: 19,
    maxZoom: 22,
    subdomains: ['a', 'b', 'c'],
    attribution: '© OpenStreetMap contributors'
  });

  // 3. Google Roadmap (Peta Jalan Vektor Bersih) — 100% Tanpa API Key
  const googleRoadmap = L.tileLayer('https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
    maxNativeZoom: 20,
    maxZoom: 22,
    subdomains: ['0', '1', '2', '3'],
    attribution: 'Google Maps Roadmap'
  });

  // 4. ESRI World Imagery (Citra Satelit Global) — 100% Tanpa API Key
  const esriSatellite = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
    maxNativeZoom: 18,
    maxZoom: 22,
    attribution: 'Esri World Imagery'
  });

  // Set Google Hybrid sebagai layer utama aktif (paling jelas untuk operasi laut & darat SAR)
  googleHybrid.addTo(map);

  // Layer Switcher Control
  L.control.layers({
    '🛰️ Google Satelit Hybrid': googleHybrid,
    '🌍 OpenStreetMap': osm,
    '🗺️ Google Roadmap': googleRoadmap,
    '🛰️ Esri Satelit': esriSatellite
  }, overlayLayers, { position: 'topright' }).addTo(map);
}

// ── Tactical Map Minimize / Collapsible Handler ──
function toggleTacticalMapMinimize(forceState) {
  const bodyEl = document.getElementById('tactical-map-body');
  const stripEl = document.getElementById('tactical-map-minimized-strip');
  const btnIcon = document.getElementById('btn-minimize-icon');
  const btnText = document.getElementById('btn-minimize-text');
  const btnToggle = document.getElementById('btn-toggle-map-minimize');

  if (!bodyEl || !stripEl) return;

  const isCurrentlyHidden = bodyEl.classList.contains('hidden');
  const willMinimize = (typeof forceState === 'boolean') ? forceState : !isCurrentlyHidden;

  if (willMinimize) {
    bodyEl.classList.add('hidden');
    stripEl.classList.remove('hidden');
    if (btnIcon) btnIcon.textContent = '';
    if (btnText) btnText.textContent = 'Buka Peta';
    if (btnToggle) btnToggle.title = 'Tampilkan peta taktis LKP';
    try {
      localStorage.setItem('qr_sar_map_minimized', 'true');
    } catch (e) {}
  } else {
    bodyEl.classList.remove('hidden');
    stripEl.classList.add('hidden');
    if (btnIcon) btnIcon.textContent = '';
    if (btnText) btnText.textContent = 'Minimize';
    if (btnToggle) btnToggle.title = 'Sembunyikan peta taktis';
    try {
      localStorage.setItem('qr_sar_map_minimized', 'false');
    } catch (e) {}

    // Invalidate Leaflet canvas dimensions so all tiles & markers display cleanly
    if (tacticalState.inlineMap) {
      setTimeout(function() {
        tacticalState.inlineMap.invalidateSize();
        fitMapToBounds(tacticalState.inlineMap);
      }, 60);
    }
  }
}

// ── Leaflet Tactical Map Initializer ──
function initLkpTacticalMap() {
  const container = document.getElementById('lkp_inline_map');
  if (!container || typeof L === 'undefined') return;

  // Initialize Origin Base coordinates from selector
  readOriginBaseFromSelect();

  // Initialize LKP coordinates from inputs or config
  const initialCoord = getLkpDecimalCoordinates();
  if (initialCoord && !isNaN(initialCoord.lat) && !isNaN(initialCoord.lng) && (initialCoord.lat !== 0 || initialCoord.lng !== 0)) {
    tacticalState.lkpLat = initialCoord.lat;
    tacticalState.lkpLng = initialCoord.lng;
  }

  // Pre-load existing GIS route waypoints if present (e.g. edit mode)
  if (opsFormCfg.existingRoute && Array.isArray(opsFormCfg.existingRoute.points)) {
    const pts = opsFormCfg.existingRoute.points;
    if (pts.length >= 1) {
      const orig = pts[0];
      const sel = document.getElementById('origin_base_select');
      if (sel) {
        for (let i = 0; i < sel.options.length; i++) {
          const opt = sel.options[i];
          const oLat = parseFloat(opt.getAttribute('data-lat'));
          const oLng = parseFloat(opt.getAttribute('data-lng'));
          if (!isNaN(oLat) && !isNaN(oLng) && Math.abs(oLat - Number(orig.lat)) < 0.005 && Math.abs(oLng - Number(orig.lng)) < 0.005) {
            sel.selectedIndex = i;
            readOriginBaseFromSelect();
            break;
          }
        }
      }
    }
    if (opsFormCfg.existingRoute.route_geometry && typeof opsFormCfg.existingRoute.route_geometry === 'string') {
      const geo = getGeodesySSOT();
      const decoded = geo && typeof geo.decodePolyline === 'function'
        ? geo.decodePolyline(opsFormCfg.existingRoute.route_geometry, 5)
        : [];
      if (decoded.length >= 2) {
        const meta = (opsFormCfg.existingRoute.route_meta && typeof opsFormCfg.existingRoute.route_meta === 'object')
          ? opsFormCfg.existingRoute.route_meta
          : {};
        tacticalState.routingMode = 'auto';
        tacticalState.autoProfile = meta.preference || 'auto';
        tacticalState.landSpeedKmh = parseFloat(meta.landSpeedKmh) || 50.0;
        const landSpeedIn = document.getElementById('input_land_speed_kmh');
        if (landSpeedIn) landSpeedIn.value = tacticalState.landSpeedKmh.toString();
        const profSel = document.getElementById('auto-route-profile');
        if (profSel) profSel.value = tacticalState.autoProfile;
        tacticalState.autoRoute = {
          encodedPolyline: opsFormCfg.existingRoute.route_geometry,
          decodedPoints: decoded,
          meta: meta,
          anchors: pts.map((p, idx) => ({
            lat: Number(p.lat),
            lng: Number(p.lng),
            label: p.label || (idx === 0 ? tacticalState.originName : (idx === pts.length - 1 ? 'LKP' : 'Titik Alih Moda'))
          })),
          segments: Array.isArray(meta.segments) ? meta.segments : [],
          splitIndex: typeof meta.splitIndex === 'number' ? meta.splitIndex : null,
          transitionPoint: meta.transition || null,
          availableTransitions: [],
          mode: meta.mode || 'auto_land',
          modeLabel: meta.modeLabel || (meta.mode === 'auto_hybrid' ? 'Hybrid (Darat → Laut)' : (meta.mode === 'auto_sea' ? 'Laut (Pelayaran)' : 'Darat (Jalan Raya)')),
          warning: meta.warning || null,
          degraded: !!meta.degraded
        };
      }
    } else if (pts.length >= 3) {
      tacticalState.manualWaypoints = pts.slice(1, pts.length - 1).map((p, i) => ({
        lat: Number(p.lat),
        lng: Number(p.lng),
        label: p.label || ('WP ' + (i + 1))
      }));
      tacticalState.routingMode = 'manual';
    }
    if (opsFormCfg.existingRoute.vesselSpeedKnots) {
      tacticalState.vesselSpeedKnots = parseFloat(opsFormCfg.existingRoute.vesselSpeedKnots) || 20.0;
    }
  }

  // Create Leaflet Map
  tacticalState.inlineMap = L.map('lkp_inline_map', {
    center: [tacticalState.lkpLat, tacticalState.lkpLng],
    zoom: 10,
    minZoom: 4,
    maxZoom: 22,
    zoomSnap: 0.5,
    zoomDelta: 0.5,
    zoomControl: true
  });

  tacticalState.inlineLayers.masterBasesLayer = typeof L.layerGroup === 'function'
    ? L.layerGroup().addTo(tacticalState.inlineMap)
    : null;
  const inlineOverlays = tacticalState.inlineLayers.masterBasesLayer
    ? { 'Pangkalan & Dermaga SAR': tacticalState.inlineLayers.masterBasesLayer }
    : null;
  addStandardTileLayers(tacticalState.inlineMap, inlineOverlays);
  renderMasterBasesOnLayer(tacticalState.inlineLayers.masterBasesLayer);

  // Markers & Route Line
  tacticalState.inlineLayers.originMarker = L.marker([tacticalState.originLat, tacticalState.originLng], {
    icon: createOriginDivIcon(tacticalState.originName, tacticalState.originIconUrl, tacticalState.originPointType, tacticalState.originCategory),
    zIndexOffset: 500
  }).addTo(tacticalState.inlineMap);

  tacticalState.inlineLayers.lkpMarker = L.marker([tacticalState.lkpLat, tacticalState.lkpLng], {
    icon: createLkpDivIcon(),
    draggable: true,
    zIndexOffset: 1000
  }).addTo(tacticalState.inlineMap);

  tacticalState.inlineLayers.routeLine = L.polyline([], {
    color: '#ea580c',
    weight: 3.5,
    opacity: 0.9,
    dashArray: '8, 8',
    lineJoin: 'round'
  }).addTo(tacticalState.inlineMap);

  tacticalState.inlineLayers.routeSeaLine = L.polyline([], {
    color: '#0284c7',
    weight: 3.5,
    opacity: 0.95,
    dashArray: '8, 6',
    lineJoin: 'round'
  }).addTo(tacticalState.inlineMap);

  // LKP Dragging Events
  tacticalState.inlineLayers.lkpMarker.on('drag', function(e) {
    const pos = e.target.getLatLng();
    onLkpMarkerDragged(pos.lat, pos.lng);
  });

  tacticalState.inlineLayers.lkpMarker.on('dragend', function(e) {
    const pos = e.target.getLatLng();
    onLkpMarkerDragged(pos.lat, pos.lng, true);
  });

  // Map Click Handler (direct repositioning or waypoint addition)
  tacticalState.inlineMap.on('click', function(e) {
    if (tacticalState.routingMode === 'manual') {
      addManualWaypoint(e.latlng);
    } else {
      tacticalState.inlineLayers.lkpMarker.setLatLng(e.latlng);
      onLkpMarkerDragged(e.latlng.lat, e.latlng.lng, true);
    }
  });

  // Fit initial bounds to include Origin and LKP
  fitMapToBounds(tacticalState.inlineMap);

  // Sync route mode UI
  setRoutingMode(tacticalState.routingMode, false);

  // Initial calculation
  redrawTacticalRoute();
  recalculateTacticalMetrics(false);

  // Restore persisted minimize state
  try {
    if (localStorage.getItem('qr_sar_map_minimized') === 'true') {
      toggleTacticalMapMinimize(true);
    }
  } catch (e) {}
}

function readOriginBaseFromSelect() {
  const originSelect = document.getElementById('origin_base_select');
  if (!originSelect) return;
  const opt = originSelect.options[originSelect.selectedIndex];
  if (!opt) return;

  const lat = parseFloat(opt.getAttribute('data-lat'));
  const lng = parseFloat(opt.getAttribute('data-lng'));
  const icon = opt.getAttribute('data-icon') || '';
  const pointType = opt.getAttribute('data-point-type') || 'custom_upload';
  const category = opt.getAttribute('data-category') || '';

  let name = (opt.getAttribute('data-name') || '').trim();
  if (!name) {
    name = opt.textContent.trim();
    // Strip emojis like 🏢, ⚓, 🚨
    name = name.replace(/^[\u{1F300}-\u{1F9FF}\u{2600}-\u{26FF}\u{2700}-\u{27BF}\s]+/u, '').trim();
    // Strip trailing DMS coordinates separated by middle dot (·), bullet (•), or em-dash (—)
    name = name.split(/\s*[·•—]\s*/)[0].trim();
    if (name.startsWith('[')) {
      const endBracket = name.indexOf(']');
      if (endBracket !== -1) {
        name = name.substring(endBracket + 1).trim();
      }
    }
  }

  if (!isNaN(lat) && !isNaN(lng)) {
    tacticalState.originLat = lat;
    tacticalState.originLng = lng;
    tacticalState.originName = name;
    tacticalState.originIconUrl = icon;
    tacticalState.originPointType = pointType;
    tacticalState.originCategory = category;

    const latIn = document.getElementById('origin_lat');
    const lngIn = document.getElementById('origin_lng');
    const nameIn = document.getElementById('origin_name');
    const iconIn = document.getElementById('origin_icon');
    const typeIn = document.getElementById('origin_point_type');

    if (latIn) latIn.value = lat.toFixed(6);
    if (lngIn) lngIn.value = lng.toFixed(6);
    if (nameIn) nameIn.value = name;
    if (iconIn) iconIn.value = icon;
    if (typeIn) typeIn.value = pointType;
  }
}

function fitMapToBounds(mapInstance) {
  if (!mapInstance) return;
  let pts = [
    [tacticalState.originLat, tacticalState.originLng],
    ...tacticalState.manualWaypoints.map(w => [w.lat, w.lng]),
    [tacticalState.lkpLat, tacticalState.lkpLng]
  ];
  if (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && Array.isArray(tacticalState.autoRoute.decodedPoints) && tacticalState.autoRoute.decodedPoints.length >= 2) {
    pts = tacticalState.autoRoute.decodedPoints.map(p => [p.lat, p.lng]);
  }
  try {
    const bounds = L.latLngBounds(pts);
    mapInstance.fitBounds(bounds, { padding: [50, 50], maxZoom: 13 });
  } catch (e) {}
}

// ── Bidirectional Sync: Map -> Form Inputs ──
function onLkpMarkerDragged(lat, lng, isFinal = false) {
  tacticalState.isUpdatingFromMap = true;
  tacticalState.lkpLat = lat;
  tacticalState.lkpLng = lng;

  const dms = decimalToDmsParts(lat, lng);
  const latDegEl = document.getElementById('dms_lat_deg');
  const latMinEl = document.getElementById('dms_lat_min');
  const latSecEl = document.getElementById('dms_lat_sec');
  const latDirEl = document.getElementById('dms_lat_dir');

  const lngDegEl = document.getElementById('dms_lng_deg');
  const lngMinEl = document.getElementById('dms_lng_min');
  const lngSecEl = document.getElementById('dms_lng_sec');
  const lngDirEl = document.getElementById('dms_lng_dir');

  if (latDegEl) latDegEl.value = padZero(dms.latDeg, 2);
  if (latMinEl) latMinEl.value = padZero(dms.latMin, 2);
  if (latSecEl) latSecEl.value = dms.latSec.toString();
  if (latDirEl) latDirEl.value = dms.latDir;

  if (lngDegEl) lngDegEl.value = padZero(dms.lngDeg, 3);
  if (lngMinEl) lngMinEl.value = padZero(dms.lngMin, 2);
  if (lngSecEl) lngSecEl.value = dms.lngSec.toString();
  if (lngDirEl) lngDirEl.value = dms.lngDir;

  const latSecStr = dms.latSec % 1 === 0 ? padZero(Math.floor(dms.latSec), 2) : dms.latSec.toFixed(1);
  const lngSecStr = dms.lngSec % 1 === 0 ? padZero(Math.floor(dms.lngSec), 2) : dms.lngSec.toFixed(1);

  const formatted = `${padZero(dms.latDeg, 2)}° ${padZero(dms.latMin, 2)}' ${latSecStr}" ${dms.latDir} - ${padZero(dms.lngDeg, 3)}° ${padZero(dms.lngMin, 2)}' ${lngSecStr}" ${dms.lngDir}`;
  
  const coordInput = document.getElementById('koordinat');
  if (coordInput) coordInput.value = formatted;
  const previewEl = document.getElementById('dms_preview_text');
  if (previewEl) previewEl.textContent = formatted;

  const lkpLatIn = document.getElementById('lkp_lat');
  const lkpLngIn = document.getElementById('lkp_lng');
  if (lkpLatIn) lkpLatIn.value = lat.toFixed(6);
  if (lkpLngIn) lkpLngIn.value = lng.toFixed(6);

  // Sync modal marker if open
  if (tacticalState.modalLayers.lkpMarker && tacticalState.modalLayers.lkpMarker !== this) {
    tacticalState.modalLayers.lkpMarker.setLatLng([lat, lng]);
  }

  redrawTacticalRoute();
  recalculateTacticalMetrics(false);

  if (isFinal) {
    if (tacticalState.routingMode === 'auto') {
      scheduleAutoRoute({ forceApply: false, immediate: false });
    }
    if (typeof updateLiveWa === 'function') {
      updateLiveWa();
    }
  }

  tacticalState.isUpdatingFromMap = false;
}

// ── Bidirectional Sync: Form Inputs -> Map ──
function syncDmsToTacticalMap() {
  if (tacticalState.isUpdatingFromMap) return;

  const coord = getLkpDecimalCoordinates();
  if (!coord || isNaN(coord.lat) || isNaN(coord.lng) || (coord.lat === 0 && coord.lng === 0)) return;

  tacticalState.lkpLat = coord.lat;
  tacticalState.lkpLng = coord.lng;

  const lkpLatIn = document.getElementById('lkp_lat');
  const lkpLngIn = document.getElementById('lkp_lng');
  if (lkpLatIn) lkpLatIn.value = coord.lat.toFixed(6);
  if (lkpLngIn) lkpLngIn.value = coord.lng.toFixed(6);

  if (tacticalState.inlineLayers.lkpMarker) {
    tacticalState.inlineLayers.lkpMarker.setLatLng([coord.lat, coord.lng]);
  }
  if (tacticalState.modalLayers.lkpMarker) {
    tacticalState.modalLayers.lkpMarker.setLatLng([coord.lat, coord.lng]);
  }

  redrawTacticalRoute();
  recalculateTacticalMetrics(false);

  if (tacticalState.routingMode === 'auto' && !isFinalizingFormSubmit) {
    scheduleAutoRoute({ forceApply: false, immediate: false });
  }
}

function getCsrfTokenForApi() {
  if (typeof window.CSRF_TOKEN === 'string' && window.CSRF_TOKEN) return window.CSRF_TOKEN;
  const meta = document.querySelector('meta[name="csrf-token"]');
  if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
  const inp = document.querySelector('input[name="csrf_token"]');
  return inp ? inp.value : '';
}

function createTransitionDivIcon(label) {
  const safeLabel = escapeHtml(label || 'Titik Alih Moda');
  return L.divIcon({
    className: 'sar-marker-transition',
    html: `
      <div style="position:relative;width:28px;height:28px;">
        <div style="position:absolute;bottom:100%;left:50%;transform:translateX(-50%);margin-bottom:3px;background:rgba(2,132,199,0.95);color:#fff;font-size:10px;font-weight:700;padding:1px 6px;border-radius:6px;white-space:nowrap;box-shadow:0 2px 6px rgba(0,0,0,0.45);border:1px solid rgba(255,255,255,0.85);">Alih Moda: ${safeLabel}</div>
        <div style="width:24px;height:24px;margin:2px;border-radius:50%;background:#0284c7;border:2.5px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,0.45);display:flex;align-items:center;justify-content:center;color:#fff;font-size:11px;font-weight:800;">⇄</div>
      </div>
    `,
    iconSize: [28, 28],
    iconAnchor: [14, 14]
  });
}

function updateAutoRouteControlsUi() {
  const controls = document.getElementById('auto-route-controls');
  const modalActions = document.getElementById('map-modal-auto-actions');
  const transWrap = document.getElementById('auto-route-transition-wrap');
  const transSel = document.getElementById('auto-route-transition');
  const statusEl = document.getElementById('auto-route-status-line');
  const modalStatusEl = document.getElementById('map-modal-auto-status');
  const warnEl = document.getElementById('auto-route-warning-banner');
  const landSpeedWrap = document.getElementById('hybrid-land-speed-wrap');

  const isAuto = tacticalState.routingMode === 'auto';
  if (controls) controls.classList.toggle('hidden', !isAuto);
  if (modalActions) modalActions.classList.toggle('hidden', !isAuto);

  const ar = tacticalState.autoRoute;
  const isHybrid = isAuto && ar && ar.mode === 'auto_hybrid';
  const isAutoLand = isAuto && ar && ar.mode === 'auto_land';
  if (landSpeedWrap) landSpeedWrap.classList.toggle('hidden', !isHybrid);

  const speedLabelEl = document.getElementById('label_vessel_speed');
  const speedUnitSel = document.getElementById('select_speed_unit');
  const speedNumIn = document.getElementById('input_vessel_speed_num');
  if (speedLabelEl) {
    speedLabelEl.textContent = isHybrid
      ? 'Kecepatan Laut (Hybrid)'
      : (isAutoLand ? 'Kecepatan Darat' : 'Kecepatan Alut');
  }
  const effectiveUiMode = isAuto ? (ar?.mode || 'auto_pending') : tacticalState.routingMode;
  if (effectiveUiMode !== tacticalState.lastAutoUiMode) {
    if (effectiveUiMode === 'auto_hybrid') {
      tacticalState.speedUnit = 'knots';
      if (speedUnitSel) speedUnitSel.value = 'knots';
      if (speedNumIn) speedNumIn.value = (Math.round((tacticalState.vesselSpeedKnots || 20) * 10) / 10).toString();
    } else if (effectiveUiMode === 'auto_land') {
      tacticalState.speedUnit = 'kmh';
      if (speedUnitSel) speedUnitSel.value = 'kmh';
      if (speedNumIn) speedNumIn.value = (Math.round((tacticalState.landSpeedKmh || 50) * 10) / 10).toString();
    } else if (tacticalState.lastAutoUiMode === 'auto_land') {
      tacticalState.speedUnit = 'knots';
      if (speedUnitSel) speedUnitSel.value = 'knots';
      if (speedNumIn) speedNumIn.value = (Math.round((tacticalState.vesselSpeedKnots || 20) * 10) / 10).toString();
    }
    tacticalState.lastAutoUiMode = effectiveUiMode;
  }

  if (transWrap && transSel) {
    const avail = (ar && Array.isArray(ar.availableTransitions)) ? ar.availableTransitions : [];
    const showTrans = isAuto && (isHybrid || tacticalState.autoProfile === 'hybrid') && avail.length > 0;
    transWrap.classList.toggle('hidden', !showTrans);
    if (showTrans) {
      const currentVal = tacticalState.autoTransitionId || '';
      const optsHtml = ['<option value="">Otomatis (Dermaga Terdekat)</option>'];
      avail.forEach((tr) => {
        const id = escapeHtml(String(tr.id || ''));
        const lbl = escapeHtml(String(tr.label || 'Titik Alih Moda'));
        const selAttr = id === currentVal ? ' selected' : '';
        optsHtml.push(`<option value="${id}"${selAttr}>${lbl}</option>`);
      });
      transSel.innerHTML = optsHtml.join('');
    }
  }

  if (statusEl || modalStatusEl) {
    let txt = '';
    if (isAuto && ar) {
      const label = ar.modeLabel || 'Jalur Otomatis';
      const geo = getGeodesySSOT();
      const bd = (ar.mode === 'auto_hybrid' && ar.meta && geo && typeof geo.calculateHybridBreakdown === 'function')
        ? geo.calculateHybridBreakdown(ar.meta, null, tacticalState.vesselSpeedKnots || 20, tacticalState.landSpeedKmh || 50)
        : null;
      if (bd) {
        const tLbl = ar.transitionPoint && ar.transitionPoint.label ? ` via ${ar.transitionPoint.label}` : '';
        txt = `${label}${tLbl} • Darat ${bd.landKm.toFixed(2)} KM (${bd.landEtaStr}) + Laut ${bd.seaNm.toFixed(2)} NM (${bd.seaEtaStr})`;
      } else if (ar.mode === 'auto_hybrid' && ar.meta) {
        const lKm = Number(ar.meta.landKm || 0).toFixed(2);
        const sNm = (Number(ar.meta.seaKm || 0) / 1.852).toFixed(2);
        const tLbl = ar.transitionPoint && ar.transitionPoint.label ? ` via ${ar.transitionPoint.label}` : '';
        txt = `${label}${tLbl} • Darat ${lKm} KM + Laut ${sNm} NM`;
      } else {
        txt = `${label} • ${Number(tacticalState.tacticalDistanceKm || 0).toFixed(2)} KM`;
      }
    }
    if (statusEl) statusEl.textContent = txt;
    if (modalStatusEl) modalStatusEl.textContent = txt || 'Siap hitung jalur otomatis';
  }

  if (warnEl) {
    const warnMsg = isAuto && ar && ar.warning ? String(ar.warning) : '';
    if (warnMsg) {
      warnEl.textContent = warnMsg;
      warnEl.classList.remove('hidden');
    } else {
      warnEl.textContent = '';
      warnEl.classList.add('hidden');
    }
  }
}

function setAutoRouteLoading(isLoading) {
  const pill = document.getElementById('auto-route-loading-pill');
  const btn = document.getElementById('btn-recalc-auto-route');
  if (pill) pill.classList.toggle('hidden', !isLoading);
  if (btn) btn.disabled = !!isLoading;
}

function scheduleAutoRoute(opts = {}) {
  if (tacticalState.routingMode !== 'auto') return;
  if (autoRouteDebounceTimer) {
    clearTimeout(autoRouteDebounceTimer);
    autoRouteDebounceTimer = null;
  }
  if (opts.immediate) {
    requestAutoRoute(opts);
    return;
  }
  autoRouteDebounceTimer = setTimeout(() => {
    autoRouteDebounceTimer = null;
    requestAutoRoute(opts);
  }, 500);
}

function requestAutoRoute(opts = {}) {
  if (tacticalState.routingMode !== 'auto') return Promise.resolve(null);

  if (autoRouteAbortController) {
    try { autoRouteAbortController.abort(); } catch (e) {}
  }
  autoRouteAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
  const reqSeq = ++autoRouteRequestSeq;
  setAutoRouteLoading(true);

  const payload = {
    origin: {
      lat: tacticalState.originLat,
      lng: tacticalState.originLng,
      name: tacticalState.originName,
      category: tacticalState.originCategory
    },
    destination: {
      lat: tacticalState.lkpLat,
      lng: tacticalState.lkpLng,
      name: 'LKP'
    },
    preference: tacticalState.autoProfile || 'auto',
    transition_point_id: tacticalState.autoTransitionId || null
  };

  const baseUrl = (typeof window.BASE_URL === 'string' ? window.BASE_URL : '').replace(/\/+$/, '');
  const fetchPromise = fetch(`${baseUrl}/api/gis/auto-route`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-Token': getCsrfTokenForApi()
    },
    body: JSON.stringify(payload),
    signal: autoRouteAbortController ? autoRouteAbortController.signal : undefined
  })
    .then(async (resp) => {
      const json = await resp.json().catch(() => ({}));
      if (!resp.ok || !json || json.success === false) {
        throw new Error((json && (json.error || json.message)) || `HTTP ${resp.status}`);
      }
      return json;
    })
    .then((data) => {
      // Drop stale out-of-order response (Review Focus #5)
      if (reqSeq !== autoRouteRequestSeq || tacticalState.routingMode !== 'auto') {
        return null;
      }
      const geo = getGeodesySSOT();
      const decoded = (geo && typeof geo.decodePolyline === 'function' && data.encoded_polyline)
        ? geo.decodePolyline(data.encoded_polyline, 5)
        : [];
      let landKm = 0;
      let seaKm = 0;
      (data.segments || []).forEach((s) => {
        if (s.type === 'sea') seaKm += Number(s.distance_km || 0);
        else landKm += Number(s.distance_km || 0);
      });

      const meta = {
        mode: data.mode || 'auto_land',
        modeLabel: data.mode_label || 'Jalur Otomatis',
        preference: tacticalState.autoProfile || 'auto',
        landKm: Math.round(landKm * 100) / 100,
        seaKm: Math.round(seaKm * 100) / 100,
        landSpeedKmh: tacticalState.landSpeedKmh || 50.0,
        seaSpeedKnots: tacticalState.vesselSpeedKnots || 20.0,
        splitIndex: typeof data.split_index === 'number' ? data.split_index : null,
        segments: Array.isArray(data.segments) ? data.segments : [],
        transition: data.transition_point || null,
        provider: data.provider || 'osrm',
        degraded: !!data.degraded,
        warning: data.warning || null
      };

      tacticalState.autoRoute = {
        encodedPolyline: data.encoded_polyline || '',
        decodedPoints: decoded.length >= 2 ? decoded : (data.anchors || []),
        meta: meta,
        anchors: Array.isArray(data.anchors) && data.anchors.length >= 2 ? data.anchors : [
          { lat: tacticalState.originLat, lng: tacticalState.originLng, label: tacticalState.originName },
          { lat: tacticalState.lkpLat, lng: tacticalState.lkpLng, label: 'LKP' }
        ],
        requestedEndpoints: {
          originLat: payload.origin.lat,
          originLng: payload.origin.lng,
          lkpLat: payload.destination.lat,
          lkpLng: payload.destination.lng
        },
        segments: meta.segments,
        splitIndex: meta.splitIndex,
        transitionPoint: data.transition_point || null,
        availableTransitions: Array.isArray(data.available_transitions) ? data.available_transitions : [],
        mode: meta.mode,
        modeLabel: meta.modeLabel,
        warning: data.warning || null,
        degraded: !!data.degraded
      };

      redrawTacticalRoute();
      // Always evaluate tacticalState.jarakManuallyEdited at response time (never freeze before debounce/fetch)
      const shouldApply = opts.forceApply === true || (opts.autoApply !== false && !tacticalState.jarakManuallyEdited);
      recalculateTacticalMetrics(shouldApply);
      updateAutoRouteControlsUi();
      if (tacticalState.inlineMap) fitMapToBounds(tacticalState.inlineMap);
      if (tacticalState.modalMap) fitMapToBounds(tacticalState.modalMap);
      return data;
    })
    .catch((err) => {
      if (err && err.name === 'AbortError') return null;
      if (reqSeq !== autoRouteRequestSeq) return null;
      console.error('Auto-route fetch error:', err);
      tacticalState.autoRoute = {
        encodedPolyline: '',
        decodedPoints: [
          { lat: tacticalState.originLat, lng: tacticalState.originLng },
          { lat: tacticalState.lkpLat, lng: tacticalState.lkpLng }
        ],
        meta: null,
        anchors: [
          { lat: tacticalState.originLat, lng: tacticalState.originLng, label: tacticalState.originName },
          { lat: tacticalState.lkpLat, lng: tacticalState.lkpLng, label: 'LKP' }
        ],
        segments: [],
        splitIndex: null,
        transitionPoint: null,
        availableTransitions: [],
        mode: 'auto_land',
        modeLabel: 'Fallback Garis Lurus',
        warning: 'Gagal menghubungi layanan rute otomatis — sementara menggunakan garis lurus.',
        degraded: true
      };
      redrawTacticalRoute();
      recalculateTacticalMetrics(false);
      updateAutoRouteControlsUi();
      return null;
    })
    .finally(() => {
      if (reqSeq === autoRouteRequestSeq) {
        setAutoRouteLoading(false);
        autoRouteInFlightPromise = null;
      }
    });

  autoRouteInFlightPromise = fetchPromise;
  return fetchPromise;
}

function handleAutoProfileChange(val) {
  tacticalState.autoProfile = val || 'auto';
  if (tacticalState.routingMode === 'auto') {
    requestAutoRoute({ forceApply: false, immediate: true });
  }
}
window.handleAutoProfileChange = handleAutoProfileChange;

function handleAutoTransitionChange(val) {
  tacticalState.autoTransitionId = val || '';
  if (tacticalState.routingMode === 'auto') {
    requestAutoRoute({ forceApply: false, immediate: true });
  }
}
window.handleAutoTransitionChange = handleAutoTransitionChange;

function recalculateAutoRouteNow() {
  if (tacticalState.routingMode !== 'auto') {
    setRoutingMode('auto', true);
    return;
  }
  tacticalState.jarakManuallyEdited = false;
  requestAutoRoute({ forceApply: false, autoApply: true, immediate: true });
}
window.recalculateAutoRouteNow = recalculateAutoRouteNow;

function handleLandSpeedInput(val) {
  const num = parseFloat(val);
  if (isNaN(num) || num <= 0) return;
  tacticalState.landSpeedKmh = num;
  if (tacticalState.autoRoute && tacticalState.autoRoute.meta) {
    tacticalState.autoRoute.meta.landSpeedKmh = num;
  }
  recalculateTacticalMetrics(false);
  syncEtaFieldsFromTactical();
  updateAutoRouteControlsUi();
}
window.handleLandSpeedInput = handleLandSpeedInput;

// ── Routing Mode Controls ──
function setRoutingMode(mode, updateState = true) {
  tacticalState.routingMode = (mode === 'manual' || mode === 'auto') ? mode : 'direct';

  const btnDirect = document.getElementById('btn-mode-direct');
  const btnAuto = document.getElementById('btn-mode-auto');
  const btnManual = document.getElementById('btn-mode-manual');
  const manualActions = document.getElementById('manual-route-actions');
  const modeBadge = document.getElementById('route-mode-badge');
  const instructionText = document.getElementById('map-instruction-text');

  const modalBtnDirect = document.getElementById('map-modal-btn-mode-direct') || document.getElementById('modal-btn-mode-direct');
  const modalBtnAuto = document.getElementById('map-modal-btn-mode-auto');
  const modalBtnManual = document.getElementById('map-modal-btn-mode-manual') || document.getElementById('modal-btn-mode-manual');
  const modalManualActions = document.getElementById('map-modal-manual-actions') || document.getElementById('modal-manual-actions');
  const modalModeBadge = document.getElementById('map-modal-route-mode-badge') || document.getElementById('modal-route-mode-badge');

  const activeInlineCls = 'btn-tactile flex-1 px-2.5 py-1.5 rounded-lg text-xs font-bold transition-all bg-white dark:bg-slate-700 text-orange-600 dark:text-orange-400 shadow-xs cursor-pointer';
  const inactiveInlineCls = 'btn-tactile flex-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition-all cursor-pointer';
  const activeModalCls = 'btn-tactile px-2.5 py-1 rounded-md text-[11px] font-bold bg-orange-600 text-white cursor-pointer';
  const inactiveModalCls = 'btn-tactile px-2.5 py-1 rounded-md text-[11px] font-medium text-slate-300 hover:text-white cursor-pointer';

  if (btnDirect) {
    btnDirect.className = tacticalState.routingMode === 'direct' ? activeInlineCls : inactiveInlineCls;
    btnDirect.setAttribute('aria-pressed', tacticalState.routingMode === 'direct' ? 'true' : 'false');
  }
  if (btnAuto) {
    btnAuto.className = tacticalState.routingMode === 'auto' ? activeInlineCls : inactiveInlineCls;
    btnAuto.setAttribute('aria-pressed', tacticalState.routingMode === 'auto' ? 'true' : 'false');
  }
  if (btnManual) {
    btnManual.className = tacticalState.routingMode === 'manual' ? activeInlineCls : inactiveInlineCls;
    btnManual.setAttribute('aria-pressed', tacticalState.routingMode === 'manual' ? 'true' : 'false');
  }

  if (modalBtnDirect) {
    modalBtnDirect.className = tacticalState.routingMode === 'direct' ? activeModalCls : inactiveModalCls;
    modalBtnDirect.setAttribute('aria-pressed', tacticalState.routingMode === 'direct' ? 'true' : 'false');
  }
  if (modalBtnAuto) {
    modalBtnAuto.className = tacticalState.routingMode === 'auto' ? activeModalCls : inactiveModalCls;
    modalBtnAuto.setAttribute('aria-pressed', tacticalState.routingMode === 'auto' ? 'true' : 'false');
  }
  if (modalBtnManual) {
    modalBtnManual.className = tacticalState.routingMode === 'manual' ? activeModalCls : inactiveModalCls;
    modalBtnManual.setAttribute('aria-pressed', tacticalState.routingMode === 'manual' ? 'true' : 'false');
  }

  if (manualActions) manualActions.classList.toggle('hidden', tacticalState.routingMode !== 'manual');
  if (modalManualActions) modalManualActions.classList.toggle('hidden', tacticalState.routingMode !== 'manual');

  if (tacticalState.routingMode === 'manual') {
    if (modeBadge) {
      modeBadge.textContent = 'JALUR MANUAL (WAYPOINT)';
      modeBadge.className = 'text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30';
    }
    if (modalModeBadge) {
      modalModeBadge.textContent = 'JALUR MANUAL (WAYPOINT)';
      modalModeBadge.className = 'text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30';
    }
    if (instructionText) {
      instructionText.textContent = 'Mode Jalur Manual: Klik pada peta laut untuk menambah titik waypoint belokan.';
    }
  } else if (tacticalState.routingMode === 'auto') {
    const autoBadgeText = (tacticalState.autoRoute && tacticalState.autoRoute.modeLabel)
      ? tacticalState.autoRoute.modeLabel.toUpperCase()
      : 'JALUR OTOMATIS (HYBRID)';
    if (modeBadge) {
      modeBadge.textContent = autoBadgeText;
      modeBadge.className = 'text-[11px] font-bold px-2 py-0.5 rounded-full bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/30';
    }
    if (modalModeBadge) {
      modalModeBadge.textContent = autoBadgeText;
      modalModeBadge.className = 'text-[11px] font-bold px-2 py-0.5 rounded-full bg-sky-500/15 text-sky-300 border border-sky-500/30';
    }
    if (instructionText) {
      instructionText.textContent = 'Mode Jalur Otomatis: Geser pin LKP atau klik peta — rute darat/laut dihitung otomatis.';
    }
  } else {
    if (modeBadge) {
      modeBadge.textContent = 'GARIS LURUS';
      modeBadge.className = 'text-[11px] font-bold px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30';
    }
    if (modalModeBadge) {
      modalModeBadge.textContent = 'GARIS LURUS';
      modalModeBadge.className = 'text-[11px] font-bold px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30';
    }
    if (instructionText) {
      instructionText.textContent = 'Geser pin LKP atau klik peta untuk pindah posisi.';
    }
  }

  if (tacticalState.routingMode !== 'auto') {
    if (autoRouteDebounceTimer) {
      clearTimeout(autoRouteDebounceTimer);
      autoRouteDebounceTimer = null;
    }
    if (autoRouteAbortController) {
      try { autoRouteAbortController.abort(); } catch (e) {}
    }
    tacticalState.autoRoute = null;
    const geomHidden = document.getElementById('route_geometry');
    const metaHidden = document.getElementById('route_meta_json');
    if (geomHidden) geomHidden.value = '';
    if (metaHidden) metaHidden.value = '';
  }

  updateAutoRouteControlsUi();

  if (updateState) {
    if (tacticalState.routingMode === 'auto') {
      requestAutoRoute({ forceApply: false, immediate: true });
    } else {
      redrawTacticalRoute();
      recalculateTacticalMetrics(false);
    }
  }
}

function addManualWaypoint(latlng) {
  const wpIndex = tacticalState.manualWaypoints.length + 1;
  tacticalState.manualWaypoints.push({
    lat: latlng.lat,
    lng: latlng.lng,
    label: `WP ${wpIndex}`
  });

  redrawTacticalRoute();
  recalculateTacticalMetrics(false);
  if (typeof showToast === 'function') {
    showToast(`Waypoint ${wpIndex} berhasil ditambahkan!`, 'info');
  }
}

function undoLastWaypoint() {
  if (tacticalState.manualWaypoints.length === 0) return;
  tacticalState.manualWaypoints.pop();
  redrawTacticalRoute();
  recalculateTacticalMetrics(false);
  if (typeof showToast === 'function') {
    showToast('Waypoint terakhir dihapus.', 'info');
  }
}

function clearManualRouteWaypoints() {
  if (tacticalState.manualWaypoints.length === 0) return;
  tacticalState.manualWaypoints = [];
  redrawTacticalRoute();
  recalculateTacticalMetrics(false);
  if (typeof showToast === 'function') {
    showToast('Seluruh waypoint rute telah dibersihkan.', 'info');
  }
}

// ── Redraw Route Polyline & Waypoints on Active Maps ──
function redrawTacticalRoute() {
  const wpCountPill = document.getElementById('waypoint-count-pill');
  const modalWpCountPill = document.getElementById('map-modal-waypoint-count-pill') || document.getElementById('modal-waypoint-count-pill');
  const countText = `${tacticalState.manualWaypoints.length} Waypoint`;
  if (wpCountPill) wpCountPill.textContent = countText;
  if (modalWpCountPill) modalWpCountPill.textContent = countText;

  // Build land vs sea polyline coordinate sequences
  let landLatLngs = [];
  let seaLatLngs = [];
  let transitionPt = null;
  let routeIsSolidLand = false;

  if (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && Array.isArray(tacticalState.autoRoute.decodedPoints) && tacticalState.autoRoute.decodedPoints.length >= 2) {
    const ar = tacticalState.autoRoute;
    const allPts = ar.decodedPoints.map(p => [p.lat, p.lng]);
    if (ar.mode === 'auto_sea') {
      seaLatLngs = allPts;
    } else if (ar.mode === 'auto_hybrid' && Array.isArray(ar.segments) && ar.segments.length >= 2) {
      const landChains = [];
      const seaChains = [];
      ar.segments.forEach((seg) => {
        const slice = allPts.slice(seg.start_index, seg.end_index + 1);
        if (slice.length >= 2) {
          if (seg.type === 'sea') seaChains.push(slice);
          else landChains.push(slice);
        }
      });
      landLatLngs = landChains.length === 1 ? landChains[0] : landChains;
      seaLatLngs = seaChains.length === 1 ? seaChains[0] : seaChains;
      routeIsSolidLand = true;
      transitionPt = ar.transitionPoint || null;
    } else if (ar.mode === 'auto_hybrid' && typeof ar.splitIndex === 'number' && ar.splitIndex > 0 && ar.splitIndex < allPts.length - 1) {
      landLatLngs = allPts.slice(0, ar.splitIndex + 1);
      seaLatLngs = allPts.slice(ar.splitIndex);
      routeIsSolidLand = true;
      transitionPt = ar.transitionPoint || null;
    } else {
      landLatLngs = allPts;
      routeIsSolidLand = true;
    }
  } else {
    landLatLngs.push([tacticalState.originLat, tacticalState.originLng]);
    if (tacticalState.routingMode === 'manual' && tacticalState.manualWaypoints.length > 0) {
      tacticalState.manualWaypoints.forEach(wp => landLatLngs.push([wp.lat, wp.lng]));
    }
    landLatLngs.push([tacticalState.lkpLat, tacticalState.lkpLng]);
  }

  const applyLayers = (mapInst, layers, weightVal) => {
    if (!mapInst) return;
    if (layers.routeLine) {
      layers.routeLine.setLatLngs(landLatLngs);
      layers.routeLine.setStyle({
        color: '#ea580c',
        weight: routeIsSolidLand ? Math.max(weightVal, 4) : weightVal,
        opacity: 0.92,
        dashArray: routeIsSolidLand ? null : '8, 8'
      });
    }
    if (layers.routeSeaLine) {
      layers.routeSeaLine.setLatLngs(seaLatLngs);
      layers.routeSeaLine.setStyle({
        color: '#0284c7',
        weight: 3.5,
        opacity: 0.95,
        dashArray: '8, 6'
      });
    }
    if (layers.transitionMarker) {
      layers.transitionMarker.remove();
      layers.transitionMarker = null;
    }
    if (transitionPt && Number.isFinite(Number(transitionPt.lat)) && Number.isFinite(Number(transitionPt.lng))) {
      layers.transitionMarker = L.marker([Number(transitionPt.lat), Number(transitionPt.lng)], {
        icon: createTransitionDivIcon(transitionPt.label || 'Dermaga / Pesisir'),
        zIndexOffset: 800
      }).addTo(mapInst);
    }
  };

  applyLayers(tacticalState.inlineMap, tacticalState.inlineLayers, 3.5);
  applyLayers(tacticalState.modalMap, tacticalState.modalLayers, 4);
  refreshMasterBasesLayers();

  // Update mode badge if autoRoute resolved its mode label
  if (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.modeLabel) {
    const badgeText = tacticalState.autoRoute.modeLabel.toUpperCase();
    const modeBadge = document.getElementById('route-mode-badge');
    const modalModeBadge = document.getElementById('map-modal-route-mode-badge') || document.getElementById('modal-route-mode-badge');
    if (modeBadge) modeBadge.textContent = badgeText;
    if (modalModeBadge) modalModeBadge.textContent = badgeText;
  }

  // Rebuild waypoint markers on inline map
  if (tacticalState.inlineMap) {
    tacticalState.inlineLayers.waypointMarkers.forEach(m => m.remove());
    tacticalState.inlineLayers.waypointMarkers = [];

    if (tacticalState.routingMode === 'manual') {
      tacticalState.manualWaypoints.forEach((wp, idx) => {
        const marker = L.marker([wp.lat, wp.lng], {
          icon: createWaypointDivIcon(idx + 1),
          draggable: true,
          zIndexOffset: 700
        }).addTo(tacticalState.inlineMap);

        marker.on('drag', function(e) {
          const pos = e.target.getLatLng();
          tacticalState.manualWaypoints[idx].lat = pos.lat;
          tacticalState.manualWaypoints[idx].lng = pos.lng;
          redrawTacticalRoute();
          recalculateTacticalMetrics(false);
        });

        tacticalState.inlineLayers.waypointMarkers.push(marker);
      });
    }
  }

  // Rebuild waypoint markers on modal map
  if (tacticalState.modalMap) {
    tacticalState.modalLayers.waypointMarkers.forEach(m => m.remove());
    tacticalState.modalLayers.waypointMarkers = [];

    if (tacticalState.routingMode === 'manual') {
      tacticalState.manualWaypoints.forEach((wp, idx) => {
        const marker = L.marker([wp.lat, wp.lng], {
          icon: createWaypointDivIcon(idx + 1),
          draggable: true,
          zIndexOffset: 700
        }).addTo(tacticalState.modalMap);

        marker.on('drag', function(e) {
          const pos = e.target.getLatLng();
          tacticalState.manualWaypoints[idx].lat = pos.lat;
          tacticalState.manualWaypoints[idx].lng = pos.lng;
          redrawTacticalRoute();
          recalculateTacticalMetrics(false);
        });

        tacticalState.modalLayers.waypointMarkers.push(marker);
      });
    }
  }
}

// ── Manual Speed Calculation ──
function syncEtaFieldsFromTactical() {
  const etaLokasiEl = document.getElementById('eta_lokasi');
  if (etaLokasiEl && tacticalState.etaStr) {
    etaLokasiEl.value = tacticalState.etaStr;
  }
  const waktuBerangkatEl = document.getElementById('waktu_berangkat');
  const etaTibaEl = document.getElementById('eta_tiba');
  if (waktuBerangkatEl && waktuBerangkatEl.value && etaTibaEl) {
    try {
      const bDate = new Date(waktuBerangkatEl.value);
      if (!isNaN(bDate.getTime())) {
        const arrivalDate = new Date(bDate.getTime() + tacticalState.tacticalEtaMinutes * 60000);
        const y = arrivalDate.getFullYear();
        const m = padZero(arrivalDate.getMonth() + 1, 2);
        const d = padZero(arrivalDate.getDate(), 2);
        const hh = padZero(arrivalDate.getHours(), 2);
        const mm = padZero(arrivalDate.getMinutes(), 2);
        etaTibaEl.value = `${y}-${m}-${d}T${hh}:${mm}`;
      }
    } catch (e) {}
  }
  if (typeof updateLiveWa === 'function') {
    updateLiveWa();
  }
}

function handleManualSpeedInput(val) {
  const num = parseFloat(val);
  if (isNaN(num) || num <= 0) return;

  const isAutoLand = tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.mode === 'auto_land';
  if (isAutoLand) {
    // Keep sea vesselSpeedKnots untouched when editing dedicated land-only speed
    tacticalState.landSpeedKmh = (tacticalState.speedUnit === 'kmh') ? num : (num * 1.852);
    const landIn = document.getElementById('input_land_speed_kmh');
    if (landIn) landIn.value = (Math.round(tacticalState.landSpeedKmh * 10) / 10).toString();
  } else if (tacticalState.speedUnit === 'kmh') {
    tacticalState.vesselSpeedKnots = num / 1.852;
  } else {
    tacticalState.vesselSpeedKnots = num;
  }

  const speedKnotsHidden = document.getElementById('vessel_speed_knots');
  if (speedKnotsHidden) {
    speedKnotsHidden.value = (isAutoLand ? (tacticalState.landSpeedKmh / 1.852) : tacticalState.vesselSpeedKnots).toFixed(2);
  }

  recalculateTacticalMetrics(false);
  syncEtaFieldsFromTactical();
  updateAutoRouteControlsUi();
}

function handleSpeedUnitChange(unit) {
  const prevUnit = tacticalState.speedUnit;
  tacticalState.speedUnit = unit;
  const speedNumInput = document.getElementById('input_vessel_speed_num');
  if (!speedNumInput) return;

  const isAutoLand = tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.mode === 'auto_land';
  const baseKnots = isAutoLand ? (tacticalState.landSpeedKmh / 1.852) : tacticalState.vesselSpeedKnots;
  if (unit === 'kmh' && prevUnit === 'knots') {
    const kmh = isAutoLand ? tacticalState.landSpeedKmh : (baseKnots * 1.852);
    speedNumInput.value = (Math.round(kmh * 10) / 10).toString();
  } else if (unit === 'knots' && prevUnit === 'kmh') {
    speedNumInput.value = (Math.round(baseKnots * 10) / 10).toString();
  }

  recalculateTacticalMetrics(false);
  syncEtaFieldsFromTactical();
  updateAutoRouteControlsUi();
}

// ── Tactical Metrics Calculation (Distance, Radial, ETA) ──
function recalculateTacticalMetrics(autoApply = false) {
  const geo = getGeodesySSOT();

  // Build anchor sequence saved to GisRoutePoint: strictly 2-3 anchors for direct/auto, waypoints for manual
  let pts = [
    { lat: tacticalState.originLat, lng: tacticalState.originLng, label: tacticalState.originName }
  ];

  if (tacticalState.routingMode === 'manual') {
    tacticalState.manualWaypoints.forEach(w => pts.push(w));
    pts.push({ lat: tacticalState.lkpLat, lng: tacticalState.lkpLng, label: 'LKP' });
  } else if (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && Array.isArray(tacticalState.autoRoute.anchors) && tacticalState.autoRoute.anchors.length >= 2) {
    pts = tacticalState.autoRoute.anchors.map(a => ({ lat: Number(a.lat), lng: Number(a.lng), label: a.label || '' }));
  } else {
    pts.push({ lat: tacticalState.lkpLat, lng: tacticalState.lkpLng, label: 'LKP' });
  }

  // Compute exact distance along full decoded polyline (auto) or pts (direct/manual) using SSOT Geodesy
  const pathPts = (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && Array.isArray(tacticalState.autoRoute.decodedPoints) && tacticalState.autoRoute.decodedPoints.length >= 2)
    ? tacticalState.autoRoute.decodedPoints
    : pts;

  let totalKm = 0;
  let totalNm = 0;
  if (geo && typeof geo.calculateRouteMetrics === 'function') {
    const m = geo.calculateRouteMetrics(pathPts);
    totalKm = m.totalKmRaw;
    totalNm = m.totalNmRaw;
  } else {
    for (let i = 0; i < pathPts.length - 1; i++) {
      const leg = calculateDistanceAndBearing(pathPts[i].lat, pathPts[i].lng, pathPts[i + 1].lat, pathPts[i + 1].lng);
      totalKm += leg.km;
    }
    totalNm = totalKm / 1.852;
  }

  // Radial LKP selalu dihitung langsung dari Titik Awal (Origin Base) ke LKP (Standar Operasi SAR)
  const directLkp = calculateDistanceAndBearing(tacticalState.originLat, tacticalState.originLng, tacticalState.lkpLat, tacticalState.lkpLng);
  const departureRadial = Math.round(directLkp.bearing);

  // ETA & Per-Mode Breakdown Calculation (single speed, auto_land km/h, or Hybrid dual-speed via SSOT)
  const speedKnots = tacticalState.vesselSpeedKnots > 0 ? tacticalState.vesselSpeedKnots : 20.0;
  const landSpeedKmh = tacticalState.landSpeedKmh > 0 ? tacticalState.landSpeedKmh : 50.0;
  const isAutoLand = tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.mode === 'auto_land';
  const isAutoHybrid = tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.mode === 'auto_hybrid';

  let hybridBd = null;
  let totalMins = 0;
  let etaStr = '0 Menit';

  if (isAutoHybrid && tacticalState.autoRoute.meta) {
    tacticalState.autoRoute.meta.seaSpeedKnots = speedKnots;
    tacticalState.autoRoute.meta.landSpeedKmh = landSpeedKmh;
    if (geo && typeof geo.calculateHybridBreakdown === 'function') {
      hybridBd = geo.calculateHybridBreakdown(tacticalState.autoRoute.meta, null, speedKnots, landSpeedKmh);
    }
    if (hybridBd) {
      totalKm = hybridBd.totalKmRaw;
      totalNm = hybridBd.totalNmRaw;
      totalMins = hybridBd.totalEtaMins;
      etaStr = hybridBd.totalEtaStr;
      tacticalState.autoRoute.meta.seaNm = hybridBd.seaNm;
      tacticalState.autoRoute.meta.landEtaMins = hybridBd.landEtaMins;
      tacticalState.autoRoute.meta.seaEtaMins = hybridBd.seaEtaMins;
      tacticalState.autoRoute.meta.totalEtaMins = hybridBd.totalEtaMins;
    }
  }

  if (!hybridBd) {
    let etaMinutesFloat = isAutoLand
      ? (totalKm / landSpeedKmh) * 60
      : (totalNm / speedKnots) * 60;
    if (isAutoLand && tacticalState.autoRoute && tacticalState.autoRoute.meta) {
      tacticalState.autoRoute.meta.landKm = Math.round(totalKm * 100) / 100;
      tacticalState.autoRoute.meta.seaKm = 0;
      tacticalState.autoRoute.meta.landSpeedKmh = landSpeedKmh;
    } else if (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.meta) {
      tacticalState.autoRoute.meta.seaSpeedKnots = speedKnots;
      tacticalState.autoRoute.meta.landSpeedKmh = landSpeedKmh;
      if (geo && typeof geo.calculateRouteEtaMinutes === 'function') {
        etaMinutesFloat = geo.calculateRouteEtaMinutes(
          {
            route_meta: tacticalState.autoRoute.meta,
            totalKmRaw: totalKm,
            totalNmRaw: totalNm,
            vesselSpeedKnots: speedKnots
          },
          speedKnots,
          'knot'
        );
      }
    }
    totalMins = totalKm > 0 ? Math.max(1, Math.round(etaMinutesFloat)) : 0;
    if (geo && typeof geo.formatDurationIndo === 'function') {
      etaStr = geo.formatDurationIndo(totalMins);
    } else if (totalMins <= 0) {
      etaStr = '0 Menit';
    } else if (totalMins < 60) {
      etaStr = `${totalMins} Menit`;
    } else {
      const h = Math.floor(totalMins / 60);
      const m = totalMins % 60;
      etaStr = m > 0 ? `${h} Jam ${m} Menit` : `${h} Jam`;
    }
  }

  tacticalState.tacticalDistanceNm = totalNm;
  tacticalState.tacticalDistanceKm = totalKm;
  tacticalState.tacticalRadial = departureRadial;
  tacticalState.tacticalEtaMinutes = totalMins;
  tacticalState.etaStr = etaStr;

  const formJarakUnit = (document.getElementById('jarak_unit')?.value || 'NM').toUpperCase();
  const fmtSpeed = (v) => {
    const n = Math.round(Number(v) * 10) / 10;
    return Number.isInteger(n) ? String(n) : n.toFixed(1);
  };

  // Update Inline, Minimized Strip, Modal & Hybrid Breakdown Summary Elements (Seragam 2 Desimal SSOT)
  const distEl = document.getElementById('tactical-summary-dist');
  const kmEl = document.getElementById('tactical-summary-km');
  const radEl = document.getElementById('tactical-summary-radial');
  const etaEl = document.getElementById('tactical-summary-eta');
  const hybridBdEl = document.getElementById('hybrid-metrics-breakdown');
  const modalHybridBdEl = document.getElementById('map-modal-hybrid-breakdown');

  const stripDistEl = document.getElementById('strip-summary-dist');
  const stripEtaEl = document.getElementById('strip-summary-eta');
  const stripLkpEl = document.getElementById('strip-summary-lkp');

  const mDistEl = document.getElementById('map-modal-tactical-dist') || document.getElementById('modal-tactical-dist');
  const mKmEl = document.getElementById('map-modal-tactical-km') || document.getElementById('modal-tactical-km');
  const mRadEl = document.getElementById('map-modal-tactical-radial') || document.getElementById('modal-tactical-radial');
  const mEtaEl = document.getElementById('map-modal-tactical-eta') || document.getElementById('modal-tactical-eta');

  if (isAutoLand) {
    // Rute Darat saja: hanya KM tanpa keterangan NM
    const kmOnlyText = `${totalKm.toFixed(2)} KM`;
    if (distEl) distEl.textContent = kmOnlyText;
    if (kmEl) kmEl.textContent = '';
    if (stripDistEl) stripDistEl.textContent = kmOnlyText;
    if (mDistEl) mDistEl.textContent = kmOnlyText;
    if (mKmEl) mKmEl.textContent = '';
    if (hybridBdEl) {
      hybridBdEl.innerHTML = '';
      hybridBdEl.classList.add('hidden');
    }
    if (modalHybridBdEl) {
      modalHybridBdEl.textContent = '';
      modalHybridBdEl.classList.add('hidden');
    }
  } else if (hybridBd) {
    // Mode Hybrid: urutkan Total sesuai satuan yang dipilih di form (KM vs NM) + rincian per moda
    const primaryTotal = formJarakUnit === 'KM' ? `${totalKm.toFixed(2)} KM` : `${totalNm.toFixed(2)} NM`;
    const secondaryTotal = formJarakUnit === 'KM' ? `(${totalNm.toFixed(2)} NM)` : `(${totalKm.toFixed(2)} KM)`;
    if (distEl) distEl.textContent = primaryTotal;
    if (kmEl) kmEl.textContent = secondaryTotal;
    if (stripDistEl) stripDistEl.textContent = `${primaryTotal} ${secondaryTotal}`;
    if (mDistEl) mDistEl.textContent = primaryTotal;
    if (mKmEl) mKmEl.textContent = secondaryTotal;

    if (hybridBdEl) {
      hybridBdEl.innerHTML = `
        <div class="flex items-center justify-between gap-2">
          <span>Darat: <strong class="text-orange-600 dark:text-orange-400">${hybridBd.landKm.toFixed(2)} KM</strong> (@ ${escapeHtml(fmtSpeed(hybridBd.landSpeedKmh))} km/jam)</span>
          <span class="text-emerald-600 dark:text-emerald-400 font-semibold">ETA ${escapeHtml(hybridBd.landEtaStr)}</span>
        </div>
        <div class="flex items-center justify-between gap-2">
          <span>Laut: <strong class="text-sky-600 dark:text-sky-400">${hybridBd.seaNm.toFixed(2)} NM</strong> (@ ${escapeHtml(fmtSpeed(hybridBd.seaSpeedKnots))} Knot)</span>
          <span class="text-emerald-600 dark:text-emerald-400 font-semibold">ETA ${escapeHtml(hybridBd.seaEtaStr)}</span>
        </div>
      `;
      hybridBdEl.classList.remove('hidden');
    }
    if (modalHybridBdEl) {
      modalHybridBdEl.textContent = `Darat ${hybridBd.landKm.toFixed(2)} KM (${hybridBd.landEtaStr}) + Laut ${hybridBd.seaNm.toFixed(2)} NM (${hybridBd.seaEtaStr})`;
      modalHybridBdEl.classList.remove('hidden');
    }
  } else {
    if (distEl) distEl.textContent = `${totalNm.toFixed(2)} NM`;
    if (kmEl) kmEl.textContent = `(${totalKm.toFixed(2)} KM)`;
    if (stripDistEl) stripDistEl.textContent = `${totalNm.toFixed(2)} NM (${totalKm.toFixed(2)} KM)`;
    if (mDistEl) mDistEl.textContent = `${totalNm.toFixed(2)} NM`;
    if (mKmEl) mKmEl.textContent = `(${totalKm.toFixed(2)} KM)`;
    if (hybridBdEl) {
      hybridBdEl.innerHTML = '';
      hybridBdEl.classList.add('hidden');
    }
    if (modalHybridBdEl) {
      modalHybridBdEl.textContent = '';
      modalHybridBdEl.classList.add('hidden');
    }
  }

  if (radEl) radEl.textContent = `${departureRadial.toString().padStart(3, '0')}°`;
  if (etaEl) etaEl.textContent = etaStr;
  if (stripEtaEl) stripEtaEl.textContent = etaStr;
  if (stripLkpEl) {
    const formattedCoord = document.getElementById('koordinat')?.value || document.getElementById('dms_preview_text')?.textContent;
    if (formattedCoord && formattedCoord.trim()) {
      stripLkpEl.textContent = formattedCoord.trim();
    } else {
      stripLkpEl.textContent = `${tacticalState.lkpLat.toFixed(5)}, ${tacticalState.lkpLng.toFixed(5)}`;
    }
  }
  if (mRadEl) mRadEl.textContent = `${departureRadial.toString().padStart(3, '0')}°`;
  if (mEtaEl) mEtaEl.textContent = etaStr;

  // Update Origin Feedback text
  const fbEl = document.getElementById('origin_calc_feedback');
  if (fbEl) {
    const routeTypeStr = tacticalState.routingMode === 'manual'
      ? `Jalur Navigasi (${tacticalState.manualWaypoints.length} WP)`
      : (tacticalState.routingMode === 'auto'
        ? (tacticalState.autoRoute?.modeLabel || 'Jalur Otomatis')
        : 'Garis Lurus');
    const radStr = departureRadial.toString().padStart(3, '0');
    if (isAutoLand) {
      fbEl.innerHTML = `Dari <strong>${escapeHtml(tacticalState.originName)}</strong> ke LKP [${escapeHtml(routeTypeStr)}]: <strong>${totalKm.toFixed(2)} KM</strong>, Radial <strong>${radStr}°</strong>`;
    } else if (hybridBd) {
      const primTot = formJarakUnit === 'KM' ? `${totalKm.toFixed(2)} KM (${totalNm.toFixed(2)} NM)` : `${totalNm.toFixed(2)} NM (${totalKm.toFixed(2)} KM)`;
      fbEl.innerHTML = `Dari <strong>${escapeHtml(tacticalState.originName)}</strong> ke LKP [${escapeHtml(routeTypeStr)}]: Darat <strong>${hybridBd.landKm.toFixed(2)} KM</strong> + Laut <strong>${hybridBd.seaNm.toFixed(2)} NM</strong> • Total <strong>${primTot}</strong>, Radial <strong>${radStr}°</strong>`;
    } else {
      fbEl.innerHTML = `Dari <strong>${escapeHtml(tacticalState.originName)}</strong> ke LKP [${escapeHtml(routeTypeStr)}]: <strong>${totalNm.toFixed(2)} NM</strong> (${totalKm.toFixed(2)} KM), Radial <strong>${radStr}°</strong>`;
    }
  }

  // Update Hidden Inputs for GIS & Backend Sync (Compact: 2-3 anchors + encoded polyline)
  const manualRouteHidden = document.getElementById('manual_route_json');
  if (manualRouteHidden) {
    manualRouteHidden.value = JSON.stringify(pts);
  }
  const routeGeomHidden = document.getElementById('route_geometry');
  const routeMetaHidden = document.getElementById('route_meta_json');
  if (tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.encodedPolyline) {
    if (routeGeomHidden) routeGeomHidden.value = tacticalState.autoRoute.encodedPolyline;
    if (routeMetaHidden) routeMetaHidden.value = tacticalState.autoRoute.meta ? JSON.stringify(tacticalState.autoRoute.meta) : '';
  } else {
    if (routeGeomHidden) routeGeomHidden.value = '';
    if (routeMetaHidden) routeMetaHidden.value = '';
  }

  const speedHidden = document.getElementById('vessel_speed_knots');
  if (speedHidden) {
    speedHidden.value = (isAutoLand ? (landSpeedKmh / 1.852) : speedKnots).toFixed(2);
  }

  const oLatIn = document.getElementById('origin_lat');
  const oLngIn = document.getElementById('origin_lng');
  const oNameIn = document.getElementById('origin_name');
  if (oLatIn) oLatIn.value = tacticalState.originLat;
  if (oLngIn) oLngIn.value = tacticalState.originLng;
  if (oNameIn) oNameIn.value = tacticalState.originName;

  if (autoApply) {
    applyTacticalRouteToFormSilent();
  }
}

function syncManualRouteToJson() {
  recalculateTacticalMetrics(false);
}
window.syncManualRouteToJson = syncManualRouteToJson;

function applyTacticalRouteToFormSilent() {
  applyTacticalRouteCore(true);
}

// ── Apply Calculated Tactical Values into Form Fields ──
function applyTacticalRouteToForm() {
  applyTacticalRouteCore(false);
}

function applyTacticalRouteCore(silentToast) {
  tacticalState.jarakManuallyEdited = false;
  const isAutoLand = tacticalState.routingMode === 'auto' && tacticalState.autoRoute && tacticalState.autoRoute.mode === 'auto_land';
  const jarakUnitEl = document.getElementById('jarak_unit');
  if (isAutoLand && jarakUnitEl) {
    jarakUnitEl.value = 'KM';
  }
  const jarakUnit = (jarakUnitEl?.value || 'NM').toUpperCase();
  currentJarakUnit = jarakUnit;
  const jarakAngkaEl = document.getElementById('jarak_angka');
  const radialAngkaEl = document.getElementById('radial_angka');
  const etaLokasiEl = document.getElementById('eta_lokasi');

  if (jarakAngkaEl) {
    jarakAngkaEl.value = (jarakUnit === 'KM' ? tacticalState.tacticalDistanceKm : tacticalState.tacticalDistanceNm).toFixed(2);
  }
  if (radialAngkaEl) {
    radialAngkaEl.value = tacticalState.tacticalRadial.toString().padStart(3, '0');
  }
  if (etaLokasiEl) {
    etaLokasiEl.value = tacticalState.etaStr;
  }

  // Auto-calculate eta_tiba datetime if waktu_berangkat is filled
  const waktuBerangkatEl = document.getElementById('waktu_berangkat');
  const etaTibaEl = document.getElementById('eta_tiba');
  if (waktuBerangkatEl && waktuBerangkatEl.value && etaTibaEl) {
    try {
      const bDate = new Date(waktuBerangkatEl.value);
      if (!isNaN(bDate.getTime())) {
        const arrivalDate = new Date(bDate.getTime() + tacticalState.tacticalEtaMinutes * 60000);
        const y = arrivalDate.getFullYear();
        const m = padZero(arrivalDate.getMonth() + 1, 2);
        const d = padZero(arrivalDate.getDate(), 2);
        const hh = padZero(arrivalDate.getHours(), 2);
        const mm = padZero(arrivalDate.getMinutes(), 2);
        etaTibaEl.value = `${y}-${m}-${d}T${hh}:${mm}`;
      }
    } catch (e) {}
  }

  syncJarakDanRadial();

  if (typeof updateLiveWa === 'function') {
    updateLiveWa();
  }

  if (!silentToast && typeof showToast === 'function') {
    const distToast = isAutoLand
      ? `${tacticalState.tacticalDistanceKm.toFixed(2)} KM`
      : `${tacticalState.tacticalDistanceNm.toFixed(2)} NM / ${tacticalState.tacticalDistanceKm.toFixed(2)} KM`;
    showToast(`Hasil plotting rute (${distToast}, ETA ${tacticalState.etaStr}) diterapkan ke formulir!`, 'success');
  }
}

// ── Recenter / Pan Map Helpers ──
function centerMapOnLkp(isModal = false) {
  const targetMap = isModal ? tacticalState.modalMap : tacticalState.inlineMap;
  if (targetMap && !isNaN(tacticalState.lkpLat) && !isNaN(tacticalState.lkpLng)) {
    targetMap.flyTo([tacticalState.lkpLat, tacticalState.lkpLng], 12, { duration: 1 });
  }
}

function centerMapOnOrigin(isModal = false) {
  const targetMap = isModal ? tacticalState.modalMap : tacticalState.inlineMap;
  if (targetMap && !isNaN(tacticalState.originLat) && !isNaN(tacticalState.originLng)) {
    targetMap.flyTo([tacticalState.originLat, tacticalState.originLng], 12, { duration: 1 });
  }
}

// ── Fullscreen Map Modal Initializer & Handlers ──
function openFullscreenMapModal() {
  openModal('modal-fullscreen-map');

  setTimeout(function() {
    if (!tacticalState.modalMap) {
      tacticalState.modalMap = L.map('lkp_modal_map', {
        center: [tacticalState.lkpLat, tacticalState.lkpLng],
        zoom: 10,
        minZoom: 4,
        maxZoom: 22,
        zoomSnap: 0.5,
        zoomDelta: 0.5,
        zoomControl: true
      });

      tacticalState.modalLayers.masterBasesLayer = typeof L.layerGroup === 'function'
        ? L.layerGroup().addTo(tacticalState.modalMap)
        : null;
      const modalOverlays = tacticalState.modalLayers.masterBasesLayer
        ? { 'Pangkalan & Dermaga SAR': tacticalState.modalLayers.masterBasesLayer }
        : null;
      addStandardTileLayers(tacticalState.modalMap, modalOverlays);
      renderMasterBasesOnLayer(tacticalState.modalLayers.masterBasesLayer);

      tacticalState.modalLayers.originMarker = L.marker([tacticalState.originLat, tacticalState.originLng], {
        icon: createOriginDivIcon(tacticalState.originName, tacticalState.originIconUrl, tacticalState.originPointType, tacticalState.originCategory),
        zIndexOffset: 500
      }).addTo(tacticalState.modalMap);

      tacticalState.modalLayers.lkpMarker = L.marker([tacticalState.lkpLat, tacticalState.lkpLng], {
        icon: createLkpDivIcon(),
        draggable: true,
        zIndexOffset: 1000
      }).addTo(tacticalState.modalMap);

      tacticalState.modalLayers.routeLine = L.polyline([], {
        color: '#ea580c',
        weight: 4,
        opacity: 0.95,
        dashArray: '8, 8',
        lineJoin: 'round'
      }).addTo(tacticalState.modalMap);

      tacticalState.modalLayers.routeSeaLine = L.polyline([], {
        color: '#0284c7',
        weight: 3.5,
        opacity: 0.95,
        dashArray: '8, 6',
        lineJoin: 'round'
      }).addTo(tacticalState.modalMap);

      tacticalState.modalLayers.lkpMarker.on('drag', function(e) {
        const pos = e.target.getLatLng();
        onLkpMarkerDragged(pos.lat, pos.lng);
        if (tacticalState.inlineLayers.lkpMarker) {
          tacticalState.inlineLayers.lkpMarker.setLatLng(pos);
        }
      });

      tacticalState.modalLayers.lkpMarker.on('dragend', function(e) {
        const pos = e.target.getLatLng();
        onLkpMarkerDragged(pos.lat, pos.lng, true);
      });

      tacticalState.modalMap.on('click', function(e) {
        if (tacticalState.routingMode === 'manual') {
          addManualWaypoint(e.latlng);
        } else {
          tacticalState.modalLayers.lkpMarker.setLatLng(e.latlng);
          if (tacticalState.inlineLayers.lkpMarker) {
            tacticalState.inlineLayers.lkpMarker.setLatLng(e.latlng);
          }
          onLkpMarkerDragged(e.latlng.lat, e.latlng.lng, true);
        }
      });
    }

    tacticalState.modalMap.invalidateSize();
    redrawTacticalRoute();
    fitMapToBounds(tacticalState.modalMap);
  }, 100);
}

function closeFullscreenMapModal() {
  closeModal('modal-fullscreen-map');
  if (typeof window.ensureBodyScrollUnlocked === 'function') {
    window.ensureBodyScrollUnlocked();
  }
  setTimeout(function() {
    if (tacticalState.inlineMap) {
      tacticalState.inlineMap.invalidateSize();
      redrawTacticalRoute();
    }
    if (typeof window.ensureBodyScrollUnlocked === 'function') {
      window.ensureBodyScrollUnlocked();
    }
  }, 100);
}

function applyAndCloseFullscreenMapModal() {
  applyTacticalRouteToForm();
  closeFullscreenMapModal();
  if (typeof window.ensureBodyScrollUnlocked === 'function') {
    window.ensureBodyScrollUnlocked();
  }
}

// ── Backward Compatibility Wrapper ──
function calculateDistanceAndRadial(autoApply = true, skipAutoFetch = false) {
  readOriginBaseFromSelect();
  if (autoApply) {
    tacticalState.jarakManuallyEdited = false;
  }
  const icon = createOriginDivIcon(tacticalState.originName, tacticalState.originIconUrl, tacticalState.originPointType, tacticalState.originCategory);
  if (tacticalState.inlineLayers.originMarker) {
    tacticalState.inlineLayers.originMarker.setLatLng([tacticalState.originLat, tacticalState.originLng]);
    tacticalState.inlineLayers.originMarker.setIcon(icon);
  }
  if (tacticalState.modalLayers.originMarker) {
    tacticalState.modalLayers.originMarker.setLatLng([tacticalState.originLat, tacticalState.originLng]);
    tacticalState.modalLayers.originMarker.setIcon(icon);
  }
  refreshMasterBasesLayers();
  if (tacticalState.routingMode === 'auto' && !skipAutoFetch) {
    requestAutoRoute({ forceApply: false, autoApply: autoApply, immediate: true });
    return;
  }
  redrawTacticalRoute();
  recalculateTacticalMetrics(autoApply);
}

// Jenis Kejadian: dropdown baku + "Lainnya…" (teks bebas). Yang terkirim tetap input name="jenis_kejadian".
function syncJenisKejadian(fromSelect = true) {
  const sel = document.getElementById('jenis_kejadian_select');
  const input = document.getElementById('jenis_kejadian');
  if (!sel || !input) return;
  const lainnya = sel.value === '__LAINNYA__';
  document.getElementById('jenis_kejadian_lainnya_wrap')?.classList.toggle('hidden', !lainnya);
  if (fromSelect) {
    input.value = lainnya ? '' : sel.value;
    if (lainnya) input.focus();
  }
  if (typeof updateWaPreview === 'function') updateWaPreview();
}

function setJenisKejadian(val) {
  const sel = document.getElementById('jenis_kejadian_select');
  const input = document.getElementById('jenis_kejadian');
  if (!sel || !input) return;
  const v = String(val || '').trim();
  sel.value = v === '' ? '' : (Array.from(sel.options).some((o) => o.value === v && v !== '__LAINNYA__') ? v : '__LAINNYA__');
  input.value = v;
  syncJenisKejadian(false);
}

function handleOriginBaseChange() {
  tacticalState.autoTransitionId = '';
  calculateDistanceAndRadial(true);
}

function matchTeamToOriginBase(teamName) {
  if (!teamName) return;
  const tn = teamName.toLowerCase();
  const originSelect = document.getElementById('origin_base_select');
  if (!originSelect) return;

  let matchedIndex = -1;
  for (let i = 0; i < originSelect.options.length; i++) {
    const text = originSelect.options[i].textContent.toLowerCase();
    if (tn.includes('kolaka utara') && text.includes('kolaka utara')) { matchedIndex = i; break; }
    if (tn.includes('kolaka') && !tn.includes('utara') && text.includes('kolaka')) { matchedIndex = i; break; }
    if ((tn.includes('bau') || tn.includes('baubau')) && text.includes('bau')) { matchedIndex = i; break; }
    if (tn.includes('wakatobi') && text.includes('wakatobi')) { matchedIndex = i; break; }
    if (tn.includes('konawe utara') && text.includes('konawe utara')) { matchedIndex = i; break; }
    if (tn.includes('muna') && text.includes('muna')) { matchedIndex = i; break; }
    if ((tn.includes('dermaga') || tn.includes('pacitan') || tn.includes('rb 210') || tn.includes('rb 307') || tn.includes('kapal')) && text.includes('dermaga')) { matchedIndex = i; break; }
    if ((tn.includes('kendari') || tn.includes('kansar') || tn.includes('smc')) && (text.includes('kantor sar kendari') || text.includes('kansar'))) { matchedIndex = i; break; }
  }

  if (matchedIndex !== -1) {
    originSelect.selectedIndex = matchedIndex;
    calculateDistanceAndRadial(true);
  }
}

// ── Auto-Convert Distance Value when Unit Changes (NM <-> KM) ──
let currentJarakUnit = (document.getElementById('jarak_unit')?.value || 'NM').toUpperCase();

function handleJarakUnitChange(newUnit) {
  const inputEl = document.getElementById('jarak_angka');
  const unitNormalized = (newUnit || 'NM').toUpperCase();

  if (inputEl && inputEl.value !== '') {
    const val = parseFloat(inputEl.value);
    if (!isNaN(val) && val > 0) {
      if (!tacticalState.jarakManuallyEdited && tacticalState.tacticalDistanceKm > 0) {
        // Use exact unrounded SSOT distance to prevent NM <-> KM toggle rounding drift
        inputEl.value = (unitNormalized === 'KM' ? tacticalState.tacticalDistanceKm : tacticalState.tacticalDistanceNm).toFixed(2);
      } else if (unitNormalized === 'KM' && currentJarakUnit === 'NM') {
        // NM ke KM: dikalikan 1.852 (2 desimal konsisten)
        const converted = Math.round(val * 1.852 * 100) / 100;
        inputEl.value = converted.toFixed(2);
      } else if (unitNormalized === 'NM' && currentJarakUnit === 'KM') {
        // KM ke NM: dibagi 1.852 (2 desimal konsisten)
        const converted = Math.round((val / 1.852) * 100) / 100;
        inputEl.value = converted.toFixed(2);
      }
    }
  }
  currentJarakUnit = unitNormalized;
  recalculateTacticalMetrics(false);
  syncJarakDanRadial();
}
window.handleJarakUnitChange = handleJarakUnitChange;

function syncJarakDanRadial() {
  const numJarak = document.getElementById('jarak_angka')?.value?.trim();
  const unitJarak = document.getElementById('jarak_unit')?.value || 'NM';
  const hiddenJarak = document.getElementById('jarak');
  if (hiddenJarak) {
    hiddenJarak.value = numJarak ? `${numJarak} ${unitJarak}` : '';
  }

  const numRadial = document.getElementById('radial_angka')?.value?.trim();
  const hiddenRadial = document.getElementById('radial');
  if (hiddenRadial) {
    hiddenRadial.value = numRadial ? `${numRadial}°` : '';
  }

  if (typeof updateLiveWa === 'function') {
    updateLiveWa();
  }
}

let pobIsManuallyEdited = false;

// Dynamic Victims
function addKorbanRow() {
  const tbody = document.getElementById('korban-body');
  const count = tbody.querySelectorAll('.korban-row').length;
  const num = count + 1;

  const tr = document.createElement('tr');
  tr.className = 'korban-row';
  tr.innerHTML = `
    <td class="row-num py-3 px-2 text-center font-mono font-bold text-slate-400">${num}</td>
    <td class="py-3 px-3">
      <input type="hidden" name="korban[${count}][id_korban]" value="" />
      <input type="text" name="korban[${count}][nama_korban]" required placeholder="Nama korban..." class="control control-sm w-full font-semibold" />
    </td>
    <td class="py-3 px-3">
      <input type="text" name="korban[${count}][umur]" placeholder="Contoh: 28 Thn" class="control control-sm w-full" />
    </td>
    <td class="py-3 px-3">
      <select name="korban[${count}][jk]" class="control control-sm w-full">
        <option value="Laki-laki">Laki-laki</option>
        <option value="Perempuan">Perempuan</option>
      </select>
    </td>
    <td class="py-2.5 px-3">
      <select name="korban[${count}][status_korban]" class="control control-sm w-full font-semibold">
        <option value="DP" selected>Dalam Pencarian (DP)</option>
        <option value="S">Selamat (S)</option>
        <option value="MD">Meninggal Dunia (MD)</option>
        <option value="H">Hilang / Nihil (H)</option>
      </select>
    </td>
    <td class="py-3 px-3">
      <input type="text" name="korban[${count}][alamat]" placeholder="Alamat domisili..." class="control control-sm w-full" />
    </td>
    <td class="py-3 px-2 text-center">
      <button type="button" onclick="removeKorbanRow(this)" class="p-1.5 rounded-lg text-red-500 hover:bg-red-500/10 transition cursor-pointer" title="Hapus Korban">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </td>
  `;
  tbody.appendChild(tr);

  // Update total POB input only if not manually overridden with a higher custom number
  const pobInput = document.getElementById('jumlah_pob');
  if (pobInput) {
    const currentPob = parseInt(pobInput.value, 10) || 0;
    if (!pobIsManuallyEdited || currentPob < num) {
      pobInput.value = Math.max(currentPob, num);
    }
  }

  if (typeof updateWaPreview === 'function') {
    updateWaPreview();
  }
}

function removeKorbanRow(btn) {
  const tbody = document.getElementById('korban-body');
  const rows = tbody.querySelectorAll('.korban-row');
  if (rows.length <= 1) {
    if (typeof showToast === 'function') showToast('Minimal harus ada 1 data korban atau POB', 'warning');
    return;
  }
  btn.closest('.korban-row').remove();
  
  // Re-number
  const remRows = tbody.querySelectorAll('.korban-row');
  remRows.forEach((r, idx) => {
    r.querySelector('.row-num').textContent = idx + 1;
    r.querySelectorAll('input, select').forEach(el => {
      if (el.name) el.name = el.name.replace(/\[\d+\]/, `[${idx}]`);
    });
  });

  const pobInput = document.getElementById('jumlah_pob');
  if (pobInput && !pobIsManuallyEdited) {
    pobInput.value = remRows.length;
  }

  if (typeof updateWaPreview === 'function') {
    updateWaPreview();
  }
}

// Modal Helper Delegation (Unified with app.js central modal engine)
function openModal(id) {
  if (typeof window.openModal === 'function' && window.openModal !== openModal) {
    return window.openModal(id);
  }
  const m = typeof id === 'string' ? document.getElementById(id) : id;
  if (!m) return;
  m.__prevActiveElement = document.activeElement;
  m.classList.remove('hidden');
  m.classList.add('open');
  m.style.display = 'flex';
  document.body.style.overflow = 'hidden';
}

function closeModal(id) {
  if (typeof window.closeModal === 'function' && window.closeModal !== closeModal) {
    return window.closeModal(id);
  }
  const m = typeof id === 'string' ? document.getElementById(id) : id;
  if (!m) return;
  m.classList.remove('open');
  m.classList.add('hidden');
  m.style.display = 'none';

  if (typeof window.ensureBodyScrollUnlocked === 'function') {
    window.ensureBodyScrollUnlocked();
  } else {
    document.body.style.overflow = '';
  }
}
window.openModal = openModal;
window.closeModal = closeModal;

// Pratinjau WA diambil dari server (generator yang sama dengan saat simpan)
let waPreviewSeq = 0;
async function previewWhatsApp() {
  const form = document.getElementById('form-inisiasi-ops');
  const waEl = document.getElementById('wa-preview-text');
  if (!form || !waEl) return;
  // Samakan dengan sinkronisasi saat submit agar pratinjau = naskah yang tersimpan
  if (typeof syncUnsurFields === 'function') syncUnsurFields();
  if (typeof syncAlutFields === 'function') syncAlutFields();
  const seq = ++waPreviewSeq;
  openModal('modal-wa-preview');
  try {
    const text = await window.QrSarUtils.fetchWaPreview(form, 'laporan_awal');
    if (seq === waPreviewSeq) waEl.textContent = text;
  } catch (err) {
    if (seq === waPreviewSeq) waEl.textContent = err.message;
  }
}

function updateWaPreview() {
  const modal = document.getElementById('modal-wa-preview');
  if (modal && !modal.classList.contains('hidden') && modal.style.display !== 'none') {
    previewWhatsApp();
  }
}
window.updateWaPreview = updateWaPreview;
window.updateLiveWa = updateWaPreview;

function copyWaText() {
  const txt = document.getElementById('wa-preview-text')?.textContent || '';
  if (typeof copyToClipboard === 'function') {
    copyToClipboard(txt, 'Naskah Laporan Awal WhatsApp Berhasil Disalin!');
  } else {
    navigator.clipboard.writeText(txt).then(() => {
      if (typeof showToast === 'function') showToast('Naskah WhatsApp Berhasil Disalin!', 'success');
    });
  }
}

// AI Kronologi Modal Handler
function openAiKronologiModal() {
  const current = document.getElementById('kronologi')?.value || '';
  const draftInputEl = document.getElementById('ai-draft-input');
  if (draftInputEl && !draftInputEl.value.trim() && current.trim()) {
    draftInputEl.value = current;
  }
  openModal('modal-ai-kronologi');
}

// Helper to gather rich form context for AI (5W+1H termasuk data korban lengkap)
function getAiKronologiFormContext() {
  const namaOps = document.getElementById('nama_operasi')?.value.trim() || '';
  const lokasi = document.getElementById('lokasi_kejadian')?.value.trim() || '';
  const waktu = document.getElementById('waktu_kejadian')?.value.trim() || '';
  const namaPelapor = document.getElementById('nama_pelapor')?.value.trim() || '';
  const hubPelapor = document.getElementById('hubungan_pelapor')?.value.trim() || '';
  const pelapor = namaPelapor ? (namaPelapor + (hubPelapor ? ' (' + hubPelapor + ')' : '')) : '';
  const waktuLapor = document.getElementById('waktu_lapor')?.value || '';
  const jumlahPob = document.getElementById('jumlah_pob')?.value.trim() || '';

  // Jenis kejadian: ambil dari select (kecuali opsi "lainnya") atau input teks manual.
  const jenisSelect = document.getElementById('jenis_kejadian_select');
  const jenisInput = document.getElementById('jenis_kejadian');
  let jenisKejadian = '';
  if (jenisSelect && jenisSelect.value && jenisSelect.value !== '__LAINNYA__') {
    const opt = jenisSelect.selectedOptions && jenisSelect.selectedOptions[0];
    jenisKejadian = ((opt ? opt.textContent : jenisSelect.value) || '').trim();
  }
  if (!jenisKejadian && jenisInput) jenisKejadian = jenisInput.value.trim();

  // Data korban lengkap: nama, umur, jenis kelamin, status, alamat (dari baris tabel korban).
  const korbanRows = document.querySelectorAll('.korban-row');
  const korbanDetail = [];
  const korbanArr = [];
  korbanRows.forEach(r => {
    const kName = r.querySelector('input[name*="[nama_korban]"]')?.value.trim();
    if (!kName || kName === '-') return;
    const kUmurRaw = r.querySelector('input[name*="[umur]"]')?.value.trim() || '';
    const kUmur = kUmurRaw && kUmurRaw !== '-' ? kUmurRaw : '';
    const jkSel = r.querySelector('select[name*="[jk]"]');
    const statusSel = r.querySelector('select[name*="[status_korban]"]');
    const kAlamatRaw = r.querySelector('input[name*="[alamat]"]')?.value.trim() || '';
    const kAlamat = kAlamatRaw && kAlamatRaw !== '-' ? kAlamatRaw : '';
    const jkOpt = jkSel && jkSel.selectedOptions ? jkSel.selectedOptions[0] : null;
    const stOpt = statusSel && statusSel.selectedOptions ? statusSel.selectedOptions[0] : null;
    const jk = jkSel ? ((jkOpt ? jkOpt.textContent : jkSel.value) || '').trim() : '';
    const status = statusSel ? ((stOpt ? stOpt.textContent : statusSel.value) || '').trim() : '';
    const detail = {
      nama: kName,
      umur: kUmur,
      jk: jk && jk !== '-' ? jk : '',
      status: status && status !== '-' ? status : '',
      alamat: kAlamat
    };
    korbanDetail.push(detail);
    const ringkas = [
      kName,
      kUmur ? kUmur + (/tahun|thn/i.test(kUmur) ? '' : ' thn') : '',
      detail.jk,
      detail.status,
      kAlamat
    ].filter(Boolean).join(', ');
    korbanArr.push(ringkas);
  });

  return {
    namaOperasi: namaOps,
    jenisKejadian,
    lokasi,
    waktuKejadian: waktu,
    pelapor,
    waktuLapor,
    jumlahPob,
    korbanInfo: korbanArr.length > 0 ? korbanArr.join('; ') : '',
    korbanDetail
  };
}

// 1-Click Quick AI Draft directly into form #kronologi
async function quickDraftAiKronologi(btn) {
  const kronologiEl = document.getElementById('kronologi');
  const existingKronologi = kronologiEl ? kronologiEl.value.trim() : '';
  const ctx = getAiKronologiFormContext();

  let draftInput = existingKronologi;
  if (!draftInput) {
    const rincian = [];
    if (ctx.jenisKejadian) rincian.push(ctx.jenisKejadian);
    if (ctx.lokasi) rincian.push('lokasi ' + ctx.lokasi);
    if (ctx.jumlahPob) rincian.push('POB ' + ctx.jumlahPob + ' orang');
    if (ctx.korbanInfo) rincian.push('korban ' + ctx.korbanInfo);
    if (rincian.length) {
      draftInput = 'Terjadi ' + rincian.join('; ') + '.';
    } else if (ctx.namaOperasi) {
      draftInput = 'Terjadi musibah pada operasi ' + ctx.namaOperasi + ' yang memerlukan pertolongan SAR segera.';
    } else {
      draftInput = 'Korban dilaporkan mengalami musibah saat beraktivitas dan memerlukan pertolongan SAR segera.';
    }
  }

  const originalContent = btn ? btn.innerHTML : '';
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = `<svg class="animate-spin w-3.5 h-3.5 inline mr-1 text-purple-600 dark:text-purple-300" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> <span>Menyusun AI...</span>`;
  }

  if (typeof showToast === 'function') showToast('Menyusun draf kronologi resmi dengan Asisten AI...', 'info');

  const csrfToken = document.querySelector('input[name="csrf_token"]')?.value || window.CSRF_TOKEN || '';

  try {
    const res = await fetch((window.BASE_URL || '') + '/api/index.php?path=/ai/draft-kronologi', {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken
      },
      body: JSON.stringify({
        csrf_token: csrfToken,
        draftInput,
        ...ctx
      })
    });
    const json = await res.json();
    if (json.success && json.text) {
      if (kronologiEl) {
        kronologiEl.value = json.text;
        kronologiEl.classList.add('ring-4', 'ring-purple-500/50', 'transition-all');
        setTimeout(() => {
          kronologiEl.classList.remove('ring-4', 'ring-purple-500/50');
        }, 2000);
      }
      const engineTag = json.provider_label && json.model ? ` (${json.provider_label} / ${json.model}${json.used_fallback ? ' • cadangan' : ''})` : '';
      if (typeof showToast === 'function') showToast(`Draf kronologi resmi berhasil disusun${engineTag}.`, 'success');
    } else {
      if (typeof showToast === 'function') showToast(json.error || 'Gagal memproses draf AI', 'error');
    }
  } catch (err) {
    console.error('quickDraftAiKronologi error:', err);
    if (typeof showToast === 'function') showToast('Terjadi kesalahan jaringan AI', 'error');
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = originalContent;
    }
  }
}

// Generate narrative inside Modal (Asisten AI Kronologi)
async function generateAiKronologi() {
  const draftInput = document.getElementById('ai-draft-input')?.value.trim() || '';

  if (!draftInput) {
    if (typeof showToast === 'function') showToast('Silakan tuliskan cerita atau laporan mentah terlebih dahulu untuk disusun ulang oleh Asisten AI', 'warning');
    document.getElementById('ai-draft-input')?.focus();
    return;
  }

  const btn = document.getElementById('btn-generate-ai');
  const originalHtml = btn ? btn.innerHTML : '';
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = `<svg class="animate-spin w-3.5 h-3.5 inline mr-1 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> <span>Menyusun Ulang Narasi...</span>`;
  }

  if (typeof showToast === 'function') showToast('Asisten AI sedang menyusun ulang laporan mentah...', 'info');

  const csrfToken = document.querySelector('input[name="csrf_token"]')?.value || window.CSRF_TOKEN || '';

  try {
    const res = await fetch((window.BASE_URL || '') + '/api/index.php?path=/ai/refine-kronologi', {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken
      },
      body: JSON.stringify({
        csrf_token: csrfToken,
        rawDraft: draftInput,
        mode: 'refine_raw',
        ...getAiKronologiFormContext()
      })
    });
    const json = await res.json();
    if (json.success && json.text) {
      document.getElementById('ai-result-output').value = json.text;
      const engineTag = json.provider_label && json.model ? ` (${json.provider_label} / ${json.model}${json.used_fallback ? ' • cadangan' : ''})` : '';
      if (typeof showToast === 'function') showToast(`Laporan mentah berhasil disusun ulang menjadi narasi resmi${engineTag}.`, 'success');
    } else {
      if (typeof showToast === 'function') showToast(json.error || 'Gagal menyusun narasi AI', 'error');
    }
  } catch (err) {
    console.error('generateAiKronologi error:', err);
    if (typeof showToast === 'function') showToast('Terjadi kesalahan jaringan AI', 'error');
  } finally {
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = originalHtml;
    }
  }
}

function applyAiKronologi() {
  const result = document.getElementById('ai-result-output')?.value.trim() || '';
  if (!result) {
    if (typeof showToast === 'function') showToast('Belum ada narasi yang dihasilkan', 'warning');
    return;
  }
  const kronologiEl = document.getElementById('kronologi');
  if (kronologiEl) {
    kronologiEl.value = result;
    kronologiEl.classList.add('ring-4', 'ring-purple-500/50', 'transition-all');
    setTimeout(() => {
      kronologiEl.classList.remove('ring-4', 'ring-purple-500/50');
    }, 2000);
  }
  closeModal('modal-ai-kronologi');
  if (typeof showToast === 'function') showToast('Narasi resmi diterapkan ke kronologi form!', 'success');
}

// ── LocalStorage Draft & Auto-Recovery ──
const DRAFT_KEY = 'qrsar_form_draft_inisiasi';

function checkLocalStorageDraft() {
  if (isOpsEditMode) return;
  try {
    const raw = localStorage.getItem(DRAFT_KEY);
    if (!raw) return;
    const draft = JSON.parse(raw);
    if (draft && draft.nama_operasi && draft.timestamp && (Date.now() - draft.timestamp) < 86400000 * 3) {
      const banner = document.getElementById('draft-restore-alert');
      if (banner) banner.classList.remove('hidden');
    }
  } catch (e) {}
}

function saveLocalStorageDraft() {
  if (isOpsEditMode) return;
  try {
    const form = document.getElementById('form-inisiasi-ops');
    if (!form) return;
    const data = {
      timestamp: Date.now(),
      nama_operasi: document.getElementById('nama_operasi')?.value || '',
      jenis_kejadian: document.getElementById('jenis_kejadian')?.value || '',
      nama_pelapor: document.getElementById('nama_pelapor')?.value || '',
      hubungan_pelapor: document.getElementById('hubungan_pelapor')?.value || '',
      no_telp_pelapor: document.getElementById('no_telp_pelapor')?.value || '',
      lokasi_kejadian: document.getElementById('lokasi_kejadian')?.value || '',
      waktu_lapor: document.getElementById('waktu_lapor')?.value || '',
      waktu_kejadian: document.getElementById('waktu_kejadian')?.value || '',
      waktu_berangkat: document.getElementById('waktu_berangkat')?.value || '',
      eta_tiba: document.getElementById('eta_tiba')?.value || '',
      eta_lokasi: document.getElementById('eta_lokasi')?.value || '',
      tim_berangkat: document.getElementById('tim_berangkat')?.value || '',
      kronologi: document.getElementById('kronologi')?.value || '',
      faktor_penghambat: document.getElementById('faktor_penghambat')?.value || '',
      cuaca: document.getElementById('cuaca')?.value || '',
      gelombang: document.getElementById('gelombang')?.value || '',
      angin: document.getElementById('angin')?.value || '',
      jumlah_pob: document.getElementById('jumlah_pob')?.value || '',
      lat_deg: document.getElementById('dms_lat_deg')?.value || '',
      lat_min: document.getElementById('dms_lat_min')?.value || '',
      lat_sec: document.getElementById('dms_lat_sec')?.value || '',
      lat_dir: document.getElementById('dms_lat_dir')?.value || 'S',
      lng_deg: document.getElementById('dms_lng_deg')?.value || '',
      lng_min: document.getElementById('dms_lng_min')?.value || '',
      lng_sec: document.getElementById('dms_lng_sec')?.value || '',
      lng_dir: document.getElementById('dms_lng_dir')?.value || 'E',
      jarak_angka: document.getElementById('jarak_angka')?.value || '',
      jarak_unit: document.getElementById('jarak_unit')?.value || 'NM',
      radial_angka: document.getElementById('radial_angka')?.value || '',
      origin_base_id: document.getElementById('origin_base_select')?.value || '',
      alutList: currentAlutList,
      unsurList: currentUnsurList,
      manualWaypoints: tacticalState.manualWaypoints,
      routingMode: tacticalState.routingMode,
      vesselSpeedKnots: tacticalState.vesselSpeedKnots
    };

    if (data.nama_operasi || data.nama_pelapor || data.lokasi_kejadian) {
      localStorage.setItem(DRAFT_KEY, JSON.stringify(data));
    }
  } catch (e) {}
}

function restoreLocalStorageDraft() {
  try {
    const raw = localStorage.getItem(DRAFT_KEY);
    if (!raw) return;
    const d = JSON.parse(raw);
    if (!d) return;

    if (d.nama_operasi) document.getElementById('nama_operasi').value = d.nama_operasi;
    if (d.jenis_kejadian) setJenisKejadian(d.jenis_kejadian);
    if (d.nama_pelapor) document.getElementById('nama_pelapor').value = d.nama_pelapor;
    if (d.hubungan_pelapor) document.getElementById('hubungan_pelapor').value = d.hubungan_pelapor;
    if (d.no_telp_pelapor) document.getElementById('no_telp_pelapor').value = d.no_telp_pelapor;
    if (d.lokasi_kejadian) document.getElementById('lokasi_kejadian').value = d.lokasi_kejadian;
    if (d.waktu_lapor) document.getElementById('waktu_lapor').value = d.waktu_lapor;
    if (d.waktu_kejadian) document.getElementById('waktu_kejadian').value = d.waktu_kejadian;
    if (d.waktu_berangkat) document.getElementById('waktu_berangkat').value = d.waktu_berangkat;
    if (d.eta_tiba) document.getElementById('eta_tiba').value = d.eta_tiba;
    if (d.eta_lokasi) document.getElementById('eta_lokasi').value = d.eta_lokasi;
    if (d.tim_berangkat) document.getElementById('tim_berangkat').value = d.tim_berangkat;
    if (d.kronologi) document.getElementById('kronologi').value = d.kronologi;
    if (d.faktor_penghambat) document.getElementById('faktor_penghambat').value = d.faktor_penghambat;
    if (d.cuaca) document.getElementById('cuaca').value = d.cuaca;
    if (d.gelombang) document.getElementById('gelombang').value = d.gelombang;
    if (d.angin) document.getElementById('angin').value = d.angin;
    if (d.jumlah_pob) document.getElementById('jumlah_pob').value = d.jumlah_pob;

    if (d.lat_deg) document.getElementById('dms_lat_deg').value = d.lat_deg;
    if (d.lat_min) document.getElementById('dms_lat_min').value = d.lat_min;
    if (d.lat_sec) document.getElementById('dms_lat_sec').value = d.lat_sec;
    if (d.lat_dir) document.getElementById('dms_lat_dir').value = d.lat_dir;
    if (d.lng_deg) document.getElementById('dms_lng_deg').value = d.lng_deg;
    if (d.lng_min) document.getElementById('dms_lng_min').value = d.lng_min;
    if (d.lng_sec) document.getElementById('dms_lng_sec').value = d.lng_sec;
    if (d.lng_dir) document.getElementById('dms_lng_dir').value = d.lng_dir;

    if (d.jarak_angka) document.getElementById('jarak_angka').value = d.jarak_angka;
    if (d.jarak_unit) document.getElementById('jarak_unit').value = d.jarak_unit;
    if (d.radial_angka) document.getElementById('radial_angka').value = d.radial_angka;

    if (d.origin_base_id && document.getElementById('origin_base_select')) {
      document.getElementById('origin_base_select').value = d.origin_base_id;
    }

    if (Array.isArray(d.alutList) && d.alutList.length > 0) {
      currentAlutList = d.alutList;
      renderAlutList();
    }
    if (Array.isArray(d.unsurList) && d.unsurList.length > 0) {
      currentUnsurList = d.unsurList;
      renderUnsurList();
    }

    if (Array.isArray(d.manualWaypoints)) {
      tacticalState.manualWaypoints = d.manualWaypoints;
    }
    if (d.routingMode) {
      tacticalState.routingMode = d.routingMode;
      setRoutingMode(d.routingMode, false);
    }
    if (d.vesselSpeedKnots) {
      tacticalState.vesselSpeedKnots = parseFloat(d.vesselSpeedKnots) || 20.0;
      const speedInput = document.getElementById('input_vessel_speed_num');
      if (speedInput) speedInput.value = tacticalState.vesselSpeedKnots;
    }

    updateDmsCoordinate();
    syncJarakDanRadial();
    calculateDistanceAndRadial(false);
    redrawTacticalRoute();
    recalculateTacticalMetrics(false);

    const banner = document.getElementById('draft-restore-alert');
    if (banner) banner.classList.add('hidden');

    if (typeof showToast === 'function') {
      showToast('Draf formulir berhasil dipulihkan!', 'success');
    }
  } catch (e) {
    console.error('restoreLocalStorageDraft error:', e);
  }
}

function discardLocalStorageDraft() {
  localStorage.removeItem(DRAFT_KEY);
  const banner = document.getElementById('draft-restore-alert');
  if (banner) banner.classList.add('hidden');
  if (typeof showToast === 'function') {
    showToast('Draf lokal telah dihapus.', 'info');
  }
}

// ── DOM Initialization ──
document.addEventListener('DOMContentLoaded', function() {
  renderAlutList();
  renderUnsurList();
  bindDmsInputEvents();
  updateDmsCoordinate();
  syncJarakDanRadial();
  initLkpTacticalMap();
  calculateDistanceAndRadial(false, true);
  checkLocalStorageDraft();

  // Track manual operator edits on jarak_angka so async auto-route never clobbers intentional manual input
  const jarakInputEl = document.getElementById('jarak_angka');
  if (jarakInputEl) {
    if (isOpsEditMode && jarakInputEl.value.trim() !== '') {
      tacticalState.jarakManuallyEdited = true;
    }
    jarakInputEl.addEventListener('input', function() {
      tacticalState.jarakManuallyEdited = true;
    });
  }

  // Watch for manual POB edits
  const pobInput = document.getElementById('jumlah_pob');
  if (pobInput) {
    pobInput.addEventListener('input', function() {
      pobIsManuallyEdited = true;
      if (typeof updateWaPreview === 'function') updateWaPreview();
    });
    pobInput.addEventListener('change', function() {
      pobIsManuallyEdited = true;
      if (typeof updateWaPreview === 'function') updateWaPreview();
    });
  }

  // Auto-sync waktu_berangkat date when waktu_lapor date is changed
  const waktuLaporEl = document.getElementById('waktu_lapor');
  const waktuBerangkatEl = document.getElementById('waktu_berangkat');
  if (waktuLaporEl && waktuBerangkatEl) {
    waktuLaporEl.addEventListener('change', () => {
      if (waktuLaporEl.value) {
        const newDatePart = waktuLaporEl.value.split('T')[0];
        if (waktuBerangkatEl.value) {
          const bParts = waktuBerangkatEl.value.split('T');
          const bTimePart = bParts[1] || '08:00';
          waktuBerangkatEl.value = `${newDatePart}T${bTimePart}`;
        } else {
          waktuBerangkatEl.value = `${newDatePart}T08:00`;
        }
      }
      updateWaPreview();
    });
  }

  // Watch for date inputs to update live preview
  ['waktu_lapor', 'waktu_berangkat', 'waktu_kejadian', 'eta_tiba'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('change', () => {
        updateWaPreview();
      });
    }
  });

  // Auto-save form inputs & Pre-Submit Form Guard (ISSUE-LAPAWAL-05)
  const formEl = document.getElementById('form-inisiasi-ops');
  if (formEl) {
    formEl.addEventListener('input', saveLocalStorageDraft);
    formEl.addEventListener('change', saveLocalStorageDraft);
    formEl.addEventListener('submit', function(e) {
      // 0a. Prevent double-submit while already awaiting pending auto-route resolution
      if (isAwaitingAutoRouteBeforeSubmit) {
        e.preventDefault();
        return;
      }

      // 0b. Flush pending 500ms debounce and wait up to 3s once (never loop on slow upstream)
      if (!bypassAutoRouteSubmitWait) {
        if (tacticalState.routingMode === 'auto' && autoRouteDebounceTimer) {
          clearTimeout(autoRouteDebounceTimer);
          autoRouteDebounceTimer = null;
          requestAutoRoute({ forceApply: false, immediate: true });
        }
        if (autoRouteInFlightPromise) {
          e.preventDefault();
          isAwaitingAutoRouteBeforeSubmit = true;
          let timedOut = false;
          const timeoutP = new Promise((resolve) => setTimeout(() => {
            timedOut = true;
            resolve(null);
          }, 3000));
          Promise.race([autoRouteInFlightPromise.catch(() => null), timeoutP]).finally(() => {
            isAwaitingAutoRouteBeforeSubmit = false;
            if (timedOut) {
              if (autoRouteAbortController) {
                try { autoRouteAbortController.abort(); } catch (err) {}
              }
              autoRouteRequestSeq++;
              autoRouteInFlightPromise = null;
              setAutoRouteLoading(false);
              if (isAutoRouteStaleForCurrentEndpoints()) {
                tacticalState.autoRoute = null;
              }
            }
            bypassAutoRouteSubmitWait = true;
            try {
              if (typeof formEl.requestSubmit === 'function') {
                formEl.requestSubmit();
              } else {
                formEl.submit();
              }
            } finally {
              bypassAutoRouteSubmitWait = false;
            }
          });
          return;
        }
      }
      bypassAutoRouteSubmitWait = false;

      // 1. Force final synchronization of dynamic tables into hidden JSON inputs (without re-arming auto-route debounce)
      isFinalizingFormSubmit = true;
      try {
        if (typeof syncUnsurFields === 'function') syncUnsurFields();
        if (typeof syncAlutFields === 'function') syncAlutFields();
        if (typeof updateDmsCoordinate === 'function') updateDmsCoordinate();
        if (tacticalState.routingMode === 'auto' && isAutoRouteStaleForCurrentEndpoints()) {
          tacticalState.autoRoute = null;
        }
        if (typeof syncManualRouteToJson === 'function') syncManualRouteToJson();
      } finally {
        isFinalizingFormSubmit = false;
      }

      // 2. Validate hidden JSON fields aren't accidentally empty if lists have data
      const unsurJson = document.getElementById('detail_unsur_json');
      if (unsurJson && (!unsurJson.value || unsurJson.value === '[]') && typeof currentUnsurList !== 'undefined' && currentUnsurList.length > 0) {
        unsurJson.value = JSON.stringify(currentUnsurList);
      }
      const alutJson = document.getElementById('detail_alut_json');
      if (alutJson && (!alutJson.value || alutJson.value === '[]') && typeof currentAlutList !== 'undefined' && currentAlutList.length > 0) {
        alutJson.value = JSON.stringify(currentAlutList);
      }

      // 3. Clear local draft on submission
      localStorage.removeItem(DRAFT_KEY);
    });
  }
  setInterval(saveLocalStorageDraft, 10000);

  // Keepalive Heartbeat: Ping server setiap 5 menit HANYA bila ada interaksi pengguna dalam 5 menit terakhir,
  // sehingga batas diam (idle timeout) 2 jam tetap bekerja saat komputer posko ditinggalkan.
  let lastUserActivityAt = Date.now();
  const markFormActivity = () => { lastUserActivityAt = Date.now(); };
  ['input', 'keydown', 'pointerdown', 'change'].forEach((evt) => {
    document.addEventListener(evt, markFormActivity, { passive: true });
  });
  setInterval(function() {
    if (Date.now() - lastUserActivityAt < 300000) {
      fetch((window.BASE_URL || '') + '/api/index.php?path=/auth/ping', { method: 'GET' }).catch(() => {});
    }
  }, 300000);
});

// Kategori input alut: tebakan otomatis dari nama sampai pengguna memilih sendiri.
document.addEventListener('DOMContentLoaded', () => AlutKategoriUI.bindInput('alut-input-nama', 'alut-input-kategori'));

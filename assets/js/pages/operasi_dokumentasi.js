/**
 * QR-SAR - Studio Dokumentasi Kolase Operasi SAR & Umum (Foto & Video)
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Fitur:
 * - Edit judul langsung pada kanvas pratinjau + kontrol perataan (Kiri/Tengah/Kanan) & ukuran teks
 * - Pemilih tanggal (date picker) otomatis menghasilkan format Hari & Tanggal Bahasa Indonesia
 * - 3 Logo resmi KOP & identitas Kop/Footer baku otomatis
 * - Default ekspor Full HD (1080p) untuk foto & video, format PNG untuk foto
 * - Reorder langsung di grid (mouse & touch via pointer events), dual-thumb Trim maks 3 menit, icon-only Play/Pause
 * - Auto-draft IndexedDB tahan refresh, chunked upload 4 MB, render FFmpeg server-side <= 150 MB, 1 loading terpadu
 */
(function () {
  'use strict';

  const cfg = window.__DOK_STUDIO_CONFIG__ || null;
  const Layouts = window.QrSarCollageLayouts || null;
  const DraftStore = window.QrSarDokDraftStore || null;
  const ChunkUploader = window.QrSarDokChunkUploader || null;
  if (!cfg || !Layouts) return;

  const canvas = document.getElementById('collagePreviewCanvas');
  const overlayEl = document.getElementById('collageInteractiveOverlay');
  if (!canvas) return;
  const ctx = canvas.getContext('2d');

  const CAPS = cfg.capabilities || {};
  const MAX_FINAL_BYTES = Number(CAPS.max_final_bytes) || (150 * 1024 * 1024); // 150 MB
  const MAX_VIDEO_SECONDS = Number(CAPS.max_video_duration_seconds) || 180;    // 3 menit
  const CHUNK_BYTES = Number(CAPS.chunk_size_bytes) || (4 * 1024 * 1024);      // 4 MB

  const HARI_INDO = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  const BULAN_INDO = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
  ];

  const skCtx = (cfg.siagaKhususContext && Number(cfg.siagaKhususContext.idPeriode) > 0 && cfg.siagaKhususContext.tanggal)
    ? cfg.siagaKhususContext
    : null;

  const DRAFT_SCOPE_KEY = (cfg.editDoc && cfg.editDoc.id)
    ? `edit:${cfg.editDoc.id}`
    : (skCtx
        ? `create:sk:${Number(skCtx.idPeriode)}:${String(skCtx.tanggal)}`
        : `create:ops:${Number(cfg.idOperasi) || 0}`);

  const PRESET_KPP_LABELS = [
    'KPP KENDARI',
    'KN SAR PACITAN',
    'RB 210',
    'RB 307',
    'POS SAR KOLAKA',
    'POS SAR WAKATOBI',
    'POS SAR BAU-BAU',
    'POS SAR KONUT',
    'USS MUNA',
    'QUICK ACTION',
    'RESCUE CAR',
    'TIM RESCUE',
  ];

  const INITIAL_COLLAGE_MODE = ['biasa', 'gabungan', 'berlabel'].includes(cfg.initialCollageMode)
    ? cfg.initialCollageMode
    : 'biasa';

  // --- Application State ---
  const state = {
    idOperasi: Number(cfg.idOperasi) > 0 ? Number(cfg.idOperasi) : 0,
    namaOperasi: String(cfg.namaOperasi || ''),
    styleId: 'klasik_kpp',
    collageMode: INITIAL_COLLAGE_MODE,
    slotOrientation: INITIAL_COLLAGE_MODE === 'gabungan' ? 'portrait' : 'landscape',
    fitMode: INITIAL_COLLAGE_MODE === 'gabungan' ? 'contain' : 'cover',
    orientation: 'vertical',
    canvasPresetId: 'portrait_2_3',
    qualityId: 'fhd', // Default Full HD baik foto maupun video
    slotCount: INITIAL_COLLAGE_MODE === 'gabungan' ? 8 : (INITIAL_COLLAGE_MODE === 'berlabel' ? 10 : 6),
    layoutId: INITIAL_COLLAGE_MODE === 'gabungan' ? 'h_8_4x2' : (INITIAL_COLLAGE_MODE === 'berlabel' ? 'hero_10_1_3x3' : 'v_6_2x3'),
    slotLabels: [],
    titleAlign: 'center', // 'left' | 'center' | 'right'
    titleScale: 1.0,      // 0.7 .. 1.6
    isEditingTitle: false,
    titleBoxCache: null,
    selectedSlotIndex: 0,
    bulkMode: false,
    bulkSelected: new Set(),
    slots: [], // { type, el, url, isObjectUrl, file, serverPath, name, fitMode, zoom, offsetX, offsetY, muted, videoTime, duration, trimStart, trimEnd }
    isPlaying: false,
    isExporting: false,
    rafId: null,
    audioCtx: null,
    logoImages: { logo1: null, logo2: null, logo3: null },
    slotRectsCache: [],
    labelPillsCache: [],
    gridBoxCache: null,
    activeAbortController: null,
    activeServerJobId: null,
    progressHighWater: 0,
    draftHydrating: false,
    draftSaveTimer: null,
    isDirty: false,
    lastDeletedSnapshot: null,
    trimSlotIndex: null,
    trimPreviewLoopId: null,
  };

  // --- DOM References ---
  const els = {
    btnStudioBack: document.getElementById('btnStudioBack'),
    btnCancelEdit: document.getElementById('btnCancelEdit'),
    tabBtns: Array.from(document.querySelectorAll('[data-studio-tab]')),
    tabPanels: Array.from(document.querySelectorAll('[data-studio-panel]')),
    selectDokOperasi: document.getElementById('selectDokOperasi'),
    studioHeaderScopeLabel: document.getElementById('studioHeaderScopeLabel'),
    studioHeaderHariLabel: document.getElementById('studioHeaderHariLabel'),
    studioHeaderTitle: document.getElementById('studioHeaderTitle'),
    draftRestoredWrap: document.getElementById('draftRestoredWrap'),
    draftRestoredBadge: document.getElementById('draftRestoredBadge'),
    btnDiscardDraft: document.getElementById('btnDiscardDraft'),
    collageModeBtns: Array.from(document.querySelectorAll('[data-collage-mode]')),
    slotOrientBtns: Array.from(document.querySelectorAll('[data-slot-orient]')),
    fitModeBtns: Array.from(document.querySelectorAll('[data-fit-mode]')),
    bulkMediaDropzoneLabel: document.getElementById('bulkMediaDropzoneLabel'),
    btnPickStudioArchive: document.getElementById('btnPickStudioArchive'),
    slotLabelsPanel: document.getElementById('slotLabelsPanel'),
    slotLabelsHint: document.getElementById('slotLabelsHint'),
    slotLabelsList: document.getElementById('slotLabelsList'),
    btnFillPresetKppLabels: document.getElementById('btnFillPresetKppLabels'),
    btnClearAllLabels: document.getElementById('btnClearAllLabels'),
    slotBarLabelWrap: document.getElementById('slotBarLabelWrap'),
    inputSelectedSlotLabel: document.getElementById('inputSelectedSlotLabel'),
    studioArchivePickerModal: document.getElementById('studioArchivePickerModal'),
    btnCloseStudioArchiveModal: document.getElementById('btnCloseStudioArchiveModal'),
    studioArchiveSearch: document.getElementById('studioArchiveSearch'),
    studioArchiveScopeFilter: document.getElementById('studioArchiveScopeFilter'),
    studioArchiveCountBadge: document.getElementById('studioArchiveCountBadge'),
    studioArchiveListBody: document.getElementById('studioArchiveListBody'),
    studioArchiveSelectedHint: document.getElementById('studioArchiveSelectedHint'),
    btnCancelStudioArchive: document.getElementById('btnCancelStudioArchive'),
    btnStudioArchiveConfirm: document.getElementById('btnStudioArchiveConfirm'),
    undoSlotBar: document.getElementById('undoSlotBar'),
    undoSlotLabel: document.getElementById('undoSlotLabel'),
    btnUndoDeleteSlot: document.getElementById('btnUndoDeleteSlot'),
    btnDismissUndoSlot: document.getElementById('btnDismissUndoSlot'),
    styleBtns: Array.from(document.querySelectorAll('[data-style-id]')),
    orientTabs: Array.from(document.querySelectorAll('.dok-orient-tab')),
    canvasPresetGrid: document.getElementById('canvasPresetGrid'),
    activeCanvasDimBadge: document.getElementById('activeCanvasDimBadge'),
    slotCountBtns: Array.from(document.querySelectorAll('[data-slot-count]')),
    layoutVariantGrid: document.getElementById('layoutVariantGrid'),
    filledSlotsBadge: document.getElementById('filledSlotsBadge'),
    filledSlotsSummaryText: document.getElementById('filledSlotsSummaryText'),
    btnClearAllSlots: document.getElementById('btnClearAllSlots'),
    bulkMediaDropzone: document.getElementById('bulkMediaDropzone'),
    bulkMediaInput: document.getElementById('bulkMediaInput'),
    singleSlotInput: document.getElementById('singleSlotInput'),
    inputDokHari: document.getElementById('inputDokHari'),
    inputDokTanggal: document.getElementById('inputDokTanggal'),
    inputDokTanggalDate: document.getElementById('inputDokTanggalDate'),
    displayDokTanggalIndo: document.getElementById('displayDokTanggalIndo'),
    inputDokJudul: document.getElementById('inputDokJudul'),
    previewMetaPill: document.getElementById('previewMetaPill'),
    previewModeBadge: document.getElementById('previewModeBadge'),
    btnFocusInlineTitle: document.getElementById('btnFocusInlineTitle'),
    titleAlignBtns: Array.from(document.querySelectorAll('[data-title-align]')),
    btnTitleSizeDown: document.getElementById('btnTitleSizeDown'),
    btnTitleSizeUp: document.getElementById('btnTitleSizeUp'),
    titleSizePctLabel: document.getElementById('titleSizePctLabel'),
    btnToggleBulkMode: document.getElementById('btnToggleBulkMode'),
    previewBulkBar: document.getElementById('previewBulkBar'),
    bulkSelectedCountLabel: document.getElementById('bulkSelectedCountLabel'),
    btnBulkSelectAll: document.getElementById('btnBulkSelectAll'),
    btnBulkDeleteSelected: document.getElementById('btnBulkDeleteSelected'),
    btnBulkCancel: document.getElementById('btnBulkCancel'),
    videoPlaybackBar: document.getElementById('videoPlaybackBar'),
    btnToggleVideoPlay: document.getElementById('btnToggleVideoPlay'),
    iconVideoPlay: document.getElementById('iconVideoPlay'),
    iconVideoPause: document.getElementById('iconVideoPause'),
    selectVideoDuration: document.getElementById('selectVideoDuration'),
    videoEffectiveDurPill: document.getElementById('videoEffectiveDurPill'),
    exportProgressWrap: document.getElementById('exportProgressWrap'),
    exportProgressLabel: document.getElementById('exportProgressLabel'),
    exportProgressPct: document.getElementById('exportProgressPct'),
    exportProgressBar: document.getElementById('exportProgressBar'),
    btnCancelExport: document.getElementById('btnCancelExport'),
    selectExportQuality: document.getElementById('selectExportQuality'),
    selectImageFormat: document.getElementById('selectImageFormat'),
    wrapSelectImageFormat: document.getElementById('wrapSelectImageFormat'),
    btnTopDownloadImg: document.getElementById('btnTopDownloadImg'),
    btnTopDownloadVid: document.getElementById('btnTopDownloadVid'),
    btnSaveArchive: document.getElementById('btnSaveArchive'),
    // Contextual Selected Slot Bar
    slotActionBar: document.getElementById('slotActionBar'),
    slotBarBadge: document.getElementById('slotBarBadge'),
    slotBarName: document.getElementById('slotBarName'),
    slotBarTrimPill: document.getElementById('slotBarTrimPill'),
    btnSlotReplace: document.getElementById('btnSlotReplace'),
    btnSlotZoomOut: document.getElementById('btnSlotZoomOut'),
    btnSlotZoomFit: document.getElementById('btnSlotZoomFit'),
    btnSlotZoomIn: document.getElementById('btnSlotZoomIn'),
    btnSlotMute: document.getElementById('btnSlotMute'),
    btnSlotTrim: document.getElementById('btnSlotTrim'),
    btnSlotDelete: document.getElementById('btnSlotDelete'),
    // Video Trim Modal (Dual-Thumb Slider)
    videoTrimModal: document.getElementById('videoTrimModal'),
    trimModalTitle: document.getElementById('trimModalTitle'),
    btnCloseTrimModal: document.getElementById('btnCloseTrimModal'),
    trimPreviewVideo: document.getElementById('trimPreviewVideo'),
    trimSelectionTrack: document.getElementById('trimSelectionTrack'),
    trimStartLabel: document.getElementById('trimStartLabel'),
    trimEndLabel: document.getElementById('trimEndLabel'),
    trimStartRange: document.getElementById('trimStartRange'),
    trimEndRange: document.getElementById('trimEndRange'),
    btnTrimPlaySelection: document.getElementById('btnTrimPlaySelection'),
    iconTrimPlay: document.getElementById('iconTrimPlay'),
    iconTrimPause: document.getElementById('iconTrimPause'),
    btnTrimReset: document.getElementById('btnTrimReset'),
    trimDurationBadge: document.getElementById('trimDurationBadge'),
    btnCancelTrim: document.getElementById('btnCancelTrim'),
    btnApplyTrim: document.getElementById('btnApplyTrim'),
  };

  let replaceTargetIndex = 0;

  // Pointer-based direct grid reorder state (bekerja di desktop mouse & mobile touch!)
  let pointerReorder = null;

  function notify(msg, type) {
    if (typeof window.showToast === 'function') {
      window.showToast(msg, type || 'info');
    } else if (type === 'error') {
      window.alert(msg);
    }
  }

  const escapeHtml = (window.QrSarUtils && window.QrSarUtils.escapeHtml) || function (str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  };

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return (meta ? meta.getAttribute('content') : '') || window.CSRF_TOKEN || '';
  }

  function formatDateIndoFromIso(isoStr) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(isoStr || '').trim());
    if (!m) return '';
    const y = Number(m[1]);
    const mo = Number(m[2]);
    const d = Number(m[3]);
    if (mo < 1 || mo > 12 || d < 1 || d > 31) return '';
    const dt = new Date(y, mo - 1, d);
    const dayName = HARI_INDO[dt.getDay()] || '';
    const monthName = BULAN_INDO[mo - 1] || '';
    return `${dayName}, ${d} ${monthName} ${y}`;
  }

  function syncDateFromPicker(isoVal) {
    const formatted = formatDateIndoFromIso(isoVal);
    if (!formatted) return;
    if (els.inputDokTanggal) els.inputDokTanggal.value = formatted;
    if (els.displayDokTanggalIndo) els.displayDokTanggalIndo.textContent = formatted;
  }

  function formatTimeMMSS(sec, withDec) {
    const v = Math.max(0, Number(sec) || 0);
    const mins = Math.floor(v / 60);
    const rem = v - mins * 60;
    const whole = Math.floor(rem);
    const base = String(mins).padStart(2, '0') + ':' + String(whole).padStart(2, '0');
    if (withDec) {
      const dec = Math.floor((rem - whole) * 10);
      return `${base}.${dec}`;
    }
    return base;
  }

  function getEffectiveClipRange(slot) {
    if (!slot || slot.type !== 'video') {
      return { start: 0, end: 0, dur: 0, sourceDur: 0 };
    }
    const srcDur = Number.isFinite(slot.duration) && slot.duration > 0 ? slot.duration : 10;
    const start = Math.max(0, Math.min(Math.max(0, srcDur - 0.1), Number(slot.trimStart) || 0));
    let end = (slot.trimEnd !== null && slot.trimEnd !== undefined && Number.isFinite(Number(slot.trimEnd)))
      ? Number(slot.trimEnd)
      : Math.min(srcDur, start + MAX_VIDEO_SECONDS);
    if (end <= start + 0.1) {
      end = Math.min(srcDur, start + MAX_VIDEO_SECONDS);
    }
    if ((end - start) > MAX_VIDEO_SECONDS) {
      end = Math.min(srcDur, start + MAX_VIDEO_SECONDS);
    }
    end = Math.min(srcDur, end);
    return {
      start: Math.round(start * 100) / 100,
      end: Math.round(end * 100) / 100,
      dur: Math.max(0.2, Math.round((end - start) * 100) / 100),
      sourceDur: srcDur,
    };
  }

  function setActiveStudioTab(tabName) {
    els.tabBtns.forEach((b) => {
      const active = b.dataset.studioTab === tabName;
      b.dataset.active = active ? 'true' : 'false';
      b.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    els.tabPanels.forEach((p) => {
      p.classList.toggle('hidden', p.dataset.studioPanel !== tabName);
    });
  }

  function syncTitleStyleControls() {
    els.titleAlignBtns.forEach((b) => {
      b.dataset.active = b.dataset.titleAlign === state.titleAlign ? 'true' : 'false';
    });
    if (els.titleSizePctLabel) {
      els.titleSizePctLabel.textContent = `${Math.round(state.titleScale * 100)}%`;
    }
  }

  function syncPlayPauseButtonUI(playing) {
    if (els.iconVideoPlay) els.iconVideoPlay.classList.toggle('hidden', !!playing);
    if (els.iconVideoPause) els.iconVideoPause.classList.toggle('hidden', !playing);
    if (els.btnToggleVideoPlay) {
      const lbl = playing ? 'Jeda Video' : 'Putar Video';
      els.btnToggleVideoPlay.title = lbl;
      els.btnToggleVideoPlay.setAttribute('aria-label', lbl);
    }
  }

  function syncTrimPlayIconUI(playing) {
    if (els.iconTrimPlay) els.iconTrimPlay.classList.toggle('hidden', !!playing);
    if (els.iconTrimPause) els.iconTrimPause.classList.toggle('hidden', !playing);
    if (els.btnTrimPlaySelection) {
      const lbl = playing ? 'Jeda Potongan' : 'Putar Potongan';
      els.btnTrimPlaySelection.title = lbl;
      els.btnTrimPlaySelection.setAttribute('aria-label', lbl);
    }
  }

  function ensureSlotsLength(count) {
    while (state.slots.length < count) {
      state.slots.push(null);
    }
    while (state.slotLabels.length < count) {
      state.slotLabels.push('');
    }
    if (state.selectedSlotIndex >= count) {
      state.selectedSlotIndex = count - 1;
    }
    Array.from(state.bulkSelected).forEach((idx) => {
      if (idx >= count || !state.slots[idx]) {
        state.bulkSelected.delete(idx);
      }
    });
  }

  function hasAnyActiveLabel() {
    ensureSlotsLength(state.slotCount);
    for (let i = 0; i < state.slotCount; i++) {
      if (String(state.slotLabels[i] || '').trim() !== '') return true;
    }
    return false;
  }

  function activeSlotsSlice() {
    ensureSlotsLength(state.slotCount);
    return state.slots.slice(0, state.slotCount);
  }

  function hasVideoSlot() {
    return activeSlotsSlice().some((s) => s && s.type === 'video');
  }

  function filledSlotCount() {
    return activeSlotsSlice().filter(Boolean).length;
  }

  function isGeneralMode() {
    return !(state.idOperasi > 0);
  }

  function findOperasiOption(opId) {
    const list = Array.isArray(cfg.activeOperasiOptions) ? cfg.activeOperasiOptions : [];
    return list.find((o) => Number(o.id) === Number(opId)) || null;
  }

  function isAutoGeneratedTitle(val) {
    const clean = String(val || '').trim();
    if (!clean) return true;
    const genDef = (cfg.generalDefaults && cfg.generalDefaults.judulDefault) || 'Dokumentasi Kegiatan KPP Kelas A Kendari';
    if (clean === genDef || clean === cfg.judulDefault) return true;
    if (/^Dok Operasi SAR\s+H\.?\d+\b/i.test(clean)) return true;
    const list = Array.isArray(cfg.activeOperasiOptions) ? cfg.activeOperasiOptions : [];
    return list.some((o) => o.judulDefault === clean);
  }

  function syncOperasiSelectionUI(applyDefaultTexts) {
    const general = isGeneralMode();
    const genHari = (cfg.generalDefaults && cfg.generalDefaults.hariLabel) || 'KEGIATAN';
    const genJudul = (cfg.generalDefaults && cfg.generalDefaults.judulDefault) || 'Dokumentasi Kegiatan KPP Kelas A Kendari';
    const opt = general ? null : findOperasiOption(state.idOperasi);

    if (applyDefaultTexts) {
      if (general) {
        if (els.inputDokHari) els.inputDokHari.value = genHari;
        if (els.inputDokJudul && isAutoGeneratedTitle(els.inputDokJudul.value)) {
          els.inputDokJudul.value = genJudul;
        }
      } else if (opt) {
        if (els.inputDokHari) els.inputDokHari.value = opt.hariLabel || 'H1';
        if (els.inputDokJudul && isAutoGeneratedTitle(els.inputDokJudul.value)) {
          els.inputDokJudul.value = opt.judulDefault || ('Dok Operasi SAR ' + (opt.hariLabel || 'H1') + ' ' + opt.nama);
        }
      }
    }

    if (els.studioHeaderScopeLabel) {
      els.studioHeaderScopeLabel.textContent = general ? 'Dokumentasi Umum' : `Operasi #${state.idOperasi}`;
    }
    if (els.studioHeaderHariLabel && els.inputDokHari) {
      els.studioHeaderHariLabel.textContent = els.inputDokHari.value.trim() || (general ? genHari : 'H1');
    }
    if (els.studioHeaderTitle) {
      els.studioHeaderTitle.textContent = general
        ? 'Studio Dokumentasi KPP Kendari'
        : (state.namaOperasi || (opt ? opt.nama : `Operasi SAR #${state.idOperasi}`));
    }
  }

  // --- IndexedDB Auto-Draft Persistence (Tahan Refresh Halaman) ---
  function buildDraftPayload(activeJobOverride) {
    const slotsSnap = activeSlotsSlice().map((slot, idx) => {
      if (!slot) return null;
      return {
        type: slot.type === 'video' ? 'video' : 'image',
        name: slot.name || '',
        label: String(state.slotLabels[idx] || ''),
        fitMode: slot.fitMode || '',
        file: slot.file || null,
        serverPath: slot.serverPath || null,
        remoteUrl: (!slot.isObjectUrl && slot.url) ? slot.url : null,
        zoom: Number(slot.zoom) || 1,
        offsetX: Number(slot.offsetX) || 0,
        offsetY: Number(slot.offsetY) || 0,
        muted: slot.muted !== false,
        videoTime: Number(slot.videoTime) || 0,
        duration: Number(slot.duration) || 0,
        trimStart: Number(slot.trimStart) || 0,
        trimEnd: (slot.trimEnd !== null && slot.trimEnd !== undefined) ? Number(slot.trimEnd) : null,
      };
    });

    return {
      editVersion: (cfg.editDoc && cfg.editDoc.version) ? String(cfg.editDoc.version) : null,
      idOperasi: state.idOperasi,
      namaOperasi: state.namaOperasi,
      styleId: state.styleId,
      collageMode: state.collageMode,
      slotOrientation: state.slotOrientation,
      fitMode: state.fitMode,
      slotLabels: state.slotLabels.slice(0, state.slotCount),
      orientation: state.orientation,
      canvasPresetId: state.canvasPresetId,
      qualityId: state.qualityId,
      slotCount: state.slotCount,
      layoutId: state.layoutId,
      titleAlign: state.titleAlign,
      titleScale: state.titleScale,
      imageFormat: (els.selectImageFormat && els.selectImageFormat.value) || 'image/png',
      videoDuration: (els.selectVideoDuration && els.selectVideoDuration.value) || 'auto',
      form: {
        hari: els.inputDokHari ? els.inputDokHari.value : '',
        tanggal: els.inputDokTanggal ? els.inputDokTanggal.value : '',
        tanggalIso: els.inputDokTanggalDate ? els.inputDokTanggalDate.value : '',
        judul: els.inputDokJudul ? els.inputDokJudul.value : '',
      },
      slots: slotsSnap,
      activeJob: activeJobOverride !== undefined
        ? activeJobOverride
        : (state.activeServerJobId ? { jobId: state.activeServerJobId, mode: 'archive' } : null),
    };
  }

  function scheduleDraftSave(immediate) {
    if (state.draftHydrating) return;
    state.isDirty = true;
    if (!DraftStore) return;
    if (state.draftSaveTimer) {
      clearTimeout(state.draftSaveTimer);
      state.draftSaveTimer = null;
    }
    const persist = () => {
      const isEdit = !!(cfg.editDoc && cfg.editDoc.id);
      const hasMedia = filledSlotCount() > 0;
      const hasCustomTitle = els.inputDokJudul && els.inputDokJudul.value.trim() !== '' && els.inputDokJudul.value.trim() !== cfg.judulDefault;
      if (!isEdit && !hasMedia && !hasCustomTitle && !state.activeServerJobId) {
        return;
      }
      DraftStore.save(DRAFT_SCOPE_KEY, buildDraftPayload()).catch(() => {});
    };
    if (immediate) {
      persist();
    } else {
      state.draftSaveTimer = setTimeout(persist, 450);
    }
  }

  async function clearDraftStorage() {
    if (state.draftSaveTimer) {
      clearTimeout(state.draftSaveTimer);
      state.draftSaveTimer = null;
    }
    if (els.draftRestoredWrap) els.draftRestoredWrap.classList.add('hidden');
    if (els.draftRestoredBadge) els.draftRestoredBadge.classList.add('hidden');
    if (DraftStore) {
      await DraftStore.clear(DRAFT_SCOPE_KEY).catch(() => {});
    }
  }

  // --- Preload 3 Official Basarnas Logos (Baku Selalu Aktif) ---
  function preloadLogos() {
    ['logo1', 'logo2', 'logo3'].forEach((key) => {
      const uri = cfg.logos && cfg.logos[key];
      if (!uri) return;
      const img = new Image();
      img.onload = function () {
        state.logoImages[key] = img;
        drawCollage(false, true);
      };
      img.src = uri;
    });
  }

  // --- UI Renderers ---
  function renderCanvasPresetButtons() {
    if (!els.canvasPresetGrid) return;
    const filtered = Layouts.CANVAS_PRESETS.filter((p) => p.orientation === state.orientation);
    els.canvasPresetGrid.innerHTML = '';
    filtered.forEach((p) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'dok-chip px-2.5 py-1.5 rounded-lg text-left cursor-pointer';
      btn.dataset.active = p.id === state.canvasPresetId ? 'true' : 'false';
      btn.innerHTML =
        '<span class="block text-[11px] font-bold leading-tight">' + escapeHtml(p.ratio) + '</span>' +
        '<span class="block text-[10px] opacity-80 truncate">' + escapeHtml(p.label.replace(p.ratio + ' ', '')) + '</span>';
      btn.addEventListener('click', () => {
        state.canvasPresetId = p.id;
        syncCanvasDimensions();
        renderCanvasPresetButtons();
        drawCollage(false);
        scheduleDraftSave();
      });
      els.canvasPresetGrid.appendChild(btn);
    });
  }

  function renderLayoutVariants() {
    if (!els.layoutVariantGrid) return;
    const list = Layouts.getLayoutsForCount(state.slotCount);
    els.layoutVariantGrid.innerHTML = '';

    list.forEach((layout) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'dok-layout-btn p-2 rounded-xl flex items-center gap-2.5 text-left cursor-pointer';
      btn.dataset.active = layout.id === state.layoutId ? 'true' : 'false';

      const svgW = state.orientation === 'horizontal' ? 38 : 26;
      const svgH = state.orientation === 'horizontal' ? 24 : 34;
      const rects = Layouts.computeOrientedSlotRects(
        layout,
        { x: 2, y: 2, width: svgW - 4, height: svgH - 4 },
        2,
        { slotOrientation: state.slotOrientation, labelHeadroomPx: state.collageMode !== 'biasa' ? 2 : 0 }
      );
      const rectsSvg = rects
        .map((r) => `<rect x="${r.x.toFixed(1)}" y="${r.y.toFixed(1)}" width="${r.w.toFixed(1)}" height="${r.h.toFixed(1)}" rx="1.6" fill="currentColor" opacity="0.78" />`)
        .join('');

      btn.innerHTML =
        `<svg width="${svgW}" height="${svgH}" viewBox="0 0 ${svgW} ${svgH}" class="shrink-0 text-orange-600 dark:text-orange-400" aria-hidden="true">${rectsSvg}</svg>` +
        `<span class="text-[11px] font-semibold text-slate-700 dark:text-slate-200 leading-tight">${escapeHtml(layout.label)}</span>`;

      btn.addEventListener('click', () => {
        state.layoutId = layout.id;
        renderLayoutVariants();
        drawCollage(false);
        scheduleDraftSave();
      });
      els.layoutVariantGrid.appendChild(btn);
    });
  }

  function resolveVideoExportSeconds() {
    const sel = els.selectVideoDuration ? els.selectVideoDuration.value : 'auto';
    if (sel !== 'auto') {
      return Math.max(1, Math.min(MAX_VIDEO_SECONDS, Number(sel) || 30));
    }
    let maxDur = 0;
    activeSlotsSlice().forEach((s) => {
      if (s && s.type === 'video') {
        const rng = getEffectiveClipRange(s);
        maxDur = Math.max(maxDur, rng.dur);
      }
    });
    return Math.max(3, Math.min(MAX_VIDEO_SECONDS, Math.round((maxDur || 10) * 10) / 10));
  }

  function syncCollageModeControls() {
    els.collageModeBtns.forEach((b) => {
      b.dataset.active = b.dataset.collageMode === state.collageMode ? 'true' : 'false';
    });
    els.slotOrientBtns.forEach((b) => {
      b.dataset.active = b.dataset.slotOrient === state.slotOrientation ? 'true' : 'false';
    });
    els.fitModeBtns.forEach((b) => {
      b.dataset.active = b.dataset.fitMode === state.fitMode ? 'true' : 'false';
    });
    if (els.bulkMediaDropzoneLabel) {
      els.bulkMediaDropzoneLabel.textContent = state.collageMode === 'gabungan'
        ? 'Unggah Beberapa Kolase'
        : 'Unggah Foto / Video';
    }
    if (els.slotLabelsHint) {
      els.slotLabelsHint.textContent = state.collageMode === 'gabungan'
        ? 'Opsional: isi label untuk menampilkan pil oranye di atas kolase, atau kosongkan agar bersih.'
        : 'Ketik label unit/lokasi per foto (tampil sebagai pil oranye di tepi atas foto).';
    }
    if (els.slotLabelsPanel) {
      els.slotLabelsPanel.classList.toggle('hidden', state.collageMode === 'biasa');
    }
    if (els.slotBarLabelWrap) {
      els.slotBarLabelWrap.classList.toggle('hidden', state.collageMode === 'biasa');
    }
    if (els.btnPickStudioArchive) {
      els.btnPickStudioArchive.className = state.collageMode === 'gabungan'
        ? 'w-full inline-flex items-center justify-center gap-1.5 h-9 px-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-sm transition cursor-pointer'
        : 'w-full inline-flex items-center justify-center gap-1.5 h-9 px-3 rounded-xl border border-indigo-300 dark:border-indigo-500/50 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-800 dark:text-indigo-200 text-xs font-bold transition cursor-pointer';
    }
    renderSlotLabelsPanel();
  }

  function renderSlotLabelsPanel() {
    if (!els.slotLabelsList || state.collageMode === 'biasa') return;
    ensureSlotsLength(state.slotCount);
    els.slotLabelsList.innerHTML = '';
    for (let i = 0; i < state.slotCount; i++) {
      const row = document.createElement('div');
      row.className = 'flex items-center gap-1.5';

      const badge = document.createElement('button');
      badge.type = 'button';
      badge.className = 'w-7 h-7 rounded-lg text-[10px] font-mono font-bold shrink-0 cursor-pointer ' +
        (i === state.selectedSlotIndex
          ? 'bg-orange-600 text-white'
          : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-orange-100');
      badge.textContent = '#' + (i + 1);
      badge.title = `Pilih Slot #${i + 1}`;
      badge.addEventListener('click', () => {
        state.selectedSlotIndex = i;
        syncSelectedSlotActionBar();
        syncInteractiveOverlay();
        renderSlotLabelsPanel();
      });

      const inp = document.createElement('input');
      inp.type = 'text';
      inp.maxLength = 80;
      inp.value = String(state.slotLabels[i] || '');
      inp.placeholder = state.collageMode === 'gabungan' ? `Opsional (mis. ${PRESET_KPP_LABELS[i % PRESET_KPP_LABELS.length]})` : `Label #${i + 1} (mis. ${PRESET_KPP_LABELS[i % PRESET_KPP_LABELS.length]})`;
      inp.setAttribute('aria-label', `Label slot ${i + 1}`);
      inp.dataset.slotLabelIdx = String(i);
      inp.className = 'flex-1 min-w-0 h-7 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 text-[11px] font-medium text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-orange-500';
      inp.addEventListener('focus', () => {
        state.selectedSlotIndex = i;
        syncSelectedSlotActionBar();
      });
      inp.addEventListener('input', () => {
        state.slotLabels[i] = inp.value;
        if (els.inputSelectedSlotLabel && state.selectedSlotIndex === i) {
          els.inputSelectedSlotLabel.value = inp.value;
        }
        drawCollage(false, true);
        scheduleDraftSave();
      });

      row.appendChild(badge);
      row.appendChild(inp);
      els.slotLabelsList.appendChild(row);
    }
  }

  function syncSelectedSlotActionBar() {
    if (!els.slotActionBar) return;
    const idx = state.selectedSlotIndex;
    const slot = (idx >= 0 && idx < state.slotCount) ? state.slots[idx] : null;
    if (!slot || state.bulkMode) {
      els.slotActionBar.classList.add('hidden');
      return;
    }

    els.slotActionBar.classList.remove('hidden');
    if (els.slotBarBadge) els.slotBarBadge.textContent = `#${idx + 1}`;
    if (els.slotBarName) els.slotBarName.textContent = slot.name || `Slot ${idx + 1}`;
    if (els.slotBarLabelWrap) {
      els.slotBarLabelWrap.classList.toggle('hidden', state.collageMode === 'biasa');
    }
    if (els.inputSelectedSlotLabel && document.activeElement !== els.inputSelectedSlotLabel) {
      els.inputSelectedSlotLabel.value = String(state.slotLabels[idx] || '');
    }

    const isVid = slot.type === 'video';
    if (els.btnSlotMute) {
      els.btnSlotMute.classList.toggle('hidden', !isVid);
      els.btnSlotMute.textContent = slot.muted ? 'Bisu' : 'Suara';
    }
    if (els.btnSlotTrim) {
      els.btnSlotTrim.classList.toggle('hidden', !isVid);
    }
    if (els.slotBarTrimPill) {
      if (isVid) {
        const rng = getEffectiveClipRange(slot);
        els.slotBarTrimPill.textContent = `${formatTimeMMSS(rng.start)}-${formatTimeMMSS(rng.end)}`;
        els.slotBarTrimPill.classList.remove('hidden');
      } else {
        els.slotBarTrimPill.classList.add('hidden');
      }
    }
  }

  function syncModeAndCounters() {
    const filled = filledSlotCount();
    const hasVid = hasVideoSlot();
    const preset = Layouts.getCanvasPreset(state.canvasPresetId);
    const expDim = Layouts.resolveExportDimensions(preset, state.qualityId);
    const qShort = state.qualityId === 'uhd_4k' ? '4K' : (state.qualityId === 'qhd' ? '2K' : 'FHD');

    if (els.filledSlotsBadge) {
      els.filledSlotsBadge.textContent = `${filled}/${state.slotCount}`;
    }
    if (els.filledSlotsSummaryText) {
      els.filledSlotsSummaryText.textContent = `${filled} / ${state.slotCount} terisi`;
    }
    if (els.previewMetaPill) {
      const modeShort = state.collageMode === 'gabungan' ? 'Gabungan' : (state.collageMode === 'berlabel' ? 'Berlabel' : 'Biasa');
      const orientShort = state.slotOrientation === 'portrait' ? 'Portrait' : 'Landscape';
      els.previewMetaPill.textContent = `${modeShort} \u2022 ${preset.ratio} \u2022 ${state.slotCount} Slot (${orientShort}) \u2022 ${qShort}`;
    }
    if (els.activeCanvasDimBadge) {
      els.activeCanvasDimBadge.textContent = `${expDim.width} \u00D7 ${expDim.height} px`;
    }
    if (els.previewModeBadge) {
      els.previewModeBadge.textContent = hasVid ? 'VIDEO' : 'FOTO';
      els.previewModeBadge.className = hasVid
        ? 'px-2 py-0.5 rounded-md bg-orange-500/15 text-orange-700 dark:text-orange-400 font-bold text-[10px] uppercase tracking-wider'
        : 'px-2 py-0.5 rounded-md bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold text-[10px] uppercase tracking-wider';
    }
    if (els.wrapSelectImageFormat) {
      els.wrapSelectImageFormat.classList.toggle('opacity-50', hasVid);
    }
    if (els.btnToggleBulkMode) {
      els.btnToggleBulkMode.classList.toggle('hidden', filled === 0);
      els.btnToggleBulkMode.textContent = state.bulkMode ? 'Selesai' : 'Pilih Banyak';
    }
    if (els.previewBulkBar) {
      const showBulk = filled > 0 && (state.bulkMode || state.bulkSelected.size > 0);
      els.previewBulkBar.classList.toggle('hidden', !showBulk);
      if (els.bulkSelectedCountLabel) {
        els.bulkSelectedCountLabel.textContent = `${state.bulkSelected.size} / ${filled} dipilih`;
      }
      if (els.btnBulkDeleteSelected) {
        els.btnBulkDeleteSelected.disabled = state.bulkSelected.size === 0;
        els.btnBulkDeleteSelected.classList.toggle('opacity-50', state.bulkSelected.size === 0);
      }
    }
    [els.videoPlaybackBar, els.btnTopDownloadVid].forEach((el) => {
      if (!el) return;
      el.classList.toggle('hidden', !hasVid);
    });
    if (hasVid && els.videoEffectiveDurPill) {
      const effSec = resolveVideoExportSeconds();
      els.videoEffectiveDurPill.textContent = `${formatTimeMMSS(effSec)} / ${formatTimeMMSS(MAX_VIDEO_SECONDS)}`;
    }
    if (!hasVid && state.isPlaying) {
      stopPlayback();
    }
    syncTitleStyleControls();
    syncSelectedSlotActionBar();
    syncCollageModeControls();
  }

  function syncCanvasDimensions() {
    const preset = Layouts.getCanvasPreset(state.canvasPresetId);
    canvas.width = preset.width;
    canvas.height = preset.height;
    syncModeAndCounters();
  }

  // --- Pointer-Based Direct Grid Reorder (Desktop Mouse + Mobile Touch) ---
  function startPointerReorder(fromIdx, clientX, clientY) {
    if (pointerReorder) cancelPointerReorder();
    const srcSlot = state.slots[fromIdx];
    if (!srcSlot) return;

    const ghost = document.createElement('div');
    ghost.className = 'dok-drag-ghost';
    ghost.textContent = `Pindah #${fromIdx + 1}`;
    ghost.style.left = clientX + 'px';
    ghost.style.top = clientY + 'px';
    document.body.appendChild(ghost);

    const srcBox = overlayEl ? overlayEl.querySelector(`.dok-ov-slot[data-slot-index="${fromIdx}"]`) : null;
    if (srcBox) srcBox.classList.add('is-dragging-source');

    pointerReorder = { fromIdx, targetIdx: null, ghost };

    const onMove = (ev) => {
      if (!pointerReorder) return;
      ev.preventDefault();
      pointerReorder.ghost.style.left = ev.clientX + 'px';
      pointerReorder.ghost.style.top = ev.clientY + 'px';

      let hitIdx = null;
      if (overlayEl) {
        overlayEl.querySelectorAll('.dok-ov-slot').forEach((node) => {
          const r = node.getBoundingClientRect();
          const inside = ev.clientX >= r.left && ev.clientX <= r.right && ev.clientY >= r.top && ev.clientY <= r.bottom;
          const idx = Number(node.dataset.slotIndex);
          if (inside && idx !== pointerReorder.fromIdx) {
            hitIdx = idx;
            node.classList.add('is-drop-target');
          } else {
            node.classList.remove('is-drop-target');
          }
        });
      }
      pointerReorder.targetIdx = hitIdx;
    };

    const onUp = () => {
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
      window.removeEventListener('pointercancel', onUp);
      if (!pointerReorder) return;
      const { fromIdx: fIdx, targetIdx: tIdx } = pointerReorder;
      cancelPointerReorder();
      if (tIdx !== null && tIdx !== fIdx) {
        swapSlots(fIdx, tIdx);
      }
    };

    window.addEventListener('pointermove', onMove, { passive: false });
    window.addEventListener('pointerup', onUp);
    window.addEventListener('pointercancel', onUp);
  }

  function cancelPointerReorder() {
    if (!pointerReorder) return;
    if (pointerReorder.ghost && pointerReorder.ghost.parentNode) {
      pointerReorder.ghost.parentNode.removeChild(pointerReorder.ghost);
    }
    if (overlayEl) {
      overlayEl.querySelectorAll('.is-dragging-source, .is-drop-target').forEach((n) => {
        n.classList.remove('is-dragging-source', 'is-drop-target');
      });
    }
    pointerReorder = null;
  }

  // --- Inline Editable Title Overlay Directly on Canvas ---
  function openInlineTitleEditor() {
    if (state.isEditingTitle || !overlayEl || !state.titleBoxCache) return;
    state.isEditingTitle = true;
    drawCollage(false, true);

    const W = canvas.width || 1080;
    const H = canvas.height || 1620;
    const tb = state.titleBoxCache;
    const zone = overlayEl.querySelector('.dok-ov-title-zone');
    if (!zone) {
      state.isEditingTitle = false;
      drawCollage(false, false);
      return;
    }

    zone.classList.add('is-editing');
    zone.innerHTML = '';

    const ta = document.createElement('textarea');
    ta.className = 'dok-inline-title-editor';
    ta.value = (els.inputDokJudul && els.inputDokJudul.value) || '';
    ta.placeholder = 'Tulis judul dokumentasi...';
    ta.setAttribute('aria-label', 'Edit Judul Dokumentasi');

    const canvasRect = canvas.getBoundingClientRect();
    const scalePx = canvasRect.width / Math.max(1, W);
    ta.style.fontSize = Math.max(11, Math.round(tb.fontSize * scalePx)) + 'px';
    ta.style.textAlign = state.titleAlign || tb.align || 'center';

    const commitTitle = () => {
      if (!state.isEditingTitle) return;
      if (els.inputDokJudul) {
        els.inputDokJudul.value = ta.value.replace(/\s+/g, ' ').trim();
      }
      state.isEditingTitle = false;
      drawCollage(false, false);
      scheduleDraftSave();
    };

    ta.addEventListener('input', () => {
      if (els.inputDokJudul) {
        els.inputDokJudul.value = ta.value;
      }
      scheduleDraftSave();
    });
    ta.addEventListener('keydown', (ev) => {
      if (ev.key === 'Escape' || (ev.key === 'Enter' && !ev.shiftKey)) {
        ev.preventDefault();
        ta.blur();
      }
    });
    ta.addEventListener('blur', commitTitle);

    zone.appendChild(ta);
    const tightHPercent = Math.max((tb.h / H) * 100, 3.8);
    zone.style.height = tightHPercent.toFixed(4) + '%';
    ta.focus();
    ta.setSelectionRange(ta.value.length, ta.value.length);
  }

  // --- Interactive Overlay: Inline Title Zone + Direct Grid Reorder Slots ---
  function syncInteractiveOverlay() {
    if (!overlayEl || state.isEditingTitle) return;
    const W = canvas.width || 1080;
    const H = canvas.height || 1620;
    const rects = state.slotRectsCache || [];
    overlayEl.innerHTML = '';
    overlayEl.classList.toggle('dok-has-pills', state.collageMode !== 'biasa');

    // 1. Inline Click-to-Edit Title Zone directly on preview
    if (state.titleBoxCache) {
      const tb = state.titleBoxCache;
      const tZone = document.createElement('div');
      tZone.className = 'dok-ov-title-zone';
      tZone.title = 'Klik untuk menulis atau mengedit judul';
      tZone.style.left = ((tb.x / W) * 100).toFixed(4) + '%';
      tZone.style.top = ((tb.y / H) * 100).toFixed(4) + '%';
      tZone.style.width = ((tb.w / W) * 100).toFixed(4) + '%';
      tZone.style.height = ((Math.max(tb.h, 48) / H) * 100).toFixed(4) + '%';
      tZone.addEventListener('click', (ev) => {
        ev.stopPropagation();
        openInlineTitleEditor();
      });
      overlayEl.appendChild(tZone);
    }

    // 2. Interactive Media Slots (Pan + Direct Pointer Reorder via #N Handle or Long-Press)
    rects.forEach((rect, idx) => {
      const item = state.slots[idx];
      const isFilled = !!item;
      const isSelected = idx === state.selectedSlotIndex;
      const isChecked = state.bulkSelected.has(idx);

      const box = document.createElement('div');
      box.className = 'dok-ov-slot';
      box.dataset.slotIndex = String(idx);
      box.dataset.filled = isFilled ? 'true' : 'false';
      box.dataset.selected = isSelected ? 'true' : 'false';
      box.dataset.bulkMode = state.bulkMode ? 'true' : 'false';
      box.dataset.bulkChecked = isChecked ? 'true' : 'false';
      box.style.left = ((rect.x / W) * 100).toFixed(4) + '%';
      box.style.top = ((rect.y / H) * 100).toFixed(4) + '%';
      box.style.width = ((rect.w / W) * 100).toFixed(4) + '%';
      box.style.height = ((rect.h / H) * 100).toFixed(4) + '%';

      // Drag-and-drop berkas langsung dari Finder/Explorer ke slot
      box.addEventListener('dragover', (e) => {
        e.preventDefault();
        box.classList.add('is-drop-target');
      });
      box.addEventListener('dragleave', () => {
        box.classList.remove('is-drop-target');
      });
      box.addEventListener('drop', async (e) => {
        e.preventDefault();
        e.stopPropagation();
        box.classList.remove('is-drop-target');
        const droppedFiles = e.dataTransfer && e.dataTransfer.files;
        if (droppedFiles && droppedFiles.length === 1) {
          await loadFileIntoSlot(droppedFiles[0], idx);
          state.selectedSlotIndex = idx;
          refreshAllUI();
          scheduleDraftSave(true);
        } else if (droppedFiles && droppedFiles.length > 1) {
          handleBulkFiles(droppedFiles);
        }
      });

      if (!isFilled) {
        box.title = `Slot #${idx + 1}`;
        box.addEventListener('click', () => {
          state.selectedSlotIndex = idx;
          replaceTargetIndex = idx;
          if (els.singleSlotInput) {
            els.singleSlotInput.value = '';
            els.singleSlotInput.click();
          }
          refreshAllUI();
        });
        overlayEl.appendChild(box);
        return;
      }

      // Filled Slot: Pan-by-Drag + Long-Press (350ms) Reorder
      let panActive = false;
      let startX = 0;
      let startY = 0;
      let origOffX = 0;
      let origOffY = 0;
      let moved = false;
      let holdTimer = null;

      box.addEventListener('pointerdown', (e) => {
        if (e.target.closest('input, label, [data-reorder-handle]')) return;
        if (e.button !== 0) return;
        state.selectedSlotIndex = idx;
        panActive = true;
        moved = false;
        startX = e.clientX;
        startY = e.clientY;
        origOffX = item.offsetX || 0;
        origOffY = item.offsetY || 0;
        box.classList.add('is-panning');
        try { box.setPointerCapture(e.pointerId); } catch (err) {}

        // Tekan tahan 350ms tanpa menggeser -> langsung aktifkan mode reorder seret pada grid
        holdTimer = setTimeout(() => {
          if (panActive && !moved && !state.bulkMode) {
            panActive = false;
            box.classList.remove('is-panning');
            try { box.releasePointerCapture(e.pointerId); } catch (err) {}
            startPointerReorder(idx, startX, startY);
          }
        }, 350);
      });

      box.addEventListener('pointermove', (e) => {
        if (!panActive) return;
        const dx = e.clientX - startX;
        const dy = e.clientY - startY;
        if (Math.abs(dx) > 4 || Math.abs(dy) > 4) {
          moved = true;
          if (holdTimer) {
            clearTimeout(holdTimer);
            holdTimer = null;
          }
        }
        if (!moved) return;
        const rectPx = box.getBoundingClientRect();
        const sensX = (dx / Math.max(40, rectPx.width)) * 180;
        const sensY = (dy / Math.max(40, rectPx.height)) * 180;
        item.offsetX = Math.max(-100, Math.min(100, Math.round(origOffX - sensX)));
        item.offsetY = Math.max(-100, Math.min(100, Math.round(origOffY - sensY)));
        drawCollage(false, true);
      });

      const endPan = (e) => {
        if (holdTimer) {
          clearTimeout(holdTimer);
          holdTimer = null;
        }
        if (!panActive) return;
        panActive = false;
        box.classList.remove('is-panning');
        try { box.releasePointerCapture(e.pointerId); } catch (err) {}
        if (!moved && state.bulkMode) {
          toggleBulkIndex(idx);
          return;
        }
        if (moved) {
          scheduleDraftSave();
        }
        syncSelectedSlotActionBar();
        syncInteractiveOverlay();
      };
      box.addEventListener('pointerup', endPan);
      box.addEventListener('pointercancel', endPan);

      // Minimal corner grip handle (#N) -> seret langsung untuk reorder di desktop & mobile!
      const topBadgeRow = document.createElement('div');
      topBadgeRow.className = 'absolute top-1 left-1 right-1 flex items-center justify-between gap-1 pointer-events-none';

      if (state.bulkMode) {
        const chkLabel = document.createElement('label');
        chkLabel.className = 'dok-ov-badge inline-flex items-center justify-center w-5 h-5 rounded cursor-pointer pointer-events-auto';
        const chk = document.createElement('input');
        chk.type = 'checkbox';
        chk.checked = isChecked;
        chk.className = 'w-3.5 h-3.5 accent-rose-600 cursor-pointer';
        chk.setAttribute('aria-label', `Pilih slot ${idx + 1}`);
        chk.addEventListener('change', (ev) => {
          ev.stopPropagation();
          toggleBulkIndex(idx, chk.checked);
        });
        chkLabel.appendChild(chk);
        topBadgeRow.appendChild(chkLabel);
      } else {
        const grip = document.createElement('span');
        grip.setAttribute('data-reorder-handle', 'true');
        grip.title = 'Seret untuk ubah urutan slot';
        grip.className = 'dok-ov-badge inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[9.5px] font-mono font-bold cursor-move pointer-events-auto select-none';
        grip.innerHTML =
          '<svg class="w-2.5 h-2.5 opacity-85" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="6" r="1.8"/><circle cx="15" cy="6" r="1.8"/><circle cx="9" cy="12" r="1.8"/><circle cx="15" cy="12" r="1.8"/><circle cx="9" cy="18" r="1.8"/><circle cx="15" cy="18" r="1.8"/></svg>' +
          '<span>#' + (idx + 1) + '</span>';
        grip.addEventListener('pointerdown', (ev) => {
          if (ev.button !== 0) return;
          ev.preventDefault();
          ev.stopPropagation();
          state.selectedSlotIndex = idx;
          startPointerReorder(idx, ev.clientX, ev.clientY);
        });
        topBadgeRow.appendChild(grip);
      }

      if (item.type === 'video') {
        const vTag = document.createElement('span');
        vTag.className = 'dok-ov-badge inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-mono font-bold text-orange-300';
        vTag.textContent = 'VID';
        topBadgeRow.appendChild(vTag);
      }

      box.appendChild(topBadgeRow);
      overlayEl.appendChild(box);
    });

    // 3. Klik-untuk-Edit Pil Label di tepi atas slot (khusus mode Gabungan Berlabel & Kolase Berlabel)
    if (state.collageMode !== 'biasa' && Array.isArray(state.labelPillsCache)) {
      state.labelPillsCache.forEach((pill) => {
        if (!pill || !pill.w || !pill.h) return;
        const pBtn = document.createElement('div');
        pBtn.className = 'dok-ov-label-pill';
        pBtn.title = `Klik untuk edit label Slot #${pill.index + 1}`;
        pBtn.style.left = ((pill.x / W) * 100).toFixed(4) + '%';
        pBtn.style.top = ((pill.y / H) * 100).toFixed(4) + '%';
        pBtn.style.width = ((pill.w / W) * 100).toFixed(4) + '%';
        pBtn.style.height = ((pill.h / H) * 100).toFixed(4) + '%';
        pBtn.addEventListener('click', (ev) => {
          ev.stopPropagation();
          openInlineLabelEditor(pill);
        });
        overlayEl.appendChild(pBtn);
      });
    }
  }

  function openInlineLabelEditor(pill) {
    if (!overlayEl || !pill) return;
    const oldInp = overlayEl.querySelector('.dok-inline-label-input');
    if (oldInp) oldInp.remove();
    const W = canvas.width || 1080;
    const H = canvas.height || 1620;
    const idx = pill.index;
    state.selectedSlotIndex = idx;

    const inp = document.createElement('input');
    inp.type = 'text';
    inp.maxLength = 80;
    inp.className = 'dok-inline-label-input';
    inp.value = String(state.slotLabels[idx] || '');
    inp.placeholder = `Label #${idx + 1}`;
    inp.style.left = (((pill.x - 10) / W) * 100).toFixed(4) + '%';
    inp.style.top = ((pill.y / H) * 100).toFixed(4) + '%';
    inp.style.width = ((Math.min(W - pill.x + 10, Math.max(pill.w + 20, W * 0.22)) / W) * 100).toFixed(4) + '%';
    inp.style.height = ((Math.max(pill.h, 28) / H) * 100).toFixed(4) + '%';
    inp.style.fontSize = Math.max(10, Math.round(pill.fontSize * (canvas.getBoundingClientRect().width / Math.max(1, W)))) + 'px';

    const commit = () => {
      state.slotLabels[idx] = inp.value.trim();
      if (els.inputSelectedSlotLabel && state.selectedSlotIndex === idx) {
        els.inputSelectedSlotLabel.value = state.slotLabels[idx];
      }
      const listInp = els.slotLabelsList ? els.slotLabelsList.querySelector(`[data-slot-label-idx="${idx}"]`) : null;
      if (listInp) listInp.value = state.slotLabels[idx];
      inp.remove();
      drawCollage(false, false);
      scheduleDraftSave();
    };
    inp.addEventListener('input', () => {
      state.slotLabels[idx] = inp.value;
      const listInp = els.slotLabelsList ? els.slotLabelsList.querySelector(`[data-slot-label-idx="${idx}"]`) : null;
      if (listInp) listInp.value = inp.value;
      drawCollage(false, true);
    });
    inp.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter' || ev.key === 'Escape') {
        ev.preventDefault();
        inp.blur();
      }
    });
    inp.addEventListener('blur', commit);
    overlayEl.appendChild(inp);
    inp.focus();
    inp.select();
  }

  function toggleBulkIndex(idx, forcedState) {
    if (!state.slots[idx]) return;
    const shouldCheck = typeof forcedState === 'boolean' ? forcedState : !state.bulkSelected.has(idx);
    if (shouldCheck) {
      state.bulkSelected.add(idx);
    } else {
      state.bulkSelected.delete(idx);
    }
    syncModeAndCounters();
    syncInteractiveOverlay();
  }

  function refreshAllUI() {
    syncModeAndCounters();
    drawCollage(false);
  }

  function releaseSlotResources(slot) {
    if (!slot) return;
    if (slot.type === 'video' && slot.el) {
      try { slot.el.pause(); } catch (e) {}
    }
    if (slot._previewGain) {
      try { slot._previewGain.disconnect(); } catch (e) {}
      slot._previewGain = null;
    }
    if (slot._recordGain) {
      try { slot._recordGain.disconnect(); } catch (e) {}
      slot._recordGain = null;
    }
    if (slot.isObjectUrl && slot.url) {
      try { URL.revokeObjectURL(slot.url); } catch (e) {}
    }
  }

  // --- Media Loading ---
  function loadFileIntoSlot(file, index, presetMeta) {
    if (!file) return Promise.resolve();
    const fname = (presetMeta && presetMeta.name) || file.name || `media_${index + 1}`;
    const ftype = file.type || '';
    const isVideo = (presetMeta && presetMeta.type === 'video') || ftype.startsWith('video/') || /\.(mp4|webm|mov|m4v|3gp|mkv)$/i.test(fname);
    const isImage = (presetMeta && presetMeta.type === 'image') || ftype.startsWith('image/') || /\.(jpg|jpeg|png|webp|gif)$/i.test(fname);
    if (!isVideo && !isImage) {
      notify(`Berkas "${fname}" bukan format foto atau video yang didukung.`, 'error');
      return Promise.resolve();
    }

    releaseSlotResources(state.slots[index]);
    const objUrl = URL.createObjectURL(file);

    if (isImage) {
      return new Promise((resolve) => {
        const img = new Image();
        img.onload = () => {
          state.slots[index] = {
            type: 'image',
            el: img,
            url: objUrl,
            isObjectUrl: true,
            file: file,
            serverPath: (presetMeta && presetMeta.serverPath) || null,
            name: fname,
            fitMode: (presetMeta && ['cover', 'contain'].includes(presetMeta.fitMode)) ? presetMeta.fitMode : '',
            zoom: presetMeta ? Math.max(1, Math.min(3, Number(presetMeta.zoom) || 1)) : 1,
            offsetX: presetMeta ? Math.max(-100, Math.min(100, Number(presetMeta.offsetX) || 0)) : 0,
            offsetY: presetMeta ? Math.max(-100, Math.min(100, Number(presetMeta.offsetY) || 0)) : 0,
          };
          if (presetMeta && typeof presetMeta.label === 'string' && !String(state.slotLabels[index] || '').trim()) {
            state.slotLabels[index] = presetMeta.label;
          }
          resolve();
        };
        img.onerror = () => {
          URL.revokeObjectURL(objUrl);
          notify(`Gagal membaca gambar "${fname}".`, 'error');
          resolve();
        };
        img.src = objUrl;
      });
    }

    return new Promise((resolve) => {
      const video = document.createElement('video');
      video.crossOrigin = 'anonymous';
      video.preload = 'metadata';
      video.loop = true;
      video.playsInline = true;
      video.src = objUrl;

      const existingVideos = activeSlotsSlice().filter((s, i) => i !== index && s && s.type === 'video');
      const hasAudible = existingVideos.some((s) => !s.muted);
      const initialMuted = (presetMeta && typeof presetMeta.muted === 'boolean') ? presetMeta.muted : hasAudible;
      video.muted = initialMuted;

      let settled = false;
      const finish = () => {
        if (settled) return;
        settled = true;
        const dur = Number.isFinite(video.duration) && video.duration > 0
          ? video.duration
          : ((presetMeta && Number(presetMeta.duration) > 0) ? Number(presetMeta.duration) : 10);
        const initTrimStart = presetMeta ? Math.max(0, Math.min(dur - 0.1, Number(presetMeta.trimStart) || 0)) : 0;
        let initTrimEnd = (presetMeta && presetMeta.trimEnd !== null && presetMeta.trimEnd !== undefined && Number(presetMeta.trimEnd) > initTrimStart)
          ? Math.min(dur, Number(presetMeta.trimEnd))
          : Math.min(dur, initTrimStart + MAX_VIDEO_SECONDS);
        if ((initTrimEnd - initTrimStart) > MAX_VIDEO_SECONDS) {
          initTrimEnd = Math.min(dur, initTrimStart + MAX_VIDEO_SECONDS);
        }
        const startT = Math.min(initTrimEnd, Math.max(initTrimStart, presetMeta && Number(presetMeta.videoTime) ? Number(presetMeta.videoTime) : (initTrimStart + (dur > 1 ? 0.2 : 0))));
        state.slots[index] = {
          type: 'video',
          el: video,
          url: objUrl,
          isObjectUrl: true,
          file: file,
          serverPath: (presetMeta && presetMeta.serverPath) || null,
          name: fname,
          zoom: presetMeta ? Math.max(1, Math.min(3, Number(presetMeta.zoom) || 1)) : 1,
          offsetX: presetMeta ? Math.max(-100, Math.min(100, Number(presetMeta.offsetX) || 0)) : 0,
          offsetY: presetMeta ? Math.max(-100, Math.min(100, Number(presetMeta.offsetY) || 0)) : 0,
          muted: initialMuted,
          videoTime: startT,
          duration: dur,
          trimStart: Math.round(initTrimStart * 100) / 100,
          trimEnd: Math.round(initTrimEnd * 100) / 100,
        };
        try { video.currentTime = startT; } catch (e) {}
        resolve();
      };

      video.addEventListener('loadeddata', finish, { once: true });
      video.addEventListener('canplay', finish, { once: true });
      video.addEventListener('loadedmetadata', finish, { once: true });
      video.addEventListener('seeked', () => {
        if (!state.isPlaying) drawCollage(false, true);
      });
      video.addEventListener('error', () => {
        if (settled) return;
        settled = true;
        URL.revokeObjectURL(objUrl);
        notify(`Format video "${fname}" tidak dapat diputar di browser ini.`, 'error');
        resolve();
      }, { once: true });
      setTimeout(finish, 8000);
      video.load();
    });
  }

  function loadRemoteSlotIntoSlot(slotMeta, index) {
    if (!slotMeta || !slotMeta.url) return Promise.resolve();
    releaseSlotResources(state.slots[index]);
    const isVideo = slotMeta.type === 'video';
    const remoteUrl = slotMeta.url;

    if (!isVideo) {
      return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
          state.slots[index] = {
            type: 'image',
            el: img,
            url: remoteUrl,
            isObjectUrl: false,
            file: null,
            serverPath: slotMeta.path || slotMeta.serverPath || null,
            name: slotMeta.name || `Slot ${index + 1}`,
            fitMode: ['cover', 'contain'].includes(slotMeta.fitMode) ? slotMeta.fitMode : '',
            zoom: Math.max(1, Math.min(3, Number(slotMeta.zoom) || 1)),
            offsetX: Math.max(-100, Math.min(100, Number(slotMeta.offsetX) || 0)),
            offsetY: Math.max(-100, Math.min(100, Number(slotMeta.offsetY) || 0)),
          };
          if (typeof slotMeta.label === 'string') {
            state.slotLabels[index] = slotMeta.label;
          }
          resolve();
        };
        img.onerror = () => resolve();
        img.src = remoteUrl;
      });
    }

    return new Promise((resolve) => {
      const video = document.createElement('video');
      video.crossOrigin = 'anonymous';
      video.preload = 'metadata';
      video.loop = true;
      video.playsInline = true;
      video.src = remoteUrl;
      const isMuted = slotMeta.muted !== false;
      video.muted = isMuted;

      let settled = false;
      const finish = () => {
        if (settled) return;
        settled = true;
        const dur = Number.isFinite(video.duration) && video.duration > 0
          ? video.duration
          : (Number(slotMeta.duration) > 0 ? Number(slotMeta.duration) : 10);
        const tStart = Math.max(0, Math.min(dur - 0.1, Number(slotMeta.trimStart) || 0));
        let tEnd = (slotMeta.trimEnd !== null && slotMeta.trimEnd !== undefined && Number(slotMeta.trimEnd) > tStart)
          ? Math.min(dur, Number(slotMeta.trimEnd))
          : Math.min(dur, tStart + MAX_VIDEO_SECONDS);
        if ((tEnd - tStart) > MAX_VIDEO_SECONDS) {
          tEnd = Math.min(dur, tStart + MAX_VIDEO_SECONDS);
        }
        const startT = Math.min(tEnd, Math.max(tStart, Number(slotMeta.videoTime) || (tStart + (dur > 1 ? 0.2 : 0))));
        state.slots[index] = {
          type: 'video',
          el: video,
          url: remoteUrl,
          isObjectUrl: false,
          file: null,
          serverPath: slotMeta.path || slotMeta.serverPath || null,
          name: slotMeta.name || `Video ${index + 1}`,
          zoom: Math.max(1, Math.min(3, Number(slotMeta.zoom) || 1)),
          offsetX: Math.max(-100, Math.min(100, Number(slotMeta.offsetX) || 0)),
          offsetY: Math.max(-100, Math.min(100, Number(slotMeta.offsetY) || 0)),
          muted: isMuted,
          videoTime: startT,
          duration: dur,
          trimStart: Math.round(tStart * 100) / 100,
          trimEnd: Math.round(tEnd * 100) / 100,
        };
        try { video.currentTime = startT; } catch (e) {}
        resolve();
      };

      video.addEventListener('loadeddata', finish, { once: true });
      video.addEventListener('canplay', finish, { once: true });
      video.addEventListener('loadedmetadata', finish, { once: true });
      video.addEventListener('seeked', () => {
        if (!state.isPlaying) drawCollage(false, true);
      });
      video.addEventListener('error', () => {
        if (settled) return;
        settled = true;
        resolve();
      }, { once: true });
      setTimeout(finish, 10000);
      video.load();
    });
  }

  async function handleBulkFiles(fileList) {
    const files = Array.from(fileList || []).filter((f) =>
      f.type.startsWith('image/') || f.type.startsWith('video/') || /\.(jpg|jpeg|png|webp|gif|mp4|webm|mov|m4v|3gp|mkv)$/i.test(f.name)
    );
    if (!files.length) return;

    const currentFilled = filledSlotCount();
    if (currentFilled === 0 && files.length >= Layouts.MIN_SLOTS && files.length <= Layouts.MAX_SLOTS && files.length !== state.slotCount) {
      setSlotCount(files.length);
    }

    let cursor = 0;
    let firstLoadedIdx = null;
    const tasks = [];
    for (const file of files) {
      while (cursor < state.slotCount && state.slots[cursor]) {
        cursor++;
      }
      if (cursor >= state.slotCount) {
        if (state.slotCount < Layouts.MAX_SLOTS) {
          setSlotCount(Math.min(Layouts.MAX_SLOTS, state.slotCount + 1));
        } else {
          break;
        }
      }
      const targetIdx = cursor;
      if (firstLoadedIdx === null) firstLoadedIdx = targetIdx;
      cursor++;
      tasks.push(loadFileIntoSlot(file, targetIdx));
    }

    await Promise.all(tasks);
    if (firstLoadedIdx !== null) {
      state.selectedSlotIndex = firstLoadedIdx;
    }
    refreshAllUI();
    scheduleDraftSave(true);

    const longVid = activeSlotsSlice().find((s) => s && s.type === 'video' && s.duration > MAX_VIDEO_SECONDS + 0.5);
    if (longVid) {
      notify(`${tasks.length} media dimuat. Video > 3 menit disetel 00:00–03:00 (buka Trim untuk mengubah).`, 'info');
    } else {
      notify(`${tasks.length} media berhasil dimuat.`, 'success');
    }
  }

  function captureUndoSnapshot(indices) {
    const items = [];
    (indices || []).forEach((idx) => {
      const s = state.slots[idx];
      if (!s) return;
      items.push({
        index: idx,
        type: s.type === 'video' ? 'video' : 'image',
        name: s.name || `Slot ${idx + 1}`,
        file: s.file || null,
        serverPath: s.serverPath || null,
        remoteUrl: (!s.isObjectUrl && s.url) ? s.url : null,
        zoom: Number(s.zoom) || 1,
        offsetX: Number(s.offsetX) || 0,
        offsetY: Number(s.offsetY) || 0,
        muted: s.muted !== false,
        videoTime: Number(s.videoTime) || 0,
        duration: Number(s.duration) || 0,
        trimStart: Number(s.trimStart) || 0,
        trimEnd: (s.trimEnd !== null && s.trimEnd !== undefined) ? Number(s.trimEnd) : null,
      });
    });
    return items;
  }

  function showUndoBar(items, labelText) {
    if (!Array.isArray(items) || !items.length) return;
    state.lastDeletedSnapshot = items;
    if (els.undoSlotLabel) els.undoSlotLabel.textContent = labelText || 'Media slot dihapus.';
    if (els.undoSlotBar) els.undoSlotBar.classList.remove('hidden');
  }

  function hideUndoBar() {
    state.lastDeletedSnapshot = null;
    if (els.undoSlotBar) els.undoSlotBar.classList.add('hidden');
  }

  async function undoLastSlotDeletion() {
    const snap = state.lastDeletedSnapshot;
    if (!Array.isArray(snap) || !snap.length) return;
    hideUndoBar();

    const maxIdx = snap.reduce((m, it) => Math.max(m, it.index), 0);
    if (maxIdx >= state.slotCount) {
      ensureSlotsLength(Math.min(Layouts.MAX_SLOTS, maxIdx + 1));
    }

    const tasks = [];
    snap.forEach((it) => {
      if (it.index < 0 || it.index >= state.slots.length) return;
      if (it.file && typeof it.file === 'object') {
        tasks.push(loadFileIntoSlot(it.file, it.index, it));
      } else if (it.remoteUrl || it.serverPath) {
        const url = it.remoteUrl || ((window.BASE_URL || '') + '/' + String(it.serverPath).replace(/^\/+/, ''));
        tasks.push(loadRemoteSlotIntoSlot(Object.assign({}, it, { url, path: it.serverPath }), it.index));
      }
    });
    if (tasks.length > 0) {
      await Promise.all(tasks);
    }
    state.selectedSlotIndex = snap[0].index;
    refreshAllUI();
    scheduleDraftSave(true);
    notify(snap.length === 1 ? `Slot #${snap[0].index + 1} berhasil dikembalikan.` : `${snap.length} slot media berhasil dikembalikan.`, 'success');
  }

  function clearSlot(idx) {
    const existing = state.slots[idx];
    if (!existing) return;
    const snap = captureUndoSnapshot([idx]);
    releaseSlotResources(existing);
    state.slots[idx] = null;
    state.bulkSelected.delete(idx);
    refreshAllUI();
    showUndoBar(snap, `Slot #${idx + 1} dihapus.`);
    if (filledSlotCount() === 0 && !(cfg.editDoc && cfg.editDoc.id)) {
      clearDraftStorage();
    } else {
      scheduleDraftSave(true);
    }
  }

  function clearSelectedBulkSlots() {
    if (state.bulkSelected.size === 0) return;
    const indices = Array.from(state.bulkSelected).sort((a, b) => a - b);
    const snap = captureUndoSnapshot(indices);
    const count = snap.length;
    indices.forEach((idx) => {
      releaseSlotResources(state.slots[idx]);
      state.slots[idx] = null;
    });
    state.bulkSelected.clear();
    if (filledSlotCount() === 0) {
      state.bulkMode = false;
      if (!(cfg.editDoc && cfg.editDoc.id)) {
        clearDraftStorage();
      } else {
        scheduleDraftSave(true);
      }
    } else {
      scheduleDraftSave(true);
    }
    refreshAllUI();
    if (count > 0) {
      showUndoBar(snap, `${count} slot media dihapus.`);
      notify(`${count} slot media dihapus.`, 'success');
    }
  }

  function clearAllSlots() {
    stopPlayback();
    const indices = [];
    for (let i = 0; i < state.slots.length; i++) {
      if (state.slots[i]) indices.push(i);
    }
    const snap = captureUndoSnapshot(indices);
    for (let i = 0; i < state.slots.length; i++) {
      releaseSlotResources(state.slots[i]);
      state.slots[i] = null;
    }
    state.bulkSelected.clear();
    state.bulkMode = false;
    if (snap.length > 0) {
      showUndoBar(snap, `Semua media (${snap.length} slot) dihapus.`);
    }
    if (cfg.editDoc && cfg.editDoc.id) {
      scheduleDraftSave(true);
    } else {
      clearDraftStorage();
    }
    refreshAllUI();
  }

  function swapSlots(idxA, idxB) {
    if (idxA < 0 || idxB < 0 || idxA >= state.slotCount || idxB >= state.slotCount || idxA === idxB) return;
    ensureSlotsLength(state.slotCount);
    const tmp = state.slots[idxA];
    state.slots[idxA] = state.slots[idxB];
    state.slots[idxB] = tmp;
    const tmpLabel = state.slotLabels[idxA];
    state.slotLabels[idxA] = state.slotLabels[idxB];
    state.slotLabels[idxB] = tmpLabel;
    const hadA = state.bulkSelected.has(idxA);
    const hadB = state.bulkSelected.has(idxB);
    state.bulkSelected.delete(idxA);
    state.bulkSelected.delete(idxB);
    if (hadA) state.bulkSelected.add(idxB);
    if (hadB) state.bulkSelected.add(idxA);
    state.selectedSlotIndex = idxB;
    refreshAllUI();
    scheduleDraftSave(true);
    notify(`Urutan Slot #${idxA + 1} dan #${idxB + 1} ditukar.`, 'success');
  }

  function setCollageMode(mode, silent) {
    const clean = ['biasa', 'gabungan', 'berlabel'].includes(mode) ? mode : 'biasa';
    state.collageMode = clean;
    if (!silent) {
      if (clean === 'gabungan') {
        state.slotOrientation = 'portrait';
        state.fitMode = 'contain';
        if (filledSlotCount() === 0) {
          state.slotCount = 8;
          ensureSlotsLength(8);
          els.slotCountBtns.forEach((b) => { b.dataset.active = Number(b.dataset.slotCount) === 8 ? 'true' : 'false'; });
        }
      } else if (clean === 'berlabel') {
        state.fitMode = 'cover';
        if (filledSlotCount() === 0) {
          state.slotCount = 10;
          ensureSlotsLength(10);
          els.slotCountBtns.forEach((b) => { b.dataset.active = Number(b.dataset.slotCount) === 10 ? 'true' : 'false'; });
        }
      } else {
        state.fitMode = 'cover';
      }
      state.layoutId = Layouts.getRecommendedLayoutId(state.slotCount, state.orientation, state.slotOrientation, state.collageMode);
    }
    syncCollageModeControls();
    renderLayoutVariants();
    refreshAllUI();
    if (!silent) scheduleDraftSave();
  }

  function setSlotOrientation(slotOrient, silent) {
    const clean = slotOrient === 'portrait' ? 'portrait' : 'landscape';
    state.slotOrientation = clean;
    state.layoutId = Layouts.getRecommendedLayoutId(state.slotCount, state.orientation, clean, state.collageMode);
    syncCollageModeControls();
    renderLayoutVariants();
    refreshAllUI();
    if (!silent) scheduleDraftSave();
  }

  function setFitMode(fit, silent) {
    state.fitMode = fit === 'contain' ? 'contain' : 'cover';
    syncCollageModeControls();
    drawCollage(false, true);
    if (!silent) scheduleDraftSave();
  }

  function setStyle(styleId) {
    state.styleId = styleId === 'editorial_modern' ? 'editorial_modern' : 'klasik_kpp';
    els.styleBtns.forEach((b) => {
      b.dataset.active = b.dataset.styleId === state.styleId ? 'true' : 'false';
    });
    drawCollage(false);
    scheduleDraftSave();
  }

  function setSlotCount(newCount) {
    const clamped = Layouts.clampSlotCount(newCount);
    state.slotCount = clamped;
    ensureSlotsLength(clamped);
    state.layoutId = Layouts.getRecommendedLayoutId(clamped, state.orientation, state.slotOrientation, state.collageMode);
    els.slotCountBtns.forEach((b) => {
      b.dataset.active = Number(b.dataset.slotCount) === clamped ? 'true' : 'false';
    });
    renderLayoutVariants();
    refreshAllUI();
    scheduleDraftSave();
  }

  function setOrientation(orient) {
    state.orientation = orient;
    els.orientTabs.forEach((t) => {
      const active = t.dataset.orient === orient;
      t.dataset.active = active ? 'true' : 'false';
      t.className = active
        ? 'dok-orient-tab h-7 rounded-lg text-[11px] font-bold bg-white dark:bg-slate-900 text-orange-700 dark:text-orange-400 shadow-xs transition cursor-pointer'
        : 'dok-orient-tab h-7 rounded-lg text-[11px] font-semibold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition cursor-pointer';
    });
    const firstPreset = Layouts.CANVAS_PRESETS.find((p) => p.orientation === orient);
    if (firstPreset) {
      state.canvasPresetId = firstPreset.id;
    }
    state.layoutId = Layouts.getRecommendedLayoutId(state.slotCount, orient, state.slotOrientation, state.collageMode);
    syncCanvasDimensions();
    renderCanvasPresetButtons();
    renderLayoutVariants();
    drawCollage(false);
    scheduleDraftSave();
  }

  // --- Video Trim Modal Logic (Single-Track Dual-Thumb Slider, Maks 3 Menit) ---
  function updateTrimModalVisuals() {
    if (!els.trimStartRange || !els.trimEndRange) return;
    const maxDur = Math.max(0.5, Number(els.trimStartRange.max) || 10);
    const s = Math.max(0, Number(els.trimStartRange.value) || 0);
    const e = Math.max(s + 0.5, Math.min(maxDur, Number(els.trimEndRange.value) || maxDur));
    const selDur = Math.max(0.5, e - s);

    // Atur z-index dinamis agar 2 titik slider tidak pernah saling mengunci di ujung
    els.trimStartRange.style.zIndex = (s >= maxDur * 0.85) ? '5' : '3';
    els.trimEndRange.style.zIndex = '4';

    if (els.trimStartLabel) els.trimStartLabel.textContent = formatTimeMMSS(s, true);
    if (els.trimEndLabel) els.trimEndLabel.textContent = formatTimeMMSS(e, true);
    if (els.trimDurationBadge) {
      els.trimDurationBadge.textContent = `${formatTimeMMSS(selDur)} / ${formatTimeMMSS(MAX_VIDEO_SECONDS)}`;
    }
    if (els.trimSelectionTrack) {
      const leftPct = (s / maxDur) * 100;
      const widthPct = Math.max(1, ((e - s) / maxDur) * 100);
      els.trimSelectionTrack.style.left = `${leftPct.toFixed(2)}%`;
      els.trimSelectionTrack.style.width = `${widthPct.toFixed(2)}%`;
    }
  }

  function stopTrimPreviewPlayback() {
    if (state.trimPreviewLoopId) {
      clearInterval(state.trimPreviewLoopId);
      state.trimPreviewLoopId = null;
    }
    if (els.trimPreviewVideo) {
      try { els.trimPreviewVideo.pause(); } catch (err) {}
    }
    syncTrimPlayIconUI(false);
  }

  function openVideoTrimModal(slotIdx) {
    const slot = state.slots[slotIdx];
    if (!slot || slot.type !== 'video' || !els.videoTrimModal || !els.trimPreviewVideo) return;
    stopPlayback();
    stopTrimPreviewPlayback();

    state.trimSlotIndex = slotIdx;
    const rng = getEffectiveClipRange(slot);
    const srcDur = Math.max(1, rng.sourceDur);

    if (els.trimModalTitle) {
      els.trimModalTitle.textContent = `Potong Video — Slot #${slotIdx + 1}`;
    }

    els.trimStartRange.min = '0';
    els.trimStartRange.max = String(Math.round(srcDur * 10) / 10);
    els.trimStartRange.value = String(Math.round(rng.start * 10) / 10);

    els.trimEndRange.min = '0';
    els.trimEndRange.max = String(Math.round(srcDur * 10) / 10);
    els.trimEndRange.value = String(Math.round(rng.end * 10) / 10);

    els.trimPreviewVideo.src = slot.url;
    els.trimPreviewVideo.muted = false;
    els.trimPreviewVideo.onloadedmetadata = () => {
      try { els.trimPreviewVideo.currentTime = rng.start; } catch (e) {}
    };

    updateTrimModalVisuals();
    els.videoTrimModal.classList.remove('hidden');
    els.videoTrimModal.classList.add('flex');
  }

  function closeVideoTrimModal() {
    stopTrimPreviewPlayback();
    if (els.trimPreviewVideo) {
      els.trimPreviewVideo.removeAttribute('src');
      els.trimPreviewVideo.load();
    }
    state.trimSlotIndex = null;
    if (els.videoTrimModal) {
      els.videoTrimModal.classList.add('hidden');
      els.videoTrimModal.classList.remove('flex');
    }
  }

  function applyVideoTrimFromModal() {
    const idx = state.trimSlotIndex;
    const slot = idx !== null ? state.slots[idx] : null;
    if (!slot || slot.type !== 'video') {
      closeVideoTrimModal();
      return;
    }
    const maxDur = Math.max(0.5, slot.duration || Number(els.trimEndRange.max) || 10);
    let s = Math.max(0, Number(els.trimStartRange.value) || 0);
    let e = Math.max(s + 0.5, Math.min(maxDur, Number(els.trimEndRange.value) || maxDur));
    if ((e - s) > MAX_VIDEO_SECONDS) {
      e = Math.min(maxDur, s + MAX_VIDEO_SECONDS);
    }
    slot.trimStart = Math.round(s * 100) / 100;
    slot.trimEnd = Math.round(e * 100) / 100;
    slot.videoTime = slot.trimStart;
    if (slot.el) {
      try { slot.el.currentTime = slot.trimStart; } catch (err) {}
    }
    closeVideoTrimModal();
    refreshAllUI();
    scheduleDraftSave(true);
    notify(`Potongan video Slot #${idx + 1} diterapkan (${formatTimeMMSS(slot.trimStart)}–${formatTimeMMSS(slot.trimEnd)}).`, 'success');
  }

  // --- Shared Vector Drawing Helpers ---
  function roundRectPath(c, x, y, w, h, r) {
    const rad = Math.min(r, w / 2, h / 2);
    c.beginPath();
    c.moveTo(x + rad, y);
    c.arcTo(x + w, y, x + w, y + h, rad);
    c.arcTo(x + w, y + h, x, y + h, rad);
    c.arcTo(x, y + h, x, y, rad);
    c.arcTo(x, y, x + w, y, rad);
    c.closePath();
  }

  function drawSocialIcon(c, kind, cx, cy, size, color) {
    const r = size / 2;
    c.save();
    c.strokeStyle = color || '#FFFFFF';
    c.fillStyle = color || '#FFFFFF';
    c.lineWidth = Math.max(1.8, size * 0.09);

    if (kind === 'ig') {
      roundRectPath(c, cx - r, cy - r, size, size, size * 0.28);
      c.stroke();
      c.beginPath();
      c.arc(cx, cy, size * 0.22, 0, Math.PI * 2);
      c.stroke();
      c.beginPath();
      c.arc(cx + size * 0.28, cy - size * 0.28, size * 0.06, 0, Math.PI * 2);
      c.fill();
    } else if (kind === 'fb') {
      c.beginPath();
      c.arc(cx, cy, r, 0, Math.PI * 2);
      c.stroke();
      c.font = `700 ${Math.round(size * 0.72)}px Arial, sans-serif`;
      c.textAlign = 'center';
      c.textBaseline = 'middle';
      c.fillText('f', cx, cy + size * 0.05);
    } else {
      c.lineCap = 'round';
      c.beginPath();
      c.moveTo(cx - r * 0.72, cy - r * 0.72);
      c.lineTo(cx + r * 0.72, cy + r * 0.72);
      c.moveTo(cx + r * 0.72, cy - r * 0.72);
      c.lineTo(cx - r * 0.72, cy + r * 0.72);
      c.stroke();
    }
    c.restore();
  }

  function collectFormTexts() {
    const hdr = cfg.officialHeader || {};
    const ftr = cfg.officialFooter || {};
    const telpVal = String(hdr.telp || '0401 3196 557').trim();
    const waVal = String(hdr.wa || '').trim();
    const general = isGeneralMode();
    return {
      hari: (els.inputDokHari && els.inputDokHari.value.trim()) || (general ? 'KEGIATAN' : (cfg.hariLabel || 'H1')),
      tanggal: (els.inputDokTanggal && els.inputDokTanggal.value.trim()) || cfg.tanggalDefault || '',
      judul: (els.inputDokJudul && els.inputDokJudul.value.trim()) || (general ? 'Dokumentasi Kegiatan KPP Kelas A Kendari' : (cfg.judulDefault || 'Dokumentasi Operasi SAR')),
      namaSatker: String(hdr.nama || 'KANTOR PENCARIAN DAN PERTOLONGAN KELAS A KENDARI').trim(),
      alamat: String(hdr.alamat || '').trim(),
      emergencyLine: Layouts.formatEmergencyLine(telpVal, waVal),
      email: String(hdr.email || '').trim(),
      web: String(ftr.web || '').trim(),
      socials: [
        { kind: 'ig', label: String(ftr.ig || '').trim() },
        { kind: 'fb', label: String(ftr.fb || '').trim() },
        { kind: 'x', label: String(ftr.x || '').trim() },
      ].filter((s) => s.label !== ''),
    };
  }

  // Semua 3 logo KOP resmi aktif baku tanpa checkbox
  function getActiveLogos() {
    const list = [];
    if (state.logoImages.logo1) list.push(state.logoImages.logo1);
    if (state.logoImages.logo2) list.push(state.logoImages.logo2);
    if (state.logoImages.logo3) list.push(state.logoImages.logo3);
    return list;
  }

  function drawAlignedTitle(c, lines, align, boxX, boxW, startY, lineH, color, forExport) {
    if (!forExport && state.isEditingTitle) {
      return;
    }
    c.fillStyle = color;
    c.textAlign = align;
    c.textBaseline = 'top';
    const anchorX = align === 'left'
      ? boxX
      : (align === 'right' ? (boxX + boxW) : (boxX + Math.round(boxW / 2)));
    lines.forEach((line, idx) => {
      c.fillText(line, anchorX, startY + idx * lineH, boxW);
    });
  }

  function drawMediaSlots(c, rects, W, H, scaleBase, forExport, frameBorderColor, cutoutVideoSlots) {
    rects.forEach((rect, idx) => {
      const slot = state.slots[idx];
      const isVideoCutout = Boolean(cutoutVideoSlots && slot && slot.type === 'video');

      c.save();
      c.shadowColor = 'rgba(15, 23, 42, 0.16)';
      c.shadowBlur = Math.round(14 * scaleBase);
      c.shadowOffsetX = 0;
      c.shadowOffsetY = Math.round(5 * scaleBase);
      c.fillStyle = '#E2E8F0';
      roundRectPath(c, rect.x, rect.y, rect.w, rect.h, rect.radius);
      c.fill();
      c.restore();

      if (isVideoCutout) {
        c.save();
        c.globalCompositeOperation = 'destination-out';
        c.fillStyle = '#000000';
        roundRectPath(c, rect.x, rect.y, rect.w, rect.h, rect.radius);
        c.fill();
        c.restore();
      } else {
        c.save();
        c.imageSmoothingEnabled = true;
        c.imageSmoothingQuality = 'high';
        roundRectPath(c, rect.x, rect.y, rect.w, rect.h, rect.radius);
        c.clip();

        if (slot && slot.el) {
          const mw = slot.type === 'video' ? slot.el.videoWidth : slot.el.naturalWidth;
          const mh = slot.type === 'video' ? slot.el.videoHeight : slot.el.naturalHeight;
          const effectiveFit = (slot.fitMode && ['cover', 'contain'].includes(slot.fitMode))
            ? slot.fitMode
            : state.fitMode;
          if (mw > 0 && mh > 0) {
            if (effectiveFit === 'contain') {
              c.fillStyle = '#FFFFFF';
              c.fillRect(rect.x, rect.y, rect.w, rect.h);
              const dst = Layouts.computeContainDrawRect(mw, mh, rect.w, rect.h, slot.zoom, slot.offsetX, slot.offsetY);
              c.drawImage(slot.el, rect.x + dst.dx, rect.y + dst.dy, dst.dw, dst.dh);
            } else {
              const crop = Layouts.computeCoverCrop(mw, mh, rect.w, rect.h, slot.zoom, slot.offsetX, slot.offsetY);
              c.drawImage(slot.el, crop.sx, crop.sy, crop.sw, crop.sh, rect.x, rect.y, rect.w, rect.h);
            }
          } else {
            c.fillStyle = '#0F172A';
            c.fillRect(rect.x, rect.y, rect.w, rect.h);
          }
        } else {
          c.fillStyle = '#F1F5F9';
          c.fillRect(rect.x, rect.y, rect.w, rect.h);
          if (!forExport) {
            c.strokeStyle = '#CBD5E1';
            c.lineWidth = Math.max(2, Math.round(3 * scaleBase));
            c.setLineDash([Math.round(10 * scaleBase), Math.round(8 * scaleBase)]);
            roundRectPath(c, rect.x + 6 * scaleBase, rect.y + 6 * scaleBase, rect.w - 12 * scaleBase, rect.h - 12 * scaleBase, Math.max(6, rect.radius - 4));
            c.stroke();
            c.setLineDash([]);

            c.fillStyle = '#64748B';
            c.font = `700 ${Math.round(Math.max(16 * scaleBase, Math.min(rect.w, rect.h) * 0.105))}px "Plus Jakarta Sans", Arial, sans-serif`;
            c.textAlign = 'center';
            c.textBaseline = 'middle';
            c.fillText(`Slot ${idx + 1}`, rect.x + rect.w / 2, rect.y + rect.h / 2 - Math.round(10 * scaleBase));
            c.font = `500 ${Math.round(Math.max(12 * scaleBase, Math.min(rect.w, rect.h) * 0.065))}px "Plus Jakarta Sans", Arial, sans-serif`;
            c.fillText('+ Media', rect.x + rect.w / 2, rect.y + rect.h / 2 + Math.round(14 * scaleBase));
          }
        }
        c.restore();
      }

      c.save();
      roundRectPath(c, rect.x, rect.y, rect.w, rect.h, rect.radius);
      const isActiveLabeled = !forExport && state.collageMode !== 'biasa' && idx === state.selectedSlotIndex;
      c.strokeStyle = isActiveLabeled ? '#EA580C' : (frameBorderColor || 'rgba(15, 23, 42, 0.08)');
      c.lineWidth = isActiveLabeled ? Math.max(2.5, Math.round(4 * scaleBase)) : Math.max(1, Math.round(1.5 * scaleBase));
      c.stroke();
      c.restore();
    });
  }

  function computeLabelHeadroomPx(gridBox, scaleBase) {
    if (state.collageMode === 'biasa') return 0;
    const shouldReserve = state.collageMode === 'berlabel' || hasAnyActiveLabel();
    if (!shouldReserve) return 0;
    const estRow = gridBox.height / Math.max(1, Math.ceil(Math.sqrt(state.slotCount)));
    return Math.round(Math.max(18 * scaleBase, Math.min(30 * scaleBase, estRow * 0.11)));
  }

  function drawSlotLabelPills(c, rects, scaleBase, gridBox, forExport) {
    const pills = [];
    if (state.collageMode === 'biasa') return pills;
    ensureSlotsLength(state.slotCount);

    rects.forEach((rect, idx) => {
      const rawLabel = String(state.slotLabels[idx] || '').trim();
      const isHeroWide = rect.w > (gridBox.width * 0.62);
      const pillH = Math.round(Math.max(22 * scaleBase, Math.min(44 * scaleBase, Math.min(rect.w, rect.h) * 0.165)));
      const pillY = Math.max(4, Math.round(rect.y - pillH * 0.44));

      if (!rawLabel) {
        if (state.collageMode === 'berlabel' && !forExport) {
          const phW = Math.min(Math.round(rect.w * 0.65), Math.round(108 * scaleBase));
          const phX = isHeroWide
            ? Math.round(rect.x + rect.w * 0.025)
            : Math.round(rect.x + (rect.w - phW) / 2);
          c.save();
          c.fillStyle = 'rgba(255, 247, 237, 0.92)';
          c.strokeStyle = 'rgba(234, 88, 12, 0.65)';
          c.lineWidth = Math.max(1, Math.round(1.5 * scaleBase));
          c.setLineDash([Math.round(5 * scaleBase), Math.round(4 * scaleBase)]);
          roundRectPath(c, phX, pillY, phW, pillH, Math.round(pillH / 2));
          c.fill();
          c.stroke();
          c.setLineDash([]);
          c.fillStyle = '#C2410C';
          c.font = `700 ${Math.round(Math.max(10 * scaleBase, pillH * 0.42))}px "Plus Jakarta Sans", Arial, sans-serif`;
          c.textAlign = 'center';
          c.textBaseline = 'middle';
          c.fillText('+ Label', phX + phW / 2, pillY + pillH / 2 + 0.5);
          c.restore();
          pills.push({ index: idx, x: phX, y: pillY, w: phW, h: pillH, fontSize: Math.round(pillH * 0.44) });
        } else if (state.collageMode === 'gabungan' && !forExport) {
          const phW = Math.min(Math.round(rect.w * 0.52), Math.round(82 * scaleBase));
          const phX = Math.round(rect.x + (rect.w - phW) / 2);
          pills.push({ index: idx, x: phX, y: pillY, w: phW, h: pillH, fontSize: Math.round(pillH * 0.42) });
        }
        return;
      }

      const displayText = rawLabel.toUpperCase();
      let fontSize = Math.round(Math.max(12 * scaleBase, pillH * 0.49));
      const maxTextW = Math.max(30, rect.w * 0.80);
      c.font = `800 ${fontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
      let textW = c.measureText(displayText).width;
      while (textW > maxTextW && fontSize > Math.round(10 * scaleBase)) {
        fontSize -= 1;
        c.font = `800 ${fontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
        textW = c.measureText(displayText).width;
      }

      const padH = Math.round(pillH * 0.58);
      const pillW = Math.min(
        Math.round(rect.w * 0.94),
        Math.max(Math.round(rect.w * 0.42), Math.round(textW + padH * 2))
      );
      const pillX = isHeroWide
        ? Math.round(rect.x + rect.w * 0.025)
        : Math.round(rect.x + (rect.w - pillW) / 2);

      c.save();
      c.shadowColor = 'rgba(15, 23, 42, 0.22)';
      c.shadowBlur = Math.round(8 * scaleBase);
      c.shadowOffsetX = 0;
      c.shadowOffsetY = Math.round(3 * scaleBase);
      const pGrad = c.createLinearGradient(pillX, pillY, pillX, pillY + pillH);
      pGrad.addColorStop(0, '#FF9326');
      pGrad.addColorStop(1, '#F56A00');
      c.fillStyle = pGrad;
      roundRectPath(c, pillX, pillY, pillW, pillH, Math.round(pillH / 2));
      c.fill();
      c.restore();

      c.save();
      c.fillStyle = '#0F172A';
      c.font = `800 ${fontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
      c.textAlign = 'center';
      c.textBaseline = 'middle';
      c.fillText(displayText, pillX + pillW / 2, pillY + pillH / 2 + 0.5, pillW - Math.round(12 * scaleBase));
      c.restore();

      pills.push({ index: idx, x: pillX, y: pillY, w: pillW, h: pillH, fontSize });
    });

    return pills;
  }

  // --- STYLE 1: Klasik Resmi KPP Kendari ---
  function renderStyleKlasikKpp(c, W, H, forExport, cutoutVideoSlots) {
    const isLandscape = W > H;
    const isSquare = W === H;
    const scaleBase = Math.min(W, H) / 1080;
    const txt = collectFormTexts();
    const activeLogos = getActiveLogos();

    c.save();
    c.imageSmoothingEnabled = true;
    c.imageSmoothingQuality = 'high';
    c.fillStyle = '#FFFFFF';
    c.fillRect(0, 0, W, H);

    const headerH = Math.round(isLandscape ? H * 0.145 : (isSquare ? H * 0.14 : H * 0.118));
    const orangeGrad = c.createLinearGradient(0, 0, W, headerH);
    orangeGrad.addColorStop(0, '#FF6D00');
    orangeGrad.addColorStop(1, '#F25C00');
    c.fillStyle = orangeGrad;
    c.fillRect(0, 0, W, headerH);

    const ruleGap = Math.max(4, Math.round(6 * scaleBase));
    const ruleH = Math.max(3, Math.round(5 * scaleBase));
    c.fillStyle = '#F25C00';
    c.fillRect(0, headerH + ruleGap, W, ruleH);

    const padX = Math.round(W * 0.028);
    const logoBoxH = Math.round(headerH * 0.62);
    const logoGap = Math.round(padX * 0.42);
    let logoRightEdge = padX;
    const logoCenterY = Math.round(headerH * 0.47);

    activeLogos.forEach((img) => {
      const aspect = (img.naturalWidth || 1) / Math.max(1, img.naturalHeight || 1);
      const drawH = logoBoxH;
      const drawW = Math.min(Math.round(drawH * aspect), Math.round(logoBoxH * 1.35));
      c.drawImage(img, logoRightEdge, logoCenterY - Math.round(drawH / 2), drawW, drawH);
      logoRightEdge += drawW + logoGap;
    });

    const textMaxW = Math.max(220, W - padX - logoRightEdge - Math.round(16 * scaleBase));
    const rightX = W - padX;
    c.textAlign = 'right';
    c.textBaseline = 'middle';
    c.fillStyle = '#0F172A';

    const nameSize = Math.round(Math.min(headerH * 0.185, textMaxW / Math.max(24, txt.namaSatker.length * 0.56)));
    const subSize = Math.round(nameSize * 0.74);
    const linesInfo = [
      { text: txt.namaSatker, font: `800 ${nameSize}px "Plus Jakarta Sans", Arial, sans-serif` },
      txt.alamat ? { text: txt.alamat, font: `600 ${subSize}px "Plus Jakarta Sans", Arial, sans-serif` } : null,
      txt.emergencyLine ? { text: txt.emergencyLine, font: `800 ${Math.round(subSize * 1.04)}px "Plus Jakarta Sans", Arial, sans-serif` } : null,
      txt.email ? { text: txt.email.toLowerCase().startsWith('e-mail') ? txt.email : `e-Mail: ${txt.email}`, font: `600 ${subSize}px "Plus Jakarta Sans", Arial, sans-serif` } : null,
    ].filter(Boolean);

    const lineStep = Math.round(headerH * 0.21);
    const blockStartY = Math.round((headerH - (linesInfo.length - 1) * lineStep) / 2);
    linesInfo.forEach((ln, idx) => {
      c.font = ln.font;
      c.fillText(ln.text, rightX, blockStartY + idx * lineStep, textMaxW);
    });

    const pillH = Math.round(Math.max(36 * scaleBase, headerH * 0.30));
    const pillY = headerH + ruleGap + Math.round(ruleH / 2) - Math.round(pillH / 2);
    if (txt.tanggal) {
      const dateFontSize = Math.round(pillH * 0.46);
      c.font = `700 ${dateFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
      const textW = c.measureText(txt.tanggal).width;
      const pillW = Math.min(Math.round(W * 0.52), Math.round(textW + padX * 2.1));

      c.save();
      c.fillStyle = '#B84B08';
      roundRectPath(c, -Math.round(pillH / 2), pillY, pillW + Math.round(pillH / 2), pillH, Math.round(pillH / 2));
      c.fill();
      c.fillStyle = '#FFFFFF';
      c.textAlign = 'left';
      c.textBaseline = 'middle';
      c.fillText(txt.tanggal, Math.round(padX * 0.85), pillY + Math.round(pillH / 2) + 1, pillW - padX);
      c.restore();
    }

    // Dynamic Alignment & Size Title
    const titleTopY = pillY + pillH + Math.round(H * (isLandscape ? 0.016 : 0.014));
    const titleBoxX = Math.round(W * 0.05);
    const titleMaxW = Math.round(W * 0.90);
    const tScale = Math.max(0.7, Math.min(1.6, Number(state.titleScale) || 1.0));
    let titleFontSize = Math.round(Math.min(W, H) * (isLandscape ? 0.031 : 0.034) * tScale);
    c.font = `800 ${titleFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
    let titleLines = Layouts.wrapCanvasLines((t) => c.measureText(t).width, txt.judul, titleMaxW, isLandscape ? 2 : 3);
    if (titleLines.length >= 3 && titleFontSize > 24 * scaleBase && tScale <= 1.05) {
      titleFontSize = Math.round(titleFontSize * 0.9);
      c.font = `800 ${titleFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
      titleLines = Layouts.wrapCanvasLines((t) => c.measureText(t).width, txt.judul, titleMaxW, isLandscape ? 2 : 3);
    }

    const titleLineH = Math.round(titleFontSize * 1.26);
    const titleAlign = ['left', 'center', 'right'].includes(state.titleAlign) ? state.titleAlign : 'center';
    drawAlignedTitle(c, titleLines, titleAlign, titleBoxX, titleMaxW, titleTopY, titleLineH, '#0B1120', forExport);
    const titleHeight = Math.max(titleLineH, titleLines.length * titleLineH);
    const titleBottomY = titleTopY + titleHeight;
    const titleBox = {
      x: titleBoxX,
      y: titleTopY - Math.round(4 * scaleBase),
      w: titleMaxW,
      h: titleHeight + Math.round(8 * scaleBase),
      fontSize: titleFontSize,
      align: titleAlign,
    };

    const footerH = Math.round(isLandscape ? H * 0.088 : (isSquare ? H * 0.085 : H * 0.072));
    const footerY = H - footerH;
    const footerGrad = c.createLinearGradient(0, footerY, W, H);
    footerGrad.addColorStop(0, '#FF6D00');
    footerGrad.addColorStop(1, '#F25C00');
    c.fillStyle = footerGrad;
    c.fillRect(0, footerY, W, footerH);

    const webPillH = Math.round(Math.max(30 * scaleBase, footerH * 0.42));
    const webPillY = footerY - Math.round(webPillH * 0.48);
    if (txt.web) {
      const webFontSize = Math.round(webPillH * 0.46);
      c.font = `700 ${webFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
      const webW = c.measureText(txt.web).width;
      const webPillW = Math.min(Math.round(W * 0.46), Math.round(webW + padX * 2.1));

      c.save();
      c.fillStyle = '#B84B08';
      roundRectPath(c, W - webPillW, webPillY, webPillW + Math.round(webPillH / 2), webPillH, Math.round(webPillH / 2));
      c.fill();
      c.fillStyle = '#FFFFFF';
      c.textAlign = 'right';
      c.textBaseline = 'middle';
      c.fillText(txt.web, W - Math.round(padX * 0.8), webPillY + Math.round(webPillH / 2) + 1, webPillW - padX);
      c.restore();
    }

    if (txt.socials.length) {
      const socFontSize = Math.round(Math.max(18 * scaleBase, footerH * 0.25));
      const iconSize = Math.round(socFontSize * 1.18);
      const itemGap = Math.round(W * 0.036);
      const iconTextGap = Math.round(iconSize * 0.42);
      c.font = `600 ${socFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;

      const measured = txt.socials.map((s) => ({ ...s, w: iconSize + iconTextGap + c.measureText(s.label).width }));
      const totalSocW = measured.reduce((acc, m) => acc + m.w, 0) + itemGap * (measured.length - 1);
      let sx = Math.round((W - totalSocW) / 2);
      const sy = footerY + Math.round(footerH * 0.62);

      c.fillStyle = '#FFFFFF';
      c.textAlign = 'left';
      c.textBaseline = 'middle';
      measured.forEach((m) => {
        drawSocialIcon(c, m.kind, sx + Math.round(iconSize / 2), sy, iconSize, '#FFFFFF');
        c.fillText(m.label, sx + iconSize + iconTextGap, sy + 1);
        sx += m.w + itemGap;
      });
    }

    const gridMarginX = Math.round(W * 0.042);
    const gridTopY = titleBottomY + Math.round(H * 0.018);
    const gridBottomY = Math.min(footerY, webPillY) - Math.round(H * 0.022);
    const gridBox = {
      x: gridMarginX,
      y: gridTopY,
      width: Math.max(100, W - gridMarginX * 2),
      height: Math.max(120, gridBottomY - gridTopY),
    };

    const layoutObj = Layouts.getLayoutById(state.slotCount, state.layoutId);
    const gapPx = Math.round(Math.max(12 * scaleBase, Math.min(26 * scaleBase, Math.min(W, H) * 0.018)));
    const labelHeadroomPx = computeLabelHeadroomPx(gridBox, scaleBase);
    const rects = Layouts.computeOrientedSlotRects(layoutObj, gridBox, gapPx, {
      slotOrientation: state.slotOrientation,
      labelHeadroomPx,
    });
    drawMediaSlots(c, rects, W, H, scaleBase, forExport, 'rgba(15, 23, 42, 0.08)', cutoutVideoSlots);
    const labelPills = drawSlotLabelPills(c, rects, scaleBase, gridBox, forExport);
    c.restore();
    return { rects, titleBox, labelPills, gridBox };
  }

  // --- STYLE 2: Editorial Modern ---
  function renderStyleEditorialModern(c, W, H, forExport, cutoutVideoSlots) {
    const isLandscape = W > H;
    const isSquare = W === H;
    const scaleBase = Math.min(W, H) / 1080;
    const txt = collectFormTexts();
    const activeLogos = getActiveLogos();
    const padX = Math.round(W * 0.042);

    c.save();
    c.imageSmoothingEnabled = true;
    c.imageSmoothingQuality = 'high';

    c.fillStyle = '#F8FAFC';
    c.fillRect(0, 0, W, H);

    const topRibbonH = Math.max(10, Math.round(12 * scaleBase));
    const ribbonGrad = c.createLinearGradient(0, 0, W, 0);
    ribbonGrad.addColorStop(0, '#EA580C');
    ribbonGrad.addColorStop(1, '#F97316');
    c.fillStyle = ribbonGrad;
    c.fillRect(0, 0, W, topRibbonH);

    const mastH = Math.round(isLandscape ? H * 0.132 : (isSquare ? H * 0.138 : H * 0.118));
    const mastY = topRibbonH;
    c.fillStyle = '#FFFFFF';
    c.fillRect(0, mastY, W, mastH);

    c.fillStyle = '#E2E8F0';
    c.fillRect(0, mastY + mastH, W, Math.max(1.5, Math.round(2 * scaleBase)));

    const logoH = Math.round(mastH * 0.56);
    const logoGap = Math.round(14 * scaleBase);
    let cursorX = padX;
    const mastMidY = mastY + Math.round(mastH / 2);

    activeLogos.forEach((img) => {
      const aspect = (img.naturalWidth || 1) / Math.max(1, img.naturalHeight || 1);
      const drawW = Math.min(Math.round(logoH * aspect), Math.round(logoH * 1.35));
      c.drawImage(img, cursorX, mastMidY - Math.round(logoH / 2), drawW, logoH);
      cursorX += drawW + logoGap;
    });

    if (activeLogos.length > 0) {
      c.fillStyle = '#CBD5E1';
      c.fillRect(cursorX + Math.round(2 * scaleBase), mastMidY - Math.round(logoH * 0.44), Math.max(2, Math.round(2.5 * scaleBase)), Math.round(logoH * 0.88));
      cursorX += Math.round(18 * scaleBase);
    }

    const satkerMaxW = Math.max(220, W - padX - cursorX);
    const emailLabel = txt.email ? (txt.email.toLowerCase().startsWith('e-mail') ? txt.email : `e-Mail: ${txt.email}`) : '';
    const kopNameSize = Math.round(Math.min(mastH * (isLandscape ? 0.21 : 0.165), satkerMaxW / Math.max(22, txt.namaSatker.length * 0.54)));
    const kopSubSize = Math.round(kopNameSize * 0.74);
    const kopEmSize = Math.round(kopNameSize * 0.76);

    const kopRows = [
      { text: txt.namaSatker, font: `800 ${kopNameSize}px "Plus Jakarta Sans", Arial, sans-serif`, color: '#0F172A' },
    ];
    if (txt.alamat) {
      kopRows.push({ text: txt.alamat, font: `600 ${kopSubSize}px "Plus Jakarta Sans", Arial, sans-serif`, color: '#475569' });
    }
    if (isLandscape) {
      const combined = emailLabel ? `${txt.emergencyLine}   \u2022   ${emailLabel}` : txt.emergencyLine;
      c.font = `700 ${kopEmSize}px "Plus Jakarta Sans", Arial, sans-serif`;
      if (emailLabel && c.measureText(combined).width <= satkerMaxW) {
        kopRows.push({
          split: true,
          leftText: txt.emergencyLine,
          leftFont: `800 ${kopEmSize}px "Plus Jakarta Sans", Arial, sans-serif`,
          leftColor: '#C2410C',
          rightText: `   \u2022   ${emailLabel}`,
          rightFont: `600 ${kopSubSize}px "Plus Jakarta Sans", Arial, sans-serif`,
          rightColor: '#475569',
        });
      } else {
        if (txt.emergencyLine) kopRows.push({ text: txt.emergencyLine, font: `800 ${kopEmSize}px "Plus Jakarta Sans", Arial, sans-serif`, color: '#C2410C' });
        if (emailLabel) kopRows.push({ text: emailLabel, font: `600 ${kopSubSize}px "Plus Jakarta Sans", Arial, sans-serif`, color: '#475569' });
      }
    } else {
      if (txt.emergencyLine) kopRows.push({ text: txt.emergencyLine, font: `800 ${kopEmSize}px "Plus Jakarta Sans", Arial, sans-serif`, color: '#C2410C' });
      if (emailLabel) kopRows.push({ text: emailLabel, font: `600 ${kopSubSize}px "Plus Jakarta Sans", Arial, sans-serif`, color: '#475569' });
    }

    const rowStep = Math.round(mastH * (kopRows.length >= 4 ? 0.215 : 0.275));
    const kopStartY = Math.round(mastMidY - ((kopRows.length - 1) * rowStep) / 2);
    c.textAlign = 'left';
    c.textBaseline = 'middle';
    kopRows.forEach((row, i) => {
      const ry = kopStartY + i * rowStep;
      if (row.split) {
        c.font = row.leftFont;
        c.fillStyle = row.leftColor;
        c.fillText(row.leftText, cursorX, ry, satkerMaxW);
        const lw = c.measureText(row.leftText).width;
        c.font = row.rightFont;
        c.fillStyle = row.rightColor;
        c.fillText(row.rightText, cursorX + lw, ry, Math.max(40, satkerMaxW - lw));
      } else {
        c.font = row.font;
        c.fillStyle = row.color;
        c.fillText(row.text, cursorX, ry, satkerMaxW);
      }
    });

    const headlineTopY = mastY + mastH + Math.round(H * (isLandscape ? 0.022 : 0.017));
    const hariUpper = String(txt.hari || '').trim().toUpperCase();
    const kickerText = isGeneralMode()
      ? (!hariUpper || /^DOKUMENTASI\b/.test(hariUpper) ? (hariUpper || 'DOKUMENTASI KEGIATAN') : `DOKUMENTASI \u2022 ${hariUpper}`)
      : `DOKUMENTASI OPERASI SAR \u2022 ${txt.hari}`;
    const kickerH = Math.round(Math.max(28 * scaleBase, Math.min(W, H) * 0.030));
    const kickerFont = Math.round(kickerH * 0.48);
    c.font = `800 ${kickerFont}px "Plus Jakarta Sans", Arial, sans-serif`;
    const kickerW = Math.round(c.measureText(kickerText).width + 26 * scaleBase);

    c.save();
    c.fillStyle = '#EA580C';
    roundRectPath(c, padX, headlineTopY, kickerW, kickerH, Math.round(7 * scaleBase));
    c.fill();
    c.fillStyle = '#FFFFFF';
    c.textAlign = 'left';
    c.textBaseline = 'middle';
    c.fillText(kickerText, padX + Math.round(13 * scaleBase), headlineTopY + Math.round(kickerH / 2) + 1);
    c.restore();

    if (txt.tanggal) {
      const dateFont = Math.round(kickerH * 0.48);
      c.font = `700 ${dateFont}px "Plus Jakarta Sans", Arial, sans-serif`;
      const tw = c.measureText(txt.tanggal).width;
      const maxDateW = Math.max(120, W - padX * 2 - kickerW - Math.round(18 * scaleBase));
      const datePillW = Math.min(maxDateW, Math.round(tw + 30 * scaleBase));
      const datePillX = W - padX - datePillW;
      c.save();
      c.fillStyle = '#0F172A';
      roundRectPath(c, datePillX, headlineTopY, datePillW, kickerH, Math.round(kickerH / 2));
      c.fill();
      c.fillStyle = '#FFFFFF';
      c.textAlign = 'center';
      c.textBaseline = 'middle';
      c.fillText(txt.tanggal, datePillX + Math.round(datePillW / 2), headlineTopY + Math.round(kickerH / 2) + 1, datePillW - Math.round(18 * scaleBase));
      c.restore();
    }

    const titleY = headlineTopY + kickerH + Math.round(12 * scaleBase);
    const titleMaxW = W - padX * 2;
    const tScale = Math.max(0.7, Math.min(1.6, Number(state.titleScale) || 1.0));
    let titleFontSize = Math.round(Math.min(W, H) * (isLandscape ? 0.032 : 0.035) * tScale);
    c.font = `800 ${titleFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
    let titleLines = Layouts.wrapCanvasLines((t) => c.measureText(t).width, txt.judul, titleMaxW, isLandscape ? 2 : 3);
    if (titleLines.length >= 3 && titleFontSize > 24 * scaleBase && tScale <= 1.05) {
      titleFontSize = Math.round(titleFontSize * 0.88);
      c.font = `800 ${titleFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
      titleLines = Layouts.wrapCanvasLines((t) => c.measureText(t).width, txt.judul, titleMaxW, isLandscape ? 2 : 3);
    }
    const titleLineH = Math.round(titleFontSize * 1.24);
    const titleAlign = ['left', 'center', 'right'].includes(state.titleAlign) ? state.titleAlign : 'left';
    drawAlignedTitle(c, titleLines, titleAlign, padX, titleMaxW, titleY, titleLineH, '#0F172A', forExport);
    const titleHeight = Math.max(titleLineH, titleLines.length * titleLineH);
    const titleBottomY = titleY + titleHeight;
    const titleBox = {
      x: padX,
      y: titleY - Math.round(4 * scaleBase),
      w: titleMaxW,
      h: titleHeight + Math.round(8 * scaleBase),
      fontSize: titleFontSize,
      align: titleAlign,
    };

    const footerH = Math.round(isLandscape ? H * 0.064 : (isSquare ? H * 0.088 : H * 0.072));
    const footerY = H - footerH;
    c.fillStyle = '#0F172A';
    c.fillRect(0, footerY, W, footerH);
    c.fillStyle = '#F97316';
    c.fillRect(0, footerY, W, Math.max(3, Math.round(4 * scaleBase)));

    const usableFooterW = W - padX * 2;
    if (isLandscape) {
      const fMidY = footerY + Math.round(footerH * 0.54);
      const fFontSize = Math.round(Math.max(16 * scaleBase, footerH * 0.30));
      if (txt.web) {
        c.textAlign = 'left';
        c.textBaseline = 'middle';
        c.fillStyle = '#FFFFFF';
        c.font = `700 ${fFontSize}px "Plus Jakarta Sans", Arial, sans-serif`;
        c.fillText(txt.web, padX, fMidY, Math.round(usableFooterW * 0.42));
      }
      if (txt.socials.length) {
        const socSize = Math.round(fFontSize * 0.92);
        const iconSz = Math.round(socSize * 1.15);
        const itemGap = Math.round(24 * scaleBase);
        const iconGap = Math.round(8 * scaleBase);
        c.font = `600 ${socSize}px "Plus Jakarta Sans", Arial, sans-serif`;
        const items = txt.socials.map((s) => ({ ...s, w: iconSz + iconGap + c.measureText(s.label).width }));
        const totalW = items.reduce((acc, m) => acc + m.w, 0) + itemGap * (items.length - 1);
        let sx = W - padX - totalW;
        c.textAlign = 'left';
        c.textBaseline = 'middle';
        c.fillStyle = '#E2E8F0';
        items.forEach((m) => {
          drawSocialIcon(c, m.kind, sx + Math.round(iconSz / 2), fMidY, iconSz, '#F97316');
          c.fillText(m.label, sx + iconSz + iconGap, fMidY + 1);
          sx += m.w + itemGap;
        });
      }
    } else {
      const hasBoth = Boolean(txt.web && txt.socials.length);
      const webY = hasBoth ? footerY + Math.round(footerH * 0.34) : footerY + Math.round(footerH * 0.54);
      const socY = hasBoth ? footerY + Math.round(footerH * 0.72) : footerY + Math.round(footerH * 0.54);
      const webSize = Math.round(Math.max(18 * scaleBase, footerH * 0.22));
      const socSize = Math.round(webSize * 0.88);
      if (txt.web) {
        c.textAlign = 'center';
        c.textBaseline = 'middle';
        c.fillStyle = '#FFFFFF';
        c.font = `700 ${webSize}px "Plus Jakarta Sans", Arial, sans-serif`;
        c.fillText(txt.web, Math.round(W / 2), webY, usableFooterW);
      }
      if (txt.socials.length) {
        const iconSz = Math.round(socSize * 1.15);
        const itemGap = Math.round(28 * scaleBase);
        const iconGap = Math.round(8 * scaleBase);
        c.font = `600 ${socSize}px "Plus Jakarta Sans", Arial, sans-serif`;
        const items = txt.socials.map((s) => ({ ...s, w: iconSz + iconGap + c.measureText(s.label).width }));
        const totalW = items.reduce((acc, m) => acc + m.w, 0) + itemGap * (items.length - 1);
        let sx = Math.round((W - totalW) / 2);
        c.textAlign = 'left';
        c.textBaseline = 'middle';
        c.fillStyle = '#CBD5E1';
        items.forEach((m) => {
          drawSocialIcon(c, m.kind, sx + Math.round(iconSz / 2), socY, iconSz, '#F97316');
          c.fillText(m.label, sx + iconSz + iconGap, socY + 1);
          sx += m.w + itemGap;
        });
      }
    }

    const gridTopY = titleBottomY + Math.round(H * 0.020);
    const gridBottomY = footerY - Math.round(H * 0.024);
    const gridBox = {
      x: padX,
      y: gridTopY,
      width: Math.max(100, W - padX * 2),
      height: Math.max(120, gridBottomY - gridTopY),
    };

    const layoutObj = Layouts.getLayoutById(state.slotCount, state.layoutId);
    const gapPx = Math.round(Math.max(14 * scaleBase, Math.min(28 * scaleBase, Math.min(W, H) * 0.019)));
    const labelHeadroomPx = computeLabelHeadroomPx(gridBox, scaleBase);
    const rects = Layouts.computeOrientedSlotRects(layoutObj, gridBox, gapPx, {
      slotOrientation: state.slotOrientation,
      labelHeadroomPx,
    });
    drawMediaSlots(c, rects, W, H, scaleBase, forExport, 'rgba(15, 23, 42, 0.12)', cutoutVideoSlots);
    const labelPills = drawSlotLabelPills(c, rects, scaleBase, gridBox, forExport);
    c.restore();
    return { rects, titleBox, labelPills, gridBox };
  }

  function renderCollageToContext(targetCtx, targetW, targetH, forExport, cutoutVideoSlots) {
    if (state.styleId === 'editorial_modern') {
      return renderStyleEditorialModern(targetCtx, targetW, targetH, forExport, cutoutVideoSlots);
    }
    return renderStyleKlasikKpp(targetCtx, targetW, targetH, forExport, cutoutVideoSlots);
  }

  function drawCollage(forExport, skipOverlayRebuild) {
    const res = renderCollageToContext(ctx, canvas.width, canvas.height, !!forExport, false);
    state.slotRectsCache = res.rects;
    state.titleBoxCache = res.titleBox;
    state.labelPillsCache = res.labelPills || [];
    state.gridBoxCache = res.gridBox || null;
    if (!forExport && !skipOverlayRebuild) {
      syncInteractiveOverlay();
    }
  }

  // --- Audio & Trim-Aware Video Preview Loop ---
  function ensureAudioContext() {
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    if (!state.audioCtx || state.audioCtx.state === 'closed') {
      state.audioCtx = new AC();
    }
    if (state.audioCtx.state === 'suspended') {
      state.audioCtx.resume().catch(() => {});
    }
    return state.audioCtx;
  }

  function attachSlotAudio(s) {
    if (!s || s.type !== 'video' || !s.el) return;
    const actx = ensureAudioContext();
    if (!actx) {
      s.el.muted = !!s.muted;
      return;
    }
    try {
      if (!s._sourceNode) {
        s._sourceNode = actx.createMediaElementSource(s.el);
        s._previewGain = actx.createGain();
        s._sourceNode.connect(s._previewGain);
        s._previewGain.connect(actx.destination);
      }
      s.el.muted = false;
      if (s._previewGain) {
        s._previewGain.gain.setValueAtTime(s.muted ? 0 : 1, actx.currentTime);
      }
    } catch (e) {
      s.el.muted = !!s.muted;
    }
  }

  function startPlayback() {
    if (!hasVideoSlot()) return;
    state.isPlaying = true;
    syncPlayPauseButtonUI(true);

    ensureAudioContext();

    activeSlotsSlice().forEach((s) => {
      if (s && s.type === 'video' && s.el) {
        const rng = getEffectiveClipRange(s);
        if (s.el.currentTime < rng.start || s.el.currentTime >= rng.end - 0.05) {
          try { s.el.currentTime = rng.start; } catch (e) {}
        }
        attachSlotAudio(s);
        s.el.play().catch(() => {});
      }
    });

    const tick = () => {
      if (!state.isPlaying && !state.isExporting) return;
      activeSlotsSlice().forEach((s) => {
        if (s && s.type === 'video' && s.el) {
          const rng = getEffectiveClipRange(s);
          if (s.el.currentTime >= rng.end) {
            try { s.el.currentTime = rng.start; } catch (e) {}
          }
        }
      });
      drawCollage(false, true);
      state.rafId = window.requestAnimationFrame(tick);
    };
    if (state.rafId) window.cancelAnimationFrame(state.rafId);
    state.rafId = window.requestAnimationFrame(tick);
  }

  function stopPlayback() {
    state.isPlaying = false;
    syncPlayPauseButtonUI(false);
    if (state.rafId) {
      window.cancelAnimationFrame(state.rafId);
      state.rafId = null;
    }
    activeSlotsSlice().forEach((s) => {
      if (s && s.type === 'video' && s.el) {
        try { s.el.pause(); } catch (e) {}
      }
    });
    drawCollage(false, true);
  }

  // --- Single Unified Monotonic Progress Bar (0% -> 100%) ---
  function setUnifiedProgress(visible, label, pct, resetHighWater) {
    if (!els.exportProgressWrap) return;
    if (resetHighWater) {
      state.progressHighWater = 0;
    }
    els.exportProgressWrap.classList.toggle('hidden', !visible);
    if (!visible) {
      state.progressHighWater = 0;
      if (els.exportProgressBar) els.exportProgressBar.style.width = '0%';
      if (els.exportProgressPct) els.exportProgressPct.textContent = '0%';
      return;
    }
    if (els.exportProgressLabel && label) {
      els.exportProgressLabel.textContent = label;
    }
    const clamped = Math.max(state.progressHighWater, Math.min(100, Math.round(pct || 0)));
    state.progressHighWater = clamped;
    if (els.exportProgressPct) els.exportProgressPct.textContent = clamped + '%';
    if (els.exportProgressBar) els.exportProgressBar.style.width = clamped + '%';
  }

  function setActionButtonsDisabled(disabled) {
    [els.btnSaveArchive, els.btnTopDownloadImg, els.btnTopDownloadVid].forEach((b) => {
      if (b) b.disabled = !!disabled;
    });
  }

  // --- High-Resolution Offscreen Image & Overlay PNG Exporters ---
  function exportImageBlob(mimeType, qualityOverride) {
    const preset = Layouts.getCanvasPreset(state.canvasPresetId);
    const expDim = Layouts.resolveExportDimensions(preset, qualityOverride || state.qualityId);
    const offCanvas = document.createElement('canvas');
    offCanvas.width = expDim.width;
    offCanvas.height = expDim.height;
    const offCtx = offCanvas.getContext('2d');
    const rendered = renderCollageToContext(offCtx, expDim.width, expDim.height, true, false);

    return new Promise((resolve, reject) => {
      offCanvas.toBlob((blob) => {
        if (blob) {
          resolve({ blob, width: expDim.width, height: expDim.height, rects: rendered.rects });
        } else {
          reject(new Error('Gagal merender gambar kolase.'));
        }
      }, mimeType || 'image/png', expDim.jpegQuality);
    });
  }

  function exportVideoOverlayPng(qualityOverride) {
    const preset = Layouts.getCanvasPreset(state.canvasPresetId);
    const expDim = Layouts.resolveExportDimensions(preset, qualityOverride || state.qualityId);
    const outW = expDim.width & ~1;
    const outH = expDim.height & ~1;
    const offCanvas = document.createElement('canvas');
    offCanvas.width = outW;
    offCanvas.height = outH;
    const offCtx = offCanvas.getContext('2d');
    const rendered = renderCollageToContext(offCtx, outW, outH, true, true);

    return new Promise((resolve, reject) => {
      offCanvas.toBlob((blob) => {
        if (blob) {
          resolve({ blob, width: outW, height: outH, rects: rendered.rects });
        } else {
          reject(new Error('Gagal membuat frame overlay kolase.'));
        }
      }, 'image/png');
    });
  }

  function prepareImageSourceBlob(slot) {
    return new Promise((resolve) => {
      if (!slot || !slot.el || !slot.file) {
        resolve(slot ? slot.file : null);
        return;
      }
      const nw = slot.el.naturalWidth || 0;
      const nh = slot.el.naturalHeight || 0;
      const maxDim = 2560;
      if (nw <= maxDim && nh <= maxDim && slot.file.size <= 4 * 1024 * 1024) {
        resolve(slot.file);
        return;
      }
      const ratio = Math.min(1, maxDim / Math.max(1, nw, nh));
      const tw = Math.max(1, Math.round(nw * ratio));
      const th = Math.max(1, Math.round(nh * ratio));
      const tmp = document.createElement('canvas');
      tmp.width = tw;
      tmp.height = th;
      const tctx = tmp.getContext('2d');
      tctx.imageSmoothingEnabled = true;
      tctx.imageSmoothingQuality = 'high';
      tctx.drawImage(slot.el, 0, 0, tw, th);
      tmp.toBlob((blob) => resolve(blob || slot.file), 'image/jpeg', 0.92);
    });
  }

  async function uploadPendingSourcesChunked(csrfToken, signal, progressStart, progressEnd, loadingLabel) {
    const active = activeSlotsSlice();
    const pending = [];
    active.forEach((slot, idx) => {
      if (slot && !slot.serverPath && slot.file) {
        pending.push({ slot, idx });
      }
    });
    if (!pending.length) {
      setUnifiedProgress(true, loadingLabel, progressEnd);
      return;
    }

    const prepared = [];
    let totalBytes = 0;
    for (let i = 0; i < pending.length; i++) {
      const { slot } = pending[i];
      const payload = slot.type === 'image' ? await prepareImageSourceBlob(slot) : slot.file;
      if (!payload) continue;
      prepared.push({ slot, payload, size: payload.size || 1 });
      totalBytes += (payload.size || 1);
    }

    let uploadedSoFar = 0;
    const span = Math.max(1, progressEnd - progressStart);

    for (let i = 0; i < prepared.length; i++) {
      const item = prepared[i];
      const fallbackName = item.slot.type === 'video' ? 'video_slot.mp4' : 'foto_slot.jpg';
      const res = await ChunkUploader.uploadBlobChunked({
        blob: item.payload,
        fileName: item.slot.name || fallbackName,
        purpose: 'source',
        idOperasi: state.idOperasi,
        chunkSize: CHUNK_BYTES,
        uploadApiBase: cfg.uploadApiBase,
        csrfToken,
        signal,
        onProgress: (loaded) => {
          const frac = (uploadedSoFar + loaded) / Math.max(1, totalBytes);
          setUnifiedProgress(true, loadingLabel, progressStart + frac * span);
        },
      });
      if (!res || !res.path) {
        throw new Error(`Gagal menyimpan sumber media "${item.slot.name || fallbackName}".`);
      }
      item.slot.serverPath = res.path;
      uploadedSoFar += item.size;
      setUnifiedProgress(true, loadingLabel, progressStart + (uploadedSoFar / Math.max(1, totalBytes)) * span);
      scheduleDraftSave(true);
    }
  }

  function buildProjectJson() {
    const hdr = cfg.officialHeader || {};
    const ftr = cfg.officialFooter || {};
    const slotsMeta = activeSlotsSlice().map((slot, idx) => {
      if (!slot || !slot.serverPath) return null;
      const entry = {
        type: slot.type === 'video' ? 'video' : 'image',
        path: slot.serverPath,
        name: slot.name || '',
        label: String(state.slotLabels[idx] || '').trim(),
        fitMode: slot.fitMode || '',
        zoom: Math.round((Number(slot.zoom) || 1) * 1000) / 1000,
        offsetX: Math.round(Number(slot.offsetX) || 0),
        offsetY: Math.round(Number(slot.offsetY) || 0),
        muted: slot.muted !== false,
        videoTime: Math.round((Number(slot.videoTime) || 0) * 100) / 100,
      };
      if (slot.type === 'video') {
        const rng = getEffectiveClipRange(slot);
        entry.trimStart = rng.start;
        entry.trimEnd = rng.end;
        entry.duration = Math.round(rng.sourceDur * 100) / 100;
      }
      return entry;
    });

    return JSON.stringify({
      version: 1,
      styleId: state.styleId,
      collageMode: state.collageMode,
      slotOrientation: state.slotOrientation,
      fitMode: state.fitMode,
      orientation: state.orientation,
      canvasPresetId: state.canvasPresetId,
      qualityId: state.qualityId,
      imageFormat: (els.selectImageFormat && els.selectImageFormat.value) || 'image/png',
      slotCount: state.slotCount,
      layoutId: state.layoutId,
      videoDuration: (els.selectVideoDuration && els.selectVideoDuration.value) || 'auto',
      titleAlign: state.titleAlign,
      titleScale: Math.round(state.titleScale * 100) / 100,
      tanggalIso: (els.inputDokTanggalDate && els.inputDokTanggalDate.value) || '',
      logos: { logo1: true, logo2: true, logo3: true },
      header: {
        nama: String(hdr.nama || ''),
        alamat: String(hdr.alamat || ''),
        telp: String(hdr.telp || ''),
        wa: String(hdr.wa || ''),
        email: String(hdr.email || ''),
      },
      footer: {
        web: String(ftr.web || ''),
        ig: String(ftr.ig || ''),
        fb: String(ftr.fb || ''),
        x: String(ftr.x || ''),
      },
      slots: slotsMeta,
    });
  }

  // --- Poll Background Server-Side FFmpeg Job ---
  async function pollServerRenderJob(jobId, signal, progressStart, progressEnd, loadingLabel) {
    const jobsBase = (cfg.jobsApiBase || ((window.BASE_URL || '') + '/api/index.php?path=/dokumentasi/jobs')).replace(/\/+$/, '');
    const span = Math.max(1, progressEnd - progressStart);

    while (true) {
      if (signal && signal.aborted) {
        const err = new Error('Proses dibatalkan oleh pengguna.');
        err.name = 'AbortError';
        throw err;
      }

      const resp = await fetch(`${jobsBase}/${jobId}`, {
        method: 'GET',
        credentials: 'same-origin',
        signal,
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      const data = await resp.json().catch(() => null);
      if (!resp.ok || !data || !data.success) {
        throw new Error((data && (data.message || data.error)) || 'Gagal memantau status pemrosesan video.');
      }

      const srvPct = Math.max(0, Math.min(100, Number(data.progress) || 0));
      setUnifiedProgress(true, loadingLabel, progressStart + (srvPct / 100) * span);

      if (data.status === 'completed') return data;
      if (data.status === 'failed') throw new Error(data.error || data.message || 'Pemrosesan video kolase gagal di server.');
      if (data.status === 'cancelled') {
        const err = new Error('Proses dibatalkan oleh pengguna.');
        err.name = 'AbortError';
        throw err;
      }

      await new Promise((resolve, reject) => {
        const t = setTimeout(() => {
          if (signal) signal.removeEventListener('abort', onAb);
          resolve();
        }, 1000);
        const onAb = () => {
          clearTimeout(t);
          const err = new Error('Proses dibatalkan oleh pengguna.');
          err.name = 'AbortError';
          reject(err);
        };
        if (signal) signal.addEventListener('abort', onAb, { once: true });
      });
    }
  }

  async function runServerFfmpegPipeline(mode, csrfToken, signal, loadingLabel) {
    const preset = Layouts.getCanvasPreset(state.canvasPresetId);
    const general = isGeneralMode();
    const isEdit = !!(cfg.editDoc && cfg.editDoc.id);
    const hari = (els.inputDokHari && els.inputDokHari.value.trim()) || (general ? 'KEGIATAN' : cfg.hariLabel);
    const judul = (els.inputDokJudul && els.inputDokJudul.value.trim()) || (general ? 'Dokumentasi Kegiatan KPP Kelas A Kendari' : cfg.judulDefault);
    const tanggal = (els.inputDokTanggal && els.inputDokTanggal.value.trim()) || cfg.tanggalDefault;
    const durationSec = resolveVideoExportSeconds();

    setUnifiedProgress(true, loadingLabel, 3);
    await uploadPendingSourcesChunked(csrfToken, signal, 4, 46, loadingLabel);

    const overlayRes = await exportVideoOverlayPng(state.qualityId);
    let thumbUploadId = '';
    if (mode === 'archive') {
      const thumbRes = await exportImageBlob('image/jpeg', 'fhd');
      const thumbUp = await ChunkUploader.uploadBlobChunked({
        blob: thumbRes.blob,
        fileName: 'poster.jpg',
        purpose: 'final_thumb',
        idOperasi: state.idOperasi,
        chunkSize: CHUNK_BYTES,
        uploadApiBase: cfg.uploadApiBase,
        csrfToken,
        signal,
      });
      thumbUploadId = thumbUp.upload_id || '';
    }
    setUnifiedProgress(true, loadingLabel, 50);

    const ovUp = await ChunkUploader.uploadBlobChunked({
      blob: overlayRes.blob,
      fileName: 'overlay.png',
      purpose: 'overlay_png',
      idOperasi: state.idOperasi,
      chunkSize: CHUNK_BYTES,
      uploadApiBase: cfg.uploadApiBase,
      csrfToken,
      signal,
      onProgress: (loaded, total) => {
        const frac = total > 0 ? loaded / total : 0;
        setUnifiedProgress(true, loadingLabel, 50 + frac * 4);
      },
    });
    setUnifiedProgress(true, loadingLabel, 55);

    const videoSlotsPayload = [];
    activeSlotsSlice().forEach((slot, idx) => {
      if (!slot || slot.type !== 'video' || !slot.serverPath) return;
      const rect = overlayRes.rects[idx];
      if (!rect) return;
      const rng = getEffectiveClipRange(slot);
      videoSlotsPayload.push({
        path: slot.serverPath,
        rect: {
          x: Math.round(rect.x),
          y: Math.round(rect.y),
          w: Math.round(rect.w),
          h: Math.round(rect.h),
        },
        zoom: Number(slot.zoom) || 1,
        offsetX: Number(slot.offsetX) || 0,
        offsetY: Number(slot.offsetY) || 0,
        muted: slot.muted !== false,
        trimStart: rng.start,
        trimEnd: rng.end,
      });
    });

    if (!videoSlotsPayload.length) {
      throw new Error('Sumber video belum siap di server. Silakan coba lagi.');
    }

    const downloadFilename = Layouts.formatCollageFilename(hari, general ? judul : state.namaOperasi, 'mp4', general);
    const renderEndpoint = cfg.renderApiEndpoint || ((window.BASE_URL || '') + '/api/index.php?path=/dokumentasi/render');
    const startResp = await fetch(renderEndpoint, {
      method: 'POST',
      credentials: 'same-origin',
      signal,
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify({
        mode,
        edit_doc_id: isEdit ? Number(cfg.editDoc.id) : 0,
        id_operasi: state.idOperasi,
        expected_operasi_id: (!cfg.allowOperasiSelect && state.idOperasi > 0) ? state.idOperasi : 0,
        judul,
        hari_ke: hari,
        tanggal_label: tanggal,
        aspect_ratio: preset.ratio,
        orientation: preset.orientation,
        slot_count: state.slotCount,
        layout_preset: state.styleId + ':' + state.layoutId,
        width_px: overlayRes.width,
        height_px: overlayRes.height,
        duration: durationSec,
        project_json: buildProjectJson(),
        download_filename: downloadFilename,
        overlay_upload_id: ovUp.upload_id,
        thumb_upload_id: thumbUploadId,
        video_slots: videoSlotsPayload,
        sk_id_periode: skCtx ? Number(skCtx.idPeriode) : 0,
        sk_tanggal: skCtx ? String(skCtx.tanggal) : '',
        sk_id_posko: skCtx ? Number(skCtx.idPosko || 0) : 0,
        sk_id_laporan: skCtx ? Number(skCtx.idLaporan || 0) : 0,
        sk_lokasi: skCtx ? String(skCtx.lokasi || '') : '',
        sk_mode: skCtx ? String(state.collageMode || 'gabungan') : '',
        csrf_token: csrfToken,
      }),
    });
    const startData = await startResp.json().catch(() => null);
    if (!startResp.ok || !startData || !startData.success || !startData.job_id) {
      throw new Error((startData && (startData.message || startData.error)) || 'Gagal memulai pemrosesan video di server.');
    }

    state.activeServerJobId = startData.job_id;
    if (mode === 'archive' && DraftStore) {
      DraftStore.save(DRAFT_SCOPE_KEY, buildDraftPayload({ jobId: startData.job_id, mode: 'archive' })).catch(() => {});
    }

    const jobResult = await pollServerRenderJob(startData.job_id, signal, 55, 99, loadingLabel);
    state.activeServerJobId = null;
    setUnifiedProgress(true, loadingLabel, 100);
    return {
      jobResult,
      width: overlayRes.width,
      height: overlayRes.height,
      downloadFilename,
    };
  }

  // --- Optimized Client Fallback Video Recorder ---
  function pickSupportedVideoMime(hasAudio) {
    if (typeof MediaRecorder === 'undefined') return '';
    const candidates = hasAudio
      ? ['video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4']
      : ['video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'];
    for (const mime of candidates) {
      if (typeof MediaRecorder.isTypeSupported === 'function' && MediaRecorder.isTypeSupported(mime)) {
        return mime;
      }
    }
    return '';
  }

  async function exportVideoBlobClientFallback(signal, progressStart, progressEnd, loadingLabel) {
    const videoSlots = activeSlotsSlice().filter((s) => s && s.type === 'video' && s.el);
    const hasAudioSlot = videoSlots.some((s) => !s.muted);
    const mime = pickSupportedVideoMime(hasAudioSlot);
    if (!mime || typeof canvas.captureStream !== 'function') {
      throw new Error('Browser tidak mendukung perekaman video fallback dan FFmpeg server tidak aktif.');
    }

    stopPlayback();
    const durationSec = resolveVideoExportSeconds();
    const durationMs = durationSec * 1000;
    const preset = Layouts.getCanvasPreset(state.canvasPresetId);
    const expDim = Layouts.resolveExportDimensions(preset, state.qualityId);
    const outW = expDim.width & ~1;
    const outH = expDim.height & ~1;

    const staticCanvas = document.createElement('canvas');
    staticCanvas.width = outW;
    staticCanvas.height = outH;
    const staticCtx = staticCanvas.getContext('2d');
    const rendered = renderCollageToContext(staticCtx, outW, outH, true, true);
    const rects = rendered.rects;

    const recCanvas = document.createElement('canvas');
    recCanvas.width = outW;
    recCanvas.height = outH;
    const recCtx = recCanvas.getContext('2d');

    await Promise.all(videoSlots.map((s) => new Promise((res) => {
      const rng = getEffectiveClipRange(s);
      const v = s.el;
      const done = () => res();
      v.addEventListener('seeked', done, { once: true });
      try { v.currentTime = rng.start; } catch (e) { res(); }
      setTimeout(res, 350);
    })));

    const videoStream = recCanvas.captureStream(30);
    let audioDest = null;
    const connectedAudioNodes = [];
    let combinedStream = videoStream;

    if (hasAudioSlot && (window.AudioContext || window.webkitAudioContext)) {
      try {
        const actx = ensureAudioContext();
        if (actx) {
          audioDest = actx.createMediaStreamDestination();
          videoSlots.forEach((s) => {
            if (s.muted || !s.el) return;
            attachSlotAudio(s);
            if (s._sourceNode) {
              if (!s._recordGain) {
                s._recordGain = actx.createGain();
                s._sourceNode.connect(s._recordGain);
              }
              s._recordGain.gain.setValueAtTime(1, actx.currentTime);
              s._recordGain.connect(audioDest);
              connectedAudioNodes.push(s._recordGain);
            }
            if (s._previewGain) s._previewGain.gain.setValueAtTime(0, actx.currentTime);
          });
          if (connectedAudioNodes.length > 0 && audioDest.stream.getAudioTracks().length > 0) {
            combinedStream = new MediaStream([...videoStream.getVideoTracks(), ...audioDest.stream.getAudioTracks()]);
          }
        }
      } catch (e) {
        combinedStream = videoStream;
      }
    }

    const disconnectAudio = () => {
      connectedAudioNodes.forEach((node) => {
        try { if (audioDest) node.disconnect(audioDest); } catch (e) {}
      });
      videoSlots.forEach((s) => {
        if (s._previewGain && state.audioCtx) {
          s._previewGain.gain.setValueAtTime(s.muted ? 0 : 1, state.audioCtx.currentTime);
        }
      });
    };

    const maxArchiveBps = Math.floor((140 * 1024 * 1024 * 8) / Math.max(4, durationSec));
    const targetBps = Math.max(600000, Math.min(expDim.videoBitsPerSecond, maxArchiveBps));

    const chunks = [];
    const recorder = new MediaRecorder(combinedStream, { mimeType: mime, videoBitsPerSecond: targetBps });
    const span = Math.max(1, progressEnd - progressStart);

    return new Promise((resolve, reject) => {
      let tickTimer = null;
      let aborted = false;
      const cleanup = () => {
        if (tickTimer) clearInterval(tickTimer);
        tickTimer = null;
        if (signal) signal.removeEventListener('abort', onAbort);
        videoSlots.forEach((s) => { try { s.el.pause(); } catch (e) {} });
        disconnectAudio();
      };
      const onAbort = () => {
        aborted = true;
        cleanup();
        try { if (recorder.state === 'recording') recorder.stop(); } catch (e) {}
        const err = new Error('Proses dibatalkan oleh pengguna.');
        err.name = 'AbortError';
        reject(err);
      };
      if (signal) signal.addEventListener('abort', onAbort, { once: true });

      recorder.ondataavailable = (ev) => {
        if (ev.data && ev.data.size > 0) chunks.push(ev.data);
      };
      recorder.onerror = (ev) => {
        cleanup();
        reject(new Error(ev.error ? ev.error.message : 'Gagal merekam video kolase.'));
      };
      recorder.onstop = () => {
        cleanup();
        if (aborted) return;
        drawCollage(false, true);
        const cleanMime = mime.split(';')[0];
        const blob = new Blob(chunks, { type: cleanMime });
        const ext = cleanMime.includes('mp4') ? 'mp4' : 'webm';
        resolve({ blob, mime: cleanMime, ext, width: outW, height: outH });
      };

      videoSlots.forEach((s) => s.el.play().catch(() => {}));
      const startedAt = performance.now();

      const drawFrame = () => {
        recCtx.fillStyle = '#0F172A';
        recCtx.fillRect(0, 0, outW, outH);
        activeSlotsSlice().forEach((slot, idx) => {
          if (!slot || slot.type !== 'video' || !slot.el) return;
          const rect = rects[idx];
          if (!rect) return;
          const rng = getEffectiveClipRange(slot);
          if (slot.el.currentTime >= rng.end) {
            try { slot.el.currentTime = rng.start; } catch (e) {}
          }
          const mw = slot.el.videoWidth;
          const mh = slot.el.videoHeight;
          if (mw > 0 && mh > 0) {
            const crop = Layouts.computeCoverCrop(mw, mh, rect.w, rect.h, slot.zoom, slot.offsetX, slot.offsetY);
            recCtx.drawImage(slot.el, crop.sx, crop.sy, crop.sw, crop.sh, rect.x, rect.y, rect.w, rect.h);
          }
        });
        recCtx.drawImage(staticCanvas, 0, 0);

        const elapsed = performance.now() - startedAt;
        const frac = Math.min(1, elapsed / durationMs);
        setUnifiedProgress(true, loadingLabel, progressStart + frac * span);
        if (elapsed >= durationMs) {
          if (recorder.state === 'recording') recorder.stop();
        }
      };

      recorder.start(250);
      drawFrame();
      tickTimer = setInterval(drawFrame, 33);
    });
  }

  function triggerBlobDownload(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  async function handleDownloadImage() {
    if (state.isExporting) return;
    if (filledSlotCount() === 0) {
      notify('Tambahkan foto/video terlebih dahulu.', 'warning');
      return;
    }
    const fmt = (els.selectImageFormat && els.selectImageFormat.value) || 'image/png';
    const ext = fmt === 'image/jpeg' ? 'jpg' : 'png';
    const general = isGeneralMode();
    const hari = (els.inputDokHari && els.inputDokHari.value.trim()) || (general ? 'KEGIATAN' : cfg.hariLabel);
    const judul = (els.inputDokJudul && els.inputDokJudul.value.trim()) || cfg.judulDefault;
    try {
      setUnifiedProgress(true, 'Menyiapkan gambar kolase...', 55, true);
      const res = await exportImageBlob(fmt);
      setUnifiedProgress(false, '', 0, true);
      triggerBlobDownload(res.blob, Layouts.formatCollageFilename(hari, general ? judul : state.namaOperasi, ext, general));
      notify(`Gambar kolase (${res.width}x${res.height} px) diunduh.`, 'success');
    } catch (err) {
      setUnifiedProgress(false, '', 0, true);
      notify(err.message || 'Gagal mengekspor gambar kolase.', 'error');
    }
  }

  async function handleDownloadVideo() {
    if (!hasVideoSlot() || state.isExporting) return;
    state.isExporting = true;
    state.activeAbortController = new AbortController();
    setActionButtonsDisabled(true);
    const loadingLabel = 'Menyiapkan video kolase...';
    setUnifiedProgress(true, loadingLabel, 2, true);

    try {
      const csrfToken = getCsrfToken();
      if (CAPS.server_render && ChunkUploader) {
        const res = await runServerFfmpegPipeline('download', csrfToken, state.activeAbortController.signal, loadingLabel);
        const dlUrl = res.jobResult && res.jobResult.download_url;
        setUnifiedProgress(false, '', 0, true);
        if (dlUrl) {
          const a = document.createElement('a');
          a.href = dlUrl;
          a.download = res.downloadFilename;
          document.body.appendChild(a);
          a.click();
          document.body.removeChild(a);
          notify(`Video kolase MP4 (${res.width}x${res.height} px) siap diunduh.`, 'success');
        }
      } else {
        const general = isGeneralMode();
        const hari = (els.inputDokHari && els.inputDokHari.value.trim()) || (general ? 'KEGIATAN' : cfg.hariLabel);
        const judul = (els.inputDokJudul && els.inputDokJudul.value.trim()) || cfg.judulDefault;
        const vidRes = await exportVideoBlobClientFallback(state.activeAbortController.signal, 5, 98, loadingLabel);
        setUnifiedProgress(false, '', 0, true);
        triggerBlobDownload(vidRes.blob, Layouts.formatCollageFilename(hari, general ? judul : state.namaOperasi, vidRes.ext, general));
        notify(`Video kolase (${vidRes.width}x${vidRes.height} px) diunduh.`, 'success');
      }
    } catch (err) {
      setUnifiedProgress(false, '', 0, true);
      if (!err || err.name !== 'AbortError') {
        notify((err && err.message) || 'Gagal mengekspor video kolase.', 'error');
      } else {
        notify('Proses dibatalkan.', 'info');
      }
    } finally {
      state.isExporting = false;
      state.activeAbortController = null;
      state.activeServerJobId = null;
      setActionButtonsDisabled(false);
    }
  }

  async function finalizeSavedSuccess(outW, outH, isEdit) {
    const general = isGeneralMode();
    hideUndoBar();
    state.isDirty = false;
    await clearDraftStorage();
    setUnifiedProgress(false, '', 0, true);

    const successMsg = isEdit
      ? 'Perubahan dokumentasi kolase berhasil disimpan!'
      : (skCtx
          ? 'Kolase tersimpan di Arsip Dokumentasi dan otomatis masuk ke Tab Dokumentasi Siaga SAR Khusus!'
          : (general ? 'Dokumentasi umum berhasil disimpan ke arsip!' : 'Dokumentasi kolase berhasil disimpan ke arsip operasi!'));
    notify(successMsg, 'success');

    if (typeof Swal !== 'undefined') {
      const go = await Swal.fire({
        title: isEdit ? 'Perubahan Tersimpan' : 'Dokumentasi Tersimpan',
        text: isEdit
          ? `Arsip dokumentasi #${cfg.editDoc.id} (${outW}x${outH} px) berhasil diperbarui.`
          : (skCtx
              ? `Kolase resolusi ${outW}x${outH} px tersimpan di Arsip Dokumentasi sekaligus otomatis masuk ke Tab Dokumentasi Siaga SAR Khusus.`
              : `Kolase resolusi ${outW}x${outH} px telah tersimpan rapi di arsip.`),
        icon: 'success',
        showCancelButton: true,
        confirmButtonColor: '#ea580c',
        confirmButtonText: skCtx ? 'Kembali ke Dokumentasi Siaga' : (cfg.allowOperasiSelect ? 'Lihat Pusat Dokumentasi' : 'Lihat Arsip Operasi'),
        cancelButtonText: isEdit ? 'Lanjut Edit' : 'Buat Kolase Lagi',
        reverseButtons: true,
      });
      if (go.isConfirmed && cfg.backDetailUrl) {
        window.location.href = cfg.backDetailUrl;
      }
    }
  }

  async function handleSaveToArchive() {
    if (state.isExporting) return;
    const filled = filledSlotCount();
    if (filled < Layouts.MIN_SLOTS) {
      notify(`Isi minimal ${Layouts.MIN_SLOTS} slot foto/video sebelum menyimpan (saat ini ${filled} terisi).`, 'warning');
      return;
    }

    stopPlayback();
    state.isExporting = true;
    state.activeAbortController = new AbortController();
    setActionButtonsDisabled(true);

    const isEdit = !!(cfg.editDoc && cfg.editDoc.id);
    const loadingLabel = isEdit ? 'Menyimpan perubahan dokumentasi...' : 'Menyimpan dokumentasi...';
    setUnifiedProgress(true, loadingLabel, 2, true);
    scheduleDraftSave(true);

    try {
      const csrfToken = getCsrfToken();
      const signal = state.activeAbortController.signal;
      const hasVid = hasVideoSlot();

      if (hasVid && CAPS.server_render && ChunkUploader) {
        const res = await runServerFfmpegPipeline('archive', csrfToken, signal, loadingLabel);
        await finalizeSavedSuccess(res.width, res.height, isEdit);
        return;
      }

      const preset = Layouts.getCanvasPreset(state.canvasPresetId);
      const general = isGeneralMode();
      const hari = (els.inputDokHari && els.inputDokHari.value.trim()) || (general ? 'KEGIATAN' : cfg.hariLabel);
      const judul = (els.inputDokJudul && els.inputDokJudul.value.trim()) || (general ? 'Dokumentasi Kegiatan KPP Kelas A Kendari' : cfg.judulDefault);
      const tanggal = (els.inputDokTanggal && els.inputDokTanggal.value.trim()) || cfg.tanggalDefault;

      let mediaBlob;
      let mediaFilename;
      let outW = preset.width;
      let outH = preset.height;
      let thumbBlob = null;

      if (hasVid) {
        await uploadPendingSourcesChunked(csrfToken, signal, 4, 28, loadingLabel);
        const thumbRes = await exportImageBlob('image/jpeg', 'fhd');
        thumbBlob = thumbRes.blob;
        const vidRes = await exportVideoBlobClientFallback(signal, 28, 74, loadingLabel);
        if (vidRes.blob.size > MAX_FINAL_BYTES) {
          throw new Error('Ukuran hasil video melebihi batas maksimal 150 MB. Coba turunkan kualitas atau potong durasi.');
        }
        mediaBlob = vidRes.blob;
        mediaFilename = Layouts.formatCollageFilename(hari, general ? judul : state.namaOperasi, vidRes.ext, general);
        outW = vidRes.width;
        outH = vidRes.height;
      } else {
        const fmt = (els.selectImageFormat && els.selectImageFormat.value) || 'image/png';
        const ext = fmt === 'image/jpeg' ? 'jpg' : 'png';
        setUnifiedProgress(true, loadingLabel, 8);
        const imgRes = await exportImageBlob(fmt);
        if (imgRes.blob.size > MAX_FINAL_BYTES) {
          throw new Error('Ukuran hasil gambar melebihi batas maksimal 150 MB.');
        }
        mediaBlob = imgRes.blob;
        mediaFilename = Layouts.formatCollageFilename(hari, general ? judul : state.namaOperasi, ext, general);
        outW = imgRes.width;
        outH = imgRes.height;

        await uploadPendingSourcesChunked(csrfToken, signal, 12, 62, loadingLabel);
      }

      const upStart = hasVid ? 74 : 62;
      const mediaUp = await ChunkUploader.uploadBlobChunked({
        blob: mediaBlob,
        fileName: mediaFilename,
        purpose: 'final_media',
        idOperasi: state.idOperasi,
        chunkSize: CHUNK_BYTES,
        uploadApiBase: cfg.uploadApiBase,
        csrfToken,
        signal,
        onProgress: (loaded, total) => {
          const frac = total > 0 ? loaded / total : 0;
          setUnifiedProgress(true, loadingLabel, upStart + frac * (94 - upStart));
        },
      });

      let thumbUploadId = '';
      if (thumbBlob) {
        const tUp = await ChunkUploader.uploadBlobChunked({
          blob: thumbBlob,
          fileName: 'poster.jpg',
          purpose: 'final_thumb',
          idOperasi: state.idOperasi,
          chunkSize: CHUNK_BYTES,
          uploadApiBase: cfg.uploadApiBase,
          csrfToken,
          signal,
        });
        thumbUploadId = tUp.upload_id || '';
      }

      setUnifiedProgress(true, loadingLabel, 96);

      const endpoint = isEdit ? `${cfg.apiEndpoint}/${cfg.editDoc.id}` : cfg.apiEndpoint;
      const resp = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        signal,
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          media_upload_id: mediaUp.upload_id,
          thumb_upload_id: thumbUploadId,
          id_operasi: state.idOperasi,
          judul,
          hari_ke: hari,
          tanggal_label: tanggal,
          aspect_ratio: preset.ratio,
          orientation: preset.orientation,
          slot_count: state.slotCount,
          layout_preset: state.styleId + ':' + state.layoutId,
          width_px: outW,
          height_px: outH,
          project_json: buildProjectJson(),
          sk_id_periode: skCtx ? Number(skCtx.idPeriode) : 0,
          sk_tanggal: skCtx ? String(skCtx.tanggal) : '',
          sk_id_posko: skCtx ? Number(skCtx.idPosko || 0) : 0,
          sk_id_laporan: skCtx ? Number(skCtx.idLaporan || 0) : 0,
          sk_lokasi: skCtx ? String(skCtx.lokasi || '') : '',
          sk_mode: skCtx ? String(state.collageMode || 'gabungan') : '',
          csrf_token: csrfToken,
        }),
      });
      const data = await resp.json().catch(() => null);
      if (!resp.ok || !data || !data.success) {
        throw new Error((data && (data.message || data.error)) || 'Gagal menyimpan dokumentasi ke arsip.');
      }

      setUnifiedProgress(true, loadingLabel, 100);
      await finalizeSavedSuccess(outW, outH, isEdit);
    } catch (err) {
      setUnifiedProgress(false, '', 0, true);
      if (err && err.name === 'AbortError') {
        notify('Penyimpanan dibatalkan. Media Anda tetap aman tersimpan di draf.', 'info');
      } else {
        notify((err && err.message) || 'Gagal menyimpan arsip dokumentasi.', 'error');
      }
    } finally {
      state.isExporting = false;
      state.activeAbortController = null;
      state.activeServerJobId = null;
      setActionButtonsDisabled(false);
    }
  }

  async function handleCancelExport() {
    if (state.activeServerJobId) {
      const jobId = state.activeServerJobId;
      const jobsBase = (cfg.jobsApiBase || ((window.BASE_URL || '') + '/api/index.php?path=/dokumentasi/jobs')).replace(/\/+$/, '');
      fetch(`${jobsBase}/${jobId}`, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': getCsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
      }).catch(() => {});
      if (DraftStore) DraftStore.patchActiveJob(DRAFT_SCOPE_KEY, null).catch(() => {});
    }
    if (state.activeAbortController) {
      state.activeAbortController.abort();
    }
  }

  // --- Wire Events ---
  els.tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => setActiveStudioTab(btn.dataset.studioTab));
  });

  els.styleBtns.forEach((btn) => {
    btn.addEventListener('click', () => setStyle(btn.dataset.styleId));
  });

  els.orientTabs.forEach((tab) => {
    tab.addEventListener('click', () => setOrientation(tab.dataset.orient || 'vertical'));
  });

  els.slotCountBtns.forEach((btn) => {
    btn.addEventListener('click', () => setSlotCount(Number(btn.dataset.slotCount)));
  });

  els.collageModeBtns.forEach((btn) => {
    btn.addEventListener('click', () => setCollageMode(btn.dataset.collageMode || 'biasa', false));
  });

  els.slotOrientBtns.forEach((btn) => {
    btn.addEventListener('click', () => setSlotOrientation(btn.dataset.slotOrient || 'landscape', false));
  });

  els.fitModeBtns.forEach((btn) => {
    btn.addEventListener('click', () => setFitMode(btn.dataset.fitMode || 'cover', false));
  });

  if (els.inputSelectedSlotLabel) {
    els.inputSelectedSlotLabel.addEventListener('input', () => {
      const idx = state.selectedSlotIndex;
      if (idx < 0 || idx >= state.slotCount) return;
      ensureSlotsLength(state.slotCount);
      state.slotLabels[idx] = els.inputSelectedSlotLabel.value;
      const listInp = els.slotLabelsList ? els.slotLabelsList.querySelector(`[data-slot-label-idx="${idx}"]`) : null;
      if (listInp) listInp.value = els.inputSelectedSlotLabel.value;
      drawCollage(false, true);
      scheduleDraftSave();
    });
  }

  if (els.btnFillPresetKppLabels) {
    els.btnFillPresetKppLabels.addEventListener('click', () => {
      ensureSlotsLength(state.slotCount);
      for (let i = 0; i < state.slotCount; i++) {
        if (!String(state.slotLabels[i] || '').trim()) {
          state.slotLabels[i] = PRESET_KPP_LABELS[i % PRESET_KPP_LABELS.length];
        }
      }
      renderSlotLabelsPanel();
      if (els.inputSelectedSlotLabel) {
        els.inputSelectedSlotLabel.value = String(state.slotLabels[state.selectedSlotIndex] || '');
      }
      drawCollage(false, false);
      scheduleDraftSave();
      notify('Saran label unit KPP berhasil diisi ke slot kosong.', 'info');
    });
  }

  if (els.btnClearAllLabels) {
    els.btnClearAllLabels.addEventListener('click', () => {
      state.slotLabels = Array(Math.max(state.slotCount, 12)).fill('');
      renderSlotLabelsPanel();
      if (els.inputSelectedSlotLabel) els.inputSelectedSlotLabel.value = '';
      drawCollage(false, false);
      scheduleDraftSave();
    });
  }

  // --- Multi-Select Studio Archive Picker (untuk Gabungan Berlabel & semua mode) ---
  let archiveItemsCache = [];
  let archiveSelectedIds = [];

  function closeStudioArchivePicker() {
    if (!els.studioArchivePickerModal) return;
    els.studioArchivePickerModal.classList.add('hidden');
    els.studioArchivePickerModal.classList.remove('flex');
  }

  function renderStudioArchiveList() {
    if (!els.studioArchiveListBody) return;
    const q = (els.studioArchiveSearch ? els.studioArchiveSearch.value : '').trim().toLowerCase();
    const scopeVal = (els.studioArchiveScopeFilter ? els.studioArchiveScopeFilter.value : 'all');
    const editId = (cfg.editDoc && cfg.editDoc.id) ? Number(cfg.editDoc.id) : 0;

    const filtered = archiveItemsCache.filter((it) => {
      if (editId > 0 && Number(it.id_dokumentasi) === editId) return false;
      if (scopeVal === 'umum' && it.id_operasi !== null && Number(it.id_operasi) > 0) return false;
      if (scopeVal === 'operasi' && !(it.id_operasi !== null && Number(it.id_operasi) > 0)) return false;
      if (!q) return true;
      const hay = [it.judul, it.tanggal_label, it.nama_operasi, it.hari_ke].map((v) => String(v || '').toLowerCase()).join(' ');
      return hay.includes(q);
    });

    if (els.studioArchiveCountBadge) {
      els.studioArchiveCountBadge.textContent = `${filtered.length} gambar`;
    }
    if (els.studioArchiveSelectedHint) {
      els.studioArchiveSelectedHint.textContent = `${archiveSelectedIds.length} kolase dipilih (maks ${Layouts.MAX_SLOTS})`;
    }
    if (els.btnStudioArchiveConfirm) {
      els.btnStudioArchiveConfirm.disabled = archiveSelectedIds.length === 0;
      els.btnStudioArchiveConfirm.textContent = `Muat (${archiveSelectedIds.length}) ke Slot`;
    }

    if (!filtered.length) {
      els.studioArchiveListBody.innerHTML = '<div class="p-6 text-center text-slate-400 italic">Tidak ada kolase gambar yang cocok di Arsip Studio.</div>';
      return;
    }

    const eyeSvg = (window.SkStudioPicker && window.SkStudioPicker.EYE_SVG) || 'Lihat';
    els.studioArchiveListBody.innerHTML = filtered.map((it) => {
      const idDok = Number(it.id_dokumentasi);
      const orderPos = archiveSelectedIds.indexOf(idDok);
      const isPicked = orderPos >= 0;
      const sub = [it.tanggal_label, it.nama_operasi || 'Dokumentasi Umum', `${it.aspect_ratio || '2:3'}`, `${it.slot_count || 6} slot`].filter(Boolean).join(' • ');
      return `<div class="px-4 py-2.5 flex items-center gap-3 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition cursor-pointer" data-archive-row="${idDok}">
        <span class="w-6 h-6 rounded-md border flex items-center justify-center text-[11px] font-mono font-bold shrink-0 ${isPicked ? 'bg-orange-600 border-orange-600 text-white' : 'border-slate-300 dark:border-slate-600 text-slate-400'}">${isPicked ? (orderPos + 1) : ''}</span>
        <div class="min-w-0 flex-1">
          <div class="font-semibold text-slate-900 dark:text-slate-100 truncate">${escapeHtml(it.judul || 'Kolase')}</div>
          <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">${escapeHtml(sub)}</div>
        </div>
        <button type="button" class="dok-archive-eye inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 cursor-pointer shrink-0" data-archive-eye="${idDok}" title="Lihat pratinjau penuh" aria-label="Lihat pratinjau ${escapeHtml(it.judul || 'kolase')}">${eyeSvg}</button>
      </div>`;
    }).join('');

    els.studioArchiveListBody.querySelectorAll('[data-archive-row]').forEach((row) => {
      row.addEventListener('click', (ev) => {
        if (ev.target.closest('[data-archive-eye]')) return;
        const idDok = Number(row.dataset.archiveRow);
        const pos = archiveSelectedIds.indexOf(idDok);
        if (pos >= 0) {
          archiveSelectedIds.splice(pos, 1);
        } else {
          if (archiveSelectedIds.length >= Layouts.MAX_SLOTS) {
            notify(`Maksimal ${Layouts.MAX_SLOTS} kolase dapat dimuat sekaligus.`, 'warning');
            return;
          }
          archiveSelectedIds.push(idDok);
        }
        renderStudioArchiveList();
      });
    });

    els.studioArchiveListBody.querySelectorAll('[data-archive-eye]').forEach((btn) => {
      btn.addEventListener('click', (ev) => {
        ev.stopPropagation();
        const idDok = Number(btn.dataset.archiveEye);
        const it = archiveItemsCache.find((x) => Number(x.id_dokumentasi) === idDok);
        if (!it || !window.SkStudioPicker) return;
        window.SkStudioPicker.previewImage({
          url: it.file_url || ((window.BASE_URL || '') + '/' + String(it.file_path || '').replace(/^\/+/, '')),
          title: it.judul || 'Kolase Dokumentasi',
          subtitle: [it.tanggal_label, it.nama_operasi || 'Dokumentasi Umum'].filter(Boolean).join(' • '),
          canPick: !archiveSelectedIds.includes(idDok),
          onPick: () => {
            if (archiveSelectedIds.length < Layouts.MAX_SLOTS && !archiveSelectedIds.includes(idDok)) {
              archiveSelectedIds.push(idDok);
              renderStudioArchiveList();
            }
          },
        });
      });
    });
  }

  function extractRelUploadPath(it) {
    const raw = String((it && (it.file_path || it.path)) || '').replace(/^\/+/, '');
    if (raw) return raw;
    const urlStr = String((it && it.file_url) || '');
    const m = /(uploads\/[A-Za-z0-9_\/.\-]+)/.exec(urlStr);
    return m ? m[1] : '';
  }

  async function openStudioArchivePicker() {
    if (!els.studioArchivePickerModal) return;
    archiveSelectedIds = [];
    if (els.studioArchiveSearch) els.studioArchiveSearch.value = '';
    if (els.studioArchiveScopeFilter) els.studioArchiveScopeFilter.value = 'all';
    els.studioArchivePickerModal.classList.remove('hidden');
    els.studioArchivePickerModal.classList.add('flex');
    if (els.studioArchiveListBody) {
      els.studioArchiveListBody.innerHTML = '<div class="p-6 text-center text-slate-400">Memuat arsip kolase dari Studio...</div>';
    }
    try {
      const base = (window.BASE_URL || '').replace(/\/+$/, '');
      const resp = await fetch(`${base}/api/index.php?path=${encodeURIComponent('/dokumentasi')}&media_type=image`, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      const json = await resp.json().catch(() => ({}));
      const list = (json && Array.isArray(json.items)) ? json.items : (json && json.data && Array.isArray(json.data.items) ? json.data.items : []);
      archiveItemsCache = list.filter((it) => (it.media_type || 'image') === 'image' && extractRelUploadPath(it) !== '');
      renderStudioArchiveList();
    } catch {
      archiveItemsCache = [];
      if (els.studioArchiveListBody) {
        els.studioArchiveListBody.innerHTML = '<div class="p-6 text-center text-rose-500">Gagal memuat daftar arsip Studio.</div>';
      }
    }
  }

  async function confirmStudioArchivePicker() {
    const picked = archiveSelectedIds
      .map((id) => archiveItemsCache.find((x) => Number(x.id_dokumentasi) === id))
      .filter(Boolean);
    if (!picked.length) return;
    closeStudioArchivePicker();

    const currentFilled = filledSlotCount();
    const targetCount = currentFilled === 0
      ? Layouts.clampSlotCount(picked.length)
      : Layouts.clampSlotCount(Math.min(Layouts.MAX_SLOTS, Math.max(state.slotCount, currentFilled + picked.length)));
    if (targetCount !== state.slotCount) {
      state.slotCount = targetCount;
      ensureSlotsLength(targetCount);
      state.layoutId = Layouts.getRecommendedLayoutId(targetCount, state.orientation, state.slotOrientation, state.collageMode);
      els.slotCountBtns.forEach((b) => { b.dataset.active = Number(b.dataset.slotCount) === targetCount ? 'true' : 'false'; });
      renderLayoutVariants();
    }

    let cursor = 0;
    const tasks = [];
    for (const it of picked) {
      while (cursor < state.slotCount && state.slots[cursor]) cursor++;
      if (cursor >= state.slotCount) break;
      const slotIdx = cursor++;
      const relPath = extractRelUploadPath(it);
      const url = it.file_url || ((window.BASE_URL || '') + '/' + relPath);
      tasks.push(loadRemoteSlotIntoSlot({
        type: 'image',
        path: relPath,
        url,
        name: it.judul || `Kolase #${it.id_dokumentasi}`,
        fitMode: state.collageMode === 'gabungan' ? 'contain' : '',
        zoom: 1,
        offsetX: 0,
        offsetY: 0,
      }, slotIdx));
    }
    await Promise.all(tasks);
    refreshAllUI();
    scheduleDraftSave(true);
    notify(`${tasks.length} kolase dari Arsip Studio berhasil dimuat.`, 'success');
  }

  if (els.btnPickStudioArchive) els.btnPickStudioArchive.addEventListener('click', openStudioArchivePicker);
  if (els.btnCloseStudioArchiveModal) els.btnCloseStudioArchiveModal.addEventListener('click', closeStudioArchivePicker);
  if (els.btnCancelStudioArchive) els.btnCancelStudioArchive.addEventListener('click', closeStudioArchivePicker);
  if (els.btnStudioArchiveConfirm) els.btnStudioArchiveConfirm.addEventListener('click', confirmStudioArchivePicker);
  if (els.studioArchiveSearch) els.studioArchiveSearch.addEventListener('input', renderStudioArchiveList);
  if (els.studioArchiveScopeFilter) els.studioArchiveScopeFilter.addEventListener('change', renderStudioArchiveList);
  if (els.studioArchivePickerModal) {
    els.studioArchivePickerModal.addEventListener('click', (ev) => {
      if (ev.target === els.studioArchivePickerModal) closeStudioArchivePicker();
    });
  }
  document.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Escape' || !els.studioArchivePickerModal) return;
    const lb = document.getElementById('skImagePreviewLightbox');
    if (lb && !lb.classList.contains('hidden')) return;
    if (!els.studioArchivePickerModal.classList.contains('hidden')) {
      closeStudioArchivePicker();
    }
  });

  // Date Picker -> otomatis format Hari & Tanggal Indonesia
  if (els.inputDokTanggalDate) {
    els.inputDokTanggalDate.addEventListener('change', () => {
      syncDateFromPicker(els.inputDokTanggalDate.value);
      drawCollage(false, true);
      scheduleDraftSave();
    });
  }

  // Inline Title Style Controls (Focus, Alignment, Size)
  if (els.btnFocusInlineTitle) {
    els.btnFocusInlineTitle.addEventListener('click', () => openInlineTitleEditor());
  }
  els.titleAlignBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const al = btn.dataset.titleAlign;
      if (!['left', 'center', 'right'].includes(al)) return;
      state.titleAlign = al;
      syncTitleStyleControls();
      const inlineTa = overlayEl ? overlayEl.querySelector('.dok-inline-title-editor') : null;
      if (inlineTa) inlineTa.style.textAlign = al;
      drawCollage(false, state.isEditingTitle);
      scheduleDraftSave();
    });
  });
  if (els.btnTitleSizeDown) {
    els.btnTitleSizeDown.addEventListener('click', () => {
      state.titleScale = Math.max(0.7, Math.round((state.titleScale - 0.1) * 100) / 100);
      syncTitleStyleControls();
      drawCollage(false, state.isEditingTitle);
      const inlineTa = overlayEl ? overlayEl.querySelector('.dok-inline-title-editor') : null;
      if (inlineTa && state.titleBoxCache) {
        const scalePx = canvas.getBoundingClientRect().width / Math.max(1, canvas.width || 1080);
        inlineTa.style.fontSize = Math.max(11, Math.round(state.titleBoxCache.fontSize * scalePx)) + 'px';
      }
      scheduleDraftSave();
    });
  }
  if (els.btnTitleSizeUp) {
    els.btnTitleSizeUp.addEventListener('click', () => {
      state.titleScale = Math.min(1.6, Math.round((state.titleScale + 0.1) * 100) / 100);
      syncTitleStyleControls();
      drawCollage(false, state.isEditingTitle);
      const inlineTa = overlayEl ? overlayEl.querySelector('.dok-inline-title-editor') : null;
      if (inlineTa && state.titleBoxCache) {
        const scalePx = canvas.getBoundingClientRect().width / Math.max(1, canvas.width || 1080);
        inlineTa.style.fontSize = Math.max(11, Math.round(state.titleBoxCache.fontSize * scalePx)) + 'px';
      }
      scheduleDraftSave();
    });
  }

  if (els.selectExportQuality) {
    els.selectExportQuality.addEventListener('change', () => {
      state.qualityId = els.selectExportQuality.value || 'fhd';
      syncModeAndCounters();
      scheduleDraftSave();
    });
  }

  if (els.selectVideoDuration) {
    els.selectVideoDuration.addEventListener('change', () => {
      syncModeAndCounters();
      scheduleDraftSave();
    });
  }

  if (els.selectImageFormat) {
    els.selectImageFormat.addEventListener('change', () => scheduleDraftSave());
  }

  if (els.bulkMediaInput) {
    els.bulkMediaInput.addEventListener('change', (e) => {
      handleBulkFiles(e.target.files);
      e.target.value = '';
    });
  }

  if (els.bulkMediaDropzone) {
    ['dragenter', 'dragover'].forEach((evt) => {
      els.bulkMediaDropzone.addEventListener(evt, (e) => {
        e.preventDefault();
        els.bulkMediaDropzone.classList.add('is-dragover');
      });
    });
    ['dragleave', 'drop'].forEach((evt) => {
      els.bulkMediaDropzone.addEventListener(evt, (e) => {
        e.preventDefault();
        els.bulkMediaDropzone.classList.remove('is-dragover');
      });
    });
    els.bulkMediaDropzone.addEventListener('drop', (e) => {
      if (e.dataTransfer && e.dataTransfer.files) handleBulkFiles(e.dataTransfer.files);
    });
  }

  if (els.singleSlotInput) {
    els.singleSlotInput.addEventListener('change', async (e) => {
      const f = e.target.files && e.target.files[0];
      if (!f) return;
      await loadFileIntoSlot(f, replaceTargetIndex);
      state.selectedSlotIndex = replaceTargetIndex;
      refreshAllUI();
      scheduleDraftSave(true);
      e.target.value = '';
    });
  }

  if (els.btnClearAllSlots) {
    els.btnClearAllSlots.addEventListener('click', clearAllSlots);
  }

  // Contextual Selected Slot Action Bar Wiring (Tanpa Tombol Tukar)
  if (els.btnSlotReplace) {
    els.btnSlotReplace.addEventListener('click', () => {
      replaceTargetIndex = state.selectedSlotIndex;
      if (els.singleSlotInput) {
        els.singleSlotInput.value = '';
        els.singleSlotInput.click();
      }
    });
  }
  if (els.btnSlotZoomOut) {
    els.btnSlotZoomOut.addEventListener('click', () => {
      const slot = state.slots[state.selectedSlotIndex];
      if (!slot) return;
      slot.zoom = Math.max(1, Math.round((slot.zoom - 0.15) * 100) / 100);
      drawCollage(false, true);
      scheduleDraftSave();
    });
  }
  if (els.btnSlotZoomFit) {
    els.btnSlotZoomFit.addEventListener('click', () => {
      const slot = state.slots[state.selectedSlotIndex];
      if (!slot) return;
      slot.zoom = 1;
      slot.offsetX = 0;
      slot.offsetY = 0;
      drawCollage(false, true);
      scheduleDraftSave();
    });
  }
  if (els.btnSlotZoomIn) {
    els.btnSlotZoomIn.addEventListener('click', () => {
      const slot = state.slots[state.selectedSlotIndex];
      if (!slot) return;
      slot.zoom = Math.min(2.5, Math.round((slot.zoom + 0.15) * 100) / 100);
      drawCollage(false, true);
      scheduleDraftSave();
    });
  }
  if (els.btnSlotMute) {
    els.btnSlotMute.addEventListener('click', () => {
      const slot = state.slots[state.selectedSlotIndex];
      if (!slot || slot.type !== 'video') return;
      slot.muted = !slot.muted;
      if (slot._previewGain && state.audioCtx) {
        slot._previewGain.gain.setValueAtTime(slot.muted ? 0 : 1, state.audioCtx.currentTime);
      }
      if (slot.el && !slot._previewGain) {
        slot.el.muted = slot.muted;
      }
      syncSelectedSlotActionBar();
      scheduleDraftSave();
    });
  }
  if (els.btnSlotTrim) {
    els.btnSlotTrim.addEventListener('click', () => {
      openVideoTrimModal(state.selectedSlotIndex);
    });
  }
  if (els.btnSlotDelete) {
    els.btnSlotDelete.addEventListener('click', () => {
      clearSlot(state.selectedSlotIndex);
    });
  }

  // Video Trim Modal Dual-Thumb Slider Wiring (Tanpa tombol Set Mulai / Set Akhir)
  if (els.trimStartRange) {
    els.trimStartRange.addEventListener('input', () => {
      const maxDur = Number(els.trimStartRange.max) || 10;
      let s = Number(els.trimStartRange.value) || 0;
      let e = Number(els.trimEndRange.value) || maxDur;
      if (s > e - 0.5) {
        s = Math.max(0, e - 0.5);
        els.trimStartRange.value = String(Math.round(s * 10) / 10);
      }
      if ((e - s) > MAX_VIDEO_SECONDS) {
        e = Math.min(maxDur, s + MAX_VIDEO_SECONDS);
        els.trimEndRange.value = String(Math.round(e * 10) / 10);
      }
      if (els.trimPreviewVideo) {
        try { els.trimPreviewVideo.currentTime = s; } catch (err) {}
      }
      updateTrimModalVisuals();
    });
  }
  if (els.trimEndRange) {
    els.trimEndRange.addEventListener('input', () => {
      const maxDur = Number(els.trimEndRange.max) || 10;
      let s = Number(els.trimStartRange.value) || 0;
      let e = Number(els.trimEndRange.value) || maxDur;
      if (e < s + 0.5) {
        e = Math.min(maxDur, s + 0.5);
        els.trimEndRange.value = String(Math.round(e * 10) / 10);
      }
      if ((e - s) > MAX_VIDEO_SECONDS) {
        s = Math.max(0, e - MAX_VIDEO_SECONDS);
        els.trimStartRange.value = String(Math.round(s * 10) / 10);
      }
      if (els.trimPreviewVideo) {
        try { els.trimPreviewVideo.currentTime = e; } catch (err) {}
      }
      updateTrimModalVisuals();
    });
  }
  if (els.btnTrimPlaySelection) {
    els.btnTrimPlaySelection.addEventListener('click', () => {
      if (!els.trimPreviewVideo) return;
      if (!els.trimPreviewVideo.paused) {
        stopTrimPreviewPlayback();
        return;
      }
      const s = Number(els.trimStartRange.value) || 0;
      const e = Number(els.trimEndRange.value) || 10;
      if (state.trimPreviewLoopId) clearInterval(state.trimPreviewLoopId);
      if (els.trimPreviewVideo.currentTime < s || els.trimPreviewVideo.currentTime >= e - 0.1) {
        try { els.trimPreviewVideo.currentTime = s; } catch (err) {}
      }
      syncTrimPlayIconUI(true);
      els.trimPreviewVideo.play().catch(() => syncTrimPlayIconUI(false));
      state.trimPreviewLoopId = setInterval(() => {
        if (!els.trimPreviewVideo || els.trimPreviewVideo.paused) {
          stopTrimPreviewPlayback();
          return;
        }
        if (els.trimPreviewVideo.currentTime >= e) {
          stopTrimPreviewPlayback();
          try { els.trimPreviewVideo.currentTime = s; } catch (err) {}
        }
      }, 100);
    });
  }
  if (els.trimPreviewVideo) {
    els.trimPreviewVideo.addEventListener('pause', () => syncTrimPlayIconUI(false));
    els.trimPreviewVideo.addEventListener('play', () => syncTrimPlayIconUI(true));
  }
  if (els.btnTrimReset) {
    els.btnTrimReset.addEventListener('click', () => {
      stopTrimPreviewPlayback();
      const maxDur = Number(els.trimEndRange.max) || 10;
      els.trimStartRange.value = '0';
      els.trimEndRange.value = String(Math.round(Math.min(maxDur, MAX_VIDEO_SECONDS) * 10) / 10);
      updateTrimModalVisuals();
      if (els.trimPreviewVideo) {
        try { els.trimPreviewVideo.currentTime = 0; } catch (err) {}
      }
    });
  }
  if (els.btnCloseTrimModal) els.btnCloseTrimModal.addEventListener('click', closeVideoTrimModal);
  if (els.btnCancelTrim) els.btnCancelTrim.addEventListener('click', closeVideoTrimModal);
  if (els.btnApplyTrim) els.btnApplyTrim.addEventListener('click', applyVideoTrimFromModal);
  if (els.videoTrimModal) {
    els.videoTrimModal.addEventListener('click', (ev) => {
      if (ev.target === els.videoTrimModal) closeVideoTrimModal();
    });
  }

  // Bulk Mode Wiring
  if (els.btnToggleBulkMode) {
    els.btnToggleBulkMode.addEventListener('click', () => {
      state.bulkMode = !state.bulkMode;
      if (!state.bulkMode) state.bulkSelected.clear();
      syncModeAndCounters();
      syncInteractiveOverlay();
    });
  }
  if (els.btnBulkSelectAll) {
    els.btnBulkSelectAll.addEventListener('click', () => {
      for (let i = 0; i < state.slotCount; i++) {
        if (state.slots[i]) state.bulkSelected.add(i);
      }
      state.bulkMode = true;
      syncModeAndCounters();
      syncInteractiveOverlay();
    });
  }
  if (els.btnBulkDeleteSelected) {
    els.btnBulkDeleteSelected.addEventListener('click', clearSelectedBulkSlots);
  }
  if (els.btnBulkCancel) {
    els.btnBulkCancel.addEventListener('click', () => {
      state.bulkMode = false;
      state.bulkSelected.clear();
      syncModeAndCounters();
      syncInteractiveOverlay();
    });
  }

  if (els.selectDokOperasi) {
    els.selectDokOperasi.addEventListener('change', () => {
      const nextId = Number(els.selectDokOperasi.value) || 0;
      state.idOperasi = nextId > 0 ? nextId : 0;
      const opt = state.idOperasi > 0 ? findOperasiOption(state.idOperasi) : null;
      state.namaOperasi = opt ? String(opt.nama || '') : '';
      syncOperasiSelectionUI(true);
      drawCollage(false, false);
      scheduleDraftSave();
    });
  }

  if (els.btnToggleVideoPlay) {
    els.btnToggleVideoPlay.addEventListener('click', () => {
      if (state.isPlaying) stopPlayback();
      else startPlayback();
    });
  }

  if (els.btnTopDownloadImg) els.btnTopDownloadImg.addEventListener('click', handleDownloadImage);
  if (els.btnTopDownloadVid) els.btnTopDownloadVid.addEventListener('click', handleDownloadVideo);
  if (els.btnSaveArchive) els.btnSaveArchive.addEventListener('click', handleSaveToArchive);
  if (els.btnCancelExport) els.btnCancelExport.addEventListener('click', handleCancelExport);
  if (els.btnUndoDeleteSlot) els.btnUndoDeleteSlot.addEventListener('click', undoLastSlotDeletion);
  if (els.btnDismissUndoSlot) els.btnDismissUndoSlot.addEventListener('click', hideUndoBar);
  if (els.btnDiscardDraft) els.btnDiscardDraft.addEventListener('click', discardDraftAndReloadOriginal);
  if (els.btnCancelEdit) els.btnCancelEdit.addEventListener('click', handleCancelEdit);
  if (els.btnStudioBack) els.btnStudioBack.addEventListener('click', handleBackNavigation);

  function releaseAllCurrentSlots() {
    stopPlayback();
    for (let i = 0; i < state.slots.length; i++) {
      releaseSlotResources(state.slots[i]);
      state.slots[i] = null;
    }
    state.bulkSelected.clear();
    state.bulkMode = false;
  }

  async function discardDraftAndReloadOriginal() {
    if (state.isExporting) return;
    hideUndoBar();
    await clearDraftStorage();
    if (cfg.editDoc && cfg.editDoc.id) {
      await hydrateEditDoc(cfg.editDoc);
      state.isDirty = false;
      notify('Arsip asli dari database berhasil dimuat ulang.', 'success');
    } else {
      releaseAllCurrentSlots();
      state.isDirty = false;
      refreshAllUI();
      notify('Draf lokal berhasil dibersihkan.', 'info');
    }
  }

  async function handleCancelEdit() {
    if (state.isExporting) {
      await handleCancelExport();
    }
    if (state.isDirty && typeof Swal !== 'undefined') {
      const res = await Swal.fire({
        title: 'Batalkan Edit Dokumentasi?',
        text: 'Perubahan yang belum disimpan akan dibuang dan arsip asli tetap utuh.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Buang Perubahan & Kembali',
        cancelButtonText: 'Lanjut Edit',
        confirmButtonColor: '#EF4444',
        reverseButtons: true,
        allowOutsideClick: false,
      });
      if (!res.isConfirmed) return;
    } else if (state.isDirty) {
      if (!window.confirm('Batalkan edit dan buang perubahan yang belum disimpan?')) return;
    }
    hideUndoBar();
    await clearDraftStorage();
    state.isDirty = false;
    window.location.href = cfg.backDetailUrl || ((window.BASE_URL || '') + '/dokumentasi.php');
  }

  async function handleBackNavigation(e) {
    const isEdit = !!(cfg.editDoc && cfg.editDoc.id);
    if (!isEdit) return;
    e.preventDefault();
    const targetHref = (els.btnStudioBack && els.btnStudioBack.getAttribute('href')) || cfg.backDetailUrl || ((window.BASE_URL || '') + '/dokumentasi.php');

    if (!state.isDirty) {
      await clearDraftStorage();
      window.location.href = targetHref;
      return;
    }

    if (typeof Swal !== 'undefined') {
      const res = await Swal.fire({
        title: 'Perubahan Belum Disimpan',
        text: 'Anda memiliki perubahan edit yang belum disimpan ke arsip. Pilih tindakan sebelum kembali.',
        icon: 'question',
        showDenyButton: true,
        showCancelButton: true,
        confirmButtonText: 'Buang Perubahan & Kembali',
        denyButtonText: 'Simpan Draf & Kembali',
        cancelButtonText: 'Tetap di Studio',
        confirmButtonColor: '#EF4444',
        denyButtonColor: '#0284c7',
        reverseButtons: true,
        allowOutsideClick: false,
      });
      if (res.isConfirmed) {
        hideUndoBar();
        await clearDraftStorage();
        state.isDirty = false;
        window.location.href = targetHref;
      } else if (res.isDenied) {
        scheduleDraftSave(true);
        window.location.href = targetHref;
      }
      return;
    }

    if (window.confirm('Buang perubahan edit yang belum disimpan sebelum kembali ke arsip?')) {
      hideUndoBar();
      await clearDraftStorage();
      state.isDirty = false;
      window.location.href = targetHref;
    }
  }

  // --- Hydrate Saved Archive (Edit Mode) or Auto-Saved IndexedDB Draft ---
  async function hydrateFromDraft(draft) {
    if (!draft) return false;
    state.draftHydrating = true;
    try {
      releaseAllCurrentSlots();
      if (cfg.allowOperasiSelect && els.selectDokOperasi && typeof draft.idOperasi === 'number') {
        state.idOperasi = draft.idOperasi;
        state.namaOperasi = draft.namaOperasi || '';
        els.selectDokOperasi.value = String(draft.idOperasi);
        syncOperasiSelectionUI(false);
      }
      if (draft.form) {
        const f = draft.form;
        if (els.inputDokHari && typeof f.hari === 'string') els.inputDokHari.value = f.hari;
        if (els.inputDokTanggalDate && typeof f.tanggalIso === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(f.tanggalIso)) {
          els.inputDokTanggalDate.value = f.tanggalIso;
          syncDateFromPicker(f.tanggalIso);
        } else if (els.inputDokTanggal && typeof f.tanggal === 'string') {
          els.inputDokTanggal.value = f.tanggal;
          if (els.displayDokTanggalIndo) els.displayDokTanggalIndo.textContent = f.tanggal;
        }
        if (els.inputDokJudul && typeof f.judul === 'string') els.inputDokJudul.value = f.judul;
      }

      if (['left', 'center', 'right'].includes(draft.titleAlign)) {
        state.titleAlign = draft.titleAlign;
      }
      if (Number.isFinite(Number(draft.titleScale))) {
        state.titleScale = Math.max(0.7, Math.min(1.6, Number(draft.titleScale)));
      }

      state.styleId = draft.styleId === 'editorial_modern' ? 'editorial_modern' : 'klasik_kpp';
      els.styleBtns.forEach((b) => { b.dataset.active = b.dataset.styleId === state.styleId ? 'true' : 'false'; });

      state.collageMode = ['biasa', 'gabungan', 'berlabel'].includes(draft.collageMode) ? draft.collageMode : 'biasa';
      state.slotOrientation = ['portrait', 'landscape'].includes(draft.slotOrientation) ? draft.slotOrientation : 'landscape';
      state.fitMode = ['cover', 'contain'].includes(draft.fitMode) ? draft.fitMode : 'cover';

      state.orientation = ['vertical', 'horizontal', 'square'].includes(draft.orientation) ? draft.orientation : 'vertical';
      els.orientTabs.forEach((t) => {
        const active = t.dataset.orient === state.orientation;
        t.dataset.active = active ? 'true' : 'false';
        t.className = active
          ? 'dok-orient-tab h-7 rounded-lg text-[11px] font-bold bg-white dark:bg-slate-900 text-orange-700 dark:text-orange-400 shadow-xs transition cursor-pointer'
          : 'dok-orient-tab h-7 rounded-lg text-[11px] font-semibold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition cursor-pointer';
      });

      const matchedCanvas = Layouts.CANVAS_PRESETS.find((p) => p.id === draft.canvasPresetId)
        || Layouts.CANVAS_PRESETS.find((p) => p.orientation === state.orientation)
        || Layouts.CANVAS_PRESETS[0];
      state.canvasPresetId = matchedCanvas.id;

      state.slotCount = Layouts.clampSlotCount(draft.slotCount || 6);
      state.slotLabels = Array.isArray(draft.slotLabels)
        ? draft.slotLabels.map((v) => String(v || ''))
        : [];
      ensureSlotsLength(state.slotCount);
      els.slotCountBtns.forEach((b) => { b.dataset.active = Number(b.dataset.slotCount) === state.slotCount ? 'true' : 'false'; });

      const validLayouts = Layouts.getLayoutsForCount(state.slotCount);
      state.layoutId = validLayouts.some((l) => l.id === draft.layoutId)
        ? draft.layoutId
        : Layouts.getRecommendedLayoutId(state.slotCount, state.orientation, state.slotOrientation, state.collageMode);

      if (draft.qualityId && els.selectExportQuality) {
        state.qualityId = draft.qualityId;
        els.selectExportQuality.value = draft.qualityId;
      }
      if (draft.imageFormat && els.selectImageFormat) {
        els.selectImageFormat.value = draft.imageFormat;
      }
      if (draft.videoDuration && els.selectVideoDuration) {
        els.selectVideoDuration.value = draft.videoDuration;
      }

      syncCanvasDimensions();
      renderCanvasPresetButtons();
      renderLayoutVariants();

      let loadedCount = 0;
      if (Array.isArray(draft.slots) && draft.slots.length > 0) {
        const tasks = [];
        draft.slots.slice(0, state.slotCount).forEach((sMeta, idx) => {
          if (!sMeta) return;
          if (sMeta.file && typeof sMeta.file === 'object') {
            tasks.push(loadFileIntoSlot(sMeta.file, idx, sMeta).then(() => { loadedCount++; }));
          } else if (sMeta.remoteUrl || sMeta.serverPath) {
            const url = sMeta.remoteUrl || ((window.BASE_URL || '') + '/' + String(sMeta.serverPath).replace(/^\/+/, ''));
            tasks.push(loadRemoteSlotIntoSlot(Object.assign({}, sMeta, { url, path: sMeta.serverPath }), idx).then(() => { loadedCount++; }));
          }
        });
        if (tasks.length > 0) await Promise.all(tasks);
      }

      const firstFilled = activeSlotsSlice().findIndex(Boolean);
      if (firstFilled >= 0) state.selectedSlotIndex = firstFilled;
      refreshAllUI();

      if (els.draftRestoredWrap) els.draftRestoredWrap.classList.remove('hidden');
      if (els.draftRestoredBadge) els.draftRestoredBadge.classList.remove('hidden');
      if (loadedCount > 0) {
        notify(`Draf otomatis dipulihkan (${loadedCount} media siap disimpan).`, 'info');
      }

      if (draft.activeJob && draft.activeJob.jobId && CAPS.server_render) {
        resumeServerJobAfterRefresh(draft.activeJob.jobId);
      }
      state.isDirty = true;
      return true;
    } finally {
      state.draftHydrating = false;
    }
  }

  async function resumeServerJobAfterRefresh(jobId) {
    const jobsBase = (cfg.jobsApiBase || ((window.BASE_URL || '') + '/api/index.php?path=/dokumentasi/jobs')).replace(/\/+$/, '');
    try {
      const resp = await fetch(`${jobsBase}/${jobId}`, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      const data = await resp.json().catch(() => null);
      if (!resp.ok || !data || !data.success) {
        if (DraftStore) DraftStore.patchActiveJob(DRAFT_SCOPE_KEY, null).catch(() => {});
        return;
      }
      if (data.status === 'completed' && data.item) {
        await finalizeSavedSuccess(data.item.width_px || 1080, data.item.height_px || 1620, !!(cfg.editDoc && cfg.editDoc.id));
        return;
      }
      if (data.status === 'queued' || data.status === 'rendering') {
        state.isExporting = true;
        state.activeServerJobId = jobId;
        state.activeAbortController = new AbortController();
        setActionButtonsDisabled(true);
        const label = 'Melanjutkan penyimpanan dokumentasi...';
        setUnifiedProgress(true, label, Math.max(55, Number(data.progress) || 55), true);
        const done = await pollServerRenderJob(jobId, state.activeAbortController.signal, 55, 99, label);
        const item = done && done.item;
        await finalizeSavedSuccess((item && item.width_px) || 1080, (item && item.height_px) || 1620, !!(cfg.editDoc && cfg.editDoc.id));
      } else {
        if (DraftStore) DraftStore.patchActiveJob(DRAFT_SCOPE_KEY, null).catch(() => {});
      }
    } catch (err) {
      setUnifiedProgress(false, '', 0, true);
      if (DraftStore) DraftStore.patchActiveJob(DRAFT_SCOPE_KEY, null).catch(() => {});
    } finally {
      state.isExporting = false;
      state.activeServerJobId = null;
      state.activeAbortController = null;
      setActionButtonsDisabled(false);
    }
  }

  async function hydrateEditDoc(editDoc) {
    state.draftHydrating = true;
    try {
      releaseAllCurrentSlots();

      // Sinkronkan ulang metadata form ke data asli arsip dari database
      state.idOperasi = Number(cfg.idOperasi) > 0 ? Number(cfg.idOperasi) : 0;
      state.namaOperasi = String(cfg.namaOperasi || '');
      if (els.selectDokOperasi) {
        els.selectDokOperasi.value = String(state.idOperasi);
      }
      if (els.inputDokHari) {
        els.inputDokHari.value = String((editDoc && editDoc.hari_ke) || cfg.hariLabel || '');
      }
      if (els.inputDokJudul) {
        els.inputDokJudul.value = String((editDoc && editDoc.judul) || cfg.judulDefault || '');
      }
      if (els.inputDokTanggalDate && cfg.tanggalIsoDefault) {
        els.inputDokTanggalDate.value = String(cfg.tanggalIsoDefault);
        syncDateFromPicker(cfg.tanggalIsoDefault);
      } else if (els.inputDokTanggal) {
        const tLbl = String((editDoc && editDoc.tanggal_label) || cfg.tanggalDefault || '');
        els.inputDokTanggal.value = tLbl;
        if (els.displayDokTanggalIndo) els.displayDokTanggalIndo.textContent = tLbl;
      }
      syncOperasiSelectionUI(false);

      const proj = (editDoc && editDoc.project && typeof editDoc.project === 'object') ? editDoc.project : null;
      let targetStyle = proj && proj.styleId ? proj.styleId : 'klasik_kpp';
      let targetLayout = proj && proj.layoutId ? proj.layoutId : '';
      const rawPreset = String(editDoc.layout_preset || '');
      if (rawPreset.includes(':')) {
        const parts = rawPreset.split(':');
        if (!proj) targetStyle = parts[0] || targetStyle;
        if (!targetLayout) targetLayout = parts[1] || '';
      } else if (!targetLayout && rawPreset) {
        targetLayout = rawPreset;
      }

      const targetOrient = (proj && proj.orientation) || editDoc.orientation || 'vertical';
      const targetCount = Layouts.clampSlotCount((proj && proj.slotCount) || editDoc.slot_count || 6);

      state.styleId = targetStyle === 'editorial_modern' ? 'editorial_modern' : 'klasik_kpp';
      els.styleBtns.forEach((b) => { b.dataset.active = b.dataset.styleId === state.styleId ? 'true' : 'false'; });

      state.collageMode = (proj && ['biasa', 'gabungan', 'berlabel'].includes(proj.collageMode)) ? proj.collageMode : 'biasa';
      state.slotOrientation = (proj && ['portrait', 'landscape'].includes(proj.slotOrientation)) ? proj.slotOrientation : 'landscape';
      state.fitMode = (proj && ['cover', 'contain'].includes(proj.fitMode)) ? proj.fitMode : 'cover';

      if (proj && ['left', 'center', 'right'].includes(proj.titleAlign)) {
        state.titleAlign = proj.titleAlign;
      } else {
        state.titleAlign = state.styleId === 'editorial_modern' ? 'left' : 'center';
      }
      if (proj && Number.isFinite(Number(proj.titleScale))) {
        state.titleScale = Math.max(0.7, Math.min(1.6, Number(proj.titleScale)));
      } else {
        state.titleScale = 1.0;
      }

      state.orientation = ['vertical', 'horizontal', 'square'].includes(targetOrient) ? targetOrient : 'vertical';
      els.orientTabs.forEach((t) => {
        const active = t.dataset.orient === state.orientation;
        t.dataset.active = active ? 'true' : 'false';
        t.className = active
          ? 'dok-orient-tab h-7 rounded-lg text-[11px] font-bold bg-white dark:bg-slate-900 text-orange-700 dark:text-orange-400 shadow-xs transition cursor-pointer'
          : 'dok-orient-tab h-7 rounded-lg text-[11px] font-semibold text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition cursor-pointer';
      });

      let matchedCanvas = null;
      if (proj && proj.canvasPresetId) {
        matchedCanvas = Layouts.CANVAS_PRESETS.find((p) => p.id === proj.canvasPresetId) || null;
      }
      if (!matchedCanvas && editDoc.aspect_ratio) {
        matchedCanvas = Layouts.CANVAS_PRESETS.find((p) => p.ratio === editDoc.aspect_ratio && p.orientation === state.orientation) || null;
      }
      if (!matchedCanvas) {
        matchedCanvas = Layouts.CANVAS_PRESETS.find((p) => p.orientation === state.orientation) || Layouts.CANVAS_PRESETS[0];
      }
      state.canvasPresetId = matchedCanvas.id;

      state.slotCount = targetCount;
      state.slotLabels = [];
      if (proj && Array.isArray(proj.slots)) {
        proj.slots.forEach((sm, i) => {
          state.slotLabels[i] = (sm && typeof sm.label === 'string') ? sm.label : '';
        });
      }
      ensureSlotsLength(targetCount);
      els.slotCountBtns.forEach((b) => { b.dataset.active = Number(b.dataset.slotCount) === targetCount ? 'true' : 'false'; });

      const validLayouts = Layouts.getLayoutsForCount(targetCount);
      state.layoutId = validLayouts.some((l) => l.id === targetLayout)
        ? targetLayout
        : Layouts.getRecommendedLayoutId(targetCount, state.orientation, state.slotOrientation, state.collageMode);

      if (els.selectExportQuality) {
        state.qualityId = (proj && proj.qualityId) ? proj.qualityId : 'fhd';
        els.selectExportQuality.value = state.qualityId;
      }
      if (els.selectImageFormat) {
        els.selectImageFormat.value = (proj && proj.imageFormat) ? proj.imageFormat : 'image/png';
      }
      if (els.selectVideoDuration) {
        els.selectVideoDuration.value = (proj && proj.videoDuration) ? proj.videoDuration : 'auto';
      }

      syncCanvasDimensions();
      renderCanvasPresetButtons();
      renderLayoutVariants();
      refreshAllUI();

      if (proj && Array.isArray(proj.slots) && proj.slots.length > 0) {
        const tasks = [];
        proj.slots.slice(0, state.slotCount).forEach((slotMeta, idx) => {
          if (slotMeta && slotMeta.url) {
            tasks.push(loadRemoteSlotIntoSlot(slotMeta, idx));
          }
        });
        if (tasks.length > 0) {
          await Promise.all(tasks);
          const firstFilled = activeSlotsSlice().findIndex(Boolean);
          if (firstFilled >= 0) state.selectedSlotIndex = firstFilled;
          refreshAllUI();
        }
      }
      state.isDirty = false;
    } finally {
      state.draftHydrating = false;
    }
  }

  function getNavigationType() {
    try {
      const navs = window.performance && typeof window.performance.getEntriesByType === 'function'
        ? window.performance.getEntriesByType('navigation')
        : null;
      if (navs && navs[0] && navs[0].type) {
        return String(navs[0].type);
      }
      if (window.performance && window.performance.navigation && window.performance.navigation.type === 1) {
        return 'reload';
      }
    } catch (e) {}
    return 'navigate';
  }

  // Expose studio helper for automated verification
  window.__QR_SAR_DOK_STUDIO__ = {
    getState: () => ({
      editDocId: cfg.editDoc ? cfg.editDoc.id : null,
      editVersion: cfg.editDoc ? (cfg.editDoc.version || null) : null,
      isDirty: state.isDirty,
      hasUndo: Array.isArray(state.lastDeletedSnapshot) && state.lastDeletedSnapshot.length > 0,
      idOperasi: state.idOperasi,
      isGeneral: isGeneralMode(),
      styleId: state.styleId,
      collageMode: state.collageMode,
      slotOrientation: state.slotOrientation,
      fitMode: state.fitMode,
      slotLabels: state.slotLabels.slice(0, state.slotCount),
      orientation: state.orientation,
      canvasPresetId: state.canvasPresetId,
      qualityId: state.qualityId,
      imageFormat: els.selectImageFormat ? els.selectImageFormat.value : 'image/png',
      titleAlign: state.titleAlign,
      titleScale: state.titleScale,
      slotCount: state.slotCount,
      layoutId: state.layoutId,
      filled: filledSlotCount(),
      hasVideo: hasVideoSlot(),
      capabilities: CAPS,
    }),
    setStyle,
    setCollageMode,
    setSlotOrientation,
    setFitMode,
    setSlotCount,
    openStudioArchivePicker,
    setActiveStudioTab,
    openInlineTitleEditor,
    loadFileIntoSlot,
    openVideoTrimModal,
    swapSlots,
    clearSlot,
    undoLastSlotDeletion,
    discardDraftAndReloadOriginal,
    refreshAllUI,
    drawCollage,
  };

  // --- Initial Boot ---
  async function bootStudio() {
    ensureSlotsLength(state.slotCount);
    if (els.inputDokTanggalDate && els.inputDokTanggalDate.value) {
      syncDateFromPicker(els.inputDokTanggalDate.value);
    }
    syncOperasiSelectionUI(false);
    syncPlayPauseButtonUI(false);
    syncTitleStyleControls();
    preloadLogos();

    const isEdit = !!(cfg.editDoc && cfg.editDoc.id);
    let savedDraft = DraftStore ? await DraftStore.load(DRAFT_SCOPE_KEY).catch(() => null) : null;
    let hasUsableDraft = !!(savedDraft && (Array.isArray(savedDraft.slots) || savedDraft.activeJob) && (isEdit || (Array.isArray(savedDraft.slots) && savedDraft.slots.some(Boolean)) || savedDraft.activeJob));

    // Buang draf edit usang jika versi arsip di server telah diperbarui dari tempat lain
    if (isEdit && hasUsableDraft && cfg.editDoc.version && savedDraft.editVersion && savedDraft.editVersion !== cfg.editDoc.version) {
      await clearDraftStorage();
      savedDraft = null;
      hasUsableDraft = false;
    }

    if (!isEdit) {
      if (hasUsableDraft) {
        await hydrateFromDraft(savedDraft);
        return;
      }
      setOrientation('vertical');
      els.slotCountBtns.forEach((b) => {
        b.dataset.active = Number(b.dataset.slotCount) === state.slotCount ? 'true' : 'false';
      });
      if (state.collageMode !== 'biasa') {
        setCollageMode(state.collageMode, true);
      } else {
        refreshAllUI();
      }
      return;
    }

    // Mode Edit:
    // 1. Jika halaman di-refresh (reload) atau masih ada render FFmpeg berjalan -> pulihkan draf otomatis (tahan stuck!)
    const navType = getNavigationType();
    if (hasUsableDraft && (navType === 'reload' || !!savedDraft.activeJob)) {
      await hydrateFromDraft(savedDraft);
      return;
    }

    // 2. Jika dibuka segar dari Arsip (navigasi biasa), muat arsip asli dari database terlebih dahulu
    await hydrateEditDoc(cfg.editDoc);

    // 3. Jika masih ada draf edit lama (mis. keluar lewat Back browser / tutup tab), beri pilihan eksplisit tanpa diam-diam menimpa arsip asli
    if (hasUsableDraft) {
      if (typeof Swal !== 'undefined') {
        const choice = await Swal.fire({
          title: 'Ditemukan Draf Edit Sebelumnya',
          text: 'Arsip asli dari database telah dimuat utuh. Apakah Anda ingin tetap memakai arsip asli atau memulihkan draf edit terakhir?',
          icon: 'info',
          showCancelButton: true,
          confirmButtonText: 'Gunakan Arsip Asli',
          cancelButtonText: 'Pulihkan Draf Terakhir',
          confirmButtonColor: '#ea580c',
          reverseButtons: true,
          allowOutsideClick: false,
        });
        if (choice.dismiss === Swal.DismissReason.cancel) {
          await hydrateFromDraft(savedDraft);
        } else {
          await clearDraftStorage();
        }
      } else {
        await clearDraftStorage();
      }
    }
  }

  bootStudio();
})();

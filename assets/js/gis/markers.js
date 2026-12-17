/**
 * QR-SAR - Tactical Maritime GIS SVG Markers Module
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Provides standardized Basarnas tactical SVG icons, pulses, and DOM marker badges.
 */

(function (global) {
  'use strict';

  global.QrSarGis = global.QrSarGis || {};

  const PRESET_ICONS = [
    // --- KEJADIAN & BENCANA ---
    { type: 'lkp', label: 'LKP / Titik Kejadian', color: '#dc2626', emoji: '🚨', group: 'kejadian' },
    { type: 'orang_hilang', label: 'Orang Hilang / Survivor', color: '#ef4444', emoji: '👤', group: 'kejadian' },
    { type: 'sinyal_sos', label: 'Sinyal SOS / Distress', color: '#dc2626', emoji: '🆘', group: 'kejadian' },
    { type: 'tenggelam', label: 'Korban Tenggelam / Laka Air', color: '#0284c7', emoji: '🏊', group: 'kejadian' },
    { type: 'kecelakaan_kapal', label: 'Laka Kapal / Karam', color: '#b91c1c', emoji: '🚢', group: 'kejadian' },
    { type: 'perahu', label: 'Perahu Terbalik / Nelayan', color: '#0891b2', emoji: '⛵', group: 'kejadian' },
    { type: 'kecelakaan_pesawat', label: 'Laka Pesawat / Jatuh', color: '#7c3aed', emoji: '✈️', group: 'kejadian' },
    { type: 'laka_darat', label: 'Laka Transportasi Darat', color: '#d97706', emoji: '🚗', group: 'kejadian' },
    { type: 'kmm', label: 'KMM / Bahaya Jiwa', color: '#ea580c', emoji: '🧗', group: 'kejadian' },
    { type: 'banjir', label: 'Banjir / Luapan Air', color: '#2563eb', emoji: '🌊', group: 'kejadian' },
    { type: 'longsor', label: 'Tanah Longsor', color: '#78350f', emoji: '⛰️', group: 'kejadian' },
    { type: 'gempa', label: 'Gempa / Runtuhan', color: '#854d0e', emoji: '🏚️', group: 'kejadian' },
    { type: 'kebakaran', label: 'Kebakaran / Karhutla', color: '#ea580c', emoji: '🔥', group: 'kejadian' },
    { type: 'gunung_api', label: 'Erupsi Gunung Berapi', color: '#991b1b', emoji: '🌋', group: 'kejadian' },
    { type: 'badai', label: 'Cuaca Buruk / Badai', color: '#475569', emoji: '🌪️', group: 'kejadian' },
    { type: 'hewan_buas', label: 'Serangan Satwa / Buaya', color: '#15803d', emoji: '🐊', group: 'kejadian' },
    { type: 'medis_gawat', label: 'Darurat Medis Kritis', color: '#be123c', emoji: '🩸', group: 'kejadian' },
    { type: 'bencana', label: 'Bencana Alam / Hazard', color: '#d97706', emoji: '⚠️', group: 'kejadian' },

    // --- TEMUAN KORBAN & SURVIVOR ---
    { type: 'korban_selamat', label: 'Temuan Korban Selamat', color: '#16a34a', emoji: '🟢', group: 'korban' },
    { type: 'korban_luka', label: 'Temuan Korban Luka', color: '#ca8a04', emoji: '🟡', group: 'korban' },
    { type: 'korban_md', label: 'Temuan Korban MD', color: '#1e293b', emoji: '⚫', group: 'korban' },
    { type: 'korban_hilang', label: 'Titik Duga Korban (DP)', color: '#dc2626', emoji: '🔴', group: 'korban' },

    // --- TEMPAT, POS & FASILITAS ---
    { type: 'kantor', label: 'Kantor / Pangkalan SAR', color: '#1e3a8a', emoji: '🏢', group: 'tempat' },
    { type: 'pos_sar', label: 'Pos / Stasiun SAR', color: '#ea580c', emoji: '📻', group: 'tempat' },
    { type: 'unit_siaga', label: 'Unit Siaga SAR', color: '#0284c7', emoji: '🛡️', group: 'tempat' },
    { type: 'posko_sar', label: 'Posko Taktis Lapangan', color: '#059669', emoji: '🏕️', group: 'tempat' },
    { type: 'tenda', label: 'Tenda Siaga / Pengungsi', color: '#0d9488', emoji: '⛺', group: 'tempat' },
    { type: 'rumah_sakit', label: 'Rumah Sakit / Faskes', color: '#e11d48', emoji: '🏥', group: 'tempat' },
    { type: 'pelabuhan', label: 'Pelabuhan / Dermaga', color: '#0284c7', emoji: '⚓', group: 'tempat' },
    { type: 'dermaga', label: 'Dermaga Kapal SAR', color: '#0369a1', emoji: '⛴️', group: 'tempat' },
    { type: 'bandara', label: 'Bandara / Airstrip', color: '#4338ca', emoji: '🛫', group: 'tempat' },
    { type: 'helipad', label: 'Helipad / LZ Evakuasi', color: '#ca8a04', emoji: '🚁', group: 'tempat' },
    { type: 'mercusuar', label: 'Mercusuar / Tower Pantau', color: '#334155', emoji: '🗼', group: 'tempat' },
    { type: 'spbu_bbm', label: 'Depot BBM / Pengisian', color: '#d97706', emoji: '⛽', group: 'tempat' },
    { type: 'rumah', label: 'Rumah / Titik Hunian', color: '#16a34a', emoji: '🏠', group: 'tempat' },
    { type: 'pantai', label: 'Pantai / Area Pesisir', color: '#0891b2', emoji: '🏖️', group: 'tempat' },
    { type: 'pulau', label: 'Pulau / Terumbu Karang', color: '#059669', emoji: '🏝️', group: 'tempat' },
    { type: 'hutan', label: 'Hutan / Pegunungan', color: '#166534', emoji: '🌲', group: 'tempat' },
    { type: 'jembatan', label: 'Jembatan / Akses Utama', color: '#64748b', emoji: '🌉', group: 'tempat' },

    // --- ARMADA, ALUT & TIM SAR ---
    { type: 'kapal', label: 'Kapal SAR KN / KRI', color: '#0284c7', emoji: '🚢', group: 'alut' },
    { type: 'rib', label: 'RIB Basarnas', color: '#f97316', emoji: '🚤', group: 'alut' },
    { type: 'perahu_karet', label: 'Perahu Karet / Raft', color: '#dc2626', emoji: '🛶', group: 'alut' },
    { type: 'speedboat', label: 'Speedboat / Patroli', color: '#0ea5e9', emoji: '🛥️', group: 'alut' },
    { type: 'helikopter', label: 'Helikopter SAR', color: '#ea580c', emoji: '🚁', group: 'alut' },
    { type: 'pesawat', label: 'Pesawat Patroli Udara', color: '#7c3aed', emoji: '🛩️', group: 'alut' },
    { type: 'rescue_car', label: 'Rescue Car / D-Max', color: '#ea580c', emoji: '🚙', group: 'alut' },
    { type: 'rescue_truck', label: 'Truk Angkut / Truk SAR', color: '#475569', emoji: '🚛', group: 'alut' },
    { type: 'ambulans', label: 'Ambulans Evakuasi Medis', color: '#dc2626', emoji: '🚑', group: 'alut' },
    { type: 'motor_trail', label: 'Motor Trail Rescuer', color: '#c2410c', emoji: '🏍️', group: 'alut' },
    { type: 'penyelam', label: 'Tim Selam / Under-Water', color: '#0369a1', emoji: '🤿', group: 'alut' },
    { type: 'drone', label: 'Drone / UAV Pemantau', color: '#6d28d9', emoji: '🛸', group: 'alut' },
    { type: 'tim_rescuer', label: 'Tim Personel Rescuer', color: '#ea580c', emoji: '👷', group: 'alut' },
    { type: 'k9', label: 'Unit Anjing Pelacak K-9', color: '#854d0e', emoji: '🐕', group: 'alut' },

    // --- PETUNJUK & TAKTIS UMUM ---
    { type: 'pin_umum', label: 'Pin Lokasi Standar', color: '#ea580c', emoji: '📍', group: 'taktis' },
    { type: 'target', label: 'Objek Sasaran / Datum', color: '#dc2626', emoji: '🎯', group: 'taktis' },
    { type: 'entry_point', label: 'Entry Poin / Pintu Masuk', color: '#15803d', emoji: '🟢', group: 'taktis' },
    { type: 'exit_point', label: 'Exit Poin / Titik Keluar', color: '#b91c1c', emoji: '🔴', group: 'taktis' },
    { type: 'titik_kumpul', label: 'Titik Kumpul / Assembly', color: '#16a34a', emoji: '🏁', group: 'taktis' },
    { type: 'waypoint', label: 'Titik Waypoint Navigasi', color: '#0284c7', emoji: '🧭', group: 'taktis' },
    { type: 'bendera', label: 'Bendera Marker Taktis', color: '#ef4444', emoji: '🚩', group: 'taktis' },
    { type: 'bintang', label: 'Titik Prioritas Utama', color: '#eab308', emoji: '⭐', group: 'taktis' },
    { type: 'debris', label: 'Puing / Serpihan / Objek', color: '#0891b2', emoji: '🛟', group: 'taktis' },
    { type: 'logistik', label: 'Drop Zone Logistik / Air', color: '#b45309', emoji: '📦', group: 'taktis' },
    { type: 'komunikasi', label: 'Stasiun Radio / Repeater', color: '#0891b2', emoji: '📡', group: 'taktis' },
    { type: 'rintangan', label: 'Bahaya / Rintangan Alur', color: '#eab308', emoji: '🚧', group: 'taktis' },
    { type: 'jangkar', label: 'Titik Lego Jangkar', color: '#1d4ed8', emoji: '⚓', group: 'taktis' },
    { type: 'teropong', label: 'Titik Pantau Visual', color: '#0f766e', emoji: '🔭', group: 'taktis' },

    // --- ALIAS KOMPATIBILITAS (KML/KMZ & DATA LAMA) ---
    { type: 'alphabet', label: 'Abjad (A-Z)', color: '#ea580c', emoji: '🔤', group: 'taktis', hiddenInGrid: true },
    { type: 'tim_rescue', label: 'Tim Personel Rescuer', color: '#ea580c', emoji: '👷', group: 'alut', hiddenInGrid: true },
    { type: 'radio', label: 'Stasiun Radio / Repeater', color: '#7c3aed', emoji: '📡', group: 'taktis', hiddenInGrid: true },
    { type: 'korban_meninggal', label: 'Temuan Korban MD', color: '#1e293b', emoji: '⚫', group: 'korban', hiddenInGrid: true },
    { type: 'kansar', label: 'Kantor / Pangkalan SAR', color: '#1e3a8a', emoji: '🏢', group: 'tempat', hiddenInGrid: true },
    { type: 'kapal_sar', label: 'Kapal SAR KN / KRI', color: '#0284c7', emoji: '🚢', group: 'alut', hiddenInGrid: true },
    { type: 'medis', label: 'Rumah Sakit / Faskes', color: '#e11d48', emoji: '🏥', group: 'tempat', hiddenInGrid: true },
    { type: 'posko', label: 'Posko Taktis Lapangan', color: '#059669', emoji: '🏕️', group: 'tempat', hiddenInGrid: true }
  ];

  const ALIAS_MAP = {
    tim_rescue: 'tim_rescuer',
    radio: 'komunikasi',
    korban_meninggal: 'korban_md',
    kansar: 'kantor',
    kapal_sar: 'kapal',
    medis: 'rumah_sakit',
    posko: 'posko_sar'
  };

  function safeEscape(str) {
    if (global.QrSarUtils && typeof global.QrSarUtils.escapeHtml === 'function') {
      return global.QrSarUtils.escapeHtml(str);
    }
    return String(str || '').replace(/[&<>"']/g, '');
  }

  function normalizeIconUrl(url) {
    if (!url) return '';
    const u = String(url).trim();
    if (!u) return '';
    const base = String(global.BASE_URL || (global.location && global.location.origin) || '').replace(/\/+$/, '');
    const idxUpload = u.indexOf('/uploads/icons/');
    if (idxUpload !== -1) {
      return base + u.substring(idxUpload);
    }
    if (u.startsWith('uploads/icons/') || u.startsWith('uploads/') || u.startsWith('assets/')) {
      return (base ? base + '/' : '/') + u;
    }
    if (u.startsWith('/uploads/') || u.startsWith('/assets/')) {
      return base + u;
    }
    return u;
  }

  function getPreset(rawType) {
    const t = String(rawType || 'pin_umum').trim().toLowerCase();
    const mapped = ALIAS_MAP[t] || t;
    return PRESET_ICONS.find((p) => p.type === mapped) || PRESET_ICONS.find((p) => p.type === t) || null;
  }

  const PULSE_TYPES = new Set(['lkp', 'target', 'sinyal_sos', 'orang_hilang', 'tenggelam', 'medis_gawat', 'bencana']);

  const Markers = {
    PRESET_ICONS,
    getPreset,
    normalizeIconUrl,

    createPointSvgHtml(type, color, isEditing, customUrl, labelNumber) {
      const width = isEditing ? 46 : 38;
      const height = isEditing ? 54 : 46;
      const cx = width / 2;
      const normType = String(type || 'pin_umum').trim().toLowerCase();
      const preset = getPreset(normType);
      const pinColor = color || (preset ? preset.color : '#ea580c');

      let innerContent = '';
      const normalizedUrl = normalizeIconUrl(customUrl);

      if (normalizedUrl) {
        const safeUrl = safeEscape(normalizedUrl);
        innerContent = `
          <circle cx="${cx}" cy="16" r="11" fill="#ffffff" />
          <image href="${safeUrl}" xlink:href="${safeUrl}" x="${cx - 10}" y="6" width="20" height="20" preserveAspectRatio="xMidYMid slice" />
        `;
      } else if (normType === 'alphabet') {
        const char = String(labelNumber || 'A').trim().toUpperCase().slice(0, 3) || 'A';
        innerContent = `
          <circle cx="${cx}" cy="16" r="11" fill="#ffffff" />
          <text x="${cx}" y="20.5" font-family="Arial, system-ui, sans-serif" font-size="12.5" font-weight="900" fill="${pinColor}" text-anchor="middle">${safeEscape(char)}</text>
        `;
      } else {
        const emoji = preset ? preset.emoji : '📍';
        innerContent = `
          <circle cx="${cx}" cy="16" r="11" fill="#ffffff" />
          <text x="${cx}" y="16.5" font-family="'Apple Color Emoji', 'Segoe UI Emoji', 'Noto Color Emoji', Arial, sans-serif" font-size="13.5" text-anchor="middle" dominant-baseline="central">${emoji}</text>
        `;
      }

      const haloRing = isEditing
        ? `<circle cx="${cx}" cy="16" r="17" fill="none" stroke="#facc15" stroke-width="3" stroke-dasharray="3,3" />`
        : PULSE_TYPES.has(normType)
          ? `<circle cx="${cx}" cy="16" r="18" fill="none" stroke="${pinColor}" stroke-width="1.8" stroke-opacity="0.65">
            <animate attributeName="r" values="14;22;14" dur="2s" repeatCount="indefinite" />
            <animate attributeName="stroke-opacity" values="0.85;0.1;0.85" dur="2s" repeatCount="indefinite" />
           </circle>`
          : '';

      return `
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" style="display:block;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.4));">
          <g>
            ${haloRing}
            <path d="M${cx} ${height - 4} C${cx - 2} ${height - 10}, ${cx - 14} 24, ${cx - 14} 16 A14 14 0 1 1 ${cx + 14} 16 C${cx + 14} 24, ${cx + 2} ${height - 10}, ${cx} ${height - 4} Z" fill="${pinColor}" stroke="#ffffff" stroke-width="2" />
            ${innerContent}
          </g>
        </svg>
      `;
    },

    createMarkerHtml(point, isEditing = false) {
      const rawType = point.pointType || point.type || 'pin_umum';
      const pType = String(rawType).trim().toLowerCase() || 'pin_umum';
      const preset = getPreset(pType);
      const color = point.customColor || (preset ? preset.color : '#ea580c');
      const label = point.label !== undefined && point.label !== null ? String(point.label).trim() : '';
      const width = isEditing ? 46 : 38;
      const height = isEditing ? 54 : 46;
      const svg = this.createPointSvgHtml(pType, color, isEditing, point.customIconUrl, point.alphabetChar);

      const labelBadge = label
        ? `
          <div style="
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            margin-bottom: 3px;
            background: rgba(15, 23, 42, 0.95);
            color: #f8fafc;
            font-size: 11px;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: 6px;
            border: 1px solid rgba(255, 255, 255, 0.4);
            box-shadow: 0 2px 6px rgba(0,0,0,0.6);
            white-space: nowrap;
            pointer-events: none;
            max-width: 180px;
            overflow: hidden;
            text-overflow: ellipsis;
            z-index: 10;
          ">${safeEscape(label)}</div>
        `
        : '';

      return `
        <div class="sar-marker-root" style="position: relative; width: ${width}px; height: ${height}px; user-select: none; pointer-events: auto;">
          ${labelBadge}
          ${svg}
        </div>
      `;
    },

    createVertexBadgeHtml(letter, color = '#ea580c', isDragging = false) {
      const width = isDragging ? 34 : 28;
      const height = isDragging ? 42 : 36;
      const cx = width / 2;
      const headCy = isDragging ? 14 : 12;
      const headR = isDragging ? 12 : 10;
      const innerR = isDragging ? 9 : 7.5;
      const tipY = isDragging ? 40 : 34;
      const safeColor = safeEscape(color || '#ea580c');
      const char = String(letter || 'A').trim().toUpperCase().slice(0, 3) || 'A';
      const fontSize = char.length >= 2 ? (isDragging ? 10 : 8.5) : (isDragging ? 12 : 10.5);
      const textY = headCy + (fontSize * 0.35);

      return `
        <div style="display: block; width: ${width}px; height: ${height}px; user-select: none;">
          <svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" style="display:block;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.45));">
            <path d="M${cx} ${tipY} C${cx - 2} ${tipY - 5}, ${cx - headR} ${headCy + headR * 0.75}, ${cx - headR} ${headCy} A${headR} ${headR} 0 1 1 ${cx + headR} ${headCy} C${cx + headR} ${headCy + headR * 0.75}, ${cx + 2} ${tipY - 5}, ${cx} ${tipY} Z" fill="${safeColor}" stroke="#ffffff" stroke-width="2" />
            <circle cx="${cx}" cy="${headCy}" r="${innerR}" fill="#ffffff" />
            <text x="${cx}" y="${textY.toFixed(1)}" font-family="Arial, system-ui, sans-serif" font-size="${fontSize}" font-weight="900" fill="${safeColor}" text-anchor="middle">${safeEscape(char)}</text>
          </svg>
        </div>
      `;
    },

    createPatternCornerHtml(type, color = '#0284c7', customLetter = '') {
      const isStart = type === 'start';
      const isEnd = type === 'end';
      const fillColor = isStart ? '#16a34a' : isEnd ? '#dc2626' : color;
      const letter = customLetter ? customLetter : (isStart ? 'S' : isEnd ? 'E' : '');
      const isLong = letter.length >= 2;
      const size = isLong ? 26 : 24;

      return `
        <div style="display: block; width: ${size}px; height: ${size}px; user-select: none;">
          <svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 ${size} ${size}">
            <circle cx="${size / 2}" cy="${size / 2}" r="${size / 2 - 2}" fill="${fillColor}" stroke="#ffffff" stroke-width="2" />
            <text x="${size / 2}" y="${size / 2 + 3.5}" font-family="Arial, sans-serif" font-size="${isLong ? '9' : '11'}" font-weight="900" fill="#ffffff" text-anchor="middle">${letter}</text>
          </svg>
        </div>
      `;
    }
  };

  global.QrSarGis.Markers = Markers;

})(typeof window !== 'undefined' ? window : this);

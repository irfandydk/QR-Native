/* Editor draf Dokumen RENOPS: edit langsung di kertas. Teks polos saja (plaintext-only, innerText); CSRF lewat wrapper fetch di app.js. */
(function () {
  'use strict';
  const app = document.getElementById('renopsDokumenApp');
  if (!app) return;
  const ID = parseInt(app.dataset.idRenops, 10);
  let rev = parseInt(app.dataset.rev, 10) || 0;
  const API = `${window.BASE_URL || ''}/api/renops/${ID}`;
  const dirty = new Set();
  let stylesDirty = false;
  let BOOT = { baseUrl: window.BASE_URL || '', namaOperasi: '', styles: { global: {}, elements: {} } };
  const asPlainObj = (v) => (v && typeof v === 'object' && !Array.isArray(v)) ? Object.assign({}, v) : {};
  try {
    const bootEl = document.getElementById('renopsDokBootstrap');
    if (bootEl) BOOT = Object.assign(BOOT, JSON.parse(bootEl.textContent || '{}'));
  } catch (_) {}
  const initRawStyles = asPlainObj(BOOT.styles);
  const initEls = asPlainObj(initRawStyles.elements);
  const cleanInitEls = {};
  Object.keys(initEls).forEach((k) => {
    const p = asPlainObj(initEls[k]);
    if (Object.keys(p).length > 0) cleanInitEls[k] = p;
  });
  const docStyles = {
    global: asPlainObj(initRawStyles.global),
    elements: cleanInitEls,
  };
  const FONT_STACKS = {
    'Arial': 'Arial, Helvetica, sans-serif',
    'Times New Roman': "'Times New Roman', Times, serif",
    'Calibri': "Calibri, 'Segoe UI', Arial, sans-serif",
    'Georgia': 'Georgia, serif',
    'Tahoma': 'Tahoma, Geneva, sans-serif',
    'Verdana': 'Verdana, Geneva, sans-serif',
    'Courier New': "'Courier New', Courier, monospace",
  };
  const COLS = {
    data_kejadian: ['label', 'value'],
    aset: ['grup', 'aset', 'jumlah'],
    sru: ['unsur', 'tugas', 'area', 'pola', 'track_spacing'],
  };
  const lastFocus = {};
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const secs = () => $$('[data-sec]', app);
  const normalizePlainText = (raw) => String(raw || '')
    .replace(/\u00A0/g, ' ')
    .replace(/\r\n?/g, '\n')
    .split('\n')
    .map((ln) => ln.replace(/[ \t]+$/, ''))
    .join('\n')
    .replace(/\n{3,}/g, '\n\n')
    .trim();
  const val = (el) => normalizePlainText(el ? el.innerText : '');

  function msg(text, bad) {
    const m = $('#renopsMsg');
    if (!m) return;
    m.textContent = text;
    m.className = 'no-print rounded-xl border px-4 py-2.5 text-xs font-semibold ' +
      (bad ? 'rdoc-msg-err' : 'rdoc-msg-ok');
  }

  async function api(method, path, body) {
    const opt = { method, headers: { Accept: 'application/json' } };
    if (body instanceof FormData) opt.body = body;
    else if (body !== undefined) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
    const res = await fetch(API + path, opt);
    let data = {};
    try { data = await res.json(); } catch (e) { /* tubuh bukan JSON */ }
    if (!res.ok) { const err = new Error(data.message || `Permintaan gagal (${res.status})`); err.status = res.status; err.data = data; throw err; }
    return data;
  }

  function swalError(title, text) {
    msg(text || title, true);
    if (typeof showErrorAlert === 'function') {
      showErrorAlert(title, text);
    } else if (window.Swal && typeof window.Swal.fire === 'function') {
      window.Swal.fire({ icon: 'error', title: title, text: text, confirmButtonColor: '#ef4444' });
    } else if (typeof showToast === 'function') {
      showToast(text || title, 'error');
    }
  }

  async function swalConfirm(title, text, confirmText, isDanger) {
    if (typeof confirmAction === 'function') {
      return await confirmAction(title, text, confirmText, isDanger);
    }
    if (window.Swal && typeof window.Swal.fire === 'function') {
      const res = await window.Swal.fire({
        title: title,
        text: text,
        icon: isDanger ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonColor: isDanger ? '#ef4444' : '#ea580c',
        confirmButtonText: confirmText || 'Ya, Lanjutkan',
        cancelButtonText: 'Batal',
        reverseButtons: true,
      });
      return !!res.isConfirmed;
    }
    return true;
  }

  const fail = (e) => { swalError('Permintaan Gagal', e.message || 'Terjadi kesalahan pada sistem.'); };

  // ---- markup editable ----
  const supportsPlaintextOnly = (function () {
    try {
      const d = document.createElement('div');
      d.contentEditable = 'plaintext-only';
      return d.contentEditable === 'plaintext-only';
    } catch {
      return false;
    }
  })();

  // Paginator dapat memecah tabel panjang ke beberapa lembar: lanjutan ditandai [data-sec-cont="<key>"]
  // dan barisnya adalah node asli yang dipindah, jadi koleksi nilai harus melintasi semua root bagian.
  const secRoots = (sec) => {
    const key = sec && sec.dataset ? sec.dataset.sec : '';
    const out = [sec];
    if (!key) return out;
    $$(`[data-sec-cont="${key}"]`, app).forEach((el) => { if (!out.includes(el)) out.push(el); });
    return out;
  };
  function editables(sec) {
    const k = sec.dataset.kind;
    if (k === 'text') return $$('.sec-body', sec);
    if (k === 'list') return $$('li', sec);
    if (k === 'table') {
      let out = [];
      secRoots(sec).forEach((root) => { out = out.concat($$('[data-col]:not([hidden])', root)); });
      return out;
    }
    // nama kotak SRU di struktur ditimpa server dari tabel SRU (R9): hanya keterangan yang boleh disunting
    return $$('[data-col]:not([hidden])', sec).filter((el) => !(k === 'struktur' && el.dataset.col === 'nama' && el.closest('[data-row]')));
  }
  function arm(el) {
    if (el.dataset && el.dataset.renopsArmed === '1') return;
    if (el.dataset) el.dataset.renopsArmed = '1';
    if (supportsPlaintextOnly) {
      el.setAttribute('contenteditable', 'plaintext-only');
    } else {
      el.setAttribute('contenteditable', 'true');
    }
    el.addEventListener('paste', function (e) {
      e.preventDefault();
      const raw = (e.clipboardData || window.clipboardData).getData('text/plain');
      const clean = String(raw || '')
        .replace(/\u00A0/g, ' ')
        .replace(/\r\n?/g, '\n')
        .split('\n')
        .map((ln) => ln.replace(/[ \t]+$/, ''))
        .join('\n')
        .replace(/\n{3,}/g, '\n\n');
      if (typeof document.execCommand === 'function') {
        document.execCommand('insertText', false, clean);
      }
    });
  }
  function ctlButton(text, color, fn) {
    const b = document.createElement('button');
    b.type = 'button'; b.textContent = text;
    b.style.cssText = `color:${color};margin-right:12px`;
    b.addEventListener('click', fn);
    return b;
  }
  function setup(sec) {
    editables(sec).forEach(arm);
    const k = sec.dataset.kind;
    if (k === 'list' || k === 'table') {
      const bar = document.createElement('div');
      bar.className = 'no-print sec-ctl';
      bar.style.cssText = 'font-size:11px;font-weight:700;margin:2px 0';
      const unit = k === 'list' ? 'butir' : 'baris';
      bar.append(
        ctlButton(`+ tambah ${unit}`, '#2563eb', () => (k === 'list' ? addItem(sec) : addRow(sec))),
        ctlButton(`hapus ${unit} terpilih`, '#dc2626', () => (k === 'list' ? delItem(sec) : delRow(sec)))
      );
      sec.append(bar);
    }
    if ($('.sec-badge.is-edited', sec)) {
      const r = document.createElement('button');
      r.type = 'button'; r.textContent = 'Reset';
      r.className = 'no-print sec-reset';
      r.style.cssText = 'position:absolute;top:14px;right:-3mm;transform:translateX(100%);font-size:7pt;font-weight:bold;color:#dc2626';
      r.addEventListener('click', () => reset(sec.dataset.sec));
      sec.append(r);
    }
  }

  const badgeUnsaved = $('#badgeUnsaved');
  const hasUnsaved = () => dirty.size > 0 || stylesDirty;
  const syncUnsavedUi = () => {
    if (badgeUnsaved) badgeUnsaved.classList.toggle('hidden', !hasUnsaved());
  };
  const mark = (sec) => { dirty.add(sec.dataset.sec); syncUnsavedUi(); };
  app.addEventListener('input', (ev) => {
    const s = ev.target.closest && ev.target.closest('[data-sec]');
    if (s) { mark(s); return; }
    const sc = ev.target.closest && ev.target.closest('[data-sec-cont]');
    if (sc) { dirty.add(sc.dataset.secCont); syncUnsavedUi(); }
  });
  // Hanya sel/butir yang bisa disunting: tombol "hapus … terpilih" berada di dalam bagian yang sama, dan fokus ke
  // tombol itu tidak boleh menimpa baris/butir terpilih (dulu membuat hapus tidak berfungsi).
  app.addEventListener('focusin', (ev) => {
    const s = ev.target.closest && ev.target.closest('[data-sec]');
    if (s && ev.target.isContentEditable) lastFocus[s.dataset.sec] = ev.target;
    const sc = ev.target.closest && ev.target.closest('[data-sec-cont]');
    if (sc && ev.target.isContentEditable) lastFocus[sc.dataset.secCont] = ev.target;
  });

  // ---- daftar ----
  function addItem(sec) {
    const li = document.createElement('li');
    arm(li);
    $('ol', sec).append(li);
    const empty = $('.sec-empty', sec);
    if (empty) empty.remove();
    li.focus();
    mark(sec);
  }
  function delItem(sec) {
    const f = lastFocus[sec.dataset.sec];
    const li = f && f.closest('li');
    if (!li || !sec.contains(li)) return;
    li.remove();
    mark(sec);
  }

  // ---- tabel ----
  function sectionRows(sec) {
    let out = [];
    secRoots(sec).forEach((root) => { out = out.concat($$('tr[data-row]', root)); });
    return out;
  }
  function renumber(sec) {
    if (sec.dataset.sec !== 'sru') return;
    sectionRows(sec).forEach((tr, i) => { const c = tr.firstElementChild; if (c && !c.dataset.col) c.textContent = String(i + 1); });
  }
  function addRow(sec) {
    const key = sec.dataset.sec;
    const f = lastFocus[key];
    const bodies = [];
    secRoots(sec).forEach((root) => { bodies.push(...$$('tbody', root)); });
    const tb = (f && f.closest('tbody')) || bodies[bodies.length - 1];
    if (!tb) return;
    const src = f && f.closest('tr[data-row]');
    const baris = $$('tr[data-row]', tb);
    const ref = src || baris[baris.length - 1] || $('tr[data-row]', tb);
    const grup = ref ? ((ref.querySelector('[data-col=grup]') || {}).textContent || '') : '';
    const tr = document.createElement('tr');
    tr.setAttribute('data-row', '');
    if (key === 'sru') { const no = document.createElement('td'); no.className = 'c'; tr.append(no); }
    COLS[key].forEach((c) => {
      const td = document.createElement('td');
      td.dataset.col = c;
      if (c === 'grup') { td.hidden = true; td.textContent = grup; } else arm(td);
      tr.append(td);
    });
    const empty = $('.row-empty', tb);
    if (empty) empty.remove();
    tb.append(tr);
    renumber(sec);
    const first = $('[contenteditable]', tr);
    if (first) first.focus();
    mark(sec);
  }
  function delRow(sec) {
    const f = lastFocus[sec.dataset.sec];
    const tr = f && f.closest('tr[data-row]');
    if (!tr || !secRoots(sec).some((root) => root.contains(tr))) return;
    tr.remove();
    renumber(sec);
    mark(sec);
  }

  // ---- kumpul nilai ----
  function collect(sec) {
    const k = sec.dataset.kind, key = sec.dataset.sec;
    if (k === 'text') return val($('.sec-body', sec));
    if (k === 'list') return $$('li', sec).map(val).filter((x) => x !== '');
    if (k === 'table') {
      return sectionRows(sec).map((tr) => {
        const o = {};
        COLS[key].forEach((c) => { const td = $(`[data-col="${c}"]`, tr); o[c] = td ? val(td) : ''; });
        return o;
      }).filter((o) => Object.entries(o).some(([k, v]) => k !== 'grup' && v !== ''));
    }
    const o = {};
    $$('[data-col]', sec).forEach((el) => { if (!el.closest('[data-row]')) o[el.dataset.col] = val(el); });
    o.sru = $$('[data-row]', sec).map((b) => ({
      nama: val($('[data-col=nama]', b) || b), keterangan: val($('[data-col=keterangan]', b) || b),
    }));
    return o;
  }

  async function save() {
    flushPendingText();
    if (!hasUnsaved()) return;
    const sections = {};
    secs().forEach((s) => { if (dirty.has(s.dataset.sec)) sections[s.dataset.sec] = collect(s); });
    const payload = { sections, rev };
    if (stylesDirty) {
      payload.styles = docStyles;
    }
    const res = await api('PUT', '/dokumen', payload);
    if (!Number.isInteger(res.rev)) throw new Error('Respons server tidak valid; suntingan belum tentu tersimpan. Muat ulang halaman.');
    rev = res.rev;
    dirty.clear();
    stylesDirty = false;
    syncUnsavedUi();
  }

  async function reset(key) {
    if (!(await swalConfirm('Reset Bagian Dokumen?', 'Kembalikan bagian ini ke nilai otomatis?', 'Ya, Reset', true))) return;
    try {
      dirty.delete(key);
      await save();
      const res = await api('PUT', '/dokumen', { sections: { [key]: null }, rev });
      if (!Number.isInteger(res.rev)) throw new Error('Respons server tidak valid. Muat ulang halaman.');
      rev = res.rev; dirty.clear();
      window.location.reload();
    } catch (e) { fail(e); }
  }

  $('#btnSimpanDraf').addEventListener('click', async (ev) => {
    const b = ev.currentTarget; b.disabled = true;
    try { await save(); window.location.reload(); } catch (e) { fail(e); b.disabled = false; }
  });

  // Cetak draf & capture peta: suntingan yang belum disimpan disimpan dulu agar tidak hilang / memicu beforeunload.
  const btnCetakDraf = $('#btnCetakDraf');
  if (btnCetakDraf) {
    btnCetakDraf.addEventListener('click', async (ev) => {
      if (!hasUnsaved()) return;
      ev.preventDefault();
      const w = window.open('', '_blank'); // dibuka saat klik agar tidak diblokir popup
      try {
        await save();
        if (w) w.location.href = btnCetakDraf.href; else window.location.href = btnCetakDraf.href;
      } catch (e) { if (w) w.close(); fail(e); }
    });
  }
  $$('#btnCapturePeta, #btnCapturePetaRencana', app).forEach((a) => {
    a.addEventListener('click', async (ev) => {
      if (!hasUnsaved()) return;
      ev.preventDefault();
      try { await save(); window.location.href = a.href; } catch (e) { fail(e); }
    });
  });

  $('#btnTerbitkan').addEventListener('click', async (ev) => {
    const b = ev.currentTarget;
    if (!(await swalConfirm('Terbitkan Versi Baru?', "Terbitkan versi baru? QR versi sebelumnya akan berstatus 'telah diubah'.", 'Ya, Terbitkan QR', false))) return;
    b.disabled = true;
    try {
      await save();
      const res = await api('POST', '/dokumen/terbit', { rev });
      if (res.baru === false) {
        msg(`Tidak ada perubahan sejak versi terakhir — QR tetap v${res.versi}.`);
        b.disabled = false;
        return;
      }
      window.location.reload();
    } catch (e) { fail(e); b.disabled = false; }
  });

  function uploadFotoWithProgress(fd, onProgress) {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', `${API}/foto`);
      xhr.setRequestHeader('Accept', 'application/json');
      const token = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '');
      if (token) {
        xhr.setRequestHeader('X-CSRF-Token', token);
      }
      if (xhr.upload && typeof onProgress === 'function') {
        xhr.upload.onprogress = (e) => {
          if (e.lengthComputable) {
            const pct = Math.round((e.loaded / e.total) * 100);
            onProgress(pct, e.loaded, e.total);
          }
        };
      }
      xhr.onload = () => {
        let data = {};
        try { data = JSON.parse(xhr.responseText); } catch (err) {}
        if (xhr.status >= 200 && xhr.status < 300) {
          resolve(data);
        } else {
          const err = new Error(data.message || `Permintaan gagal (${xhr.status})`);
          err.status = xhr.status;
          err.data = data;
          reject(err);
        }
      };
      xhr.onerror = () => {
        const err = new Error('Terjadi kesalahan jaringan saat mengunggah foto.');
        err.status = 0;
        reject(err);
      };
      xhr.ontimeout = () => {
        const err = new Error('Unggahan foto melebihi batas waktu (timeout).');
        err.status = 408;
        reject(err);
      };
      xhr.send(fd);
    });
  }

  function compressFotoForUpload(file) {
    return new Promise((resolve) => {
      if (!file || !file.type || !/^image\/(jpeg|png|webp)$/i.test(file.type)) {
        resolve(file);
        return;
      }
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => {
        URL.revokeObjectURL(url);
        try {
          const MAX_SIDE = 1600;
          let w = img.naturalWidth || img.width;
          let h = img.naturalHeight || img.height;
          if (!w || !h) { resolve(file); return; }
          if (Math.max(w, h) > MAX_SIDE) {
            if (w >= h) { h = Math.max(1, Math.round((h * MAX_SIDE) / w)); w = MAX_SIDE; }
            else { w = Math.max(1, Math.round((w * MAX_SIDE) / h)); h = MAX_SIDE; }
          }
          const canvas = document.createElement('canvas');
          canvas.width = w;
          canvas.height = h;
          const ctx = canvas.getContext('2d');
          if (!ctx) { resolve(file); return; }
          ctx.fillStyle = '#ffffff';
          ctx.fillRect(0, 0, w, h);
          ctx.drawImage(img, 0, 0, w, h);
          canvas.toBlob((blob) => {
            if (!blob || blob.size >= file.size) { resolve(file); return; }
            const baseName = String(file.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg';
            resolve(new File([blob], baseName, { type: 'image/jpeg', lastModified: Date.now() }));
          }, 'image/jpeg', 0.85);
        } catch (err) {
          resolve(file);
        }
      };
      img.onerror = () => {
        URL.revokeObjectURL(url);
        resolve(file);
      };
      img.src = url;
    });
  }

  // ---- foto ----
  const fileInput = $('#inputFoto');
  const btnUploadFoto = $('#btnUploadFoto');
  if (btnUploadFoto && fileInput) btnUploadFoto.addEventListener('click', () => fileInput.click());
  const btnPilihStudioFoto = $('#btnPilihStudioFoto');
  if (btnPilihStudioFoto) {
    btnPilihStudioFoto.addEventListener('click', async () => {
      if (!window.SkStudioPicker || typeof window.SkStudioPicker.open !== 'function') {
        swalError('Komponen Belum Siap', 'Pemilih Studio Dokumentasi tidak tersedia.');
        return;
      }
      const existingCount = $$('figure.foto[data-id-foto]', app).length;
      if (existingCount >= 12) {
        swalError('Kuota Foto Penuh', 'Maksimal 12 foto per RENOPS. Hapus sebagian dokumentasi terlebih dahulu.');
        return;
      }
      const opLabel = BOOT.namaOperasi ? `Operasi: ${BOOT.namaOperasi}` : 'Dokumentasi khusus operasi SAR ini';
      await window.SkStudioPicker.open({
        baseUrl: BOOT.baseUrl || window.BASE_URL || '',
        fetchUrl: `/renops/${ID}/foto/studio`,
        titleSubtitle: `Studio Dokumentasi — ${opLabel}`,
        emptyMessage: 'Belum ada kolase/foto di Studio Dokumentasi untuk operasi SAR ini.',
        searchPlaceholder: 'Cari judul atau tanggal dokumentasi operasi ini...',
        pickLabel: '+ Lampirkan',
        onPick: async (item) => {
          btnPilihStudioFoto.disabled = true;
          try {
            await save();
            await api('POST', '/foto/studio', { id_dokumentasi: item.id_dokumentasi });
            if (typeof showToast === 'function') showToast('Dokumentasi dari Studio berhasil dilampirkan!', 'success');
            window.location.reload();
          } catch (e) {
            btnPilihStudioFoto.disabled = false;
            fail(e);
          }
        },
      });
    });
  }
  if (fileInput) fileInput.addEventListener('change', async () => {
    const files = Array.from(fileInput.files || []);
    if (!files.length) return;

    const MAX_PER_RENOPS = 12;
    if (files.length > MAX_PER_RENOPS) {
      const pesan = 'Maksimal 12 foto dapat diunggah sekaligus.';
      swalError('Unggahan Ditolak', pesan);
      fileInput.value = '';
      return;
    }

    const existingCount = $$('figure.foto[data-id-foto]', app).length;
    const sisaSlot = Math.max(0, MAX_PER_RENOPS - existingCount);

    if (files.length > sisaSlot) {
      const pesan = existingCount > 0
        ? `Maksimal ${MAX_PER_RENOPS} foto per RENOPS. Dokumen ini sudah memiliki ${existingCount} foto, Anda hanya dapat menambahkan maksimal ${sisaSlot} foto lagi.`
        : 'Maksimal 12 foto dapat diunggah sekaligus.';
      swalError('Kuota Foto Penuh', pesan);
      fileInput.value = '';
      return;
    }

    // Batas 5.5 MB per foto (f.size > 5 * 1024 * 1024 nominal, Ukuran foto maksimal 5 MB dengan toleransi 5.5 MB)
    const MAX_FOTO_SIZE = 5.5 * 1024 * 1024; // 5,767,168 bytes
    const besar = files.filter((f) => f.size > MAX_FOTO_SIZE || (f.size > 5 * 1024 * 1024 && false));
    if (besar.length) {
      const pesan = besar.map((f) => `Berkas ${f.name} (${(f.size / (1024 * 1024)).toFixed(1)} MB) melebihi batas maksimal 5 MB.`).join('\n');
      swalError('Ukuran Foto Terlalu Besar', pesan);
      fileInput.value = '';
      return;
    }

    const b = $('#btnUploadFoto');
    const origText = b ? b.textContent : '+ Upload Foto Dokumentasi';
    if (b) b.disabled = true;
    fileInput.value = '';

    try {
      await save();
      const prepText = `Menyiapkan ${files.length} foto...`;
      if (b) b.textContent = prepText;
      msg(prepText, false);

      const preparedFiles = [];
      for (const file of files) {
        preparedFiles.push(await compressFotoForUpload(file));
      }

      let totalBytes = 0;
      const fd = new FormData();
      const token = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '');
      if (token) {
        fd.append('csrf_token', token);
      }
      for (const file of preparedFiles) {
        fd.append('foto[]', file);
        fd.append('keterangan[]', '');
        totalBytes += file.size;
      }
      const totalMB = (totalBytes / (1024 * 1024)).toFixed(1);

      const initText = `Mengunggah ${files.length} foto (${totalMB} MB)...`;
      if (b) b.textContent = initText;
      msg(initText, false);

      await uploadFotoWithProgress(fd, (pct) => {
        const progressText = `Mengunggah ${files.length} foto (${totalMB} MB)... ${pct}%`;
        if (b) b.textContent = progressText;
        msg(progressText, false);
      });

      if (b) b.textContent = 'Memproses foto di server...';
      msg('Memproses foto di server...', false);

      await save();
      msg(`Berhasil mengunggah ${files.length} foto dokumentasi!`, false);
      if (typeof showToast === 'function') showToast(`Berhasil mengunggah ${files.length} foto dokumentasi!`, 'success');
      window.location.reload();
    } catch (e) {
      fail(e);
      // 422 + daftar foto = sebagian berkas sudah tersimpan: muat ulang agar tampil
      if (e.data && e.data.foto) {
        try { await save(); } catch (_) {}
        window.location.reload();
      } else if (b) {
        b.disabled = false;
        b.textContent = origText;
      }
    }
  });
  // Rapikan distribusi 1 dokumentasi per lembar lampiran dan perbarui nomor Gambar X. secara langsung di DOM.
  function rebalanceAndRenumberFotos() {
    const grids = $$('.foto-grid', app);
    const baseGambar = grids.length ? (parseInt(grids[0].dataset.baseGambar, 10) || 0) : 0;
    const allFigs = $$('figure.foto[data-id-foto]', app);
    grids.forEach((g, gi) => {
      allFigs.slice(gi, gi + 1).forEach((fig) => g.append(fig));
    });
    allFigs.forEach((fig, idx) => {
      const numEl = $('.foto-num', fig);
      if (numEl) numEl.textContent = `Gambar ${baseGambar + idx + 1}. `;
    });
    return allFigs.map((fig) => parseInt(fig.dataset.idFoto, 10)).filter((n) => n > 0);
  }

  // Drag-and-drop urutan foto lintas lembar lampiran via SortableJS (tanpa tombol reorder manual).
  const fotoGrids = $$('.foto-grid', app);
  if (fotoGrids.length && typeof Sortable !== 'undefined') {
    fotoGrids.forEach((grid) => {
      new Sortable(grid, {
        group: 'renops-foto',
        animation: 150,
        draggable: 'figure.foto',
        filter: '.foto-ket, input, button, label',
        preventOnFilter: false,
        ghostClass: 'foto-sortable-ghost',
        onEnd: async () => {
          const ids = rebalanceAndRenumberFotos();
          if (!ids.length) return;
          try {
            await api('PUT', '/foto/reorder', { ids });
            msg('Urutan foto dokumentasi disimpan.', false);
            if (typeof showToast === 'function') showToast('Urutan foto dokumentasi disimpan.', 'success');
          } catch (e) {
            fail(e);
          }
        },
      });
    });
  }

  // Seleksi & Bulk Delete foto dokumentasi
  const cbPilihSemuaFoto = $('#cbPilihSemuaFoto');
  const btnHapusFotoTerpilih = $('#btnHapusFotoTerpilih');
  const countFotoTerpilih = $('#countFotoTerpilih');

  function updateBulkFotoState() {
    const cbs = $$('input[data-foto-pilih]', app);
    const checked = cbs.filter((cb) => cb.checked);
    cbs.forEach((cb) => {
      const fig = cb.closest('figure.foto');
      if (fig) fig.classList.toggle('is-selected', cb.checked);
    });
    if (countFotoTerpilih) countFotoTerpilih.textContent = String(checked.length);
    if (btnHapusFotoTerpilih) {
      btnHapusFotoTerpilih.disabled = checked.length === 0;
      btnHapusFotoTerpilih.textContent = checked.length > 0 ? `Hapus Foto Terpilih (${checked.length})` : 'Hapus Foto Terpilih';
    }
    if (cbPilihSemuaFoto) {
      cbPilihSemuaFoto.checked = cbs.length > 0 && checked.length === cbs.length;
      cbPilihSemuaFoto.indeterminate = checked.length > 0 && checked.length < cbs.length;
    }
  }

  if (cbPilihSemuaFoto) {
    cbPilihSemuaFoto.addEventListener('change', () => {
      $$('input[data-foto-pilih]', app).forEach((cb) => { cb.checked = cbPilihSemuaFoto.checked; });
      updateBulkFotoState();
    });
  }

  if (btnHapusFotoTerpilih) {
    btnHapusFotoTerpilih.addEventListener('click', async () => {
      const ids = $$('input[data-foto-pilih]:checked', app)
        .map((cb) => parseInt(cb.value, 10))
        .filter((n) => n > 0);
      if (!ids.length) return;
      if (!(await swalConfirm('Hapus Foto Terpilih?', `Apakah Anda yakin ingin menghapus ${ids.length} foto dokumentasi yang dipilih? Tindakan ini tidak dapat dibatalkan.`, 'Ya, Hapus Foto', true))) return;
      btnHapusFotoTerpilih.disabled = true;
      try {
        await save();
        await api('POST', '/foto/bulk-delete', { ids });
        if (typeof showToast === 'function') showToast(`${ids.length} foto dokumentasi berhasil dihapus.`, 'success');
        window.location.reload();
      } catch (e) {
        fail(e);
        updateBulkFotoState();
      }
    });
  }

  // Kontrol di foto (kertas): keterangan disunting langsung, checkbox pilih, ikon tempat sampah untuk hapus.
  $$('figure.foto[data-id-foto]', app).forEach((fig) => {
    const idFoto = fig.dataset.idFoto;
    const cb = $('input[data-foto-pilih]', fig);
    if (cb) {
      cb.addEventListener('change', updateBulkFotoState);
    }
    const ket = $('.foto-ket', fig);
    if (ket) {
      arm(ket);
      let saved = ket.dataset.fotoKet || '';
      const tampil = val(ket);
      ket.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); ket.blur(); } });
      ket.addEventListener('blur', async () => {
        const v = val(ket);
        if (v === saved || (saved === '' && v === tampil)) return;
        try {
          await api('PUT', `/foto/${idFoto}`, { keterangan: v });
          saved = v;
          msg('Keterangan foto disimpan.');
        } catch (e) { fail(e); }
      });
    }
    const hapus = $('[data-foto-hapus]', fig);
    if (hapus) hapus.addEventListener('click', async () => {
      if (!(await swalConfirm('Hapus Foto Dokumentasi?', 'Apakah Anda yakin ingin menghapus foto dokumentasi ini?', 'Ya, Hapus Foto', true))) return;
      try { await save(); await api('DELETE', `/foto/${idFoto}`); window.location.reload(); } catch (e) { fail(e); }
    });
  });

  // ---- daftar isi, scrollspy, drawer mobile, toolbar keyboard, & pintasan ----
  const prefersReducedMotion = () =>
    typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const allTocLinks = $$('#renopsToc [data-goto], #renopsMobileToc [data-goto]');
  const setActiveTocKey = (key) => {
    allTocLinks.forEach((link) => {
      const isCurrent = link.dataset.goto === key;
      if (isCurrent) link.setAttribute('aria-current', 'true');
      else link.removeAttribute('aria-current');
    });
  };

  // Mobile/Tablet <dialog> Navigation Drawer (scroll-snap swipe-to-dismiss + fallbacks)
  const tocDrawer = $('#renopsTocDrawer');
  const btnMobileTocOpen = $('#btnMobileTocOpen');
  const btnMobileTocClose = $('#btnMobileTocClose');
  let closeTocDrawer = () => {};

  if (tocDrawer && btnMobileTocOpen && typeof tocDrawer.showModal === 'function') {
    const scroller = $('.rdoc-drawer-scroller', tocDrawer);
    const sheet = $('.rdoc-drawer-sheet', tocDrawer);
    if (scroller && sheet) {
      let drawerOpening = false;
      const openDrawer = async () => {
        drawerOpening = true;
        if (!tocDrawer.open) tocDrawer.showModal();
        if (!CSS.supports('scroll-initial-target', 'nearest')) {
          scroller.scrollTo({ left: scroller.offsetWidth, behavior: 'instant' });
          await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
        }
        scroller.scrollTo({ left: 0, behavior: 'auto' });
        setTimeout(() => { drawerOpening = false; }, 350);
      };
      closeTocDrawer = () => {
        drawerOpening = false;
        if (!tocDrawer.open) return;
        scroller.scrollTo({ left: scroller.offsetWidth, behavior: 'auto' });
      };

      const visibleThreshold = 1 / Math.max(window.innerWidth || 375, 1);
      if (typeof IntersectionObserver !== 'undefined') {
        const drawerObserver = new IntersectionObserver((entries) => {
          const entry = entries[entries.length - 1];
          if (!entry) return;
          if (entry.intersectionRatio < visibleThreshold && tocDrawer.open && !drawerOpening) {
            tocDrawer.close();
            btnMobileTocOpen.setAttribute('aria-expanded', 'false');
          } else if (entry.intersectionRatio >= 0.99) {
            drawerOpening = false;
            btnMobileTocOpen.setAttribute('aria-expanded', 'true');
          }
        }, { root: tocDrawer, threshold: [visibleThreshold, 1] });
        drawerObserver.observe(sheet);
      }

      if (!CSS.supports('animation-timeline: scroll()')) {
        scroller.addEventListener('scroll', () => {
          const w = sheet.offsetWidth || 1;
          const ratio = Math.max(0, Math.min(1, 1 - scroller.scrollLeft / w));
          tocDrawer.style.setProperty('--drawer-backdrop', String(ratio));
        }, { passive: true });
      }

      btnMobileTocOpen.addEventListener('click', openDrawer);
      if (btnMobileTocClose) btnMobileTocClose.addEventListener('click', closeTocDrawer);
      tocDrawer.addEventListener('click', (ev) => {
        if (!sheet.contains(ev.target)) closeTocDrawer();
      });
      tocDrawer.addEventListener('cancel', (ev) => {
        if (ev.cancelable) {
          ev.preventDefault();
          closeTocDrawer();
        }
      });
    }
  }

  let flashTimer = null;
  allTocLinks.forEach((a) => a.addEventListener('click', (ev) => {
    ev.preventDefault();
    const key = a.dataset.goto;
    const t = $(`[data-sec="${key}"]`, app);
    if (a.closest('#renopsMobileToc')) closeTocDrawer();
    if (!t) return;
    if (!t.hasAttribute('tabindex')) t.setAttribute('tabindex', '-1');
    setActiveTocKey(key);
    t.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'center' });
    $$('.rdoc-jump-flash', app).forEach((el) => el.classList.remove('rdoc-jump-flash'));
    t.classList.add('rdoc-jump-flash');
    clearTimeout(flashTimer);
    flashTimer = setTimeout(() => t.classList.remove('rdoc-jump-flash'), 1100);
  }));

  // Scrollspy otomatis untuk Daftar Isi SMEAC (IntersectionObserver)
  const tocKeys = Array.from(new Set(allTocLinks.map((a) => a.dataset.goto).filter(Boolean)));
  if (tocKeys.length) setActiveTocKey(tocKeys[0]);
  if (typeof IntersectionObserver !== 'undefined' && tocKeys.length) {
    const trackedSecs = tocKeys.map((k) => $(`[data-sec="${k}"]`, app)).filter(Boolean);
    if (trackedSecs.length) {
      const tocObserver = new IntersectionObserver((entries) => {
        const visible = entries.filter((en) => en.isIntersecting);
        if (!visible.length) return;
        visible.sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        const topSec = visible[0].target;
        if (topSec && topSec.dataset && topSec.dataset.sec) {
          setActiveTocKey(topSec.dataset.sec);
        }
      }, { rootMargin: '-25% 0px -60% 0px', threshold: 0 });
      trackedSecs.forEach((el) => tocObserver.observe(el));
    }
  }

  // Fallback roving-tabindex hanya saat native focusgroup belum didukung browser
  const actionToolbar = $('#renopsActionToolbar');
  if (actionToolbar && !('focusGroup' in HTMLElement.prototype)) {
    const items = $$('button, a[href]', actionToolbar);
    if (items.length) {
      items.forEach((el, idx) => { el.tabIndex = idx === 0 ? 0 : -1; });
      actionToolbar.addEventListener('focusin', (ev) => {
        const target = ev.target && ev.target.closest ? ev.target.closest('button, a[href]') : null;
        if (target && items.includes(target)) {
          items.forEach((el) => { el.tabIndex = el === target ? 0 : -1; });
        }
      });
      actionToolbar.addEventListener('keydown', (ev) => {
        const rtl = getComputedStyle(actionToolbar).direction === 'rtl';
        const steps = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 };
        const current = document.activeElement;
        const idx = items.indexOf(current);
        if (idx === -1) return;
        let nextIdx = -1;
        if (ev.key in steps) nextIdx = (idx + steps[ev.key] + items.length) % items.length;
        else if (ev.key === 'Home') nextIdx = 0;
        else if (ev.key === 'End') nextIdx = items.length - 1;
        if (nextIdx !== -1) {
          ev.preventDefault();
          items.forEach((el, i) => { el.tabIndex = i === nextIdx ? 0 : -1; });
          items[nextIdx].focus();
        }
      });
    }
  }

  // Sinkronkan tinggi sticky command bar agar rail Daftar Isi desktop tidak pernah tertindih
  const cmdBar = $('#renopsCommandBar');
  if (cmdBar) {
    const syncBarHeight = () => {
      app.style.setProperty('--rdoc-bar-h', `${Math.ceil(cmdBar.getBoundingClientRect().height)}px`);
    };
    syncBarHeight();
    if (typeof ResizeObserver !== 'undefined') {
      new ResizeObserver(syncBarHeight).observe(cmdBar);
    } else {
      window.addEventListener('resize', syncBarHeight);
    }
  }

  // Pintasan Ctrl+S / Cmd+S untuk menyimpan draf langsung
  document.addEventListener('keydown', (ev) => {
    if ((ev.ctrlKey || ev.metaKey) && String(ev.key || '').toLowerCase() === 's') {
      const saveBtn = $('#btnSimpanDraf');
      if (saveBtn && !saveBtn.disabled) {
        ev.preventDefault();
        saveBtn.click();
      }
    }
  });

  secs().forEach(setup);
  if (typeof window.paginateRenopsSheets === 'function') window.paginateRenopsSheets();

  // ---- Floating Format Toolbar + Unified Undo / Redo (teks & format, tanpa markup mentah) ----
  const MAX_HISTORY = 80;
  const undoStack = [];
  const redoStack = [];
  const pendingTextMap = new Map();
  const docWrap = document.getElementById('renopsDocWrap');
  let activeEl = null;
  let formatScope = 'element';

  const floatingBar = $('#renopsFloatingFormatBar');
  const expandBtn = $('#renopsFloatingFormatExpand');
  const minimizeBtn = $('#btnRenopsFmtMinimize');
  const btnUndo = $('#btnRenopsFmtUndo');
  const btnRedo = $('#btnRenopsFmtRedo');
  const btnScope = $('#btnRenopsFmtScope');
  const scopeTextEl = $('#renopsFmtScopeText');
  const targetLabelEl = $('#renopsFmtTargetLabel');
  const fontSelect = $('#renopsFmtFont');
  const sizeValEl = $('#renopsFmtSizeVal');
  const lineHeightSelect = $('#renopsFmtLineHeight');
  const btnBold = $('#btnRenopsFmtBold');
  const btnItalic = $('#btnRenopsFmtItalic');
  const btnUnderline = $('#btnRenopsFmtUnderline');
  const btnResetFmt = $('#btnRenopsFmtReset');
  const alignButtons = $$('.renops-fmt-align');
  const elOnlyButtons = $$('.renops-fmt-el-only');

  const cloneObj = (o) => JSON.parse(JSON.stringify(o || {}));
  const cloneNodes = (el) => Array.from(el.childNodes).map((n) => n.cloneNode(true));
  const nodesEqual = (a, b) => {
    if (a.length !== b.length) return false;
    for (let i = 0; i < a.length; i++) {
      if (!a[i].isEqualNode(b[i])) return false;
    }
    return true;
  };
  const restoreNodes = (el, snapshot) => {
    el.replaceChildren(...snapshot.map((n) => n.cloneNode(true)));
  };

  function updateHistoryButtons() {
    if (btnUndo) btnUndo.disabled = undoStack.length === 0;
    if (btnRedo) btnRedo.disabled = redoStack.length === 0;
  }

  function pushHistory(entry) {
    undoStack.push(entry);
    if (undoStack.length > MAX_HISTORY) undoStack.shift();
    redoStack.length = 0;
    updateHistoryButtons();
  }

  function flushPendingText(targetEl) {
    const keys = targetEl ? [targetEl] : Array.from(pendingTextMap.keys());
    keys.forEach((el) => {
      const pending = pendingTextMap.get(el);
      if (!pending) return;
      clearTimeout(pending.timer);
      pendingTextMap.delete(el);
      const afterNodes = cloneNodes(el);
      if (!nodesEqual(pending.beforeNodes, afterNodes)) {
        pushHistory({ type: 'text', el, beforeNodes: pending.beforeNodes, afterNodes });
        el._rdocLastNodes = afterNodes;
      }
    });
  }

  function applyGlobalCssVars() {
    if (!docWrap) return;
    const g = asPlainObj(docStyles.global);
    if (g.fontFamily && FONT_STACKS[g.fontFamily]) docWrap.style.setProperty('--renops-font-family', FONT_STACKS[g.fontFamily]);
    else docWrap.style.removeProperty('--renops-font-family');
    if (g.fontSizePt !== undefined && g.fontSizePt !== null && g.fontSizePt !== '') docWrap.style.setProperty('--renops-font-size', `${g.fontSizePt}pt`);
    else docWrap.style.removeProperty('--renops-font-size');
    if (g.lineHeight !== undefined && g.lineHeight !== null && g.lineHeight !== '') docWrap.style.setProperty('--renops-line-height', String(g.lineHeight));
    else docWrap.style.removeProperty('--renops-line-height');
  }

  function applyElementStyleProps(styleKey) {
    if (!styleKey) return;
    const el = app.querySelector(`[data-style-key="${CSS.escape(styleKey)}"]`);
    if (!el) return;
    const p = asPlainObj(docStyles.elements[styleKey]);
    if (p.fontFamily && FONT_STACKS[p.fontFamily]) { el.style.setProperty('--el-ff', FONT_STACKS[p.fontFamily]); el.dataset.sFf = '1'; }
    else { el.style.removeProperty('--el-ff'); delete el.dataset.sFf; }
    if (p.fontSizePt !== undefined && p.fontSizePt !== null && p.fontSizePt !== '') { el.style.setProperty('--el-fs', `${p.fontSizePt}pt`); el.dataset.sFs = '1'; }
    else { el.style.removeProperty('--el-fs'); delete el.dataset.sFs; }
    if (p.lineHeight !== undefined && p.lineHeight !== null && p.lineHeight !== '') { el.style.setProperty('--el-lh', String(p.lineHeight)); el.dataset.sLh = '1'; }
    else { el.style.removeProperty('--el-lh'); delete el.dataset.sLh; }
    if (p.fontWeight) { el.style.setProperty('--el-fw', p.fontWeight === 'bold' ? '700' : '400'); el.dataset.sFw = '1'; }
    else { el.style.removeProperty('--el-fw'); delete el.dataset.sFw; }
    if (p.fontStyle) { el.style.setProperty('--el-fst', p.fontStyle); el.dataset.sFst = '1'; }
    else { el.style.removeProperty('--el-fst'); delete el.dataset.sFst; }
    if (p.textDecoration) { el.style.setProperty('--el-td', p.textDecoration); el.dataset.sTd = '1'; }
    else { el.style.removeProperty('--el-td'); delete el.dataset.sTd; }
    if (p.textAlign) {
      el.style.setProperty('--el-ta', p.textAlign);
      el.dataset.sTa = p.textAlign;
      el.style.textJustify = p.textAlign === 'justify' ? 'inter-word' : '';
    } else {
      el.style.removeProperty('--el-ta');
      delete el.dataset.sTa;
      el.style.textJustify = '';
    }
  }

  function matchFontName(computedFont) {
    const lower = String(computedFont || '').toLowerCase();
    const names = Object.keys(FONT_STACKS);
    for (let i = 0; i < names.length; i++) {
      if (lower.includes(names[i].toLowerCase())) return names[i];
    }
    return 'Arial';
  }

  function pxToPtHalf(pxVal) {
    const px = parseFloat(pxVal);
    if (!Number.isFinite(px) || px <= 0) return 10.5;
    return Math.round(((px * 72) / 96) * 2) / 2;
  }

  function getEffectiveScope() {
    if (!activeEl || !activeEl.dataset.styleKey) return 'global';
    return formatScope === 'global' ? 'global' : 'element';
  }

  function getCurrentFontSizePt(scope) {
    if (scope === 'element' && activeEl) {
      const p = docStyles.elements[activeEl.dataset.styleKey];
      if (p && Number.isFinite(Number(p.fontSizePt))) return Number(p.fontSizePt);
      return pxToPtHalf(window.getComputedStyle(activeEl).fontSize);
    }
    if (Number.isFinite(Number(docStyles.global.fontSizePt))) return Number(docStyles.global.fontSizePt);
    return 10.5;
  }

  function setBtnActive(btn, isActive) {
    if (!btn) return;
    btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
    btn.classList.toggle('bg-orange-100', isActive);
    btn.classList.toggle('text-orange-700', isActive);
    btn.classList.toggle('dark:bg-orange-500/25', isActive);
    btn.classList.toggle('dark:text-orange-300', isActive);
  }

  function syncToolbarUi() {
    const scope = getEffectiveScope();
    const isEl = scope === 'element' && activeEl;
    if (scopeTextEl) scopeTextEl.textContent = scope === 'global' ? 'Semua' : 'Sel';
    if (btnScope) {
      btnScope.classList.toggle('border-orange-400', scope === 'global');
      btnScope.classList.toggle('text-orange-700', scope === 'global');
      btnScope.classList.toggle('dark:text-orange-300', scope === 'global');
    }
    if (targetLabelEl) {
      const label = scope === 'global' ? 'Seluruh Dok.' : (activeEl.dataset.styleLabel || 'Sel aktif');
      targetLabelEl.textContent = label;
      targetLabelEl.title = label;
    }
    elOnlyButtons.forEach((b) => { b.disabled = !isEl; });

    let curFont = 'Arial';
    let curSize = 10.5;
    let curLh = '1.25';
    let curBold = false;
    let curItalic = false;
    let curUnderline = false;
    let curAlign = 'left';

    if (isEl) {
      const p = asPlainObj(docStyles.elements[activeEl.dataset.styleKey]);
      const cs = window.getComputedStyle(activeEl);
      curFont = p.fontFamily || matchFontName(cs.fontFamily);
      curSize = Number.isFinite(Number(p.fontSizePt)) ? Number(p.fontSizePt) : pxToPtHalf(cs.fontSize);
      if (p.lineHeight !== undefined) curLh = String(p.lineHeight);
      else {
        const lhPx = parseFloat(cs.lineHeight);
        const fsPx = parseFloat(cs.fontSize);
        if (Number.isFinite(lhPx) && Number.isFinite(fsPx) && fsPx > 0) curLh = String(Math.round((lhPx / fsPx) * 20) / 20);
      }
      curBold = p.fontWeight ? p.fontWeight === 'bold' : (parseInt(cs.fontWeight, 10) >= 600);
      curItalic = p.fontStyle ? p.fontStyle === 'italic' : (cs.fontStyle === 'italic');
      const decoStr = p.textDecoration || cs.textDecorationLine || cs.textDecoration || '';
      curUnderline = String(decoStr).includes('underline');
      const ta = p.textAlign || cs.textAlign || 'left';
      curAlign = ta === 'start' ? 'left' : (ta === 'end' ? 'right' : ta);
    } else {
      const g = asPlainObj(docStyles.global);
      curFont = g.fontFamily || 'Arial';
      curSize = Number.isFinite(Number(g.fontSizePt)) ? Number(g.fontSizePt) : 10.5;
      curLh = g.lineHeight !== undefined ? String(g.lineHeight) : '1.25';
    }

    if (fontSelect) fontSelect.value = FONT_STACKS[curFont] ? curFont : 'Arial';
    if (sizeValEl) sizeValEl.textContent = `${Number(curSize.toFixed(1))}pt`;
    if (lineHeightSelect) {
      const opts = Array.from(lineHeightSelect.options).map((o) => o.value);
      if (opts.includes(curLh)) lineHeightSelect.value = curLh;
      else {
        const targetNum = parseFloat(curLh) || 1.25;
        let closest = '1.25';
        let minDiff = Infinity;
        opts.forEach((ov) => {
          const d = Math.abs(parseFloat(ov) - targetNum);
          if (d < minDiff) { minDiff = d; closest = ov; }
        });
        lineHeightSelect.value = closest;
      }
    }
    setBtnActive(btnBold, Boolean(isEl && curBold));
    setBtnActive(btnItalic, Boolean(isEl && curItalic));
    setBtnActive(btnUnderline, Boolean(isEl && curUnderline));
    alignButtons.forEach((b) => setBtnActive(b, Boolean(isEl && b.dataset.align === curAlign)));
  }

  function repaginateAfterStyle() {
    if (typeof window.paginateRenopsSheets === 'function') {
      setTimeout(() => {
        window.paginateRenopsSheets();
        if (typeof measureSheets === 'function') measureSheets();
        if (typeof fit === 'function' && sheets.length) fit();
      }, 20);
    }
  }

  function mutateStyle(mutator, forceScope) {
    flushPendingText();
    const scope = forceScope || getEffectiveScope();
    if (scope === 'element') {
      if (!activeEl || !activeEl.dataset.styleKey) return;
      const key = activeEl.dataset.styleKey;
      const before = cloneObj(docStyles.elements[key] || {});
      const next = cloneObj(before);
      mutator(next);
      if (Object.keys(next).length === 0) delete docStyles.elements[key];
      else docStyles.elements[key] = next;
      const after = cloneObj(docStyles.elements[key] || {});
      if (JSON.stringify(before) !== JSON.stringify(after)) {
        pushHistory({ type: 'style', scope: 'element', key, before, after });
        applyElementStyleProps(key);
        stylesDirty = true;
        syncUnsavedUi();
        repaginateAfterStyle();
      }
    } else {
      const before = cloneObj(docStyles.global || {});
      const next = cloneObj(before);
      mutator(next);
      docStyles.global = next;
      const after = cloneObj(docStyles.global || {});
      if (JSON.stringify(before) !== JSON.stringify(after)) {
        pushHistory({ type: 'style', scope: 'global', key: '', before, after });
        applyGlobalCssVars();
        stylesDirty = true;
        syncUnsavedUi();
        repaginateAfterStyle();
      }
    }
    syncToolbarUi();
  }

  function applyHistoryEntry(entry, direction) {
    if (!entry) return;
    if (entry.type === 'text' && entry.el) {
      const targetNodes = direction === 'undo' ? entry.beforeNodes : entry.afterNodes;
      restoreNodes(entry.el, targetNodes);
      entry.el._rdocLastNodes = cloneNodes(entry.el);
      const secEl = entry.el.closest && entry.el.closest('[data-sec]');
      if (secEl) mark(secEl);
      setActiveEditable(entry.el);
    } else if (entry.type === 'style') {
      const snapshot = cloneObj(direction === 'undo' ? entry.before : entry.after);
      if (entry.scope === 'global') {
        docStyles.global = snapshot;
        applyGlobalCssVars();
      } else if (entry.key) {
        if (Object.keys(snapshot).length === 0) delete docStyles.elements[entry.key];
        else docStyles.elements[entry.key] = snapshot;
        applyElementStyleProps(entry.key);
      }
      stylesDirty = true;
      syncUnsavedUi();
      syncToolbarUi();
      repaginateAfterStyle();
    }
  }

  function doUndo() {
    flushPendingText();
    const entry = undoStack.pop();
    if (!entry) return;
    redoStack.push(entry);
    applyHistoryEntry(entry, 'undo');
    updateHistoryButtons();
  }

  function doRedo() {
    flushPendingText();
    const entry = redoStack.pop();
    if (!entry) return;
    undoStack.push(entry);
    applyHistoryEntry(entry, 'redo');
    updateHistoryButtons();
  }

  function setActiveEditable(el) {
    if (activeEl === el) {
      syncToolbarUi();
      return;
    }
    if (activeEl) activeEl.classList.remove('is-fmt-active');
    activeEl = el || null;
    if (activeEl) activeEl.classList.add('is-fmt-active');
    syncToolbarUi();
  }

  $$('[data-style-key]', app).forEach((el) => {
    if (!el.isContentEditable) return;
    el._rdocLastNodes = cloneNodes(el);
    el.addEventListener('focus', () => setActiveEditable(el));
    el.addEventListener('input', () => {
      const existing = pendingTextMap.get(el);
      const beforeNodes = existing ? existing.beforeNodes : (el._rdocLastNodes || cloneNodes(el));
      if (existing) clearTimeout(existing.timer);
      const timer = setTimeout(() => {
        pendingTextMap.delete(el);
        const afterNodes = cloneNodes(el);
        if (!nodesEqual(beforeNodes, afterNodes)) {
          pushHistory({ type: 'text', el, beforeNodes, afterNodes });
          el._rdocLastNodes = afterNodes;
        }
      }, 350);
      pendingTextMap.set(el, { beforeNodes, timer });
    });
    el.addEventListener('blur', () => flushPendingText(el));
  });

  if (floatingBar) {
    $$('button', floatingBar).forEach((btn) => {
      btn.addEventListener('mousedown', (e) => e.preventDefault());
    });
  }
  if (btnUndo) btnUndo.addEventListener('click', doUndo);
  if (btnRedo) btnRedo.addEventListener('click', doRedo);
  if (btnScope) {
    btnScope.addEventListener('click', () => {
      formatScope = formatScope === 'element' ? 'global' : 'element';
      syncToolbarUi();
    });
  }
  if (fontSelect) {
    fontSelect.addEventListener('change', () => {
      const v = fontSelect.value;
      if (!FONT_STACKS[v]) return;
      mutateStyle((st) => { st.fontFamily = v; });
    });
  }
  function bumpFontSize(delta) {
    const scope = getEffectiveScope();
    const cur = getCurrentFontSizePt(scope);
    const nextPt = Math.max(7, Math.min(20, Math.round((cur + delta) * 2) / 2));
    mutateStyle((st) => { st.fontSizePt = nextPt; }, scope);
  }
  const btnDec = $('#btnRenopsFmtSizeDec');
  const btnInc = $('#btnRenopsFmtSizeInc');
  if (btnDec) btnDec.addEventListener('click', () => bumpFontSize(-0.5));
  if (btnInc) btnInc.addEventListener('click', () => bumpFontSize(0.5));

  function toggleBold() {
    if (getEffectiveScope() !== 'element' || !activeEl) return;
    const cs = window.getComputedStyle(activeEl);
    const p = docStyles.elements[activeEl.dataset.styleKey];
    const curBold = p && p.fontWeight ? p.fontWeight === 'bold' : (parseInt(cs.fontWeight, 10) >= 600);
    mutateStyle((st) => { st.fontWeight = curBold ? 'normal' : 'bold'; }, 'element');
  }
  function toggleItalic() {
    if (getEffectiveScope() !== 'element' || !activeEl) return;
    const cs = window.getComputedStyle(activeEl);
    const p = docStyles.elements[activeEl.dataset.styleKey];
    const curItalic = p && p.fontStyle ? p.fontStyle === 'italic' : (cs.fontStyle === 'italic');
    mutateStyle((st) => { st.fontStyle = curItalic ? 'normal' : 'italic'; }, 'element');
  }
  function toggleUnderline() {
    if (getEffectiveScope() !== 'element' || !activeEl) return;
    const cs = window.getComputedStyle(activeEl);
    const p = docStyles.elements[activeEl.dataset.styleKey];
    const deco = (p && p.textDecoration) || cs.textDecorationLine || cs.textDecoration || '';
    const curU = String(deco).includes('underline');
    mutateStyle((st) => { st.textDecoration = curU ? 'none' : 'underline'; }, 'element');
  }
  if (btnBold) btnBold.addEventListener('click', toggleBold);
  if (btnItalic) btnItalic.addEventListener('click', toggleItalic);
  if (btnUnderline) btnUnderline.addEventListener('click', toggleUnderline);
  alignButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      if (getEffectiveScope() !== 'element' || !activeEl) return;
      mutateStyle((st) => { st.textAlign = btn.dataset.align || 'left'; }, 'element');
    });
  });
  if (lineHeightSelect) {
    lineHeightSelect.addEventListener('change', () => {
      const num = parseFloat(lineHeightSelect.value);
      if (!Number.isFinite(num)) return;
      mutateStyle((st) => { st.lineHeight = Math.max(1, Math.min(2.2, Math.round(num * 100) / 100)); });
    });
  }
  if (btnResetFmt) {
    btnResetFmt.addEventListener('click', () => {
      mutateStyle((st) => { Object.keys(st).forEach((k) => delete st[k]); });
    });
  }

  function setFmtBarCollapsed(collapsed) {
    if (!floatingBar || !expandBtn) return;
    floatingBar.classList.toggle('hidden', collapsed);
    floatingBar.classList.toggle('flex', !collapsed);
    expandBtn.classList.toggle('hidden', !collapsed);
    expandBtn.classList.toggle('inline-flex', collapsed);
    try { sessionStorage.setItem('renops_fmt_bar_collapsed', collapsed ? '1' : '0'); } catch (_) {}
  }
  if (minimizeBtn) minimizeBtn.addEventListener('click', () => setFmtBarCollapsed(true));
  if (expandBtn) expandBtn.addEventListener('click', () => setFmtBarCollapsed(false));
  try {
    if (sessionStorage.getItem('renops_fmt_bar_collapsed') === '1') setFmtBarCollapsed(true);
  } catch (_) {}

  document.addEventListener('keydown', (e) => {
    const target = e.target;
    if (!(target instanceof Element) || !app.contains(target)) return;
    const tag = target.tagName;
    const isEditable = target.isContentEditable && target.hasAttribute('data-style-key');
    if (!isEditable && (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT')) return;
    const mod = e.ctrlKey || e.metaKey;
    if (!mod) return;
    const k = String(e.key || '').toLowerCase();
    if (k === 'z' && !e.shiftKey) {
      e.preventDefault();
      doUndo();
    } else if ((k === 'z' && e.shiftKey) || k === 'y') {
      e.preventDefault();
      doRedo();
    } else if (isEditable && k === 'b') {
      e.preventDefault();
      setActiveEditable(target);
      toggleBold();
    } else if (isEditable && k === 'i') {
      e.preventDefault();
      setActiveEditable(target);
      toggleItalic();
    } else if (isEditable && k === 'u') {
      e.preventDefault();
      setActiveEditable(target);
      toggleUnderline();
    }
  });

  syncToolbarUi();
  updateHistoryButtons();

  // ---- muat pas lebar: layar saja (@media print & exporter PDF memakai zoom 1); 72px kanan untuk lencana/Reset ----
  const paper = $('#renopsPaper');
  const zoomPctEl = $('#renopsZoomPct');
  let sheets = paper ? $$('.page-sheet.renops-smeac', paper) : [];
  let widths = [];
  const measureSheets = () => {
    sheets = paper ? $$('.page-sheet.renops-smeac', paper) : [];
    widths = sheets.map((sh) => {
      const z = sh.style.zoom;
      sh.style.zoom = '1';
      const w = sh.offsetWidth || 794;
      sh.style.zoom = z;
      return w;
    });
  };
  const fit = () => {
    sheets.forEach((sh, i) => { sh.style.zoom = String(Math.min(1, (paper.clientWidth - 72) / widths[i])); });
    if (zoomPctEl && sheets.length && widths[0]) {
      const pct = Math.round(Math.min(1, (paper.clientWidth - 72) / widths[0]) * 100);
      zoomPctEl.textContent = `${Math.max(10, pct)}%`;
    }
  };
  if (sheets.length) {
    measureSheets();
    fit();
    window.addEventListener('resize', fit);
  }

  // Toggle collapse panel Daftar Isi di layar desktop (otomatis hitung ulang skala kertas A4)
  const workspaceEl = $('#renopsWorkspace');
  const btnDesktopTocToggle = $('#btnDesktopTocToggle');
  if (workspaceEl && btnDesktopTocToggle) {
    const applyTocState = (collapsed) => {
      workspaceEl.classList.toggle('is-toc-collapsed', collapsed);
      btnDesktopTocToggle.setAttribute('aria-pressed', collapsed ? 'false' : 'true');
      if (sheets.length) requestAnimationFrame(fit);
    };
    try {
      if (localStorage.getItem('qrsar_renops_toc_collapsed') === '1') {
        applyTocState(true);
      }
    } catch (_) {}
    btnDesktopTocToggle.addEventListener('click', () => {
      const next = !workspaceEl.classList.contains('is-toc-collapsed');
      applyTocState(next);
      try { localStorage.setItem('qrsar_renops_toc_collapsed', next ? '1' : '0'); } catch (_) {}
    });
  }
  if (paper && typeof window.paginateRenopsSheets === 'function') {
    const refreshPages = () => setTimeout(() => {
      window.paginateRenopsSheets();
      measureSheets();
      if (sheets.length) fit();
    }, 20);
    paper.addEventListener('focusout', refreshPages);
    paper.addEventListener('click', (ev) => {
      if (ev.target && ev.target.closest && ev.target.closest('.sec-add, .li-del, .tr-del')) {
        refreshPages();
      }
    });
  }
  window.addEventListener('beforeunload', (ev) => { if (hasUnsaved()) { ev.preventDefault(); ev.returnValue = ''; } });
})();

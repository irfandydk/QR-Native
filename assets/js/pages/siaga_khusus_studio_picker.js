/**
 * QR-SAR - Komponen Bersama Pemilih Dokumentasi Studio (Mode List Hemat Ruang + Ikon Mata Pratinjau)
 * Dipakai di halaman utama Siaga SAR Khusus (modal shift) dan Editor DRAF Dokumen (Bagian D per Tim/Shift).
 */
(function () {
    'use strict';

    const EYE_SVG = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>';

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function normalizeUrl(baseUrl, path) {
        const clean = String(path || '').replace(/^\/+/, '');
        if (!clean) return '';
        if (/^https?:\/\//i.test(clean) || /^data:image\//i.test(clean)) return clean;
        return `${String(baseUrl || '').replace(/\/+$/, '')}/${clean}`;
    }

    function ensureLightbox() {
        let el = document.getElementById('skImagePreviewLightbox');
        if (el) return el;
        el = document.createElement('div');
        el.id = 'skImagePreviewLightbox';
        el.className = 'fixed inset-0 z-[70] hidden items-center justify-center bg-slate-950/80 backdrop-blur-sm p-4 no-print';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-label', 'Pratinjau Gambar Dokumentasi');
        el.innerHTML = `
            <div class="w-full max-w-4xl rounded-2xl border border-slate-700 bg-slate-900 text-white shadow-2xl overflow-hidden flex flex-col max-h-[92vh]">
                <div class="px-4 py-3 border-b border-slate-700/80 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h4 id="skLbTitle" class="text-sm font-bold truncate">Pratinjau Dokumentasi</h4>
                        <p id="skLbSub" class="text-[11px] text-slate-400 truncate"></p>
                    </div>
                    <button type="button" id="skLbCloseBtn" class="text-slate-400 hover:text-white text-2xl leading-none px-1 cursor-pointer" aria-label="Tutup pratinjau">&times;</button>
                </div>
                <div class="p-4 flex-1 overflow-auto flex items-center justify-center bg-slate-950">
                    <img id="skLbImg" src="" alt="Pratinjau dokumentasi" class="max-h-[72vh] max-w-full object-contain rounded-lg">
                </div>
                <div class="px-4 py-3 border-t border-slate-700/80 flex items-center justify-end gap-2 bg-slate-900">
                    <button type="button" id="skLbCloseFooter" class="px-4 py-1.5 rounded-lg border border-slate-600 text-xs font-semibold text-slate-200 hover:bg-slate-800 cursor-pointer">Tutup</button>
                    <button type="button" id="skLbPickBtn" class="hidden px-4 py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-white text-xs font-bold cursor-pointer">Pilih Kolase Ini</button>
                </div>
            </div>
        `;
        document.body.appendChild(el);
        const closeLb = () => {
            el.classList.add('hidden');
            el.classList.remove('flex');
            el.querySelector('#skLbImg').src = '';
        };
        el.querySelector('#skLbCloseBtn').addEventListener('click', closeLb);
        el.querySelector('#skLbCloseFooter').addEventListener('click', closeLb);
        el.addEventListener('click', (e) => { if (e.target === el) closeLb(); });
        el._closeFn = closeLb;
        return el;
    }

    function previewImage({ url, title = 'Pratinjau Dokumentasi', subtitle = '', canPick = false, onPick = null }) {
        const el = ensureLightbox();
        el.querySelector('#skLbTitle').textContent = title || 'Pratinjau Dokumentasi';
        el.querySelector('#skLbSub').textContent = subtitle || '';
        el.querySelector('#skLbImg').src = url || '';
        const pickBtn = el.querySelector('#skLbPickBtn');
        if (canPick && typeof onPick === 'function') {
            pickBtn.classList.remove('hidden');
            pickBtn.onclick = () => {
                el._closeFn();
                onPick();
            };
        } else {
            pickBtn.classList.add('hidden');
            pickBtn.onclick = null;
        }
        el.classList.remove('hidden');
        el.classList.add('flex');
    }

    function ensurePickerModal() {
        let el = document.getElementById('skStudioListModal');
        if (el) return el;
        el = document.createElement('div');
        el.id = 'skStudioListModal';
        el.className = 'fixed inset-0 z-[60] hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-3 sm:p-4 no-print';
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-labelledby', 'skStudioListModalTitle');
        el.innerHTML = `
            <div class="w-full max-w-3xl max-h-[88vh] flex flex-col rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 id="skStudioListModalTitle" class="text-sm sm:text-base font-bold text-slate-900 dark:text-white">Pilih dari Studio Dokumentasi</h3>
                        <p id="skStudioListSubtitle" class="text-[11px] text-slate-500 dark:text-slate-400 truncate"></p>
                    </div>
                    <button type="button" id="skStudioCloseBtn" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-2xl leading-none px-1 cursor-pointer" aria-label="Tutup daftar">&times;</button>
                </div>
                <div class="px-5 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 flex flex-wrap items-center gap-2">
                    <label for="skStudioSearchInput" class="sr-only">Cari dokumentasi</label>
                    <input type="search" id="skStudioSearchInput" placeholder="Cari judul, tanggal, atau nama operasi..." class="flex-1 min-w-[200px] rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs text-slate-900 dark:text-slate-100">
                    <span id="skStudioCountBadge" class="inline-flex items-center px-2.5 py-1 rounded-full bg-indigo-100 text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-300 text-[11px] font-bold">0 gambar</span>
                </div>
                <div id="skStudioListBody" class="flex-1 overflow-y-auto divide-y divide-slate-200 dark:divide-slate-700/80 text-xs"></div>
                <div class="px-5 py-2.5 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/40 flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                    <span>Klik ikon mata untuk melihat gambar penuh sebelum memilih.</span>
                    <button type="button" id="skStudioCloseFooter" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer">Tutup</button>
                </div>
            </div>
        `;
        document.body.appendChild(el);
        const closeModal = () => {
            el.classList.add('hidden');
            el.classList.remove('flex');
        };
        el.querySelector('#skStudioCloseBtn').addEventListener('click', closeModal);
        el.querySelector('#skStudioCloseFooter').addEventListener('click', closeModal);
        el.addEventListener('click', (e) => { if (e.target === el) closeModal(); });
        el._closeFn = closeModal;
        return el;
    }

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const lb = document.getElementById('skImagePreviewLightbox');
        if (lb && !lb.classList.contains('hidden') && lb._closeFn) {
            lb._closeFn();
            return;
        }
        const modal = document.getElementById('skStudioListModal');
        if (modal && !modal.classList.contains('hidden') && modal._closeFn) {
            modal._closeFn();
        }
    });

    async function open({
        baseUrl = '',
        initialItems = [],
        attachedPaths = [],
        titleSubtitle = '',
        onPick = null,
        fetchUrl = '/siaga-khusus/studio-kolase',
        pickLabel = '+ Pilih',
        emptyMessage = 'Belum ada kolase gambar di Studio Dokumentasi.',
        searchPlaceholder = 'Cari judul, tanggal, atau nama operasi...',
        alreadyCheck = null,
    }) {
        const modal = ensurePickerModal();
        const body = modal.querySelector('#skStudioListBody');
        const subEl = modal.querySelector('#skStudioListSubtitle');
        const searchEl = modal.querySelector('#skStudioSearchInput');
        const countEl = modal.querySelector('#skStudioCountBadge');
        const base = String(baseUrl || window.BASE_URL || '').replace(/\/+$/, '');
        const attachedSet = new Set((attachedPaths || []).map((p) => String(p || '').replace(/^\/+/, '')));
        const isAlreadyAttached = (it, rel) => typeof alreadyCheck === 'function' ? Boolean(alreadyCheck(it, rel)) : attachedSet.has(rel);

        subEl.textContent = titleSubtitle || 'Seluruh kolase gambar dari Studio Dokumentasi QR-SAR';
        searchEl.placeholder = searchPlaceholder;
        searchEl.value = '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        let items = Array.isArray(initialItems) ? initialItems.slice() : [];

        const renderRows = () => {
            const q = searchEl.value.trim().toLowerCase();
            const filtered = items.filter((it) => {
                if (!q) return true;
                const hay = [it.judul, it.tanggal_label, it.nama_operasi, it.path].map((v) => String(v || '').toLowerCase()).join(' ');
                return hay.includes(q);
            });
            countEl.textContent = `${filtered.length} / ${items.length} gambar`;
            if (!filtered.length) {
                body.innerHTML = `<div class="p-6 text-center text-slate-400 italic">${items.length ? 'Tidak ada dokumentasi yang cocok dengan pencarian.' : esc(emptyMessage)}</div>`;
                return;
            }
            body.innerHTML = filtered.map((it, idx) => {
                const rel = String(it.path || '').replace(/^\/+/, '');
                const already = isAlreadyAttached(it, rel);
                const sub = [it.tanggal_label, it.nama_operasi].filter(Boolean).join(' • ');
                const missingBadge = it.file_exists === false
                    ? '<span class="ml-1.5 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 text-[10px] font-bold">File hilang</span>'
                    : '';
                return `<div class="sk-studio-row px-4 py-2.5 flex items-center gap-3 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition">
                    <span class="w-6 text-center text-[11px] font-mono text-slate-400 shrink-0">${idx + 1}</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold text-slate-900 dark:text-slate-100 truncate" title="${esc(it.judul || 'Kolase')}">${esc(it.judul || 'Kolase')}${missingBadge}</div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate" title="${esc(sub)}">${esc(sub || rel)}</div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" class="sk-studio-eye inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 cursor-pointer" data-idx="${idx}" title="Lihat pratinjau gambar" aria-label="Lihat pratinjau ${esc(it.judul || 'kolase')}">
                            ${EYE_SVG}
                        </button>
                        ${already
                            ? '<span class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300 text-[11px] font-bold">Terpasang</span>'
                            : `<button type="button" class="sk-studio-pick px-3 py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-white text-[11px] font-bold cursor-pointer" data-idx="${idx}">${esc(pickLabel)}</button>`
                        }
                    </div>
                </div>`;
            }).join('');

            body.querySelectorAll('.sk-studio-eye').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const it = filtered[Number(btn.dataset.idx)];
                    if (!it) return;
                    const rel = String(it.path || '').replace(/^\/+/, '');
                    const already = isAlreadyAttached(it, rel);
                    previewImage({
                        url: normalizeUrl(base, rel),
                        title: it.judul || 'Kolase Dokumentasi',
                        subtitle: [it.tanggal_label, it.nama_operasi].filter(Boolean).join(' • '),
                        canPick: !already && typeof onPick === 'function',
                        onPick: () => {
                            onPick(it);
                            modal._closeFn();
                        },
                    });
                });
            });

            body.querySelectorAll('.sk-studio-pick').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const it = filtered[Number(btn.dataset.idx)];
                    if (!it || typeof onPick !== 'function') return;
                    onPick(it);
                    modal._closeFn();
                });
            });
        };

        searchEl.oninput = renderRows;
        renderRows();

        // Segarkan langsung dari server agar kolase terbaru di Studio selalu tampil
        if (fetchUrl) {
            try {
                const url = `${base}/api/index.php?path=${encodeURIComponent(fetchUrl)}`;
                const res = await fetch(url, { credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                const data = json.data !== undefined ? json.data : json;
                if (res.ok && Array.isArray(data.items)) {
                    items = data.items;
                    renderRows();
                }
            } catch {
                // fallback ke initialItems
            }
        }
    }

    window.SkStudioPicker = {
        open,
        previewImage,
        EYE_SVG,
    };
})();

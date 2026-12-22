/**
 * QR-SAR - Frontend JS Halaman Utama Siaga SAR Khusus
 * Termasuk: Smart Parse Lokal & AI, Lock Posko, Daftar Hadir & Jadwal Otomatis,
 * Matriks Jadwal & Regu, dan Impor Jadwal via AI.
 */
(function () {
    'use strict';

    const dataEl = document.getElementById('skBootstrapData');
    if (!dataEl) return;

    const BOOT = JSON.parse(dataEl.textContent || '{}');
    const BASE = (window.BASE_URL || BOOT.baseUrl || '').replace(/\/+$/, '');
    const IS_ADMIN = Boolean(BOOT.isAdmin);
    const TODAY_DATE = String(BOOT.todayDate || '');
    const CAN_MODIFY_DATE = BOOT.canModifyDate !== false;
    const CAN_DELETE_PUBLISHED = BOOT.canDeletePublishedDoc !== false;
    let currentAttendance = BOOT.dailyAttendance || { groups: [], by_posko: {}, summary: { total_terjadwal: 0, total_hadir: 0, total_tidak_hadir: 0 } };
    let currentWaKehadiran = BOOT.waKehadiran || '';
    let currentMatrix = BOOT.jadwalMatrix || { dates: [], regus: [], cells: {} };
    let pendingImportedSchedule = null;
    const dirtyMatrixCells = new Map();

    function apiUrl(path) {
        const str = String(path || '');
        const qIdx = str.indexOf('?');
        if (qIdx === -1) {
            return `${BASE}/api/index.php?path=${encodeURIComponent(str)}`;
        }
        const route = str.slice(0, qIdx);
        const qs = str.slice(qIdx + 1);
        return `${BASE}/api/index.php?path=${encodeURIComponent(route)}${qs ? '&' + qs : ''}`;
    }

    async function apiFetch(path, options = {}) {
        const headers = Object.assign({}, options.headers || {});
        if (window.CSRF_TOKEN && !headers['X-CSRF-Token']) {
            headers['X-CSRF-Token'] = window.CSRF_TOKEN;
        }
        if (options.json !== undefined) {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(options.json);
            delete options.json;
        }
        const res = await fetch(apiUrl(path), Object.assign({ credentials: 'same-origin' }, options, { headers }));
        const payload = await res.json().catch(() => ({}));
        if (!res.ok) {
            const msg = (payload && (payload.error || payload.message)) || `Permintaan gagal (${res.status})`;
            throw new Error(msg);
        }
        return payload.data !== undefined ? payload.data : payload;
    }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function notify(type, title, text) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: type, title, text: text || '', timer: type === 'success' ? 1800 : undefined, showConfirmButton: type !== 'success' });
        } else {
            alert(title + (text ? '\n' + text : ''));
        }
    }

    function openModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('hidden');
        el.classList.add('flex');
    }

    function closeModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.add('hidden');
        el.classList.remove('flex');
    }

    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => closeModal(btn.dataset.closeModal));
    });
    const ALL_MODAL_IDS = ['skModalPeriode', 'skModalPosko', 'skModalLaporan', 'skModalImportJadwal', 'skModalWaKehadiran', 'skModalWaUnit', 'skModalAddPersonil'];
    ALL_MODAL_IDS.forEach((id) => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('click', (e) => {
                if (e.target === el) closeModal(id);
            });
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            ALL_MODAL_IDS.forEach(closeModal);
        }
    });

    async function copyText(text, label) {
        if (!text) return notify('warning', 'Kosong', 'Tidak ada teks untuk disalin.');
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
            }
            notify('success', 'Tersalin', `${label} berhasil disalin ke clipboard.`);
        } catch {
            notify('error', 'Gagal menyalin', 'Salin manual dari kotak teks.');
        }
    }

    // --- Navigasi Periode & Tanggal ---
    const VALID_SK_TABS = ['laporan', 'wa', 'kehadiran', 'jadwal', 'dokumentasi', 'ringkasan'];
    let currentTab = VALID_SK_TABS.includes(BOOT.activeTab)
        ? BOOT.activeTab
        : 'laporan';
    try {
        const urlTab = (new URL(window.location.href)).searchParams.get('tab') || '';
        if (VALID_SK_TABS.includes(urlTab)) currentTab = urlTab;
    } catch {}

    function getPeriodeBounds(p) {
        const src = p || BOOT.activePeriode || null;
        return {
            min: String(src?.tanggal_mulai || ''),
            max: String(src?.tanggal_selesai || ''),
        };
    }

    function isDateWithinPeriode(tgl, p) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(String(tgl || ''))) return false;
        const { min, max } = getPeriodeBounds(p);
        if (!min || !max) return true;
        return tgl >= min && tgl <= max;
    }

    function clampToPeriodeDate(tgl, p) {
        const { min, max } = getPeriodeBounds(p);
        const s = String(tgl || '');
        if (!min || !max) return s;
        if (!/^\d{4}-\d{2}-\d{2}$/.test(s) || s < min) return min;
        if (s > max) return max;
        return s;
    }

    const perSel = document.getElementById('skPeriodeSelect');
    if (perSel) {
        perSel.addEventListener('change', () => {
            const targetPeriode = (BOOT.periodes || []).find((pr) => Number(pr.id_periode) === Number(perSel.value)) || null;
            const rawD = document.getElementById('skDateInput')?.value || BOOT.selectedDate;
            const d = targetPeriode ? clampToPeriodeDate(rawD, targetPeriode) : rawD;
            const tabQ = currentTab !== 'laporan' ? `&tab=${encodeURIComponent(currentTab)}` : '';
            window.location.href = `${BASE}/siaga_khusus.php?id_periode=${encodeURIComponent(perSel.value)}&tanggal=${encodeURIComponent(d)}${tabQ}`;
        });
    }
    const dateInput = document.getElementById('skDateInput');
    if (dateInput) {
        dateInput.addEventListener('change', () => {
            const pid = BOOT.activePeriode?.id_periode || 0;
            if (!pid) return;
            if (!isDateWithinPeriode(dateInput.value, BOOT.activePeriode)) {
                const { min, max } = getPeriodeBounds(BOOT.activePeriode);
                notify('warning', 'Tanggal di luar periode', `Pilih tanggal antara ${min} s.d. ${max}.`);
                dateInput.value = BOOT.selectedDate;
                return;
            }
            const tabQ = currentTab !== 'laporan' ? `&tab=${encodeURIComponent(currentTab)}` : '';
            window.location.href = `${BASE}/siaga_khusus.php?id_periode=${encodeURIComponent(pid)}&tanggal=${encodeURIComponent(dateInput.value)}${tabQ}`;
        });
    }

    // --- Popover Pengaturan (Periode & Posko) ---
    const settingsMenu = document.getElementById('skSettingsMenu');
    if (settingsMenu) {
        ['btnSkNewPeriode', 'btnSkEditPeriode', 'btnSkManagePosko'].forEach((id) => {
            document.getElementById(id)?.addEventListener('click', () => {
                settingsMenu.open = false;
            });
        });
        document.addEventListener('click', (e) => {
            if (settingsMenu.open && !settingsMenu.contains(e.target)) {
                settingsMenu.open = false;
            }
        });
    }

    // --- Tabs ---
    function activateSkTab(target, syncUrl = true) {
        if (!VALID_SK_TABS.includes(target)) return;
        currentTab = target;
        document.querySelectorAll('.sk-tab-btn').forEach((b) => {
            const active = b.dataset.tabBtn === target;
            b.classList.toggle('is-active', active);
            b.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        document.querySelectorAll('[data-tab-panel]').forEach((p) => {
            p.classList.toggle('hidden', p.dataset.tabPanel !== target);
        });
        if (target === 'jadwal' && typeof renderAllJadwalViews === 'function') {
            renderAllJadwalViews();
        }
        if (syncUrl && window.history && typeof window.history.replaceState === 'function') {
            try {
                const u = new URL(window.location.href);
                if (target === 'laporan') u.searchParams.delete('tab');
                else u.searchParams.set('tab', target);
                window.history.replaceState({}, '', u.toString());
            } catch {}
        }
    }

    document.querySelectorAll('.sk-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => activateSkTab(btn.dataset.tabBtn, true));
    });

    // --- Filter Status Posko (Tab Laporan Shift) ---
    document.querySelectorAll('.sk-posko-filter-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.poskoFilter || 'all';
            document.querySelectorAll('.sk-posko-filter-btn').forEach((b) => {
                const act = b === btn;
                b.className = act
                    ? 'sk-posko-filter-btn px-3 py-1 rounded-full text-xs font-bold bg-slate-900 text-white dark:bg-orange-600 cursor-pointer transition'
                    : 'sk-posko-filter-btn px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer transition';
            });
            document.querySelectorAll('[data-posko-card]').forEach((card) => {
                const hasShift = card.dataset.poskoHasShift === '1';
                const show = mode === 'all' || (mode === 'filled' && hasShift) || (mode === 'empty' && !hasShift);
                card.classList.toggle('hidden', !show);
            });
        });
    });

    // --- Copy WA ---
    document.getElementById('btnSkCopyWaPanel')?.addEventListener('click', () => copyText(BOOT.waGabungan || '', 'WA Gabungan'));
    ['btnSkCopyWaKehadiran', 'btnSkCopyWaKehadiranFromWaTab'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('click', () => copyText(currentWaKehadiran || '', 'WA Rekap Kehadiran'));
    });

    function openWaKehadiranModal() {
        const pre = document.getElementById('skWaKehadiranPre');
        const meta = document.getElementById('skWaKehadiranMeta');
        const sum = currentAttendance.summary || { total_terjadwal: 0, total_hadir: 0 };
        if (pre) pre.textContent = currentWaKehadiran || '';
        if (meta) {
            meta.textContent = `${BOOT.selectedDate || ''} • ${sum.total_hadir || 0} hadir dari ${sum.total_terjadwal || 0} tercatat (tanpa gelar akademik)`;
        }
        openModal('skModalWaKehadiran');
    }
    ['btnSkOpenWaKehadiranModal', 'btnSkOpenWaKehadiranFromWaTab'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('click', openWaKehadiranModal);
    });
    document.querySelectorAll('.sk-btn-copy-unit').forEach((btn) => {
        btn.addEventListener('click', () => {
            const txt = (BOOT.waUnits && BOOT.waUnits[btn.dataset.id]) || '';
            copyText(txt, 'WA Unit');
        });
    });

    let activeWaUnitId = null;
    function openWaUnitModal(lapId) {
        const idStr = String(lapId || '');
        const txt = (BOOT.waUnits && BOOT.waUnits[idStr]) || '';
        const lap = (BOOT.allLaporan || []).find((l) => String(l.id_laporan) === idStr) || null;
        const pk = lap ? (BOOT.poskos || []).find((p) => Number(p.id_posko) === Number(lap.id_posko)) : null;
        const titleEl = document.getElementById('skModalWaUnitTitle');
        const metaEl = document.getElementById('skWaUnitMeta');
        const preEl = document.getElementById('skWaUnitPre');
        activeWaUnitId = idStr;
        if (titleEl) {
            const unitName = pk ? `${toRomanLocal(pk.urutan_wa)}. ${pk.nama_unit_wa}` : 'Laporan WA per Unit';
            titleEl.textContent = unitName;
        }
        if (metaEl) {
            const reguPart = lap ? `${getLaporanReguLabel(lap)} (${lap.waktu_mulai || '08.00'}–${lap.waktu_selesai || '16.00'})` : '';
            metaEl.textContent = [reguPart, BOOT.selectedDate || '', 'Format standar WA siap impor ulang'].filter(Boolean).join(' • ');
        }
        if (preEl) preEl.textContent = txt;
        openModal('skModalWaUnit');
    }
    document.querySelectorAll('.sk-btn-preview-unit').forEach((btn) => {
        btn.addEventListener('click', () => openWaUnitModal(btn.dataset.id));
    });
    document.getElementById('btnSkCopyWaUnitModal')?.addEventListener('click', () => {
        const txt = (activeWaUnitId && BOOT.waUnits && BOOT.waUnits[activeWaUnitId]) || '';
        copyText(txt, 'WA Unit');
    });

    // --- Daftar Hadir Harian ---
    let scheduleRefFilter = 'ALL';
    let attUnitFilter = 'ALL';
    let attSearchQuery = '';
    const attReguFilterByGrup = new Map();
    const addModalSelectedMap = new Map();
    const EYE_SVG = '<svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><circle cx="12" cy="12" r="3"/></svg>';
    const EDIT_SVG = '<svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125L18 8.625"/></svg>';
    const DOWNLOAD_SVG = '<svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>';
    const TRASH_SVG = '<svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>';
    const EDIT_SM_SVG = '<svg class="w-3 h-3 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125L18 8.625"/></svg>';
    const TRASH_SM_SVG = '<svg class="w-3 h-3 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>';
    const SPINNER_SVG = '<svg class="w-3.5 h-3.5 animate-spin shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>';
    const CHECK_SVG = '<svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>';
    const SUCCESS_BTN_CLASSES = ['bg-emerald-600', 'hover:bg-emerald-500', 'text-white', 'border-emerald-600'];

    function resetButtonVisual(btn) {
        if (!btn) return;
        if (btn._skResetTimer) {
            clearTimeout(btn._skResetTimer);
            btn._skResetTimer = null;
        }
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        if (btn.dataset.origClassName !== undefined) {
            btn.className = btn.dataset.origClassName;
            delete btn.dataset.origClassName;
        } else {
            btn.classList.remove(...SUCCESS_BTN_CLASSES);
        }
        if (btn.dataset.origHtml !== undefined) {
            btn.innerHTML = btn.dataset.origHtml;
            delete btn.dataset.origHtml;
        }
    }

    function setButtonLoading(btn, isLoading, loadingText = 'Memproses...') {
        if (!btn) return;
        if (isLoading) {
            if (btn._skResetTimer) {
                clearTimeout(btn._skResetTimer);
                btn._skResetTimer = null;
            }
            if (btn.dataset.origHtml === undefined) {
                btn.dataset.origHtml = btn.innerHTML;
            }
            if (btn.dataset.origClassName === undefined) {
                btn.dataset.origClassName = btn.className;
            } else {
                btn.className = btn.dataset.origClassName;
            }
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            btn.innerHTML = `${SPINNER_SVG}<span>${esc(loadingText)}</span>`;
        } else {
            resetButtonVisual(btn);
        }
    }

    function setButtonSuccess(btn, successText = 'Selesai', autoResetMs = 0) {
        if (!btn) return;
        if (btn._skResetTimer) {
            clearTimeout(btn._skResetTimer);
            btn._skResetTimer = null;
        }
        if (btn.dataset.origHtml === undefined) {
            btn.dataset.origHtml = btn.innerHTML;
        }
        if (btn.dataset.origClassName === undefined) {
            btn.dataset.origClassName = btn.className;
        }
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        const cleanedClass = btn.dataset.origClassName
            .replace(/\b(?:bg|hover:bg|text|border)-(?:violet|amber|orange|indigo|slate|blue|rose|emerald)-\d+(?:\/\d+)?\b/g, '')
            .replace(/\s+/g, ' ')
            .trim();
        btn.className = `${cleanedClass} ${SUCCESS_BTN_CLASSES.join(' ')}`.trim();
        btn.innerHTML = `${CHECK_SVG}<span>${esc(successText)}</span>`;
        if (autoResetMs > 0) {
            btn._skResetTimer = setTimeout(() => resetButtonVisual(btn), autoResetMs);
        }
    }

    function syncBulkDeleteBar() {
        const bar = document.getElementById('skAttBulkBar');
        const cntEl = document.getElementById('skAttBulkCount');
        const selected = Array.from(document.querySelectorAll('.sk-att-sel:checked'));
        if (cntEl) cntEl.textContent = String(selected.length);
        if (bar) bar.classList.toggle('hidden', selected.length === 0);
        document.querySelectorAll('.sk-att-group-card').forEach((card) => {
            const visibleBoxes = Array.from(card.querySelectorAll('.sk-att-row:not(.hidden) .sk-att-sel'));
            const master = card.querySelector('.sk-att-sel-all');
            if (!master) return;
            if (!visibleBoxes.length) {
                master.checked = false;
                master.indeterminate = false;
                return;
            }
            const checkedCount = visibleBoxes.filter((cb) => cb.checked).length;
            master.checked = checkedCount === visibleBoxes.length;
            master.indeterminate = checkedCount > 0 && checkedCount < visibleBoxes.length;
        });
    }

    function applyAttendanceFilters() {
        const q = attSearchQuery.trim().toLowerCase();
        document.querySelectorAll('[data-att-cat-wrap]').forEach((catWrap) => {
            let catVisibleCards = 0;

            catWrap.querySelectorAll('.sk-att-group-card').forEach((card) => {
                const gNo = Number(card.dataset.grupCard || 0);
                const unitMatches = (attUnitFilter === 'ALL' || String(gNo) === attUnitFilter);
                const activeRegu = attReguFilterByGrup.get(gNo) || 'ALL';
                const trs = Array.from(card.querySelectorAll('.sk-att-row'));
                let shown = 0;

                trs.forEach((tr) => {
                    const rn = tr.dataset.reguName || '';
                    const hay = `${tr.dataset.nama || ''} ${rn} ${tr.dataset.peran || ''} ${tr.dataset.subSatuan || ''}`.toLowerCase();
                    const matchRegu = q ? true : (activeRegu === 'ALL' || rn === activeRegu);
                    const matchSearch = !q || hay.includes(q);
                    const vis = matchRegu && matchSearch;
                    tr.classList.toggle('hidden', !vis);
                    if (vis) shown++;
                });

                const countEl = card.querySelector('.sk-att-visible-count');
                if (countEl) {
                    countEl.textContent = shown === trs.length
                        ? `(${trs.length} personil)`
                        : `(Menampilkan ${shown} dari ${trs.length} personil)`;
                }
                card.querySelectorAll('.sk-btn-filter-regu').forEach((pill) => {
                    const isAct = (pill.dataset.reguFilter || 'ALL') === activeRegu && !q;
                    pill.classList.toggle('is-active', isAct);
                    pill.setAttribute('aria-pressed', isAct ? 'true' : 'false');
                });

                const emptyMsg = card.querySelector('.sk-att-empty-row');
                if (emptyMsg) emptyMsg.classList.toggle('hidden', shown > 0);
                const showCard = unitMatches && (!q || shown > 0);
                card.classList.toggle('hidden', !showCard);
                if (showCard) catVisibleCards++;
            });

            catWrap.classList.toggle('hidden', catVisibleCards === 0);
        });

        const unitSel = document.getElementById('skAttUnitFilter');
        if (unitSel && unitSel.value !== attUnitFilter) {
            unitSel.value = attUnitFilter;
        }
        syncBulkDeleteBar();
    }

    async function confirmAction(title, htmlText, confirmLabel = 'Ya, Hapus') {
        if (typeof Swal !== 'undefined') {
            const res = await Swal.fire({
                icon: 'warning',
                title,
                html: htmlText,
                showCancelButton: true,
                confirmButtonText: confirmLabel,
                cancelButtonText: 'Batal',
                confirmButtonColor: '#EF4444',
                reverseButtons: true,
                allowOutsideClick: false,
            });
            return Boolean(res.isConfirmed);
        }
        if (typeof window.confirmAction === 'function') {
            return Boolean(await window.confirmAction(title, String(htmlText || '').replace(/<[^>]+>/g, ''), confirmLabel, true));
        }
        return confirm(title + '\n' + String(htmlText || '').replace(/<[^>]+>/g, ''));
    }

    async function deleteAttendanceItems(items) {
        if (!CAN_MODIFY_DATE) {
            return notify('warning', 'Mode Lihat Saja', 'Akun selain administrator tidak dapat menghapus daftar hadir pada hari yang sudah berlalu.');
        }
        if (!items || !items.length) return;
        const previewNames = items.slice(0, 6).map((x) => `<li><strong>${esc(x.nama)}</strong></li>`).join('');
        const extra = items.length > 6 ? `<li class="italic text-slate-500">...dan ${items.length - 6} personil lainnya</li>` : '';
        const ok = await confirmAction(
            items.length === 1 ? `Hapus ${items[0].nama}?` : `Hapus ${items.length} Personil?`,
            `<div class="text-left text-xs space-y-2"><p>Data akan dihapus dari daftar hadir (dan daftar nama laporan regu pada tanggal ini bila ada). Timeline, alut, potensi &amp; dokumentasi tidak berubah.</p><ul class="list-disc pl-4 space-y-0.5">${previewNames}${extra}</ul></div>`,
            items.length === 1 ? 'Ya, Hapus' : `Ya, Hapus (${items.length})`
        );
        if (!ok) return;
        const bulkDelBtn = document.getElementById('btnSkBulkDeleteAtt');
        setButtonLoading(bulkDelBtn, true, items.length > 1 ? `Menghapus ${items.length} personil...` : 'Menghapus...');
        try {
            const res = await apiFetch('/siaga-khusus/kehadiran/delete', {
                method: 'POST',
                json: { id_periode: BOOT.activePeriode.id_periode, tanggal: BOOT.selectedDate, items },
            });
            currentAttendance = res.kehadiran || currentAttendance;
            currentWaKehadiran = res.wa_kehadiran || currentWaKehadiran;
            if (res.wa_gabungan !== undefined) {
                BOOT.waGabungan = res.wa_gabungan;
                const waPre = document.getElementById('skWaGabunganPre');
                if (waPre) waPre.textContent = res.wa_gabungan;
            }
            renderKehadiran();
            notify('success', 'Berhasil Dihapus', `${res.deleted_count || items.length} entri berhasil dihapus dari daftar hadir.`);
        } catch (err) {
            notify('error', 'Gagal menghapus personil', err.message);
        } finally {
            setButtonLoading(bulkDelBtn, false);
        }
    }

    async function quickAddAttendanceItems(items, opts = {}) {
        if (!CAN_MODIFY_DATE) {
            notify('warning', 'Mode Lihat Saja', 'Akun selain administrator tidak dapat menambah personil pada hari yang sudah berlalu.');
            return false;
        }
        const cleanList = (Array.isArray(items) ? items : []).filter((x) => x && String(x.nama || '').trim() !== '');
        if (!cleanList.length) {
            notify('warning', 'Belum Dipilih', 'Pilih minimal satu personil atau ketik nama terlebih dahulu.');
            return false;
        }
        try {
            const isSingle = cleanList.length === 1;
            const payload = isSingle
                ? Object.assign({
                    id_periode: BOOT.activePeriode.id_periode,
                    tanggal: BOOT.selectedDate,
                }, cleanList[0])
                : {
                    id_periode: BOOT.activePeriode.id_periode,
                    tanggal: BOOT.selectedDate,
                    items: cleanList,
                };
            const res = await apiFetch('/siaga-khusus/kehadiran/add', {
                method: 'POST',
                json: payload,
            });
            currentAttendance = res.kehadiran || currentAttendance;
            currentWaKehadiran = res.wa_kehadiran || currentWaKehadiran;
            const touchedGroups = Array.isArray(res.grup_hadir_nos)
                ? res.grup_hadir_nos.map(Number)
                : [Number(res.grup_hadir_no ?? cleanList[0].grup_hadir_no ?? 0)];
            if (touchedGroups.length > 1 || (attUnitFilter !== 'ALL' && !touchedGroups.includes(Number(attUnitFilter)))) {
                attUnitFilter = 'ALL';
            }
            attSearchQuery = '';
            const searchEl = document.getElementById('skAttSearchInput');
            if (searchEl) searchEl.value = '';
            touchedGroups.forEach((gNo) => attReguFilterByGrup.set(gNo, 'ALL'));
            renderKehadiran();
            if (opts.keepRefOpen) {
                renderScheduleReference(true);
            }
            const addedCount = Number(res.added_count || 1);
            const skippedCount = Array.isArray(res.skipped_duplicates) ? res.skipped_duplicates.length : 0;
            const noteSkip = skippedCount > 0 ? ` (${skippedCount} sudah tercatat dilewati)` : '';
            const msg = isSingle
                ? `${res.added || cleanList[0].nama} berhasil masuk ke daftar hadir.`
                : `${addedCount} personil berhasil ditambahkan ke daftar hadir${noteSkip}.`;
            notify('success', 'Personil Ditambahkan', msg);
            return true;
        } catch (err) {
            notify('error', 'Gagal menambah personil', err.message);
            return false;
        }
    }

    async function quickAddAttendancePerson(payload, opts = {}) {
        return quickAddAttendanceItems([payload], opts);
    }

    function syncRefBulkBar() {
        const refBox = document.getElementById('skScheduleRefContainer');
        if (!refBox) return;
        const bar = document.getElementById('skRefBulkBar');
        const cntEl = document.getElementById('skRefBulkCount');
        const selected = Array.from(refBox.querySelectorAll('.sk-ref-sel:checked'));
        if (cntEl) cntEl.textContent = String(selected.length);
        if (bar) bar.classList.toggle('hidden', selected.length === 0);
        refBox.querySelectorAll('.sk-ref-group-card').forEach((card) => {
            const boxes = Array.from(card.querySelectorAll('.sk-ref-sel'));
            const master = card.querySelector('.sk-ref-sel-all');
            if (!master) return;
            if (!boxes.length) {
                master.checked = false;
                master.indeterminate = false;
                return;
            }
            const checkedCnt = boxes.filter((cb) => cb.checked).length;
            master.checked = checkedCnt === boxes.length;
            master.indeterminate = checkedCnt > 0 && checkedCnt < boxes.length;
        });
    }

    function renderScheduleReference(keepOpen = false) {
        const refBox = document.getElementById('skScheduleRefContainer');
        if (!refBox) return;
        const ref = currentAttendance.schedule_reference || { groups: [], summary: {} };
        const refGroups = ref.groups || [];
        const refSum = ref.summary || { total_seharusnya: 0, sesuai: 0, lintas_satuan: 0, berhalangan: 0, belum_tercatat: 0 };
        if (!refGroups.length) {
            refBox.innerHTML = '';
            return;
        }
        const prevDetails = document.getElementById('skScheduleRefDetails');
        const isOpen = keepOpen || Boolean(prevDetails && prevDetails.open);
        const missingCount = Number(refSum.belum_tercatat || 0) + Number(refSum.berhalangan || 0);

        const filters = [
            { key: 'ALL', label: `Semua (${refSum.total_seharusnya || 0})` },
            { key: 'MISSING', label: `Belum Tercatat / Berhalangan (${missingCount})` },
            { key: 'SESUAI', label: `Sesuai Jadwal (${refSum.sesuai || 0})` },
            { key: 'LINTAS_SATUAN', label: `Lintas Satuan (${refSum.lintas_satuan || 0})` },
        ];
        const filterHtml = filters.map((f) =>
            `<button type="button" data-ref-filter="${f.key}" class="sk-ref-filter-btn skp-filter-pill ${scheduleRefFilter === f.key ? 'is-active' : ''}">${esc(f.label)}</button>`
        ).join('');

        const badgeOf = (st) => {
            if (st === 'SESUAI') return '<span class="skp-badge-sesuai px-1.5 py-0.5 rounded font-bold text-[10px]">Sesuai</span>';
            if (st === 'LINTAS_SATUAN') return '<span class="skp-badge-lintas px-1.5 py-0.5 rounded font-bold text-[10px]">Lintas Satuan</span>';
            if (st === 'BERHALANGAN') return '<span class="skp-badge-pengganti px-1.5 py-0.5 rounded font-bold text-[10px]">Berhalangan</span>';
            return '<span class="skp-badge-belum px-1.5 py-0.5 rounded font-bold text-[10px]">Belum Tercatat</span>';
        };

        const groupCards = refGroups.map((g) => {
            const matched = (g.items || []).filter((it) => {
                if (scheduleRefFilter === 'ALL') return true;
                if (scheduleRefFilter === 'MISSING') return it.check_status === 'BELUM_TERCATAT' || it.check_status === 'BERHALANGAN';
                return it.check_status === scheduleRefFilter;
            });
            if (!matched.length) return '';
            const hasMissingInGroup = CAN_MODIFY_DATE && matched.some((it) => it.check_status === 'BELUM_TERCATAT');
            const rows = matched.map((it) => {
                const isMissing = CAN_MODIFY_DATE && it.check_status === 'BELUM_TERCATAT';
                return `<tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                    <td class="px-2 py-1.5 w-9 text-center">
                        ${isMissing
                            ? `<input type="checkbox" class="skp-check sk-ref-sel" data-grup="${Number(g.grup_hadir_no || 0)}" data-nama="${esc(it.nama)}" data-peran="${esc(it.peran || it.nama_regu || '')}" aria-label="Pilih ${esc(it.nama)}">`
                            : ''}
                    </td>
                    <td class="px-2.5 py-1.5 font-semibold text-slate-800 dark:text-slate-100">${esc(it.nama)}</td>
                    <td class="px-2.5 py-1.5 text-slate-500 dark:text-slate-400">${esc(it.nama_regu || '-')} ${it.kode_tugas && it.kode_tugas !== 'SK' ? `<span class="px-1 py-0.2 rounded bg-slate-200 dark:bg-slate-700 text-[10px] font-mono">${esc(it.kode_tugas)}</span>` : ''}</td>
                    <td class="px-2.5 py-1.5 whitespace-nowrap">${badgeOf(it.check_status)}</td>
                    <td class="px-2.5 py-1.5 text-[10.5px] text-slate-500 dark:text-slate-400">${esc(it.actual_note || '')}</td>
                    <td class="px-2.5 py-1.5 text-right whitespace-nowrap w-20">
                        ${isMissing
                            ? `<button type="button" class="sk-ref-quick-add inline-flex items-center h-6 px-2 rounded-md bg-slate-900 hover:bg-slate-700 dark:bg-orange-600 dark:hover:bg-orange-500 text-white text-[10px] font-bold cursor-pointer transition" data-grup="${Number(g.grup_hadir_no || 0)}" data-nama="${esc(it.nama)}" data-peran="${esc(it.peran || it.nama_regu || '')}">+ Tambah</button>`
                            : ''}
                    </td>
                </tr>`;
            }).join('');
            return `<div class="sk-ref-group-card rounded-lg border border-slate-200 dark:border-slate-700 overflow-hidden bg-white dark:bg-slate-900">
                <div class="bg-slate-100/80 dark:bg-slate-800/70 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <span class="font-bold text-slate-800 dark:text-slate-100">${esc(g.grup_hadir_nama)} <span class="font-normal text-slate-500">(${matched.length})</span></span>
                    ${hasMissingInGroup
                        ? `<label class="inline-flex items-center gap-1.5 font-semibold text-indigo-800 dark:text-indigo-200 cursor-pointer select-none"><input type="checkbox" class="skp-check sk-ref-sel-all"><span>Pilih semua belum tercatat</span></label>`
                        : ''}
                </div>
                <div class="overflow-x-auto"><table class="w-full text-[11px]"><tbody class="divide-y divide-slate-200 dark:divide-slate-700/70">${rows}</tbody></table></div>
            </div>`;
        }).filter(Boolean).join('');

        refBox.innerHTML = `<details id="skScheduleRefDetails" class="rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/40 dark:bg-indigo-950/20 overflow-hidden"${isOpen ? ' open' : ''}>
            <summary class="px-3.5 py-2.5 cursor-pointer select-none flex flex-wrap items-center justify-between gap-2 text-xs font-bold text-indigo-900 dark:text-indigo-200">
                <span>Acuan Jadwal &mdash; Petugas yang Seharusnya Bertugas Hari Ini (${refSum.total_seharusnya || 0} personil)</span>
                <span class="text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">Sesuai: ${refSum.sesuai || 0} &bull; Lintas: ${refSum.lintas_satuan || 0} &bull; Belum/Berhalangan: ${missingCount}</span>
            </summary>
            <div class="px-3.5 pb-3.5 pt-2 border-t border-indigo-200/70 dark:border-indigo-500/20 space-y-2.5">
                <div class="flex flex-wrap items-center gap-1.5">${filterHtml}</div>
                <div id="skRefBulkBar" class="hidden rounded-lg border border-indigo-300 dark:border-indigo-500/40 bg-white dark:bg-slate-900 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs" role="status">
                    <span class="font-bold text-indigo-900 dark:text-indigo-200"><span id="skRefBulkCount" class="skp-num font-mono">0</span> personil belum tercatat dipilih</span>
                    <div class="flex items-center gap-2">
                        <button type="button" id="btnSkRefBulkClear" class="h-7 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer transition hover:bg-slate-100 dark:hover:bg-slate-700">Batal</button>
                        <button type="button" id="btnSkRefBulkAdd" class="inline-flex items-center gap-1 h-7 px-3 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer transition">+ Tambahkan Terpilih</button>
                    </div>
                </div>
                ${groupCards || '<p class="text-[11px] italic text-slate-500 dark:text-slate-400">Tidak ada personil pada filter ini.</p>'}
            </div>
        </details>`;

        refBox.querySelectorAll('.sk-ref-filter-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                scheduleRefFilter = btn.dataset.refFilter || 'ALL';
                renderScheduleReference(true);
            });
        });
        refBox.querySelectorAll('.sk-ref-quick-add').forEach((btn) => {
            btn.addEventListener('click', () => {
                btn.disabled = true;
                const origTxt = btn.textContent;
                btn.textContent = '...';
                quickAddAttendancePerson({
                    grup_hadir_no: Number(btn.dataset.grup || 0),
                    nama: btn.dataset.nama || '',
                    peran: btn.dataset.peran || '',
                    status: 'HADIR',
                }, { keepRefOpen: true }).finally(() => {
                    btn.disabled = false;
                    btn.textContent = origTxt;
                });
            });
        });
        refBox.querySelectorAll('.sk-ref-sel').forEach((cb) => {
            cb.addEventListener('change', syncRefBulkBar);
        });
        refBox.querySelectorAll('.sk-ref-sel-all').forEach((master) => {
            master.addEventListener('change', () => {
                const card = master.closest('.sk-ref-group-card');
                if (!card) return;
                card.querySelectorAll('.sk-ref-sel').forEach((cb) => { cb.checked = master.checked; });
                syncRefBulkBar();
            });
        });
        refBox.querySelector('#btnSkRefBulkClear')?.addEventListener('click', () => {
            refBox.querySelectorAll('.sk-ref-sel, .sk-ref-sel-all').forEach((cb) => {
                cb.checked = false;
                cb.indeterminate = false;
            });
            syncRefBulkBar();
        });
        refBox.querySelector('#btnSkRefBulkAdd')?.addEventListener('click', (e) => {
            const btn = e.currentTarget;
            const items = Array.from(refBox.querySelectorAll('.sk-ref-sel:checked')).map((cb) => ({
                grup_hadir_no: Number(cb.dataset.grup || 0),
                nama: cb.dataset.nama || '',
                peran: cb.dataset.peran || '',
                status: 'HADIR',
            }));
            if (!items.length) return;
            setButtonLoading(btn, true, `Menambahkan ${items.length} personil...`);
            quickAddAttendanceItems(items, { keepRefOpen: true }).finally(() => {
                setButtonLoading(btn, false);
            });
        });
        syncRefBulkBar();
    }

    document.getElementById('btnSkJumpScheduleRef')?.addEventListener('click', () => {
        scheduleRefFilter = 'MISSING';
        renderScheduleReference(true);
        const det = document.getElementById('skScheduleRefDetails');
        if (det) {
            det.open = true;
            det.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    function renderKehadiran() {
        const box = document.getElementById('skKehadiranContainer');
        const unitSel = document.getElementById('skAttUnitFilter');
        const pre = document.getElementById('skWaKehadiranPre');
        const sum = currentAttendance.summary || { total_terjadwal: 0, total_hadir: 0, total_tidak_hadir: 0 };
        const elTot = document.getElementById('skAttTotal');
        const elHad = document.getElementById('skAttHadir');
        const elAbs = document.getElementById('skAttAbsen');
        const elTabHad = document.getElementById('skTabHadCount');
        const elSrc = document.getElementById('skAttSourceBadge');
        const elAudit = document.getElementById('skAttAuditWrap');
        const elSesuai = document.getElementById('skAttSesuai');
        const elPeng = document.getElementById('skAttPengganti');
        const elBelum = document.getElementById('skAttBelum');
        if (elTot) elTot.textContent = String(sum.total_terjadwal || 0);
        if (elHad) elHad.textContent = String(sum.total_hadir || 0);
        if (elAbs) elAbs.textContent = String(sum.total_tidak_hadir || 0);
        if (elTabHad) elTabHad.textContent = `${sum.total_hadir || 0}/${sum.total_terjadwal || 0}`;
        const elTopHad = document.getElementById('skTopBarHadirCount');
        const elWaHad = document.getElementById('skWaTabHadirCount');
        const elWaTot = document.getElementById('skWaTabTotalCount');
        if (elTopHad) elTopHad.textContent = String(sum.total_hadir || 0);
        if (elWaHad) elWaHad.textContent = String(sum.total_hadir || 0);
        if (elWaTot) elWaTot.textContent = String(sum.total_terjadwal || 0);
        if (elSrc) {
            elSrc.textContent = currentAttendance.source_mode === 'laporan'
                ? 'Sumber: Laporan Regu'
                : (currentAttendance.source_mode === 'jadwal' ? 'Sumber: Jadwal Piket' : 'Sumber: Kosong');
        }
        if (elAudit) {
            const hasSched = Number(sum.total_jadwal_seharusnya || 0) > 0;
            elAudit.classList.toggle('hidden', !hasSched);
            elAudit.classList.toggle('inline-flex', hasSched);
        }
        if (elSesuai) elSesuai.textContent = String(sum.total_sesuai_jadwal || 0);
        if (elPeng) elPeng.textContent = String(sum.total_pengganti || 0);
        if (elBelum) elBelum.textContent = String(sum.total_belum_tercatat || 0);
        if (pre) pre.textContent = currentWaKehadiran || '';
        renderScheduleReference(false);
        if (!box) return;

        const groups = currentAttendance.groups || [];
        if (!groups.length) {
            if (unitSel) unitSel.innerHTML = '<option value="ALL">Semua Satuan / Pos (0)</option>';
            box.innerHTML = `<div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 p-6 text-center text-slate-500 dark:text-slate-400">
                Belum ada jadwal atau daftar petugas untuk tanggal <strong>${esc(BOOT.selectedDate)}</strong>. Gunakan <strong>Tambah Personil</strong>, <strong>Jadwal &amp; Regu</strong>, <strong>Smart Analis Jadwal</strong>, atau input laporan regu posko.
            </div>`;
            syncBulkDeleteBar();
            return;
        }

        const inferCategory = (g) => {
            if (g.kategori) return String(g.kategori).toUpperCase();
            const no = Number(g.grup_hadir_no || 0);
            const nm = String(g.grup_hadir_nama || '').toLowerCase();
            if (no === 0) return 'KANTOR';
            if (nm.includes('unit siaga') || /\buss\b/i.test(nm)) return 'UNIT';
            if (/\bpos\s+sar\b|\bpos\b/i.test(nm)) return 'POS';
            if (no === 1 || no === 2 || nm.includes('kantor') || nm.includes('kpp') || nm.includes('pacitan')) return 'KANTOR';
            return no === 7 ? 'UNIT' : 'POS';
        };

        const catDefs = [
            { key: 'KANTOR', label: 'I. Kantor SAR', badge: 'bg-sky-100 text-sky-800 dark:bg-sky-500/20 dark:text-sky-300' },
            { key: 'POS', label: 'II. Pos SAR', badge: 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300' },
            { key: 'UNIT', label: 'III. Unit Siaga SAR', badge: 'bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-300' },
        ];

        const totalAllPers = groups.reduce((acc, g) => acc + (g.items || []).length, 0);
        if (unitSel) {
            const validVals = new Set(['ALL']);
            const optsHtml = [`<option value="ALL">Semua Satuan / Pos (${totalAllPers})</option>`];
            groups.forEach((g) => {
                const gNo = Number(g.grup_hadir_no || 0);
                const val = String(gNo);
                validVals.add(val);
                const label = gNo === 0
                    ? 'Pengawas, Humas & Pilot Drone'
                    : String(g.grup_hadir_nama || `Satuan #${gNo}`);
                const cnt = (g.items || []).length;
                optsHtml.push(`<option value="${val}">${esc(label)} (${cnt})</option>`);
            });
            if (!validVals.has(attUnitFilter)) {
                attUnitFilter = 'ALL';
            }
            unitSel.innerHTML = optsHtml.join('');
            unitSel.value = attUnitFilter;
        }

        const jadwalBadge = (it) => {
            const st = String(it.jadwal_status || 'TANPA_JADWAL').toUpperCase();
            const note = String(it.jadwal_note || '');
            if (st === 'SESUAI_JADWAL') {
                return `<span class="skp-badge-sesuai inline-flex items-center px-1.5 py-0.5 rounded font-bold text-[10px]" title="${esc(note)}">Sesuai Jadwal</span>`;
            }
            if (st === 'LINTAS_SATUAN') {
                return `<span class="skp-badge-lintas inline-flex items-center px-1.5 py-0.5 rounded font-bold text-[10px]" title="${esc(note)}">Lintas Satuan</span>`;
            }
            if (st === 'PENGGANTI') {
                return `<span class="skp-badge-pengganti inline-flex items-center px-1.5 py-0.5 rounded font-bold text-[10px]" title="${esc(note)}">Pengganti</span>`;
            }
            return '';
        };

        const renderGroupCard = (g, displayNo) => {
            const gNo = Number(g.grup_hadir_no || 0);
            const items = g.items || [];
            const reguCounts = new Map();
            items.forEach((i) => {
                const rn = String(i.nama_regu || '').trim();
                if (rn) reguCounts.set(rn, (reguCounts.get(rn) || 0) + 1);
            });
            const reguList = Array.from(reguCounts.keys());

            // Inisialisasi filter default agar tabel besar tidak memanjang ke bawah saat dibuka pertama kali
            if (reguList.length > 1) {
                const prev = attReguFilterByGrup.get(gNo);
                if (!prev || (prev !== 'ALL' && !reguCounts.has(prev))) {
                    attReguFilterByGrup.set(gNo, items.length > 12 ? reguList[0] : 'ALL');
                }
            } else {
                attReguFilterByGrup.set(gNo, 'ALL');
            }

            const rows = items.map((it, idx) => {
                const jNote = String(it.jadwal_note || '');
                const subLine = [
                    (it.jadwal_status === 'LINTAS_SATUAN' || it.jadwal_status === 'PENGGANTI') ? jNote : '',
                    it.sub_satuan || '',
                ].filter(Boolean).join(' • ');
                return `<tr class="sk-att-row hover:bg-slate-50/80 dark:hover:bg-slate-800/40"
                    data-grup="${gNo}"
                    data-regu-id="${it.id_regu || ''}"
                    data-regu-name="${esc(it.nama_regu || '')}"
                    data-peran="${esc(it.peran || '')}"
                    data-sub-satuan="${esc(it.sub_satuan || '')}"
                    data-from-manual="${it.from_manual ? '1' : '0'}"
                    data-raw-nama-db="${esc(it.raw_nama_db || '')}"
                    data-nama="${esc(it.nama)}">
                    <td class="px-2 py-1.5 text-center w-9">
                        ${CAN_MODIFY_DATE ? `<input type="checkbox" class="skp-check sk-att-sel" aria-label="Pilih ${esc(it.nama)}">` : ''}
                    </td>
                    <td class="px-2.5 py-1.5">
                        <div class="font-semibold text-slate-900 dark:text-slate-100 leading-snug">${idx + 1}. ${esc(it.nama)}</div>
                        ${it.peran ? `<div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">${esc(it.peran)}</div>` : ''}
                    </td>
                    <td class="px-2.5 py-1.5 text-slate-600 dark:text-slate-300">
                        <div class="flex flex-wrap items-center gap-1">
                            <span class="font-medium">${esc(it.nama_regu || '-')}</span>
                            ${it.kode_tugas && it.kode_tugas !== 'SK' ? `<span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 dark:bg-sky-500/20 dark:text-sky-300 font-bold text-[10px]">${esc(it.kode_tugas)}</span>` : ''}
                            ${jadwalBadge(it)}
                        </div>
                        ${subLine ? `<div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 leading-snug">${esc(subLine)}</div>` : ''}
                    </td>
                    <td class="px-2 py-1.5 w-36">
                        <select class="sk-att-status w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 text-[11px] font-semibold${CAN_MODIFY_DATE ? '' : ' opacity-70 cursor-not-allowed'}"${CAN_MODIFY_DATE ? '' : ' disabled'}>
                            ${['HADIR', 'SAKIT', 'CUTI', 'IZIN', 'DINAS_LUAR', 'TIDAK_HADIR'].map((st) => `<option value="${st}" ${it.status === st ? 'selected' : ''}>${st === 'HADIR' ? 'HADIR' : st.replace('_', ' ')}</option>`).join('')}
                        </select>
                    </td>
                    <td class="px-2 py-1.5 w-44">
                        <input type="text" class="sk-att-ket w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 text-[11px]${CAN_MODIFY_DATE ? '' : ' opacity-70 cursor-not-allowed'}" placeholder="mis. sakit, Cuti..." value="${esc(it.keterangan || '')}"${CAN_MODIFY_DATE ? '' : ' disabled'}>
                    </td>
                    <td class="px-2 py-1.5 text-center w-11">
                        ${CAN_MODIFY_DATE ? `<button type="button" class="sk-att-del-one inline-flex items-center justify-center w-7 h-7 rounded-lg text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 cursor-pointer transition" title="Hapus ${esc(it.nama)}" aria-label="Hapus ${esc(it.nama)}">${TRASH_SVG}</button>` : ''}
                    </td>
                </tr>`;
            }).join('');

            const reguFilterPills = reguList.length > 1
                ? `<div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter regu">
                    <button type="button" class="sk-btn-filter-regu skp-filter-pill" data-grup="${gNo}" data-regu-filter="ALL">Semua (${items.length})</button>
                    ${reguList.map((rn) => `<button type="button" class="sk-btn-filter-regu skp-filter-pill" data-grup="${gNo}" data-regu-filter="${esc(rn)}">${esc(rn)} (${reguCounts.get(rn)})</button>`).join('')}
                </div>`
                : '';

            const titleText = gNo === 0
                ? 'Pengawas, Humas &amp; Pilot Drone'
                : `${displayNo}. ${esc(g.grup_hadir_nama)}`;

            return `<div class="sk-att-group-card rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden bg-white dark:bg-slate-900" data-grup-card="${gNo}">
                <div class="bg-slate-100/90 dark:bg-slate-800 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-700">
                    <div class="flex flex-wrap items-center gap-2 font-bold text-slate-800 dark:text-slate-100">
                        <span>${titleText}</span>
                        <span class="sk-att-visible-count text-[10.5px] font-normal text-slate-500 dark:text-slate-400">(${items.length} personil)</span>
                    </div>
                    ${reguFilterPills}
                </div>
                <div class="skp-att-scroll">
                    <table class="skp-att-table w-full text-[11px]">
                        <thead class="text-slate-600 dark:text-slate-400">
                            <tr>
                                <th class="px-2 py-2 w-9 text-center">
                                    ${CAN_MODIFY_DATE ? '<input type="checkbox" class="skp-check sk-att-sel-all" title="Pilih semua baris yang sedang tampil" aria-label="Pilih semua baris tampil">' : ''}
                                </th>
                                <th class="px-2.5 py-2 text-left">Nama Personil</th>
                                <th class="px-2.5 py-2 text-left">Regu / Pos</th>
                                <th class="px-2 py-2 text-left w-36">Status</th>
                                <th class="px-2 py-2 text-left w-44">Keterangan</th>
                                <th class="px-2 py-2 w-11 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-700/70">
                            ${rows}
                            <tr class="sk-att-empty-row hidden"><td colspan="6" class="px-4 py-5 text-center italic text-slate-400">Tidak ada personil yang cocok dengan filter ini.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>`;
        };

        box.innerHTML = catDefs.map((cat) => {
            const catGroups = groups.filter((g) => inferCategory(g) === cat.key);
            if (!catGroups.length) return '';
            const totalPers = catGroups.reduce((acc, g) => acc + (g.items || []).length, 0);
            let subNo = 0;
            const cardsHtml = catGroups.map((g) => renderGroupCard(g, Number(g.grup_hadir_no || 0) === 0 ? 0 : ++subNo)).join('');
            return `<div class="space-y-2.5" data-att-cat-wrap="${cat.key}">
                <div class="flex items-center gap-2 pt-1">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold uppercase tracking-wide ${cat.badge}">${esc(cat.label)}</span>
                    <span class="text-[11px] text-slate-500 dark:text-slate-400">${totalPers} personil</span>
                </div>
                ${cardsHtml}
            </div>`;
        }).filter(Boolean).join('');

        // Filter Regu: hanya menampilkan/menyembunyikan baris, TIDAK memutasi centang WA!
        box.querySelectorAll('.sk-btn-filter-regu').forEach((btn) => {
            btn.addEventListener('click', () => {
                const gNo = Number(btn.dataset.grup || 0);
                const rf = btn.dataset.reguFilter || 'ALL';
                attReguFilterByGrup.set(gNo, rf);
                attSearchQuery = '';
                const sEl = document.getElementById('skAttSearchInput');
                if (sEl) sEl.value = '';
                applyAttendanceFilters();
            });
        });

        // Bulk Select All (hanya baris terlihat)
        box.querySelectorAll('.sk-att-sel-all').forEach((master) => {
            master.addEventListener('change', () => {
                const card = master.closest('.sk-att-group-card');
                if (!card) return;
                card.querySelectorAll('.sk-att-row:not(.hidden) .sk-att-sel').forEach((cb) => {
                    cb.checked = master.checked;
                });
                syncBulkDeleteBar();
            });
        });

        box.querySelectorAll('.sk-att-sel').forEach((cb) => {
            cb.addEventListener('change', syncBulkDeleteBar);
        });

        // Single Delete per baris
        box.querySelectorAll('.sk-att-del-one').forEach((btn) => {
            btn.addEventListener('click', () => {
                const tr = btn.closest('.sk-att-row');
                if (!tr) return;
                deleteAttendanceItems([{
                    grup_hadir_no: Number(tr.dataset.grup || 0),
                    nama: tr.dataset.nama || '',
                    raw_nama_db: tr.dataset.rawNamaDb || '',
                }]);
            });
        });

        applyAttendanceFilters();
    }
    renderKehadiran();

    document.getElementById('skAttUnitFilter')?.addEventListener('change', (e) => {
        attUnitFilter = e.currentTarget.value || 'ALL';
        applyAttendanceFilters();
    });

    document.getElementById('skAttSearchInput')?.addEventListener('input', (e) => {
        attSearchQuery = e.currentTarget.value || '';
        applyAttendanceFilters();
    });

    document.getElementById('btnSkBulkClearAtt')?.addEventListener('click', () => {
        document.querySelectorAll('.sk-att-sel, .sk-att-sel-all').forEach((cb) => {
            cb.checked = false;
            cb.indeterminate = false;
        });
        syncBulkDeleteBar();
    });

    document.getElementById('btnSkBulkDeleteAtt')?.addEventListener('click', () => {
        const items = Array.from(document.querySelectorAll('.sk-att-sel:checked')).map((cb) => {
            const tr = cb.closest('.sk-att-row');
            return tr ? {
                grup_hadir_no: Number(tr.dataset.grup || 0),
                nama: tr.dataset.nama || '',
                raw_nama_db: tr.dataset.rawNamaDb || '',
            } : null;
        }).filter(Boolean);
        deleteAttendanceItems(items);
    });

    // --- Modal Tambah Personil Daftar Hadir (Multiple Checklist + Manual) ---
    function syncAddModalSelectionUi() {
        const totalSel = addModalSelectedMap.size;
        const cntEl = document.getElementById('skAddAttSelCount');
        const crossWrap = document.getElementById('skAddAttCrossSummary');
        const crossText = document.getElementById('skAddAttCrossSummaryText');
        const submitBtn = document.getElementById('btnSkSubmitAddPersonil');
        const selectAll = document.getElementById('skAddAttSelectAll');
        const chipsBox = document.getElementById('skAddAttQuickChips');

        if (cntEl) cntEl.textContent = `${totalSel} dipilih`;
        if (crossWrap && crossText) {
            crossWrap.classList.toggle('hidden', totalSel === 0);
            crossText.textContent = `${totalSel} personil dari jadwal siap ditambahkan.`;
        }
        if (submitBtn) {
            submitBtn.textContent = totalSel > 1
                ? `Tambahkan ${totalSel} Personil`
                : 'Tambahkan ke Daftar Hadir';
        }
        if (selectAll && chipsBox) {
            const cbs = Array.from(chipsBox.querySelectorAll('.sk-add-sched-cb'));
            if (!cbs.length) {
                selectAll.checked = false;
                selectAll.indeterminate = false;
            } else {
                const checkedHere = cbs.filter((cb) => cb.checked).length;
                selectAll.checked = checkedHere === cbs.length;
                selectAll.indeterminate = checkedHere > 0 && checkedHere < cbs.length;
            }
        }
    }

    function syncAddPersonilModalHints() {
        const grupSel = document.getElementById('skAddAttGrup');
        const peranInp = document.getElementById('skAddAttPeran');
        const wrap = document.getElementById('skAddAttQuickChipsWrap');
        const chipsBox = document.getElementById('skAddAttQuickChips');
        const gNo = Number(grupSel?.value || 0);
        if (peranInp) {
            peranInp.placeholder = gNo === 0
                ? 'Pengawas / Humas / Pilot Drone'
                : 'Regu Hotel / Tambahan (opsional)';
        }
        if (!wrap || !chipsBox) return;
        const refGroups = (currentAttendance.schedule_reference && currentAttendance.schedule_reference.groups) || [];
        const matchG = refGroups.find((g) => Number(g.grup_hadir_no || 0) === gNo);
        const missing = matchG
            ? (matchG.items || []).filter((it) => it.check_status === 'BELUM_TERCATAT')
            : [];
        if (!missing.length && addModalSelectedMap.size === 0) {
            wrap.classList.add('hidden');
            chipsBox.innerHTML = '';
            syncAddModalSelectionUi();
            return;
        }
        wrap.classList.remove('hidden');
        if (!missing.length) {
            chipsBox.innerHTML = '<div class="px-3 py-2.5 text-[11px] italic text-slate-500 dark:text-slate-400">Semua personil terjadwal di grup ini sudah tercatat.</div>';
            syncAddModalSelectionUi();
            return;
        }
        chipsBox.innerHTML = missing.map((it) => {
            const key = `${gNo}|${String(it.nama || '').toLowerCase()}`;
            const checked = addModalSelectedMap.has(key);
            const meta = [it.nama_regu || '', it.peran || ''].filter(Boolean).join(' • ');
            return `<label class="flex items-center gap-2.5 px-3 py-2 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/10 cursor-pointer select-none">
                <input type="checkbox" class="skp-check sk-add-sched-cb shrink-0" data-key="${esc(key)}" data-grup="${gNo}" data-nama="${esc(it.nama)}" data-peran="${esc(it.peran || it.nama_regu || '')}" ${checked ? 'checked' : ''}>
                <span class="min-w-0 flex-1">
                    <span class="block text-xs font-semibold text-slate-900 dark:text-slate-100 truncate">${esc(it.nama)}</span>
                    ${meta ? `<span class="block text-[10.5px] text-slate-500 dark:text-slate-400 truncate">${esc(meta)}</span>` : ''}
                </span>
            </label>`;
        }).join('');
        chipsBox.querySelectorAll('.sk-add-sched-cb').forEach((cb) => {
            cb.addEventListener('change', () => {
                const key = cb.dataset.key || '';
                if (cb.checked) {
                    addModalSelectedMap.set(key, {
                        grup_hadir_no: Number(cb.dataset.grup || 0),
                        nama: cb.dataset.nama || '',
                        peran: cb.dataset.peran || '',
                    });
                } else {
                    addModalSelectedMap.delete(key);
                }
                syncAddModalSelectionUi();
            });
        });
        syncAddModalSelectionUi();
    }

    function openAddPersonilModal() {
        const grupSel = document.getElementById('skAddAttGrup');
        const dl = document.getElementById('skAddAttRosterDatalist');
        if (dl) {
            const seenNames = new Set();
            const opts = [];
            ((currentMatrix && currentMatrix.regus) || []).forEach((r) => {
                (r.anggota || []).forEach((a) => {
                    const nm = String(a.nama || '').trim();
                    if (nm && !seenNames.has(nm.toLowerCase())) {
                        seenNames.add(nm.toLowerCase());
                        opts.push(`<option value="${esc(nm)}"></option>`);
                    }
                });
            });
            dl.innerHTML = opts.join('');
        }
        addModalSelectedMap.clear();
        document.getElementById('skFormAddPersonil')?.reset();
        if (grupSel) {
            grupSel.value = (attUnitFilter !== 'ALL' && /^\d+$/.test(attUnitFilter)) ? attUnitFilter : '0';
        }
        syncAddPersonilModalHints();
        openModal('skModalAddPersonil');
    }

    document.getElementById('btnSkAddPersonil')?.addEventListener('click', openAddPersonilModal);
    document.getElementById('skAddAttGrup')?.addEventListener('change', syncAddPersonilModalHints);
    document.getElementById('skAddAttSelectAll')?.addEventListener('change', (e) => {
        const checked = Boolean(e.currentTarget.checked);
        document.querySelectorAll('#skAddAttQuickChips .sk-add-sched-cb').forEach((cb) => {
            cb.checked = checked;
            const key = cb.dataset.key || '';
            if (checked) {
                addModalSelectedMap.set(key, {
                    grup_hadir_no: Number(cb.dataset.grup || 0),
                    nama: cb.dataset.nama || '',
                    peran: cb.dataset.peran || '',
                });
            } else {
                addModalSelectedMap.delete(key);
            }
        });
        syncAddModalSelectionUi();
    });
    document.getElementById('btnSkAddClearChecked')?.addEventListener('click', () => {
        addModalSelectedMap.clear();
        document.querySelectorAll('#skAddAttQuickChips .sk-add-sched-cb').forEach((cb) => { cb.checked = false; });
        syncAddModalSelectionUi();
    });
    document.getElementById('skFormAddPersonil')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const status = document.getElementById('skAddAttStatus')?.value || 'HADIR';
        const keterangan = (document.getElementById('skAddAttKet')?.value || '').trim();
        const manualNama = (document.getElementById('skAddAttNama')?.value || '').trim();
        const manualPeran = (document.getElementById('skAddAttPeran')?.value || '').trim();
        const manualGrup = Number(document.getElementById('skAddAttGrup')?.value || 0);

        const items = Array.from(addModalSelectedMap.values()).map((it) => ({
            grup_hadir_no: it.grup_hadir_no,
            nama: it.nama,
            peran: it.peran,
            status,
            keterangan,
        }));
        if (manualNama !== '') {
            const manualKey = `${manualGrup}|${manualNama.toLowerCase()}`;
            if (!addModalSelectedMap.has(manualKey)) {
                items.push({
                    grup_hadir_no: manualGrup,
                    nama: manualNama,
                    peran: manualPeran,
                    status,
                    keterangan,
                });
            }
        }
        if (!items.length) {
            notify('warning', 'Belum Dipilih', 'Centang minimal satu personil jadwal atau ketik nama manual.');
            return;
        }

        const btn = document.getElementById('btnSkSubmitAddPersonil');
        const cancelBtn = document.getElementById('btnSkCancelAddPersonil');
        const banner = document.getElementById('skAddAttLoadingBanner');
        const bannerTxt = document.getElementById('skAddAttLoadingText');
        const loadingLabel = items.length > 1 ? `Menambahkan ${items.length} personil...` : 'Menambahkan personil...';
        setButtonLoading(btn, true, loadingLabel);
        if (cancelBtn) cancelBtn.disabled = true;
        if (banner) {
            if (bannerTxt) bannerTxt.textContent = `Sedang ${loadingLabel.toLowerCase()} mohon tunggu.`;
            banner.classList.remove('hidden');
        }
        try {
            const ok = await quickAddAttendanceItems(items);
            if (ok) {
                addModalSelectedMap.clear();
                closeModal('skModalAddPersonil');
            }
        } finally {
            setButtonLoading(btn, false);
            if (cancelBtn) cancelBtn.disabled = false;
            if (banner) banner.classList.add('hidden');
            syncAddModalSelectionUi();
        }
    });

    document.getElementById('btnSkSaveKehadiran')?.addEventListener('click', async () => {
        if (!CAN_MODIFY_DATE) {
            return notify('warning', 'Mode Lihat Saja', 'Akun selain administrator tidak dapat mengubah daftar hadir pada hari yang sudah berlalu.');
        }
        const items = Array.from(document.querySelectorAll('.sk-att-row')).map((tr) => ({
            grup_hadir_no: Number(tr.dataset.grup || 1),
            id_regu: tr.dataset.reguId ? Number(tr.dataset.reguId) : null,
            nama: tr.dataset.nama,
            raw_nama_db: tr.dataset.rawNamaDb || '',
            from_manual: tr.dataset.fromManual === '1',
            preserve_group: true,
            status: tr.querySelector('.sk-att-status').value,
            keterangan: tr.querySelector('.sk-att-ket').value.trim(),
            is_included: true,
        }));
        if (!items.length) return notify('warning', 'Kosong', 'Belum ada daftar personil untuk disimpan.');
        const saveBtn = document.getElementById('btnSkSaveKehadiran');
        setButtonLoading(saveBtn, true, 'Menyimpan kehadiran...');
        try {
            const res = await apiFetch('/siaga-khusus/kehadiran', {
                method: 'POST',
                json: { id_periode: BOOT.activePeriode.id_periode, tanggal: BOOT.selectedDate, items },
            });
            currentAttendance = res.kehadiran || currentAttendance;
            currentWaKehadiran = res.wa_kehadiran || currentWaKehadiran;
            renderKehadiran();
            notify('success', 'Kehadiran Tersimpan', 'WA Rekap Kehadiran berhasil diperbarui.');
        } catch (err) {
            notify('error', 'Gagal menyimpan kehadiran', err.message);
        } finally {
            setButtonLoading(saveBtn, false);
        }
    });

    document.getElementById('btnSkReconcileAttendance')?.addEventListener('click', async () => {
        if (!CAN_MODIFY_DATE) {
            return notify('warning', 'Mode Lihat Saja', 'Akun selain administrator tidak dapat merapikan daftar hadir pada hari yang sudah berlalu.');
        }
        const btn = document.getElementById('btnSkReconcileAttendance');
        setButtonLoading(btn, true, 'Menjalankan Smart Analis...');
        let okReconcile = false;
        try {
            const res = await apiFetch('/siaga-khusus/kehadiran/reconcile-ai', {
                method: 'POST',
                json: { id_periode: BOOT.activePeriode.id_periode, tanggal: BOOT.selectedDate },
            });
            currentAttendance = res.kehadiran || currentAttendance;
            currentWaKehadiran = res.wa_kehadiran || currentWaKehadiran;
            renderKehadiran();
            if (typeof renderAllJadwalViews === 'function' && currentTab === 'jadwal') {
                renderAllJadwalViews();
            }
            okReconcile = true;
            setButtonSuccess(btn, 'Selesai Dirapikan', 5000);
            const matched = Number(res.matched_count || 0);
            const merged = Number(res.merged_count || 0);
            const engineLabel = res.ai_used ? `Smart Analis (${res.provider_label || 'Aktif'})` : (res.provider_label || 'Matcher Lokal');
            const detailLines = (res.changes || []).slice(0, 8);
            const msg = `${matched} nama dicocokkan, ${merged} duplikat digabung (${engineLabel}).${res.notice ? ' ' + res.notice : ''}`;
            if (typeof Swal !== 'undefined' && detailLines.length > 0) {
                Swal.fire({
                    icon: 'success',
                    title: 'Daftar Hadir Dirapikan',
                    html: `<div class="text-left text-xs space-y-2"><p class="font-semibold">${esc(msg)}</p><ul class="list-disc pl-4 max-h-48 overflow-y-auto space-y-1">${detailLines.map((ln) => `<li>${esc(ln)}</li>`).join('')}</ul></div>`,
                    confirmButtonColor: '#ea580c',
                });
            } else {
                notify('success', 'Daftar Hadir Dirapikan', msg);
            }
        } catch (err) {
            notify('error', 'Gagal merapikan daftar hadir', err.message);
        } finally {
            if (!okReconcile) {
                setButtonLoading(btn, false);
            }
        }
    });

    // --- Tab Khusus Jadwal, Regu & Monitoring Shift ---
    const KODE_CYCLE = ['', 'SK', 'SK1', 'SK2', 'SK3', 'SK4'];
    const KODE_LABEL_MAP = {
        SK: 'Siaga Khusus',
        SK1: 'Bandara Haluoleo',
        SK2: 'Pel. Feri Kendari',
        SK3: 'Pel. Torobulu',
        SK4: 'Pel. Amolengo',
    };
    let currentJadwalSub = 'monitoring';
    let jadwalLoadedRemote = false;

    function kodeBadgeClass(kode) {
        return {
            SK: 'bg-sky-200 text-sky-950',
            SK1: 'bg-sky-500 text-white',
            SK2: 'bg-amber-400 text-slate-950',
            SK3: 'bg-emerald-500 text-white',
            SK4: 'bg-fuchsia-500 text-white',
        }[kode] || 'bg-white dark:bg-slate-900 text-slate-400';
    }

    function activateJadwalSub(sub) {
        if (!['monitoring', 'matriks', 'kelola'].includes(sub)) return;
        currentJadwalSub = sub;
        document.querySelectorAll('.sk-jad-sub-btn').forEach((b) => {
            const act = b.dataset.jadwalSub === sub;
            b.setAttribute('aria-selected', act ? 'true' : 'false');
            b.className = act
                ? 'sk-jad-sub-btn px-3 py-1.5 rounded-lg font-bold bg-white dark:bg-slate-800 text-slate-900 dark:text-white shadow-sm cursor-pointer transition'
                : 'sk-jad-sub-btn px-3 py-1.5 rounded-lg font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white cursor-pointer transition';
        });
        document.querySelectorAll('[data-jadwal-panel]').forEach((p) => {
            p.classList.toggle('hidden', p.dataset.jadwalPanel !== sub);
        });
    }

    document.querySelectorAll('.sk-jad-sub-btn').forEach((b) => {
        b.addEventListener('click', () => {
            activateJadwalSub(b.dataset.jadwalSub);
            renderAllJadwalViews();
        });
    });

    function syncDirtyJadwalBadge() {
        const badge = document.getElementById('skJadDirtyBadge');
        const cnt = document.getElementById('skJadDirtyCount');
        if (!badge || !cnt) return;
        const n = dirtyMatrixCells.size;
        cnt.textContent = String(n);
        badge.classList.toggle('hidden', n === 0);
    }

    function getEffectiveCellKode(idRegu, tgl) {
        const dk = `${idRegu}|${tgl}`;
        if (dirtyMatrixCells.has(dk)) {
            return String(dirtyMatrixCells.get(dk).kode_tugas || '');
        }
        const cells = currentMatrix.cells || {};
        return String((cells[idRegu] && cells[idRegu][tgl]) || '');
    }

    function getActualStatusByReguPerson() {
        const byReguAndName = new Map();
        const refGroups = (currentAttendance.schedule_reference && currentAttendance.schedule_reference.groups) || [];
        refGroups.forEach((g) => {
            (g.items || []).forEach((it) => {
                const k = `${Number(it.id_regu || 0)}|${String(it.nama || '').trim().toLowerCase()}`;
                byReguAndName.set(k, {
                    status: it.check_status || 'BELUM_TERCATAT',
                    note: it.actual_note || '',
                });
            });
        });
        return byReguAndName;
    }

    function syncJadwalUnitFilterOptions() {
        const regus = currentMatrix.regus || [];
        const unitMap = new Map();
        regus.forEach((r) => {
            const gNo = Number(r.grup_hadir_no);
            if (!unitMap.has(gNo)) {
                unitMap.set(gNo, String(r.grup_hadir_nama || `Grup #${gNo}`));
            }
        });
        const sortedUnits = Array.from(unitMap.entries()).sort((a, b) => a[0] - b[0]);
        ['skJadMonitorUnitFilter', 'skJadMatrixUnitFilter'].forEach((selId) => {
            const sel = document.getElementById(selId);
            if (!sel) return;
            const prev = sel.value || 'ALL';
            sel.innerHTML = '<option value="ALL">Semua Satuan / Grup</option>'
                + sortedUnits.map(([gNo, gNama]) => `<option value="${gNo}">${gNo}. ${esc(gNama)}</option>`).join('');
            sel.value = (prev === 'ALL' || unitMap.has(Number(prev))) ? prev : 'ALL';
        });
    }

    function renderJadwalTabStats() {
        const regus = currentMatrix.regus || [];
        const today = BOOT.selectedDate || '';
        const totalPers = regus.reduce((acc, r) => acc + ((r.anggota || []).length), 0);
        let onDutyRegus = 0;
        let onDutyPers = 0;
        regus.forEach((r) => {
            if (getEffectiveCellKode(r.id_regu, today) !== '') {
                onDutyRegus++;
                onDutyPers += (r.anggota || []).length;
            }
        });
        const elTab = document.getElementById('skTabJadwalCount');
        const elRegu = document.getElementById('skJadStatRegu');
        const elPers = document.getElementById('skJadStatPersonil');
        const elToday = document.getElementById('skJadStatToday');
        if (elTab) elTab.textContent = String(regus.length);
        if (elRegu) elRegu.textContent = String(regus.length);
        if (elPers) elPers.textContent = String(totalPers);
        if (elToday) elToday.textContent = `${onDutyRegus} regu (${onDutyPers} pers)`;
        syncDirtyJadwalBadge();
    }

    function loadReguIntoForm(r) {
        if (!r) return;
        activateJadwalSub('kelola');
        document.getElementById('skFormReguHeading').textContent = `Edit Regu ${r.nama_regu}`;
        document.getElementById('skReguId').value = String(r.id_regu);
        const selGrup = document.getElementById('skReguGrupNo');
        if (selGrup) selGrup.value = String(r.grup_hadir_no);
        document.getElementById('skReguGrupNama').value = r.grup_hadir_nama || '';
        document.getElementById('skReguNama').value = r.nama_regu || '';
        document.getElementById('skReguSub').value = r.sub_satuan || '';
        document.getElementById('skReguPosko').value = r.id_posko ? String(r.id_posko) : '';
        document.getElementById('skReguAnggota').value = (r.anggota || []).map((a) => a.peran ? `${a.nama} | ${a.peran}` : a.nama).join('\n');
        renderReguList();
        document.getElementById('skFormRegu')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    async function deleteReguWithConfirm(idRegu, namaRegu) {
        if (!(await confirmAction(`Hapus Regu ${namaRegu || ''}?`, 'Apakah Anda yakin ingin menghapus regu ini beserta seluruh jadwal piketnya?', 'Ya, Hapus'))) return;
        try {
            await apiFetch(`/siaga-khusus/jadwal/regu/${idRegu}`, { method: 'DELETE' });
            window.location.reload();
        } catch (err) {
            notify('error', 'Gagal menghapus regu', err.message);
        }
    }

    function renderJadwalMonitoring() {
        const wrap = document.getElementById('skJadwalMonitorWrap');
        if (!wrap) return;
        const dates = currentMatrix.dates || [];
        const regus = currentMatrix.regus || [];
        const today = BOOT.selectedDate || '';
        const unitFilter = document.getElementById('skJadMonitorUnitFilter')?.value || 'ALL';
        const dutyFilter = document.getElementById('skJadMonitorDutyFilter')?.value || 'ALL';
        const q = (document.getElementById('skJadMonitorSearch')?.value || '').trim().toLowerCase();
        const statusMap = getActualStatusByReguPerson();

        if (!regus.length) {
            wrap.innerHTML = '<div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 p-8 text-center text-slate-500">Belum ada regu terdaftar. Klik <strong>Smart Analis Jadwal</strong> untuk impor PDF atau <strong>Tambah Regu</strong>.</div>';
            return;
        }

        const filtered = regus.filter((r) => {
            if (unitFilter !== 'ALL' && Number(r.grup_hadir_no) !== Number(unitFilter)) return false;
            const todayKode = getEffectiveCellKode(r.id_regu, today);
            if (dutyFilter === 'ON_DUTY' && todayKode === '') return false;
            if (dutyFilter === 'OFF_DUTY' && todayKode !== '') return false;
            if (q) {
                const hay = `${r.nama_regu} ${r.sub_satuan} ${r.grup_hadir_nama} ${(r.anggota || []).map((a) => `${a.nama} ${a.peran || ''}`).join(' ')}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        if (!filtered.length) {
            wrap.innerHTML = '<div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 p-6 text-center text-slate-500">Tidak ada regu atau personil yang cocok dengan filter saat ini.</div>';
            return;
        }

        const grouped = new Map();
        filtered.forEach((r) => {
            const gNo = Number(r.grup_hadir_no);
            if (!grouped.has(gNo)) {
                grouped.set(gNo, { grup_hadir_no: gNo, grup_hadir_nama: r.grup_hadir_nama || `Grup #${gNo}`, regus: [] });
            }
            grouped.get(gNo).regus.push(r);
        });

        const sortedGroups = Array.from(grouped.values()).sort((a, b) => a.grup_hadir_no - b.grup_hadir_no);
        wrap.innerHTML = sortedGroups.map((g) => {
            const onDutyCount = g.regus.filter((r) => getEffectiveCellKode(r.id_regu, today) !== '').length;
            const cardsHtml = g.regus.map((r) => {
                const todayKode = getEffectiveCellKode(r.id_regu, today);
                const isDuty = todayKode !== '';
                const kodeInfo = KODE_LABEL_MAP[todayKode] ? ` (${KODE_LABEL_MAP[todayKode]})` : '';
                const dutyBadge = isDuty
                    ? `<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300 text-[10px] font-bold">PIKET &bull; ${esc(todayKode)}${esc(kodeInfo)}</span>`
                    : `<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-slate-200/80 text-slate-600 dark:bg-slate-800 dark:text-slate-400 text-[10px] font-semibold">Libur</span>`;
                const angRows = (r.anggota || []).map((a, idx) => {
                    const st = statusMap.get(`${Number(r.id_regu)}|${String(a.nama || '').trim().toLowerCase()}`);
                    let stBadge = '';
                    if (isDuty && st) {
                        if (st.status === 'SESUAI' || st.status === 'LINTAS_SATUAN') {
                            stBadge = '<span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300 text-[9px] font-bold shrink-0">Hadir</span>';
                        } else if (st.status === 'BERHALANGAN') {
                            stBadge = `<span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300 text-[9px] font-bold shrink-0">${esc(st.note || 'Berhalangan')}</span>`;
                        } else {
                            stBadge = '<span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300 text-[9px] font-bold shrink-0">Belum Tercatat</span>';
                        }
                    }
                    const peranBadge = a.peran
                        ? `<span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 text-[9px] font-semibold shrink-0">${esc(a.peran)}</span>`
                        : '';
                    return `<li class="flex items-center justify-between gap-2 py-1 border-b border-slate-100 dark:border-slate-800/80 last:border-b-0">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="w-4 text-[10px] font-mono text-slate-400 shrink-0">${idx + 1}.</span>
                            <span class="text-[11px] font-medium text-slate-800 dark:text-slate-100 truncate">${esc(a.nama)}</span>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">${peranBadge}${stBadge}</div>
                    </li>`;
                }).join('') || '<li class="py-1 text-[11px] italic text-slate-400">Belum ada anggota.</li>';

                const activeDates = dates.filter((d) => getEffectiveCellKode(r.id_regu, d) !== '');
                const dateStrip = activeDates.length
                    ? activeDates.map((d) => {
                        const kd = getEffectiveCellKode(r.id_regu, d);
                        const isToday = d === today;
                        return `<span class="inline-flex items-center px-1.5 py-0.5 rounded font-mono text-[9px] font-bold ${isToday ? 'ring-2 ring-orange-500 ' : ''}${kodeBadgeClass(kd)}" title="${esc(d)} (${esc(kd)})">${esc(d.slice(8))}</span>`;
                    }).join('')
                    : '<span class="text-[10px] italic text-slate-400">Belum ada tanggal piket.</span>';

                return `<article class="rounded-xl border ${isDuty ? 'border-emerald-300/80 dark:border-emerald-500/40' : 'border-slate-200 dark:border-slate-700/80'} bg-white dark:bg-slate-900 p-3 flex flex-col gap-2.5 shadow-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-xs font-extrabold text-slate-900 dark:text-white">${esc(r.nama_regu)}</span>
                                ${dutyBadge}
                            </div>
                            <p class="text-[10px] text-slate-500 dark:text-slate-400 truncate mt-0.5">${esc(r.sub_satuan || r.grup_hadir_nama)} &bull; ${(r.anggota || []).length} personil</p>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            <button type="button" class="sk-regu-edit inline-flex items-center justify-center w-6 h-6 rounded border border-slate-200 dark:border-slate-700 text-indigo-600 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 cursor-pointer" data-id="${r.id_regu}" title="Edit regu ${esc(r.nama_regu)}" aria-label="Edit regu ${esc(r.nama_regu)}">${EDIT_SM_SVG}</button>
                            <button type="button" class="sk-regu-del inline-flex items-center justify-center w-6 h-6 rounded border border-slate-200 dark:border-slate-700 text-rose-600 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-500/15 cursor-pointer" data-id="${r.id_regu}" title="Hapus regu ${esc(r.nama_regu)}" aria-label="Hapus regu ${esc(r.nama_regu)}">${TRASH_SM_SVG}</button>
                        </div>
                    </div>
                    <ul class="divide-y-0">${angRows}</ul>
                    <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-1">
                        <div class="text-[9px] font-bold uppercase tracking-wide text-slate-400">Tanggal Piket (${activeDates.length} hari)</div>
                        <div class="flex flex-wrap gap-1">${dateStrip}</div>
                    </div>
                </article>`;
            }).join('');

            return `<section class="space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-1.5 border-b border-slate-200 dark:border-slate-700">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md bg-slate-900 text-white dark:bg-slate-700 font-mono text-[10px] font-bold">G${g.grup_hadir_no}</span>
                        <h4 class="font-bold text-xs sm:text-sm text-slate-900 dark:text-white">${esc(g.grup_hadir_nama)}</h4>
                    </div>
                    <span class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">${onDutyCount}/${g.regus.length} regu piket pada ${esc(today)}</span>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">${cardsHtml}</div>
            </section>`;
        }).join('');

        wrap.querySelectorAll('.sk-regu-edit').forEach((b) => {
            b.addEventListener('click', () => loadReguIntoForm(regus.find((x) => Number(x.id_regu) === Number(b.dataset.id))));
        });
        wrap.querySelectorAll('.sk-regu-del').forEach((b) => {
            b.addEventListener('click', () => {
                const r = regus.find((x) => Number(x.id_regu) === Number(b.dataset.id));
                deleteReguWithConfirm(b.dataset.id, r ? r.nama_regu : '');
            });
        });
    }

    function renderJadwalMatrix() {
        const wrap = document.getElementById('skJadwalMatrixWrap');
        if (!wrap) return;
        const dates = currentMatrix.dates || [];
        const allRegus = currentMatrix.regus || [];
        const today = BOOT.selectedDate || '';
        const unitFilter = document.getElementById('skJadMatrixUnitFilter')?.value || 'ALL';
        const q = (document.getElementById('skJadMatrixSearch')?.value || '').trim().toLowerCase();

        if (!allRegus.length) {
            wrap.innerHTML = '<div class="p-6 text-center text-slate-400">Belum ada regu. Tambahkan regu di sub-tab <strong>Kelola Regu &amp; Anggota</strong> atau gunakan <strong>Smart Analis Jadwal</strong>.</div>';
            return;
        }
        const regus = allRegus.filter((r) => {
            if (unitFilter !== 'ALL' && Number(r.grup_hadir_no) !== Number(unitFilter)) return false;
            if (q) {
                const hay = `${r.nama_regu} ${r.sub_satuan} ${r.grup_hadir_nama}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
        if (!regus.length) {
            wrap.innerHTML = '<div class="p-6 text-center text-slate-400">Tidak ada regu yang cocok dengan filter matriks.</div>';
            return;
        }

        const ths = dates.map((d) => {
            const isToday = d === today;
            return `<th class="sticky top-0 z-10 px-1.5 py-1.5 text-center border border-slate-300 dark:border-slate-700 font-mono text-[10px] ${isToday ? 'bg-orange-500 text-white' : 'bg-slate-100 dark:bg-slate-800'}">${esc(d.slice(8))}<div class="font-normal text-[9px] ${isToday ? 'text-orange-100' : 'opacity-70'}">${esc(d.slice(5, 7))}</div></th>`;
        }).join('');

        const trs = regus.map((r) => {
            const tds = dates.map((d) => {
                const kode = getEffectiveCellKode(r.id_regu, d);
                const isDirty = dirtyMatrixCells.has(`${r.id_regu}|${d}`);
                const isToday = d === today;
                return `<td class="border ${isToday ? 'border-orange-300 dark:border-orange-500/60' : 'border-slate-200 dark:border-slate-700'} p-0 text-center">
                    <button type="button" data-regu-id="${r.id_regu}" data-tgl="${d}" data-kode="${esc(kode)}" class="sk-jcell w-9 h-7 text-[10px] font-bold cursor-pointer ${isDirty ? 'ring-2 ring-inset ring-amber-500 ' : ''}${kodeBadgeClass(kode)}">${esc(kode || '·')}</button>
                </td>`;
            }).join('');
            return `<tr>
                <td class="sticky left-0 z-10 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 px-2.5 py-1 whitespace-nowrap">
                    <div class="font-bold text-slate-900 dark:text-slate-100">${esc(r.nama_regu)} <span class="text-[10px] font-normal text-slate-500">(${esc(r.sub_satuan || r.grup_hadir_nama)})</span></div>
                    <div class="flex gap-2 mt-0.5">
                        <button type="button" class="sk-regu-edit inline-flex items-center gap-0.5 text-[10px] text-indigo-600 dark:text-indigo-400 font-semibold hover:underline cursor-pointer" data-id="${r.id_regu}">${EDIT_SM_SVG}<span>Edit</span></button>
                        <button type="button" class="sk-regu-del inline-flex items-center gap-0.5 text-[10px] text-rose-600 dark:text-rose-400 font-semibold hover:underline cursor-pointer" data-id="${r.id_regu}">${TRASH_SM_SVG}<span>Hapus</span></button>
                    </div>
                </td>
                ${tds}
            </tr>`;
        }).join('');

        const footTds = dates.map((d) => {
            const cnt = regus.filter((r) => getEffectiveCellKode(r.id_regu, d) !== '').length;
            const isToday = d === today;
            return `<td class="border border-slate-300 dark:border-slate-700 py-1 text-center font-mono font-bold text-[10px] ${isToday ? 'bg-orange-100 dark:bg-orange-500/20 text-orange-800 dark:text-orange-200' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200'}">${cnt}</td>`;
        }).join('');

        wrap.innerHTML = `<table class="w-full border-collapse text-[10px]">
            <thead><tr><th class="sticky top-0 left-0 z-20 bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 px-2.5 py-1.5 text-left min-w-[210px]">Regu / Satuan</th>${ths}</tr></thead>
            <tbody>${trs}</tbody>
            <tfoot><tr><td class="sticky left-0 z-10 bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 px-2.5 py-1 font-bold text-slate-700 dark:text-slate-200">Total Regu Piket / Hari</td>${footTds}</tr></tfoot>
        </table>`;

        wrap.querySelectorAll('.sk-jcell').forEach((btn) => {
            btn.addEventListener('click', () => {
                const cur = btn.dataset.kode || '';
                const next = KODE_CYCLE[(KODE_CYCLE.indexOf(cur) + 1) % KODE_CYCLE.length];
                const orig = String(((currentMatrix.cells || {})[btn.dataset.reguId] && (currentMatrix.cells || {})[btn.dataset.reguId][btn.dataset.tgl]) || '');
                const key = `${btn.dataset.reguId}|${btn.dataset.tgl}`;
                if (next === orig) dirtyMatrixCells.delete(key);
                else dirtyMatrixCells.set(key, { id_regu: Number(btn.dataset.reguId), tanggal: btn.dataset.tgl, kode_tugas: next });
                renderJadwalTabStats();
                renderJadwalMatrix();
            });
        });
        wrap.querySelectorAll('.sk-regu-edit').forEach((b) => {
            b.addEventListener('click', () => loadReguIntoForm(allRegus.find((x) => Number(x.id_regu) === Number(b.dataset.id))));
        });
        wrap.querySelectorAll('.sk-regu-del').forEach((b) => {
            b.addEventListener('click', () => {
                const r = allRegus.find((x) => Number(x.id_regu) === Number(b.dataset.id));
                deleteReguWithConfirm(b.dataset.id, r ? r.nama_regu : '');
            });
        });
    }

    function renderReguList() {
        const wrap = document.getElementById('skReguListWrap');
        if (!wrap) return;
        const regus = currentMatrix.regus || [];
        const q = (document.getElementById('skReguListSearch')?.value || '').trim().toLowerCase();
        const editingId = Number(document.getElementById('skReguId')?.value || 0);
        const filtered = regus.filter((r) => {
            if (!q) return true;
            const hay = `${r.nama_regu} ${r.sub_satuan} ${r.grup_hadir_nama} ${(r.anggota || []).map((a) => `${a.nama} ${a.peran || ''}`).join(' ')}`.toLowerCase();
            return hay.includes(q);
        });
        if (!filtered.length) {
            wrap.innerHTML = '<div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 p-6 text-center text-slate-400">Tidak ada regu ditemukan.</div>';
            return;
        }
        wrap.innerHTML = filtered.map((r) => {
            const isEditing = Number(r.id_regu) === editingId;
            const members = (r.anggota || []).map((a) => `${esc(a.nama)}${a.peran ? ` <span class="text-indigo-600 dark:text-indigo-300">(${esc(a.peran)})</span>` : ''}`).join(', ') || '<em class="text-slate-400">Kosong</em>';
            return `<div class="rounded-xl border ${isEditing ? 'border-indigo-500 ring-1 ring-indigo-500/40 bg-indigo-50/40 dark:bg-indigo-500/10' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'} p-3 space-y-1.5">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-1.5 py-0.5 rounded bg-slate-900 text-white dark:bg-slate-700 font-mono text-[10px] font-bold">G${esc(r.grup_hadir_no)}</span>
                            <span class="font-bold text-slate-900 dark:text-white">${esc(r.nama_regu)}</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400">${esc(r.sub_satuan || r.grup_hadir_nama)}</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" class="sk-regu-edit inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 text-[10px] font-bold cursor-pointer" data-id="${r.id_regu}">${EDIT_SM_SVG}<span>Edit</span></button>
                        <button type="button" class="sk-regu-del inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300 text-[10px] font-bold cursor-pointer" data-id="${r.id_regu}">${TRASH_SM_SVG}<span>Hapus</span></button>
                    </div>
                </div>
                <div class="text-[11px] text-slate-600 dark:text-slate-300 leading-relaxed">${(r.anggota || []).length} personil: ${members}</div>
            </div>`;
        }).join('');
        wrap.querySelectorAll('.sk-regu-edit').forEach((b) => {
            b.addEventListener('click', () => loadReguIntoForm(regus.find((x) => Number(x.id_regu) === Number(b.dataset.id))));
        });
        wrap.querySelectorAll('.sk-regu-del').forEach((b) => {
            b.addEventListener('click', () => {
                const r = regus.find((x) => Number(x.id_regu) === Number(b.dataset.id));
                deleteReguWithConfirm(b.dataset.id, r ? r.nama_regu : '');
            });
        });
    }

    function renderAllJadwalViews() {
        syncJadwalUnitFilterOptions();
        renderJadwalTabStats();
        if (currentJadwalSub === 'monitoring') renderJadwalMonitoring();
        else if (currentJadwalSub === 'matriks') renderJadwalMatrix();
        else renderReguList();
    }

    async function refreshMatrixAndRender() {
        if (!BOOT.activePeriode?.id_periode) return;
        try {
            currentMatrix = await apiFetch(`/siaga-khusus/jadwal?id_periode=${encodeURIComponent(BOOT.activePeriode.id_periode)}`);
            jadwalLoadedRemote = true;
        } catch {
            // fallback ke data bootstrap
        }
        renderAllJadwalViews();
    }

    ['skJadMonitorUnitFilter', 'skJadMonitorDutyFilter'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', renderJadwalMonitoring);
    });
    document.getElementById('skJadMonitorSearch')?.addEventListener('input', renderJadwalMonitoring);
    document.getElementById('skJadMatrixUnitFilter')?.addEventListener('change', renderJadwalMatrix);
    document.getElementById('skJadMatrixSearch')?.addEventListener('input', renderJadwalMatrix);
    document.getElementById('skReguListSearch')?.addEventListener('input', renderReguList);

    document.getElementById('btnSkOpenJadwal')?.addEventListener('click', async () => {
        activateSkTab('jadwal', true);
        if (!jadwalLoadedRemote) {
            await refreshMatrixAndRender();
        }
    });

    document.getElementById('btnSkJumpAddRegu')?.addEventListener('click', () => {
        activateJadwalSub('kelola');
        document.getElementById('btnSkResetReguForm')?.click();
        renderReguList();
        document.getElementById('skReguNama')?.focus();
    });

    document.getElementById('skReguGrupNo')?.addEventListener('change', (e) => {
        if (Number(document.getElementById('skReguId')?.value || 0) > 0) return;
        const opt = e.target.options[e.target.selectedIndex];
        const presetNama = opt?.dataset?.grupNama || '';
        if (presetNama) {
            document.getElementById('skReguGrupNama').value = presetNama;
        }
    });

    document.getElementById('btnSkSaveJadwalMatrix')?.addEventListener('click', async () => {
        if (!dirtyMatrixCells.size) return notify('info', 'Tidak ada perubahan', 'Klik sel tanggal di sub-tab Matriks Jadwal terlebih dahulu.');
        const btn = document.getElementById('btnSkSaveJadwalMatrix');
        setButtonLoading(btn, true, 'Menyimpan matriks...');
        let savedOk = false;
        try {
            const res = await apiFetch('/siaga-khusus/jadwal/cells', {
                method: 'POST',
                json: { id_periode: BOOT.activePeriode.id_periode, cells: Array.from(dirtyMatrixCells.values()) },
            });
            dirtyMatrixCells.clear();
            savedOk = true;
            setButtonSuccess(btn, 'Matriks Tersimpan', 2500);
            notify('success', 'Matriks Disimpan', `${res.saved || 0} sel jadwal diperbarui.`);
            setTimeout(() => window.location.reload(), 800);
        } catch (err) {
            notify('error', 'Gagal menyimpan matriks', err.message);
        } finally {
            if (!savedOk) setButtonLoading(btn, false);
        }
    });

    document.getElementById('btnSkResetReguForm')?.addEventListener('click', () => {
        document.getElementById('skFormReguHeading').textContent = 'Tambah / Edit Regu Personil';
        document.getElementById('skReguId').value = '0';
        document.getElementById('skFormRegu').reset();
        const selGrup = document.getElementById('skReguGrupNo');
        if (selGrup) {
            selGrup.value = '1';
            document.getElementById('skReguGrupNama').value = 'Kantor SAR Kendari';
        }
        renderReguList();
    });

    document.getElementById('skFormRegu')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btnSkSaveRegu');
        setButtonLoading(btn, true, 'Menyimpan regu...');
        try {
            await apiFetch('/siaga-khusus/jadwal/regu', {
                method: 'POST',
                json: {
                    id_regu: Number(document.getElementById('skReguId').value || 0),
                    id_periode: BOOT.activePeriode.id_periode,
                    grup_hadir_no: Number(document.getElementById('skReguGrupNo').value || 1),
                    grup_hadir_nama: document.getElementById('skReguGrupNama').value.trim(),
                    nama_regu: document.getElementById('skReguNama').value.trim(),
                    sub_satuan: document.getElementById('skReguSub').value.trim(),
                    id_posko: document.getElementById('skReguPosko').value || null,
                    anggota: document.getElementById('skReguAnggota').value,
                },
            });
            setButtonSuccess(btn, 'Regu Tersimpan');
            setTimeout(() => window.location.reload(), 600);
        } catch (err) {
            setButtonLoading(btn, false);
            notify('error', 'Gagal menyimpan regu', err.message);
        }
    });

    if (currentTab === 'jadwal') {
        renderAllJadwalViews();
    } else {
        renderJadwalTabStats();
    }

    // --- Modal Smart Analis Jadwal (PDF / Teks) ---
    function openSmartImportJadwalModal() {
        pendingImportedSchedule = null;
        document.getElementById('skImportPreviewBox').classList.add('hidden');
        document.getElementById('btnSkApplyImportAi').disabled = true;
        resetButtonVisual(document.getElementById('btnSkPreviewImportAi'));
        openModal('skModalImportJadwal');
    }
    ['btnSkOpenImportJadwal', 'btnSkOpenImportJadwalFromTab'].forEach((id) => {
        document.getElementById(id)?.addEventListener('click', openSmartImportJadwalModal);
    });
    ['skImportPdfFile', 'skImportRawText'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', () => resetButtonVisual(document.getElementById('btnSkPreviewImportAi')));
        document.getElementById(id)?.addEventListener('change', () => resetButtonVisual(document.getElementById('btnSkPreviewImportAi')));
    });

    function detectScheduleAnomalies(regus) {
        const warnings = [];
        const dayCountsByGroup = new Map();
        regus.forEach((r) => {
            const gNo = Number(r.grup_hadir_no || 0);
            const dates = (r.jadwal || []).map((j) => String(j.tanggal || '')).filter(Boolean).sort();
            if (gNo > 0) {
                let streak = 1;
                let maxStreak = dates.length ? 1 : 0;
                for (let i = 1; i < dates.length; i++) {
                    const prev = new Date(dates[i - 1] + 'T00:00:00Z');
                    const cur = new Date(dates[i] + 'T00:00:00Z');
                    const diffDays = Math.round((cur - prev) / 86400000);
                    streak = (diffDays === 1) ? (streak + 1) : 1;
                    if (streak > maxStreak) maxStreak = streak;
                }
                if (maxStreak >= 4) {
                    warnings.push(`G${gNo} ${r.nama_regu}: bertugas ${maxStreak} hari berturut-turut (cek potensi geser kolom ±1 hari).`);
                }
                dates.forEach((d) => {
                    if (!dayCountsByGroup.has(gNo)) dayCountsByGroup.set(gNo, new Map());
                    const dm = dayCountsByGroup.get(gNo);
                    dm.set(d, (dm.get(d) || 0) + 1);
                });
            }
        });
        dayCountsByGroup.forEach((dm, gNo) => {
            const vals = Array.from(dm.values());
            if (vals.length >= 3) {
                const minC = Math.min(...vals);
                const maxC = Math.max(...vals);
                if (maxC - minC >= 2) {
                    const outliers = Array.from(dm.entries()).filter(([, c]) => c === maxC || c === minC).slice(0, 4).map(([d, c]) => `${d.slice(8)}:${c} regu`).join(', ');
                    warnings.push(`G${gNo}: jumlah regu piket/hari tidak merata (${minC}–${maxC} regu; contoh: ${outliers}).`);
                }
            }
        });
        return warnings;
    }

    document.getElementById('btnSkPreviewImportAi')?.addEventListener('click', async () => {
        const btn = document.getElementById('btnSkPreviewImportAi');
        const box = document.getElementById('skImportPreviewBox');
        const pdf = document.getElementById('skImportPdfFile')?.files?.[0];
        const rawText = document.getElementById('skImportRawText').value.trim();
        if (!pdf && !rawText) return notify('warning', 'Kosong', 'Unggah PDF jadwal atau tempel teks/tabel jadwal terlebih dahulu.');
        setButtonLoading(btn, true, 'Menjalankan Smart Analis...');
        let okParse = false;
        try {
            let res;
            if (pdf) {
                const fd = new FormData();
                fd.append('id_periode', String(BOOT.activePeriode.id_periode));
                fd.append('raw_text', rawText);
                fd.append('file', pdf);
                res = await apiFetch('/siaga-khusus/jadwal/import-ai', { method: 'POST', body: fd });
            } else {
                res = await apiFetch('/siaga-khusus/jadwal/import-ai', {
                    method: 'POST',
                    json: { id_periode: BOOT.activePeriode.id_periode, raw_text: rawText, apply: false },
                });
            }
            pendingImportedSchedule = res.parsed;
            const regus = (res.parsed && res.parsed.regus) || [];
            const totalPers = regus.reduce((acc, r) => acc + ((r.anggota || []).length), 0);
            const totalSlots = regus.reduce((acc, r) => acc + ((r.jadwal || []).length), 0);
            const anomalies = detectScheduleAnomalies(regus);
            const warnHtml = anomalies.length
                ? `<div class="rounded-lg border border-amber-300 dark:border-amber-500/40 bg-amber-50 dark:bg-amber-500/15 p-2.5 text-amber-900 dark:text-amber-200 space-y-1">
                    <div class="font-bold">Peringatan Validasi Kolom Tanggal (${anomalies.length}):</div>
                    <ul class="list-disc pl-4 space-y-0.5 text-[10px]">${anomalies.map((w) => `<li>${esc(w)}</li>`).join('')}</ul>
                   </div>`
                : '';
            const rowsHtml = regus.map((r) => {
                const dateLabels = (r.jadwal || []).map((j) => `${esc(String(j.tanggal || '').slice(8))}:${esc(j.kode_tugas || 'SK')}`).join(', ') || '-';
                return `<div class="py-1.5 border-b border-slate-200 dark:border-slate-700 last:border-b-0 space-y-0.5">
                    <div><strong>G${esc(r.grup_hadir_no)} ${esc(r.nama_regu)}</strong> (${esc(r.grup_hadir_nama)}) &mdash; ${(r.anggota || []).length} personil, ${(r.jadwal || []).length} hari</div>
                    <div class="font-mono text-[10px] text-slate-600 dark:text-slate-400 break-words">Tgl: ${dateLabels}</div>
                </div>`;
            }).join('');
            box.classList.remove('hidden');
            box.innerHTML = `<div class="font-bold text-emerald-700 dark:text-emerald-300">Smart Analis selesai: ${regus.length} regu, ${totalPers} personil, ${totalSlots} slot tanggal (${esc(res.provider_label || 'Smart Analis')} ${esc(res.model || '')}).</div>${warnHtml}<div class="divide-y divide-slate-200/70 dark:divide-slate-700/70">${rowsHtml}</div>`;
            document.getElementById('btnSkApplyImportAi').disabled = regus.length === 0;
            okParse = regus.length > 0;
            if (okParse) {
                setButtonSuccess(btn, 'Smart Analis Selesai');
            }
        } catch (err) {
            notify('error', 'Smart Analis Gagal', err.message);
        } finally {
            if (!okParse) {
                setButtonLoading(btn, false);
            }
        }
    });

    document.getElementById('btnSkApplyImportAi')?.addEventListener('click', async () => {
        if (!pendingImportedSchedule) return;
        const btn = document.getElementById('btnSkApplyImportAi');
        const replace = document.getElementById('skImportReplace').checked;
        setButtonLoading(btn, true, 'Menyimpan jadwal...');
        try {
            const res = await apiFetch('/siaga-khusus/jadwal/apply-import', {
                method: 'POST',
                json: {
                    id_periode: BOOT.activePeriode.id_periode,
                    parsed: pendingImportedSchedule,
                    replace,
                },
            });
            const ap = res.applied || {};
            if (res.matrix) {
                currentMatrix = res.matrix;
            }
            setButtonSuccess(btn, 'Jadwal Tersimpan');
            notify('success', 'Jadwal Diterapkan', `${ap.regu_saved || 0} regu dan ${ap.jadwal_saved || 0} slot tanggal berhasil disimpan.`);
            setTimeout(() => window.location.reload(), 900);
        } catch (err) {
            notify('error', 'Gagal menerapkan jadwal', err.message);
            setButtonLoading(btn, false);
        }
    });

    // --- Modal Periode ---
    function fillPeriodeForm(p) {
        document.getElementById('skPerId').value = p ? p.id_periode : 0;
        document.getElementById('skPerNama').value = p ? p.nama_periode : 'Siaga SAR Khusus Nataru 2026/2027';
        document.getElementById('skPerJudul').value = p ? p.judul_dokumen : 'SIAGA SAR KHUSUS NATAL 2026 DAN TAHUN BARU 2027';
        document.getElementById('skPerMulai').value = p ? p.tanggal_mulai : '2026-12-18';
        document.getElementById('skPerSelesai').value = p ? p.tanggal_selesai : '2027-01-04';
        document.getElementById('skPerPuncak').value = p ? (p.tanggal_puncak || '') : '2026-12-25';
        syncPeriodeDateBounds();
        const dasar = p ? (p.dasar_kegiatan || []) : (BOOT.defaultDasar || []);
        document.getElementById('skPerDasar').value = dasar.join('\n');

        let defNama = p ? (p.pejabat_nama || '') : '';
        let defPangkat = p ? (p.pejabat_pangkat || '') : '';
        let defJabatan = p ? (p.pejabat_jabatan || '') : '';
        if (!p && Array.isArray(BOOT.pejabatList) && BOOT.pejabatList.length) {
            const first = BOOT.pejabatList[0];
            defNama = first.nama || '';
            defPangkat = first.pangkat || '';
            defJabatan = first.jabatan || 'Kepala Kantor Pencarian dan Pertolongan Kendari';
        }
        document.getElementById('skPerPejNama').value = defNama;
        document.getElementById('skPerPejPangkat').value = defPangkat;
        document.getElementById('skPerPejJabatan').value = defJabatan;
        document.getElementById('skModalPeriodeTitle').textContent = p ? 'Pengaturan Periode Siaga Khusus' : 'Buat Periode Siaga SAR Khusus Baru';
        openModal('skModalPeriode');
    }

    ['btnSkCreateFirstPeriode', 'btnSkNewPeriode'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('click', () => fillPeriodeForm(null));
    });
    document.getElementById('btnSkEditPeriode')?.addEventListener('click', () => fillPeriodeForm(BOOT.activePeriode));

    const pejPreset = document.getElementById('skPerPejabatPreset');
    if (pejPreset) {
        pejPreset.addEventListener('change', () => {
            const opt = pejPreset.options[pejPreset.selectedIndex];
            if (!opt || !opt.value) return;
            document.getElementById('skPerPejNama').value = opt.dataset.nama || '';
            document.getElementById('skPerPejPangkat').value = opt.dataset.pangkat || '';
            document.getElementById('skPerPejJabatan').value = opt.dataset.jabatan || '';
        });
    }

    function syncPeriodeDateBounds() {
        const elMulai = document.getElementById('skPerMulai');
        const elSelesai = document.getElementById('skPerSelesai');
        const elPuncak = document.getElementById('skPerPuncak');
        if (!elMulai || !elSelesai) return;
        const m = elMulai.value || '';
        const s = elSelesai.value || '';
        if (m) elSelesai.min = m; else elSelesai.removeAttribute('min');
        if (elPuncak) {
            if (m) elPuncak.min = m; else elPuncak.removeAttribute('min');
            if (s) elPuncak.max = s; else elPuncak.removeAttribute('max');
        }
    }
    document.getElementById('skPerMulai')?.addEventListener('change', syncPeriodeDateBounds);
    document.getElementById('skPerSelesai')?.addEventListener('change', syncPeriodeDateBounds);

    document.getElementById('skFormPeriode')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const tglMulai = document.getElementById('skPerMulai').value;
        const tglSelesai = document.getElementById('skPerSelesai').value;
        const tglPuncak = document.getElementById('skPerPuncak').value;
        if (tglMulai && tglSelesai && tglSelesai < tglMulai) {
            return notify('warning', 'Rentang tanggal tidak valid', 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
        }
        if (tglPuncak && ((tglMulai && tglPuncak < tglMulai) || (tglSelesai && tglPuncak > tglSelesai))) {
            return notify('warning', 'Tanggal puncak di luar periode', `Tanggal puncak (H) harus berada antara ${tglMulai} s.d. ${tglSelesai}.`);
        }
        try {
            const res = await apiFetch('/siaga-khusus/periode', {
                method: 'POST',
                json: {
                    id_periode: Number(document.getElementById('skPerId').value || 0),
                    nama_periode: document.getElementById('skPerNama').value.trim(),
                    judul_dokumen: document.getElementById('skPerJudul').value.trim(),
                    tanggal_mulai: tglMulai,
                    tanggal_selesai: tglSelesai,
                    tanggal_puncak: tglPuncak,
                    dasar_kegiatan: document.getElementById('skPerDasar').value,
                    pejabat_nama: document.getElementById('skPerPejNama').value.trim(),
                    pejabat_pangkat: document.getElementById('skPerPejPangkat').value.trim(),
                    pejabat_jabatan: document.getElementById('skPerPejJabatan').value.trim(),
                    seed_default_poskos: true,
                },
            });
            const id = res.id_periode || (res.periode && res.periode.id_periode);
            const savedPer = res.periode || { tanggal_mulai: tglMulai, tanggal_selesai: tglSelesai };
            const targetDate = clampToPeriodeDate(BOOT.selectedDate || tglMulai, savedPer);
            window.location.href = `${BASE}/siaga_khusus.php?id_periode=${encodeURIComponent(id)}&tanggal=${encodeURIComponent(targetDate)}`;
        } catch (err) {
            notify('error', 'Gagal menyimpan periode', err.message);
        }
    });

    // --- Modal Posko ---
    function renderPoskoTable() {
        const tbody = document.getElementById('skPoskoTableBody');
        if (!tbody) return;
        const rows = BOOT.poskos || [];
        tbody.innerHTML = rows.map((p) => `
            <tr>
                <td class="px-2.5 py-2 font-bold">${esc(p.urutan_wa)}</td>
                <td class="px-2.5 py-2">
                    <div class="font-semibold">${esc(p.nama_unit_wa)}</div>
                    <div class="text-[10px] text-slate-500">${esc(p.lokasi_default || '')}</div>
                </td>
                <td class="px-2.5 py-2 text-center font-bold">#${esc(p.grup_pdf_no)}</td>
                <td class="px-2.5 py-2 uppercase">${esc(formatUpdateModeLabel(p.tipe_update))}</td>
                <td class="px-2.5 py-2 text-right whitespace-nowrap">
                    <button type="button" class="sk-posko-edit inline-flex items-center gap-1 px-2 py-1 rounded bg-slate-200 dark:bg-slate-700 font-semibold mr-1 cursor-pointer" data-id="${p.id_posko}">${EDIT_SM_SVG}<span>Edit</span></button>
                    <button type="button" class="sk-posko-del inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 font-semibold cursor-pointer" data-id="${p.id_posko}">${TRASH_SM_SVG}<span>Hapus</span></button>
                </td>
            </tr>
        `).join('');
        tbody.querySelectorAll('.sk-posko-edit').forEach((b) => {
            b.addEventListener('click', () => {
                const p = rows.find((r) => Number(r.id_posko) === Number(b.dataset.id));
                if (!p) return;
                document.getElementById('skFormPoskoHeading').textContent = 'Edit Posko';
                document.getElementById('skPoskoId').value = p.id_posko;
                document.getElementById('skPoskoUrutan').value = p.urutan_wa;
                document.getElementById('skPoskoNamaWa').value = p.nama_unit_wa;
                document.getElementById('skPoskoTipe').value = p.tipe_update;
                document.getElementById('skPoskoGrupNo').value = p.grup_pdf_no;
                document.getElementById('skPoskoGrupNama').value = p.grup_pdf_nama || '';
                document.getElementById('skPoskoLabelPers').value = p.label_personil_pdf || '';
                document.getElementById('skPoskoLokasi').value = p.lokasi_default || '';
                document.getElementById('skPoskoPatroli').value = p.patroli_default || '';
                document.getElementById('skPoskoSubWa').value = p.sub_posko_wa || '';
            });
        });
        tbody.querySelectorAll('.sk-posko-del').forEach((b) => {
            b.addEventListener('click', async () => {
                if (!(await confirmAction('Hapus Posko?', 'Apakah Anda yakin ingin menghapus posko ini? Laporan yang sudah ada tidak terhapus otomatis.', 'Ya, Hapus'))) return;
                try {
                    await apiFetch(`/siaga-khusus/posko/${b.dataset.id}`, { method: 'DELETE' });
                    window.location.reload();
                } catch (err) {
                    notify('error', 'Gagal menghapus', err.message);
                }
            });
        });
    }

    document.getElementById('btnSkManagePosko')?.addEventListener('click', () => {
        renderPoskoTable();
        openModal('skModalPosko');
    });
    document.getElementById('btnSkResetPoskoForm')?.addEventListener('click', () => {
        document.getElementById('skFormPoskoHeading').textContent = 'Tambah Posko Baru';
        document.getElementById('skPoskoId').value = '0';
        document.getElementById('skFormPosko').reset();
        document.getElementById('skPoskoUrutan').value = (BOOT.poskos?.length || 0) + 1;
        document.getElementById('skPoskoGrupNo').value = (BOOT.poskos?.length || 0) + 1;
    });
    document.getElementById('skFormPosko')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            await apiFetch('/siaga-khusus/posko', {
                method: 'POST',
                json: {
                    id_posko: Number(document.getElementById('skPoskoId').value || 0),
                    id_periode: BOOT.activePeriode.id_periode,
                    urutan_wa: Number(document.getElementById('skPoskoUrutan').value || 1),
                    nama_unit_wa: document.getElementById('skPoskoNamaWa').value.trim(),
                    tipe_update: document.getElementById('skPoskoTipe').value,
                    grup_pdf_no: Number(document.getElementById('skPoskoGrupNo').value || 1),
                    grup_pdf_nama: document.getElementById('skPoskoGrupNama').value.trim(),
                    label_personil_pdf: document.getElementById('skPoskoLabelPers').value.trim(),
                    lokasi_default: document.getElementById('skPoskoLokasi').value.trim(),
                    patroli_default: document.getElementById('skPoskoPatroli').value.trim(),
                    sub_posko_wa: document.getElementById('skPoskoSubWa').value.trim(),
                },
            });
            window.location.reload();
        } catch (err) {
            notify('error', 'Gagal menyimpan posko', err.message);
        }
    });

    // --- Helper Mode Wisata & Label Regu ---
    const WISATA_KEPADATAN_STYLES = {
        Sepi: 'border-slate-400 bg-slate-200 text-slate-800 dark:border-slate-500 dark:bg-slate-700 dark:text-slate-100',
        Normal: 'border-emerald-500 bg-emerald-100 text-emerald-800 dark:border-emerald-500/60 dark:bg-emerald-500/20 dark:text-emerald-200',
        Ramai: 'border-amber-500 bg-amber-100 text-amber-900 dark:border-amber-500/60 dark:bg-amber-500/20 dark:text-amber-200',
        Padat: 'border-rose-500 bg-rose-100 text-rose-800 dark:border-rose-500/60 dark:bg-rose-500/20 dark:text-rose-200',
    };
    const WISATA_INACTIVE_STYLE = 'border-slate-300 bg-white text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';

    function isGenericShiftLabel(s) {
        const t = String(s || '').trim();
        return !t || /^shift(?:\s*\d+)?$/i.test(t);
    }

    function getLaporanReguLabel(lap) {
        if (!lap) return 'Regu Siaga';
        const regu = String(lap.personil_regu || '').trim();
        if (regu) return regu;
        const sl = String(lap.shift_label || '').trim();
        if (!isGenericShiftLabel(sl)) return sl;
        const tempat = String(lap.tempat || '').trim();
        if (tempat) return tempat;
        return 'Regu Siaga';
    }

    function formatUpdateModeLabel(mode) {
        const m = String(mode || 'pelabuhan').toLowerCase();
        if (m === 'bandara') return 'Bandara';
        if (m === 'terminal') return 'Terminal';
        if (m === 'wisata') return 'Obj. Wisata';
        return 'Pelabuhan';
    }

    function normalizeWisataKepadatanClient(raw) {
        const t = String(raw || '').trim();
        if (/^sepi$/i.test(t)) return 'Sepi';
        if (/^normal$/i.test(t)) return 'Normal';
        if (/^ramai$/i.test(t)) return 'Ramai';
        if (/^padat$/i.test(t)) return 'Padat';
        if (/\b(?:padat|membludak|penuh|sangat\s+ramai|crowded)\b/i.test(t)) return 'Padat';
        if (/\b(?:ramai|meningkat|cukup\s+ramai|banyak)\b/i.test(t)) return 'Ramai';
        if (/\b(?:sepi|lengang|sedikit|minim|kosong)\b/i.test(t)) return 'Sepi';
        return 'Normal';
    }

    function setWisataKepadatan(level) {
        const norm = normalizeWisataKepadatanClient(level);
        const hidden = document.getElementById('skWstKepadatan');
        if (hidden) hidden.value = norm;
        document.querySelectorAll('[data-wisata-kepadatan]').forEach((btn) => {
            const active = btn.dataset.wisataKepadatan === norm;
            btn.setAttribute('aria-checked', active ? 'true' : 'false');
            btn.className = `sk-wst-level-btn h-9 rounded-lg border text-xs font-bold transition cursor-pointer ${active ? (WISATA_KEPADATAN_STYLES[norm] || WISATA_KEPADATAN_STYLES.Normal) : WISATA_INACTIVE_STYLE}`;
        });
    }
    document.querySelectorAll('[data-wisata-kepadatan]').forEach((btn) => {
        btn.addEventListener('click', () => setWisataKepadatan(btn.dataset.wisataKepadatan));
    });

    // --- Modal Laporan Regu & Dynamic Rows ---
    let attachedDok = [];
    let lastParsedKehadiran = [];

    function syncUpdateModeUi() {
        const mode = document.getElementById('skLapUpdateMode')?.value || 'pelabuhan';
        const b = document.getElementById('skUpdBandara');
        const p = document.getElementById('skUpdPelabuhan');
        const t = document.getElementById('skUpdTerminal');
        const w = document.getElementById('skUpdWisata');
        if (b) { b.classList.toggle('hidden', mode !== 'bandara'); b.classList.toggle('grid', mode === 'bandara'); }
        if (p) { p.classList.toggle('hidden', mode !== 'pelabuhan'); }
        if (t) { t.classList.toggle('hidden', mode !== 'terminal'); }
        if (w) { w.classList.toggle('hidden', mode !== 'wisata'); }
    }
    document.getElementById('skLapUpdateMode')?.addEventListener('change', syncUpdateModeUi);

    function addTimelineRow(jam = '', uraian = '') {
        const box = document.getElementById('skTimelineList');
        if (!box) return;
        const row = document.createElement('div');
        row.className = 'flex items-center gap-2 sk-tl-row';
        row.innerHTML = `
            <input type="text" placeholder="08.00" aria-label="Jam kegiatan" value="${esc(jam)}" class="sk-tl-jam w-24 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-2.5 py-1.5">
            <input type="text" placeholder="Uraian kegiatan..." aria-label="Uraian kegiatan" value="${esc(uraian)}" class="sk-tl-uraian flex-1 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-2.5 py-1.5">
            <button type="button" class="px-2 py-1 text-rose-600 font-bold cursor-pointer" aria-label="Hapus baris">&times;</button>
        `;
        row.querySelector('button').addEventListener('click', () => row.remove());
        box.appendChild(row);
    }

    function addPotensiRow(instansi = '', jumlah = '') {
        const box = document.getElementById('skPotensiList');
        if (!box) return;
        const row = document.createElement('div');
        row.className = 'flex items-center gap-2 sk-pt-row';
        row.innerHTML = `
            <input type="text" placeholder="Basarnas / TNI / POLRI / ..." aria-label="Nama instansi" value="${esc(instansi)}" class="sk-pt-inst flex-1 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-2.5 py-1.5">
            <input type="number" min="0" placeholder="Org" aria-label="Jumlah personil" value="${esc(jumlah)}" class="sk-pt-jml w-20 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-2.5 py-1.5">
            <button type="button" class="px-2 py-1 text-rose-600 font-bold cursor-pointer" aria-label="Hapus instansi">&times;</button>
        `;
        row.querySelector('button').addEventListener('click', () => row.remove());
        box.appendChild(row);
    }

    function addAlutRow(nama = '', jumlah = 1, satuan = 'Unit') {
        const box = document.getElementById('skAlutList');
        if (!box) return;
        const row = document.createElement('div');
        row.className = 'flex items-center gap-2 sk-al-row';
        row.innerHTML = `
            <input type="text" list="skMasterAlutList" placeholder="Nama alut / palsar" aria-label="Nama alut" value="${esc(nama)}" class="sk-al-nama flex-1 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-2.5 py-1.5">
            <input type="number" min="0" aria-label="Jumlah alut" value="${esc(jumlah)}" class="sk-al-jml w-20 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-2.5 py-1.5">
            <input type="text" aria-label="Satuan alut" value="${esc(satuan || 'Unit')}" placeholder="Unit" class="sk-al-sat w-20 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-2.5 py-1.5">
            <button type="button" class="px-2 py-1 text-rose-600 font-bold cursor-pointer" aria-label="Hapus alut">&times;</button>
        `;
        row.querySelector('button').addEventListener('click', () => row.remove());
        box.appendChild(row);
    }

    function addKapalRow(k = {}) {
        const box = document.getElementById('skKapalList');
        if (!box) return;
        const row = document.createElement('div');
        row.className = 'rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5 grid grid-cols-2 sm:grid-cols-4 gap-2 sk-kp-row';
        row.innerHTML = `
            <input type="text" placeholder="Nama Kapal (KM...)" aria-label="Nama kapal" value="${esc(k.nama || '')}" class="sk-kp-nama col-span-2 rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
            <input type="text" placeholder="Status (Tiba/Berangkat)" aria-label="Status kapal" value="${esc(k.status || 'Berangkat')}" class="sk-kp-status rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
            <div class="flex gap-1">
                <input type="text" placeholder="Jam" aria-label="Jam kapal" value="${esc(k.jam || '')}" class="sk-kp-jam w-full rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
                <button type="button" class="px-2 text-rose-600 font-bold cursor-pointer" aria-label="Hapus kapal">&times;</button>
            </div>
            <input type="text" placeholder="Rute" aria-label="Rute kapal" value="${esc(k.rute || '')}" class="sk-kp-rute col-span-2 sm:col-span-1 rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
            <input type="text" placeholder="Naik" aria-label="Penumpang naik" value="${esc(k.naik || '')}" class="sk-kp-naik rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
            <input type="text" placeholder="Turun" aria-label="Penumpang turun" value="${esc(k.turun || '')}" class="sk-kp-turun rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
            <div class="grid grid-cols-2 gap-1">
                <input type="text" placeholder="Lanjut" aria-label="Penumpang lanjut" value="${esc(k.lanjut || '')}" class="sk-kp-lanjut rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
                <input type="text" placeholder="Kend." aria-label="Jumlah kendaraan" value="${esc(k.kendaraan || '')}" class="sk-kp-kend rounded border border-slate-300 dark:border-slate-600 px-2 py-1 bg-white dark:bg-slate-800">
            </div>
        `;
        row.querySelector('button').addEventListener('click', () => row.remove());
        box.appendChild(row);
    }

    function renderAttachedDok() {
        const box = document.getElementById('skDokAttachedList');
        if (!box) return;
        if (!attachedDok.length) {
            box.innerHTML = '<p class="text-[11px] italic text-slate-400">Belum ada kolase terlampir pada laporan ini.</p>';
            return;
        }
        const eyeIcon = (window.SkStudioPicker && window.SkStudioPicker.EYE_SVG) || '&#128065;';
        box.innerHTML = attachedDok.map((d, idx) => `
            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 px-2.5 py-2">
                <span class="w-5 text-center text-[11px] font-mono text-slate-400 shrink-0">${idx + 1}</span>
                <div class="flex-1 min-w-[200px] grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input type="text" aria-label="Lokasi dokumentasi" data-dok-idx="${idx}" data-dok-field="lokasi" value="${esc(d.lokasi || '')}" placeholder="LOKASI : Pelabuhan..." class="rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1 text-[11px]">
                    <input type="text" aria-label="Judul dokumentasi" data-dok-idx="${idx}" data-dok-field="judul" value="${esc(d.judul || '')}" placeholder="Judul / keterangan singkat" class="rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1 text-[11px]">
                </div>
                <button type="button" data-dok-eye="${idx}" class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 hover:bg-indigo-50 text-indigo-600 dark:text-indigo-300 cursor-pointer shrink-0" title="Lihat pratinjau gambar" aria-label="Lihat pratinjau gambar">${eyeIcon}</button>
                <button type="button" data-dok-rm="${idx}" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 hover:bg-rose-200 dark:hover:bg-rose-500/30 font-bold cursor-pointer shrink-0" title="Hapus kolase" aria-label="Hapus kolase">${TRASH_SVG}</button>
            </div>
        `).join('');
        box.querySelectorAll('[data-dok-field]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const i = Number(inp.dataset.dokIdx);
                if (attachedDok[i]) attachedDok[i][inp.dataset.dokField] = inp.value;
            });
        });
        box.querySelectorAll('[data-dok-eye]').forEach((b) => {
            b.addEventListener('click', () => {
                const d = attachedDok[Number(b.dataset.dokEye)];
                if (!d || !window.SkStudioPicker) return;
                window.SkStudioPicker.previewImage({
                    url: `${BASE}/${String(d.path || '').replace(/^\/+/, '')}`,
                    title: d.judul || 'Kolase Dokumentasi',
                    subtitle: d.lokasi || d.path || '',
                    canPick: false,
                });
            });
        });
        box.querySelectorAll('[data-dok-rm]').forEach((b) => {
            b.addEventListener('click', () => {
                attachedDok.splice(Number(b.dataset.dokRm), 1);
                renderAttachedDok();
            });
        });
    }

    function applyLaporanToForm(lap, isNewCopy = false) {
        document.getElementById('skLapId').value = isNewCopy ? '0' : (lap.id_laporan || '0');
        if (lap.id_posko) document.getElementById('skLapPosko').value = String(lap.id_posko);
        const lapTglEl = document.getElementById('skLapTanggal');
        if (lapTglEl) {
            const { min, max } = getPeriodeBounds(BOOT.activePeriode);
            const effMin = (!IS_ADMIN && TODAY_DATE && (!min || TODAY_DATE > min)) ? TODAY_DATE : min;
            if (effMin) lapTglEl.min = effMin; else lapTglEl.removeAttribute('min');
            if (max) lapTglEl.max = max; else lapTglEl.removeAttribute('max');
            if (!isNewCopy && lap.tanggal) lapTglEl.value = clampToPeriodeDate(lap.tanggal, BOOT.activePeriode);
            else if (lapTglEl.value) lapTglEl.value = clampToPeriodeDate(lapTglEl.value, BOOT.activePeriode);
        }
        document.getElementById('skLapShiftKe').value = lap.shift_ke || 0;
        document.getElementById('skLapMulai').value = lap.waktu_mulai || '08.00';
        document.getElementById('skLapSelesai').value = lap.waktu_selesai || '16.00';
        document.getElementById('skLapRenops').value = lap.renops_status || 'Sesuai';
        document.getElementById('skLapTempat').value = lap.tempat || '';
        document.getElementById('skLapPatroli').value = lap.patroli_keterangan || '';
        const reguClean = String(lap.personil_regu || '').trim() || (!isGenericShiftLabel(lap.shift_label) ? String(lap.shift_label || '').trim() : '');
        document.getElementById('skLapRegu').value = reguClean;
        document.getElementById('skLapCuaca').value = lap.cuaca || 'Cerah';
        document.getElementById('skLapPersonilNama').value = (lap.personil_nama || []).join('\n');
        document.getElementById('skLapHasil').value = lap.hasil_kegiatan || '';
        document.getElementById('skLapKesehatan').value = lap.kondisi_kesehatan || 'Personil PAM dalam keadaan baik dan sehat.';
        if (lap.raw_wa_import) document.getElementById('skRawWaText').value = lap.raw_wa_import;
        lastParsedKehadiran = Array.isArray(lap.personil_kehadiran) ? lap.personil_kehadiran : [];

        document.getElementById('skTimelineList').innerHTML = '';
        (lap.timeline || []).forEach((t) => addTimelineRow(t.jam || '', t.uraian || ''));
        if (!(lap.timeline || []).length) addTimelineRow('08.00', '');

        document.getElementById('skPotensiList').innerHTML = '';
        (lap.potensi || []).forEach((p) => addPotensiRow(p.instansi || '', p.jumlah ?? ''));
        if (!(lap.potensi || []).length) addPotensiRow('Basarnas', '');

        document.getElementById('skAlutList').innerHTML = '';
        (lap.alut || []).forEach((a) => addAlutRow(a.nama || '', a.jumlah ?? 1, a.satuan || 'Unit'));

        const mode = lap.update_mode || 'pelabuhan';
        document.getElementById('skLapUpdateMode').value = mode;
        const upd = lap.update || {};
        document.getElementById('skBdrDatangPes').value = upd.kedatangan_pesawat || '';
        document.getElementById('skBdrDatangPnp').value = upd.kedatangan_penumpang || '';
        document.getElementById('skBdrBrktPes').value = upd.keberangkatan_pesawat || '';
        document.getElementById('skBdrBrktPnp').value = upd.keberangkatan_penumpang || '';
        document.getElementById('skBdrExtraPes').value = upd.extra_pesawat || '';
        document.getElementById('skBdrExtraPnp').value = upd.extra_penumpang || '';
        document.getElementById('skBdrCatatan').value = mode === 'bandara' ? (upd.catatan || '') : '';
        document.getElementById('skPlbCatatan').value = mode === 'pelabuhan' ? (upd.catatan || '') : '';
        document.getElementById('skTrmNarasi').value = mode === 'terminal' ? (upd.narasi || '') : '';
        setWisataKepadatan(mode === 'wisata' ? (upd.kepadatan || 'Normal') : 'Normal');
        const wstKetEl = document.getElementById('skWstKeterangan');
        if (wstKetEl) wstKetEl.value = mode === 'wisata' ? (upd.keterangan || '') : '';
        document.getElementById('skKapalList').innerHTML = '';
        if (mode === 'pelabuhan') (upd.kapal || []).forEach((kp) => addKapalRow(kp));
        syncUpdateModeUi();

        attachedDok = isNewCopy ? [] : JSON.parse(JSON.stringify(lap.dokumentasi || []));
        renderAttachedDok();
    }

    function openNewShiftModal(poskoId, allowAutoSwitchPosko = false) {
        if (!CAN_MODIFY_DATE) {
            return notify('warning', 'Mode Lihat Saja', 'Akun selain administrator tidak dapat menambah atau mengubah laporan pada hari yang sudah berlalu.');
        }
        const p = (BOOT.poskos || []).find((x) => Number(x.id_posko) === Number(poskoId)) || (BOOT.poskos || [])[0];
        document.getElementById('skModalLaporanTitle').textContent = 'Input Laporan Regu / Posko';
        document.getElementById('skRawWaText').value = '';
        document.getElementById('skParseFeedback').textContent = '';
        resetButtonVisual(document.getElementById('btnSkRunParse'));
        resetButtonVisual(document.getElementById('btnSkRunParseAi'));
        const chkAllow = document.getElementById('skParseAllowChangePosko');
        if (chkAllow) chkAllow.checked = !!allowAutoSwitchPosko;

        applyLaporanToForm({
            id_laporan: 0,
            id_posko: p?.id_posko || 0,
            tanggal: BOOT.selectedDate,
            shift_ke: 0,
            personil_regu: '',
            waktu_mulai: '08.00',
            waktu_selesai: '16.00',
            tempat: p?.lokasi_default || '',
            patroli_keterangan: p?.patroli_default || '',
            update_mode: p?.tipe_update || 'pelabuhan',
            update: p?.tipe_update === 'wisata' ? { kepadatan: 'Normal', keterangan: '' } : {},
            timeline: [{ jam: '08.00', uraian: '' }],
            potensi: [{ instansi: 'Basarnas', jumlah: '' }],
            alut: [],
            personil_nama: [],
            dokumentasi: [],
        });
        openModal('skModalLaporan');
    }

    document.getElementById('btnSkAddTimeline')?.addEventListener('click', () => addTimelineRow());
    document.getElementById('btnSkAddPotensi')?.addEventListener('click', () => addPotensiRow());
    document.getElementById('btnSkAddAlut')?.addEventListener('click', () => addAlutRow());
    document.getElementById('btnSkAddKapal')?.addEventListener('click', () => addKapalRow());

    document.getElementById('btnSkLoadRosterToday')?.addEventListener('click', () => {
        const pid = Number(document.getElementById('skLapPosko').value || 0);
        const info = (currentAttendance.by_posko && currentAttendance.by_posko[pid]) || null;
        if (!info || !(info.names || []).length) {
            return notify('warning', 'Roster Kosong', 'Belum ada petugas terjadwal untuk posko ini pada tanggal ini.');
        }
        document.getElementById('skLapRegu').value = (info.regus || []).join(', ');
        document.getElementById('skLapPersonilNama').value = (info.names || []).join('\n');
        // Update jumlah Basarnas bila baris ada
        const ptRows = Array.from(document.querySelectorAll('.sk-pt-row'));
        const basRow = ptRows.find((r) => r.querySelector('.sk-pt-inst').value.toLowerCase().includes('basarnas'));
        if (basRow) {
            basRow.querySelector('.sk-pt-jml').value = String(info.hadir_count || info.names.length);
        } else {
            addPotensiRow('Basarnas', info.hadir_count || info.names.length);
        }
        notify('success', 'Dimuat dari Jadwal', `${info.names.length} petugas terjadwal berhasil diisikan.`);
    });

    document.getElementById('skLapPosko')?.addEventListener('change', (e) => {
        if (Number(document.getElementById('skLapId').value) > 0) return;
        const opt = e.target.options[e.target.selectedIndex];
        if (!opt) return;
        document.getElementById('skLapUpdateMode').value = opt.dataset.tipe || 'pelabuhan';
        if (!document.getElementById('skLapTempat').value) document.getElementById('skLapTempat').value = opt.dataset.lokasi || '';
        if (!document.getElementById('skLapPatroli').value) document.getElementById('skLapPatroli').value = opt.dataset.patroli || '';
        syncUpdateModeUi();
    });

    document.getElementById('btnSkOpenSmartParse')?.addEventListener('click', () => {
        openNewShiftModal(BOOT.poskos?.[0]?.id_posko || 0, true);
        setTimeout(() => document.getElementById('skRawWaText')?.focus(), 80);
    });
    document.getElementById('btnSkAddShiftGeneric')?.addEventListener('click', () => openNewShiftModal(BOOT.poskos?.[0]?.id_posko || 0, true));
    document.querySelectorAll('.sk-btn-add-posko-shift').forEach((b) => {
        b.addEventListener('click', () => openNewShiftModal(b.dataset.poskoId, false));
    });
    document.querySelectorAll('.sk-btn-edit-shift').forEach((b) => {
        b.addEventListener('click', () => {
            const lap = (BOOT.allLaporan || []).find((x) => Number(x.id_laporan) === Number(b.dataset.id));
            if (!lap) return;
            document.getElementById('skModalLaporanTitle').textContent = `Edit Laporan — ${getLaporanReguLabel(lap)}`;
            const chkAllow = document.getElementById('skParseAllowChangePosko');
            if (chkAllow) chkAllow.checked = false;
            applyLaporanToForm(lap, false);
            openModal('skModalLaporan');
        });
    });
    document.querySelectorAll('.sk-btn-del-shift').forEach((b) => {
        b.addEventListener('click', async () => {
            if (!(await confirmAction('Hapus Laporan Regu?', 'Apakah Anda yakin ingin menghapus laporan regu ini?', 'Ya, Hapus'))) return;
            try {
                await apiFetch(`/siaga-khusus/laporan/${b.dataset.id}`, { method: 'DELETE' });
                window.location.reload();
            } catch (err) {
                notify('error', 'Gagal menghapus laporan', err.message);
            }
        });
    });

    // Smart Ekstrak (Lokal Regex / Smart Analis)
    document.getElementById('skRawWaText')?.addEventListener('input', () => {
        resetButtonVisual(document.getElementById('btnSkRunParse'));
        resetButtonVisual(document.getElementById('btnSkRunParseAi'));
    });

    async function runSmartParse(mode) {
        const raw = document.getElementById('skRawWaText').value.trim();
        if (!raw) return notify('warning', 'Teks kosong', 'Tempelkan teks laporan WA terlebih dahulu.');
        const allowSwitch = !!document.getElementById('skParseAllowChangePosko')?.checked;
        const lockedPoskoId = allowSwitch ? null : Number(document.getElementById('skLapPosko').value || 0);
        const btn = mode === 'ai' ? document.getElementById('btnSkRunParseAi') : document.getElementById('btnSkRunParse');
        const otherBtn = mode === 'ai' ? document.getElementById('btnSkRunParse') : document.getElementById('btnSkRunParseAi');
        resetButtonVisual(otherBtn);
        setButtonLoading(btn, true, mode === 'ai' ? 'Memproses Smart Ekstrak...' : 'Mengekstrak...');
        let okParse = false;
        try {
            const res = await apiFetch('/siaga-khusus/parse-wa', {
                method: 'POST',
                json: {
                    id_periode: BOOT.activePeriode.id_periode,
                    tanggal: document.getElementById('skLapTanggal')?.value || BOOT.selectedDate,
                    raw_text: raw,
                    mode,
                    locked_posko_id: lockedPoskoId,
                },
            });
            const p = res.parsed || {};
            const keepId = document.getElementById('skLapId').value;
            const keepPosko = document.getElementById('skLapPosko').value;
            const keepShift = document.getElementById('skLapShiftKe').value;
            const currentLapDate = clampToPeriodeDate(document.getElementById('skLapTanggal').value || BOOT.selectedDate, BOOT.activePeriode);
            const parsedDate = p.tanggal || '';
            const outOfRange = Boolean(res.parsed_date_out_of_range) || (parsedDate !== '' && !isDateWithinPeriode(parsedDate, BOOT.activePeriode));
            const safeDate = (!outOfRange && parsedDate) ? parsedDate : currentLapDate;
            applyLaporanToForm(Object.assign({
                id_posko: allowSwitch ? (p.matched_posko_id || keepPosko) : keepPosko,
                tanggal: safeDate,
                shift_ke: Number(keepShift || 0),
                raw_wa_import: raw,
            }, p, { tanggal: safeDate }, allowSwitch ? {} : { matched_posko_id: Number(keepPosko), id_posko: Number(keepPosko) }), keepId === '0');
            document.getElementById('skLapId').value = keepId;
            if (!allowSwitch) document.getElementById('skLapPosko').value = keepPosko;

            const srcInfo = res.engine === 'ai'
                ? `Smart Analis (${res.provider_label}${res.model ? ' / ' + res.model : ''})`
                : (res.provider_label || 'Ekstrak Cepat Lokal');
            const noteStr = res.notice ? ` — ${res.notice}` : '';
            const rangeWarnStr = outOfRange && parsedDate
                ? ` [Peringatan: tanggal WA ${parsedDate} di luar rentang periode (${getPeriodeBounds().min} s.d. ${getPeriodeBounds().max}); tanggal form dipertahankan ${safeDate}]`
                : '';
            const matchedStr = Number(res.personil_matched_count || 0) > 0 ? `, ${res.personil_matched_count} nama dicocokkan ke jadwal` : '';
            const kapalCount = (p.update_mode === 'pelabuhan' && Array.isArray(p.update?.kapal)) ? p.update.kapal.length : 0;
            const kapalStr = kapalCount > 0 ? `, ${kapalCount} kapal` : '';
            const wisataStr = (p.update_mode === 'wisata' && p.update?.kepadatan) ? ` (${p.update.kepadatan})` : '';
            const persStr = `, ${(p.personil_nama || []).length} personil`;
            document.getElementById('skParseFeedback').textContent = `[${srcInfo}] Berhasil diekstrak: ${(p.timeline || []).length} kegiatan, ${(p.potensi || []).length} potensi${persStr}${kapalStr}, ${(p.alut || []).length} alut, mode: ${p.update_mode || '-'}${wisataStr}${matchedStr}${noteStr}${rangeWarnStr}`;
            okParse = true;
            setButtonSuccess(btn, mode === 'ai' ? 'Smart Ekstrak Selesai' : 'Ekstrak Selesai');
        } catch (err) {
            notify('error', 'Smart Ekstrak gagal', err.message);
        } finally {
            if (!okParse) {
                setButtonLoading(btn, false);
            }
        }
    }
    document.getElementById('btnSkRunParse')?.addEventListener('click', () => runSmartParse('regex'));
    document.getElementById('btnSkRunParseAi')?.addEventListener('click', () => runSmartParse('ai'));

    // Salin Pola Kemarin
    document.getElementById('btnSkCopyPrev')?.addEventListener('click', async () => {
        try {
            const res = await apiFetch('/siaga-khusus/laporan/copy-prev', {
                method: 'POST',
                json: {
                    id_periode: BOOT.activePeriode.id_periode,
                    id_posko: Number(document.getElementById('skLapPosko').value || 0),
                    tanggal: document.getElementById('skLapTanggal').value,
                },
            });
            applyLaporanToForm(res.laporan, true);
            notify('success', 'Disalin', 'Pola laporan kemarin berhasil dimuat (tanpa kolase lama).');
        } catch (err) {
            notify('warning', 'Tidak ditemukan', err.message);
        }
    });

    // Upload Kolase
    document.getElementById('skKolaseFileInput')?.addEventListener('change', async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await apiFetch('/siaga-khusus/upload-kolase', { method: 'POST', body: fd });
            const lokasiDefault = document.getElementById('skLapTempat').value.trim();
            attachedDok.push({ path: res.file.path, lokasi: lokasiDefault, judul: '', source: 'upload' });
            renderAttachedDok();
            e.target.value = '';
        } catch (err) {
            notify('error', 'Gagal unggah kolase', err.message);
        }
    });

    // Studio Dokumentasi Picker (Mode List Hemat Ruang + Ikon Mata Pratinjau)
    document.getElementById('btnSkToggleStudioPicker')?.addEventListener('click', () => {
        if (!window.SkStudioPicker) return;
        window.SkStudioPicker.open({
            baseUrl: BASE,
            initialItems: BOOT.studioCollages || [],
            attachedPaths: attachedDok.map((d) => d.path),
            titleSubtitle: 'Pilih kolase gambar untuk dilampirkan ke laporan regu ini',
            onPick: (it) => {
                const p = String(it.path || '').replace(/^\/+/, '');
                if (p && !attachedDok.some((d) => String(d.path || '').replace(/^\/+/, '') === p)) {
                    attachedDok.push({
                        path: p,
                        lokasi: document.getElementById('skLapTempat').value.trim(),
                        judul: it.judul || '',
                        source: 'studio',
                    });
                    renderAttachedDok();
                }
            },
        });
    });

    // Submit Laporan Regu
    document.getElementById('skFormLaporan')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const lapDateVal = document.getElementById('skLapTanggal').value;
        if (!isDateWithinPeriode(lapDateVal, BOOT.activePeriode)) {
            const { min, max } = getPeriodeBounds(BOOT.activePeriode);
            return notify('warning', 'Tanggal di luar periode', `Tanggal laporan (${lapDateVal}) harus berada dalam rentang periode ${min} s.d. ${max}.`);
        }
        if (!IS_ADMIN && TODAY_DATE && lapDateVal < TODAY_DATE) {
            return notify('warning', 'Hari Sudah Berlalu', `Akun selain administrator tidak dapat menambah atau mengubah laporan pada tanggal ${lapDateVal}.`);
        }
        const btn = document.getElementById('btnSkSaveLaporan');
        if (btn) btn.disabled = true;

        const timeline = Array.from(document.querySelectorAll('.sk-tl-row')).map((r) => ({
            jam: r.querySelector('.sk-tl-jam').value.trim(),
            uraian: r.querySelector('.sk-tl-uraian').value.trim(),
        })).filter((x) => x.jam || x.uraian);

        const potensi = Array.from(document.querySelectorAll('.sk-pt-row')).map((r) => ({
            instansi: r.querySelector('.sk-pt-inst').value.trim(),
            jumlah: Number(r.querySelector('.sk-pt-jml').value || 0),
        })).filter((x) => x.instansi);

        const alut = Array.from(document.querySelectorAll('.sk-al-row')).map((r) => ({
            nama: r.querySelector('.sk-al-nama').value.trim(),
            jumlah: Number(r.querySelector('.sk-al-jml').value || 1),
            satuan: r.querySelector('.sk-al-sat').value.trim() || 'Unit',
        })).filter((x) => x.nama);

        const mode = document.getElementById('skLapUpdateMode').value;
        let update = {};
        if (mode === 'bandara') {
            update = {
                kedatangan_pesawat: document.getElementById('skBdrDatangPes').value.trim(),
                kedatangan_penumpang: document.getElementById('skBdrDatangPnp').value.trim(),
                keberangkatan_pesawat: document.getElementById('skBdrBrktPes').value.trim(),
                keberangkatan_penumpang: document.getElementById('skBdrBrktPnp').value.trim(),
                extra_pesawat: document.getElementById('skBdrExtraPes').value.trim(),
                extra_penumpang: document.getElementById('skBdrExtraPnp').value.trim(),
                catatan: document.getElementById('skBdrCatatan').value.trim(),
            };
        } else if (mode === 'terminal') {
            update = { narasi: document.getElementById('skTrmNarasi').value.trim() };
        } else if (mode === 'wisata') {
            update = {
                kepadatan: document.getElementById('skWstKepadatan')?.value || 'Normal',
                keterangan: document.getElementById('skWstKeterangan')?.value.trim() || '',
            };
        } else {
            update = {
                kapal: Array.from(document.querySelectorAll('.sk-kp-row')).map((r) => ({
                    nama: r.querySelector('.sk-kp-nama').value.trim(),
                    status: r.querySelector('.sk-kp-status').value.trim(),
                    jam: r.querySelector('.sk-kp-jam').value.trim(),
                    rute: r.querySelector('.sk-kp-rute').value.trim(),
                    naik: r.querySelector('.sk-kp-naik').value.trim(),
                    turun: r.querySelector('.sk-kp-turun').value.trim(),
                    lanjut: r.querySelector('.sk-kp-lanjut').value.trim(),
                    kendaraan: r.querySelector('.sk-kp-kend').value.trim(),
                })).filter((k) => k.nama),
                catatan: document.getElementById('skPlbCatatan').value.trim(),
            };
        }

        const personilNama = document.getElementById('skLapPersonilNama').value
            .split(/\r?\n/).map((s) => s.trim()).filter(Boolean);

        try {
            await apiFetch('/siaga-khusus/laporan', {
                method: 'POST',
                json: {
                    id_laporan: Number(document.getElementById('skLapId').value || 0),
                    id_periode: BOOT.activePeriode.id_periode,
                    id_posko: Number(document.getElementById('skLapPosko').value || 0),
                    tanggal: document.getElementById('skLapTanggal').value,
                    shift_ke: Number(document.getElementById('skLapShiftKe')?.value || 0),
                    shift_label: '',
                    waktu_mulai: document.getElementById('skLapMulai').value.trim(),
                    waktu_selesai: document.getElementById('skLapSelesai').value.trim(),
                    renops_status: document.getElementById('skLapRenops').value.trim(),
                    tempat: document.getElementById('skLapTempat').value.trim(),
                    patroli_keterangan: document.getElementById('skLapPatroli').value.trim(),
                    timeline,
                    potensi,
                    personil_regu: document.getElementById('skLapRegu').value.trim(),
                    personil_nama: personilNama,
                    personil_kehadiran: lastParsedKehadiran,
                    update_mode: mode,
                    update,
                    alut,
                    cuaca: document.getElementById('skLapCuaca').value.trim(),
                    hasil_kegiatan: document.getElementById('skLapHasil').value.trim(),
                    kondisi_kesehatan: document.getElementById('skLapKesehatan').value.trim(),
                    dokumentasi: attachedDok,
                    raw_wa_import: document.getElementById('skRawWaText').value,
                },
            });
            window.location.href = `${BASE}/siaga_khusus.php?id_periode=${encodeURIComponent(BOOT.activePeriode.id_periode)}&tanggal=${encodeURIComponent(document.getElementById('skLapTanggal').value)}`;
        } catch (err) {
            notify('error', 'Gagal menyimpan laporan', err.message);
            if (btn) btn.disabled = false;
        }
    });

    // Hapus dokumen terbit terbaru langsung dari badge header
    document.getElementById('btnSkDelLatestTerbit')?.addEventListener('click', async (e) => {
        if (!CAN_DELETE_PUBLISHED) {
            return notify('warning', 'Akses Dibatasi', 'Hanya administrator yang dapat menghapus dokumen Siaga SAR Khusus yang telah terbit.');
        }
        const btn = e.currentTarget;
        const idDokumen = Number(btn.dataset.idDokumen || 0);
        const versi = Number(btn.dataset.versi || 0);
        if (idDokumen <= 0) return;
        const desc = `Versi TERBIT v${versi} akan dihapus permanen beserta berkas kolase bekunya dan tautan QR tidak lagi berlaku.`;
        let confirmed = false;
        if (typeof Swal !== 'undefined') {
            const res = await Swal.fire({
                icon: 'warning',
                title: `Hapus Dokumen Terbit v${versi}?`,
                text: desc,
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#EF4444',
                reverseButtons: true,
                allowOutsideClick: false,
            });
            confirmed = Boolean(res.isConfirmed);
        } else {
            confirmed = confirm(`Hapus dokumen terbit v${versi}?\n${desc}`);
        }
        if (!confirmed) return;
        btn.disabled = true;
        try {
            await apiFetch(`/siaga-khusus/dokumen/${idDokumen}`, { method: 'DELETE' });
            window.location.reload();
        } catch (err) {
            notify('error', 'Gagal menghapus dokumen terbit', err.message);
            btn.disabled = false;
        }
    });

    // --- Sub-Halaman Khusus Dokumentasi (Tab Dokumentasi) ---
    let dokFilterPoskoId = 0;

    function toRomanLocal(n) {
        const map = [[10, 'X'], [9, 'IX'], [5, 'V'], [4, 'IV'], [1, 'I']];
        let num = Math.max(1, Number(n) || 1);
        let out = '';
        map.forEach(([v, s]) => { while (num >= v) { out += s; num -= v; } });
        return out;
    }

    function getAllDokEntries() {
        const poskoById = new Map((BOOT.poskos || []).map((pk) => [Number(pk.id_posko), pk]));
        const out = [];
        (BOOT.allLaporan || []).forEach((lap) => {
            const pid = Number(lap.id_posko);
            const pk = poskoById.get(pid) || {};
            const roman = toRomanLocal(pk.urutan_wa || 1);
            const unitName = String(pk.nama_unit_wa || `Posko #${pid}`);
            const shiftLabel = getLaporanReguLabel(lap);
            (lap.dokumentasi || []).forEach((d) => {
                const rel = String(d.path || '').replace(/^\/+/, '');
                if (!rel) return;
                out.push({
                    id_laporan: Number(lap.id_laporan),
                    id_posko: pid,
                    roman,
                    unit_name: unitName,
                    shift_label: shiftLabel,
                    waktu: `${lap.waktu_mulai || '08.00'}–${lap.waktu_selesai || '16.00'}`,
                    path: rel,
                    url: `${BASE}/${rel}`,
                    lokasi: String(d.lokasi || lap.tempat || pk.lokasi_default || unitName),
                    judul: String(d.judul || ''),
                    source: String(d.source || 'upload').toLowerCase() === 'studio' ? 'studio' : 'upload',
                });
            });
        });
        return out;
    }

    function syncDokTabShiftSelect() {
        const poskoSel = document.getElementById('skDokTabPoskoSelect');
        const shiftSel = document.getElementById('skDokTabShiftSelect');
        const lokInput = document.getElementById('skDokTabLokasiInput');
        if (!poskoSel || !shiftSel) return;
        const pid = Number(poskoSel.value || 0);
        const shifts = (BOOT.allLaporan || []).filter((l) => Number(l.id_posko) === pid);
        if (shifts.length) {
            shiftSel.innerHTML = shifts.map((s) => {
                const lbl = getLaporanReguLabel(s);
                const tmp = String(s.tempat || '').trim();
                const full = tmp && tmp.toLowerCase() !== lbl.toLowerCase() ? `${lbl} — ${tmp}` : lbl;
                return `<option value="${Number(s.id_laporan)}">${esc(full)}</option>`;
            }).join('');
        } else {
            shiftSel.innerHTML = '<option value="0">Laporan Baru (otomatis)</option>';
        }
        const opt = poskoSel.selectedOptions && poskoSel.selectedOptions[0];
        if (lokInput && opt && !lokInput.dataset.touched) {
            lokInput.placeholder = opt.dataset.lokasi || 'Otomatis dari lokasi posko...';
        }
        syncDokTabStudioLink();
    }

    function syncDokTabStudioLink() {
        const link = document.getElementById('btnSkDokTabCreateStudio');
        if (!link) return;
        const baseStudio = link.dataset.baseStudioUrl || `${BASE}/dokumentasi.php`;
        const poskoSel = document.getElementById('skDokTabPoskoSelect');
        const shiftSel = document.getElementById('skDokTabShiftSelect');
        const lokInput = document.getElementById('skDokTabLokasiInput');
        const idPeriode = Number(BOOT.activePeriode?.id_periode || 0);
        const tgl = String(BOOT.selectedDate || '');
        const hari = link.dataset.hari || 'SIAGA';
        const judul = link.dataset.judul || `Dok Giat Siaga SAR Khusus ${hari}`;
        const returnTo = link.dataset.returnTo || `/siaga_khusus.php?id_periode=${idPeriode}&tanggal=${encodeURIComponent(tgl)}&tab=dokumentasi`;

        const params = new URLSearchParams({
            action: 'create',
            mode: 'gabungan',
            tanggal: tgl,
            hari,
            judul,
            return_to: returnTo,
        });
        if (idPeriode > 0 && /^\d{4}-\d{2}-\d{2}$/.test(tgl)) {
            params.set('sk_id_periode', String(idPeriode));
            params.set('sk_tanggal', tgl);
        }
        const pid = Number(poskoSel?.value || 0);
        if (pid > 0) params.set('sk_id_posko', String(pid));
        const idLap = Number(shiftSel?.value || 0);
        if (idLap > 0) params.set('sk_id_laporan', String(idLap));
        const lok = (lokInput?.value || '').trim();
        if (lok !== '') params.set('sk_lokasi', lok);

        link.href = `${baseStudio}?${params.toString()}`;
    }

    function syncRingkasanAndCounters(entries) {
        const total = entries.length;
        const elDokTabCnt = document.getElementById('skDokTabBtnCount');
        if (elDokTabCnt) elDokTabCnt.textContent = String(total);
        const badge = document.getElementById('skDokTabCountBadge');
        if (badge) badge.textContent = `${total} berkas`;
    }

    function renderDokTab() {
        const filterBar = document.getElementById('skDokTabFilterBar');
        const grid = document.getElementById('skDokTabGrid');
        const empty = document.getElementById('skDokTabEmpty');
        if (!grid) return;

        const entries = getAllDokEntries();
        syncRingkasanAndCounters(entries);

        if (filterBar) {
            const countByPosko = new Map();
            entries.forEach((it) => countByPosko.set(it.id_posko, (countByPosko.get(it.id_posko) || 0) + 1));
            const allBtn = `<button type="button" data-dok-filter="0" class="sk-dok-filter-pill px-3 py-1 rounded-full text-[11px] font-bold transition cursor-pointer ${dokFilterPoskoId === 0 ? 'bg-slate-900 text-white dark:bg-orange-600' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'}">Semua Posko (${entries.length})</button>`;
            const poskoBtns = (BOOT.poskos || []).map((pk) => {
                const pid = Number(pk.id_posko);
                const cnt = countByPosko.get(pid) || 0;
                const active = dokFilterPoskoId === pid;
                return `<button type="button" data-dok-filter="${pid}" class="sk-dok-filter-pill px-3 py-1 rounded-full text-[11px] font-semibold transition cursor-pointer ${active ? 'bg-slate-900 text-white dark:bg-orange-600 font-bold' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'}">${esc(toRomanLocal(pk.urutan_wa))}. ${esc(pk.nama_unit_wa)} (${cnt})</button>`;
            }).join('');
            filterBar.innerHTML = allBtn + poskoBtns;
            filterBar.querySelectorAll('.sk-dok-filter-pill').forEach((btn) => {
                btn.addEventListener('click', () => {
                    dokFilterPoskoId = Number(btn.dataset.dokFilter || 0);
                    renderDokTab();
                });
            });
        }

        const filtered = dokFilterPoskoId > 0
            ? entries.filter((it) => it.id_posko === dokFilterPoskoId)
            : entries;

        if (!filtered.length) {
            grid.innerHTML = '';
            grid.classList.add('hidden');
            empty?.classList.remove('hidden');
            return;
        }

        grid.classList.remove('hidden');
        empty?.classList.add('hidden');

        grid.innerHTML = filtered.map((it, idx) => {
            const ext = (it.path.split('.').pop() || 'jpg').toLowerCase();
            const safeDl = `DOK_SIAGA_${it.lokasi.replace(/[^A-Za-z0-9]+/g, '_').replace(/^_+|_+$/g, '') || 'KOLASE'}.${ext}`;
            const srcBadge = it.source === 'studio'
                ? '<span class="px-1.5 py-0.5 rounded bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-300 text-[10px] font-bold uppercase">STUDIO</span>'
                : '<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 text-[10px] font-bold uppercase">UNGGAH</span>';
            return `<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 px-3.5 py-2.5 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition" data-dok-card-idx="${idx}">
                <div class="flex items-start sm:items-center gap-3 min-w-0 flex-1">
                    <span class="w-6 text-center font-mono text-[11px] font-bold text-slate-400 shrink-0">${idx + 1}.</span>
                    <div class="min-w-0 flex-1 space-y-0.5">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-1.5 py-0.5 rounded bg-orange-500/15 text-orange-700 dark:text-orange-300 border border-orange-500/25 font-mono text-[10px] font-bold">${esc(it.roman)} &bull; ${esc(it.shift_label)}</span>
                            ${srcBadge}
                            <span class="text-[11px] font-semibold text-slate-600 dark:text-slate-300 truncate">${esc(it.unit_name)}</span>
                        </div>
                        <button type="button" class="sk-dok-card-preview text-left text-xs font-bold text-slate-900 dark:text-white hover:text-orange-600 dark:hover:text-orange-400 hover:underline truncate max-w-full cursor-pointer" data-idx="${idx}">
                            LOKASI : ${esc(it.lokasi)}
                        </button>
                        ${it.judul ? `<p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">${esc(it.judul)}</p>` : ''}
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 shrink-0 pl-9 sm:pl-0">
                    <button type="button" class="sk-dok-card-preview inline-flex items-center gap-1 h-7 px-2.5 rounded-lg bg-orange-500/10 hover:bg-orange-600 text-orange-700 dark:text-orange-300 hover:text-white border border-orange-500/25 text-[11px] font-semibold transition cursor-pointer" data-idx="${idx}">${EYE_SVG}<span>Lihat</span></button>
                    ${CAN_MODIFY_DATE ? `<button type="button" class="sk-dok-card-edit inline-flex items-center gap-1 h-7 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-semibold transition cursor-pointer" data-idx="${idx}">${EDIT_SVG}<span>Edit</span></button>` : ''}
                    <a href="${esc(it.url)}" download="${esc(safeDl)}" class="inline-flex items-center gap-1 h-7 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-semibold transition no-underline">${DOWNLOAD_SVG}<span>Unduh</span></a>
                    ${CAN_MODIFY_DATE ? `<button type="button" class="sk-dok-card-rm inline-flex items-center gap-1 h-7 px-2.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white dark:bg-rose-500/15 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 text-[11px] font-semibold transition cursor-pointer" data-idx="${idx}">${TRASH_SVG}<span>Hapus</span></button>` : ''}
                </div>
            </div>`;
        }).join('');

        grid.querySelectorAll('.sk-dok-card-preview').forEach((btn) => {
            btn.addEventListener('click', () => {
                const it = filtered[Number(btn.dataset.idx)];
                if (!it || !window.SkStudioPicker) return;
                window.SkStudioPicker.previewImage({
                    url: it.url,
                    title: it.judul || `LOKASI : ${it.lokasi}`,
                    subtitle: `${it.roman}. ${it.unit_name} • ${it.shift_label}`,
                    canPick: false,
                });
            });
        });

        grid.querySelectorAll('.sk-dok-card-edit').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const it = filtered[Number(btn.dataset.idx)];
                if (!it) return;
                let nextLokasi = it.lokasi;
                let nextJudul = it.judul;
                if (typeof Swal !== 'undefined') {
                    const res = await Swal.fire({
                        title: 'Edit Keterangan Dokumentasi',
                        html: `<div class="text-left space-y-2.5 text-xs">
                            <div><label class="block font-bold mb-1">Lokasi</label><input id="swalDokLok" class="swal2-input !m-0 !w-full !text-xs" value="${esc(it.lokasi)}"></div>
                            <div><label class="block font-bold mb-1">Judul / Keterangan</label><input id="swalDokJdl" class="swal2-input !m-0 !w-full !text-xs" value="${esc(it.judul)}"></div>
                        </div>`,
                        showCancelButton: true,
                        confirmButtonText: 'Simpan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#ea580c',
                        reverseButtons: true,
                        allowOutsideClick: false,
                        preConfirm: () => ({
                            lokasi: document.getElementById('swalDokLok')?.value.trim() || '',
                            judul: document.getElementById('swalDokJdl')?.value.trim() || '',
                        }),
                    });
                    if (!res.isConfirmed || !res.value) return;
                    nextLokasi = res.value.lokasi;
                    nextJudul = res.value.judul;
                } else {
                    const lok = prompt('Lokasi dokumentasi:', it.lokasi);
                    if (lok === null) return;
                    const jdl = prompt('Judul / keterangan:', it.judul);
                    if (jdl === null) return;
                    nextLokasi = lok.trim();
                    nextJudul = jdl.trim();
                }
                try {
                    await apiFetch('/siaga-khusus/dokumen/dokumentasi', {
                        method: 'POST',
                        json: {
                            id_periode: BOOT.activePeriode.id_periode,
                            tanggal: BOOT.selectedDate,
                            id_posko: it.id_posko,
                            id_laporan: it.id_laporan,
                            op: 'update',
                            path: it.path,
                            lokasi: nextLokasi,
                            judul: nextJudul,
                        },
                    });
                    await refreshDashboardData();
                    notify('success', 'Tersimpan', 'Keterangan dokumentasi berhasil diperbarui.');
                } catch (err) {
                    notify('error', 'Gagal memperbarui', err.message);
                }
            });
        });

        grid.querySelectorAll('.sk-dok-card-rm').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const it = filtered[Number(btn.dataset.idx)];
                if (!it) return;
                let ok = false;
                if (typeof Swal !== 'undefined') {
                    const res = await Swal.fire({
                        icon: 'warning',
                        title: 'Lepas Dokumentasi Ini?',
                        text: `Kolase di ${it.unit_name} (${it.shift_label}) akan dilepas dari laporan regu & Bagian D dokumen. Berkas asli di Studio tetap aman.`,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Lepas',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#EF4444',
                        reverseButtons: true,
                        allowOutsideClick: false,
                    });
                    ok = Boolean(res.isConfirmed);
                } else {
                    ok = confirm('Lepas dokumentasi ini dari laporan regu?');
                }
                if (!ok) return;
                try {
                    await apiFetch('/siaga-khusus/dokumen/dokumentasi', {
                        method: 'POST',
                        json: {
                            id_periode: BOOT.activePeriode.id_periode,
                            tanggal: BOOT.selectedDate,
                            id_posko: it.id_posko,
                            id_laporan: it.id_laporan,
                            op: 'remove',
                            path: it.path,
                        },
                    });
                    await refreshDashboardData();
                    notify('success', 'Dilepas', 'Dokumentasi berhasil dilepas dari tanggal ini.');
                } catch (err) {
                    notify('error', 'Gagal melepas', err.message);
                }
            });
        });
    }

    async function refreshDashboardData() {
        const pid = BOOT.activePeriode?.id_periode;
        if (!pid) return;
        const data = await apiFetch(`/siaga-khusus/dashboard?id_periode=${encodeURIComponent(pid)}&tanggal=${encodeURIComponent(BOOT.selectedDate)}`);
        if (Array.isArray(data.laporan)) {
            BOOT.allLaporan = data.laporan;
        }
        if (data.wa_gabungan !== undefined) {
            BOOT.waGabungan = data.wa_gabungan;
            const waPre = document.getElementById('skWaGabunganPre');
            if (waPre) waPre.textContent = data.wa_gabungan;
        }
        if (data.wa_units && typeof data.wa_units === 'object') {
            BOOT.waUnits = data.wa_units;
        }
        syncDokTabShiftSelect();
        renderDokTab();
    }

    document.getElementById('skDokTabPoskoSelect')?.addEventListener('change', syncDokTabShiftSelect);
    document.getElementById('skDokTabShiftSelect')?.addEventListener('change', syncDokTabStudioLink);
    document.getElementById('skDokTabLokasiInput')?.addEventListener('input', (e) => {
        e.currentTarget.dataset.touched = '1';
        syncDokTabStudioLink();
    });

    document.getElementById('skDokTabUploadInput')?.addEventListener('change', async (e) => {
        const files = Array.from(e.target.files || []);
        if (!files.length) return;
        const poskoSel = document.getElementById('skDokTabPoskoSelect');
        const shiftSel = document.getElementById('skDokTabShiftSelect');
        const lokInput = document.getElementById('skDokTabLokasiInput');
        const pid = Number(poskoSel?.value || 0);
        let idLap = Number(shiftSel?.value || 0);
        const opt = poskoSel?.selectedOptions?.[0];
        const lokasiVal = (lokInput?.value.trim()) || (opt?.dataset.lokasi || '');
        if (pid <= 0) return;

        let okCount = 0;
        for (const file of files) {
            const fd = new FormData();
            fd.append('file', file);
            try {
                const up = await apiFetch('/siaga-khusus/upload-kolase', { method: 'POST', body: fd });
                const attached = await apiFetch('/siaga-khusus/dokumen/dokumentasi', {
                    method: 'POST',
                    json: {
                        id_periode: BOOT.activePeriode.id_periode,
                        tanggal: BOOT.selectedDate,
                        id_posko: pid,
                        id_laporan: idLap > 0 ? idLap : null,
                        op: 'attach',
                        path: up.file.path,
                        lokasi: lokasiVal,
                        judul: '',
                        source: 'upload',
                    },
                });
                if (!idLap && attached.id_laporan) {
                    idLap = Number(attached.id_laporan);
                }
                okCount++;
            } catch (err) {
                notify('error', `Gagal unggah ${file.name}`, err.message);
            }
        }
        e.target.value = '';
        if (okCount > 0) {
            await refreshDashboardData();
            notify('success', 'Berhasil Diunggah', `${okCount} kolase berhasil dipasang ke dokumentasi.`);
        }
    });

    document.getElementById('btnSkDokTabPickStudio')?.addEventListener('click', () => {
        if (!window.SkStudioPicker) return;
        const poskoSel = document.getElementById('skDokTabPoskoSelect');
        const shiftSel = document.getElementById('skDokTabShiftSelect');
        const lokInput = document.getElementById('skDokTabLokasiInput');
        const pid = Number(poskoSel?.value || 0);
        const idLap = Number(shiftSel?.value || 0);
        const opt = poskoSel?.selectedOptions?.[0];
        const unitName = opt?.dataset.unit || '';
        const lokasiVal = (lokInput?.value.trim()) || (opt?.dataset.lokasi || unitName);
        const attached = [];
        (BOOT.allLaporan || [])
            .filter((l) => Number(l.id_posko) === pid && (idLap <= 0 || Number(l.id_laporan) === idLap))
            .forEach((l) => (l.dokumentasi || []).forEach((d) => attached.push(d.path)));

        window.SkStudioPicker.open({
            baseUrl: BASE,
            initialItems: BOOT.studioCollages || [],
            attachedPaths: attached,
            titleSubtitle: `Pasang ke ${unitName}`,
            onPick: async (it) => {
                try {
                    await apiFetch('/siaga-khusus/dokumen/dokumentasi', {
                        method: 'POST',
                        json: {
                            id_periode: BOOT.activePeriode.id_periode,
                            tanggal: BOOT.selectedDate,
                            id_posko: pid,
                            id_laporan: idLap > 0 ? idLap : null,
                            op: 'attach',
                            path: it.path,
                            lokasi: lokasiVal,
                            judul: it.judul || '',
                            source: 'studio',
                        },
                    });
                    await refreshDashboardData();
                    notify('success', 'Kolase Dipasang', 'Kolase dari Studio berhasil ditambahkan ke dokumentasi.');
                } catch (err) {
                    notify('error', 'Gagal memasang kolase', err.message);
                }
            },
        });
    });

    syncDokTabShiftSelect();
    renderDokTab();
})();

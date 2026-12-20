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
    let currentAttendance = BOOT.dailyAttendance || { groups: [], by_posko: {}, summary: { total_terjadwal: 0, total_hadir: 0, total_tidak_hadir: 0 } };
    let currentWaKehadiran = BOOT.waKehadiran || '';
    let currentMatrix = BOOT.jadwalMatrix || { dates: [], regus: [], cells: {} };
    let pendingImportedSchedule = null;
    const dirtyMatrixCells = new Map();

    function apiUrl(path) {
        return `${BASE}/api/index.php?path=${encodeURIComponent(path)}`;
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
    ['skModalPeriode', 'skModalPosko', 'skModalLaporan', 'skModalJadwal', 'skModalImportJadwal'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('click', (e) => {
                if (e.target === el) closeModal(id);
            });
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            ['skModalPeriode', 'skModalPosko', 'skModalLaporan', 'skModalJadwal', 'skModalImportJadwal'].forEach(closeModal);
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
    let currentTab = ['wa', 'ringkasan', 'kehadiran', 'dokumentasi'].includes(BOOT.activeTab)
        ? BOOT.activeTab
        : 'wa';

    const perSel = document.getElementById('skPeriodeSelect');
    if (perSel) {
        perSel.addEventListener('change', () => {
            const d = document.getElementById('skDateInput')?.value || BOOT.selectedDate;
            const tabQ = currentTab !== 'wa' ? `&tab=${encodeURIComponent(currentTab)}` : '';
            window.location.href = `${BASE}/siaga_khusus.php?id_periode=${encodeURIComponent(perSel.value)}&tanggal=${encodeURIComponent(d)}${tabQ}`;
        });
    }
    const dateInput = document.getElementById('skDateInput');
    if (dateInput) {
        dateInput.addEventListener('change', () => {
            const pid = BOOT.activePeriode?.id_periode || 0;
            if (!pid) return;
            const tabQ = currentTab !== 'wa' ? `&tab=${encodeURIComponent(currentTab)}` : '';
            window.location.href = `${BASE}/siaga_khusus.php?id_periode=${encodeURIComponent(pid)}&tanggal=${encodeURIComponent(dateInput.value)}${tabQ}`;
        });
    }

    // --- Tabs ---
    function activateSkTab(target, syncUrl = true) {
        if (!['wa', 'ringkasan', 'kehadiran', 'dokumentasi'].includes(target)) return;
        currentTab = target;
        document.querySelectorAll('.sk-tab-btn').forEach((b) => {
            const active = b.dataset.tabBtn === target;
            b.className = active
                ? 'sk-tab-btn px-3.5 py-1.5 rounded-xl text-xs font-bold bg-orange-600 text-white cursor-pointer'
                : 'sk-tab-btn px-3.5 py-1.5 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer';
        });
        document.querySelectorAll('[data-tab-panel]').forEach((p) => {
            p.classList.toggle('hidden', p.dataset.tabPanel !== target);
        });
        if (syncUrl && window.history && typeof window.history.replaceState === 'function') {
            try {
                const u = new URL(window.location.href);
                if (target === 'wa') u.searchParams.delete('tab');
                else u.searchParams.set('tab', target);
                window.history.replaceState({}, '', u.toString());
            } catch {}
        }
    }

    document.querySelectorAll('.sk-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => activateSkTab(btn.dataset.tabBtn, true));
    });
    document.getElementById('btnSkGoDokTab')?.addEventListener('click', () => {
        activateSkTab('dokumentasi', true);
        document.querySelector('[data-tab-panel="dokumentasi"]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    document.getElementById('btnSkRingkasanManageDok')?.addEventListener('click', () => {
        activateSkTab('dokumentasi', true);
    });

    // --- Copy WA ---
    ['btnSkCopyWaTop', 'btnSkCopyWaPanel'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('click', () => copyText(BOOT.waGabungan || '', 'WA Gabungan'));
    });
    document.getElementById('btnSkCopyWaKehadiran')?.addEventListener('click', () => copyText(currentWaKehadiran || '', 'WA Rekap Kehadiran'));
    document.querySelectorAll('.sk-btn-copy-unit').forEach((btn) => {
        btn.addEventListener('click', () => {
            const txt = (BOOT.waUnits && BOOT.waUnits[btn.dataset.id]) || '';
            copyText(txt, 'WA Unit');
        });
    });

    // --- Daftar Hadir Harian ---
    function renderKehadiran() {
        const box = document.getElementById('skKehadiranContainer');
        const pre = document.getElementById('skWaKehadiranPre');
        const sum = currentAttendance.summary || { total_terjadwal: 0, total_hadir: 0, total_tidak_hadir: 0 };
        const elTot = document.getElementById('skAttTotal');
        const elHad = document.getElementById('skAttHadir');
        const elAbs = document.getElementById('skAttAbsen');
        if (elTot) elTot.textContent = String(sum.total_terjadwal || 0);
        if (elHad) elHad.textContent = String(sum.total_hadir || 0);
        if (elAbs) elAbs.textContent = String(sum.total_tidak_hadir || 0);
        if (pre) pre.textContent = currentWaKehadiran || '';
        if (!box) return;

        const groups = currentAttendance.groups || [];
        if (!groups.length) {
            box.innerHTML = `<div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-700 p-6 text-center text-slate-500 dark:text-slate-400">
                Belum ada jadwal petugas untuk tanggal <strong>${esc(BOOT.selectedDate)}</strong>. Klik <strong>Muat Preset Nataru 2026/2027</strong> atau <strong>Impor Jadwal via AI</strong> untuk mengaktifkan rekap otomatis.
            </div>`;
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

        const renderGroupCard = (g, displayNo) => {
            const rows = (g.items || []).map((it, idx) => `
                <tr class="sk-att-row"
                    data-grup="${g.grup_hadir_no}"
                    data-regu-id="${it.id_regu || ''}"
                    data-regu-name="${esc(it.nama_regu || '')}"
                    data-nama="${esc(it.nama)}">
                    <td class="px-2 py-1.5 text-center">
                        <input type="checkbox" class="sk-att-inc rounded border-slate-400 text-orange-600" ${it.is_included ? 'checked' : ''} title="Tampilkan di WA Rekap Kehadiran">
                    </td>
                    <td class="px-2 py-1.5 font-semibold text-slate-800 dark:text-slate-100">${idx + 1}. ${esc(it.nama)}</td>
                    <td class="px-2 py-1.5 text-slate-500 dark:text-slate-400">
                        ${esc(it.nama_regu || '-')} ${it.kode_tugas && it.kode_tugas !== 'SK' ? `<span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 dark:bg-sky-500/20 dark:text-sky-300 font-bold text-[10px]">${esc(it.kode_tugas)}</span>` : ''}
                        ${it.sub_satuan ? `<div class="text-[10px]">${esc(it.sub_satuan)}</div>` : ''}
                    </td>
                    <td class="px-2 py-1.5">
                        <select class="sk-att-status rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 py-1 text-[11px] font-semibold">
                            ${['HADIR', 'SAKIT', 'CUTI', 'IZIN', 'DINAS_LUAR', 'TIDAK_HADIR'].map((st) => `<option value="${st}" ${it.status === st ? 'selected' : ''}>${st === 'HADIR' ? 'HADIR ✓' : st.replace('_', ' ')}</option>`).join('')}
                        </select>
                    </td>
                    <td class="px-2 py-1.5">
                        <input type="text" class="sk-att-ket w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 py-1 text-[11px]" placeholder="mis. sakit, Cuti..." value="${esc(it.keterangan || '')}">
                    </td>
                </tr>
            `).join('');

            const reguSet = Array.from(new Set((g.items || []).map((i) => i.nama_regu).filter(Boolean)));
            const reguToggles = g.grup_hadir_no === 1 && reguSet.length > 1
                ? `<div class="flex flex-wrap gap-2">${reguSet.map((rn) => `<button type="button" class="sk-btn-toggle-regu px-2 py-0.5 rounded-md bg-slate-200 dark:bg-slate-700 text-[10px] font-bold cursor-pointer" data-grup="1" data-regu="${esc(rn)}">Toggle ${esc(rn)}</button>`).join('')}</div>`
                : '';

            const titleText = g.grup_hadir_no === 0
                ? 'Pengawas, Humas &amp; Pilot Drone'
                : `${displayNo}. ${esc(g.grup_hadir_nama)}`;

            return `<div class="rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="bg-slate-100 dark:bg-slate-800 px-3 py-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold text-slate-800 dark:text-slate-100">
                        ${titleText}
                        <span class="ml-1.5 text-[10px] font-normal text-slate-500">(${(g.items || []).length} personil)</span>
                    </div>
                    ${reguToggles}
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-[11px]">
                        <thead class="bg-slate-50 dark:bg-slate-900/60 text-slate-600 dark:text-slate-400">
                            <tr>
                                <th class="px-2 py-1.5 w-10 text-center">WA</th>
                                <th class="px-2 py-1.5 text-left">Nama Personil</th>
                                <th class="px-2 py-1.5 text-left">Regu / Pos</th>
                                <th class="px-2 py-1.5 text-left w-36">Status</th>
                                <th class="px-2 py-1.5 text-left w-44">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-700/70">${rows}</tbody>
                    </table>
                </div>
            </div>`;
        };

        box.innerHTML = catDefs.map((cat) => {
            const catGroups = groups.filter((g) => inferCategory(g) === cat.key);
            if (!catGroups.length) return '';
            const totalPers = catGroups.reduce((acc, g) => acc + (g.items || []).length, 0);
            let subNo = 0;
            const cardsHtml = catGroups.map((g) => renderGroupCard(g, g.grup_hadir_no === 0 ? 0 : ++subNo)).join('');
            return `<div class="space-y-2">
                <div class="flex items-center gap-2 pt-1">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold uppercase tracking-wide ${cat.badge}">${esc(cat.label)}</span>
                    <span class="text-[11px] text-slate-500 dark:text-slate-400">${totalPers} personil</span>
                </div>
                ${cardsHtml}
            </div>`;
        }).filter(Boolean).join('');

        box.querySelectorAll('.sk-btn-toggle-regu').forEach((btn) => {
            btn.addEventListener('click', () => {
                const rn = btn.dataset.regu;
                const trs = Array.from(box.querySelectorAll(`.sk-att-row[data-grup="1"]`)).filter((tr) => tr.dataset.reguName === rn);
                const anyUnchecked = trs.some((tr) => !tr.querySelector('.sk-att-inc').checked);
                trs.forEach((tr) => { tr.querySelector('.sk-att-inc').checked = anyUnchecked; });
            });
        });
    }
    renderKehadiran();

    document.getElementById('btnSkSaveKehadiran')?.addEventListener('click', async () => {
        const items = Array.from(document.querySelectorAll('.sk-att-row')).map((tr) => ({
            grup_hadir_no: Number(tr.dataset.grup || 1),
            id_regu: tr.dataset.reguId ? Number(tr.dataset.reguId) : null,
            nama: tr.dataset.nama,
            status: tr.querySelector('.sk-att-status').value,
            keterangan: tr.querySelector('.sk-att-ket').value.trim(),
            is_included: tr.querySelector('.sk-att-inc').checked,
        }));
        if (!items.length) return notify('warning', 'Kosong', 'Belum ada daftar personil untuk disimpan.');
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
        }
    });

    document.getElementById('btnSkSeedNataru')?.addEventListener('click', async () => {
        const hasExisting = (currentMatrix.regus || []).length > 0;
        let overwrite = false;
        if (hasExisting) {
            if (!confirm('Jadwal regu sudah ada. Reset & timpa dengan preset resmi Nataru 2026/2027 (12 halaman)?')) return;
            overwrite = true;
        }
        try {
            const res = await apiFetch('/siaga-khusus/jadwal/seed-nataru', {
                method: 'POST',
                json: { id_periode: BOOT.activePeriode.id_periode, overwrite },
            });
            notify('success', 'Preset Dimuat', res.message || 'Jadwal Nataru 2026/2027 aktif.');
            setTimeout(() => window.location.reload(), 900);
        } catch (err) {
            notify('error', 'Gagal memuat preset', err.message);
        }
    });

    // --- Modal Matriks Jadwal & Regu ---
    const KODE_CYCLE = ['', 'SK', 'SK1', 'SK2', 'SK3', 'SK4'];
    function kodeBadgeClass(kode) {
        return {
            SK: 'bg-sky-200 text-sky-950',
            SK1: 'bg-sky-500 text-white',
            SK2: 'bg-amber-400 text-slate-950',
            SK3: 'bg-emerald-500 text-white',
            SK4: 'bg-fuchsia-500 text-white',
        }[kode] || 'bg-white dark:bg-slate-900 text-slate-400';
    }

    function renderJadwalMatrix() {
        const wrap = document.getElementById('skJadwalMatrixWrap');
        if (!wrap) return;
        const dates = currentMatrix.dates || [];
        const regus = currentMatrix.regus || [];
        const cells = currentMatrix.cells || {};
        if (!regus.length) {
            wrap.innerHTML = '<div class="p-4 text-center text-slate-400">Belum ada regu. Tambahkan regu di bawah atau klik Muat Preset Nataru 2026/2027.</div>';
            return;
        }
        const ths = dates.map((d) => `<th class="px-1.5 py-1.5 text-center border border-slate-300 dark:border-slate-700 font-mono text-[10px]">${esc(d.slice(8))}<div class="font-normal text-[9px]">${esc(d.slice(5, 7))}</div></th>`).join('');
        const trs = regus.map((r) => {
            const tds = dates.map((d) => {
                const kode = (cells[r.id_regu] && cells[r.id_regu][d]) || '';
                return `<td class="border border-slate-200 dark:border-slate-700 p-0 text-center">
                    <button type="button" data-regu-id="${r.id_regu}" data-tgl="${d}" data-kode="${esc(kode)}" class="sk-jcell w-9 h-7 text-[10px] font-bold cursor-pointer ${kodeBadgeClass(kode)}">${esc(kode || '·')}</button>
                </td>`;
            }).join('');
            return `<tr>
                <td class="sticky left-0 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 px-2 py-1 whitespace-nowrap">
                    <div class="font-bold">${esc(r.nama_regu)} <span class="text-[10px] font-normal text-slate-500">(${esc(r.sub_satuan || r.grup_hadir_nama)})</span></div>
                    <div class="flex gap-1 mt-0.5">
                        <button type="button" class="sk-regu-edit text-[10px] text-indigo-600 font-semibold hover:underline cursor-pointer" data-id="${r.id_regu}">Edit</button>
                        <button type="button" class="sk-regu-del text-[10px] text-rose-600 font-semibold hover:underline cursor-pointer" data-id="${r.id_regu}">Hapus</button>
                    </div>
                </td>
                ${tds}
            </tr>`;
        }).join('');
        wrap.innerHTML = `<table class="w-full border-collapse text-[10px]"><thead><tr class="bg-slate-100 dark:bg-slate-800"><th class="sticky left-0 bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 px-2 py-1.5 text-left">Regu / Satuan</th>${ths}</tr></thead><tbody>${trs}</tbody></table>`;

        wrap.querySelectorAll('.sk-jcell').forEach((btn) => {
            btn.addEventListener('click', () => {
                const cur = btn.dataset.kode || '';
                const next = KODE_CYCLE[(KODE_CYCLE.indexOf(cur) + 1) % KODE_CYCLE.length];
                btn.dataset.kode = next;
                btn.textContent = next || '·';
                btn.className = `sk-jcell w-9 h-7 text-[10px] font-bold cursor-pointer ${kodeBadgeClass(next)}`;
                dirtyMatrixCells.set(`${btn.dataset.reguId}|${btn.dataset.tgl}`, { id_regu: Number(btn.dataset.reguId), tanggal: btn.dataset.tgl, kode_tugas: next });
            });
        });
        wrap.querySelectorAll('.sk-regu-edit').forEach((b) => {
            b.addEventListener('click', () => {
                const r = regus.find((x) => Number(x.id_regu) === Number(b.dataset.id));
                if (!r) return;
                document.getElementById('skFormReguHeading').textContent = `Edit Regu ${r.nama_regu}`;
                document.getElementById('skReguId').value = String(r.id_regu);
                document.getElementById('skReguGrupNo').value = String(r.grup_hadir_no);
                document.getElementById('skReguGrupNama').value = r.grup_hadir_nama || '';
                document.getElementById('skReguNama').value = r.nama_regu || '';
                document.getElementById('skReguSub').value = r.sub_satuan || '';
                document.getElementById('skReguPosko').value = r.id_posko ? String(r.id_posko) : '';
                document.getElementById('skReguAnggota').value = (r.anggota || []).map((a) => a.peran ? `${a.nama} | ${a.peran}` : a.nama).join('\n');
            });
        });
        wrap.querySelectorAll('.sk-regu-del').forEach((b) => {
            b.addEventListener('click', async () => {
                if (!confirm('Hapus regu ini beserta seluruh jadwalnya?')) return;
                try {
                    await apiFetch(`/siaga-khusus/jadwal/regu/${b.dataset.id}`, { method: 'DELETE' });
                    window.location.reload();
                } catch (err) {
                    notify('error', 'Gagal menghapus regu', err.message);
                }
            });
        });
    }

    document.getElementById('btnSkOpenJadwal')?.addEventListener('click', async () => {
        try {
            currentMatrix = await apiFetch(`/siaga-khusus/jadwal?id_periode=${encodeURIComponent(BOOT.activePeriode.id_periode)}`);
        } catch {
            // fallback ke data bootstrap
        }
        renderJadwalMatrix();
        openModal('skModalJadwal');
    });

    document.getElementById('btnSkSaveJadwalMatrix')?.addEventListener('click', async () => {
        if (!dirtyMatrixCells.size) return notify('info', 'Tidak ada perubahan', 'Klik sel tanggal untuk mengubah jadwal terlebih dahulu.');
        try {
            const res = await apiFetch('/siaga-khusus/jadwal/cells', {
                method: 'POST',
                json: { id_periode: BOOT.activePeriode.id_periode, cells: Array.from(dirtyMatrixCells.values()) },
            });
            dirtyMatrixCells.clear();
            notify('success', 'Matriks Disimpan', `${res.saved || 0} sel jadwal diperbarui.`);
            setTimeout(() => window.location.reload(), 800);
        } catch (err) {
            notify('error', 'Gagal menyimpan matriks', err.message);
        }
    });

    document.getElementById('btnSkResetReguForm')?.addEventListener('click', () => {
        document.getElementById('skFormReguHeading').textContent = 'Tambah / Edit Regu Personil';
        document.getElementById('skReguId').value = '0';
        document.getElementById('skFormRegu').reset();
    });

    document.getElementById('skFormRegu')?.addEventListener('submit', async (e) => {
        e.preventDefault();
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
            window.location.reload();
        } catch (err) {
            notify('error', 'Gagal menyimpan regu', err.message);
        }
    });

    // --- Modal Impor Jadwal via AI ---
    document.getElementById('btnSkOpenImportJadwal')?.addEventListener('click', () => {
        pendingImportedSchedule = null;
        document.getElementById('skImportPreviewBox').classList.add('hidden');
        document.getElementById('btnSkApplyImportAi').disabled = true;
        openModal('skModalImportJadwal');
    });

    document.getElementById('btnSkPreviewImportAi')?.addEventListener('click', async () => {
        const btn = document.getElementById('btnSkPreviewImportAi');
        const box = document.getElementById('skImportPreviewBox');
        const pdf = document.getElementById('skImportPdfFile')?.files?.[0];
        const rawText = document.getElementById('skImportRawText').value.trim();
        if (!pdf && !rawText) return notify('warning', 'Kosong', 'Unggah PDF jadwal atau tempel teks/tabel jadwal terlebih dahulu.');
        btn.disabled = true;
        btn.textContent = 'Menganalisis AI...';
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
            box.classList.remove('hidden');
            box.innerHTML = `<div class="font-bold text-emerald-700 dark:text-emerald-300 mb-2">Ditemukan ${regus.length} regu (${esc(res.provider_label || 'AI')} ${esc(res.model || '')}):</div>` +
                regus.map((r) => `<div class="py-1 border-b border-slate-200 dark:border-slate-700"><strong>${esc(r.nama_regu)}</strong> (${esc(r.grup_hadir_nama)}) &mdash; ${(r.anggota || []).length} personil, ${(r.jadwal || []).length} tanggal</div>`).join('');
            document.getElementById('btnSkApplyImportAi').disabled = regus.length === 0;
        } catch (err) {
            notify('error', 'Analisis AI Gagal', err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Analisis Jadwal (AI)';
        }
    });

    document.getElementById('btnSkApplyImportAi')?.addEventListener('click', async () => {
        if (!pendingImportedSchedule) return;
        const btn = document.getElementById('btnSkApplyImportAi');
        if (btn) btn.disabled = true;
        try {
            const replace = document.getElementById('skImportReplace').checked;
            let saved = 0;
            if (replace) {
                for (const r of (currentMatrix.regus || [])) {
                    await apiFetch(`/siaga-khusus/jadwal/regu/${r.id_regu}`, { method: 'DELETE' });
                }
            }
            for (const r of (pendingImportedSchedule.regus || [])) {
                const res = await apiFetch('/siaga-khusus/jadwal/regu', {
                    method: 'POST',
                    json: Object.assign({ id_periode: BOOT.activePeriode.id_periode }, r),
                });
                const cells = (r.jadwal || []).map((jw) => ({
                    id_regu: res.id_regu,
                    tanggal: jw.tanggal,
                    kode_tugas: jw.kode_tugas || 'SK',
                }));
                if (cells.length) {
                    await apiFetch('/siaga-khusus/jadwal/cells', { method: 'POST', json: { id_periode: BOOT.activePeriode.id_periode, cells } });
                }
                saved++;
            }
            notify('success', 'Jadwal Diterapkan', `${saved} regu berhasil disimpan ke periode ini.`);
            setTimeout(() => window.location.reload(), 900);
        } catch (err) {
            notify('error', 'Gagal menerapkan jadwal', err.message);
            if (btn) btn.disabled = false;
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

    document.getElementById('skFormPeriode')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            const res = await apiFetch('/siaga-khusus/periode', {
                method: 'POST',
                json: {
                    id_periode: Number(document.getElementById('skPerId').value || 0),
                    nama_periode: document.getElementById('skPerNama').value.trim(),
                    judul_dokumen: document.getElementById('skPerJudul').value.trim(),
                    tanggal_mulai: document.getElementById('skPerMulai').value,
                    tanggal_selesai: document.getElementById('skPerSelesai').value,
                    tanggal_puncak: document.getElementById('skPerPuncak').value,
                    dasar_kegiatan: document.getElementById('skPerDasar').value,
                    pejabat_nama: document.getElementById('skPerPejNama').value.trim(),
                    pejabat_pangkat: document.getElementById('skPerPejPangkat').value.trim(),
                    pejabat_jabatan: document.getElementById('skPerPejJabatan').value.trim(),
                    seed_default_poskos: true,
                },
            });
            const id = res.id_periode || (res.periode && res.periode.id_periode);
            window.location.href = `${BASE}/siaga_khusus.php?id_periode=${encodeURIComponent(id)}&tanggal=${encodeURIComponent(BOOT.selectedDate || document.getElementById('skPerMulai').value)}`;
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
                <td class="px-2.5 py-2 uppercase">${esc(p.tipe_update)}</td>
                <td class="px-2.5 py-2 text-right whitespace-nowrap">
                    <button type="button" class="sk-posko-edit px-2 py-1 rounded bg-slate-200 dark:bg-slate-700 font-semibold mr-1 cursor-pointer" data-id="${p.id_posko}">Edit</button>
                    <button type="button" class="sk-posko-del px-2 py-1 rounded bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 font-semibold cursor-pointer" data-id="${p.id_posko}">Hapus</button>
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
                if (!confirm('Hapus posko ini? Laporan yang sudah ada tidak terhapus otomatis.')) return;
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

    // --- Modal Laporan Shift & Dynamic Rows ---
    let attachedDok = [];
    let lastParsedKehadiran = [];

    function syncUpdateModeUi() {
        const mode = document.getElementById('skLapUpdateMode')?.value || 'pelabuhan';
        const b = document.getElementById('skUpdBandara');
        const p = document.getElementById('skUpdPelabuhan');
        const t = document.getElementById('skUpdTerminal');
        if (b) { b.classList.toggle('hidden', mode !== 'bandara'); b.classList.toggle('grid', mode === 'bandara'); }
        if (p) { p.classList.toggle('hidden', mode !== 'pelabuhan'); }
        if (t) { t.classList.toggle('hidden', mode !== 'terminal'); }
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
            box.innerHTML = '<p class="text-[11px] italic text-slate-400">Belum ada kolase terlampir pada shift ini.</p>';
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
                <button type="button" data-dok-rm="${idx}" class="px-2.5 py-1.5 rounded-lg bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 font-bold cursor-pointer shrink-0" aria-label="Hapus kolase">&times;</button>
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
        if (!isNewCopy && lap.tanggal) document.getElementById('skLapTanggal').value = lap.tanggal;
        document.getElementById('skLapShiftKe').value = lap.shift_ke || 1;
        document.getElementById('skLapShiftLabel').value = lap.shift_label || `Shift ${lap.shift_ke || 1}`;
        document.getElementById('skLapMulai').value = lap.waktu_mulai || '08.00';
        document.getElementById('skLapSelesai').value = lap.waktu_selesai || '16.00';
        document.getElementById('skLapRenops').value = lap.renops_status || 'Sesuai';
        document.getElementById('skLapTempat').value = lap.tempat || '';
        document.getElementById('skLapPatroli').value = lap.patroli_keterangan || '';
        document.getElementById('skLapRegu').value = lap.personil_regu || '';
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
        document.getElementById('skKapalList').innerHTML = '';
        if (mode === 'pelabuhan') (upd.kapal || []).forEach((kp) => addKapalRow(kp));
        syncUpdateModeUi();

        attachedDok = isNewCopy ? [] : JSON.parse(JSON.stringify(lap.dokumentasi || []));
        renderAttachedDok();
    }

    function openNewShiftModal(poskoId, allowAutoSwitchPosko = false) {
        const p = (BOOT.poskos || []).find((x) => Number(x.id_posko) === Number(poskoId)) || (BOOT.poskos || [])[0];
        const existingShifts = (BOOT.allLaporan || []).filter((l) => Number(l.id_posko) === Number(p?.id_posko));
        const nextShift = existingShifts.length + 1;
        document.getElementById('skModalLaporanTitle').textContent = 'Input Laporan Shift Posko';
        document.getElementById('skRawWaText').value = '';
        document.getElementById('skParseFeedback').textContent = '';
        const chkAllow = document.getElementById('skParseAllowChangePosko');
        if (chkAllow) chkAllow.checked = !!allowAutoSwitchPosko;

        applyLaporanToForm({
            id_laporan: 0,
            id_posko: p?.id_posko || 0,
            tanggal: BOOT.selectedDate,
            shift_ke: nextShift,
            shift_label: `Shift ${nextShift}`,
            waktu_mulai: nextShift === 1 ? '08.00' : '16.00',
            waktu_selesai: nextShift === 1 ? '16.00' : '22.00',
            tempat: p?.lokasi_default || '',
            patroli_keterangan: p?.patroli_default || '',
            update_mode: p?.tipe_update || 'pelabuhan',
            update: {},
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
            document.getElementById('skModalLaporanTitle').textContent = `Edit ${lap.shift_label || 'Shift'}`;
            const chkAllow = document.getElementById('skParseAllowChangePosko');
            if (chkAllow) chkAllow.checked = false;
            applyLaporanToForm(lap, false);
            openModal('skModalLaporan');
        });
    });
    document.querySelectorAll('.sk-btn-del-shift').forEach((b) => {
        b.addEventListener('click', async () => {
            if (!confirm('Hapus laporan shift ini?')) return;
            try {
                await apiFetch(`/siaga-khusus/laporan/${b.dataset.id}`, { method: 'DELETE' });
                window.location.reload();
            } catch (err) {
                notify('error', 'Gagal menghapus shift', err.message);
            }
        });
    });

    // Smart Parse (Lokal Regex / Cerdas AI)
    async function runSmartParse(mode) {
        const raw = document.getElementById('skRawWaText').value.trim();
        if (!raw) return notify('warning', 'Teks kosong', 'Tempelkan teks laporan WA terlebih dahulu.');
        const allowSwitch = !!document.getElementById('skParseAllowChangePosko')?.checked;
        const lockedPoskoId = allowSwitch ? null : Number(document.getElementById('skLapPosko').value || 0);
        const btn = mode === 'ai' ? document.getElementById('btnSkRunParseAi') : document.getElementById('btnSkRunParse');
        const origLabel = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = mode === 'ai' ? 'Menganalisis AI...' : 'Mengekstrak...'; }
        try {
            const res = await apiFetch('/siaga-khusus/parse-wa', {
                method: 'POST',
                json: {
                    id_periode: BOOT.activePeriode.id_periode,
                    raw_text: raw,
                    mode,
                    locked_posko_id: lockedPoskoId,
                },
            });
            const p = res.parsed || {};
            const keepId = document.getElementById('skLapId').value;
            const keepPosko = document.getElementById('skLapPosko').value;
            const keepShift = document.getElementById('skLapShiftKe').value;
            const keepLabel = document.getElementById('skLapShiftLabel').value;
            applyLaporanToForm(Object.assign({
                id_posko: allowSwitch ? (p.matched_posko_id || keepPosko) : keepPosko,
                tanggal: p.tanggal || document.getElementById('skLapTanggal').value,
                shift_ke: Number(keepShift || 1),
                shift_label: keepLabel,
                raw_wa_import: raw,
            }, p, allowSwitch ? {} : { matched_posko_id: Number(keepPosko), id_posko: Number(keepPosko) }), keepId === '0');
            document.getElementById('skLapId').value = keepId;
            if (!allowSwitch) document.getElementById('skLapPosko').value = keepPosko;

            const srcInfo = res.engine === 'ai'
                ? `AI (${res.provider_label}${res.model ? ' / ' + res.model : ''})`
                : (res.provider_label || 'Parser Lokal');
            const noteStr = res.notice ? ` — ${res.notice}` : '';
            document.getElementById('skParseFeedback').textContent = `[${srcInfo}] Berhasil diekstrak: ${(p.timeline || []).length} kegiatan, ${(p.potensi || []).length} potensi, ${(p.alut || []).length} alut, mode: ${p.update_mode || '-'}${noteStr}`;
        } catch (err) {
            notify('error', 'Smart Parse gagal', err.message);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = origLabel; }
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
            notify('success', 'Disalin', 'Pola shift kemarin berhasil dimuat (tanpa kolase lama).');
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
            titleSubtitle: 'Pilih kolase gambar untuk dilampirkan ke laporan shift ini',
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

    // Submit Laporan Shift
    document.getElementById('skFormLaporan')?.addEventListener('submit', async (e) => {
        e.preventDefault();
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
                    shift_ke: Number(document.getElementById('skLapShiftKe').value || 1),
                    shift_label: document.getElementById('skLapShiftLabel').value.trim(),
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
            notify('error', 'Gagal menyimpan shift', err.message);
            if (btn) btn.disabled = false;
        }
    });

    // Hapus dokumen terbit terbaru langsung dari badge header
    document.getElementById('btnSkDelLatestTerbit')?.addEventListener('click', async (e) => {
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
                confirmButtonColor: '#e11d48',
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
            const shiftLabel = String(lap.shift_label || `Shift ${lap.shift_ke || 1}`);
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
            shiftSel.innerHTML = shifts.map((s) =>
                `<option value="${Number(s.id_laporan)}">${esc(s.shift_label || ('Shift ' + s.shift_ke))} (${esc(s.waktu_mulai || '08.00')}-${esc(s.waktu_selesai || '16.00')})</option>`
            ).join('');
        } else {
            shiftSel.innerHTML = '<option value="0">Shift 1 (otomatis)</option>';
        }
        const opt = poskoSel.selectedOptions && poskoSel.selectedOptions[0];
        if (lokInput && opt && !lokInput.dataset.touched) {
            lokInput.placeholder = opt.dataset.lokasi || 'Otomatis dari lokasi posko...';
        }
    }

    function bindRingkasanPreviewButtons() {
        document.querySelectorAll('.sk-ringkasan-dok-card').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (!window.SkStudioPicker) return;
                window.SkStudioPicker.previewImage({
                    url: btn.dataset.ringkasanPreviewUrl || '',
                    title: btn.dataset.ringkasanPreviewTitle || 'Kolase Dokumentasi',
                    subtitle: btn.dataset.ringkasanPreviewSub || '',
                    canPick: false,
                });
            });
        });
    }

    function syncRingkasanAndCounters(entries) {
        const total = entries.length;
        ['skDokTopBtnCount', 'skDokTabBtnCount', 'skRingkasanDokCount'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.textContent = String(total);
        });
        const badge = document.getElementById('skDokTabCountBadge');
        if (badge) badge.textContent = `${total} berkas`;

        const ringGrid = document.getElementById('skRingkasanDokGrid');
        if (ringGrid) {
            if (!total) {
                ringGrid.innerHTML = '<p class="text-xs italic text-slate-400">Belum ada kolase terlampir dari laporan shift tanggal ini.</p>';
            } else {
                ringGrid.innerHTML = `<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">${
                    entries.map((it) => `
                        <button type="button"
                                data-ringkasan-preview-url="${esc(it.url)}"
                                data-ringkasan-preview-title="${esc(it.judul || it.lokasi)}"
                                data-ringkasan-preview-sub="${esc(it.lokasi)}"
                                class="sk-ringkasan-dok-card text-left rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden bg-white dark:bg-slate-900 hover:border-orange-400 transition cursor-pointer group">
                            <div class="aspect-[3/4] w-full bg-slate-100 dark:bg-slate-950 p-1.5 flex items-center justify-center">
                                <img src="${esc(it.url)}" alt="${esc(it.lokasi)}" loading="lazy" class="w-full h-full object-contain group-hover:scale-[1.02] transition-transform duration-200">
                            </div>
                            <p class="px-2.5 py-2 text-[11px] font-semibold truncate border-t border-slate-100 dark:border-slate-800 text-slate-800 dark:text-slate-100">${esc(it.lokasi)}</p>
                        </button>
                    `).join('')
                }</div>`;
                bindRingkasanPreviewButtons();
            }
        }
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
                ? '<span class="px-2 py-0.5 rounded-md bg-violet-600/90 text-white text-[10px] font-bold uppercase tracking-wider">STUDIO</span>'
                : '<span class="px-2 py-0.5 rounded-md bg-slate-900/85 text-white text-[10px] font-bold uppercase tracking-wider">UNGGAH</span>';
            return `<article class="rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 overflow-hidden flex flex-col shadow-xs hover:border-orange-400/70 transition" data-dok-card-idx="${idx}">
                <button type="button" class="sk-dok-card-preview relative aspect-[3/4] w-full bg-slate-100 dark:bg-slate-950 p-2 flex items-center justify-center group cursor-pointer border-b border-slate-100 dark:border-slate-800" data-idx="${idx}" aria-label="Pratinjau ${esc(it.lokasi)}">
                    <img src="${esc(it.url)}" alt="${esc(it.lokasi)}" loading="lazy" class="w-full h-full object-contain group-hover:scale-[1.02] transition-transform duration-200">
                    <span class="absolute top-2.5 left-2.5 px-2 py-0.5 rounded-md bg-orange-600/95 text-white font-mono text-[10px] font-bold">${esc(it.roman)} &bull; ${esc(it.shift_label)}</span>
                    <span class="absolute top-2.5 right-2.5">${srcBadge}</span>
                </button>
                <div class="p-3.5 flex-1 flex flex-col justify-between gap-3">
                    <div class="space-y-1">
                        <div class="text-[11px] font-semibold text-orange-700 dark:text-orange-400 truncate">${esc(it.unit_name)}</div>
                        <h4 class="text-xs font-bold text-slate-900 dark:text-white leading-snug line-clamp-2">LOKASI : ${esc(it.lokasi)}</h4>
                        ${it.judul ? `<p class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2">${esc(it.judul)}</p>` : ''}
                    </div>
                    <div class="flex items-center justify-between gap-1.5 pt-2.5 border-t border-slate-100 dark:border-slate-800">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button" class="sk-dok-card-preview h-7 px-2.5 rounded-lg bg-orange-500/10 hover:bg-orange-600 text-orange-700 dark:text-orange-300 hover:text-white border border-orange-500/25 text-[11px] font-semibold transition cursor-pointer" data-idx="${idx}">Lihat</button>
                            <button type="button" class="sk-dok-card-edit h-7 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-semibold transition cursor-pointer" data-idx="${idx}">Edit</button>
                            <a href="${esc(it.url)}" download="${esc(safeDl)}" class="inline-flex items-center h-7 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-semibold transition no-underline">Unduh</a>
                        </div>
                        <button type="button" class="sk-dok-card-rm h-7 px-2.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white dark:bg-rose-500/15 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 text-[11px] font-semibold transition cursor-pointer" data-idx="${idx}">Hapus</button>
                    </div>
                </div>
            </article>`;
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
                        text: `Kolase di ${it.unit_name} (${it.shift_label}) akan dilepas dari laporan shift & Bagian D dokumen. Berkas asli di Studio tetap aman.`,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Lepas',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#e11d48',
                    });
                    ok = Boolean(res.isConfirmed);
                } else {
                    ok = confirm('Lepas dokumentasi ini dari laporan shift?');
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
        syncDokTabShiftSelect();
        renderDokTab();
    }

    document.getElementById('skDokTabPoskoSelect')?.addEventListener('change', syncDokTabShiftSelect);
    document.getElementById('skDokTabLokasiInput')?.addEventListener('input', (e) => {
        e.currentTarget.dataset.touched = '1';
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

    bindRingkasanPreviewButtons();
    syncDokTabShiftSelect();
    renderDokTab();
})();

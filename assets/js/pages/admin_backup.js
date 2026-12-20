/**
 * QR-SAR Admin Backup & Non-Destructive Merge Restore Controller
 */
(function () {
    'use strict';

    const workspace = document.getElementById('backupWorkspace');
    if (!workspace) return;

    const CHUNK_SIZE = parseInt(workspace.dataset.chunkSize || '4194304', 10) || 4194304;
    const BASE = (window.BASE_URL || '').replace(/\/+$/, '');
    const apiUrl = (path) => `${BASE}/api/index.php?path=${encodeURIComponent(path)}`;

    const dropzone = document.getElementById('backupDropzone');
    const fileInput = document.getElementById('backupArchiveInput');
    const btnChoose = document.getElementById('btnChooseBackupFile');
    const progressPanel = document.getElementById('backupUploadProgress');
    const filenameLabel = document.getElementById('uploadFilenameLabel');
    const stageLabel = document.getElementById('uploadStageLabel');
    const percentLabel = document.getElementById('uploadPercentLabel');
    const progressBar = document.getElementById('uploadProgressBar');
    const chunkDetail = document.getElementById('uploadChunkDetail');
    const btnCancelUpload = document.getElementById('btnCancelBackupUpload');

    const analysisPanel = document.getElementById('backupAnalysisPanel');
    const manifestBox = document.getElementById('analysisManifestBox');
    const warningsBox = document.getElementById('analysisWarningsBox');
    const summaryCounters = document.getElementById('analysisSummaryCounters');
    const globalConflictActions = document.getElementById('globalConflictActions');
    const itemsContainer = document.getElementById('analysisItemsContainer');
    const mergeSummaryText = document.getElementById('mergePlanSummaryText');
    const btnExecuteMerge = document.getElementById('btnExecuteMergeRestore');
    const btnResetAnalysis = document.getElementById('btnResetAnalysis');
    const inputConfirmFull = document.getElementById('inputConfirmFullReplace');
    const btnExecuteFull = document.getElementById('btnExecuteFullReplace');
    const resultPanel = document.getElementById('backupResultPanel');

    let activeSessionId = null;
    let uploadCancelled = false;
    let activeXhr = null;
    let currentAnalysis = null;
    let currentFilter = 'all';
    const userResolutions = {};

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && meta.getAttribute('content')) || window.CSRF_TOKEN || '';
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatBytes(bytes) {
        const n = Number(bytes || 0);
        if (n >= 1073741824) return (n / 1073741824).toFixed(2) + ' GB';
        if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
        if (n >= 1024) return (n / 1024).toFixed(1) + ' KB';
        return n + ' B';
    }

    function notify(msg, type = 'info') {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
        } else {
            console.log(`[${type}] ${msg}`);
        }
    }

    async function apiJson(path, payload) {
        const res = await fetch(apiUrl(path), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload || {}),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.success === false) {
            throw new Error(data.error || data.message || `HTTP ${res.status}`);
        }
        return data.data !== undefined ? data.data : data;
    }

    function uploadChunkXhr(formData) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            activeXhr = xhr;
            xhr.open('POST', apiUrl('/backup/upload/chunk'), true);
            xhr.withCredentials = true;
            xhr.setRequestHeader('X-CSRF-Token', getCsrfToken());
            xhr.onload = () => {
                activeXhr = null;
                try {
                    const data = JSON.parse(xhr.responseText || '{}');
                    if (xhr.status >= 200 && xhr.status < 300 && data.success !== false) {
                        resolve(data.data !== undefined ? data.data : data);
                    } else {
                        reject(new Error(data.error || data.message || `HTTP ${xhr.status}`));
                    }
                } catch (e) {
                    reject(new Error(`Respon potongan tidak valid (HTTP ${xhr.status})`));
                }
            };
            xhr.onerror = () => {
                activeXhr = null;
                reject(new Error('Koneksi jaringan terputus saat mengunggah potongan.'));
            };
            xhr.onabort = () => {
                activeXhr = null;
                reject(new Error('Unggahan dibatalkan.'));
            };
            xhr.send(formData);
        });
    }

    async function sha256Blob(blob) {
        if (!window.crypto || !window.crypto.subtle || typeof blob.arrayBuffer !== 'function') {
            return '';
        }
        try {
            const buf = await blob.arrayBuffer();
            const digest = await window.crypto.subtle.digest('SHA-256', buf);
            return Array.from(new Uint8Array(digest)).map(b => b.toString(16).padStart(2, '0')).join('');
        } catch {
            return '';
        }
    }

    async function startUploadAndAnalyze(file) {
        if (!file) return;
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ext !== 'zip' && ext !== 'sql') {
            notify('Format berkas tidak valid. Gunakan .zip atau .sql.', 'error');
            return;
        }

        uploadCancelled = false;
        activeSessionId = null;
        currentAnalysis = null;
        resultPanel.classList.add('hidden');
        analysisPanel.classList.add('hidden');
        progressPanel.classList.remove('hidden');

        const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
        filenameLabel.textContent = `${file.name} (${formatBytes(file.size)})`;
        stageLabel.textContent = 'Menginisialisasi sesi unggah...';
        percentLabel.textContent = '0%';
        progressBar.style.width = '0%';
        chunkDetail.textContent = `Ukuran potongan: ${formatBytes(CHUNK_SIZE)} • Total: ${totalChunks} potongan`;

        try {
            const initRes = await apiJson('/backup/upload/init', {
                filename: file.name,
                total_size: file.size,
                total_chunks: totalChunks,
            });
            activeSessionId = initRes.session.session_id;

            for (let i = 0; i < totalChunks; i++) {
                if (uploadCancelled) {
                    throw new Error('Unggahan dibatalkan oleh pengguna.');
                }
                const start = i * CHUNK_SIZE;
                const end = Math.min(file.size, start + CHUNK_SIZE);
                const slice = file.slice(start, end);
                const chunkHash = await sha256Blob(slice);

                stageLabel.textContent = `Mengunggah potongan ${i + 1} dari ${totalChunks}...`;

                let attempt = 0;
                let uploaded = false;
                let lastErr = null;
                while (attempt < 3 && !uploaded && !uploadCancelled) {
                    attempt++;
                    try {
                        const fd = new FormData();
                        fd.append('session_id', activeSessionId);
                        fd.append('chunk_index', String(i));
                        if (chunkHash) fd.append('sha256', chunkHash);
                        fd.append('chunk', slice, `part_${i}.bin`);
                        await uploadChunkXhr(fd);
                        uploaded = true;
                    } catch (err) {
                        lastErr = err;
                        if (uploadCancelled || attempt >= 3) break;
                        await new Promise(r => setTimeout(r, 800 * attempt));
                    }
                }
                if (!uploaded) {
                    throw lastErr || new Error(`Gagal mengunggah potongan #${i + 1}`);
                }

                const pct = Math.round(((i + 1) / totalChunks) * 90);
                percentLabel.textContent = `${pct}%`;
                progressBar.style.width = `${pct}%`;
                chunkDetail.textContent = `Terkirim ${formatBytes(end)} / ${formatBytes(file.size)} (${i + 1}/${totalChunks} potongan)`;
            }

            stageLabel.textContent = 'Menggabungkan potongan & memverifikasi arsip...';
            percentLabel.textContent = '94%';
            progressBar.style.width = '94%';
            await apiJson('/backup/upload/complete', { session_id: activeSessionId });

            stageLabel.textContent = 'Menjalankan analisis Dry-Run konflik database & media...';
            percentLabel.textContent = '98%';
            progressBar.style.width = '98%';
            const analyzeRes = await apiJson('/backup/analyze', { session_id: activeSessionId });

            percentLabel.textContent = '100%';
            progressBar.style.width = '100%';
            progressPanel.classList.add('hidden');
            renderAnalysis(analyzeRes.analysis);
            notify('Analisis Dry-Run selesai. Silakan tinjau konflik sebelum eksekusi.', 'success');
        } catch (err) {
            progressPanel.classList.add('hidden');
            notify('Gagal: ' + (err.message || err), 'error');
            if (activeSessionId && uploadCancelled) {
                apiJson('/backup/upload/cancel', { session_id: activeSessionId }).catch(() => {});
                activeSessionId = null;
            }
        }
    }

    function renderAnalysis(analysis) {
        currentAnalysis = analysis;
        for (const k of Object.keys(userResolutions)) delete userResolutions[k];
        (analysis.items || []).forEach(it => {
            userResolutions[it.key] = it.default_action;
        });

        const mf = analysis.manifest || {};
        const sm = analysis.summary || {};

        manifestBox.innerHTML = `
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div><div class="text-slate-400">Format &amp; Profil</div><div class="font-bold text-slate-900 dark:text-white">${escapeHtml(mf.format)} (${escapeHtml(mf.profile)})</div></div>
                <div><div class="text-slate-400">Sumber Host</div><div class="font-bold text-slate-900 dark:text-white truncate">${escapeHtml(mf.source_host || '-')}</div></div>
                <div><div class="text-slate-400">Waktu Dibuat</div><div class="font-mono font-semibold text-slate-800 dark:text-slate-200">${escapeHtml((mf.created_at || '').slice(0, 19).replace('T', ' '))}</div></div>
                <div><div class="text-slate-400">Kesesuaian APP_KEY</div><div class="font-bold ${mf.app_key_match ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}">${mf.app_key_match ? 'Cocok' : 'Berbeda (Periksa Ulang API Key)'}</div></div>
            </div>
        `;

        if (Array.isArray(analysis.warnings) && analysis.warnings.length > 0) {
            warningsBox.innerHTML = analysis.warnings.map(w => `
                <div class="rounded-lg border border-amber-300 dark:border-amber-500/40 bg-amber-50 dark:bg-amber-950/30 px-3 py-2 text-xs text-amber-900 dark:text-amber-200">
                    ⚠ ${escapeHtml(w)}
                </div>
            `).join('');
            warningsBox.classList.remove('hidden');
        } else {
            warningsBox.classList.add('hidden');
        }

        const cards = [
            ['Data Baru', sm.new_count || 0, 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-500/40 dark:bg-emerald-950/30 dark:text-emerald-200'],
            ['Duplikat (Skip)', sm.duplicate_count || 0, 'border-slate-300 bg-slate-50 text-slate-800 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200'],
            ['Konflik Data', sm.conflict_count || 0, 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-500/40 dark:bg-amber-950/30 dark:text-amber-200'],
            ['Media Dipulihkan', sm.media_new_count || 0, 'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-500/40 dark:bg-sky-950/30 dark:text-sky-200'],
            ['Log Audit Baru', sm.audit_new_count || 0, 'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-500/40 dark:bg-indigo-950/30 dark:text-indigo-200'],
        ];
        summaryCounters.innerHTML = cards.map(([lbl, val, cls]) => `
            <div class="rounded-lg border px-3 py-2 ${cls}">
                <div class="text-[11px] font-semibold opacity-80">${escapeHtml(lbl)}</div>
                <div class="text-lg font-bold">${Number(val).toLocaleString()}</div>
            </div>
        `).join('');

        if ((sm.conflict_count || 0) > 0) {
            globalConflictActions.classList.remove('hidden');
            currentFilter = 'conflict';
        } else {
            globalConflictActions.classList.add('hidden');
            currentFilter = 'all';
        }
        updateFilterButtons();
        renderItemsList();
        updateMergeSummaryText();
        analysisPanel.classList.remove('hidden');
    }

    function updateFilterButtons() {
        document.querySelectorAll('.analysis-filter-btn').forEach(btn => {
            const active = btn.dataset.filter === currentFilter;
            btn.className = 'analysis-filter-btn px-3 py-1.5 rounded-lg text-xs font-bold transition-colors ' + (
                active
                    ? 'bg-slate-800 text-white dark:bg-slate-200 dark:text-slate-900'
                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600'
            );
        });
    }

    function renderItemsList() {
        const items = (currentAnalysis && currentAnalysis.items) || [];
        const visible = items.filter(it => currentFilter === 'all' || it.status === currentFilter);

        if (visible.length === 0) {
            itemsContainer.innerHTML = '<div class="text-center text-xs text-slate-500 dark:text-slate-400 py-8">Tidak ada item pada kategori filter ini.</div>';
            return;
        }

        const statusBadge = (it) => {
            if (it.status === 'new') return '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">BARU (SISIPKAN)</span>';
            if (it.status === 'duplicate') return '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-300">DUPLIKAT (AUTO-SKIP)</span>';
            return '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300">KONFLIK</span>';
        };

        const actionLabelMap = {
            keep_existing: 'Pertahankan Data Lokal',
            keep_both: 'Simpan Keduanya (Salin Baru)',
            overwrite: 'Timpa dengan Backup',
        };

        itemsContainer.innerHTML = visible.map(it => {
            const selected = userResolutions[it.key] || it.default_action;
            const healBadge = (it.missing_local_media_count > 0)
                ? `<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">+ Auto-Pulihkan ${it.missing_local_media_count} Media Hilang</span>`
                : '';

            let controlHtml = '';
            if (it.status === 'conflict') {
                const opts = (it.allowed_actions || []).map(act =>
                    `<option value="${escapeHtml(act)}" ${selected === act ? 'selected' : ''}>${escapeHtml(actionLabelMap[act] || act)}</option>`
                ).join('');
                controlHtml = `
                    <select data-item-key="${escapeHtml(it.key)}" class="resolution-select rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100">
                        ${opts}
                    </select>
                `;
            } else if (it.status === 'new') {
                controlHtml = `
                    <select data-item-key="${escapeHtml(it.key)}" class="resolution-select rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-slate-800 dark:text-slate-100">
                        <option value="insert" ${selected === 'insert' ? 'selected' : ''}>Tambahkan ke Lokal</option>
                        <option value="keep_existing" ${selected === 'keep_existing' ? 'selected' : ''}>Lewati (Jangan Impor)</option>
                    </select>
                `;
            } else {
                controlHtml = '<span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Identik • Dilewati</span>';
            }

            let compareHtml = '';
            if (it.status === 'conflict') {
                const diffs = (it.diff_fields || []).slice(0, 8).map(f => `<code class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[10px]">${escapeHtml(f)}</code>`).join(' ');
                compareHtml = `
                    <div class="mt-2 pt-2 border-t border-slate-200/70 dark:border-slate-700/70 grid grid-cols-1 md:grid-cols-2 gap-2 text-[11px]">
                        <div class="rounded bg-slate-100/70 dark:bg-slate-900/60 p-2">
                            <span class="font-bold text-slate-700 dark:text-slate-200">Data Lokal Saat Ini:</span>
                            <div class="text-slate-600 dark:text-slate-400 truncate">${escapeHtml(JSON.stringify(it.local_summary || {}))}</div>
                        </div>
                        <div class="rounded bg-orange-50/70 dark:bg-orange-950/20 p-2">
                            <span class="font-bold text-orange-700 dark:text-orange-300">Data Dari Backup:</span>
                            <div class="text-slate-600 dark:text-slate-300 truncate">${escapeHtml(JSON.stringify(it.backup_summary || {}))}</div>
                        </div>
                        ${diffs ? `<div class="md:col-span-2 flex flex-wrap items-center gap-1"><span class="text-slate-500">Perbedaan kolom:</span> ${diffs}</div>` : ''}
                    </div>
                `;
            }

            return `
                <div class="rounded-lg border ${it.status === 'conflict' ? 'border-amber-300/80 dark:border-amber-500/40 bg-amber-50/30 dark:bg-amber-950/10' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900/40'} p-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">${escapeHtml(it.category_label)}</span>
                                ${statusBadge(it)}
                                ${healBadge}
                            </div>
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">${escapeHtml(it.title)}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">${escapeHtml(it.subtitle || '')}</div>
                        </div>
                        <div class="shrink-0">${controlHtml}</div>
                    </div>
                    ${compareHtml}
                </div>
            `;
        }).join('');
    }

    function updateMergeSummaryText() {
        const items = (currentAnalysis && currentAnalysis.items) || [];
        let ins = 0, kb = 0, ov = 0, ke = 0, sk = 0;
        items.forEach(it => {
            const act = userResolutions[it.key] || it.default_action;
            if (act === 'insert') ins++;
            else if (act === 'keep_both') kb++;
            else if (act === 'overwrite') ov++;
            else if (act === 'keep_existing') ke++;
            else sk++;
        });
        mergeSummaryText.textContent = `Rencana Merge: +${ins} Baru • ${kb} Simpan Keduanya • ${ov} Timpa • ${ke} Pertahankan Lokal • ${sk} Duplikat Skip`;
    }

    function renderRestoreResult(res, mode) {
        const heading = mode === 'full_replace' ? 'Full Replace Restore Selesai' : 'Non-Destructive Merge Restore Selesai';
        const rows = mode === 'full_replace'
            ? [
                ['Pernyataan SQL Dieksekusi', res.statements_executed || 0],
                ['Berkas Media Diekstrak', res.media_extracted || 0],
            ]
            : [
                ['Entitas Baru Ditambahkan', res.inserted || 0],
                ['Entitas Disimpan Keduanya', res.kept_both || 0],
                ['Entitas Ditimpa Sesuai Pilihan', res.overwritten || 0],
                ['Data Lokal Dipertahankan', res.kept_existing || 0],
                ['Duplikat Dilewati Aman', res.skipped_duplicates || 0],
                ['Berkas Media Diekstrak', res.media_extracted || 0],
                ['Berkas Media Hilang Dipulihkan', res.media_healed || 0],
                ['Entri Log Audit Digabung', res.audit_inserted || 0],
            ];

        resultPanel.innerHTML = `
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h4 class="text-sm font-bold text-emerald-900 dark:text-emerald-200">${escapeHtml(heading)}</h4>
                    ${res.snapshot_file ? `<p class="text-xs text-emerald-800 dark:text-emerald-300">Snapshot keamanan pra-restore: <code>${escapeHtml(res.snapshot_file)}</code></p>` : ''}
                </div>
                <button type="button" onclick="window.location.reload()" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                    Muat Ulang Statistik
                </button>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                ${rows.map(([lbl, val]) => `
                    <div class="rounded-lg border border-emerald-200 dark:border-emerald-500/30 bg-white/80 dark:bg-slate-900/50 px-3 py-2">
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">${escapeHtml(lbl)}</div>
                        <div class="text-base font-bold text-slate-900 dark:text-white">${Number(val).toLocaleString()}</div>
                    </div>
                `).join('')}
            </div>
        `;
        resultPanel.classList.remove('hidden');
        analysisPanel.classList.add('hidden');
    }

    // Event bindings
    btnChoose?.addEventListener('click', () => fileInput?.click());
    fileInput?.addEventListener('change', (e) => {
        const f = e.target.files && e.target.files[0];
        if (f) startUploadAndAnalyze(f);
        e.target.value = '';
    });

    dropzone?.addEventListener('dragover', (e) => {
        e.preventDefault();
        dropzone.classList.add('border-orange-500');
    });
    dropzone?.addEventListener('dragleave', () => {
        dropzone.classList.remove('border-orange-500');
    });
    dropzone?.addEventListener('drop', (e) => {
        e.preventDefault();
        dropzone.classList.remove('border-orange-500');
        const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
        if (f) startUploadAndAnalyze(f);
    });

    btnCancelUpload?.addEventListener('click', () => {
        uploadCancelled = true;
        if (activeXhr) activeXhr.abort();
    });

    document.querySelectorAll('.analysis-filter-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            currentFilter = btn.dataset.filter || 'all';
            updateFilterButtons();
            renderItemsList();
        });
    });

    itemsContainer?.addEventListener('change', (e) => {
        const sel = e.target.closest('.resolution-select');
        if (!sel) return;
        userResolutions[sel.dataset.itemKey] = sel.value;
        updateMergeSummaryText();
    });

    globalConflictActions?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-bulk-action]');
        if (!btn || !currentAnalysis) return;
        const targetAct = btn.dataset.bulkAction;
        (currentAnalysis.items || []).forEach(it => {
            if (it.status !== 'conflict') return;
            if ((it.allowed_actions || []).includes(targetAct)) {
                userResolutions[it.key] = targetAct;
            }
        });
        renderItemsList();
        updateMergeSummaryText();
    });

    btnResetAnalysis?.addEventListener('click', () => {
        if (activeSessionId) {
            apiJson('/backup/upload/cancel', { session_id: activeSessionId }).catch(() => {});
            activeSessionId = null;
        }
        analysisPanel.classList.add('hidden');
        resultPanel.classList.add('hidden');
    });

    btnExecuteMerge?.addEventListener('click', async () => {
        if (!activeSessionId) return;
        btnExecuteMerge.disabled = true;
        const origText = btnExecuteMerge.textContent;
        btnExecuteMerge.textContent = 'Menjalankan Merge Restore...';
        try {
            const res = await apiJson('/backup/restore', {
                session_id: activeSessionId,
                mode: 'merge',
                resolutions: userResolutions,
            });
            activeSessionId = null;
            renderRestoreResult(res.result || {}, 'merge');
            notify('Merge Restore selesai dijalankan secara non-destruktif!', 'success');
        } catch (err) {
            notify('Gagal menjalankan Merge Restore: ' + (err.message || err), 'error');
        } finally {
            btnExecuteMerge.disabled = false;
            btnExecuteMerge.textContent = origText;
        }
    });

    inputConfirmFull?.addEventListener('input', () => {
        if (btnExecuteFull) {
            btnExecuteFull.disabled = (inputConfirmFull.value.trim() !== 'TIMPA SEMUA');
        }
    });

    btnExecuteFull?.addEventListener('click', async () => {
        if (!activeSessionId || (inputConfirmFull?.value.trim() !== 'TIMPA SEMUA')) return;
        btnExecuteFull.disabled = true;
        const origText = btnExecuteFull.textContent;
        btnExecuteFull.textContent = 'Menjalankan Full Replace...';
        try {
            const res = await apiJson('/backup/restore', {
                session_id: activeSessionId,
                mode: 'full_replace',
                confirm_phrase: 'TIMPA SEMUA',
            });
            activeSessionId = null;
            renderRestoreResult(res.result || {}, 'full_replace');
            notify('Full Replace selesai dijalankan.', 'success');
        } catch (err) {
            notify('Gagal menjalankan Full Replace: ' + (err.message || err), 'error');
        } finally {
            btnExecuteFull.textContent = origText;
            btnExecuteFull.disabled = (inputConfirmFull?.value.trim() !== 'TIMPA SEMUA');
        }
    });

    // =========================================================
    // EXPORT ACTIVE-ONLY TOGGLE
    // =========================================================
    const chkExportActiveOnly = document.getElementById('chkExportActiveOnly');
    const btnExportFullZip = document.getElementById('btnExportFullZip');
    const btnExportLiteZip = document.getElementById('btnExportLiteZip');
    const exportFullSizeLabel = document.getElementById('exportFullSizeLabel');
    const exportLiteSizeLabel = document.getElementById('exportLiteSizeLabel');
    const exportFullCountLabel = document.getElementById('exportFullCountLabel');
    const exportLiteCountLabel = document.getElementById('exportLiteCountLabel');

    function syncExportLinks() {
        const activeOnly = !!(chkExportActiveOnly && chkExportActiveOnly.checked);
        const param = activeOnly ? '1' : '0';
        if (btnExportFullZip) btnExportFullZip.href = `admin.php?action=export_archive&profile=full&active_only=${param}`;
        if (btnExportLiteZip) btnExportLiteZip.href = `admin.php?action=export_archive&profile=lite&active_only=${param}`;
        if (exportFullSizeLabel) exportFullSizeLabel.textContent = '~' + (activeOnly ? exportFullSizeLabel.dataset.activeSize : exportFullSizeLabel.dataset.allSize);
        if (exportLiteSizeLabel) exportLiteSizeLabel.textContent = '~' + (activeOnly ? exportLiteSizeLabel.dataset.activeSize : exportLiteSizeLabel.dataset.allSize);
        if (exportFullCountLabel) exportFullCountLabel.textContent = activeOnly ? exportFullCountLabel.dataset.activeCount : exportFullCountLabel.dataset.allCount;
        if (exportLiteCountLabel) exportLiteCountLabel.textContent = activeOnly ? exportLiteCountLabel.dataset.activeCount : exportLiteCountLabel.dataset.allCount;
    }
    chkExportActiveOnly?.addEventListener('change', syncExportLinks);
    syncExportLinks();

    // =========================================================
    // ORPHAN MEDIA SCANNER & FAIL-CLOSED CLEANUP
    // =========================================================
    const btnScanOrphans = document.getElementById('btnScanOrphans');
    const orphanPreviewContainer = document.getElementById('orphanPreviewContainer');
    const orphanGuaranteeBanner = document.getElementById('orphanGuaranteeBanner');
    const orphanCategoryToolbar = document.getElementById('orphanCategoryToolbar');
    const orphanItemsList = document.getElementById('orphanItemsList');
    const orphanCleanupConfirmBar = document.getElementById('orphanCleanupConfirmBar');
    const orphanSelectedSummary = document.getElementById('orphanSelectedSummary');
    const inputConfirmOrphanDelete = document.getElementById('inputConfirmOrphanDelete');
    const btnExecuteOrphanCleanup = document.getElementById('btnExecuteOrphanCleanup');
    const orphanResultBox = document.getElementById('orphanResultBox');

    let scannedOrphans = [];
    const selectedOrphanSet = new Set();

    function refreshOrphanSelectionSummary() {
        let count = 0;
        let bytes = 0;
        scannedOrphans.forEach(item => {
            if (selectedOrphanSet.has(item.path)) {
                count++;
                bytes += Number(item.size || 0);
            }
        });
        if (orphanSelectedSummary) {
            orphanSelectedSummary.textContent = `${count} berkas dipilih (akan membebaskan ${formatBytes(bytes)})`;
        }
        if (btnExecuteOrphanCleanup) {
            const phraseOk = (inputConfirmOrphanDelete?.value.trim() === 'HAPUS YATIM');
            btnExecuteOrphanCleanup.disabled = !(count > 0 && phraseOk);
        }
    }

    function renderOrphanScan(scan) {
        const sm = scan.summary || {};
        const gr = scan.protected_guarantees || {};
        scannedOrphans = Array.isArray(scan.orphans) ? scan.orphans : [];
        selectedOrphanSet.clear();
        scannedOrphans.forEach(item => {
            if (item.default_selected) {
                selectedOrphanSet.add(item.path);
            }
        });

        if (orphanGuaranteeBanner) {
            orphanGuaranteeBanner.innerHTML = `
                <strong>Terlindungi Aktif:</strong> <strong>${Number(sm.active_files || 0).toLocaleString()} berkas aktif</strong> (${escapeHtml(formatBytes(sm.active_bytes || 0))})
                termasuk <strong>${Number(gr.db_unique_refs_count || 0)}</strong> referensi unik database,
                <strong>${Number(gr.renops_dokumen_protected_count || 0)}</strong> aset versi dokumen RENOPS,
                <strong>${Number(gr.icons_library_protected_count || 0)}</strong> galeri ikon GIS, dan
                <strong>${Number(sm.recent_guarded_files || 0)}</strong> berkas baru dalam masa tenggang (&lt; 24 jam).
            `;
        }

        if (scannedOrphans.length === 0) {
            orphanCategoryToolbar.innerHTML = '<span class="font-semibold text-emerald-700 dark:text-emerald-300">Tidak ada berkas yatim yang perlu dibersihkan. Seluruh ruang penyimpanan sudah efisien.</span>';
            orphanItemsList.innerHTML = '';
            orphanCleanupConfirmBar.classList.add('hidden');
            orphanPreviewContainer.classList.remove('hidden');
            return;
        }

        orphanCategoryToolbar.innerHTML = `
            <div class="font-bold text-slate-800 dark:text-slate-100">
                Ditemukan ${scannedOrphans.length} berkas yatim (${escapeHtml(formatBytes(sm.orphan_bytes || 0))})
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="btnOrphanSelectRecommended" class="px-2.5 py-1 rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 font-semibold hover:bg-slate-100 dark:hover:bg-slate-700">Pilih Rekomendasi Aman</button>
                <button type="button" id="btnOrphanDeselectAll" class="px-2.5 py-1 rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 font-semibold hover:bg-slate-100 dark:hover:bg-slate-700">Batal Pilih Semua</button>
            </div>
        `;

        orphanItemsList.innerHTML = scannedOrphans.map(item => {
            const checked = selectedOrphanSet.has(item.path) ? 'checked' : '';
            const cautionBadge = (item.category === 'renops_dokumen' || item.category === 'siaga_khusus_dokumen')
                ? '<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 text-[10px] font-bold">Folder Dokumen Terbit (Tidak dicentang otomatis)</span>'
                : '';
            return `
                <label class="flex items-start justify-between gap-3 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/50 p-3 cursor-pointer hover:border-orange-400">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <input type="checkbox" class="orphan-item-checkbox mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500" data-orphan-path="${escapeHtml(item.path)}" ${checked}>
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-1.5 py-0.5 rounded bg-slate-200 dark:bg-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-200">${escapeHtml(item.category)}</span>
                                <span class="text-[10px] font-mono text-slate-500 dark:text-slate-400">${escapeHtml(item.age_label)}</span>
                                ${cautionBadge}
                            </div>
                            <div class="text-xs font-mono font-semibold text-slate-900 dark:text-white break-all">${escapeHtml(item.path)}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">${escapeHtml(item.reason)}</div>
                        </div>
                    </div>
                    <div class="text-xs font-mono font-bold text-slate-700 dark:text-slate-200 shrink-0">${escapeHtml(formatBytes(item.size))}</div>
                </label>
            `;
        }).join('');

        orphanCleanupConfirmBar.classList.remove('hidden');
        orphanPreviewContainer.classList.remove('hidden');
        refreshOrphanSelectionSummary();
    }

    btnScanOrphans?.addEventListener('click', async () => {
        btnScanOrphans.disabled = true;
        const origText = btnScanOrphans.textContent;
        btnScanOrphans.textContent = 'Memindai seluruh tabel DB & folder uploads...';
        orphanResultBox?.classList.add('hidden');
        try {
            const res = await fetch(apiUrl('/backup/orphans'), {
                method: 'GET',
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || data.success === false) {
                throw new Error(data.error || data.message || `HTTP ${res.status}`);
            }
            const payload = data.data !== undefined ? data.data : data;
            renderOrphanScan(payload.scan || {});
            notify('Pemindaian berkas yatim selesai.', 'success');
        } catch (err) {
            notify('Gagal memindai berkas yatim: ' + (err.message || err), 'error');
        } finally {
            btnScanOrphans.disabled = false;
            btnScanOrphans.textContent = origText;
        }
    });

    orphanCategoryToolbar?.addEventListener('click', (e) => {
        if (e.target.closest('#btnOrphanSelectRecommended')) {
            selectedOrphanSet.clear();
            scannedOrphans.forEach(it => {
                if (it.default_selected) selectedOrphanSet.add(it.path);
            });
            document.querySelectorAll('.orphan-item-checkbox').forEach(cb => {
                cb.checked = selectedOrphanSet.has(cb.dataset.orphanPath);
            });
            refreshOrphanSelectionSummary();
        } else if (e.target.closest('#btnOrphanDeselectAll')) {
            selectedOrphanSet.clear();
            document.querySelectorAll('.orphan-item-checkbox').forEach(cb => {
                cb.checked = false;
            });
            refreshOrphanSelectionSummary();
        }
    });

    orphanItemsList?.addEventListener('change', (e) => {
        const cb = e.target.closest('.orphan-item-checkbox');
        if (!cb) return;
        const path = cb.dataset.orphanPath || '';
        if (cb.checked) selectedOrphanSet.add(path);
        else selectedOrphanSet.delete(path);
        refreshOrphanSelectionSummary();
    });

    inputConfirmOrphanDelete?.addEventListener('input', refreshOrphanSelectionSummary);

    btnExecuteOrphanCleanup?.addEventListener('click', async () => {
        const paths = Array.from(selectedOrphanSet);
        if (paths.length === 0 || (inputConfirmOrphanDelete?.value.trim() !== 'HAPUS YATIM')) return;
        btnExecuteOrphanCleanup.disabled = true;
        const origText = btnExecuteOrphanCleanup.textContent;
        btnExecuteOrphanCleanup.textContent = 'Memverifikasi ulang & membersihkan...';
        try {
            const res = await apiJson('/backup/orphans/cleanup', {
                paths,
                confirm_phrase: 'HAPUS YATIM',
            });
            const cl = res.cleanup || {};
            if (orphanResultBox) {
                orphanResultBox.innerHTML = `
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-emerald-900 dark:text-emerald-200">
                        <div>
                            <div class="font-bold">Pembersihan Selesai: ${Number(cl.deleted_count || 0)} berkas yatim dihapus (${escapeHtml(formatBytes(cl.freed_bytes || 0))} dihemat)</div>
                            ${(cl.skipped_count || 0) > 0 ? `<div class="text-[11px] opacity-80">${Number(cl.skipped_count)} berkas dilewati karena masuk daftar perlindungan server.</div>` : ''}
                        </div>
                        <button type="button" onclick="window.location.reload()" class="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shrink-0">
                            Muat Ulang Statistik
                        </button>
                    </div>
                `;
                orphanResultBox.classList.remove('hidden');
            }
            orphanPreviewContainer?.classList.add('hidden');
            if (inputConfirmOrphanDelete) inputConfirmOrphanDelete.value = '';
            notify(`Berhasil membersihkan ${cl.deleted_count || 0} berkas yatim (${formatBytes(cl.freed_bytes || 0)}).`, 'success');
        } catch (err) {
            notify('Pembersihan dibatalkan: ' + (err.message || err), 'error');
        } finally {
            btnExecuteOrphanCleanup.textContent = origText;
            refreshOrphanSelectionSummary();
        }
    });
})();

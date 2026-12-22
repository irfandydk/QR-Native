/**
 * QR-SAR - Frontend JS Editor DRAF, Edit Langsung 2-Arah (Dokumen <-> WA) & Penerbitan QR Siaga SAR Khusus
 */
(function () {
    'use strict';

    const root = document.getElementById('skDokEditorRoot');
    if (!root) return;

    const BASE = (window.BASE_URL || '').replace(/\/+$/, '');
    const idPeriode = Number(root.dataset.idPeriode || 0);
    const tanggal = root.dataset.tanggal || '';
    let rev = Number(root.dataset.rev || 0);
    let siagaMap = {};
    let waGabungan = '';
    let BOOT = { baseUrl: BASE, waGabungan: '', poskos: [], allLaporan: [], studioCollages: [], sections: {}, styles: {}, canModifyDate: true, canDeletePublishedDoc: true };
    const dirtyCells = new Map();
    let sectionDirty = false;
    let stylesDirty = false;
    let catatanPenutupMap = {};
    let textOverrides = {};
    let docStyles = { global: {}, elements: {} };

    const FONT_STACKS = {
        'Arial': 'Arial, Helvetica, sans-serif',
        'Times New Roman': "'Times New Roman', Times, serif",
        'Calibri': "Calibri, 'Segoe UI', Arial, sans-serif",
        'Georgia': 'Georgia, serif',
        'Tahoma': 'Tahoma, Geneva, sans-serif',
        'Verdana': 'Verdana, Geneva, sans-serif',
        'Courier New': "'Courier New', Courier, monospace",
    };

    function asPlainObj(val) {
        return (val && typeof val === 'object' && !Array.isArray(val)) ? Object.assign({}, val) : {};
    }

    try {
        siagaMap = JSON.parse(root.dataset.siagaMap || '{}') || {};
    } catch {
        siagaMap = {};
    }
    try {
        const bootEl = document.getElementById('skDokBootstrap');
        BOOT = Object.assign(BOOT, bootEl ? JSON.parse(bootEl.textContent || '{}') : {});
        waGabungan = String(BOOT.waGabungan || '');
        const bootSections = asPlainObj(BOOT.sections);
        catatanPenutupMap = asPlainObj(bootSections.catatan_penutup_map);
        textOverrides = asPlainObj(bootSections.text_overrides);
        const bootStyles = asPlainObj(BOOT.styles);
        const rawEls = asPlainObj(bootStyles.elements);
        const clonedEls = {};
        Object.keys(rawEls).forEach((k) => {
            const p = asPlainObj(rawEls[k]);
            if (Object.keys(p).length > 0) clonedEls[k] = p;
        });
        docStyles = {
            global: asPlainObj(bootStyles.global),
            elements: clonedEls,
        };
    } catch {
        waGabungan = '';
    }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function toRoman(num) {
        const map = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV'];
        return map[Number(num)] || String(num);
    }

    function apiUrl(path) {
        return `${BASE}/api/index.php?path=${encodeURIComponent(path)}`;
    }

    async function apiFetch(path, json = null, isFormData = false, method = 'POST') {
        const headers = {};
        if (window.CSRF_TOKEN) headers['X-CSRF-Token'] = window.CSRF_TOKEN;
        const opts = {
            method,
            credentials: 'same-origin',
            headers,
        };
        if (method !== 'DELETE' && method !== 'GET') {
            if (isFormData) {
                opts.body = json;
            } else {
                headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(json);
            }
        }
        const res = await fetch(apiUrl(path), opts);
        const payload = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error((payload && (payload.error || payload.message)) || `Permintaan gagal (${res.status})`);
        }
        return payload.data !== undefined ? payload.data : payload;
    }

    function notify(type, title, text) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: type, title, text: text || '', timer: type === 'success' ? 1800 : undefined, showConfirmButton: type !== 'success' });
        } else {
            alert(title + (text ? '\n' + text : ''));
        }
    }

    // Fallback plaintext-only untuk browser lama
    const supportsPlaintextOnly = (() => {
        try {
            const d = document.createElement('div');
            d.contentEditable = 'plaintext-only';
            return d.contentEditable === 'plaintext-only';
        } catch {
            return false;
        }
    })();

    const dirtyBadge = document.getElementById('skInlineDirtyBadge');
    function hasUnsavedChanges() {
        return dirtyCells.size > 0 || sectionDirty || stylesDirty;
    }
    function syncDirtyBadge() {
        if (!dirtyBadge) return;
        const hasDirty = hasUnsavedChanges();
        dirtyBadge.classList.toggle('hidden', !hasDirty);
        dirtyBadge.classList.toggle('inline-flex', hasDirty);
    }

    function normalizeText(raw) {
        return String(raw || '')
            .replace(/\r\n?/g, '\n')
            .split('\n')
            .map((ln) => ln.trimEnd())
            .join('\n')
            .replace(/\n{3,}/g, '\n\n')
            .trim();
    }

    function syncEditableState(el, markDirty = true) {
        if (!el) return;
        const secMap = el.dataset.sectionMap || '';
        const secKey = el.dataset.sectionKey || '';
        if (secMap && secKey) {
            const val = normalizeText(el.innerText);
            if (secMap === 'catatan_penutup_map') {
                catatanPenutupMap[secKey] = val;
            } else if (secMap === 'text_overrides') {
                textOverrides[secKey] = val;
            }
            if (markDirty) {
                sectionDirty = true;
                el.classList.add('is-dirty');
            }
            syncDirtyBadge();
            return;
        }
        const scope = el.dataset.inlineScope || '';
        if (scope) {
            const key = [
                scope,
                el.dataset.poskoId || '0',
                el.dataset.laporanIds || '',
                el.dataset.field || '',
                el.dataset.dokPath || '',
            ].join('|');
            if (markDirty) {
                el.classList.add('is-dirty');
                dirtyCells.set(key, el);
                syncDirtyBadge();
            }
        }
    }

    // --- Unified Undo / Redo History Engine (Teks + Format) ---
    const MAX_HISTORY = 80;
    const undoStack = [];
    const redoStack = [];
    const pendingTextMap = new Map();
    const docWrap = document.getElementById('skDocWrap');
    let activeEl = null;
    let formatScope = 'element'; // 'element' | 'global'

    const btnUndo = document.getElementById('btnSkFmtUndo');
    const btnRedo = document.getElementById('btnSkFmtRedo');
    const btnScope = document.getElementById('btnSkFmtScope');
    const scopeTextEl = document.getElementById('skFmtScopeText');
    const targetLabelEl = document.getElementById('skFmtTargetLabel');
    const fontSelect = document.getElementById('skFmtFont');
    const sizeValEl = document.getElementById('skFmtSizeVal');
    const lineHeightSelect = document.getElementById('skFmtLineHeight');
    const btnBold = document.getElementById('btnSkFmtBold');
    const btnItalic = document.getElementById('btnSkFmtItalic');
    const btnUnderline = document.getElementById('btnSkFmtUnderline');
    const btnResetFmt = document.getElementById('btnSkFmtReset');
    const alignButtons = Array.from(document.querySelectorAll('.sk-fmt-align'));
    const elOnlyButtons = Array.from(document.querySelectorAll('.sk-fmt-el-only'));
    const floatingBar = document.getElementById('skFloatingFormatBar');
    const expandBtn = document.getElementById('skFloatingFormatExpand');
    const minimizeBtn = document.getElementById('btnSkFmtMinimize');

    function cloneObj(obj) {
        return JSON.parse(JSON.stringify(obj || {}));
    }

    function updateHistoryButtons() {
        if (btnUndo) btnUndo.disabled = undoStack.length === 0;
        if (btnRedo) btnRedo.disabled = redoStack.length === 0;
    }

    function pushHistory(entry) {
        undoStack.push(entry);
        if (undoStack.length > MAX_HISTORY) {
            undoStack.shift();
        }
        redoStack.length = 0;
        updateHistoryButtons();
    }

    function flushPendingText(el) {
        const keys = el ? [el] : Array.from(pendingTextMap.keys());
        keys.forEach((target) => {
            const pending = pendingTextMap.get(target);
            if (!pending) return;
            clearTimeout(pending.timer);
            pendingTextMap.delete(target);
            const afterHtml = target.innerHTML;
            if (afterHtml !== pending.beforeHtml) {
                pushHistory({
                    type: 'text',
                    el: target,
                    beforeHtml: pending.beforeHtml,
                    afterHtml,
                });
                target._skLastHtml = afterHtml;
            }
        });
    }

    function applyGlobalCssVars() {
        if (!docWrap) return;
        const g = asPlainObj(docStyles.global);
        if (g.fontFamily && FONT_STACKS[g.fontFamily]) {
            docWrap.style.setProperty('--sk-font-family', FONT_STACKS[g.fontFamily]);
        } else {
            docWrap.style.removeProperty('--sk-font-family');
        }
        if (g.fontSizePt !== undefined && g.fontSizePt !== null && g.fontSizePt !== '') {
            docWrap.style.setProperty('--sk-font-size', `${g.fontSizePt}pt`);
        } else {
            docWrap.style.removeProperty('--sk-font-size');
        }
        if (g.lineHeight !== undefined && g.lineHeight !== null && g.lineHeight !== '') {
            docWrap.style.setProperty('--sk-line-height', String(g.lineHeight));
        } else {
            docWrap.style.removeProperty('--sk-line-height');
        }
    }

    function applyElementStyleProps(styleKey) {
        if (!styleKey) return;
        const el = document.querySelector(`.sk-editable[data-style-key="${CSS.escape(styleKey)}"]`);
        if (!el) return;
        const base = el._skBaseStyle || {};
        const p = asPlainObj(docStyles.elements[styleKey]);

        el.style.fontFamily = (p.fontFamily && FONT_STACKS[p.fontFamily]) ? FONT_STACKS[p.fontFamily] : (base.fontFamily || '');
        el.style.fontSize = (p.fontSizePt !== undefined && p.fontSizePt !== null && p.fontSizePt !== '') ? `${p.fontSizePt}pt` : (base.fontSize || '');
        el.style.lineHeight = (p.lineHeight !== undefined && p.lineHeight !== null && p.lineHeight !== '') ? String(p.lineHeight) : (base.lineHeight || '');
        el.style.fontWeight = p.fontWeight ? (p.fontWeight === 'bold' ? '700' : '400') : (base.fontWeight || '');
        el.style.fontStyle = p.fontStyle || (base.fontStyle || '');
        el.style.textDecoration = p.textDecoration || (base.textDecoration || '');
        el.style.textAlign = p.textAlign || (base.textAlign || '');
        if (p.textAlign === 'justify') {
            el.style.textJustify = 'inter-word';
        } else {
            el.style.textJustify = base.textJustify || '';
        }
    }

    function matchFontName(computedFont) {
        const lower = String(computedFont || '').toLowerCase();
        const names = Object.keys(FONT_STACKS);
        for (let i = 0; i < names.length; i++) {
            if (lower.includes(names[i].toLowerCase())) {
                return names[i];
            }
        }
        return 'Arial';
    }

    function pxToPtHalf(pxVal) {
        const px = parseFloat(pxVal);
        if (!Number.isFinite(px) || px <= 0) return 8.5;
        return Math.round(((px * 72) / 96) * 2) / 2;
    }

    function getEffectiveScope() {
        if (!activeEl || !activeEl.dataset.styleKey) return 'global';
        return formatScope === 'global' ? 'global' : 'element';
    }

    function getCurrentFontSizePt(scope) {
        if (scope === 'element' && activeEl) {
            const key = activeEl.dataset.styleKey;
            const p = docStyles.elements[key];
            if (p && Number.isFinite(Number(p.fontSizePt))) return Number(p.fontSizePt);
            return pxToPtHalf(window.getComputedStyle(activeEl).fontSize);
        }
        if (Number.isFinite(Number(docStyles.global.fontSizePt))) return Number(docStyles.global.fontSizePt);
        return 8.5;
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
            const label = scope === 'global'
                ? 'Seluruh Dok.'
                : (activeEl?.dataset.styleLabel || 'Sel aktif');
            targetLabelEl.textContent = label;
            targetLabelEl.title = label;
        }

        elOnlyButtons.forEach((b) => {
            b.disabled = !isEl;
        });

        let curFont = 'Arial';
        let curSize = 8.5;
        let curLh = '1.25';
        let curBold = false;
        let curItalic = false;
        let curUnderline = false;
        let curAlign = 'left';

        if (isEl) {
            const key = activeEl.dataset.styleKey;
            const p = asPlainObj(docStyles.elements[key]);
            const cs = window.getComputedStyle(activeEl);
            curFont = p.fontFamily || matchFontName(cs.fontFamily);
            curSize = Number.isFinite(Number(p.fontSizePt)) ? Number(p.fontSizePt) : pxToPtHalf(cs.fontSize);
            if (p.lineHeight !== undefined) {
                curLh = String(p.lineHeight);
            } else {
                const lhPx = parseFloat(cs.lineHeight);
                const fsPx = parseFloat(cs.fontSize);
                if (Number.isFinite(lhPx) && Number.isFinite(fsPx) && fsPx > 0) {
                    const ratio = Math.round((lhPx / fsPx) * 20) / 20;
                    curLh = String(ratio);
                }
            }
            curBold = p.fontWeight ? p.fontWeight === 'bold' : (parseInt(cs.fontWeight, 10) >= 600);
            curItalic = p.fontStyle ? p.fontStyle === 'italic' : (cs.fontStyle === 'italic');
            const decoStr = p.textDecoration || cs.textDecorationLine || cs.textDecoration || '';
            curUnderline = String(decoStr).includes('underline');
            const ta = p.textAlign || cs.textAlign || 'left';
            curAlign = (ta === 'start') ? 'left' : (ta === 'end' ? 'right' : ta);
        } else {
            const g = asPlainObj(docStyles.global);
            curFont = g.fontFamily || 'Arial';
            curSize = Number.isFinite(Number(g.fontSizePt)) ? Number(g.fontSizePt) : 8.5;
            curLh = g.lineHeight !== undefined ? String(g.lineHeight) : '1.25';
        }

        if (fontSelect) fontSelect.value = FONT_STACKS[curFont] ? curFont : 'Arial';
        if (sizeValEl) sizeValEl.textContent = `${Number(curSize.toFixed(1))}pt`;
        if (lineHeightSelect) {
            const opts = Array.from(lineHeightSelect.options).map((o) => o.value);
            if (opts.includes(curLh)) {
                lineHeightSelect.value = curLh;
            } else {
                // Pilih opsi terdekat
                const targetNum = parseFloat(curLh) || 1.25;
                let closest = '1.25';
                let minDiff = Infinity;
                opts.forEach((ov) => {
                    const d = Math.abs(parseFloat(ov) - targetNum);
                    if (d < minDiff) {
                        minDiff = d;
                        closest = ov;
                    }
                });
                lineHeightSelect.value = closest;
            }
        }

        setBtnActive(btnBold, Boolean(isEl && curBold));
        setBtnActive(btnItalic, Boolean(isEl && curItalic));
        setBtnActive(btnUnderline, Boolean(isEl && curUnderline));
        alignButtons.forEach((b) => {
            setBtnActive(b, Boolean(isEl && b.dataset.align === curAlign));
        });
    }

    function mutateStyle(mutator, forceScope = null) {
        flushPendingText();
        const scope = forceScope || getEffectiveScope();
        if (scope === 'element') {
            if (!activeEl || !activeEl.dataset.styleKey) return;
            const key = activeEl.dataset.styleKey;
            const before = cloneObj(docStyles.elements[key] || {});
            const next = cloneObj(before);
            mutator(next);
            if (Object.keys(next).length === 0) {
                delete docStyles.elements[key];
            } else {
                docStyles.elements[key] = next;
            }
            const after = cloneObj(docStyles.elements[key] || {});
            if (JSON.stringify(before) !== JSON.stringify(after)) {
                pushHistory({ type: 'style', scope: 'element', key, before, after });
                applyElementStyleProps(key);
                stylesDirty = true;
                syncDirtyBadge();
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
                syncDirtyBadge();
            }
        }
        syncToolbarUi();
    }

    function applyHistoryEntry(entry, direction) {
        if (!entry) return;
        if (entry.type === 'text' && entry.el) {
            const targetHtml = direction === 'undo' ? entry.beforeHtml : entry.afterHtml;
            entry.el.innerHTML = targetHtml;
            entry.el._skLastHtml = targetHtml;
            syncEditableState(entry.el, true);
            setActiveEditable(entry.el);
        } else if (entry.type === 'style') {
            const snapshot = cloneObj(direction === 'undo' ? entry.before : entry.after);
            if (entry.scope === 'global') {
                docStyles.global = snapshot;
                applyGlobalCssVars();
            } else if (entry.key) {
                if (Object.keys(snapshot).length === 0) {
                    delete docStyles.elements[entry.key];
                } else {
                    docStyles.elements[entry.key] = snapshot;
                }
                applyElementStyleProps(entry.key);
            }
            stylesDirty = true;
            syncDirtyBadge();
            syncToolbarUi();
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
        if (activeEl) {
            activeEl.classList.remove('is-fmt-active');
        }
        activeEl = el || null;
        if (activeEl) {
            activeEl.classList.add('is-fmt-active');
        }
        syncToolbarUi();
    }

    // Pasang pelacak perubahan pada seluruh sel & teks yang bisa diedit langsung
    document.querySelectorAll('.sk-editable').forEach((el) => {
        if (!supportsPlaintextOnly) {
            el.contentEditable = 'true';
        }
        // Simpan gaya awal hasil render server agar Reset mengembalikan default struktural (mis. underline nama TTD)
        el._skBaseStyle = {
            fontFamily: el.style.fontFamily || '',
            fontSize: el.style.fontSize || '',
            lineHeight: el.style.lineHeight || '',
            fontWeight: el.style.fontWeight || '',
            fontStyle: el.style.fontStyle || '',
            textDecoration: el.style.textDecoration || '',
            textAlign: el.style.textAlign || '',
            textJustify: el.style.textJustify || '',
        };
        // Bersihkan gaya tersimpan dari base jika properti memang ada di docStyles.elements
        const sk = el.dataset.styleKey || '';
        const saved = sk ? asPlainObj(docStyles.elements[sk]) : {};
        if (saved.fontFamily) el._skBaseStyle.fontFamily = '';
        if (saved.fontSizePt !== undefined) el._skBaseStyle.fontSize = '';
        if (saved.lineHeight !== undefined) el._skBaseStyle.lineHeight = '';
        if (saved.fontWeight) el._skBaseStyle.fontWeight = '';
        if (saved.fontStyle) el._skBaseStyle.fontStyle = '';
        if (saved.textDecoration) {
            el._skBaseStyle.textDecoration = (sk === 'pen_nama') ? 'underline' : '';
        }
        if (saved.textAlign) {
            el._skBaseStyle.textAlign = '';
            el._skBaseStyle.textJustify = '';
        }
        el._skLastHtml = el.innerHTML;

        el.addEventListener('focus', () => {
            setActiveEditable(el);
        });

        el.addEventListener('input', () => {
            syncEditableState(el, true);
            const existing = pendingTextMap.get(el);
            const beforeHtml = existing ? existing.beforeHtml : el._skLastHtml;
            if (existing) clearTimeout(existing.timer);
            const timer = setTimeout(() => {
                pendingTextMap.delete(el);
                const afterHtml = el.innerHTML;
                if (afterHtml !== beforeHtml) {
                    pushHistory({ type: 'text', el, beforeHtml, afterHtml });
                    el._skLastHtml = afterHtml;
                }
            }, 350);
            pendingTextMap.set(el, { beforeHtml, timer });
        });

        el.addEventListener('blur', () => {
            flushPendingText(el);
        });
    });

    // Pastikan fokus sel tidak hilang saat menekan tombol toolbar format
    if (floatingBar) {
        floatingBar.querySelectorAll('button').forEach((btn) => {
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
            });
        });
    }

    btnUndo?.addEventListener('click', doUndo);
    btnRedo?.addEventListener('click', doRedo);

    btnScope?.addEventListener('click', () => {
        formatScope = (formatScope === 'element') ? 'global' : 'element';
        syncToolbarUi();
    });

    fontSelect?.addEventListener('change', () => {
        const val = fontSelect.value;
        if (!FONT_STACKS[val]) return;
        mutateStyle((st) => {
            st.fontFamily = val;
        });
    });

    function bumpFontSize(delta) {
        const scope = getEffectiveScope();
        const cur = getCurrentFontSizePt(scope);
        const nextPt = Math.max(6.5, Math.min(20, Math.round((cur + delta) * 2) / 2));
        mutateStyle((st) => {
            st.fontSizePt = nextPt;
        }, scope);
    }

    document.getElementById('btnSkFmtSizeDec')?.addEventListener('click', () => bumpFontSize(-0.5));
    document.getElementById('btnSkFmtSizeInc')?.addEventListener('click', () => bumpFontSize(0.5));

    function toggleBold() {
        if (getEffectiveScope() !== 'element' || !activeEl) return;
        const cs = window.getComputedStyle(activeEl);
        const curBold = docStyles.elements[activeEl.dataset.styleKey]?.fontWeight
            ? docStyles.elements[activeEl.dataset.styleKey].fontWeight === 'bold'
            : (parseInt(cs.fontWeight, 10) >= 600);
        mutateStyle((st) => {
            st.fontWeight = curBold ? 'normal' : 'bold';
        }, 'element');
    }

    function toggleItalic() {
        if (getEffectiveScope() !== 'element' || !activeEl) return;
        const cs = window.getComputedStyle(activeEl);
        const curItalic = docStyles.elements[activeEl.dataset.styleKey]?.fontStyle
            ? docStyles.elements[activeEl.dataset.styleKey].fontStyle === 'italic'
            : (cs.fontStyle === 'italic');
        mutateStyle((st) => {
            st.fontStyle = curItalic ? 'normal' : 'italic';
        }, 'element');
    }

    function toggleUnderline() {
        if (getEffectiveScope() !== 'element' || !activeEl) return;
        const cs = window.getComputedStyle(activeEl);
        const p = docStyles.elements[activeEl.dataset.styleKey];
        const deco = p?.textDecoration || cs.textDecorationLine || cs.textDecoration || '';
        const curU = String(deco).includes('underline');
        mutateStyle((st) => {
            st.textDecoration = curU ? 'none' : 'underline';
        }, 'element');
    }

    btnBold?.addEventListener('click', toggleBold);
    btnItalic?.addEventListener('click', toggleItalic);
    btnUnderline?.addEventListener('click', toggleUnderline);

    alignButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            if (getEffectiveScope() !== 'element' || !activeEl) return;
            const align = btn.dataset.align || 'left';
            mutateStyle((st) => {
                st.textAlign = align;
            }, 'element');
        });
    });

    lineHeightSelect?.addEventListener('change', () => {
        const num = parseFloat(lineHeightSelect.value);
        if (!Number.isFinite(num)) return;
        mutateStyle((st) => {
            st.lineHeight = Math.max(1, Math.min(2.2, Math.round(num * 100) / 100));
        });
    });

    btnResetFmt?.addEventListener('click', () => {
        mutateStyle((st) => {
            Object.keys(st).forEach((k) => delete st[k]);
        });
    });

    // Minimize / Expand Floating Bar (disimpan per sesi tab browser)
    function setFmtBarCollapsed(collapsed) {
        if (!floatingBar || !expandBtn) return;
        floatingBar.classList.toggle('hidden', collapsed);
        floatingBar.classList.toggle('flex', !collapsed);
        expandBtn.classList.toggle('hidden', !collapsed);
        expandBtn.classList.toggle('inline-flex', collapsed);
        try {
            sessionStorage.setItem('sk_fmt_bar_collapsed', collapsed ? '1' : '0');
        } catch {
            // abaikan
        }
    }
    minimizeBtn?.addEventListener('click', () => setFmtBarCollapsed(true));
    expandBtn?.addEventListener('click', () => setFmtBarCollapsed(false));
    try {
        if (sessionStorage.getItem('sk_fmt_bar_collapsed') === '1') {
            setFmtBarCollapsed(true);
        }
    } catch {
        // abaikan
    }

    // Shortcut keyboard (Undo/Redo/B/I/U) terbatas di dalam editor kertas
    document.addEventListener('keydown', (e) => {
        const target = e.target;
        if (!(target instanceof Element) || !root.contains(target)) return;
        const tag = target.tagName;
        const isEditable = target.classList.contains('sk-editable');
        if (!isEditable && (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT')) return;

        const mod = e.ctrlKey || e.metaKey;
        if (!mod) return;
        const k = e.key.toLowerCase();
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

    function collectInlineEdits() {
        const edits = [];
        dirtyCells.forEach((el) => {
            const idPosko = Number(el.dataset.poskoId || 0);
            const field = String(el.dataset.field || '').trim();
            if (idPosko <= 0 || !field) return;
            const poskoIds = (el.dataset.poskoIds || '')
                .split(',')
                .map((x) => Number(x.trim()))
                .filter((x) => x > 0);
            const laporanIds = (el.dataset.laporanIds || '')
                .split(',')
                .map((x) => Number(x.trim()))
                .filter((x) => x > 0);
            const normalizedVal = normalizeText(el.innerText);
            edits.push({
                id_posko: idPosko,
                id_laporan: Number(el.dataset.laporanId || 0),
                laporan_ids: laporanIds,
                path: el.dataset.dokPath || '',
                posko_ids: poskoIds,
                field,
                mode: el.dataset.mode || '',
                value: normalizedVal,
            });
        });
        return edits;
    }

    // Render QR Code di dalam kertas editor jika sudah pernah terbit
    const canvas = document.getElementById('qrCanvas');
    const imgEl = document.getElementById('qrImg');
    if (canvas && canvas.dataset.qrUrl && typeof QRCode !== 'undefined') {
        QRCode.toCanvas(canvas, canvas.dataset.qrUrl, {
            width: 200,
            margin: 1,
            color: { dark: '#0a0f1d', light: '#ffffff' },
            errorCorrectionLevel: 'H',
        }, (err) => {
            if (err || !imgEl) return;
            try {
                imgEl.src = canvas.toDataURL('image/png');
                imgEl.classList.remove('sk-qr-off');
                canvas.classList.add('sk-qr-off');
            } catch {
                // fallback canvas
            }
        });
    }

    // Toggle YA / TDK pada Bagian C
    document.querySelectorAll('.sk-siaga-toggle').forEach((btn) => {
        btn.addEventListener('click', () => {
            const opId = String(btn.dataset.opId);
            const val = btn.dataset.value === 'YA' ? 'YA' : 'TDK';
            siagaMap[opId] = val;
            document.querySelectorAll(`.sk-siaga-toggle[data-op-id="${opId}"]`).forEach((b) => {
                b.classList.toggle('is-active', b.dataset.value === val);
            });
        });
    });

    const CAN_MODIFY_DATE = BOOT.canModifyDate !== false && root.dataset.canModifyDate !== '0';
    const CAN_DELETE_PUBLISHED = BOOT.canDeletePublishedDoc !== false;

    async function saveDraft(silent = false) {
        if (!CAN_MODIFY_DATE) {
            throw new Error('Akun selain administrator tidak dapat mengubah draf pada hari yang sudah berlalu.');
        }
        flushPendingText();
        const catatan = document.getElementById('skCatatanTambahan')?.value || '';
        const inlineEdits = collectInlineEdits();
        const res = await apiFetch('/siaga-khusus/dokumen/draft', {
            id_periode: idPeriode,
            tanggal,
            rev,
            sections: {
                catatan_tambahan: catatan,
                catatan_penutup_map: catatanPenutupMap,
                text_overrides: textOverrides,
            },
            styles: docStyles,
            siaga_khusus_map: siagaMap,
            inline_edits: inlineEdits,
        });
        rev = Number(res.rev ?? rev);
        root.dataset.rev = String(rev);
        if (typeof res.wa_gabungan === 'string' && res.wa_gabungan !== '') {
            waGabungan = res.wa_gabungan;
        }
        const syncedCount = Array.isArray(res.synced_poskos) ? res.synced_poskos.length : 0;
        dirtyCells.forEach((el) => el.classList.remove('is-dirty'));
        dirtyCells.clear();
        document.querySelectorAll('.sk-editable.is-dirty').forEach((el) => el.classList.remove('is-dirty'));
        sectionDirty = false;
        stylesDirty = false;
        syncDirtyBadge();

        if (!silent) {
            const msg = syncedCount > 0
                ? `Draf #${rev} tersimpan & ${syncedCount} posko disinkronkan ke WA Unit/Gabungan.`
                : `Revisi draf #${rev} berhasil disimpan.`;
            notify('success', 'Draf Tersimpan', msg);
            if (syncedCount > 0) {
                setTimeout(() => window.location.reload(), 900);
            }
        }
        return rev;
    }

    document.getElementById('btnSkSaveDraft')?.addEventListener('click', async () => {
        try {
            await saveDraft(false);
        } catch (err) {
            notify('error', 'Gagal menyimpan draf', err.message);
        }
    });

    // --- Dropdown Unduh (Draf PDF / Final PDF) ---
    const dlWrap = document.getElementById('skDownloadWrap');
    const dlToggle = document.getElementById('btnSkDownloadToggle');
    const dlMenu = document.getElementById('skDownloadMenu');
    const setDlMenuOpen = (open) => {
        if (!dlMenu || !dlToggle) return;
        dlMenu.classList.toggle('hidden', !open);
        dlToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    dlToggle?.addEventListener('click', (e) => {
        e.stopPropagation();
        setDlMenuOpen(dlMenu.classList.contains('hidden'));
    });
    document.addEventListener('click', (e) => {
        if (dlWrap && !dlWrap.contains(e.target)) {
            setDlMenuOpen(false);
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setDlMenuOpen(false);
        }
    });

    document.getElementById('btnSkDownloadDraft')?.addEventListener('click', async (e) => {
        const link = e.currentTarget;
        setDlMenuOpen(false);
        if (hasUnsavedChanges()) {
            e.preventDefault();
            try {
                await saveDraft(true);
                window.open(link.href, '_blank', 'noopener');
            } catch (err) {
                notify('error', 'Gagal menyimpan draf sebelum unduh', err.message);
            }
        }
    });

    document.getElementById('btnSkDownloadFinal')?.addEventListener('click', () => {
        setDlMenuOpen(false);
    });

    // --- Hapus Dokumen Terbit / Riwayat Versi ---
    document.querySelectorAll('.sk-btn-del-version').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!CAN_DELETE_PUBLISHED) {
                return notify('warning', 'Akses Dibatasi', 'Hanya administrator yang dapat menghapus dokumen Siaga SAR Khusus yang telah terbit.');
            }
            const idDokumen = Number(btn.dataset.idDokumen || 0);
            const versi = Number(btn.dataset.versi || 0);
            const status = btn.dataset.status || '';
            if (idDokumen <= 0) return;

            const desc = `Versi v${versi} (${status}) akan dihapus permanen beserta berkas kolase bekunya dan tautan QR tidak lagi berlaku. Jika masih ada versi lebih lama, versi tersebut akan kembali menjadi TERBIT.`;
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
                const res = await apiFetch(`/siaga-khusus/dokumen/${idDokumen}`, null, false, 'DELETE');
                const del = res.deleted || res;
                const promoMsg = del.promoted_versi
                    ? ` Versi v${del.promoted_versi} dipromosikan kembali menjadi TERBIT.`
                    : ' Status dokumen kembali menjadi DRAF.';
                if (typeof Swal !== 'undefined') {
                    await Swal.fire({
                        icon: 'success',
                        title: `v${versi} Dihapus`,
                        text: `Dokumen terbit berhasil dihapus.${promoMsg}`,
                        timer: 1800,
                        showConfirmButton: false,
                    });
                }
                window.location.reload();
            } catch (err) {
                notify('error', 'Gagal menghapus dokumen terbit', err.message);
                btn.disabled = false;
            }
        });
    });

    // --- Panel Kelola Dokumentasi Bagian D (Per Tim / Regu) ---
    const dokPanel = document.getElementById('skDokBagianDPanel');
    const dokPanelContainer = document.getElementById('skDokPerTimList');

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

    function renderPerTimDokPanel() {
        if (!dokPanelContainer) return;
        const poskos = BOOT.poskos || [];
        const allLap = BOOT.allLaporan || [];
        const eyeIcon = (window.SkStudioPicker && window.SkStudioPicker.EYE_SVG) || '&#128065;';

        if (!poskos.length) {
            dokPanelContainer.innerHTML = '<p class="text-slate-400 italic">Belum ada posko terdaftar pada periode ini.</p>';
            return;
        }

        dokPanelContainer.innerHTML = poskos.map((pk) => {
            const pid = Number(pk.id_posko);
            const shifts = allLap.filter((l) => Number(l.id_posko) === pid);
            const shiftOptions = shifts.length
                ? shifts.map((s) => {
                    const lbl = getLaporanReguLabel(s);
                    const tmp = String(s.tempat || '').trim();
                    const full = tmp && tmp.toLowerCase() !== lbl.toLowerCase() ? `${lbl} — ${tmp}` : lbl;
                    return `<option value="${s.id_laporan}">${esc(full)}</option>`;
                }).join('')
                : `<option value="0">Laporan Baru (otomatis dibuat)</option>`;

            const attachedRows = [];
            shifts.forEach((s) => {
                (s.dokumentasi || []).forEach((d, idx) => {
                    attachedRows.push({
                        id_laporan: s.id_laporan,
                        shift_label: getLaporanReguLabel(s),
                        path: String(d.path || ''),
                        lokasi: String(d.lokasi || ''),
                        judul: String(d.judul || ''),
                        idx,
                    });
                });
            });

            const listHtml = attachedRows.length
                ? attachedRows.map((ar) => {
                    const thumbUrl = `${BASE}/${esc(ar.path.replace(/^\/+/, ''))}`;
                    return `
                    <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 px-2.5 py-1.5" data-dok-row-lap="${ar.id_laporan}" data-dok-row-posko="${pid}" data-dok-row-path="${esc(ar.path)}">
                        <img src="${thumbUrl}" alt="${esc(ar.lokasi || ar.judul || 'Kolase')}" loading="lazy" class="sk-dok-row-thumb w-11 h-14 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-950 object-contain shrink-0 cursor-pointer" title="Klik untuk pratinjau penuh">
                        <span class="px-1.5 py-0.5 rounded bg-slate-200 dark:bg-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-200 shrink-0">${esc(ar.shift_label)}</span>
                        <input type="text" class="sk-dok-edit-lokasi flex-1 min-w-[140px] rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 py-1 text-[11px]" value="${esc(ar.lokasi)}" placeholder="LOKASI : ..." aria-label="Lokasi kolase">
                        <input type="text" class="sk-dok-edit-judul flex-1 min-w-[140px] rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 py-1 text-[11px]" value="${esc(ar.judul)}" placeholder="Judul / keterangan" aria-label="Judul kolase">
                        <button type="button" class="sk-dok-row-save px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold cursor-pointer shrink-0">Simpan</button>
                        <button type="button" class="sk-dok-row-eye inline-flex items-center justify-center w-8 h-8 rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-300 hover:bg-indigo-50 cursor-pointer shrink-0" title="Lihat pratinjau gambar" aria-label="Lihat pratinjau">${eyeIcon}</button>
                        <button type="button" class="sk-dok-row-rm px-2.5 py-1 rounded bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 font-bold cursor-pointer shrink-0" title="Lepas dari dokumen" aria-label="Hapus lampiran">&times;</button>
                    </div>
                `;
                }).join('')
                : '<p class="text-[11px] italic text-slate-400">Belum ada kolase terlampir untuk tim ini.</p>';

            return `<div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900/80 p-3 space-y-2.5" data-posko-card="${pid}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold text-slate-900 dark:text-slate-100">${toRoman(pk.urutan_wa)}. ${esc(pk.nama_unit_wa)}</div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400">PDF #${esc(pk.grup_pdf_no)} &bull; ${esc(pk.lokasi_default || '-')}</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select class="sk-dok-shift-sel rounded-lg border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-2.5 py-1.5 text-[11px] font-semibold" data-posko-id="${pid}" aria-label="Pilih regu laporan ${esc(pk.nama_unit_wa)}">
                            ${shiftOptions}
                        </select>
                        <label class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-[11px] font-bold cursor-pointer">
                            <span>Unggah Gambar</span>
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only sk-dok-upload-input" data-posko-id="${pid}" data-default-lokasi="${esc(pk.lokasi_default || pk.nama_unit_wa)}">
                        </label>
                        <button type="button" class="sk-dok-pick-studio px-3 py-1.5 rounded-lg border border-violet-300 dark:border-violet-500/50 bg-violet-50 dark:bg-violet-500/15 text-violet-800 dark:text-violet-200 text-[11px] font-bold cursor-pointer" data-posko-id="${pid}" data-unit-name="${esc(pk.nama_unit_wa)}" data-default-lokasi="${esc(pk.lokasi_default || pk.nama_unit_wa)}">
                            Pilih Studio
                        </button>
                    </div>
                </div>
                <div class="space-y-1.5">${listHtml}</div>
            </div>`;
        }).join('');

        // Helper mutasi lampiran lalu simpan draf kertas jika ada perubahan sebelum muat ulang
        const mutateDokumentasi = async (payload, okTitle) => {
            if (!CAN_MODIFY_DATE) {
                throw new Error('Akun selain administrator tidak dapat mengubah dokumentasi pada hari yang sudah berlalu.');
            }
            if (hasUnsavedChanges()) {
                await saveDraft(true);
            }
            await apiFetch('/siaga-khusus/dokumen/dokumentasi', Object.assign({
                id_periode: idPeriode,
                tanggal,
            }, payload));
            notify('success', okTitle, 'Bagian D dokumen sedang disegarkan.');
            setTimeout(() => window.location.reload(), 650);
        };

        dokPanelContainer.querySelectorAll('.sk-dok-upload-input').forEach((inp) => {
            inp.addEventListener('change', async (e) => {
                const file = e.target.files?.[0];
                if (!file) return;
                const pid = Number(inp.dataset.poskoId);
                const sel = dokPanelContainer.querySelector(`.sk-dok-shift-sel[data-posko-id="${pid}"]`);
                const idLap = sel ? Number(sel.value || 0) : 0;
                const fd = new FormData();
                fd.append('file', file);
                try {
                    const up = await apiFetch('/siaga-khusus/upload-kolase', fd, true);
                    await mutateDokumentasi({
                        id_posko: pid,
                        id_laporan: idLap > 0 ? idLap : null,
                        op: 'attach',
                        path: up.file.path,
                        lokasi: inp.dataset.defaultLokasi || '',
                        judul: '',
                        source: 'upload',
                    }, 'Kolase Diunggah');
                } catch (err) {
                    notify('error', 'Gagal mengunggah kolase', err.message);
                    e.target.value = '';
                }
            });
        });

        dokPanelContainer.querySelectorAll('.sk-dok-pick-studio').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (!window.SkStudioPicker) return;
                const pid = Number(btn.dataset.poskoId);
                const sel = dokPanelContainer.querySelector(`.sk-dok-shift-sel[data-posko-id="${pid}"]`);
                const idLap = sel ? Number(sel.value || 0) : 0;
                const attached = [];
                allLap.filter((l) => Number(l.id_posko) === pid && (idLap <= 0 || Number(l.id_laporan) === idLap))
                    .forEach((l) => (l.dokumentasi || []).forEach((d) => attached.push(d.path)));

                window.SkStudioPicker.open({
                    baseUrl: BASE,
                    initialItems: BOOT.studioCollages || [],
                    attachedPaths: attached,
                    titleSubtitle: `Tim/Posko: ${btn.dataset.unitName || ''}`,
                    onPick: async (it) => {
                        try {
                            await mutateDokumentasi({
                                id_posko: pid,
                                id_laporan: idLap > 0 ? idLap : null,
                                op: 'attach',
                                path: it.path,
                                lokasi: btn.dataset.defaultLokasi || '',
                                judul: it.judul || '',
                                source: 'studio',
                            }, 'Kolase Dipasang');
                        } catch (err) {
                            notify('error', 'Gagal memasang kolase', err.message);
                        }
                    },
                });
            });
        });

        dokPanelContainer.querySelectorAll('.sk-dok-row-eye, .sk-dok-row-thumb').forEach((btn) => {
            btn.addEventListener('click', () => {
                const row = btn.closest('[data-dok-row-path]');
                if (!row || !window.SkStudioPicker) return;
                const rel = row.dataset.dokRowPath || '';
                window.SkStudioPicker.previewImage({
                    url: `${BASE}/${rel.replace(/^\/+/, '')}`,
                    title: row.querySelector('.sk-dok-edit-judul')?.value || 'Kolase Dokumentasi',
                    subtitle: row.querySelector('.sk-dok-edit-lokasi')?.value || rel,
                    canPick: false,
                });
            });
        });

        dokPanelContainer.querySelectorAll('.sk-dok-row-save').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const row = btn.closest('[data-dok-row-path]');
                if (!row) return;
                try {
                    await mutateDokumentasi({
                        id_posko: Number(row.dataset.dokRowPosko),
                        id_laporan: Number(row.dataset.dokRowLap),
                        op: 'update',
                        path: row.dataset.dokRowPath,
                        lokasi: row.querySelector('.sk-dok-edit-lokasi')?.value.trim() || '',
                        judul: row.querySelector('.sk-dok-edit-judul')?.value.trim() || '',
                    }, 'Keterangan Diperbarui');
                } catch (err) {
                    notify('error', 'Gagal memperbarui kolase', err.message);
                }
            });
        });

        dokPanelContainer.querySelectorAll('.sk-dok-row-rm').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const row = btn.closest('[data-dok-row-path]');
                if (!row) return;
                const ok = typeof window.confirmAction === 'function'
                    ? await window.confirmAction('Lepas Dokumentasi?', 'Lepas dokumentasi ini dari dokumen & laporan regu? Berkas asli di Studio tetap aman.', 'Ya, Lepas', true)
                    : (typeof Swal !== 'undefined'
                        ? Boolean((await Swal.fire({
                            icon: 'warning',
                            title: 'Lepas Dokumentasi?',
                            text: 'Lepas dokumentasi ini dari dokumen & laporan regu? Berkas asli di Studio tetap aman.',
                            showCancelButton: true,
                            confirmButtonText: 'Ya, Lepas',
                            cancelButtonText: 'Batal',
                            confirmButtonColor: '#EF4444',
                            reverseButtons: true,
                            allowOutsideClick: false,
                        })).isConfirmed)
                        : false);
                if (!ok) return;
                try {
                    await mutateDokumentasi({
                        id_posko: Number(row.dataset.dokRowPosko),
                        id_laporan: Number(row.dataset.dokRowLap),
                        op: 'remove',
                        path: row.dataset.dokRowPath,
                    }, 'Kolase Dilepas');
                } catch (err) {
                    notify('error', 'Gagal melepas kolase', err.message);
                }
            });
        });
    }

    document.getElementById('btnSkToggleDokPanel')?.addEventListener('click', () => {
        if (!dokPanel) return;
        const willOpen = dokPanel.classList.contains('hidden');
        dokPanel.classList.toggle('hidden', !willOpen);
        if (willOpen) {
            renderPerTimDokPanel();
            dokPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    });
    document.getElementById('btnSkCloseDokPanel')?.addEventListener('click', () => {
        dokPanel?.classList.add('hidden');
    });

    document.getElementById('btnSkPublish')?.addEventListener('click', async () => {
        if (!CAN_MODIFY_DATE) {
            return notify('warning', 'Mode Lihat Saja', 'Akun selain administrator tidak dapat menerbitkan dokumen pada hari yang sudah berlalu.');
        }
        if (typeof Swal !== 'undefined') {
            const ok = await Swal.fire({
                icon: 'question',
                title: 'Terbitkan Dokumen & Buat QR?',
                text: 'Suntingan kertas akan disinkronkan ke WA, semua kolase Bagian D dibekukan, versi sebelumnya ditandai DIGANTIKAN, dan QR Code verifikasi baru akan diterbitkan.',
                showCancelButton: true,
                confirmButtonText: 'Ya, Terbitkan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#ea580c',
                reverseButtons: true,
                allowOutsideClick: false,
            });
            if (!ok.isConfirmed) return;
        } else if (!confirm('Terbitkan Dokumen & Buat QR Code resmi?')) {
            return;
        }

        const btn = document.getElementById('btnSkPublish');
        if (btn) btn.disabled = true;
        try {
            await saveDraft(true);
            const res = await apiFetch('/siaga-khusus/dokumen/publish', {
                id_periode: idPeriode,
                tanggal,
                rev,
            });
            const pub = res.published || res;
            if (typeof Swal !== 'undefined') {
                await Swal.fire({
                    icon: 'success',
                    title: `Berhasil Terbit v${pub.versi}`,
                    text: `Token verifikasi: ${pub.token}`,
                    confirmButtonColor: '#ea580c',
                });
            }
            window.location.reload();
        } catch (err) {
            notify('error', 'Gagal menerbitkan', err.message);
            if (btn) btn.disabled = false;
        }
    });
})();

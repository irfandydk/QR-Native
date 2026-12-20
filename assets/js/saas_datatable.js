/**
 * QR-SAR - Reusable SaaS Modern Data Table Engine
 * Instant Search + Safe <mark> Highlight, Click-to-Sort (aria-sort + Intl.Collator),
 * Sticky Header Scroll State, Batched Infinite Scroll + Skeleton,
 * Multiple Selection + Floating Dark Bulk Bar (BRA SAR), & Mobile Card Support.
 */
(function (global) {
  'use strict';

  const collator = new Intl.Collator('id', { numeric: true, sensitivity: 'base' });
  const instancesByTableId = new Map();

  function escapeRegExp(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  }

  function clearHighlights(root) {
    const marks = root.querySelectorAll('mark.sdt-hl');
    marks.forEach(function (mark) {
      const parent = mark.parentNode;
      if (!parent) return;
      parent.replaceChild(document.createTextNode(mark.textContent || ''), mark);
      parent.normalize();
    });
  }

  function highlightElementText(el, regex) {
    if (!el || !regex) return;
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, {
      acceptNode: function (node) {
        if (!node.nodeValue || !node.nodeValue.trim()) return NodeFilter.FILTER_REJECT;
        const p = node.parentElement;
        if (!p) return NodeFilter.FILTER_REJECT;
        if (p.closest('button, input, select, textarea, svg, script, style, mark.sdt-hl')) {
          return NodeFilter.FILTER_REJECT;
        }
        return NodeFilter.FILTER_ACCEPT;
      }
    });

    const textNodes = [];
    let current;
    while ((current = walker.nextNode())) {
      textNodes.push(current);
    }

    textNodes.forEach(function (textNode) {
      const val = textNode.nodeValue || '';
      regex.lastIndex = 0;
      if (!regex.test(val)) return;
      regex.lastIndex = 0;

      const frag = document.createDocumentFragment();
      let lastIndex = 0;
      let match;
      while ((match = regex.exec(val)) !== null) {
        if (match.index > lastIndex) {
          frag.appendChild(document.createTextNode(val.slice(lastIndex, match.index)));
        }
        const mark = document.createElement('mark');
        mark.className = 'sdt-hl';
        mark.textContent = match[0];
        frag.appendChild(mark);
        lastIndex = regex.lastIndex;
        if (match[0].length === 0) break;
      }
      if (lastIndex < val.length) {
        frag.appendChild(document.createTextNode(val.slice(lastIndex)));
      }
      if (textNode.parentNode) {
        textNode.parentNode.replaceChild(frag, textNode);
      }
    });
  }

  function moveRowToEnd(tbody, row) {
    if (typeof tbody.moveBefore === 'function') {
      tbody.moveBefore(row, null);
    } else {
      tbody.appendChild(row);
    }
  }

  function parseDispositionFilename(headerValue, fallbackName) {
    if (!headerValue) return fallbackName;
    const utf8Match = headerValue.match(/filename\*=UTF-8''([^;]+)/i);
    if (utf8Match && utf8Match[1]) {
      try {
        return decodeURIComponent(utf8Match[1].trim().replace(/^["']|["']$/g, ''));
      } catch (e) {}
    }
    const plainMatch = headerValue.match(/filename="?([^";]+)"?/i);
    if (plainMatch && plainMatch[1]) {
      return plainMatch[1].trim();
    }
    return fallbackName;
  }

  class SaasDataTableInstance {
    constructor(root) {
      this.root = root;
      this.table = root.querySelector('table.sdt-table');
      this.tbody = this.table ? this.table.tBodies[0] : null;
      this.scrollEl = root.querySelector('.sdt-scroll');
      if (!this.table || !this.tbody) return;

      this.batchSize = Math.max(1, parseInt(root.getAttribute('data-sdt-batch') || '10', 10) || 10);
      this.selectable = root.getAttribute('data-sdt-selectable') === 'true';
      this.bulkPdfUrl = root.getAttribute('data-sdt-bulk-pdf-url') || '';
      this.csrfToken = root.getAttribute('data-sdt-csrf') || window.CSRF_TOKEN || '';

      this.searchInput = root.querySelector('[data-sdt-search]') || (root.getAttribute('data-sdt-search-id') ? document.getElementById(root.getAttribute('data-sdt-search-id')) : null);
      this.clearBtn = root.querySelector('[data-sdt-search-clear]') || (root.getAttribute('data-sdt-clear-id') ? document.getElementById(root.getAttribute('data-sdt-clear-id')) : null);
      this.resultCounterEl = root.querySelector('[data-sdt-result-count]') || (root.getAttribute('data-sdt-result-id') ? document.getElementById(root.getAttribute('data-sdt-result-id')) : null);
      this.footerRangeEl = root.querySelector('[data-sdt-footer-range]');
      this.footerHintEl = root.querySelector('[data-sdt-footer-hint]');
      this.loadMoreBtn = root.querySelector('[data-sdt-load-more]');
      this.emptyRow = this.tbody.querySelector('tr.sdt-empty-row');
      this.skeletonRow = this.tbody.querySelector('tr.sdt-skeleton-row');
      this.sentinelEl = root.querySelector('[data-sdt-sentinel]');
      this.statusLiveEl = root.querySelector('[data-sdt-live-status]');

      this.selectAllInputs = Array.from(root.querySelectorAll('[data-sdt-select-all]'));
      const bulkBarId = root.getAttribute('data-sdt-bulk-bar');
      this.bulkBar = bulkBarId ? document.getElementById(bulkBarId) : root.querySelector('.sdt-bulk-bar');
      this.bulkCountEl = this.bulkBar ? this.bulkBar.querySelector('[data-sdt-bulk-count]') : null;
      this.bulkPdfBtn = this.bulkBar ? this.bulkBar.querySelector('[data-sdt-bulk-pdf]') : null;
      this.bulkPdfLabelEl = this.bulkBar ? this.bulkBar.querySelector('[data-sdt-bulk-pdf-label]') : null;
      this.bulkClearBtn = this.bulkBar ? this.bulkBar.querySelector('[data-sdt-bulk-clear]') : null;

      this.filterPills = Array.from(root.querySelectorAll('[data-sdt-cat-pill]'));
      this.activeCat = 'ALL';

      this.allRows = Array.from(this.tbody.querySelectorAll('tr.sdt-row'));
      this.filteredRows = this.allRows.slice();
      this.visibleLimit = this.batchSize;
      this.loadingBatch = false;
      this.selectedIds = new Set();
      this.sortColIndex = -1;
      this.sortDir = '';
      this.lastQuery = '';

      if (this.table.id) {
        instancesByTableId.set(this.table.id, this);
      }

      this.bindEvents();
      this.setupInfiniteScroll();

      // Apply pre-filled search query if present
      if (this.searchInput && this.searchInput.value.trim() !== '') {
        this.applyFilter(this.searchInput.value);
      } else {
        this.renderVisibleBatch(false);
      }
    }

    bindEvents() {
      const self = this;

      // Scroll state for sticky header elevation shadow
      if (this.scrollEl) {
        this.scrollEl.addEventListener('scroll', function () {
          self.scrollEl.classList.toggle('is-scrolled', self.scrollEl.scrollTop > 4);
        }, { passive: true });
      }

      // Instant search input
      if (this.searchInput) {
        this.searchInput.addEventListener('input', function () {
          self.applyFilter(self.searchInput.value);
        });
      }
      if (this.clearBtn) {
        this.clearBtn.addEventListener('click', function () {
          if (self.searchInput) {
            self.searchInput.value = '';
            self.applyFilter('');
            self.searchInput.focus();
          }
        });
      }

      // Category pill filters (e.g. Master Alut kategori pills)
      this.filterPills.forEach(function (pill) {
        pill.addEventListener('click', function () {
          self.activeCat = pill.getAttribute('data-sdt-cat-pill') || 'ALL';
          self.filterPills.forEach(function (p) {
            const active = p === pill;
            p.classList.toggle('is-active', active);
            p.setAttribute('aria-pressed', active ? 'true' : 'false');
          });
          self.applyFilter(self.searchInput ? self.searchInput.value : '');
        });
      });

      // Column sorting via native invoker command (--sort) + fallback click listener
      this.table.addEventListener('command', function (event) {
        if (event.command === '--sort' && event.source) {
          self.sortByButton(event.source);
        }
      });
      if (!('commandForElement' in HTMLButtonElement.prototype)) {
        const sortBtns = this.table.tHead ? this.table.tHead.querySelectorAll('button[command="--sort"]') : [];
        sortBtns.forEach(function (btn) {
          btn.addEventListener('click', function () {
            self.sortByButton(btn);
          });
        });
      }

      // Load more fallback button
      if (this.loadMoreBtn) {
        this.loadMoreBtn.addEventListener('click', function () {
          self.loadNextBatch();
        });
      }

      // Multiple selection (BRA SAR)
      if (this.selectable) {
        this.tbody.addEventListener('change', function (e) {
          const cb = e.target.closest('.sdt-row-check');
          if (!cb) return;
          const id = cb.value;
          const row = cb.closest('tr.sdt-row');
          if (cb.checked) {
            self.selectedIds.add(id);
            if (row) row.classList.add('is-selected');
          } else {
            self.selectedIds.delete(id);
            if (row) row.classList.remove('is-selected');
          }
          self.syncSelectionUI();
        });

        this.selectAllInputs.forEach(function (masterCb) {
          masterCb.addEventListener('change', function () {
            const checkAll = masterCb.checked;
            self.filteredRows.forEach(function (row) {
              const cb = row.querySelector('.sdt-row-check');
              if (!cb) return;
              cb.checked = checkAll;
              row.classList.toggle('is-selected', checkAll);
              if (checkAll) {
                self.selectedIds.add(cb.value);
              } else {
                self.selectedIds.delete(cb.value);
              }
            });
            self.syncSelectionUI();
          });
        });

        if (this.bulkClearBtn) {
          this.bulkClearBtn.addEventListener('click', function () {
            self.clearSelection();
          });
        }

        if (this.bulkPdfBtn) {
          this.bulkPdfBtn.addEventListener('click', function () {
            self.handleBulkPdfDownload();
          });
        }
      }
    }

    setupInfiniteScroll() {
      const self = this;
      if (!this.sentinelEl || typeof IntersectionObserver === 'undefined') return;
      const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting && !self.loadingBatch && self.visibleLimit < self.filteredRows.length) {
            self.loadNextBatch();
          }
        });
      }, {
        root: this.scrollEl || null,
        rootMargin: '120px 0px',
        threshold: 0.01
      });
      observer.observe(this.sentinelEl);
    }

    loadNextBatch() {
      if (this.loadingBatch || this.visibleLimit >= this.filteredRows.length) return;
      this.loadingBatch = true;
      if (this.skeletonRow) {
        moveRowToEnd(this.tbody, this.skeletonRow);
        this.skeletonRow.classList.remove('hidden');
      }
      const self = this;
      const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const delay = prefersReduced ? 0 : 150;

      window.setTimeout(function () {
        if (self.skeletonRow) self.skeletonRow.classList.add('hidden');
        self.visibleLimit = Math.min(self.filteredRows.length, self.visibleLimit + self.batchSize);
        self.loadingBatch = false;
        self.renderVisibleBatch(false);
      }, delay);
    }

    applyFilter(rawQuery) {
      const q = (rawQuery || '').trim();
      const qLower = q.toLowerCase();
      this.lastQuery = q;

      if (this.clearBtn) {
        this.clearBtn.classList.toggle('hidden', q.length === 0);
      }

      const activeCat = this.activeCat;
      this.filteredRows = this.allRows.filter(function (row) {
        if (activeCat !== 'ALL') {
          const rCat = (row.getAttribute('data-sdt-cat') || '').toUpperCase();
          if (rCat !== activeCat.toUpperCase()) return false;
        }
        if (qLower === '') return true;
        const haystack = (row.getAttribute('data-search') || row.textContent || '').toLowerCase();
        return haystack.indexOf(qLower) !== -1;
      });

      this.visibleLimit = this.batchSize;
      this.renderVisibleBatch(true);

      if (this.statusLiveEl) {
        this.statusLiveEl.textContent = q
          ? 'Ditemukan ' + this.filteredRows.length + ' hasil untuk "' + q + '".'
          : 'Menampilkan ' + this.filteredRows.length + ' data.';
      }
    }

    sortByButton(button) {
      const th = button.closest('th');
      if (!th || !this.table.tHead) return;

      const currentDir = th.getAttribute('aria-sort');
      const nextDir = currentDir === 'ascending' ? 'descending' : 'ascending';
      const colIndex = th.cellIndex;
      const colType = th.getAttribute('data-type') || 'text';

      const headers = Array.from(this.table.tHead.rows[0].cells);
      headers.forEach(function (h) { h.removeAttribute('aria-sort'); });
      th.setAttribute('aria-sort', nextDir);

      this.sortColIndex = colIndex;
      this.sortDir = nextDir;

      const factor = nextDir === 'ascending' ? 1 : -1;
      const readVal = function (row) {
        const cell = row.cells[colIndex];
        if (!cell) return '';
        if (cell.hasAttribute('data-value')) {
          return cell.getAttribute('data-value') || '';
        }
        return (cell.textContent || '').trim();
      };

      // Cache sort keys once per row for O(n) DOM reads
      const keyed = this.allRows.map(function (row) {
        const raw = readVal(row);
        return {
          row: row,
          key: (colType === 'number' || colType === 'date') ? (parseFloat(raw) || 0) : raw
        };
      });

      keyed.sort(function (a, b) {
        if (colType === 'number' || colType === 'date') {
          return factor * (a.key - b.key);
        }
        return factor * collator.compare(a.key, b.key);
      });

      this.allRows = keyed.map(function (item) { return item.row; });

      // Keep DOM row order aligned with sorted order without rebuilding innerHTML
      for (let i = 0; i < this.allRows.length; i++) {
        moveRowToEnd(this.tbody, this.allRows[i]);
      }
      if (this.emptyRow) moveRowToEnd(this.tbody, this.emptyRow);
      if (this.skeletonRow) moveRowToEnd(this.tbody, this.skeletonRow);

      // Re-derive filteredRows in the new sorted order
      const filteredSet = new Set(this.filteredRows);
      this.filteredRows = this.allRows.filter(function (r) { return filteredSet.has(r); });

      this.visibleLimit = Math.max(this.batchSize, this.visibleLimit);
      this.renderVisibleBatch(false);

      if (this.statusLiveEl) {
        const colName = (button.textContent || '').trim();
        this.statusLiveEl.textContent = 'Diurutkan berdasarkan ' + colName + ' (' + (nextDir === 'ascending' ? 'naik' : 'turun') + ').';
      }
    }

    renderVisibleBatch(rehighlight) {
      const visibleSet = new Set(this.filteredRows.slice(0, this.visibleLimit));
      const q = this.lastQuery;
      const hlRegex = q !== '' ? new RegExp(escapeRegExp(q), 'gi') : null;

      this.allRows.forEach(function (row) {
        const isVisible = visibleSet.has(row);
        row.classList.toggle('hidden', !isVisible);
        row.style.display = isVisible ? '' : 'none';

        if (!hlRegex && rehighlight) {
          row.querySelectorAll('[data-sdt-hl]').forEach(clearHighlights);
        } else if (isVisible && hlRegex) {
          row.querySelectorAll('[data-sdt-hl]').forEach(function (el) {
            clearHighlights(el);
            highlightElementText(el, hlRegex);
          });
        }
      });

      if (this.emptyRow) {
        const isEmpty = this.filteredRows.length === 0;
        this.emptyRow.classList.toggle('hidden', !isEmpty);
        this.emptyRow.style.display = isEmpty ? '' : 'none';
      }

      this.updateIndicators();
      if (this.selectable) {
        this.syncSelectionUI();
      }
    }

    updateIndicators() {
      const totalAll = this.allRows.length;
      const totalMatched = this.filteredRows.length;
      const shownCount = Math.min(this.visibleLimit, totalMatched);
      const isFiltered = this.lastQuery !== '' || this.activeCat !== 'ALL';

      if (this.resultCounterEl) {
        if (isFiltered) {
          this.resultCounterEl.textContent = totalMatched + ' hasil dari ' + totalAll;
        } else {
          this.resultCounterEl.textContent = totalAll + ' data';
        }
      }

      if (this.footerRangeEl) {
        if (totalMatched === 0) {
          this.footerRangeEl.textContent = isFiltered
            ? 'Menampilkan 0 hasil (dari ' + totalAll + ' total data)'
            : 'Menampilkan 0 dari 0 data';
        } else {
          const suffix = isFiltered && totalMatched !== totalAll ? ' (disaring dari ' + totalAll + ')' : '';
          this.footerRangeEl.textContent = 'Menampilkan 1\u2013' + shownCount + ' dari ' + totalMatched + ' data' + suffix;
        }
      }

      const hasMore = shownCount < totalMatched;
      if (this.footerHintEl) {
        if (totalMatched === 0) {
          this.footerHintEl.textContent = '';
        } else if (hasMore) {
          this.footerHintEl.textContent = 'Gulir ke bawah untuk memuat ' + Math.min(this.batchSize, totalMatched - shownCount) + ' berikutnya';
        } else {
          this.footerHintEl.textContent = 'Seluruh data telah ditampilkan';
        }
      }
      if (this.loadMoreBtn) {
        this.loadMoreBtn.classList.toggle('hidden', !hasMore);
      }
    }

    removeRow(row) {
      if (!row) return;
      const idxAll = this.allRows.indexOf(row);
      if (idxAll !== -1) this.allRows.splice(idxAll, 1);
      const idxFilt = this.filteredRows.indexOf(row);
      if (idxFilt !== -1) this.filteredRows.splice(idxFilt, 1);
      const cb = row.querySelector('.sdt-row-check');
      if (cb && this.selectedIds.has(cb.value)) {
        this.selectedIds.delete(cb.value);
      }
      if (row.parentNode) row.parentNode.removeChild(row);
      this.renderVisibleBatch(false);
    }

    syncSelectionUI() {
      const count = this.selectedIds.size;

      // Sync master Select-All checkboxes against currently filtered rows
      let matchedSelected = 0;
      const self = this;
      this.filteredRows.forEach(function (row) {
        const cb = row.querySelector('.sdt-row-check');
        if (!cb) return;
        const checked = self.selectedIds.has(cb.value);
        cb.checked = checked;
        row.classList.toggle('is-selected', checked);
        if (checked) matchedSelected++;
      });

      const allChecked = this.filteredRows.length > 0 && matchedSelected === this.filteredRows.length;
      const someChecked = matchedSelected > 0 && matchedSelected < this.filteredRows.length;

      this.selectAllInputs.forEach(function (masterCb) {
        masterCb.checked = allChecked;
        masterCb.indeterminate = someChecked;
      });

      if (this.bulkBar) {
        this.bulkBar.classList.toggle('is-visible', count > 0);
        this.bulkBar.setAttribute('aria-hidden', count > 0 ? 'false' : 'true');
      }
      if (this.bulkCountEl) {
        this.bulkCountEl.textContent = count + ' dipilih';
      }
      if (this.bulkPdfLabelEl) {
        this.bulkPdfLabelEl.textContent = count > 1 ? 'Unduh PDF (.zip)' : 'Unduh PDF';
      }
    }

    clearSelection() {
      this.selectedIds.clear();
      this.allRows.forEach(function (row) {
        const cb = row.querySelector('.sdt-row-check');
        if (cb) cb.checked = false;
        row.classList.remove('is-selected');
      });
      this.syncSelectionUI();
    }

    async handleBulkPdfDownload() {
      const ids = Array.from(this.selectedIds);
      if (ids.length === 0 || !this.bulkPdfUrl) return;

      if (ids.length > 30) {
        if (typeof global.showToast === 'function') {
          global.showToast('Maksimal 30 dokumen BRA SAR dalam satu kali unduhan massal.', 'warning');
        }
        return;
      }

      const btn = this.bulkPdfBtn;
      const labelEl = this.bulkPdfLabelEl;
      const origLabel = labelEl ? labelEl.textContent : 'Unduh PDF';
      if (btn) btn.disabled = true;
      if (labelEl) {
        labelEl.textContent = ids.length > 1 ? 'Menyiapkan ZIP (' + ids.length + ')...' : 'Menyiapkan PDF...';
      }

      try {
        const fd = new FormData();
        fd.append('csrf_token', this.csrfToken || window.CSRF_TOKEN || '');
        ids.forEach(function (id) { fd.append('ids[]', id); });

        const resp = await fetch(this.bulkPdfUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': this.csrfToken || window.CSRF_TOKEN || ''
          },
          body: fd
        });

        const contentType = (resp.headers.get('Content-Type') || '').toLowerCase();
        if (!resp.ok || contentType.indexOf('application/json') !== -1) {
          const errJson = await resp.json().catch(function () { return null; });
          const errMsg = (errJson && errJson.message) || 'Gagal mengunduh PDF BRA SAR. Coba beberapa saat lagi.';
          if (typeof global.showToast === 'function') {
            global.showToast(errMsg, 'error');
          }
          return;
        }

        const blob = await resp.blob();
        const isZip = contentType.indexOf('zip') !== -1;
        const fallbackName = isZip ? 'BRA-SAR-BATCH.zip' : 'BRA-SAR-DOKUMEN.pdf';
        const filename = parseDispositionFilename(resp.headers.get('Content-Disposition'), fallbackName);
        const pdfCount = parseInt(resp.headers.get('X-QRSAR-Pdf-Count') || String(ids.length), 10) || ids.length;
        const skipped = parseInt(resp.headers.get('X-QRSAR-Pdf-Skipped') || '0', 10) || 0;

        const blobUrl = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = blobUrl;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.setTimeout(function () { URL.revokeObjectURL(blobUrl); }, 4000);

        if (typeof global.showToast === 'function') {
          const msg = isZip
            ? (skipped > 0
                ? pdfCount + ' dokumen BRA SAR diunduh (.zip), ' + skipped + ' dilewati.'
                : pdfCount + ' dokumen BRA SAR berhasil diunduh (.zip)!')
            : 'Dokumen BRA SAR berhasil diunduh (.pdf)!';
          global.showToast(msg, skipped > 0 ? 'warning' : 'success');
        }
        this.clearSelection();
      } catch (err) {
        if (typeof global.showToast === 'function') {
          global.showToast('Terjadi gangguan jaringan saat menyiapkan berkas PDF.', 'error');
        }
      } finally {
        if (btn) btn.disabled = false;
        if (labelEl) labelEl.textContent = origLabel;
        this.syncSelectionUI();
      }
    }
  }

  function initAll() {
    document.querySelectorAll('[data-sdt-root]').forEach(function (el) {
      if (el.__sdtInstance) return;
      el.__sdtInstance = new SaasDataTableInstance(el);
    });
  }

  // Backward-compatible filterTable helper routed cleanly into SaasDataTable
  global.filterTable = function (inputId, tableId) {
    const input = document.getElementById(inputId);
    const inst = instancesByTableId.get(tableId);
    if (inst && input) {
      inst.applyFilter(input.value);
      return;
    }
    if (!input) return;
    const filter = input.value.toLowerCase();
    const table = document.getElementById(tableId);
    if (!table) return;
    const rows = table.getElementsByTagName('tr');
    for (let i = 1; i < rows.length; i++) {
      const text = (rows[i].textContent || '').toLowerCase();
      rows[i].style.display = text.includes(filter) ? '' : 'none';
    }
  };

  global.SaasDataTable = {
    initAll: initAll,
    getInstance: function (tableId) {
      return instancesByTableId.get(tableId) || null;
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})(window);

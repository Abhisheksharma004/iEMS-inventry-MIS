/**
 * iEMS - Global Multi-Filter & Date Range (Default: Today) Enhancement
 * File: viros_js/viros_table_filters.js
 */
(function () {
    'use strict';

    function getTodayISO() {
        const d = new Date();
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function extractRowDate(tr) {
        if (tr.dataset.date) return tr.dataset.date;
        const m = (tr.textContent || '').match(/\b(20\d{2}-\d{2}-\d{2})\b/);
        return m ? m[1] : '';
    }

    function normalizeHeader(txt) {
        return (txt || '').replace(/\s+/g, ' ').trim().toLowerCase();
    }

    document.addEventListener('DOMContentLoaded', function () {
        const filterCard = document.querySelector('main.erp-body .cust-filter-card, main.erp-body .cust-filter-bar');
        const filterLeft = filterCard ? filterCard.querySelector('.cust-filter-left') : null;
        const table      = document.querySelector('main.erp-body .cust-table-card .cust-table');
        const tbody      = table ? table.querySelector('tbody') : null;
        if (!filterLeft || !table || !tbody) return;

        const today = getTodayISO();
        const pageInfo = document.querySelector('main.erp-body #paginationInfo, main.erp-body .cust-page-info');
        const resetBtn = filterCard.querySelector('#resetFiltersBtn, .cust-filter-right button');

        let dateFromIn = null;
        let dateToIn   = null;
        let allDatesBtn = null;
        const autoSelects = [];

        // 1. Check if table rows contain YYYY-MM-DD dates -> Add Date From / To (Default: Today)
        const dataRows = Array.from(tbody.querySelectorAll('tr:not(.empty-state-row)'));
        const hasAnyDate = dataRows.some(tr => extractRowDate(tr) !== '');

        if (hasAnyDate && !document.getElementById('virosDateFrom')) {
            const wrap = document.createElement('div');
            wrap.className = 'cust-date-filter-wrap';
            wrap.innerHTML = `
                <label class="cust-date-lbl" for="virosDateFrom">From</label>
                <input type="date" class="cust-filter-date" id="virosDateFrom" value="${today}" title="Filter From Date">
                <label class="cust-date-lbl" for="virosDateTo">To</label>
                <input type="date" class="cust-filter-date" id="virosDateTo" value="${today}" title="Filter To Date">
                <button type="button" class="cust-btn cust-btn-secondary cust-all-dates-btn" id="virosAllDatesBtn" title="Show All Dates">All</button>
            `;
            filterLeft.appendChild(wrap);

            dateFromIn  = document.getElementById('virosDateFrom');
            dateToIn    = document.getElementById('virosDateTo');
            allDatesBtn = document.getElementById('virosAllDatesBtn');

            dateFromIn.addEventListener('change', applyGlobalFilters);
            dateToIn.addEventListener('change', applyGlobalFilters);
            allDatesBtn.addEventListener('click', function () {
                const showingAll = (dateFromIn.value === '' && dateToIn.value === '');
                if (showingAll) {
                    dateFromIn.value = today;
                    dateToIn.value   = today;
                    this.classList.remove('active');
                    this.textContent = 'All';
                } else {
                    dateFromIn.value = '';
                    dateToIn.value   = '';
                    this.classList.add('active');
                    this.textContent = 'Today';
                }
                applyGlobalFilters();
            });
        }

        // 2. Auto-detect candidate columns for additional multi-select filters
        const existingHints = Array.from(filterLeft.querySelectorAll('select')).map(s => {
            const firstOpt = s.options[0] ? s.options[0].textContent : '';
            return (s.id + ' ' + firstOpt).toLowerCase();
        }).join(' | ');

        const candidates = [
            { match: ['customer', 'customer name', 'customer / party', 'party / vendor', 'party / receiver'], key: 'customer', label: 'Customers' },
            { match: ['part number', 'part no', 'part', 'part number(s)'], key: 'part', label: 'Parts' },
            { match: ['status'], key: 'status', label: 'Status' },
            { match: ['purpose'], key: 'purpose', label: 'Purpose' },
            { match: ['floor'], key: 'floor', label: 'Floors' },
            { match: ['process', 'stage / process', 'last process'], key: 'process', label: 'Processes' },
            { match: ['category'], key: 'category', label: 'Categories' },
            { match: ['department'], key: 'department', label: 'Departments' },
            { match: ['role'], key: 'role', label: 'Roles' },
            { match: ['source'], key: 'source', label: 'Sources' },
            { match: ['shift'], key: 'shift', label: 'Shifts' },
            { match: ['bin type', 'type'], key: 'type', label: 'Types' }
        ];

        const ths = Array.from(table.querySelectorAll('thead th'));
        let addedCount = 0;

        ths.forEach((th, colIdx) => {
            if (addedCount >= 3) return;
            const hText = normalizeHeader(th.textContent);
            if (!hText || hText === 'action' || hText === 'actions' || hText === '#') return;

            const cand = candidates.find(c => c.match.some(m => hText === m || hText.includes(m)));
            if (!cand) return;

            // Skip if an existing select already filters this concept
            if (existingHints.includes(cand.key)) return;

            // Collect unique non-empty values from this column
            const vals = new Set();
            dataRows.forEach(tr => {
                const td = tr.children[colIdx];
                if (!td) return;
                const txt = td.textContent.replace(/\s+/g, ' ').trim();
                if (txt && txt !== '-' && txt.length <= 60) vals.add(txt);
            });
            if (vals.size < 1) return;

            const sel = document.createElement('select');
            sel.className = 'cust-filter-select viros-auto-filter';
            sel.dataset.colIdx = String(colIdx);

            const defOpt = document.createElement('option');
            defOpt.value = '';
            defOpt.textContent = `All ${cand.label}`;
            sel.appendChild(defOpt);

            Array.from(vals).sort((a, b) => a.localeCompare(b)).forEach(v => {
                const opt = document.createElement('option');
                opt.value = v.toLowerCase();
                opt.textContent = v;
                sel.appendChild(opt);
            });

            // Insert before date filter wrap if present
            const dateWrap = filterLeft.querySelector('.cust-date-filter-wrap');
            if (dateWrap) filterLeft.insertBefore(sel, dateWrap);
            else filterLeft.appendChild(sel);

            if (window.VirosDropdown && typeof window.VirosDropdown.upgrade === 'function') {
                window.VirosDropdown.upgrade(sel);
            }

            sel.addEventListener('change', applyGlobalFilters);
            autoSelects.push(sel);
            addedCount++;
        });

        // 3. Apply Date + Auto Multi-Select Filters (non-conflicting CSS classes)
        function applyGlobalFilters() {
            const rows = Array.from(tbody.querySelectorAll('tr:not(.empty-state-row)'));
            const dFrom = dateFromIn ? dateFromIn.value : '';
            const dTo   = dateToIn ? dateToIn.value : '';

            rows.forEach(tr => {
                // Date check
                let dateOk = true;
                if (dateFromIn && (dFrom || dTo)) {
                    const rowDate = extractRowDate(tr);
                    if (rowDate) {
                        if (dFrom && rowDate < dFrom) dateOk = false;
                        if (dTo && rowDate > dTo) dateOk = false;
                    }
                }
                tr.classList.toggle('viros-date-hidden', !dateOk);

                // Multi-select check
                let multiOk = true;
                for (const sel of autoSelects) {
                    const wanted = sel.value;
                    if (!wanted) continue;
                    const idx = parseInt(sel.dataset.colIdx, 10);
                    const td = tr.children[idx];
                    const cellTxt = td ? td.textContent.replace(/\s+/g, ' ').trim().toLowerCase() : '';
                    if (cellTxt !== wanted) {
                        multiOk = false;
                        break;
                    }
                }
                tr.classList.toggle('viros-multi-hidden', !multiOk);
            });

            updateVisibleCount(rows);
        }

        function updateVisibleCount(rows) {
            if (!pageInfo || !rows.length) return;
            const visible = rows.filter(tr =>
                tr.style.display !== 'none' &&
                !tr.classList.contains('viros-date-hidden') &&
                !tr.classList.contains('viros-multi-hidden')
            ).length;
            pageInfo.innerHTML = `Showing <strong>${visible}</strong> of <strong>${rows.length}</strong> Records`;
        }

        // Hook existing filter inputs so paginationInfo stays accurate
        filterLeft.querySelectorAll('input:not(.cust-filter-date), select:not(.viros-auto-filter)').forEach(el => {
            el.addEventListener('input', () => setTimeout(() => updateVisibleCount(Array.from(tbody.querySelectorAll('tr:not(.empty-state-row)'))), 0));
            el.addEventListener('change', () => setTimeout(() => updateVisibleCount(Array.from(tbody.querySelectorAll('tr:not(.empty-state-row)'))), 0));
        });

        // Hook Reset button
        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                autoSelects.forEach(s => { s.value = ''; });
                if (dateFromIn) dateFromIn.value = today;
                if (dateToIn) dateToIn.value = today;
                if (allDatesBtn) {
                    allDatesBtn.classList.remove('active');
                    allDatesBtn.textContent = 'All';
                }
                if (window.VirosDropdown) window.VirosDropdown.sync(filterLeft);
                setTimeout(applyGlobalFilters, 0);
            });
        }

        // Apply immediately on load (enforces Today-only date filter on date tables)
        if (dateFromIn || autoSelects.length) {
            applyGlobalFilters();
        }

        // ------------------------------------------------------------------
        // 4. Global Filtered Export CSV & Print A4 Option
        // ------------------------------------------------------------------
        function getFilteredRows() {
            return Array.from(tbody.querySelectorAll('tr:not(.empty-state-row)')).filter(tr =>
                tr.style.display !== 'none' &&
                !tr.classList.contains('viros-date-hidden') &&
                !tr.classList.contains('viros-multi-hidden')
            );
        }

        function getExportableColumns() {
            const headers = Array.from(table.querySelectorAll('thead th'));
            const cols = [];
            headers.forEach((th, idx) => {
                if (th.style.display === 'none') return;
                if (th.querySelector('input[type="checkbox"]')) return;
                const label = th.textContent.replace(/\s+/g, ' ').trim();
                const low = label.toLowerCase();
                if (!label || low === 'action' || low === 'actions') return;
                cols.push({ idx, label });
            });
            return cols;
        }

        function getCellCleanText(td) {
            if (!td) return '';
            // Clone to strip hidden elements or action buttons if any
            const clone = td.cloneNode(true);
            clone.querySelectorAll('button, .cust-actions-cell, script, style').forEach(n => n.remove());
            return clone.textContent.replace(/\s+/g, ' ').trim();
        }

        function getAppliedFiltersSummary() {
            const parts = [];
            filterCard.querySelectorAll('input[type="text"], input[type="search"]').forEach(inp => {
                const v = (inp.value || '').trim();
                if (v) parts.push(`Search: "${v}"`);
            });
            filterCard.querySelectorAll('select').forEach(sel => {
                if (sel.id === 'pageSizeSelect') return;
                if (sel.value) {
                    const opt = sel.options[sel.selectedIndex];
                    parts.push(opt ? opt.textContent.trim() : sel.value);
                }
            });
            if (dateFromIn && dateToIn && (dateFromIn.value || dateToIn.value)) {
                parts.push(`Date: ${dateFromIn.value || '...'} to ${dateToIn.value || '...'}`);
            }
            return parts.length ? parts.join(' | ') : 'All Records (No active filter)';
        }

        function getPageTitleText() {
            const bc = document.querySelector('.cust-breadcrumb-current');
            if (bc && bc.textContent.trim()) return bc.textContent.trim();
            return document.title.replace(/\s*[-|].*$/, '').trim() || 'Report';
        }

        function escHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function exportFilteredCsv() {
            const rows = getFilteredRows();
            const cols = getExportableColumns();
            if (!rows.length || !cols.length) {
                if (typeof window.toast === 'function') window.toast('No filtered records to export.', 'error');
                else alert('No filtered records to export.');
                return;
            }
            const csv = [cols.map(c => c.label)];
            rows.forEach(tr => {
                csv.push(cols.map(c => getCellCleanText(tr.children[c.idx])));
            });
            const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
            const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const slug = getPageTitleText().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
            link.href = URL.createObjectURL(blob);
            link.download = `viros_${slug || 'export'}_${getTodayISO()}.csv`;
            link.click();
        }

        function printFilteredA4() {
            const rows = getFilteredRows();
            const cols = getExportableColumns();
            if (!rows.length || !cols.length) {
                if (typeof window.toast === 'function') window.toast('No filtered records to print.', 'error');
                else alert('No filtered records to print.');
                return;
            }

            const title = getPageTitleText();
            const filterSummary = getAppliedFiltersSummary();
            const nowStr = new Date().toLocaleString();
            const orientation = cols.length > 6 ? 'A4 landscape' : 'A4 portrait';
            const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;

            const headHtml = cols.map(c => `<th>${escHtml(c.label)}</th>`).join('');
            const bodyHtml = rows.map((tr, rIdx) => {
                const tds = cols.map(c => `<td>${escHtml(getCellCleanText(tr.children[c.idx]))}</td>`).join('');
                return `<tr class="${rIdx % 2 === 1 ? 'alt' : ''}">${tds}</tr>`;
            }).join('');

            const printWin = window.open('', '_blank', 'width=1024,height=740');
            if (!printWin) {
                if (typeof window.toast === 'function') window.toast('Please allow popups to print A4 sheet.', 'error');
                else alert('Please allow popups to print A4 sheet.');
                return;
            }

            printWin.document.write(`<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>${escHtml(title)} - IntegralEMS</title>
<style>
    @page { size: ${orientation}; margin: 10mm; }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; color: #0f172a; margin: 0; padding: 12px; font-size: 11px; }
    .hdr { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 10px; }
    .hdr-brand { display: flex; align-items: center; gap: 10px; }
    .hdr-logo { height: 34px; width: auto; object-fit: contain; }
    .company { font-size: 14px; font-weight: 700; letter-spacing: 0.2px; }
    .report-title { font-size: 12px; font-weight: 700; color: #1e293b; margin-top: 2px; }
    .meta { text-align: right; font-size: 10px; color: #475569; line-height: 1.45; }
    .filter-bar { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 10px; font-size: 10px; color: #334155; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; font-size: 10px; }
    thead { display: table-header-group; }
    th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; word-break: break-word; }
    th { background: #f1f5f9; font-weight: 700; color: #0f172a; }
    tr { page-break-inside: avoid; }
    tr.alt { background: #fafafa; }
    .ftr { margin-top: 10px; font-size: 9.5px; color: #64748b; display: flex; justify-content: space-between; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    @media print { body { padding: 0; } }
</style>
</head>
<body>
    <div class="hdr">
        <div class="hdr-brand">
            <img src="${logoUrl}" class="hdr-logo" alt="IntegralEMS" onerror="this.style.display='none'">
            <div>
                <div class="company">IntegralEMS</div>
                <div class="report-title">${escHtml(title)}</div>
            </div>
        </div>
        <div class="meta">
            <div><strong>Printed:</strong> ${escHtml(nowStr)}</div>
            <div><strong>Total Records:</strong> ${rows.length}</div>
        </div>
    </div>
    <div class="filter-bar"><strong>Applied Filters:</strong> ${escHtml(filterSummary)}</div>
    <table>
        <thead><tr>${headHtml}</tr></thead>
        <tbody>${bodyHtml}</tbody>
    </table>
    <div class="ftr">
        <span>Generated from IntegralEMS</span>
        <span>${escHtml(title)} (${rows.length} rows)</span>
    </div>
    <script>
        window.onload = function () {
            setTimeout(function () { window.print(); }, 200);
        };
    <\/script>
</body>
</html>`);
            printWin.document.close();
        }

        // Inject Filtered Export & Print A4 buttons into .cust-filter-right (next to Reset)
        let filterRight = filterCard.querySelector('.cust-filter-right');
        if (!filterRight) {
            filterRight = document.createElement('div');
            filterRight.className = 'cust-filter-right';
            filterCard.appendChild(filterRight);
        }

        if (!document.getElementById('virosGlobalExportBtn')) {
            const expBtn = document.createElement('button');
            expBtn.type = 'button';
            expBtn.className = 'cust-btn cust-btn-secondary';
            expBtn.id = 'virosGlobalExportBtn';
            expBtn.title = 'Export Filtered Data to CSV';
            expBtn.innerHTML = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg><span>Export</span>`;
            expBtn.addEventListener('click', exportFilteredCsv);
            filterRight.appendChild(expBtn);
        }

        if (!document.getElementById('virosGlobalPrintBtn')) {
            const prtBtn = document.createElement('button');
            prtBtn.type = 'button';
            prtBtn.className = 'cust-btn cust-btn-secondary';
            prtBtn.id = 'virosGlobalPrintBtn';
            prtBtn.title = 'Print Filtered Data on A4 Sheet';
            prtBtn.innerHTML = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg><span>Print A4</span>`;
            prtBtn.addEventListener('click', printFilteredA4);
            filterRight.appendChild(prtBtn);
        }
    });
})();

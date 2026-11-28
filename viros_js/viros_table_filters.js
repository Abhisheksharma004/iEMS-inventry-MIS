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
    });
})();

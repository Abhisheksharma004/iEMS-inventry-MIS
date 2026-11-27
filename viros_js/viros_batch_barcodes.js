/**
 * iEMS - Batch Barcodes & RM Put-away JS
 * File: viros_js/viros_batch_barcodes.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const batchDrawerOverlay = document.getElementById('batchDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewBatchDrawerOverlay');
    const batchForm = document.getElementById('batchForm');
    const batchItemsTableBody = document.getElementById('batchItemsTableBody');
    const iqcIdInput = document.getElementById('batchIqcId');
    const inwardScanInput = document.getElementById('batchInwardScan');
    const loadBatchScanBtn = document.getElementById('loadBatchScanBtn');
    const batchScannedInfo = document.getElementById('batchScannedInfo');
    const batchDetailsSection = document.getElementById('batchDetailsSection');
    const saveBatchBtn = document.getElementById('saveBatchBtn');

    const searchInput = document.getElementById('batchSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const batchTableBody = document.getElementById('batchTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentPage = 1;
    let currentViewBatches = [];
    const rowsPerPage = 15;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function toast(msg, type = 'success') {
        if (typeof showToast === 'function') {
            showToast(msg, type);
        } else {
            console.log(`[Toast ${type}]: ${msg}`);
        }
    }

    function setBatchDetailsVisible(show) {
        if (batchDetailsSection) batchDetailsSection.style.display = show ? 'block' : 'none';
        if (saveBatchBtn) saveBatchBtn.style.display = show ? 'inline-flex' : 'none';
    }

    function showBatchScanBanner(html, isError = false) {
        if (!batchScannedInfo) return;
        batchScannedInfo.style.display = 'block';
        if (isError) {
            batchScannedInfo.style.background = '#fef2f2';
            batchScannedInfo.style.borderColor = '#fecaca';
            batchScannedInfo.style.color = '#b91c1c';
        } else {
            batchScannedInfo.style.background = '#f0fdf4';
            batchScannedInfo.style.borderColor = '#bbf7d0';
            batchScannedInfo.style.color = '#166534';
        }
        batchScannedInfo.innerHTML = html;
    }

    function lookupBatchByScan(rawCode) {
        const code = (rawCode || '').trim();
        if (!code) {
            showBatchScanBanner('Please scan or enter an Inward No.', true);
            toast('Please scan or enter an Inward No.', 'error');
            return;
        }
        fetch(`viros_api/viros_batch_barcodes.php?action=iqc_items&inward_no=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    const errMsg = res.message || 'Failed to load IQC items.';
                    if (iqcIdInput) iqcIdInput.value = '';
                    setBatchDetailsVisible(false);
                    showBatchScanBanner(`<strong>Notice:</strong> ${escHtml(errMsg)}`, true);
                    toast(errMsg, 'error');
                    if (inwardScanInput) { inwardScanInput.focus(); inwardScanInput.select(); }
                    return;
                }
                const d = res.data;
                if (iqcIdInput) iqcIdInput.value = d.id;
                if (inwardScanInput) inwardScanInput.value = d.inward_no || code;
                showBatchScanBanner(`<strong>${escHtml(d.inward_no || code)}</strong> &bull; ${escHtml(d.customer_name || d.customer_code)} &bull; IQC Decision: <strong>${escHtml((d.overall_decision || '').toUpperCase())}</strong>`, false);
                const items = d.items || [];
                batchItemsTableBody.innerHTML = '';
                const racks = window.VIROS_RACKS || [];
                const rackOpts = racks.length > 0
                    ? racks.map(rk => `<option value="${escHtml(rk.rack_code)}">${escHtml(rk.rack_code)} — ${escHtml(rk.rack_name)}</option>`).join('')
                    : '<option value="RM-RACK-A1">RM-RACK-A1</option>';
                items.forEach(it => {
                    const tr = document.createElement('tr');
                    tr.className = 'batch-putaway-row';
                    tr.dataset.item = JSON.stringify(it);
                    tr.innerHTML = `
                        <td>
                            <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                            <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)}</div>
                        </td>
                        <td style="font-family:monospace;">${escHtml(it.lot_batch_no || '-')}</td>
                        <td><strong>${parseFloat(it.accepted_qty || 0)}</strong> ${escHtml(it.uom)}</td>
                        <td>
                            <select class="cust-form-select row-bin" style="height:26px;font-size:10.5px;">
                                ${rackOpts}
                            </select>
                        </td>
                    `;
                    batchItemsTableBody.appendChild(tr);
                    if (window.VirosDropdown) {
                        tr.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
                    }
                });
                setBatchDetailsVisible(true);
            })
            .catch(() => toast('Error loading IQC items.', 'error'));
    }

    if (inwardScanInput) {
        inwardScanInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                lookupBatchByScan(this.value);
            }
        });
    }
    if (loadBatchScanBtn) {
        loadBatchScanBtn.addEventListener('click', () => lookupBatchByScan(inwardScanInput?.value));
    }

    function openBatchDrawer() {
        if (!batchDrawerOverlay) return;
        batchDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (batchForm) batchForm.reset();
        if (iqcIdInput) iqcIdInput.value = '';
        if (inwardScanInput) inwardScanInput.value = '';
        if (batchScannedInfo) batchScannedInfo.style.display = 'none';
        if (batchItemsTableBody) batchItemsTableBody.innerHTML = '';
        setBatchDetailsVisible(false);
        setTimeout(() => inwardScanInput?.focus(), 120);
    }

    function closeBatchDrawer() {
        if (batchDrawerOverlay) batchDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(groupRow) {
        if (!viewDrawerOverlay) return;
        const qs = groupRow.iqc_id
            ? `iqc_id=${encodeURIComponent(groupRow.iqc_id)}`
            : `inward_no=${encodeURIComponent(groupRow.group_ref || '')}`;
        fetch(`viros_api/viros_batch_barcodes.php?action=inward_batches&${qs}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load batches.', 'error');
                    return;
                }
                const d = res.data;
                const batches = d.batches || [];
                currentViewBatches = batches;

                document.getElementById('prevBarcode').textContent = d.inward_no || '-';
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${parseInt(d.inventory_locked) === 1 ? 'Locked' : 'Shared'})`;
                document.getElementById('prevBatchCount').textContent = `${batches.length} item batch(es)`;
                document.getElementById('prevQty').textContent = `${parseFloat(d.total_available_qty || 0)} / ${parseFloat(d.total_initial_qty || 0)}`;

                const tbody = document.getElementById('prevLedgerBody');
                tbody.innerHTML = batches.length === 0
                    ? '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">No batches found.</td></tr>'
                    : batches.map(b => {
                        const st = (b.batch_status || 'in_stock').toLowerCase();
                        const bCls = st === 'in_stock' ? 'badge-active' : 'badge-inactive';
                        const bJson = escHtml(JSON.stringify(b));
                        return `
                        <tr>
                            <td style="font-family:monospace;font-weight:700;">${escHtml(b.batch_barcode)}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(b.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(b.item_code)} &bull; Lot: ${escHtml(b.lot_batch_no || '-')}</div>
                            </td>
                            <td style="font-family:monospace;">${escHtml(b.bin_location)}</td>
                            <td><strong>${parseFloat(b.available_qty)}</strong> / ${parseFloat(b.initial_qty)} ${escHtml(b.uom)}</td>
                            <td><span class="cust-badge ${bCls}"><span class="cust-badge-dot"></span> ${escHtml(st.replace('_', ' ').toUpperCase())}</span></td>
                            <td style="text-align:right;">
                                <button type="button" class="cust-row-btn btn-print-single" data-batch="${bJson}" title="Print Label">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                        <rect x="6" y="14" width="12" height="8"></rect>
                                    </svg>
                                </button>
                            </td>
                        </tr>`;
                    }).join('');

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading batches.', 'error'));
    }

    function printLabelsList(batches) {
        if (!batches || batches.length === 0) return;
        batches.forEach(b => {
            const fd = new FormData();
            fd.append('id', b.id);
            fetch('viros_api/viros_batch_barcodes.php?action=mark_printed', { method: 'POST', body: fd });
        });

        const cards = batches.map(b => {
            const qty = parseFloat(b.available_qty ?? b.initial_qty ?? 0);
            const qtyStr = `${qty} ${b.uom || 'Nos'}`;
            const qrSvg = typeof window.virosRenderQrSvg === 'function'
                ? window.virosRenderQrSvg(b.batch_barcode, 76)
                : '';
            return `
                <div class="lbl-card">
                    <div class="lbl-qr">${qrSvg}</div>
                    <div class="lbl-info">
                        <div class="row"><strong>Batch:</strong> ${escHtml(b.batch_barcode)}</div>
                        <div class="row"><strong>Item:</strong> ${escHtml(b.item_code)}</div>
                        <div class="row"><strong>Qty:</strong> ${escHtml(qtyStr)}</div>
                        <div class="row"><strong>Location:</strong> ${escHtml(b.bin_location || '-')}</div>
                    </div>
                </div>
            `;
        }).join('');

        const w = window.open('', '_blank', 'width=900,height=700');
        w.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Batch Labels (${batches.length})</title>
                <style>
                    @page { size: 75mm 38mm; margin: 0; }
                    * { box-sizing: border-box; }
                    body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
                    .lbl-card {
                        width: 75mm;
                        height: 38mm;
                        padding: 2.5mm 3mm;
                        display: flex;
                        align-items: center;
                        gap: 2.5mm;
                        border: 1px solid #cbd5e1;
                        page-break-after: always;
                        break-after: page;
                    }
                    .lbl-card:last-child { page-break-after: auto; break-after: auto; }
                    .lbl-qr { flex: 0 0 auto; display: flex; align-items: center; justify-content: center; }
                    .lbl-info { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: center; gap: 1.4mm; }
                    .row { font-size: 7.5pt; line-height: 1.25; font-weight: 700; word-break: break-word; }
                    @media print {
                        .lbl-card { border: none; }
                    }
                </style>
            </head>
            <body>
                ${cards}
                <script>window.onload = function(){ window.print(); };<\/script>
            </body>
            </html>
        `);
        w.document.close();
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function printBatchLabel(b) {
        const fd = new FormData();
        fd.append('id', b.id);
        fetch('viros_api/viros_batch_barcodes.php?action=mark_printed', { method: 'POST', body: fd });

        const w = window.open('', '_blank', 'width=420,height=300');
        w.document.write(`
            <html><head><title>Label ${escHtml(b.batch_barcode)}</title>
            <style>
                body { font-family: monospace; margin: 16px; border: 2px solid #000; padding: 12px; }
                .bc { font-size: 20px; font-weight: bold; letter-spacing: 2px; border: 1px dashed #000; padding: 6px; text-align: center; margin: 8px 0; }
                .row { font-size: 12px; margin: 4px 0; }
            </style></head><body>
            <div style="font-weight:bold;font-size:14px;">iEMS RM BATCH LABEL</div>
            <div class="bc">${escHtml(b.batch_barcode)}</div>
            <div class="row"><strong>Item:</strong> ${escHtml(b.item_code)} - ${escHtml(b.item_name)}</div>
            <div class="row"><strong>Customer:</strong> ${escHtml(b.customer_name || b.customer_code)} (${parseInt(b.inventory_locked) === 1 ? 'LOCKED' : 'SHARED'})</div>
            <div class="row"><strong>Lot:</strong> ${escHtml(b.lot_batch_no || '-')} | <strong>Qty:</strong> ${parseFloat(b.available_qty)} ${escHtml(b.uom)}</div>
            <div class="row"><strong>Bin:</strong> ${escHtml(b.bin_location)} | <strong>FIFO:</strong> ${escHtml(b.fifo_date)}</div>
            <script>window.onload = function(){ window.print(); }<\/script>
            </body></html>
        `);
        w.document.close();
    }

    // Event Listeners
    document.getElementById('addBatchBtn')?.addEventListener('click', openBatchDrawer);
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeBatchDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeBatchDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    batchDrawerOverlay?.addEventListener('click', e => { if (e.target === batchDrawerOverlay) closeBatchDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeBatchDrawer(); closeViewDrawer(); } });

    if (batchForm) {
        batchForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!iqcIdInput || !iqcIdInput.value) {
                toast('Please scan or enter a valid IQC-passed Inward No first.', 'error');
                return;
            }
            const rows = batchItemsTableBody.querySelectorAll('.batch-putaway-row');
            const items = [];
            rows.forEach(r => {
                const orig = JSON.parse(r.dataset.item || '{}');
                items.push({
                    iqc_item_id: orig.id,
                    item_code: orig.item_code,
                    item_name: orig.item_name,
                    lot_batch_no: orig.lot_batch_no,
                    qty: orig.accepted_qty,
                    uom: orig.uom,
                    bin_location: r.querySelector('.row-bin')?.value || 'RM-RACK-A1'
                });
            });
            if (items.length === 0) {
                toast('No passed items to generate.', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveBatchBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Generating...'; }

            const fd = new FormData(batchForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_batch_barcodes.php?action=generate', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message, 'success');
                        closeBatchDrawer();
                        setTimeout(() => location.reload(), 650);
                    } else {
                        toast(res.message || 'Failed to generate batches.', 'error');
                    }
                })
                .catch(() => toast('Network error.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Generate Barcodes & Put Away'; }
                });
        });
    }

    if (batchTableBody) {
        batchTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const b = JSON.parse(tr.dataset.batch || '{}');
            if (e.target.closest('.btn-view')) {
                openViewDrawer(b);
            } else if (e.target.closest('.btn-print')) {
                const qs = b.iqc_id
                    ? `iqc_id=${encodeURIComponent(b.iqc_id)}`
                    : `inward_no=${encodeURIComponent(b.group_ref || '')}`;
                fetch(`viros_api/viros_batch_barcodes.php?action=inward_batches&${qs}`)
                    .then(r => r.json())
                    .then(res => {
                        if (res.status && res.data && res.data.batches) {
                            printLabelsList(res.data.batches);
                        } else {
                            toast(res.message || 'No batches found.', 'error');
                        }
                    });
            }
        });
    }

    document.getElementById('prevLedgerBody')?.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-print-single');
        if (!btn) return;
        const b = JSON.parse(btn.dataset.batch || '{}');
        if (b.id) printLabelsList([b]);
    });

    document.getElementById('printAllBatchesBtn')?.addEventListener('click', () => {
        if (currentViewBatches.length > 0) printLabelsList(currentViewBatches);
    });

    // Filtering & Pagination
    function filterRows() {
        if (!batchTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(batchTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let visibleRows = [];
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rSt = (tr.dataset.status || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!st || rSt === st);
            tr.style.display = match ? '' : 'none';
            if (match) visibleRows.push(tr);
        });

        const total = visibleRows.length;
        const totalPages = Math.max(1, Math.ceil(total / rowsPerPage));
        if (currentPage > totalPages) currentPage = totalPages;

        const start = (currentPage - 1) * rowsPerPage;
        const end = start + rowsPerPage;
        visibleRows.forEach((tr, idx) => {
            tr.style.display = (idx >= start && idx < end) ? '' : 'none';
        });

        if (paginationInfo) {
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> Batches`;
        }
        if (paginationControls) {
            let btns = '';
            for (let p = 1; p <= totalPages; p++) {
                btns += `<button type="button" class="cust-page-btn ${p === currentPage ? 'active' : ''}" data-page="${p}">${p}</button>`;
            }
            paginationControls.innerHTML = btns;
        }
    }

    paginationControls?.addEventListener('click', e => {
        const btn = e.target.closest('.cust-page-btn');
        if (btn) { currentPage = parseInt(btn.dataset.page); filterRows(); }
    });
    searchInput?.addEventListener('input', () => { currentPage = 1; filterRows(); });
    customerFilter?.addEventListener('change', () => { currentPage = 1; filterRows(); });
    statusFilter?.addEventListener('change', () => { currentPage = 1; filterRows(); });
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (statusFilter) statusFilter.value = '';
        if (window.VirosDropdown) {
            window.VirosDropdown.sync(customerFilter);
            window.VirosDropdown.sync(statusFilter);
        }
        currentPage = 1;
        filterRows();
    });

    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = Array.from(batchTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['Batch Barcode', 'FIFO Date', 'Item Code', 'Item Name', 'Lot', 'Customer', 'Bin Location', 'Avail Qty', 'UOM', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.batch || '{}');
            csv.push([
                d.batch_barcode, d.fifo_date, d.item_code, d.item_name, d.lot_batch_no || '',
                d.customer_name || d.customer_code, d.bin_location, d.available_qty, d.uom, d.batch_status
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_batch_barcodes_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

/**
 * iEMS - Batch Barcodes & RM Put-away JS
 * File: viros_js/viros_batch_barcodes.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const batchDrawerOverlay = document.getElementById('batchDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewBatchDrawerOverlay');
    const batchForm = document.getElementById('batchForm');
    const batchItemsTableBody = document.getElementById('batchItemsTableBody');
    const iqcSelect = document.getElementById('batchIqcId');

    const searchInput = document.getElementById('batchSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const batchTableBody = document.getElementById('batchTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentPage = 1;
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

    if (iqcSelect) {
        iqcSelect.addEventListener('change', function () {
            const iqcId = this.value;
            if (!iqcId) {
                batchItemsTableBody.innerHTML = '<tr><td colspan="4" style="text-align:center;padding:20px;color:#94a3b8;">Select an IQC inspection above to load accepted items.</td></tr>';
                return;
            }
            fetch(`viros_api/viros_batch_barcodes.php?action=iqc_items&iqc_id=${iqcId}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status || !res.data) {
                        toast(res.message || 'Failed to load IQC items.', 'error');
                        return;
                    }
                    const items = res.data.items || [];
                    if (items.length === 0) {
                        batchItemsTableBody.innerHTML = '<tr><td colspan="4" style="text-align:center;padding:20px;color:#94a3b8;">All accepted items in this IQC already have batch barcodes.</td></tr>';
                        return;
                    }
                    batchItemsTableBody.innerHTML = '';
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
                                <input type="text" class="cust-form-input row-bin" value="RM-RACK-A1" placeholder="e.g. DRY-CAB-01" style="height:26px;font-size:10.5px;">
                            </td>
                        `;
                        batchItemsTableBody.appendChild(tr);
                    });
                })
                .catch(() => toast('Error loading IQC items.', 'error'));
        });
    }

    function openBatchDrawer() {
        if (!batchDrawerOverlay) return;
        batchDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (batchForm) {
            batchForm.reset();
            if (window.VirosDropdown) window.VirosDropdown.sync(batchForm);
        }
        batchItemsTableBody.innerHTML = '<tr><td colspan="4" style="text-align:center;padding:20px;color:#94a3b8;">Select an IQC inspection above to load passed items.</td></tr>';
    }

    function closeBatchDrawer() {
        if (batchDrawerOverlay) batchDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(id) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_batch_barcodes.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load batch.', 'error');
                    return;
                }
                const d = res.data;
                document.getElementById('prevBarcode').textContent = d.batch_barcode;
                document.getElementById('prevBin').textContent = d.bin_location;
                document.getElementById('prevItem').textContent = `${d.item_name} (${d.item_code}) — Lot: ${d.lot_batch_no || '-'}`;
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${parseInt(d.inventory_locked) === 1 ? 'Locked' : 'Shared'})`;
                document.getElementById('prevFifo').textContent = d.fifo_date_str || '-';
                document.getElementById('prevQty').textContent = `${parseFloat(d.available_qty)} / ${parseFloat(d.initial_qty)} ${d.uom}`;
                document.getElementById('prevRefs').textContent = `${d.iqc_no || '-'} / ${d.grn_no || '-'}`;

                const ledger = d.ledger || [];
                const tbody = document.getElementById('prevLedgerBody');
                tbody.innerHTML = ledger.length === 0
                    ? '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">No ledger entries.</td></tr>'
                    : ledger.map(l => `
                        <tr>
                            <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-size:10px;padding:1px 5px;">${escHtml(l.txn_type)}</span></td>
                            <td style="font-family:monospace;">${escHtml(l.txn_ref)}</td>
                            <td style="color:#16a34a;font-weight:600;">${parseFloat(l.qty_in) > 0 ? '+' + parseFloat(l.qty_in) : '-'}</td>
                            <td style="color:#dc2626;font-weight:600;">${parseFloat(l.qty_out) > 0 ? '-' + parseFloat(l.qty_out) : '-'}</td>
                            <td><strong>${parseFloat(l.balance_qty)}</strong> ${escHtml(l.uom)}</td>
                            <td style="font-size:10px;color:#64748b;">${escHtml(l.created_at_str)}</td>
                        </tr>
                    `).join('');

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading batch.', 'error'));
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
            if (!grnSelect || !grnSelect.value) {
                toast('Please select a GRN.', 'error');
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
            if (e.target.closest('.btn-view')) openViewDrawer(b.id);
            else if (e.target.closest('.btn-print')) printBatchLabel(b);
        });
    }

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

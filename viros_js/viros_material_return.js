/**
 * iEMS - Material Return Note (MRN) JS
 * File: viros_js/viros_material_return.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const mrnDrawerOverlay = document.getElementById('mrnDrawerOverlay');
    const mrnForm = document.getElementById('mrnForm');
    const batchIdInput = document.getElementById('mrnBatchId');
    const batchScanInput = document.getElementById('mrnBatchScan');
    const lookupMrnBatchBtn = document.getElementById('lookupMrnBatchBtn');
    const mrnScanBanner = document.getElementById('mrnScanBanner');
    const mrnDetailsSection = document.getElementById('mrnDetailsSection');
    const saveMrnBtn = document.getElementById('saveMrnBtn');

    const searchInput = document.getElementById('mrnSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const mrnTableBody = document.getElementById('mrnTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentPage = 1;
    const rowsPerPage = 15;

    function toast(msg, type = 'success') {
        if (typeof showToast === 'function') showToast(msg, type);
        else console.log(`[Toast ${type}]: ${msg}`);
    }

    function fetchNextMrnNo() {
        fetch('viros_api/viros_material_return.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('mrnNo');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => {});
    }

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function showMrnBanner(html, isError = false) {
        if (!mrnScanBanner) return;
        mrnScanBanner.style.display = 'block';
        if (isError) {
            mrnScanBanner.style.background = '#fef2f2';
            mrnScanBanner.style.borderColor = '#fecaca';
            mrnScanBanner.style.color = '#b91c1c';
        } else {
            mrnScanBanner.style.background = '#f0fdf4';
            mrnScanBanner.style.borderColor = '#bbf7d0';
            mrnScanBanner.style.color = '#166534';
        }
        mrnScanBanner.innerHTML = html;
    }

    function setMrnDetailsVisible(show) {
        if (mrnDetailsSection) mrnDetailsSection.style.display = show ? 'block' : 'none';
        if (saveMrnBtn) saveMrnBtn.style.display = show ? 'inline-flex' : 'none';
    }

    function lookupMrnBatch(rawCode) {
        const code = (rawCode || '').trim();
        if (!code) {
            showMrnBanner('Please scan or enter a Batch Barcode.', true);
            toast('Please scan or enter a Batch Barcode.', 'error');
            return;
        }
        fetch(`viros_api/viros_material_return.php?action=lookup_batch&code=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    const err = res.message || 'Batch Barcode not found.';
                    if (batchIdInput) batchIdInput.value = '';
                    setMrnDetailsVisible(false);
                    showMrnBanner(`<strong>Notice:</strong> ${escHtml(err)}`, true);
                    toast(err, 'error');
                    if (batchScanInput) { batchScanInput.focus(); batchScanInput.select(); }
                    return;
                }
                const d = res.data;
                if (batchIdInput) batchIdInput.value = d.id;
                if (batchScanInput) batchScanInput.value = d.batch_barcode;
                showMrnBanner(`<strong>${escHtml(d.batch_barcode)}</strong> &bull; ${escHtml(d.item_name)} (${escHtml(d.item_code)}) &bull; ${escHtml(d.customer_name || d.customer_code)} &bull; Avail: <strong>${parseFloat(d.available_qty || 0)} ${escHtml(d.uom || '')}</strong>`, false);

                const binEl = document.getElementById('mrnBinLocation');
                if (binEl && d.bin_location && d.bin_location !== 'UNASSIGNED') {
                    binEl.value = d.bin_location;
                }
                if (window.VirosDropdown && mrnForm) window.VirosDropdown.sync(mrnForm);

                setMrnDetailsVisible(true);
                setTimeout(() => document.getElementById('mrnReturnQty')?.focus(), 80);
            })
            .catch(() => {
                showMrnBanner('Error looking up batch.', true);
                toast('Network error.', 'error');
            });
    }

    batchScanInput?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            lookupMrnBatch(this.value);
        }
    });
    lookupMrnBatchBtn?.addEventListener('click', () => lookupMrnBatch(batchScanInput?.value));

    function openMrnDrawer() {
        if (!mrnDrawerOverlay) return;
        mrnDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        const noEl = document.getElementById('mrnNo');
        if (noEl) delete noEl.dataset.manual;
        if (batchIdInput) batchIdInput.value = '';
        if (mrnScanBanner) mrnScanBanner.style.display = 'none';
        if (mrnForm) {
            mrnForm.reset();
            document.getElementById('mrnDate').value = new Date().toISOString().slice(0, 10);
            if (window.VirosDropdown) window.VirosDropdown.sync(mrnForm);
        }
        setMrnDetailsVisible(false);
        fetchNextMrnNo();
        setTimeout(() => batchScanInput?.focus(), 120);
    }

    function closeMrnDrawer() {
        if (mrnDrawerOverlay) mrnDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('addMrnBtn')?.addEventListener('click', openMrnDrawer);
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeMrnDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeMrnDrawer);
    mrnDrawerOverlay?.addEventListener('click', e => { if (e.target === mrnDrawerOverlay) closeMrnDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMrnDrawer(); });

    document.getElementById('mrnNo')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    if (mrnForm) {
        mrnForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!batchIdInput || !batchIdInput.value) {
                toast('Please scan or enter a valid Batch Barcode first.', 'error');
                return;
            }
            const btn = document.getElementById('saveMrnBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Submitting...'; }

            fetch('viros_api/viros_material_return.php?action=save', {
                method: 'POST',
                body: new FormData(mrnForm)
            })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeMrnDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(res.message || 'Failed to save MRN.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Submit Return (MRN)'; } });
        });
    }

    const verifyModalOverlay = document.getElementById('verifyMrnModalOverlay');
    const verifyMrnForm = document.getElementById('verifyMrnForm');
    const verifyStockInput = document.getElementById('verifyStockQty');
    const verifyScrapInput = document.getElementById('verifyScrapQty');
    let verifyMaxRetQty = 0;

    function openVerifyModal(m) {
        if (!verifyModalOverlay) return;
        verifyMaxRetQty = parseFloat(m.return_qty || 0);
        document.getElementById('verifyMrnId').value = m.id;
        document.getElementById('verifyMrnSummary').innerHTML = `<strong>${escHtml(m.mrn_no)}</strong> &bull; Batch: <strong>${escHtml(m.batch_barcode)}</strong> &bull; Returned: <strong>${verifyMaxRetQty} ${escHtml(m.uom)}</strong>`;
        if (verifyStockInput) verifyStockInput.value = verifyMaxRetQty;
        if (verifyScrapInput) verifyScrapInput.value = 0;
        const reasEl = document.getElementById('verifyScrapReason');
        if (reasEl) reasEl.value = '';
        verifyModalOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        setTimeout(() => { verifyStockInput?.focus(); verifyStockInput?.select(); }, 80);
    }

    function closeVerifyModal() {
        if (verifyModalOverlay) verifyModalOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    verifyStockInput?.addEventListener('input', function () {
        const s = Math.max(0, Math.min(verifyMaxRetQty, parseFloat(this.value || 0)));
        if (verifyScrapInput) verifyScrapInput.value = parseFloat((verifyMaxRetQty - s).toFixed(4));
    });
    verifyScrapInput?.addEventListener('input', function () {
        const sc = Math.max(0, Math.min(verifyMaxRetQty, parseFloat(this.value || 0)));
        if (verifyStockInput) verifyStockInput.value = parseFloat((verifyMaxRetQty - sc).toFixed(4));
    });

    document.getElementById('closeVerifyModalBtn')?.addEventListener('click', closeVerifyModal);
    document.getElementById('cancelVerifyModalBtn')?.addEventListener('click', closeVerifyModal);
    verifyModalOverlay?.addEventListener('click', e => { if (e.target === verifyModalOverlay) closeVerifyModal(); });

    verifyMrnForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const id = document.getElementById('verifyMrnId').value;
        const fd = new FormData();
        fd.append('id', id);
        fd.append('stock_qty', verifyStockInput?.value || '0');
        fd.append('scrap_qty', verifyScrapInput?.value || '0');
        fd.append('scrap_reason', document.getElementById('verifyScrapReason')?.value || '');

        const btn = document.getElementById('confirmVerifyBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Updating...'; }

        fetch('viros_api/viros_material_return.php?action=verify_accept', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeVerifyModal();
                    setTimeout(() => location.reload(), 650);
                } else {
                    toast(res.message || 'Verification failed.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Confirm & Update Stock'; } });
    });

    if (mrnTableBody) {
        mrnTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const m = JSON.parse(tr.dataset.mrn || '{}');

            if (e.target.closest('.btn-verify')) {
                openVerifyModal(m);
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete MRN "${m.mrn_no}"?`)) {
                    const fd = new FormData();
                    fd.append('id', m.id);
                    fetch('viros_api/viros_material_return.php?action=delete', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(res => {
                            if (res.status) {
                                toast(res.message, 'success');
                                tr.remove();
                            } else toast(res.message || 'Delete failed.', 'error');
                        });
                }
            }
        });
    }

    function filterRows() {
        if (!mrnTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(mrnTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let visible = [];
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rSt = (tr.dataset.status || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!st || rSt === st);
            tr.style.display = match ? '' : 'none';
            if (match) visible.push(tr);
        });

        const total = visible.length;
        const totalPages = Math.max(1, Math.ceil(total / rowsPerPage));
        if (currentPage > totalPages) currentPage = totalPages;
        const start = (currentPage - 1) * rowsPerPage;
        const end = start + rowsPerPage;
        visible.forEach((tr, idx) => {
            tr.style.display = (idx >= start && idx < end) ? '' : 'none';
        });

        if (paginationInfo) {
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> MRNs`;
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
        const rows = Array.from(mrnTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['MRN No', 'Date', 'Batch Barcode', 'Item Code', 'Item Name', 'Customer', 'Floor', 'Return Qty', 'UOM', 'Bin', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.mrn || '{}');
            csv.push([
                d.mrn_no, d.mrn_date_str, d.batch_barcode, d.item_code, d.item_name,
                d.customer_name || d.customer_code, d.floor_source, d.return_qty, d.uom, d.bin_location, d.mrn_status
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_mrn_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

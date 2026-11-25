/**
 * iEMS - Material Return Note (MRN) JS
 * File: viros_js/viros_material_return.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const mrnDrawerOverlay = document.getElementById('mrnDrawerOverlay');
    const mrnForm = document.getElementById('mrnForm');
    const batchSelect = document.getElementById('mrnBatchId');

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

    batchSelect?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        const binEl = document.getElementById('mrnBinLocation');
        if (opt && opt.dataset.bin && binEl) {
            binEl.value = opt.dataset.bin;
        }
    });

    function openMrnDrawer() {
        if (!mrnDrawerOverlay) return;
        mrnDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        const noEl = document.getElementById('mrnNo');
        if (noEl) delete noEl.dataset.manual;
        if (mrnForm) {
            mrnForm.reset();
            document.getElementById('mrnDate').value = new Date().toISOString().slice(0, 10);
            if (window.VirosDropdown) window.VirosDropdown.sync(mrnForm);
        }
        fetchNextMrnNo();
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

    if (mrnTableBody) {
        mrnTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const m = JSON.parse(tr.dataset.mrn || '{}');

            if (e.target.closest('.btn-verify')) {
                const count = prompt(`Enter X-Ray Counter Verified Qty for "${m.mrn_no}" (${m.batch_barcode}):`, m.return_qty);
                if (count === null) return;
                const fd = new FormData();
                fd.append('id', m.id);
                fd.append('xray_qty', count);
                fetch('viros_api/viros_material_return.php?action=verify_accept', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status) {
                            toast(res.message, 'success');
                            setTimeout(() => location.reload(), 650);
                        } else toast(res.message || 'Verification failed.', 'error');
                    });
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

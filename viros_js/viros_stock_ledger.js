/**
 * iEMS - Stock Ledger (FIFO) JS
 * File: viros_js/viros_stock_ledger.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const ledgerViewCard = document.getElementById('ledgerViewCard');
    const fifoViewCard   = document.getElementById('fifoViewCard');
    const tabLedgerBtn   = document.getElementById('tabLedgerBtn');
    const tabFifoBtn     = document.getElementById('tabFifoBtn');

    const transferDrawerOverlay = document.getElementById('transferDrawerOverlay');
    const transferForm = document.getElementById('transferForm');

    const searchInput = document.getElementById('ledgerSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const txnTypeFilter = document.getElementById('txnTypeFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const ledgerTableBody = document.getElementById('ledgerTableBody');
    const fifoTableBody   = document.getElementById('fifoTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentPage = 1;
    const rowsPerPage = 20;

    function toast(msg, type = 'success') {
        if (typeof showToast === 'function') showToast(msg, type);
        else console.log(`[Toast ${type}]: ${msg}`);
    }

    // View Tabs
    tabLedgerBtn?.addEventListener('click', () => {
        ledgerViewCard.style.display = '';
        fifoViewCard.style.display   = 'none';
        tabLedgerBtn.className = 'cust-btn cust-btn-primary';
        tabFifoBtn.className   = 'cust-btn cust-btn-secondary';
        filterRows();
    });

    tabFifoBtn?.addEventListener('click', () => {
        ledgerViewCard.style.display = 'none';
        fifoViewCard.style.display   = '';
        tabLedgerBtn.className = 'cust-btn cust-btn-secondary';
        tabFifoBtn.className   = 'cust-btn cust-btn-primary';
        filterRows();
    });

    // Bin Transfer Drawer
    function openTransferDrawer() {
        if (!transferDrawerOverlay) return;
        transferDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (transferForm) {
            transferForm.reset();
            if (window.VirosDropdown) window.VirosDropdown.sync(transferForm);
        }
    }
    function closeTransferDrawer() {
        if (transferDrawerOverlay) transferDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('openTransferBtn')?.addEventListener('click', openTransferDrawer);
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeTransferDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeTransferDrawer);
    transferDrawerOverlay?.addEventListener('click', e => { if (e.target === transferDrawerOverlay) closeTransferDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeTransferDrawer(); });

    if (transferForm) {
        transferForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const btn = document.getElementById('saveTransferBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Moving...'; }

            fetch('viros_api/viros_stock_ledger.php?action=bin_transfer', {
                method: 'POST',
                body: new FormData(transferForm)
            })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeTransferDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(res.message || 'Transfer failed.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Confirm Bin Transfer'; } });
        });
    }

    // Filtering
    function filterRows() {
        const q    = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const txn  = (txnTypeFilter?.value || '').trim().toUpperCase();

        // Filter Ledger Table
        if (ledgerTableBody) {
            const rows = Array.from(ledgerTableBody.querySelectorAll('tr:not(.empty-state-row)'));
            let visible = [];
            rows.forEach(tr => {
                const txt = tr.textContent.toLowerCase();
                const rCust = (tr.dataset.customer || '').toLowerCase();
                const rTxn  = (tr.dataset.txn || '').toUpperCase();
                const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!txn || rTxn === txn);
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
                paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> Transactions`;
            }
            if (paginationControls) {
                let btns = '';
                for (let p = 1; p <= totalPages; p++) {
                    btns += `<button type="button" class="cust-page-btn ${p === currentPage ? 'active' : ''}" data-page="${p}">${p}</button>`;
                }
                paginationControls.innerHTML = btns;
            }
        }

        // Filter FIFO Table
        if (fifoTableBody) {
            Array.from(fifoTableBody.querySelectorAll('tr')).forEach(tr => {
                const txt = tr.textContent.toLowerCase();
                const rCust = (tr.dataset.customer || '').toLowerCase();
                const match = (!q || txt.includes(q)) && (!cust || rCust === cust);
                tr.style.display = match ? '' : 'none';
            });
        }
    }

    paginationControls?.addEventListener('click', e => {
        const btn = e.target.closest('.cust-page-btn');
        if (btn) { currentPage = parseInt(btn.dataset.page); filterRows(); }
    });
    searchInput?.addEventListener('input', () => { currentPage = 1; filterRows(); });
    customerFilter?.addEventListener('change', () => { currentPage = 1; filterRows(); });
    txnTypeFilter?.addEventListener('change', () => { currentPage = 1; filterRows(); });
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (txnTypeFilter) txnTypeFilter.value = '';
        if (window.VirosDropdown) {
            window.VirosDropdown.sync(customerFilter);
            window.VirosDropdown.sync(txnTypeFilter);
        }
        currentPage = 1;
        filterRows();
    });

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = Array.from(ledgerTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['Date', 'Txn Type', 'Ref', 'Batch Barcode', 'Item Code', 'Item Name', 'Customer', 'Bin', 'Qty In', 'Qty Out', 'Balance', 'UOM', 'By']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.row || '{}');
            csv.push([
                d.created_at_str, d.txn_type, d.txn_ref, d.batch_barcode,
                d.item_code, d.item_name, d.customer_name || d.customer_code,
                d.bin_location || '', d.qty_in, d.qty_out, d.balance_qty, d.uom, d.created_by
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_stock_ledger_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

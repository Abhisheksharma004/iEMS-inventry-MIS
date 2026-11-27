/**
 * iEMS - RM Store Rack Put-away JS
 * File: viros_js/viros_putaway.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const putawayDrawerOverlay = document.getElementById('putawayDrawerOverlay');
    const putawayForm = document.getElementById('putawayForm');
    const scanInput = document.getElementById('putawayScanInput');
    const lookupBtn = document.getElementById('lookupPutawayBtn');
    const scanBanner = document.getElementById('putawayScanBanner');
    const detailsSection = document.getElementById('putawayDetailsSection');
    const itemsBody = document.getElementById('putawayItemsBody');
    const saveBtn = document.getElementById('savePutawayBtn');

    const searchInput = document.getElementById('putawaySearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const tableBody = document.getElementById('putawayTableBody');
    const paginationInfo = document.getElementById('paginationInfo');

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function toast(msg, type = 'success') {
        if (typeof showToast === 'function') showToast(msg, type);
        else console.log(`[Toast ${type}]: ${msg}`);
    }

    function showBanner(html, isError = false) {
        if (!scanBanner) return;
        scanBanner.style.display = 'block';
        if (isError) {
            scanBanner.style.background = '#fef2f2';
            scanBanner.style.borderColor = '#fecaca';
            scanBanner.style.color = '#b91c1c';
        } else {
            scanBanner.style.background = '#f0fdf4';
            scanBanner.style.borderColor = '#bbf7d0';
            scanBanner.style.color = '#166534';
        }
        scanBanner.innerHTML = html;
    }

    function setDetailsVisible(show) {
        if (detailsSection) detailsSection.style.display = show ? 'block' : 'none';
        if (saveBtn) saveBtn.style.display = show ? 'inline-flex' : 'none';
    }

    function renderPutawayRows(batches) {
        const racks = window.VIROS_RACKS || [];
        itemsBody.innerHTML = '';
        batches.forEach(b => {
            const curBin = (b.bin_location || '').trim();
            const curDisp = (!curBin || curBin.toUpperCase() === 'UNASSIGNED') ? 'Unassigned' : curBin;
            const opts = '<option value="">-- Select Rack --</option>' + racks.map(rk => {
                const sel = (rk.rack_code === curBin) ? 'selected' : '';
                return `<option value="${escHtml(rk.rack_code)}" ${sel}>${escHtml(rk.rack_code)} — ${escHtml(rk.rack_name)}</option>`;
            }).join('');

            const tr = document.createElement('tr');
            tr.className = 'putaway-assign-row';
            tr.dataset.batchId = b.id;
            tr.innerHTML = `
                <td>
                    <div style="font-weight:700;font-family:monospace;color:#0f172a;">${escHtml(b.batch_barcode)}</div>
                    <div style="font-size:10.5px;font-weight:600;">${escHtml(b.item_name)}</div>
                    <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(b.item_code)} &bull; Lot: ${escHtml(b.lot_batch_no || '-')}</div>
                </td>
                <td><strong>${parseFloat(b.available_qty || 0)}</strong> ${escHtml(b.uom)}</td>
                <td style="font-family:monospace;font-size:10.5px;">${escHtml(curDisp)}</td>
                <td>
                    <select class="cust-form-select row-rack-select" style="height:28px;font-size:11px;" required>
                        ${opts}
                    </select>
                </td>
            `;
            itemsBody.appendChild(tr);
            if (window.VirosDropdown) {
                tr.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
            }
        });
    }

    function lookupCode(rawCode) {
        const code = (rawCode || '').trim();
        if (!code) {
            showBanner('Please scan or enter a Batch Barcode or Inward No.', true);
            toast('Please scan or enter a code.', 'error');
            return;
        }
        fetch(`viros_api/viros_putaway.php?action=lookup&code=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data || res.data.length === 0) {
                    const err = res.message || 'No in-stock batch found.';
                    setDetailsVisible(false);
                    showBanner(`<strong>Notice:</strong> ${escHtml(err)}`, true);
                    toast(err, 'error');
                    if (scanInput) { scanInput.focus(); scanInput.select(); }
                    return;
                }
                const list = res.data;
                const first = list[0];
                showBanner(`<strong>${list.length}</strong> batch(es) loaded &bull; Inward: <strong>${escHtml(first.inward_no || first.iqc_no || '-')}</strong> &bull; ${escHtml(first.customer_name || first.customer_code)}`, false);
                renderPutawayRows(list);
                setDetailsVisible(true);
            })
            .catch(() => {
                showBanner('Error looking up batch.', true);
                toast('Network error.', 'error');
            });
    }

    function openPutawayDrawer(prefillCode = '') {
        if (!putawayDrawerOverlay) return;
        putawayDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (putawayForm) putawayForm.reset();
        if (scanBanner) scanBanner.style.display = 'none';
        if (itemsBody) itemsBody.innerHTML = '';
        setDetailsVisible(false);
        if (prefillCode) {
            if (scanInput) scanInput.value = prefillCode;
            lookupCode(prefillCode);
        } else {
            setTimeout(() => scanInput?.focus(), 120);
        }
    }

    function closePutawayDrawer() {
        if (putawayDrawerOverlay) putawayDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('openPutawayBtn')?.addEventListener('click', () => openPutawayDrawer());
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closePutawayDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closePutawayDrawer);
    putawayDrawerOverlay?.addEventListener('click', e => { if (e.target === putawayDrawerOverlay) closePutawayDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closePutawayDrawer(); });

    scanInput?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            lookupCode(this.value);
        }
    });
    lookupBtn?.addEventListener('click', () => lookupCode(scanInput?.value));

    if (putawayForm) {
        putawayForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const rows = itemsBody ? itemsBody.querySelectorAll('.putaway-assign-row') : [];
            const remarks = document.getElementById('putawayRemarks')?.value || '';
            const items = [];
            let missingRack = false;
            rows.forEach(r => {
                const rack = r.querySelector('.row-rack-select')?.value || '';
                if (!rack) missingRack = true;
                items.push({ batch_id: r.dataset.batchId, rack_code: rack, remarks });
            });
            if (items.length === 0 || missingRack) {
                toast('Please select a destination Rack for every batch.', 'error');
                return;
            }

            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }
            const fd = new FormData();
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_putaway.php?action=assign_rack', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message, 'success');
                        closePutawayDrawer();
                        setTimeout(() => location.reload(), 550);
                    } else {
                        toast(res.message || 'Failed to assign rack.', 'error');
                    }
                })
                .catch(() => toast('Network error.', 'error'))
                .finally(() => { if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Confirm Rack Put-away'; } });
        });
    }

    tableBody?.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-assign-row');
        if (!btn) return;
        const tr = btn.closest('tr');
        const b = JSON.parse(tr?.dataset.batch || '{}');
        if (b.batch_barcode) openPutawayDrawer(b.batch_barcode);
    });

    function filterRows() {
        if (!tableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let count = 0;
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rSt = (tr.dataset.putaway || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!st || rSt === st);
            tr.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (paginationInfo) {
            paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> Batches`;
        }
    }

    searchInput?.addEventListener('input', filterRows);
    customerFilter?.addEventListener('change', filterRows);
    statusFilter?.addEventListener('change', filterRows);
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (statusFilter) statusFilter.value = '';
        if (window.VirosDropdown) window.VirosDropdown.sync(document);
        filterRows();
    });
});

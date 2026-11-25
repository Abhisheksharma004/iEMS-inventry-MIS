/**
 * iEMS - Goods Receipt Note (GRN) JS
 * File: viros_js/viros_grn.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const grnDrawerOverlay = document.getElementById('grnDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewGrnDrawerOverlay');
    const grnForm = document.getElementById('grnForm');
    const grnItemsTableBody = document.getElementById('grnItemsTableBody');
    const inwardSelect = document.getElementById('grnInwardId');

    const searchInput = document.getElementById('grnSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const grnTableBody = document.getElementById('grnTableBody');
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

    function fetchNextGrnNo() {
        fetch('viros_api/viros_grn.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('grnNo');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => {});
    }

    function renderGrnVerifyRows(items) {
        if (!grnItemsTableBody) return;
        if (!items || items.length === 0) {
            grnItemsTableBody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:20px;color:#94a3b8;">No items in selected inward.</td></tr>';
            return;
        }
        grnItemsTableBody.innerHTML = '';
        items.forEach((it, idx) => {
            const chQty = parseFloat(it.challan_qty || 0);
            const rcQty = parseFloat(it.received_qty || chQty);
            const diff = rcQty - chQty;
            const tr = document.createElement('tr');
            tr.className = 'grn-verify-row';
            tr.dataset.item = JSON.stringify(it);

            tr.innerHTML = `
                <td style="text-align:center;font-weight:600;color:#64748b;">${idx + 1}</td>
                <td>
                    <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                    <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} (${escHtml(it.item_category)})</div>
                </td>
                <td style="font-family:monospace;">${escHtml(it.lot_batch_no || '-')}</td>
                <td>${parseInt(it.reel_count || 1)}</td>
                <td>${chQty} ${escHtml(it.uom)}</td>
                <td>
                    <input type="number" step="0.0001" min="0" class="cust-form-input row-rc-qty" value="${rcQty}" style="height:26px;font-size:10.5px;">
                </td>
                <td class="row-diff" style="font-weight:600;color:${diff < 0 ? '#dc2626' : (diff > 0 ? '#2563eb' : '#16a34a')};">${diff === 0 ? 'OK (0)' : (diff > 0 ? '+' + diff : diff)}</td>
                <td><input type="text" class="cust-form-input row-rem" value="${escHtml(it.remarks || '')}" placeholder="Notes..." style="height:26px;font-size:10.5px;"></td>
            `;

            const qtyInput = tr.querySelector('.row-rc-qty');
            const diffCell = tr.querySelector('.row-diff');
            qtyInput.addEventListener('input', function () {
                const v = parseFloat(this.value || 0);
                const d = parseFloat((v - chQty).toFixed(4));
                diffCell.textContent = d === 0 ? 'OK (0)' : (d > 0 ? '+' + d : d);
                diffCell.style.color = d < 0 ? '#dc2626' : (d > 0 ? '#2563eb' : '#16a34a');
            });

            grnItemsTableBody.appendChild(tr);
        });
    }

    if (inwardSelect) {
        inwardSelect.addEventListener('change', function () {
            const inwId = this.value;
            if (!inwId) {
                grnItemsTableBody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:20px;color:#94a3b8;">Select a Material Inward above to load items for GRN verification.</td></tr>';
                return;
            }
            fetch(`viros_api/viros_grn.php?action=inward_items&inward_id=${inwId}`)
                .then(r => r.json())
                .then(res => {
                    if (res.status && res.data) {
                        renderGrnVerifyRows(res.data.items || []);
                    } else {
                        toast(res.message || 'Failed to load inward items.', 'error');
                    }
                })
                .catch(() => toast('Error loading inward items.', 'error'));
        });
    }

    function openGrnDrawer() {
        if (!grnDrawerOverlay) return;
        grnDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const noEl = document.getElementById('grnNo');
        if (noEl) delete noEl.dataset.manual;
        if (grnForm) {
            grnForm.reset();
            document.getElementById('grnDate').value = new Date().toISOString().slice(0, 10);
            if (window.VirosDropdown) window.VirosDropdown.sync(grnForm);
        }
        if (grnItemsTableBody) {
            grnItemsTableBody.innerHTML = '<tr><td colspan="8" style="text-align:center;padding:20px;color:#94a3b8;">Select a Material Inward above to load items for GRN verification.</td></tr>';
        }
        fetchNextGrnNo();
    }

    function closeGrnDrawer() {
        if (grnDrawerOverlay) grnDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(id) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_grn.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load GRN.', 'error');
                    return;
                }
                const d = res.data;
                const st = (d.grn_status || 'pending_iqc').toLowerCase();
                document.getElementById('prevGrnNo').textContent = d.grn_no;
                document.getElementById('prevGrnStatus').innerHTML = st === 'iqc_completed'
                    ? '<span class="cust-badge badge-active"><span class="cust-badge-dot"></span> IQC Completed</span>'
                    : '<span class="cust-badge badge-on-hold"><span class="cust-badge-dot"></span> Pending IQC</span>';
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('prevInwNo').textContent = d.inward_no;
                document.getElementById('prevGrnDate').textContent = d.grn_date_str || '-';
                document.getElementById('prevChallanPo').textContent = `${d.challan_no || '-'} / ${d.po_number || '-'}`;
                document.getElementById('prevRecBy').textContent = d.received_by || '-';
                document.getElementById('prevRemarks').textContent = d.remarks || '-';

                const items = d.items || [];
                document.getElementById('prevLinesCount').textContent = items.length;
                const tbody = document.getElementById('prevLinesTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">No items.</td></tr>';
                } else {
                    tbody.innerHTML = items.map(it => {
                        const diff = parseFloat(it.short_excess_qty || 0);
                        const iqc = (it.iqc_status || 'pending').toUpperCase();
                        return `
                        <tr>
                            <td>${it.line_no}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)}</div>
                            </td>
                            <td>${escHtml(it.lot_batch_no || '-')}</td>
                            <td>${parseFloat(it.challan_qty || 0)} ${escHtml(it.uom)}</td>
                            <td><strong>${parseFloat(it.received_qty || 0)}</strong> ${escHtml(it.uom)}</td>
                            <td style="font-weight:600;color:${diff < 0 ? '#dc2626' : (diff > 0 ? '#2563eb' : '#16a34a')};">${diff === 0 ? '0' : (diff > 0 ? '+' + diff : diff)}</td>
                            <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-size:10px;padding:1px 5px;">${escHtml(iqc)}</span></td>
                        </tr>`;
                    }).join('');
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading GRN.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Event Listeners
    document.getElementById('addGrnBtn')?.addEventListener('click', openGrnDrawer);
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeGrnDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeGrnDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    grnDrawerOverlay?.addEventListener('click', e => { if (e.target === grnDrawerOverlay) closeGrnDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeGrnDrawer(); closeViewDrawer(); } });

    document.getElementById('grnNo')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    // Save GRN
    if (grnForm) {
        grnForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!inwardSelect || !inwardSelect.value) {
                toast('Please select a Pending Material Inward.', 'error');
                return;
            }

            const rows = grnItemsTableBody ? grnItemsTableBody.querySelectorAll('.grn-verify-row') : [];
            const items = [];
            rows.forEach(r => {
                const orig = JSON.parse(r.dataset.item || '{}');
                const rcQty = r.querySelector('.row-rc-qty')?.value || orig.received_qty;
                const rem   = r.querySelector('.row-rem')?.value || '';
                items.push({
                    inward_item_id: orig.id,
                    item_code: orig.item_code,
                    item_name: orig.item_name,
                    item_category: orig.item_category,
                    mpn: orig.mpn,
                    lot_batch_no: orig.lot_batch_no,
                    reel_count: orig.reel_count,
                    challan_qty: orig.challan_qty,
                    received_qty: rcQty,
                    uom: orig.uom,
                    remarks: rem
                });
            });

            if (items.length === 0) {
                toast('No items loaded for GRN.', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveGrnBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Generating...'; }

            const fd = new FormData(grnForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_grn.php?action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message || 'GRN generated successfully!', 'success');
                        closeGrnDrawer();
                        setTimeout(() => location.reload(), 650);
                    } else {
                        toast(res.message || 'Failed to generate GRN.', 'error');
                    }
                })
                .catch(() => toast('Network error generating GRN.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Generate GRN'; }
                });
        });
    }

    // Table row actions
    if (grnTableBody) {
        grnTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const g = JSON.parse(tr.dataset.grn || '{}');

            if (e.target.closest('.btn-view')) {
                openViewDrawer(g.id);
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete GRN "${g.grn_no}" and reopen Inward "${g.inward_no}"?`)) {
                    const fd = new FormData();
                    fd.append('id', g.id);
                    fetch('viros_api/viros_grn.php?action=delete', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(res => {
                            if (res.status) {
                                toast(res.message, 'success');
                                setTimeout(() => location.reload(), 500);
                            } else {
                                toast(res.message || 'Delete failed.', 'error');
                            }
                        });
                }
            }
        });
    }

    // Filtering & Pagination
    function filterRows() {
        if (!grnTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(grnTableBody.querySelectorAll('tr:not(.empty-state-row)'));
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
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> GRNs`;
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

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = Array.from(grnTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['GRN No', 'GRN Date', 'Inward No', 'Customer', 'Challan No', 'PO Number', 'Reels', 'Verified Qty', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.grn || '{}');
            csv.push([
                d.grn_no, d.grn_date, d.inward_no, d.customer_name || d.customer_code,
                d.challan_no || '', d.po_number || '', d.total_reels, d.total_received_qty, d.grn_status
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_grns_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

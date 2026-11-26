/**
 * iEMS - Material Inward JS
 * File: viros_js/viros_inward.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const itemLib = window.VIROS_ITEM_LIBRARY || [];

    const inwDrawerOverlay = document.getElementById('inwDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewInwDrawerOverlay');
    const inwForm = document.getElementById('inwForm');
    const inwItemsTableBody = document.getElementById('inwItemsTableBody');
    const drawerTitle = document.getElementById('drawerTitle');

    const searchInput = document.getElementById('inwSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const inwTableBody = document.getElementById('inwTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentViewInw = null;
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

    function fetchNextInwardNo() {
        fetch('viros_api/viros_inward.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('inwardNo');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => {});
    }

    function renderInwItemRow(data = null) {
        if (!inwItemsTableBody) return;
        const row = document.createElement('tr');
        row.className = 'inw-item-row';
        const lineNo = inwItemsTableBody.querySelectorAll('.inw-item-row').length + 1;

        const code  = data?.item_code || '';
        const name  = data?.item_name || '';
        const cat   = data?.item_category || 'Component';
        const mpn   = data?.mpn || '';
        const lot   = data?.lot_batch_no || '';
        const chQty = data?.challan_qty !== undefined ? data.challan_qty : '100';
        const rcQty = data?.received_qty !== undefined ? data.received_qty : chQty;
        const uom   = data?.uom || 'Nos';

        let optionsHtml = `<option value="">-- Select Item --</option>`;
        let matched = false;
        itemLib.forEach(it => {
            const sel = (it.consumable_code === code) ? 'selected' : '';
            if (sel) matched = true;
            optionsHtml += `<option value="${escHtml(it.consumable_code)}" data-name="${escHtml(it.consumable_name)}" data-cat="${escHtml(it.category)}" data-uom="${escHtml(it.uom)}" ${sel}>${escHtml(it.consumable_name)} (${escHtml(it.consumable_code)})</option>`;
        });
        if (code && !matched) {
            optionsHtml += `<option value="${escHtml(code)}" data-name="${escHtml(name)}" data-cat="${escHtml(cat)}" data-uom="${escHtml(uom)}" selected>${escHtml(name || code)} (${escHtml(code)})</option>`;
        }

        row.innerHTML = `
            <td style="text-align: center; font-weight: 600; color: #64748b;" class="row-line-no">${lineNo}</td>
            <td>
                <select class="cust-form-select row-item-select" style="height: 26px; font-size: 10.5px;">
                    ${optionsHtml}
                </select>
                <input type="hidden" class="row-item-name" value="${escHtml(name)}">
                <input type="hidden" class="row-item-cat" value="${escHtml(cat)}">
            </td>
            <td><input type="text" class="cust-form-input row-mpn" value="${escHtml(mpn)}" placeholder="MPN" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-lot" value="${escHtml(lot)}" placeholder="LOT-001" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="number" step="0.0001" min="0" class="cust-form-input row-ch-qty" value="${escHtml(chQty)}" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="number" step="0.0001" min="0" class="cust-form-input row-rc-qty" value="${escHtml(rcQty)}" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-uom" value="${escHtml(uom)}" style="height: 26px; font-size: 10.5px; background: #f8fafc;" readonly></td>
            <td style="text-align: center;">
                <button type="button" class="btn-remove-inw-row" style="background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 14px;" title="Remove Row">&times;</button>
            </td>
        `;

        const itemSel = row.querySelector('.row-item-select');
        itemSel.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.value) {
                row.querySelector('.row-item-name').value = opt.dataset.name || opt.textContent;
                row.querySelector('.row-item-cat').value = opt.dataset.cat || 'Component';
                row.querySelector('.row-uom').value = opt.dataset.uom || 'Nos';
            }
        });

        row.querySelector('.btn-remove-inw-row').addEventListener('click', function () {
            row.remove();
            inwItemsTableBody.querySelectorAll('.inw-item-row').forEach((r, idx) => {
                const n = r.querySelector('.row-line-no');
                if (n) n.textContent = idx + 1;
            });
        });

        inwItemsTableBody.appendChild(row);
        if (window.VirosDropdown) {
            row.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
        }
    }

    function openInwDrawer(mode = 'add', id = 0) {
        if (!inwDrawerOverlay) return;
        inwDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const noEl = document.getElementById('inwardNo');
        const idEl = document.getElementById('inwardId');

        if (mode === 'edit' && id > 0) {
            if (drawerTitle) drawerTitle.textContent = 'Edit Material Inward';
            if (idEl) idEl.value = id;
            if (noEl) noEl.dataset.manual = '1';

            fetch(`viros_api/viros_inward.php?action=get&id=${id}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status || !res.data) {
                        toast(res.message || 'Failed to load inward.', 'error');
                        return;
                    }
                    const d = res.data;
                    document.getElementById('inwardNo').value = d.inward_no || '';
                    document.getElementById('inwDate').value = d.inward_date_str || '';
                    document.getElementById('inwCustomerCode').value = d.customer_code || '';
                    document.getElementById('inwPoId').value = d.po_id || '';
                    document.getElementById('inwChallanNo').value = d.challan_no || '';
                    document.getElementById('inwChallanDate').value = d.challan_date_str || '';
                    document.getElementById('inwVehicleNo').value = d.vehicle_no || '';
                    document.getElementById('inwTransporter').value = d.transporter || '';
                    document.getElementById('inwRemarks').value = d.remarks || '';
                    if (window.VirosDropdown && inwForm) window.VirosDropdown.sync(inwForm);

                    if (inwItemsTableBody) inwItemsTableBody.innerHTML = '';
                    if (d.items && d.items.length > 0) {
                        d.items.forEach(it => renderInwItemRow(it));
                    } else {
                        renderInwItemRow();
                    }
                });
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Material Inward';
            if (idEl) idEl.value = '';
            if (noEl) delete noEl.dataset.manual;
            if (inwForm) {
                inwForm.reset();
                const today = new Date().toISOString().slice(0, 10);
                document.getElementById('inwDate').value = today;
                document.getElementById('inwChallanDate').value = today;
                if (window.VirosDropdown) window.VirosDropdown.sync(inwForm);
            }
            if (inwItemsTableBody) {
                inwItemsTableBody.innerHTML = '';
                renderInwItemRow();
            }
            fetchNextInwardNo();
        }
    }

    function closeInwDrawer() {
        if (inwDrawerOverlay) inwDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(id) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_inward.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load details.', 'error');
                    return;
                }
                const d = res.data;
                currentViewInw = d;

                const st = (d.inward_status || 'pending_iqc').toLowerCase();
                const isEditable = (st === 'pending_iqc' || st === 'received');
                document.getElementById('prevInwNo').textContent = d.inward_no;
                document.getElementById('prevInwStatus').innerHTML = st === 'grn_generated'
                    ? '<span class="cust-badge badge-active"><span class="cust-badge-dot"></span> GRN Generated</span>'
                    : (st === 'partial_grn'
                        ? '<span class="cust-badge badge-on-hold"><span class="cust-badge-dot"></span> Partial GRN</span>'
                        : (st === 'iqc_completed'
                            ? '<span class="cust-badge badge-active"><span class="cust-badge-dot"></span> IQC Done (Ready for GRN)</span>'
                            : (st === 'iqc_failed'
                                ? '<span class="cust-badge badge-inactive"><span class="cust-badge-dot"></span> IQC Failed</span>'
                                : '<span class="cust-badge badge-on-hold"><span class="cust-badge-dot"></span> Pending IQC</span>')));

                const prevIqcEl = document.getElementById('prevIqcInfo');
                if (prevIqcEl) {
                    if (d.iqc_no) {
                        const iqcDec = (d.iqc_decision || 'pass').toLowerCase();
                        const iqcCls = iqcDec === 'pass' ? 'badge-active' : (iqcDec === 'fail' ? 'badge-inactive' : 'badge-on-hold');
                        prevIqcEl.innerHTML = `<span style="font-family:monospace;font-weight:700;">${escHtml(d.iqc_no)}</span> <span class="cust-badge ${iqcCls}" style="margin-left:4px;"><span class="cust-badge-dot"></span> ${iqcDec.toUpperCase()}</span>`;
                    } else {
                        prevIqcEl.innerHTML = '<span style="color:#94a3b8;">Pending IQC</span>';
                    }
                }

                const lockStr = parseInt(d.inventory_locked) === 1 ? ' (Inventory Locked)' : ' (Shared)';
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})${lockStr}`;
                document.getElementById('prevChallan').textContent = `${d.challan_no} (${d.challan_date_str || '-'})`;
                document.getElementById('prevPoNum').textContent = d.po_number || '-';
                document.getElementById('prevTransport').textContent = [d.vehicle_no, d.transporter].filter(Boolean).join(' / ') || '-';
                document.getElementById('prevInwDate').textContent = d.inward_date_str || '-';
                document.getElementById('prevRemarks').textContent = d.remarks || '-';

                const editBtn = document.getElementById('editFromViewBtn');
                if (editBtn) editBtn.style.display = isEditable ? 'inline-flex' : 'none';

                const items = d.items || [];
                document.getElementById('prevLinesCount').textContent = items.length;
                const tbody = document.getElementById('prevLinesTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">No items.</td></tr>';
                } else {
                    tbody.innerHTML = items.map(it => {
                        let iqcHtml = '<span style="color:#94a3b8;">-</span>';
                        if (it.iqc_decision) {
                            const dec = it.iqc_decision.toLowerCase();
                            const cls = dec === 'pass' ? 'badge-active' : (dec === 'fail' ? 'badge-inactive' : 'badge-on-hold');
                            const acc = parseFloat(it.iqc_accepted_qty || 0);
                            const rej = parseFloat(it.iqc_rejected_qty || 0);
                            iqcHtml = `
                                <span class="cust-badge ${cls}" style="padding:0 5px;font-size:9.5px;"><span class="cust-badge-dot"></span> ${dec.toUpperCase()}</span>
                                <div style="font-size:9.5px;margin-top:2px;">
                                    <span style="color:#16a34a;font-weight:600;">Acc: ${acc}</span> |
                                    <span style="color:${rej > 0 ? '#dc2626' : '#64748b'};font-weight:600;">Rej: ${rej}</span>
                                </div>
                                ${it.iqc_rejection_reason ? `<div style="font-size:9.5px;color:#dc2626;">${escHtml(it.iqc_rejection_reason)}</div>` : ''}
                            `;
                        }
                        return `
                        <tr>
                            <td>${it.line_no}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} (${escHtml(it.item_category)})</div>
                            </td>
                            <td>${escHtml(it.lot_batch_no || '-')}</td>
                            <td>${parseFloat(it.challan_qty || 0)} ${escHtml(it.uom)}</td>
                            <td><strong>${parseFloat(it.received_qty || 0)}</strong> ${escHtml(it.uom)}</td>
                            <td>${iqcHtml}</td>
                        </tr>
                    `;
                    }).join('');
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading inward.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Event Listeners
    document.getElementById('addInwBtn')?.addEventListener('click', () => openInwDrawer('add'));
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeInwDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeInwDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('addInwRowBtn')?.addEventListener('click', () => renderInwItemRow());
    inwDrawerOverlay?.addEventListener('click', e => { if (e.target === inwDrawerOverlay) closeInwDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeInwDrawer(); closeViewDrawer(); } });

    document.getElementById('inwardNo')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    // CSV Manifest Import
    const csvInput = document.getElementById('inwCsvInput');
    if (csvInput) {
        csvInput.addEventListener('change', function () {
            if (!this.files.length) return;
            const fd = new FormData();
            fd.append('csv_file', this.files[0]);
            fetch('viros_api/viros_inward.php?action=parse_csv', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status && res.items) {
                        if (inwItemsTableBody) inwItemsTableBody.innerHTML = '';
                        res.items.forEach(it => renderInwItemRow(it));
                        toast(`Loaded ${res.count} items from manifest CSV.`, 'success');
                    } else {
                        toast(res.message || 'CSV parse failed.', 'error');
                    }
                })
                .catch(() => toast('Error uploading CSV.', 'error'))
                .finally(() => { csvInput.value = ''; });
        });
    }

    // Save Material Inward
    if (inwForm) {
        inwForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const cust = document.getElementById('inwCustomerCode').value;
            if (!cust) { toast('Please select a Customer.', 'error'); return; }

            const rows = inwItemsTableBody ? inwItemsTableBody.querySelectorAll('.inw-item-row') : [];
            const items = [];
            rows.forEach(r => {
                const code  = r.querySelector('.row-item-select')?.value || '';
                const name  = r.querySelector('.row-item-name')?.value || '';
                const cat   = r.querySelector('.row-item-cat')?.value || 'Component';
                const mpn   = r.querySelector('.row-mpn')?.value || '';
                const lot   = r.querySelector('.row-lot')?.value || '';
                const chQty = r.querySelector('.row-ch-qty')?.value || '0';
                const rcQty = r.querySelector('.row-rc-qty')?.value || chQty;
                const uom   = r.querySelector('.row-uom')?.value || 'Nos';
                if (code || name) {
                    items.push({
                        item_code: code, item_name: name || code, item_category: cat,
                        mpn, lot_batch_no: lot, reel_count: 1,
                        challan_qty: chQty, received_qty: rcQty, uom, expiry_date: ''
                    });
                }
            });

            if (items.length === 0) {
                toast('Please add at least one valid inward item.', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveInwBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

            const fd = new FormData(inwForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_inward.php?action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message || 'Material Inward saved!', 'success');
                        closeInwDrawer();
                        setTimeout(() => location.reload(), 600);
                    } else {
                        toast(res.message || 'Failed to save inward.', 'error');
                    }
                })
                .catch(() => toast('Network error saving inward.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Material Inward'; }
                });
        });
    }

    // Table actions
    if (inwTableBody) {
        inwTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const inw = JSON.parse(tr.dataset.inward || '{}');

            if (e.target.closest('.btn-view')) {
                openViewDrawer(inw.id);
            } else if (e.target.closest('.btn-edit')) {
                openInwDrawer('edit', inw.id);
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete Material Inward "${inw.inward_no}"?`)) {
                    const fd = new FormData();
                    fd.append('id', inw.id);
                    fetch('viros_api/viros_inward.php?action=delete', { method: 'POST', body: fd })
                        .then(r => r.json())
                        .then(res => {
                            if (res.status) {
                                toast(res.message, 'success');
                                tr.remove();
                            } else {
                                toast(res.message || 'Delete failed.', 'error');
                            }
                        });
                }
            }
        });
    }

    document.getElementById('editFromViewBtn')?.addEventListener('click', () => {
        if (currentViewInw) {
            closeViewDrawer();
            setTimeout(() => openInwDrawer('edit', currentViewInw.id), 150);
        }
    });

    // Filtering & Pagination
    function filterRows() {
        if (!inwTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(inwTableBody.querySelectorAll('tr:not(.empty-state-row)'));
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
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> Inwards`;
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
        const rows = Array.from(inwTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['Inward No', 'Inward Date', 'Customer', 'Challan No', 'Challan Date', 'Linked PO', 'Total Qty', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.inward || '{}');
            csv.push([
                d.inward_no, d.inward_date, d.customer_name || d.customer_code,
                d.challan_no, d.challan_date, d.po_number || '', d.total_received_qty, d.inward_status
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_material_inward_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

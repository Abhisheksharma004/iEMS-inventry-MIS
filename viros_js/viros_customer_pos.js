/**
 * iEMS - Customer PO Management JS
 * File: viros_js/viros_customer_pos.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const partsLib = window.VIROS_PARTS_LIBRARY || [];
    const bomsLib  = window.VIROS_BOMS_LIBRARY || [];

    const poDrawerOverlay = document.getElementById('poDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewPoDrawerOverlay');
    const poForm = document.getElementById('poForm');
    const poItemsTableBody = document.getElementById('poItemsTableBody');
    const drawerTitle = document.getElementById('drawerTitle');

    const searchInput = document.getElementById('poSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const poTableBody = document.getElementById('poTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentViewPo = null;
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

    function fetchNextPoNumber() {
        fetch('viros_api/viros_customer_pos.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('poNumber');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => {});
    }

    function buildBomOptions(partId, selectedBomId = '') {
        let html = `<option value="">-- Optional / Latest BOM --</option>`;
        const filtered = bomsLib.filter(b => String(b.part_id) === String(partId));
        filtered.forEach(b => {
            const sel = String(b.id) === String(selectedBomId) ? 'selected' : '';
            const qcTag = b.qc_status === 'approved' ? 'QC Approved' : b.qc_status;
            html += `<option value="${b.id}" ${sel}>${escHtml(b.bom_code)} (${escHtml(b.ecn_version)} - ${escHtml(qcTag)})</option>`;
        });
        return html;
    }

    function renderPoItemRow(data = null) {
        if (!poItemsTableBody) return;
        const row = document.createElement('tr');
        row.className = 'po-item-row';
        const lineNo = poItemsTableBody.querySelectorAll('.po-item-row').length + 1;

        const custCode = document.getElementById('poCustomerCode')?.value || '';
        const partId   = data?.part_id || '';
        const bomId    = data?.bom_id || '';
        const qty      = data?.order_qty || '100';
        const sched    = data?.schedule_date_str || data?.schedule_date || '';
        const rem      = data?.line_remarks || '';

        let partOptions = `<option value="">-- Select Part --</option>`;
        const sortedParts = [...partsLib].sort((a, b) => {
            const aMatch = custCode && a.customer_code === custCode ? 0 : 1;
            const bMatch = custCode && b.customer_code === custCode ? 0 : 1;
            return aMatch - bMatch;
        });
        sortedParts.forEach(p => {
            const sel = String(p.id) === String(partId) ? 'selected' : '';
            const mbTxt = p.motherboard_name ? ` [${p.motherboard_name}]` : '';
            partOptions += `<option value="${p.id}" ${sel}>${escHtml(p.part_number)}${escHtml(mbTxt)} (${escHtml(p.customer_code)})</option>`;
        });

        const bomOptions = buildBomOptions(partId, bomId);

        row.innerHTML = `
            <td style="text-align: center; font-weight: 600; color: #64748b;" class="row-line-no">${lineNo}</td>
            <td>
                <select class="cust-form-select row-part-select" style="height: 26px; font-size: 10.5px;">
                    ${partOptions}
                </select>
            </td>
            <td>
                <select class="cust-form-select row-bom-select" style="height: 26px; font-size: 10.5px;">
                    ${bomOptions}
                </select>
            </td>
            <td><input type="number" min="1" step="1" class="cust-form-input row-qty" value="${escHtml(qty)}" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="date" class="cust-form-input row-sched" value="${escHtml(sched)}" style="height: 26px; font-size: 10.5px;"></td>
            <td style="text-align: center;">
                <button type="button" class="btn-remove-po-row" style="background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 14px;" title="Remove Line">&times;</button>
            </td>
        `;

        const partSel = row.querySelector('.row-part-select');
        const bomSel  = row.querySelector('.row-bom-select');

        partSel.addEventListener('change', function () {
            const pid = this.value;
            // Auto-select first approved BOM if available
            const approved = bomsLib.find(b => String(b.part_id) === String(pid) && b.qc_status === 'approved');
            bomSel.innerHTML = buildBomOptions(pid, approved ? approved.id : '');
            if (window.VirosDropdown) window.VirosDropdown.refresh(bomSel);
        });

        row.querySelector('.btn-remove-po-row').addEventListener('click', function () {
            row.remove();
            poItemsTableBody.querySelectorAll('.po-item-row').forEach((r, idx) => {
                const n = r.querySelector('.row-line-no');
                if (n) n.textContent = idx + 1;
            });
        });

        poItemsTableBody.appendChild(row);
        if (window.VirosDropdown) {
            row.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
        }
    }

    function openPoDrawer(mode = 'add', poId = 0) {
        if (!poDrawerOverlay) return;
        poDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const numEl = document.getElementById('poNumber');
        const idEl  = document.getElementById('poId');

        if (mode === 'edit' && poId > 0) {
            if (drawerTitle) drawerTitle.textContent = 'Edit Customer PO';
            if (idEl) idEl.value = poId;
            if (numEl) numEl.dataset.manual = '1';

            fetch(`viros_api/viros_customer_pos.php?action=get&id=${poId}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status || !res.data) {
                        toast(res.message || 'Failed to load PO.', 'error');
                        return;
                    }
                    const d = res.data;
                    document.getElementById('poNumber').value = d.po_number || '';
                    document.getElementById('poCustomerCode').value = d.customer_code || '';
                    document.getElementById('poDate').value = d.po_date_str || '';
                    document.getElementById('poDueDate').value = d.delivery_due_date_str || '';
                    document.getElementById('poPriority').value = d.priority || 'Normal';
                    document.getElementById('poStatus').value = d.po_status || 'open';
                    document.getElementById('poRemarks').value = d.remarks || '';
                    if (window.VirosDropdown && poForm) window.VirosDropdown.sync(poForm);

                    if (poItemsTableBody) poItemsTableBody.innerHTML = '';
                    if (d.items && d.items.length > 0) {
                        d.items.forEach(it => renderPoItemRow(it));
                    } else {
                        renderPoItemRow();
                    }
                });
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Customer PO';
            if (idEl) idEl.value = '';
            if (numEl) delete numEl.dataset.manual;
            if (poForm) {
                poForm.reset();
                document.getElementById('poDate').value = new Date().toISOString().slice(0, 10);
                if (window.VirosDropdown) window.VirosDropdown.sync(poForm);
            }
            if (poItemsTableBody) {
                poItemsTableBody.innerHTML = '';
                renderPoItemRow();
            }
            fetchNextPoNumber();
        }
    }

    function closePoDrawer() {
        if (poDrawerOverlay) poDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(poId) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_customer_pos.php?action=get&id=${poId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load PO details.', 'error');
                    return;
                }
                const d = res.data;
                currentViewPo = d;

                document.getElementById('prevPoNum').textContent = d.po_number;
                document.getElementById('prevPoStatus').textContent = (d.po_status || 'open').replace('_', ' ').toUpperCase();
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('prevPoDate').textContent = d.po_date_str || '-';
                document.getElementById('prevDueDate').textContent = d.delivery_due_date_str || '-';
                document.getElementById('prevPriority').textContent = d.priority || 'Normal';
                document.getElementById('prevCreatedBy').textContent = d.created_by || '-';
                document.getElementById('prevRemarks').textContent = d.remarks || '-';

                const items = d.items || [];
                document.getElementById('prevLinesCount').textContent = items.length;
                const tbody = document.getElementById('prevLinesTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">No line items.</td></tr>';
                } else {
                    tbody.innerHTML = items.map(it => `
                        <tr>
                            <td>${it.line_no}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.part_number)}</div>
                                <div style="font-size:10px;color:#64748b;">${escHtml(it.part_name || '')}</div>
                            </td>
                            <td>${it.bom_code ? `<span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.bom_code)} (${escHtml(it.ecn_version)})</span>` : '-'}</td>
                            <td><strong>${parseInt(it.order_qty || 0).toLocaleString()}</strong></td>
                            <td>${parseInt(it.produced_qty || 0).toLocaleString()}</td>
                            <td>${parseInt(it.dispatched_qty || 0).toLocaleString()}</td>
                            <td>${it.schedule_date_str || '-'}</td>
                        </tr>
                    `).join('');
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading PO.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Event Listeners
    document.getElementById('addPoBtn')?.addEventListener('click', () => openPoDrawer('add'));
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closePoDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closePoDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('addPoRowBtn')?.addEventListener('click', () => renderPoItemRow());
    poDrawerOverlay?.addEventListener('click', e => { if (e.target === poDrawerOverlay) closePoDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closePoDrawer(); closeViewDrawer(); } });

    document.getElementById('poNumber')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    // Save PO
    if (poForm) {
        poForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const cust = document.getElementById('poCustomerCode').value;
            if (!cust) {
                toast('Please select a Customer.', 'error');
                return;
            }

            const rows = poItemsTableBody ? poItemsTableBody.querySelectorAll('.po-item-row') : [];
            const items = [];
            rows.forEach(r => {
                const partId = r.querySelector('.row-part-select')?.value || '';
                const bomId  = r.querySelector('.row-bom-select')?.value || '';
                const qty    = r.querySelector('.row-qty')?.value || '0';
                const sched  = r.querySelector('.row-sched')?.value || '';
                if (partId && parseInt(qty) > 0) {
                    items.push({ part_id: partId, bom_id: bomId, order_qty: qty, schedule_date: sched, line_remarks: '' });
                }
            });

            if (items.length === 0) {
                toast('Please add at least one Part with quantity > 0.', 'error');
                return;
            }

            const saveBtn = document.getElementById('savePoBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

            const fd = new FormData(poForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_customer_pos.php?action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message || 'Customer PO saved!', 'success');
                        closePoDrawer();
                        setTimeout(() => location.reload(), 600);
                    } else {
                        toast(res.message || 'Error saving Customer PO.', 'error');
                    }
                })
                .catch(() => toast('Network error saving PO.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Customer PO'; }
                });
        });
    }

    // Table actions
    if (poTableBody) {
        poTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const po = JSON.parse(tr.dataset.po || '{}');

            if (e.target.closest('.btn-upgrade-po-ecn')) {
                if (!confirm(`Upgrade PO "${po.po_number}" to latest Approved BOM ECN revision?`)) return;
                const fd = new FormData();
                fd.append('po_id', po.id);
                fetch('viros_api/viros_bom.php?action=upgrade_open_pos', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status) {
                            toast(res.message, 'success');
                            setTimeout(() => location.reload(), 650);
                        } else {
                            toast(res.message || 'Upgrade failed.', 'error');
                        }
                    })
                    .catch(() => toast('Network error upgrading PO.', 'error'));
            } else if (e.target.closest('.btn-view')) {
                openViewDrawer(po.id);
            } else if (e.target.closest('.btn-edit')) {
                openPoDrawer('edit', po.id);
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete Customer PO "${po.po_number}"?`)) {
                    const fd = new FormData();
                    fd.append('id', po.id);
                    fetch('viros_api/viros_customer_pos.php?action=delete', { method: 'POST', body: fd })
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
        if (currentViewPo) {
            closeViewDrawer();
            setTimeout(() => openPoDrawer('edit', currentViewPo.id), 150);
        }
    });

    // Filtering & Pagination
    function filterRows() {
        if (!poTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(poTableBody.querySelectorAll('tr:not(.empty-state-row)'));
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
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> POs`;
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
        const rows = Array.from(poTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['PO Number', 'Customer', 'PO Date', 'Due Date', 'Priority', 'Order Qty', 'Produced Qty', 'Dispatched Qty', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.po || '{}');
            csv.push([
                d.po_number, d.customer_name || d.customer_code, d.po_date, d.delivery_due_date || '',
                d.priority, d.total_order_qty, d.total_produced_qty, d.total_dispatched_qty, d.po_status
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_customer_pos_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    // Import Customer POs Drawer
    const importDrawerOverlay   = document.getElementById('importDrawerOverlay');
    const openImportBtn         = document.getElementById('openImportBtn');
    const closeImportDrawerBtn  = document.getElementById('closeImportDrawerBtn');
    const cancelImportDrawerBtn = document.getElementById('cancelImportDrawerBtn');
    const submitImportDrawerBtn = document.getElementById('submitImportDrawerBtn');
    const importDropzone        = document.getElementById('importDropzone');
    const importFileInput       = document.getElementById('poImportFileInput');
    const importFileNameText    = document.getElementById('importFileNameText');
    const importStatusBox       = document.getElementById('importStatusBox');

    function openImportDrawer() {
        if (!importDrawerOverlay) return;
        importDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (importStatusBox) {
            importStatusBox.style.display = 'none';
            importStatusBox.textContent = '';
        }
        if (importFileNameText) {
            importFileNameText.textContent = 'Click or Drag CSV file here to upload';
        }
        if (importFileInput) importFileInput.value = '';
    }

    function closeImportDrawer() {
        if (!importDrawerOverlay) return;
        importDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    openImportBtn?.addEventListener('click', openImportDrawer);
    closeImportDrawerBtn?.addEventListener('click', closeImportDrawer);
    cancelImportDrawerBtn?.addEventListener('click', closeImportDrawer);
    importDrawerOverlay?.addEventListener('click', (e) => {
        if (e.target === importDrawerOverlay) closeImportDrawer();
    });

    function handleImportFileSelect(file) {
        if (!file || !importFileNameText) return;
        importFileNameText.textContent = `Selected: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
    }

    if (importDropzone && importFileInput) {
        importDropzone.addEventListener('click', () => importFileInput.click());
        importDropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            importDropzone.style.borderColor = '#0f172a';
            importDropzone.style.background = '#f1f5f9';
        });
        importDropzone.addEventListener('dragleave', () => {
            importDropzone.style.borderColor = '#cbd5e1';
            importDropzone.style.background = '';
        });
        importDropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            importDropzone.style.borderColor = '#cbd5e1';
            importDropzone.style.background = '';
            if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                importFileInput.files = e.dataTransfer.files;
                handleImportFileSelect(e.dataTransfer.files[0]);
            }
        });
        importFileInput.addEventListener('change', function () {
            if (this.files && this.files.length > 0) handleImportFileSelect(this.files[0]);
        });
    }

    submitImportDrawerBtn?.addEventListener('click', function () {
        if (!importFileInput || !importFileInput.files || importFileInput.files.length === 0) {
            toast('Please select a CSV file first.', 'error');
            return;
        }
        const fd = new FormData();
        fd.append('csv_file', importFileInput.files[0]);

        submitImportDrawerBtn.disabled = true;
        submitImportDrawerBtn.innerHTML = 'Importing...';

        if (importStatusBox) {
            importStatusBox.style.display = 'block';
            importStatusBox.style.background = '#f8fafc';
            importStatusBox.style.color = '#334155';
            importStatusBox.style.border = '1px solid #e2e8f0';
            importStatusBox.innerHTML = 'Uploading and processing CSV rows...';
        }

        fetch('viros_api/viros_customer_pos.php?action=import', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    if (importStatusBox) {
                        importStatusBox.style.background = '#ecfdf5';
                        importStatusBox.style.color = '#065f46';
                        importStatusBox.style.border = '1px solid #a7f3d0';
                        const errNote = res.errors && res.errors.length ? `<br><small>${res.errors.join('<br>')}</small>` : '';
                        importStatusBox.innerHTML = `<strong>Import Successful!</strong><br>${res.imported} PO(s) created, ${res.updated} updated, ${res.skipped} skipped.${errNote}`;
                    }
                    toast(res.message || 'Import completed!', 'success');
                    setTimeout(() => location.reload(), 1200);
                } else {
                    if (importStatusBox) {
                        importStatusBox.style.background = '#fef2f2';
                        importStatusBox.style.color = '#991b1b';
                        importStatusBox.style.border = '1px solid #fecaca';
                        importStatusBox.innerHTML = `<strong>Import Failed:</strong> ${res.message || 'Unknown error'}`;
                    }
                    toast(res.message || 'Import error.', 'error');
                }
            })
            .catch(() => {
                if (importStatusBox) {
                    importStatusBox.style.background = '#fef2f2';
                    importStatusBox.style.color = '#991b1b';
                    importStatusBox.style.border = '1px solid #fecaca';
                    importStatusBox.innerHTML = 'Network or server error while importing file.';
                }
                toast('Network error during import.', 'error');
            })
            .finally(() => {
                submitImportDrawerBtn.disabled = false;
                submitImportDrawerBtn.innerHTML = 'Upload &amp; Import';
            });
    });

    filterRows();
});

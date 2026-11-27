/**
 * iEMS - Customer BOM & ECN Management JS
 * File: viros_js/viros_bom.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const itemLib = window.VIROS_ITEM_LIBRARY || [];

    const bomDrawerOverlay = document.getElementById('bomDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewBomDrawerOverlay');
    const bomForm = document.getElementById('bomForm');
    const bomItemsTableBody = document.getElementById('bomItemsTableBody');
    const drawerTitle = document.getElementById('drawerTitle');

    const searchInput = document.getElementById('bomSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const qcFilter = document.getElementById('qcFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const bomTableBody = document.getElementById('bomTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentViewBom = null;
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

    function fetchNextBomCode() {
        fetch('viros_api/viros_bom.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('bomCode');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => {});
    }

    function renderBomItemRow(data = null) {
        if (!bomItemsTableBody) return;
        const row = document.createElement('tr');
        row.className = 'bom-item-row';
        const lineNo = bomItemsTableBody.querySelectorAll('.bom-item-row').length + 1;

        const code = data?.item_code || '';
        const name = data?.item_name || '';
        const cat  = data?.item_category || 'Component';
        const mpn  = data?.mpn || '';
        const desig = data?.designators || '';
        const qty  = data?.qty_per_pcb !== undefined ? data.qty_per_pcb : '1';
        const uom  = data?.uom || 'Nos';
        const side = data?.mount_side || 'TOP';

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
            <td><input type="text" class="cust-form-input row-mpn" value="${escHtml(mpn)}" placeholder="e.g. 10K 0603" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-desig" value="${escHtml(desig)}" placeholder="R1, R2, R5" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="number" step="0.0001" min="0.0001" class="cust-form-input row-qty" value="${escHtml(qty)}" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-uom" value="${escHtml(uom)}" style="height: 26px; font-size: 10.5px; background: #f8fafc;" readonly></td>
            <td>
                <select class="cust-form-select row-side" style="height: 26px; font-size: 10.5px;">
                    <option value="TOP" ${side === 'TOP' ? 'selected' : ''}>TOP</option>
                    <option value="BOTTOM" ${side === 'BOTTOM' ? 'selected' : ''}>BOTTOM</option>
                    <option value="BOTH" ${side === 'BOTH' ? 'selected' : ''}>BOTH</option>
                    <option value="MI / THT" ${side === 'MI / THT' ? 'selected' : ''}>MI / THT</option>
                </select>
            </td>
            <td style="text-align: center;">
                <button type="button" class="btn-remove-bom-row" style="background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 14px;" title="Remove Row">&times;</button>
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

        row.querySelector('.btn-remove-bom-row').addEventListener('click', function () {
            row.remove();
            renumberBomRows();
        });

        bomItemsTableBody.appendChild(row);
        if (window.VirosDropdown) {
            row.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
        }
    }

    function renumberBomRows() {
        if (!bomItemsTableBody) return;
        bomItemsTableBody.querySelectorAll('.bom-item-row').forEach((r, idx) => {
            const num = r.querySelector('.row-line-no');
            if (num) num.textContent = idx + 1;
        });
    }

    function openBomDrawer(mode = 'add', bomId = 0) {
        if (!bomDrawerOverlay) return;
        bomDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const codeEl = document.getElementById('bomCode');
        const idEl   = document.getElementById('bomId');

        if (mode === 'edit' && bomId > 0) {
            if (drawerTitle) drawerTitle.textContent = 'Edit Customer BOM';
            if (idEl) idEl.value = bomId;
            if (codeEl) codeEl.dataset.manual = '1';

            fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status || !res.data) {
                        toast(res.message || 'Failed to load BOM.', 'error');
                        return;
                    }
                    const d = res.data;
                    document.getElementById('bomCode').value = d.bom_code || '';
                    document.getElementById('bomEcnVersion').value = d.ecn_version || 'R01';
                    document.getElementById('bomPartId').value = d.part_id || '';
                    document.getElementById('bomStatus').value = d.status || 'active';
                    document.getElementById('bomEcnReason').value = d.ecn_reason || '';
                    document.getElementById('bomRemarks').value = d.remarks || '';
                    if (window.VirosDropdown && bomForm) window.VirosDropdown.sync(bomForm);

                    if (bomItemsTableBody) bomItemsTableBody.innerHTML = '';
                    if (d.items && d.items.length > 0) {
                        d.items.forEach(it => renderBomItemRow(it));
                    } else {
                        renderBomItemRow();
                    }
                });
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Customer BOM';
            if (idEl) idEl.value = '';
            if (codeEl) delete codeEl.dataset.manual;
            if (bomForm) {
                bomForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(bomForm);
            }
            if (bomItemsTableBody) {
                bomItemsTableBody.innerHTML = '';
                renderBomItemRow();
            }
            fetchNextBomCode();
        }
    }

    function closeBomDrawer() {
        if (bomDrawerOverlay) bomDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(bomId) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Unable to load BOM details.', 'error');
                    return;
                }
                const d = res.data;
                currentViewBom = d;

                const isLocked = parseInt(d.is_locked) === 1;
                const qc = (d.qc_status || 'pending').toLowerCase();

                document.getElementById('prevPartTitle').textContent = `${d.part_number} — ${d.part_name || ''}`;
                document.getElementById('prevBomCode').textContent = d.bom_code;
                document.getElementById('prevEcnVer').textContent = d.ecn_version;

                const qcBadge = document.getElementById('prevQcBadge');
                qcBadge.className = 'cust-badge ' + (qc === 'approved' ? 'badge-active' : (qc === 'rejected' ? 'badge-inactive' : 'badge-on-hold'));
                qcBadge.innerHTML = `<span class="cust-badge-dot"></span> ${qc === 'approved' ? 'QC Approved' : (qc === 'rejected' ? 'QC Rejected' : 'Pending QC')}`;

                document.getElementById('prevLockBadge').innerHTML = isLocked ? '&#128274; Locked' : '&#128275; Unlocked';
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('prevEcnReason').textContent = d.ecn_reason || '-';
                document.getElementById('prevApprovedBy').textContent = d.approved_by || '-';
                document.getElementById('prevApprovedAt').textContent = d.approved_at_str || '-';

                // Action buttons visibility (QC Approval moved to dedicated bom_qc.php)
                const btnNewEcn  = document.getElementById('btnNewEcn');
                const btnEdit    = document.getElementById('editFromViewBtn');
                const qcInfoText = document.getElementById('qcInfoText');

                if (isLocked) {
                    if (btnEdit) btnEdit.style.display = 'none';
                    if (btnNewEcn) btnNewEcn.style.display = 'inline-flex';
                    if (qcInfoText) qcInfoText.textContent = 'This BOM is QC Approved & Locked. Create a New ECN Revision to modify it.';
                } else {
                    if (btnEdit) btnEdit.style.display = 'inline-flex';
                    if (btnNewEcn) btnNewEcn.style.display = 'none';
                    if (qcInfoText) qcInfoText.innerHTML = 'Pending Quality Team approval. Quality team can review &amp; lock this BOM in <a href="bom_qc.php" style="color:#1e40af;font-weight:600;">BOM QC Approval</a>.';
                }

                // Line items
                const items = d.items || [];
                document.getElementById('prevItemsCount').textContent = items.length;
                const tbody = document.getElementById('prevItemsTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">No line items.</td></tr>';
                } else {
                    tbody.innerHTML = items.map(it => `
                        <tr>
                            <td>${it.line_no}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${it.item_name}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${it.item_code} (${it.item_category})</div>
                            </td>
                            <td>${it.mpn || '-'}</td>
                            <td style="max-width:160px;word-break:break-word;">${it.designators || '-'}</td>
                            <td><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(it.uom)}</td>
                            <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.mount_side)}</span></td>
                        </tr>
                    `).join('');
                }

                // ECN Diff vs previous revision
                const diffBox = document.getElementById('prevEcnDiffBox');
                if (diffBox) {
                    const diff = d.ecn_diff;
                    if (diff && Array.isArray(diff.changes)) {
                        const rowsHtml = diff.changes.length === 0
                            ? '<div style="color:#64748b;font-size:11px;">No component/quantity differences vs ' + escHtml(diff.prev_bom_code) + ' (' + escHtml(diff.prev_ecn_version) + ').</div>'
                            : diff.changes.map(ch => {
                                if (ch.type === 'added') {
                                    return `<div style="padding:3px 0;font-size:11px;color:#166534;"><strong>+ ADDED:</strong> ${escHtml(ch.item_name)} (<code>${escHtml(ch.item_code)}</code>) &mdash; ${ch.new_qty} ${escHtml(ch.uom)}</div>`;
                                } else if (ch.type === 'removed') {
                                    return `<div style="padding:3px 0;font-size:11px;color:#b91c1c;"><strong>- REMOVED:</strong> ${escHtml(ch.item_name)} (<code>${escHtml(ch.item_code)}</code>) &mdash; was ${ch.old_qty} ${escHtml(ch.uom)}</div>`;
                                }
                                return `<div style="padding:3px 0;font-size:11px;color:#b45309;"><strong>~ QTY CHANGED:</strong> ${escHtml(ch.item_name)} (<code>${escHtml(ch.item_code)}</code>) &mdash; ${ch.old_qty} &rarr; <strong>${ch.new_qty}</strong> ${escHtml(ch.uom)}</div>`;
                            }).join('');
                        diffBox.innerHTML = `<div class="cust-view-block-header">ECN Changes vs ${escHtml(diff.prev_bom_code)} (${escHtml(diff.prev_ecn_version)})</div><div style="background:#fffbeb;border:1px solid #fde68a;border-radius:4px;padding:8px 10px;">${rowsHtml}</div>`;
                        diffBox.style.display = 'block';
                    } else {
                        diffBox.style.display = 'none';
                        diffBox.innerHTML = '';
                    }
                }

                // ECN Logs
                const logs = d.ecn_logs || [];
                const logBox = document.getElementById('prevEcnLogs');
                if (logs.length === 0) {
                    logBox.innerHTML = '<div style="color:#94a3b8;">No audit history recorded.</div>';
                } else {
                    logBox.innerHTML = logs.map(l => `
                        <div style="padding: 5px 0; border-bottom: 1px dashed #e2e8f0; display: flex; justify-content: space-between; gap: 8px;">
                            <div>
                                <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:9.5px;padding:1px 5px;">${escHtml(l.action_type)}</span>
                                <strong>${l.ecn_version}</strong> — ${l.change_summary || ''}
                            </div>
                            <div style="white-space:nowrap; font-size:10px; color:#94a3b8;">${l.action_by} &bull; ${l.created_at_str}</div>
                        </div>
                    `).join('');
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading BOM.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Event Listeners
    const addBomBtn = document.getElementById('addBomBtn');
    if (addBomBtn) addBomBtn.addEventListener('click', () => openBomDrawer('add'));

    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeBomDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeBomDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    bomDrawerOverlay?.addEventListener('click', e => { if (e.target === bomDrawerOverlay) closeBomDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { closeBomDrawer(); closeViewDrawer(); }
    });
    document.getElementById('addBomRowBtn')?.addEventListener('click', () => renderBomItemRow());

    document.getElementById('bomCode')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    // CSV Import into BOM Form Table
    const csvInput = document.getElementById('bomCsvInput');
    if (csvInput) {
        csvInput.addEventListener('change', function () {
            if (!this.files.length) return;
            const fd = new FormData();
            fd.append('csv_file', this.files[0]);
            fetch('viros_api/viros_bom.php?action=parse_csv', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status && res.items) {
                        if (bomItemsTableBody) bomItemsTableBody.innerHTML = '';
                        res.items.forEach(it => renderBomItemRow(it));
                        toast(`Loaded ${res.count} BOM items from CSV.`, 'success');
                    } else {
                        toast(res.message || 'CSV parse failed.', 'error');
                    }
                })
                .catch(() => toast('Error uploading CSV.', 'error'))
                .finally(() => { csvInput.value = ''; });
        });
    }

    // Save BOM
    if (bomForm) {
        bomForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const partId = document.getElementById('bomPartId').value;
            if (!partId) {
                toast('Please select a Part Number.', 'error');
                return;
            }

            const rows = bomItemsTableBody ? bomItemsTableBody.querySelectorAll('.bom-item-row') : [];
            const items = [];
            rows.forEach((r, idx) => {
                const code = r.querySelector('.row-item-select')?.value || '';
                const name = r.querySelector('.row-item-name')?.value || '';
                const cat  = r.querySelector('.row-item-cat')?.value || 'Component';
                const mpn  = r.querySelector('.row-mpn')?.value || '';
                const desig = r.querySelector('.row-desig')?.value || '';
                const qty  = r.querySelector('.row-qty')?.value || '1';
                const uom  = r.querySelector('.row-uom')?.value || 'Nos';
                const side = r.querySelector('.row-side')?.value || 'TOP';
                if (code || name) {
                    items.push({
                        line_no: idx + 1, item_code: code, item_name: name || code,
                        item_category: cat, mpn, designators: desig, qty_per_pcb: qty, uom, mount_side: side
                    });
                }
            });

            if (items.length === 0) {
                toast('Please add at least one valid BOM line item.', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveBomBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

            const fd = new FormData(bomForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_bom.php?action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message || 'BOM saved successfully!', 'success');
                        closeBomDrawer();
                        setTimeout(() => location.reload(), 600);
                    } else {
                        toast(res.message || 'Failed to save BOM.', 'error');
                    }
                })
                .catch(() => toast('Network error saving BOM.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save BOM'; }
                });
        });
    }

    // Table row actions
    if (bomTableBody) {
        bomTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const bom = JSON.parse(tr.dataset.bom || '{}');

            if (e.target.closest('.btn-view')) {
                openViewDrawer(bom.id);
            } else if (e.target.closest('.btn-edit')) {
                openBomDrawer('edit', bom.id);
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete BOM "${bom.bom_code}"?`)) {
                    const fd = new FormData();
                    fd.append('id', bom.id);
                    fetch('viros_api/viros_bom.php?action=delete', { method: 'POST', body: fd })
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

    // View Drawer Actions (QC Approve, Reject, New ECN, Edit)
    document.getElementById('editFromViewBtn')?.addEventListener('click', () => {
        if (currentViewBom) {
            closeViewDrawer();
            setTimeout(() => openBomDrawer('edit', currentViewBom.id), 150);
        }
    });

    document.getElementById('btnQcApprove')?.addEventListener('click', () => {
        if (!currentViewBom) return;
        if (!confirm(`QC Approve and LOCK BOM "${currentViewBom.bom_code} (${currentViewBom.ecn_version})"?\nOnce locked, edits require a New ECN Revision.`)) return;
        const fd = new FormData();
        fd.append('id', currentViewBom.id);
        fetch('viros_api/viros_bom.php?action=qc_approve', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    setTimeout(() => location.reload(), 700);
                } else toast(res.message, 'error');
            });
    });

    document.getElementById('btnQcReject')?.addEventListener('click', () => {
        if (!currentViewBom) return;
        const reason = prompt('Enter QC Rejection reason:');
        if (!reason) return;
        const fd = new FormData();
        fd.append('id', currentViewBom.id);
        fd.append('reason', reason);
        fetch('viros_api/viros_bom.php?action=qc_reject', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    setTimeout(() => location.reload(), 700);
                } else toast(res.message, 'error');
            });
    });

    document.getElementById('btnNewEcn')?.addEventListener('click', () => {
        if (!currentViewBom) return;
        const reason = prompt('Enter ECN Change Reason (e.g., Replaced U4 IC per customer ECN):');
        if (!reason) return;
        const fd = new FormData();
        fd.append('id', currentViewBom.id);
        fd.append('reason', reason);
        fetch('viros_api/viros_bom.php?action=new_ecn', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    setTimeout(() => location.reload(), 700);
                } else toast(res.message, 'error');
            });
    });

    // Filtering & Pagination
    function filterRows() {
        if (!bomTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const qc = (qcFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(bomTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let visibleRows = [];
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rQc = (tr.dataset.qc || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!qc || rQc === qc);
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
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> BOMs`;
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
    qcFilter?.addEventListener('change', () => { currentPage = 1; filterRows(); });
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (qcFilter) qcFilter.value = '';
        if (window.VirosDropdown) {
            window.VirosDropdown.sync(customerFilter);
            window.VirosDropdown.sync(qcFilter);
        }
        currentPage = 1;
        filterRows();
    });

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = Array.from(bomTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['BOM Code', 'Part Number', 'Part Name', 'Customer', 'ECN Version', 'Line Items', 'QC Status', 'Locked']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.bom || '{}');
            csv.push([
                d.bom_code, d.part_number, d.part_name || '', d.customer_name || d.customer_code,
                d.ecn_version, d.item_count || 0, d.qc_status, parseInt(d.is_locked) === 1 ? 'Locked' : 'Unlocked'
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_boms_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

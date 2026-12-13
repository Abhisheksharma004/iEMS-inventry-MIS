/**
 * iEMS - Dedicated BOM ECN Management JS
 * File: viros_js/viros_bom_ecn.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const createOverlay = document.getElementById('createEcnDrawerOverlay');
    const viewOverlay   = document.getElementById('viewEcnDrawerOverlay');
    const editOverlay   = document.getElementById('editEcnDrawerOverlay');

    const createForm    = document.getElementById('createEcnForm');
    const editForm      = document.getElementById('editEcnForm');
    const editItemsBody = document.getElementById('editEcnItemsBody');

    const searchInput    = document.getElementById('ecnSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const qcFilter       = document.getElementById('qcFilter');
    const resetBtn       = document.getElementById('resetFiltersBtn');
    const tableBody      = document.getElementById('ecnTableBody');
    const paginationInfo = document.getElementById('paginationInfo');

    const itemLib = window.VIROS_ITEM_LIBRARY || [];
    let currentViewBom = null;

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

    // 1. Create New ECN Drawer
    function openCreateDrawer() {
        if (!createOverlay) return;
        createForm?.reset();
        if (window.VirosDropdown && createForm) window.VirosDropdown.sync(createForm);
        createOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
    function closeCreateDrawer() {
        if (createOverlay) createOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('newEcnBtn')?.addEventListener('click', openCreateDrawer);
    document.getElementById('closeCreateEcnBtn')?.addEventListener('click', closeCreateDrawer);
    document.getElementById('cancelCreateEcnBtn')?.addEventListener('click', closeCreateDrawer);
    createOverlay?.addEventListener('click', e => { if (e.target === createOverlay) closeCreateDrawer(); });

    createForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('submitCreateEcnBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Creating...'; }

        fetch('viros_api/viros_bom.php?action=new_ecn', { method: 'POST', body: new FormData(createForm) })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeCreateDrawer();
                    if (res.new_id) {
                        setTimeout(() => openEditEcnDrawer(res.new_id), 250);
                    } else {
                        setTimeout(() => location.reload(), 650);
                    }
                } else {
                    toast(res.message || 'Failed to create ECN.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Create ECN Revision'; } });
    });

    // 2. View ECN Diff & History Drawer
    function openViewDrawer(bomId) {
        if (!viewOverlay) return;
        fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load ECN.', 'error');
                    return;
                }
                const d = res.data;
                currentViewBom = d;

                document.getElementById('prevBomCode').textContent = d.bom_code;
                document.getElementById('prevEcnVer').textContent = d.ecn_version;
                document.getElementById('prevPartTitle').textContent = `${d.part_number} — ${d.part_name || ''}`;
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('prevEcnReason').textContent = d.ecn_reason || '-';

                const editBtn = document.getElementById('editFromViewEcnBtn');
                if (editBtn) editBtn.style.display = parseInt(d.is_locked) === 1 ? 'none' : 'inline-flex';

                const diffBox = document.getElementById('prevEcnDiffBox');
                if (diffBox) {
                    const diff = d.ecn_diff;
                    if (diff && Array.isArray(diff.changes)) {
                        const rowsHtml = diff.changes.length === 0
                            ? `<div style="color:#64748b;font-size:11px;">No component/quantity differences vs ${escHtml(diff.prev_bom_code)} (${escHtml(diff.prev_ecn_version)}).</div>`
                            : diff.changes.map(ch => {
                                if (ch.type === 'added') return `<div style="padding:3px 0;font-size:11px;color:#166534;"><strong>+ ADDED:</strong> ${escHtml(ch.item_name)} (<code>${escHtml(ch.item_code)}</code>) &mdash; ${ch.new_qty} ${escHtml(ch.uom)}</div>`;
                                if (ch.type === 'removed') return `<div style="padding:3px 0;font-size:11px;color:#b91c1c;"><strong>- REMOVED:</strong> ${escHtml(ch.item_name)} (<code>${escHtml(ch.item_code)}</code>) &mdash; was ${ch.old_qty} ${escHtml(ch.uom)}</div>`;
                                return `<div style="padding:3px 0;font-size:11px;color:#b45309;"><strong>~ QTY CHANGED:</strong> ${escHtml(ch.item_name)} (<code>${escHtml(ch.item_code)}</code>) &mdash; ${ch.old_qty} &rarr; <strong>${ch.new_qty}</strong> ${escHtml(ch.uom)}</div>`;
                            }).join('');
                        diffBox.innerHTML = `<div class="cust-view-block-header">ECN Changes vs ${escHtml(diff.prev_bom_code)} (${escHtml(diff.prev_ecn_version)})</div><div style="background:#fffbeb;border:1px solid #fde68a;border-radius:4px;padding:8px 10px;">${rowsHtml}</div>`;
                        diffBox.style.display = 'block';
                    } else {
                        diffBox.style.display = 'none';
                        diffBox.innerHTML = '';
                    }
                }

                const items = d.items || [];
                document.getElementById('prevItemsCount').textContent = items.length;
                document.getElementById('prevItemsTableBody').innerHTML = items.length === 0
                    ? '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">No items.</td></tr>'
                    : items.map(it => {
                        let altRowsHtml = '';
                        for (let a = 1; a <= 7; a++) {
                            if (it['alt_item_' + a]) {
                                const ac = it['alt_item_' + a];
                                const an = it['alt_name_' + a] || ac;
                                const cat = it['alt_cat_' + a] || 'Alternate';
                                const au = it['alt_uom_' + a] || it.uom || 'Nos';
                                altRowsHtml += `
                                    <tr style="background:#f8fafc;color:#334155;">
                                        <td style="text-align:center;"><span class="cust-badge" style="background:#e2e8f0;color:#334155;font-size:9.5px;padding:1px 5px;">Alt ${a}</span></td>
                                        <td>
                                            <div style="font-weight:600;color:#0f172a;">${escHtml(an)}</div>
                                            <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(ac)} (${escHtml(cat)})</div>
                                        </td>
                                        <td style="font-family:monospace;">${escHtml(it['alt_mpn_' + a] || '-')}</td>
                                        <td style="font-family:monospace;">${escHtml(it['alt_cpn_' + a] || '-')}</td>
                                        <td style="color:#64748b;">${escHtml(it.designators || '-')}</td>
                                        <td><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(au)}</td>
                                        <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.mount_side)}</span></td>
                                    </tr>`;
                            }
                        }
                        return `
                        <tr>
                            <td>${it.line_no}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} (${escHtml(it.item_category)})</div>
                            </td>
                            <td style="font-family:monospace;">${escHtml(it.mpn || '-')}</td>
                            <td style="font-family:monospace;">${escHtml(it.cpn || '-')}</td>
                            <td>${escHtml(it.designators || '-')}</td>
                            <td><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(it.uom)}</td>
                            <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.mount_side)}</span></td>
                        </tr>${altRowsHtml}
                    `; }).join('');

                const logs = d.ecn_logs || [];
                document.getElementById('prevEcnLogs').innerHTML = logs.length === 0
                    ? '<div style="color:#94a3b8;">No audit history.</div>'
                    : logs.map(l => `
                        <div style="padding:5px 0;border-bottom:1px dashed #e2e8f0;display:flex;justify-content:space-between;gap:8px;">
                            <div><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:9.5px;padding:1px 5px;">${escHtml(l.action_type)}</span> <strong>${escHtml(l.ecn_version)}</strong> — ${escHtml(l.change_summary || '')}</div>
                            <div style="white-space:nowrap;font-size:10px;color:#94a3b8;">${escHtml(l.action_by)} &bull; ${escHtml(l.created_at_str)}</div>
                        </div>
                    `).join('');

                viewOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            });
    }
    function closeViewDrawer() {
        if (viewOverlay) viewOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }
    document.getElementById('closeViewEcnBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewEcnFooterBtn')?.addEventListener('click', closeViewDrawer);
    viewOverlay?.addEventListener('click', e => { if (e.target === viewOverlay) closeViewDrawer(); });
    document.getElementById('editFromViewEcnBtn')?.addEventListener('click', () => {
        if (currentViewBom) {
            closeViewDrawer();
            setTimeout(() => openEditEcnDrawer(currentViewBom.id), 120);
        }
    });

    // 3. Edit ECN Items Drawer
    function renderEcnItemRow(data = null) {
        if (!editItemsBody) return;
        const tr = document.createElement('tr');
        tr.className = 'ecn-item-row';
        const code = data?.item_code || '';
        const name = data?.item_name || '';
        const cat  = data?.item_category || 'Component';
        const mpn  = data?.mpn || '';
        const des  = data?.designators || '';
        const qty  = data?.qty_per_pcb || '1';
        const uom  = data?.uom || 'Nos';
        const side = data?.mount_side || 'TOP';

        let opts = '<option value="">-- Select Item --</option>';
        itemLib.forEach(il => {
            const sel = il.item_code === code ? 'selected' : '';
            opts += `<option value="${escHtml(il.item_code)}" data-name="${escHtml(il.item_name)}" data-cat="${escHtml(il.item_category)}" data-uom="${escHtml(il.uom)}" ${sel}>${escHtml(il.item_name)} (${escHtml(il.item_code)})</option>`;
        });

        tr.innerHTML = `
            <td>
                <select class="cust-form-select row-item-select" style="height:26px;font-size:10.5px;padding:2px 4px;">${opts}</select>
                <input type="hidden" class="row-item-name" value="${escHtml(name)}">
                <input type="hidden" class="row-item-cat" value="${escHtml(cat)}">
            </td>
            <td><input type="text" class="cust-form-input row-mpn" value="${escHtml(mpn)}" style="height:26px;font-size:10.5px;"></td>
            <td><input type="text" class="cust-form-input row-desig" value="${escHtml(des)}" style="height:26px;font-size:10.5px;"></td>
            <td><input type="number" step="0.0001" min="0.0001" class="cust-form-input row-qty" value="${qty}" style="height:26px;font-size:10.5px;"></td>
            <td><input type="text" class="cust-form-input row-uom" value="${escHtml(uom)}" readonly style="height:26px;font-size:10.5px;background:#f8fafc;"></td>
            <td>
                <select class="cust-form-select row-side" style="height:26px;font-size:10.5px;padding:2px 4px;">
                    <option value="TOP" ${side === 'TOP' ? 'selected' : ''}>TOP</option>
                    <option value="BOT" ${side === 'BOT' ? 'selected' : ''}>BOT</option>
                    <option value="TH" ${side === 'TH' ? 'selected' : ''}>TH</option>
                </select>
            </td>
            <td style="text-align:center;"><button type="button" class="btn-remove-row" style="background:none;border:none;cursor:pointer;color:#94a3b8;font-size:14px;">&times;</button></td>
        `;

        tr.querySelector('.row-item-select')?.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.value) {
                tr.querySelector('.row-item-name').value = opt.dataset.name || opt.value;
                tr.querySelector('.row-item-cat').value  = opt.dataset.cat || 'Component';
                tr.querySelector('.row-uom').value       = opt.dataset.uom || 'Nos';
            }
        });
        tr.querySelector('.btn-remove-row')?.addEventListener('click', () => tr.remove());
        editItemsBody.appendChild(tr);
    }

    function openEditEcnDrawer(bomId) {
        if (!editOverlay) return;
        fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) { toast('Unable to load ECN for editing.', 'error'); return; }
                const d = res.data;
                if (parseInt(d.is_locked) === 1) {
                    toast('This ECN is QC Approved & Locked. Create a New ECN Revision to modify.', 'error');
                    return;
                }
                document.getElementById('editEcnTitle').textContent = `Edit ECN — ${d.bom_code} (${d.ecn_version})`;
                document.getElementById('editBomId').value = d.id;
                document.getElementById('editBomCode').value = d.bom_code;
                document.getElementById('editPartId').value = d.part_id;
                document.getElementById('editCustomerCode').value = d.customer_code;
                document.getElementById('editEcnVersion').value = d.ecn_version;
                document.getElementById('editStatus').value = d.status || 'active';
                document.getElementById('editRemarks').value = d.remarks || '';
                document.getElementById('editEcnReason').value = d.ecn_reason || '';

                editItemsBody.innerHTML = '';
                (d.items || []).forEach(it => renderEcnItemRow(it));
                if ((d.items || []).length === 0) renderEcnItemRow();

                editOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            });
    }
    function closeEditDrawer() {
        if (editOverlay) editOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }
    document.getElementById('addEcnItemRowBtn')?.addEventListener('click', () => renderEcnItemRow());
    document.getElementById('closeEditEcnBtn')?.addEventListener('click', closeEditDrawer);
    document.getElementById('cancelEditEcnBtn')?.addEventListener('click', closeEditDrawer);
    editOverlay?.addEventListener('click', e => { if (e.target === editOverlay) closeEditDrawer(); });

    editForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const items = [];
        editItemsBody.querySelectorAll('.ecn-item-row').forEach((r, idx) => {
            const code = r.querySelector('.row-item-select')?.value || '';
            const name = r.querySelector('.row-item-name')?.value || '';
            const cat  = r.querySelector('.row-item-cat')?.value || 'Component';
            const mpn  = r.querySelector('.row-mpn')?.value || '';
            const des  = r.querySelector('.row-desig')?.value || '';
            const qty  = r.querySelector('.row-qty')?.value || '1';
            const uom  = r.querySelector('.row-uom')?.value || 'Nos';
            const side = r.querySelector('.row-side')?.value || 'TOP';
            if (code || name) {
                items.push({ line_no: idx + 1, item_code: code, item_name: name || code, item_category: cat, mpn, designators: des, qty_per_pcb: qty, uom, mount_side: side });
            }
        });
        if (items.length === 0) { toast('Add at least one component.', 'error'); return; }

        const btn = document.getElementById('saveEditEcnBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

        const fd = new FormData(editForm);
        fd.append('items', JSON.stringify(items));

        fetch('viros_api/viros_bom.php?action=save', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeEditDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(res.message || 'Save failed.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Save ECN Changes'; } });
    });

    // 4. Table Row Actions
    tableBody?.addEventListener('click', function (e) {
        const tr = e.target.closest('tr');
        if (!tr || tr.classList.contains('empty-state-row')) return;
        const b = JSON.parse(tr.dataset.bom || '{}');

        if (e.target.closest('.btn-create-ecn-from-row')) {
            openCreateDrawer();
            const srcSel = document.getElementById('sourceBomId');
            if (srcSel) {
                srcSel.value = b.id;
                if (window.VirosDropdown && createForm) window.VirosDropdown.sync(createForm);
            }
        } else if (e.target.closest('.btn-view')) {
            openViewDrawer(b.id);
        } else if (e.target.closest('.btn-edit-ecn')) {
            openEditEcnDrawer(b.id);
        } else if (e.target.closest('.btn-upgrade-pos')) {
            if (!confirm(`Upgrade Open PO(s) to ${b.bom_code} (${b.ecn_version})?`)) return;
            const fd = new FormData();
            fd.append('bom_id', b.id);
            fetch('viros_api/viros_bom.php?action=upgrade_open_pos', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message, 'success');
                        setTimeout(() => location.reload(), 650);
                    } else {
                        toast(res.message || 'Upgrade failed.', 'error');
                    }
                });
        }
    });

    // 5. Filtering
    function filterRows() {
        if (!tableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const qc = (qcFilter?.value || '').trim().toLowerCase();
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let count = 0;
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rQc = (tr.dataset.qc || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!qc || rQc === qc);
            tr.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (paginationInfo) paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> ECN Revisions`;
    }
    searchInput?.addEventListener('input', filterRows);
    customerFilter?.addEventListener('change', filterRows);
    qcFilter?.addEventListener('change', filterRows);
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (qcFilter) qcFilter.value = '';
        if (window.VirosDropdown) window.VirosDropdown.sync(document);
        filterRows();
    });
});

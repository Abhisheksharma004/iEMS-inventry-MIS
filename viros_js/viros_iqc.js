/**
 * iEMS - IQC Inspection JS
 * File: viros_js/viros_iqc.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const iqcDrawerOverlay = document.getElementById('iqcDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewIqcDrawerOverlay');
    const iqcForm = document.getElementById('iqcForm');
    const iqcItemsTableBody = document.getElementById('iqcItemsTableBody');
    const grnSelect = document.getElementById('iqcGrnId');

    const searchInput = document.getElementById('iqcSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const decisionFilter = document.getElementById('decisionFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const iqcTableBody = document.getElementById('iqcTableBody');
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

    function fetchNextIqcNo() {
        fetch('viros_api/viros_iqc.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('iqcNo');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => {});
    }

    function renderIqcRows(items) {
        if (!iqcItemsTableBody) return;
        if (!items || items.length === 0) {
            iqcItemsTableBody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:20px;color:#94a3b8;">No items in selected GRN.</td></tr>';
            return;
        }
        iqcItemsTableBody.innerHTML = '';
        items.forEach(it => {
            const recQty = parseFloat(it.received_qty || 0);
            const sample = Math.min(recQty, Math.max(1, Math.ceil(recQty * 0.05)));
            const tr = document.createElement('tr');
            tr.className = 'iqc-check-row';
            tr.dataset.item = JSON.stringify(it);

            tr.innerHTML = `
                <td>
                    <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                    <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} &bull; ${escHtml(it.lot_batch_no || '-')}</div>
                </td>
                <td><strong>${recQty}</strong> ${escHtml(it.uom)}</td>
                <td><input type="number" step="0.0001" min="0" class="cust-form-input row-sample" value="${sample}" style="height:26px;font-size:10.5px;"></td>
                <td><input type="number" step="0.0001" min="0" max="${recQty}" class="cust-form-input row-acc" value="${recQty}" style="height:26px;font-size:10.5px;"></td>
                <td><input type="number" step="0.0001" min="0" max="${recQty}" class="cust-form-input row-rej" value="0" style="height:26px;font-size:10.5px;"></td>
                <td>
                    <select class="cust-form-select row-visual" style="height:26px;font-size:10.5px;">
                        <option value="OK">OK</option>
                        <option value="NG">NG</option>
                    </select>
                </td>
                <td>
                    <select class="cust-form-select row-solder" style="height:26px;font-size:10.5px;">
                        <option value="OK">OK</option>
                        <option value="NG">NG</option>
                        <option value="N/A">N/A</option>
                    </select>
                </td>
                <td>
                    <select class="cust-form-select row-decision" style="height:26px;font-size:10.5px;">
                        <option value="pass">Pass</option>
                        <option value="hold">Hold</option>
                        <option value="fail">Fail</option>
                    </select>
                </td>
                <td><input type="text" class="cust-form-input row-reason" placeholder="If hold/fail..." style="height:26px;font-size:10.5px;"></td>
            `;

            const accEl = tr.querySelector('.row-acc');
            const rejEl = tr.querySelector('.row-rej');
            accEl.addEventListener('input', function () {
                const a = Math.min(recQty, Math.max(0, parseFloat(this.value || 0)));
                rejEl.value = parseFloat((recQty - a).toFixed(4));
            });
            rejEl.addEventListener('input', function () {
                const r = Math.min(recQty, Math.max(0, parseFloat(this.value || 0)));
                accEl.value = parseFloat((recQty - r).toFixed(4));
            });

            iqcItemsTableBody.appendChild(tr);
            if (window.VirosDropdown) {
                tr.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
            }
        });
    }

    if (grnSelect) {
        grnSelect.addEventListener('change', function () {
            const grnId = this.value;
            if (!grnId) {
                iqcItemsTableBody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:20px;color:#94a3b8;">Select a GRN above to load items for quality inspection.</td></tr>';
                return;
            }
            fetch(`viros_api/viros_iqc.php?action=grn_items&grn_id=${grnId}`)
                .then(r => r.json())
                .then(res => {
                    if (res.status && res.data) {
                        renderIqcRows(res.data.items || []);
                    } else {
                        toast(res.message || 'Failed to load GRN items.', 'error');
                    }
                })
                .catch(() => toast('Error loading GRN items.', 'error'));
        });
    }

    function openIqcDrawer() {
        if (!iqcDrawerOverlay) return;
        iqcDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const noEl = document.getElementById('iqcNo');
        if (noEl) delete noEl.dataset.manual;
        if (iqcForm) {
            iqcForm.reset();
            document.getElementById('iqcDate').value = new Date().toISOString().slice(0, 10);
            if (window.VirosDropdown) window.VirosDropdown.sync(iqcForm);
        }
        if (iqcItemsTableBody) {
            iqcItemsTableBody.innerHTML = '<tr><td colspan="9" style="text-align:center;padding:20px;color:#94a3b8;">Select a GRN above to load items for quality inspection.</td></tr>';
        }
        fetchNextIqcNo();
    }

    function closeIqcDrawer() {
        if (iqcDrawerOverlay) iqcDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(id) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_iqc.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load report.', 'error');
                    return;
                }
                const d = res.data;
                const dec = (d.overall_decision || 'pass').toLowerCase();
                const badgeClass = dec === 'pass' ? 'badge-active' : (dec === 'fail' ? 'badge-inactive' : 'badge-on-hold');

                document.getElementById('prevIqcNo').textContent = d.iqc_no;
                document.getElementById('prevDecision').innerHTML = `<span class="cust-badge ${badgeClass}"><span class="cust-badge-dot"></span> ${dec.toUpperCase()}</span>`;
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('prevGrnNo').textContent = d.grn_no;
                document.getElementById('prevIqcDate').textContent = d.iqc_date_str || '-';
                document.getElementById('prevInspector').textContent = d.inspector_name || '-';
                document.getElementById('prevRemarks').textContent = d.remarks || '-';

                const items = d.items || [];
                document.getElementById('prevLinesCount').textContent = items.length;
                const tbody = document.getElementById('prevLinesTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">No items.</td></tr>';
                } else {
                    tbody.innerHTML = items.map(it => {
                        const d2 = (it.decision || 'pass').toLowerCase();
                        const b2 = d2 === 'pass' ? 'badge-active' : (d2 === 'fail' ? 'badge-inactive' : 'badge-on-hold');
                        return `
                        <tr>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} &bull; ${escHtml(it.lot_batch_no || '-')}</div>
                            </td>
                            <td>${parseFloat(it.received_qty || 0)}</td>
                            <td style="color:#16a34a;font-weight:600;">${parseFloat(it.accepted_qty || 0)}</td>
                            <td style="color:#dc2626;font-weight:600;">${parseFloat(it.rejected_qty || 0)}</td>
                            <td>${escHtml(it.visual_check)} / ${escHtml(it.solderability_check)}</td>
                            <td><span class="cust-badge ${b2}"><span class="cust-badge-dot"></span> ${d2.toUpperCase()}</span></td>
                            <td>${escHtml(it.rejection_reason || '-')}</td>
                        </tr>`;
                    }).join('');
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading IQC report.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Event Listeners
    document.getElementById('addIqcBtn')?.addEventListener('click', openIqcDrawer);
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeIqcDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeIqcDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    iqcDrawerOverlay?.addEventListener('click', e => { if (e.target === iqcDrawerOverlay) closeIqcDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeIqcDrawer(); closeViewDrawer(); } });

    document.getElementById('iqcNo')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    // Submit IQC
    if (iqcForm) {
        iqcForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!grnSelect || !grnSelect.value) {
                toast('Please select a GRN to inspect.', 'error');
                return;
            }

            const rows = iqcItemsTableBody ? iqcItemsTableBody.querySelectorAll('.iqc-check-row') : [];
            const items = [];
            rows.forEach(r => {
                const orig = JSON.parse(r.dataset.item || '{}');
                items.push({
                    grn_item_id: orig.id,
                    item_code: orig.item_code,
                    item_name: orig.item_name,
                    lot_batch_no: orig.lot_batch_no,
                    received_qty: orig.received_qty,
                    sample_checked_qty: r.querySelector('.row-sample')?.value || 0,
                    accepted_qty: r.querySelector('.row-acc')?.value || orig.received_qty,
                    rejected_qty: r.querySelector('.row-rej')?.value || 0,
                    uom: orig.uom,
                    visual_check: r.querySelector('.row-visual')?.value || 'OK',
                    solderability_check: r.querySelector('.row-solder')?.value || 'OK',
                    decision: r.querySelector('.row-decision')?.value || 'pass',
                    rejection_reason: r.querySelector('.row-reason')?.value || ''
                });
            });

            if (items.length === 0) {
                toast('No items loaded for IQC.', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveIqcBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Submitting...'; }

            const fd = new FormData(iqcForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_iqc.php?action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message || 'IQC completed!', 'success');
                        closeIqcDrawer();
                        setTimeout(() => location.reload(), 650);
                    } else {
                        toast(res.message || 'Failed to save IQC.', 'error');
                    }
                })
                .catch(() => toast('Network error saving IQC.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Submit IQC Decision'; }
                });
        });
    }

    // Table actions
    if (iqcTableBody) {
        iqcTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const q = JSON.parse(tr.dataset.iqc || '{}');

            if (e.target.closest('.btn-view')) {
                openViewDrawer(q.id);
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete IQC "${q.iqc_no}" and reopen GRN "${q.grn_no}"?`)) {
                    const fd = new FormData();
                    fd.append('id', q.id);
                    fetch('viros_api/viros_iqc.php?action=delete', { method: 'POST', body: fd })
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
        if (!iqcTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const dec = (decisionFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(iqcTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let visibleRows = [];
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rDec = (tr.dataset.decision || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!dec || rDec === dec);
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
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> Inspections`;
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
    decisionFilter?.addEventListener('change', () => { currentPage = 1; filterRows(); });
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (decisionFilter) decisionFilter.value = '';
        if (window.VirosDropdown) {
            window.VirosDropdown.sync(customerFilter);
            window.VirosDropdown.sync(decisionFilter);
        }
        currentPage = 1;
        filterRows();
    });

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = Array.from(iqcTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['IQC No', 'Date', 'GRN No', 'Customer', 'Inspector', 'Accepted Qty', 'Rejected Qty', 'Decision']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.iqc || '{}');
            csv.push([
                d.iqc_no, d.iqc_date, d.grn_no, d.customer_name || d.customer_code,
                d.inspector_name, d.total_accepted, d.total_rejected, d.overall_decision
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_iqc_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

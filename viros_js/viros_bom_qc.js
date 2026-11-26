/**
 * iEMS - BOM QC Approval JS
 * File: viros_js/viros_bom_qc.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const viewDrawerOverlay = document.getElementById('viewBomDrawerOverlay');
    const searchInput = document.getElementById('bomSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const qcFilter = document.getElementById('qcFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const tableBody = document.getElementById('bomQcTableBody');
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
        if (typeof showToast === 'function') showToast(msg, type);
        else console.log(`[Toast ${type}]: ${msg}`);
    }

    function openReviewDrawer(bomId) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Unable to load BOM.', 'error');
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

                const btnApprove = document.getElementById('btnQcApprove');
                const btnReject  = document.getElementById('btnQcReject');
                const qcInfoText = document.getElementById('qcInfoText');

                if (isLocked) {
                    if (btnApprove) btnApprove.style.display = 'none';
                    if (btnReject) btnReject.style.display = 'none';
                    if (qcInfoText) qcInfoText.textContent = 'This BOM is already QC Approved & Locked for Production.';
                } else {
                    if (btnApprove) btnApprove.style.display = 'inline-flex';
                    if (btnReject) btnReject.style.display = 'inline-flex';
                    if (qcInfoText) qcInfoText.textContent = 'Verify BOM components, MPN/Spec, Designators & Qty/PCB before locking.';
                }

                const items = d.items || [];
                document.getElementById('prevItemsCount').textContent = items.length;
                const tbody = document.getElementById('prevItemsTableBody');
                tbody.innerHTML = items.length === 0
                    ? '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">No line items.</td></tr>'
                    : items.map(it => `
                        <tr>
                            <td>${it.line_no}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} (${escHtml(it.item_category)})</div>
                            </td>
                            <td>${escHtml(it.mpn || '-')}</td>
                            <td style="max-width:160px;word-break:break-word;">${escHtml(it.designators || '-')}</td>
                            <td><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(it.uom)}</td>
                            <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.mount_side)}</span></td>
                        </tr>
                    `).join('');

                const logs = d.ecn_logs || [];
                const logBox = document.getElementById('prevEcnLogs');
                logBox.innerHTML = logs.length === 0
                    ? '<div style="color:#94a3b8;">No audit history recorded.</div>'
                    : logs.map(l => `
                        <div style="padding: 5px 0; border-bottom: 1px dashed #e2e8f0; display: flex; justify-content: space-between; gap: 8px;">
                            <div>
                                <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:9.5px;padding:1px 5px;">${escHtml(l.action_type)}</span>
                                <strong>${escHtml(l.ecn_version)}</strong> — ${escHtml(l.change_summary || '')}
                            </div>
                            <div style="white-space:nowrap; font-size:10px; color:#94a3b8;">${escHtml(l.action_by)} &bull; ${escHtml(l.created_at_str)}</div>
                        </div>
                    `).join('');

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading BOM.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeViewDrawer(); });

    if (tableBody) {
        tableBody.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-review-qc');
            if (!btn) return;
            const tr = btn.closest('tr');
            const bom = JSON.parse(tr.dataset.bom || '{}');
            if (bom.id) openReviewDrawer(bom.id);
        });
    }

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
                } else toast(res.message || 'Approval failed.', 'error');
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
                } else toast(res.message || 'Rejection failed.', 'error');
            });
    });

    function filterRows() {
        if (!tableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const qc = (qcFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let visible = [];
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rQc = (tr.dataset.qc || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!qc || rQc === qc);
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

    filterRows();
});

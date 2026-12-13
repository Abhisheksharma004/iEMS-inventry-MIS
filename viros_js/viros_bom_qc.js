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
                const btnPrint   = document.getElementById('btnPrintQcCert');
                const qcInfoText = document.getElementById('qcInfoText');

                if (isLocked) {
                    if (btnApprove) btnApprove.style.display = 'none';
                    if (btnReject) btnReject.style.display = 'none';
                    if (btnPrint) {
                        btnPrint.style.display = (qc === 'approved') ? 'inline-flex' : 'none';
                        btnPrint.innerHTML = '&#128424; Print QC Certificate (A4)';
                    }
                    if (qcInfoText) qcInfoText.textContent = 'This BOM is already QC Approved & Locked for Production.';
                } else {
                    if (btnApprove) btnApprove.style.display = 'inline-flex';
                    if (btnReject) btnReject.style.display = 'inline-flex';
                    if (btnPrint) {
                        btnPrint.style.display = (qc === 'rejected') ? 'inline-flex' : 'none';
                        btnPrint.innerHTML = '&#128424; Print Rejection Certificate (A4)';
                    }
                    if (qcInfoText) qcInfoText.textContent = 'Verify BOM components, MPN/Spec, Designators & Qty/PCB before locking.';
                }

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

                const items = d.items || [];
                document.getElementById('prevItemsCount').textContent = items.length;
                const tbody = document.getElementById('prevItemsTableBody');
                tbody.innerHTML = items.length === 0
                    ? '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">No line items.</td></tr>'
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
                                        <td style="max-width:160px;word-break:break-word;color:#64748b;">${escHtml(it.designators || '-')}</td>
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
                            <td style="max-width:160px;word-break:break-word;">${escHtml(it.designators || '-')}</td>
                            <td><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(it.uom)}</td>
                            <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.mount_side)}</span></td>
                        </tr>${altRowsHtml}
                    `; }).join('');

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

    function printQcCertificate(bomId) {
        fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Unable to load BOM for certificate.', 'error');
                    return;
                }
                const d = res.data;
                const items = d.items || [];
                const logs  = d.ecn_logs || [];
                const isRejected = (d.qc_status || '').toLowerCase() === 'rejected';
                const rejLog = logs.find(l => (l.action_type || '').toUpperCase() === 'QC_REJECTED') || {};
                const certTitle  = isRejected ? 'BOM Quality Rejection Certificate' : 'BOM Quality Approval Certificate';
                const certPrefix = isRejected ? 'QCR' : 'QCC';
                const statusText = isRejected ? 'REJECTED (RETURNED TO ENGINEERING)' : 'APPROVED & LOCKED';
                const actionBy   = isRejected ? (rejLog.action_by || 'QC Inspector') : (d.approved_by || 'QC Manager');
                const actionAt   = isRejected ? (rejLog.created_at_str || '-') : (d.approved_at_str || '-');
                const rejReason  = rejLog.change_summary || 'Rejected during QC review.';

                const itemRows = items.map(it => {
                    let altHtml = '';
                    for (let a = 1; a <= 7; a++) {
                        if (it['alt_item_' + a]) {
                            const ac = it['alt_item_' + a];
                            const an = it['alt_name_' + a] || ac;
                            const cat = it['alt_cat_' + a] || 'Alternate';
                            const au = it['alt_uom_' + a] || it.uom || 'Nos';
                            altHtml += `
                            <tr style="background:#f8fafc;color:#334155;">
                                <td style="text-align:center;font-weight:bold;">Alt ${a}</td>
                                <td style="font-family:monospace;">${escHtml(ac)}</td>
                                <td>${escHtml(an)}</td>
                                <td>${escHtml(cat)}</td>
                                <td style="font-family:monospace;">${escHtml(it['alt_mpn_' + a] || '-')}</td>
                                <td style="font-family:monospace;">${escHtml(it['alt_cpn_' + a] || '-')}</td>
                                <td>${escHtml(it.designators || '-')}</td>
                                <td style="text-align:right;font-weight:bold;">${parseFloat(it.qty_per_pcb)}</td>
                                <td style="text-align:center;">${escHtml(au)}</td>
                                <td style="text-align:center;">${escHtml(it.mount_side)}</td>
                            </tr>`;
                        }
                    }
                    return `
                    <tr>
                        <td style="text-align:center;">${it.line_no}</td>
                        <td style="font-family:monospace;">${escHtml(it.item_code)}</td>
                        <td>${escHtml(it.item_name)}</td>
                        <td>${escHtml(it.item_category)}</td>
                        <td style="font-family:monospace;">${escHtml(it.mpn || '-')}</td>
                        <td style="font-family:monospace;">${escHtml(it.cpn || '-')}</td>
                        <td>${escHtml(it.designators || '-')}</td>
                        <td style="text-align:right;font-weight:bold;">${parseFloat(it.qty_per_pcb)}</td>
                        <td style="text-align:center;">${escHtml(it.uom)}</td>
                        <td style="text-align:center;">${escHtml(it.mount_side)}</td>
                    </tr>${altHtml}`;
                }).join('');

                const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
                const mbTxt = d.motherboard_name ? ` [${d.motherboard_name}]` : '';

                const w = window.open('', '_blank', 'width=900,height=700');
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>${certTitle} - ${escHtml(d.bom_code)} (${escHtml(d.ecn_version)})</title>
                        <style>
                            @page { size: A4 portrait; margin: 14mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 11px; margin: 0; padding: 12px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
                            .cert-header h1 { font-size: 16px; margin: 0 0 3px 0; letter-spacing: 0.5px; text-transform: uppercase; }
                            .cert-header p { font-size: 11px; margin: 0; color: #4b5563; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
                            th, td { border: 1px solid #374151; padding: 6px 8px; text-align: left; vertical-align: top; }
                            th { background-color: #f3f4f6; font-weight: bold; font-size: 10.5px; }
                            .section-title { font-size: 11.5px; font-weight: bold; text-transform: uppercase; margin: 12px 0 6px 0; color: #111827; }
                            .sign-table td { height: 55px; vertical-align: bottom; text-align: center; font-weight: bold; width: 33.33%; }
                            @media print { body { padding: 0; } }
                        </style>
                    </head>
                    <body>
                        <div class="cert-header" style="display:flex;align-items:center;justify-content:center;gap:12px;">
                            <img src="${logoUrl}" style="height:36px;width:auto;object-fit:contain;" alt="IntegralEMS" onerror="this.style.display='none'">
                            <div>
                                <h1>${certTitle}</h1>
                                <p>IntegralEMS &bull; PCB Job Work ERP &amp; Quality Management System</p>
                            </div>
                        </div>

                        <div class="section-title">1. BOM &amp; Quality Review Details</div>
                        <table>
                            <tr>
                                <th style="width:18%;">Certificate No</th>
                                <td style="width:32%;font-family:monospace;font-weight:bold;">${certPrefix}-${escHtml(d.bom_code)}-${escHtml(d.ecn_version)}</td>
                                <th style="width:18%;">QC Status</th>
                                <td style="width:32%;font-weight:bold;${isRejected ? 'color:#b91c1c;' : ''}">${statusText}</td>
                            </tr>
                            <tr>
                                <th>BOM Code</th>
                                <td style="font-family:monospace;">${escHtml(d.bom_code)}</td>
                                <th>ECN Revision</th>
                                <td style="font-family:monospace;">${escHtml(d.ecn_version)}</td>
                            </tr>
                            <tr>
                                <th>Part Number</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(d.part_number)}${escHtml(mbTxt)}</td>
                                <th>Part Description</th>
                                <td>${escHtml(d.part_name || '-')}</td>
                            </tr>
                            <tr>
                                <th>Customer</th>
                                <td>${escHtml(d.customer_name || d.customer_code)} (${escHtml(d.customer_code)})</td>
                                <th>ECN Reason</th>
                                <td>${escHtml(d.ecn_reason || 'Standard Release')}</td>
                            </tr>
                            <tr>
                                <th>${isRejected ? 'Rejected By (QC)' : 'Approved By (QC)'}</th>
                                <td>${escHtml(actionBy)}</td>
                                <th>${isRejected ? 'Rejection Date/Time' : 'Approval Date/Time'}</th>
                                <td>${escHtml(actionAt)}</td>
                            </tr>
                            ${isRejected ? `
                            <tr>
                                <th>Rejection Reason</th>
                                <td colspan="3" style="font-weight:bold;color:#991b1b;background:#fef2f2;">${escHtml(rejReason)}</td>
                            </tr>` : ''}
                        </table>

                        <div class="section-title">2. ${isRejected ? 'Reviewed' : 'Verified'} Bill of Materials (${items.length} Line Items)</div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:28px;text-align:center;">#</th>
                                    <th style="width:85px;">Item Code</th>
                                    <th>Item Name / Description</th>
                                    <th style="width:75px;">Category</th>
                                    <th style="width:105px;">MPN / Spec</th>
                                    <th style="width:95px;">CPN</th>
                                    <th style="width:110px;">Designators</th>
                                    <th style="width:60px;text-align:right;">Qty/PCB</th>
                                    <th style="width:45px;text-align:center;">UOM</th>
                                    <th style="width:65px;text-align:center;">Side</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${itemRows || '<tr><td colspan="9" style="text-align:center;">No line items.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">3. Quality Sign-Off &amp; Authorization</div>
                        <table class="sign-table">
                            <tr>
                                <td>Prepared By (Engineering)</td>
                                <td>${isRejected ? 'Rejected By' : 'Verified &amp; Approved By'} (${escHtml(actionBy)})</td>
                                <td>${isRejected ? 'Corrective Action (Engineering)' : 'QC Stamp &amp; Date'} (${new Date().toISOString().slice(0, 10)})</td>
                            </tr>
                        </table>

                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            })
            .catch(() => toast('Error generating QC certificate.', 'error'));
    }

    if (tableBody) {
        tableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr) return;
            const bom = JSON.parse(tr.dataset.bom || '{}');
            if (e.target.closest('.btn-review-qc') && bom.id) {
                openReviewDrawer(bom.id);
            } else if (e.target.closest('.btn-print-cert') && bom.id) {
                printQcCertificate(bom.id);
            }
        });
    }

    document.getElementById('btnPrintQcCert')?.addEventListener('click', () => {
        if (currentViewBom && currentViewBom.id) {
            printQcCertificate(currentViewBom.id);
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
                    if (res.old_po_count && parseInt(res.old_po_count) > 0) {
                        if (confirm(`${res.old_po_count} Open PO(s) are still using an older BOM revision.\n\nDo you want to upgrade those Open POs to ${currentViewBom.bom_code} (${currentViewBom.ecn_version}) now?`)) {
                            const ufd = new FormData();
                            ufd.append('bom_id', res.bom_id || currentViewBom.id);
                            fetch('viros_api/viros_bom.php?action=upgrade_open_pos', { method: 'POST', body: ufd })
                                .then(r2 => r2.json())
                                .then(res2 => {
                                    if (res2.status) toast(res2.message, 'success');
                                    setTimeout(() => location.reload(), 700);
                                });
                            return;
                        }
                    }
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

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['BOM Code', 'Part Number', 'Part Name', 'Customer', 'ECN Version', 'Line Items', 'QC Status', 'Locked']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.bom || '{}');
            csv.push([
                d.bom_code || '',
                d.part_number || '',
                d.part_name || '',
                d.customer_name || d.customer_code || '',
                d.ecn_version || '',
                d.item_count || 0,
                d.qc_status || '',
                parseInt(d.is_locked) === 1 ? 'Locked' : 'Unlocked'
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_bom_qc_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    filterRows();
});

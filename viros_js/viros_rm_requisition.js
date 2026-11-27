/**
 * iEMS - RM Requisition & FIFO Material Issue JS
 * File: viros_js/viros_rm_requisition.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const reqDrawerOverlay = document.getElementById('reqDrawerOverlay');
    const issueDrawerOverlay = document.getElementById('issueDrawerOverlay');
    const reqForm = document.getElementById('reqForm');

    const poItemSelect = document.getElementById('reqPoItemId');
    const bomSelect = document.getElementById('reqBomId');
    const pcbQtyInput = document.getElementById('targetPcbQty');
    const previewBody = document.getElementById('reqPreviewBody');

    const issueScanInput = document.getElementById('issueBatchScan');
    const lookupIssueBtn = document.getElementById('lookupIssueBatchBtn');
    const issueScanBanner = document.getElementById('issueScanBanner');
    const issueConfirmBox = document.getElementById('issueConfirmBox');
    const issueQtyInput = document.getElementById('issueQtyInput');
    const issueItemsBody = document.getElementById('issueItemsBody');

    const searchInput = document.getElementById('reqSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const tableBody = document.getElementById('reqTableBody');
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

    function fetchNextReqNo() {
        fetch('viros_api/viros_rm_requisition.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('reqNo');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => {});
    }

    function loadBomPreview() {
        const bomId = bomSelect?.value;
        const qty = Math.max(1, parseFloat(pcbQtyInput?.value || '1'));
        if (!bomId) {
            previewBody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:18px;">Select an Approved BOM above to calculate component requirements.</td></tr>';
            return;
        }
        fetch(`viros_api/viros_rm_requisition.php?action=bom_preview&bom_id=${bomId}&pcb_qty=${qty}`)
            .then(r => r.json())
            .then(res => {
                const items = res.data?.items || [];
                if (items.length === 0) {
                    previewBody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:18px;">No BOM items found.</td></tr>';
                    return;
                }
                previewBody.innerHTML = items.map(it => {
                    const ok = it.avail_qty >= it.required_qty;
                    return `
                        <tr>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)}</div>
                            </td>
                            <td>${it.qty_per_pcb}</td>
                            <td><strong>${it.required_qty}</strong> ${escHtml(it.uom)}</td>
                            <td style="font-weight:700;color:${ok ? '#16a34a' : '#dc2626'};">${it.avail_qty} ${escHtml(it.uom)}</td>
                        </tr>
                    `;
                }).join('');
            });
    }

    poItemSelect?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        if (opt && opt.dataset.bomId) {
            bomSelect.value = opt.dataset.bomId;
            if (opt.dataset.qty) pcbQtyInput.value = parseFloat(opt.dataset.qty);
            if (window.VirosDropdown && reqForm) window.VirosDropdown.sync(reqForm);
            loadBomPreview();
        }
    });
    bomSelect?.addEventListener('change', loadBomPreview);
    pcbQtyInput?.addEventListener('input', loadBomPreview);

    function openReqDrawer() {
        if (!reqDrawerOverlay) return;
        reqDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        const noEl = document.getElementById('reqNo');
        if (noEl) delete noEl.dataset.manual;
        if (reqForm) {
            reqForm.reset();
            document.getElementById('reqDate').value = new Date().toISOString().slice(0, 10);
            document.getElementById('targetPcbQty').value = '10';
            if (window.VirosDropdown) window.VirosDropdown.sync(reqForm);
        }
        previewBody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:18px;">Select an Approved BOM above to calculate component requirements.</td></tr>';
        fetchNextReqNo();
    }

    function closeReqDrawer() {
        if (reqDrawerOverlay) reqDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('addReqBtn')?.addEventListener('click', openReqDrawer);
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeReqDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeReqDrawer);
    reqDrawerOverlay?.addEventListener('click', e => { if (e.target === reqDrawerOverlay) closeReqDrawer(); });

    if (reqForm) {
        reqForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const btn = document.getElementById('saveReqBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Creating...'; }

            fetch('viros_api/viros_rm_requisition.php?action=save', {
                method: 'POST',
                body: new FormData(reqForm)
            })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeReqDrawer();
                    setTimeout(() => location.reload(), 550);
                } else {
                    toast(res.message || 'Failed to create requisition.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Create RM Requisition'; } });
        });
    }

    // Issue RM Drawer
    function showIssueBanner(html, isError = false) {
        if (!issueScanBanner) return;
        issueScanBanner.style.display = 'block';
        if (isError) {
            issueScanBanner.style.background = '#fef2f2';
            issueScanBanner.style.borderColor = '#fecaca';
            issueScanBanner.style.color = '#b91c1c';
        } else {
            issueScanBanner.style.background = '#f0fdf4';
            issueScanBanner.style.borderColor = '#bbf7d0';
            issueScanBanner.style.color = '#166534';
        }
        issueScanBanner.innerHTML = html;
    }

    function openIssueDrawer(reqId) {
        if (!issueDrawerOverlay) return;
        fetch(`viros_api/viros_rm_requisition.php?action=get&id=${reqId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load requisition.', 'error');
                    return;
                }
                const d = res.data;
                document.getElementById('issueReqId').value = d.id;
                document.getElementById('issueDrawerTitle').textContent = `Scan & Issue RM — ${d.req_no}`;
                document.getElementById('issueReqSummary').innerHTML = `
                    <strong>${escHtml(d.req_no)}</strong> &bull; Part: <strong>${escHtml(d.part_number)}</strong> (${escHtml(d.bom_code)}) &bull;
                    Target: <strong>${parseFloat(d.target_pcb_qty)} PCBs</strong> &bull;
                    Floor: <strong>${escHtml(d.target_floor)}</strong> &bull;
                    Customer: <strong>${escHtml(d.customer_name || d.customer_code)}</strong>
                `;

                const scanBlock = document.getElementById('issueScanBlock');
                if (scanBlock) scanBlock.style.display = d.req_status === 'issued' ? 'none' : 'block';
                if (issueScanBanner) issueScanBanner.style.display = 'none';
                if (issueConfirmBox) issueConfirmBox.style.display = 'none';
                if (issueScanInput) issueScanInput.value = '';

                const items = d.items || [];
                issueItemsBody.innerHTML = items.map(it => {
                    const reqQ = parseFloat(it.required_qty || 0);
                    const issQ = parseFloat(it.issued_qty || 0);
                    const remQ = Math.max(0, reqQ - issQ);
                    const fifoStr = remQ <= 0
                        ? '<span style="color:#16a34a;font-weight:600;">Completed</span>'
                        : (it.fifo_batch
                            ? `<span style="font-family:monospace;font-weight:700;">${escHtml(it.fifo_batch)}</span> @ <span style="font-family:monospace;">${escHtml(it.fifo_bin)}</span> <span style="color:#64748b;">(Avail: ${it.fifo_avail})</span>`
                            : '<span style="color:#dc2626;">No Stock</span>');
                    return `
                        <tr>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)}</div>
                            </td>
                            <td><strong>${reqQ}</strong> ${escHtml(it.uom)}</td>
                            <td style="color:#16a34a;font-weight:600;">${issQ}</td>
                            <td style="color:${remQ > 0 ? '#d97706' : '#16a34a'};font-weight:700;">${remQ}</td>
                            <td>${fifoStr}</td>
                        </tr>
                    `;
                }).join('');

                issueDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
                if (d.req_status !== 'issued') setTimeout(() => issueScanInput?.focus(), 120);
            });
    }

    function closeIssueDrawer() {
        if (issueDrawerOverlay) issueDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function lookupIssueBatch() {
        const reqId = document.getElementById('issueReqId')?.value;
        const code = (issueScanInput?.value || '').trim();
        if (!code) {
            showIssueBanner('Please scan or enter a Batch Barcode.', true);
            return;
        }
        fetch(`viros_api/viros_rm_requisition.php?action=lookup_issue_batch&req_id=${reqId}&code=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    if (issueConfirmBox) issueConfirmBox.style.display = 'none';
                    showIssueBanner(`<strong>Notice:</strong> ${escHtml(res.message || 'Batch lookup failed.')}`, true);
                    toast(res.message || 'Batch lookup failed.', 'error');
                    if (issueScanInput) { issueScanInput.focus(); issueScanInput.select(); }
                    return;
                }
                const b = res.data.batch;
                document.getElementById('issueBatchId').value = b.id;
                if (issueQtyInput) {
                    issueQtyInput.value = res.data.suggested_qty;
                    issueQtyInput.max = Math.min(parseFloat(b.available_qty), parseFloat(res.data.remaining_req));
                }
                showIssueBanner(`<strong>${escHtml(b.batch_barcode)}</strong> &bull; ${escHtml(b.item_name)} &bull; Rack: <strong>${escHtml(b.bin_location)}</strong> &bull; Avail: <strong>${parseFloat(b.available_qty)} ${escHtml(b.uom)}</strong>`, false);
                if (issueConfirmBox) issueConfirmBox.style.display = 'block';
                setTimeout(() => { issueQtyInput?.focus(); issueQtyInput?.select(); }, 60);
            });
    }

    issueScanInput?.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); lookupIssueBatch(); }
    });
    lookupIssueBtn?.addEventListener('click', lookupIssueBatch);

    document.getElementById('confirmIssueBatchBtn')?.addEventListener('click', () => {
        const reqId = document.getElementById('issueReqId').value;
        const batchId = document.getElementById('issueBatchId').value;
        const qty = issueQtyInput?.value || '0';
        const fd = new FormData();
        fd.append('req_id', reqId);
        fd.append('batch_id', batchId);
        fd.append('issue_qty', qty);

        fetch('viros_api/viros_rm_requisition.php?action=issue_batch', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    openIssueDrawer(reqId); // Refresh kitting rows cleanly!
                } else {
                    toast(res.message || 'Issue failed.', 'error');
                }
            });
    });

    document.getElementById('closeIssueDrawerBtn')?.addEventListener('click', () => { closeIssueDrawer(); location.reload(); });
    document.getElementById('closeIssueFooterBtn')?.addEventListener('click', () => { closeIssueDrawer(); location.reload(); });
    issueDrawerOverlay?.addEventListener('click', e => { if (e.target === issueDrawerOverlay) { closeIssueDrawer(); location.reload(); } });

    tableBody?.addEventListener('click', function (e) {
        const tr = e.target.closest('tr');
        if (!tr || tr.classList.contains('empty-state-row')) return;
        const rq = JSON.parse(tr.dataset.req || '{}');
        if (e.target.closest('.btn-issue-rm')) {
            openIssueDrawer(rq.id);
        } else if (e.target.closest('.btn-delete')) {
            if (!confirm(`Delete Requisition "${rq.req_no}"?`)) return;
            const fd = new FormData();
            fd.append('id', rq.id);
            fetch('viros_api/viros_rm_requisition.php?action=delete', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) { toast(res.message, 'success'); tr.remove(); }
                    else toast(res.message || 'Delete failed.', 'error');
                });
        }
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
            const rSt = (tr.dataset.status || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!st || rSt === st);
            tr.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (paginationInfo) {
            paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> Requisitions`;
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

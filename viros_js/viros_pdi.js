/**
 * iEMS - Pre-Dispatch Inspection (PDI) JS
 * File: viros_js/viros_pdi.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const drawerOverlay = document.getElementById('pdiDrawerOverlay');
    const viewOverlay   = document.getElementById('viewPdiDrawerOverlay');
    const pdiForm       = document.getElementById('pdiForm');
    const scanInput     = document.getElementById('pdiJobScanInput');
    const scanBanner    = document.getElementById('pdiScanBanner');
    const formArea      = document.getElementById('pdiFormArea');
    const saveBtn       = document.getElementById('savePdiBtn');

    const passedIn      = document.getElementById('pdiPassedQty');
    const rejectedIn    = document.getElementById('pdiRejectedQty');

    const searchInput    = document.getElementById('pdiSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const resetBtn       = document.getElementById('resetFiltersBtn');
    const tableBody      = document.getElementById('pdiTableBody');
    const paginationInfo = document.getElementById('paginationInfo');

    let maxPendingPdi = 0;
    let currentViewPdiId = 0;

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

    function openPdiDrawer() {
        if (!drawerOverlay) return;
        pdiForm?.reset();
        document.getElementById('pdiDate').value = new Date().toISOString().slice(0, 10);
        if (scanBanner) scanBanner.style.display = 'none';
        if (formArea) formArea.style.display = 'none';
        if (saveBtn) saveBtn.style.display = 'none';
        if (window.VirosDropdown && pdiForm) window.VirosDropdown.sync(pdiForm);

        fetch('viros_api/viros_pdi.php?action=next_code')
            .then(r => r.json())
            .then(d => { if (d.status && d.next_code) document.getElementById('pdiNo').value = d.next_code; })
            .catch(() => {});

        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        setTimeout(() => scanInput?.focus(), 120);
    }

    function closePdiDrawer() {
        if (drawerOverlay) drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('newPdiBtn')?.addEventListener('click', openPdiDrawer);
    document.getElementById('closePdiDrawerBtn')?.addEventListener('click', closePdiDrawer);
    document.getElementById('cancelPdiDrawerBtn')?.addEventListener('click', closePdiDrawer);
    drawerOverlay?.addEventListener('click', e => { if (e.target === drawerOverlay) closePdiDrawer(); });

    function lookupJobCard() {
        const code = (scanInput?.value || '').trim();
        if (!code) { showBanner('Please scan or enter Job Card / Req No.', true); return; }

        fetch(`viros_api/viros_pdi.php?action=lookup_jobcard&code=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    if (formArea) formArea.style.display = 'none';
                    if (saveBtn) saveBtn.style.display = 'none';
                    showBanner(`<strong>Notice:</strong> ${escHtml(res.message || 'Lookup failed.')}`, true);
                    toast(res.message || 'Lookup failed.', 'error');
                    scanInput?.focus();
                    scanInput?.select();
                    return;
                }
                const d = res.data;
                const job = d.job;
                maxPendingPdi = parseFloat(d.pending_pdi_qty || 0);
                document.getElementById('pdiReqId').value = job.id;
                passedIn.value = maxPendingPdi;
                passedIn.max = maxPendingPdi;
                rejectedIn.value = 0;
                rejectedIn.max = maxPendingPdi;

                showBanner(`<strong>${escHtml(job.req_no)}</strong> &bull; ${escHtml(job.part_number)} &bull; MES OK: <strong>${d.mes_final_ok}</strong> &bull; Already PDI: <strong>${d.already_pdi_qty}</strong> &bull; Pending PDI: <strong>${maxPendingPdi} PCBs</strong>`, false);
                if (formArea) formArea.style.display = 'block';
                if (saveBtn) saveBtn.style.display = 'inline-flex';
                setTimeout(() => { passedIn?.focus(); passedIn?.select(); }, 60);
            })
            .catch(() => toast('Network error.', 'error'));
    }

    scanInput?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); lookupJobCard(); } });
    document.getElementById('lookupPdiJobBtn')?.addEventListener('click', lookupJobCard);

    rejectedIn?.addEventListener('input', function () {
        const r = Math.min(maxPendingPdi, Math.max(0, parseFloat(this.value || 0)));
        if (parseFloat(this.value || 0) > maxPendingPdi) this.value = r;
        passedIn.value = Math.max(0, parseFloat((maxPendingPdi - r).toFixed(4)));
    });
    passedIn?.addEventListener('input', function () {
        const p = Math.min(maxPendingPdi, Math.max(0, parseFloat(this.value || 0)));
        if (parseFloat(this.value || 0) > maxPendingPdi) this.value = p;
        rejectedIn.value = Math.max(0, parseFloat((maxPendingPdi - p).toFixed(4)));
    });

    pdiForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

        fetch('viros_api/viros_pdi.php?action=save', { method: 'POST', body: new FormData(pdiForm) })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closePdiDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(res.message || 'Save failed.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Submit PDI Inspection'; } });
    });

    function openViewPdi(id) {
        fetch(`viros_api/viros_pdi.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) { toast('Failed to load PDI.', 'error'); return; }
                const d = res.data;
                currentViewPdiId = d.id;
                document.getElementById('viewPdiTitle').textContent = `PDI Report — ${d.pdi_no}`;
                document.getElementById('viewPdiBody').innerHTML = `
                    <div class="cust-view-block">
                        <div class="cust-view-block-header">PDI Summary</div>
                        <div class="cust-view-grid">
                            <div class="cust-view-cell"><span class="cust-view-lbl">PDI No</span><span class="cust-view-txt" style="font-family:monospace;font-weight:700;">${escHtml(d.pdi_no)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Date</span><span class="cust-view-txt">${escHtml(d.pdi_date_str)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Job Card</span><span class="cust-view-txt" style="font-family:monospace;font-weight:600;">${escHtml(d.req_no)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Customer PO</span><span class="cust-view-txt">${escHtml(d.po_number || 'Direct BOM')}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Part Number</span><span class="cust-view-txt" style="font-family:monospace;font-weight:600;">${escHtml(d.part_number)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Customer</span><span class="cust-view-txt">${escHtml(d.customer_name || d.customer_code)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">PDI Passed</span><span class="cust-view-txt" style="color:#16a34a;font-weight:700;">${parseFloat(d.passed_qty)} PCBs</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">PDI Rejected</span><span class="cust-view-txt" style="color:#dc2626;font-weight:700;">${parseFloat(d.rejected_qty)} PCBs</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Visual / Func / Solder</span><span class="cust-view-txt">${escHtml(d.visual_check)} / ${escHtml(d.functional_check)} / ${escHtml(d.solder_joint_check)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Inspector</span><span class="cust-view-txt">${escHtml(d.inspector_name || d.created_by || '-')}</span></div>
                            <div class="cust-view-cell full-span"><span class="cust-view-lbl">Remarks / Rej Reason</span><span class="cust-view-txt">${escHtml([d.rej_reason, d.remarks].filter(Boolean).join(' — ') || '-')}</span></div>
                        </div>
                    </div>
                `;
                viewOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            });
    }

    function closeViewPdi() {
        if (viewOverlay) viewOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }
    document.getElementById('closeViewPdiBtn')?.addEventListener('click', closeViewPdi);
    document.getElementById('closeViewPdiFooterBtn')?.addEventListener('click', closeViewPdi);
    viewOverlay?.addEventListener('click', e => { if (e.target === viewOverlay) closeViewPdi(); });
    document.getElementById('printFromViewPdiBtn')?.addEventListener('click', () => {
        if (currentViewPdiId) printPdiCertificate(currentViewPdiId);
    });

    function renderCode128Svg(text, height = 28) {
        const patterns = [
            '11011001100', '11001101100', '11001100110', '10010011000', '10010001100', '10001001100', '10011001000', '10011000100',
            '10001100100', '11001001000', '11001000100', '11000100100', '10110011100', '10011011100', '10011001110', '10111001100',
            '10011101100', '10011100110', '11001110010', '11001011100', '11001001110', '11011100100', '11001110100', '11101101110',
            '11101001100', '11100101100', '11100100110', '11101100100', '11100110100', '11100110010', '11011011000', '11011000110',
            '11000110110', '10100011000', '10001011000', '10001000110', '10110001000', '10001101000', '10001100010', '11010001000',
            '11000101000', '11000100010', '10110111000', '10110001110', '10001101110', '10111011000', '10111000110', '10001110110',
            '11101110110', '11010001110', '11000101110', '11011101000', '11011100010', '11011101110', '11101011000', '11101000110',
            '11100010110', '11101101000', '11101100010', '11100011010', '11101111010', '11001000010', '11110001010', '10100110000',
            '10100001100', '10010110000', '10010000110', '10000101100', '10000100110', '10110010000', '10110000100', '10011010000',
            '10011000010', '10000110100', '10000110010', '11000010010', '11001010000', '11110111010', '11000010100', '10001111010',
            '10100111100', '10010111100', '10010011110', '10111100100', '10011110100', '10011110010', '11110100100', '11110010100',
            '11110010010', '11011011110', '11011110110', '11110110110', '10101111000', '10100011110', '10001011110', '10111101000',
            '10111100010', '11110101000', '11110100010', '10111011110', '10111101110', '11101011110', '11110101110', '11010000100',
            '11010010000', '11010011100', '1100011101011'
        ];
        const str = String(text || 'PDI');
        let codes = [104], sum = 104;
        for (let i = 0; i < str.length; i++) {
            const c = Math.max(0, Math.min(95, str.charCodeAt(i) - 32));
            codes.push(c);
            sum += c * (i + 1);
        }
        codes.push(sum % 103); codes.push(106);
        const bits = codes.map(c => patterns[c]).join('');
        const quiet = 10, totalW = bits.length + quiet * 2;
        let bars = '';
        for (let i = 0; i < bits.length; i++) {
            if (bits[i] === '1') bars += `<rect x="${quiet + i}" y="0" width="1" height="${height}" fill="#111827"/>`;
        }
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${totalW} ${height}" width="180" height="${height}" shape-rendering="crispEdges">${bars}</svg>`;
    }

    function printPdiCertificate(id) {
        fetch(`viros_api/viros_pdi.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) { toast('Unable to print PDI.', 'error'); return; }
                const d = res.data;
                const barcodeSvg = renderCode128Svg(d.pdi_no, 28);
                const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
                const w = window.open('', '_blank', 'width=900,height=700');
                if (!w) { toast('Popup blocked.', 'error'); return; }
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>PDI Certificate - ${escHtml(d.pdi_no)} - IntegralEMS</title>
                        <style>
                            @page { size: A4 portrait; margin: 14mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 11px; margin: 0; padding: 12px; }
                            .hdr { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 14px; }
                            .hdr-brand { display: flex; align-items: center; gap: 10px; }
                            .hdr-logo { height: 34px; width: auto; object-fit: contain; }
                            .co { font-size: 14px; font-weight: 700; letter-spacing: 0.2px; }
                            .sub { font-size: 11px; font-weight: 600; color: #1e293b; margin-top: 2px; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
                            th, td { border: 1px solid #374151; padding: 6px 8px; text-align: left; }
                            th { background: #f3f4f6; font-weight: bold; font-size: 10px; }
                            .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; margin: 12px 0 6px 0; }
                            .sign-table td { height: 55px; vertical-align: bottom; text-align: center; font-weight: bold; width: 33.33%; }
                            @media print { body { padding: 0; } }
                        </style>
                    </head>
                    <body>
                        <div class="hdr">
                            <div class="hdr-brand">
                                <img src="${logoUrl}" class="hdr-logo" alt="IntegralEMS" onerror="this.style.display='none'">
                                <div>
                                    <div class="co">IntegralEMS</div>
                                    <div class="sub">Pre-Dispatch Inspection (PDI) Certificate</div>
                                </div>
                            </div>
                            <div style="text-align:right;font-size:10px;color:#475569;line-height:1.45;">
                                <div><strong>PDI No:</strong> ${escHtml(d.pdi_no)}</div>
                                <div><strong>PDI Date:</strong> ${escHtml(d.pdi_date_str || '-')} | <strong>Printed:</strong> ${new Date().toLocaleDateString()}</div>
                            </div>
                        </div>
                        <div class="section-title">1. Inspection &amp; Job Card Details</div>
                        <table>
                            <tr>
                                <th style="width:18%;">PDI No</th>
                                <td style="width:32%;">${barcodeSvg}</td>
                                <th style="width:18%;">PDI Date</th>
                                <td style="width:32%;">${escHtml(d.pdi_date_str)}</td>
                            </tr>
                            <tr>
                                <th>Job Card / Req No</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(d.req_no)}</td>
                                <th>Customer PO</th>
                                <td style="font-family:monospace;">${escHtml(d.po_number || 'Direct BOM')}</td>
                            </tr>
                            <tr>
                                <th>Part Number</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(d.part_number)}${d.part_name ? ' &mdash; ' + escHtml(d.part_name) : ''}</td>
                                <th>Customer</th>
                                <td>${escHtml(d.customer_name || d.customer_code)}</td>
                            </tr>
                        </table>
                        <div class="section-title">2. Inspection Results &amp; Checkpoints</div>
                        <table>
                            <tr>
                                <th style="width:25%;">Lot Offered</th>
                                <td>${parseFloat(d.available_qty)} PCBs</td>
                                <th style="width:25%;">PDI Passed Qty</th>
                                <td style="color:#166534;font-weight:bold;">${parseFloat(d.passed_qty)} PCBs</td>
                            </tr>
                            <tr>
                                <th>PDI Rejected Qty</th>
                                <td style="color:#b91c1c;font-weight:bold;">${parseFloat(d.rejected_qty)} PCBs</td>
                                <th>Inspector</th>
                                <td>${escHtml(d.inspector_name || d.created_by || '-')}</td>
                            </tr>
                            <tr>
                                <th>Visual Check</th>
                                <td><strong>${escHtml(d.visual_check)}</strong></td>
                                <th>Functional Check</th>
                                <td><strong>${escHtml(d.functional_check)}</strong></td>
                            </tr>
                            <tr>
                                <th>Solder Joint Check</th>
                                <td><strong>${escHtml(d.solder_joint_check)}</strong></td>
                                <th>Rejection Reason</th>
                                <td>${escHtml(d.rej_reason || '-')}</td>
                            </tr>
                            <tr>
                                <th>Remarks</th>
                                <td colspan="3">${escHtml(d.remarks || '-')}</td>
                            </tr>
                        </table>
                        <div class="section-title">3. Quality Release Sign-Off</div>
                        <table class="sign-table">
                            <tr>
                                <td>PDI Inspector (${escHtml(d.inspector_name || 'QC')})</td>
                                <td>QA Manager</td>
                                <td>FG / Packing Ack</td>
                            </tr>
                        </table>
                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            });
    }

    tableBody?.addEventListener('click', function (e) {
        const viewBtn  = e.target.closest('.btn-view-pdi');
        const printBtn = e.target.closest('.btn-print-pdi');
        if (viewBtn) openViewPdi(viewBtn.dataset.id);
        else if (printBtn) printPdiCertificate(printBtn.dataset.id);
    });

    function filterRows() {
        if (!tableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let count = 0;
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust);
            tr.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (paginationInfo) paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> Inspections`;
    }

    searchInput?.addEventListener('input', filterRows);
    customerFilter?.addEventListener('change', filterRows);
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (window.VirosDropdown) window.VirosDropdown.sync(document);
        filterRows();
    });

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['PDI No', 'PDI Date', 'Job / Req No', 'PO Number', 'Part Number', 'Customer', 'Passed Qty', 'Rejected Qty', 'Inspector']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.pdi || '{}');
            csv.push([
                d.pdi_no || '',
                d.pdi_date_str || '',
                d.req_no || '',
                d.po_number || '',
                d.part_number || '',
                d.customer || '',
                d.passed_qty || 0,
                d.rejected_qty || 0,
                d.inspector || ''
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_pdi_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });
});

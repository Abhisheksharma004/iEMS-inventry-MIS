/**
 * iEMS - MES Barcode Station JS
 * File: viros_js/viros_mes.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const drawerOverlay = document.getElementById('mesDrawerOverlay');
    const scanInput     = document.getElementById('mesJobScanInput');
    const scanBanner    = document.getElementById('mesScanBanner');
    const detailsArea   = document.getElementById('mesJobDetailsArea');
    const stagesBody    = document.getElementById('mesStagesBody');
    const stageForm     = document.getElementById('mesStageForm');
    const reworkForm    = document.getElementById('mesReworkForm');

    const searchInput    = document.getElementById('mesSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const stageFilter    = document.getElementById('stageFilter');
    const resetBtn       = document.getElementById('resetFiltersBtn');
    const tableBody      = document.getElementById('mesTableBody');
    const paginationInfo = document.getElementById('paginationInfo');

    let currentJob = null;
    let currentStageRemaining = 0;
    let currentReworkPending = 0;
    let isViewOnlyMode = false;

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

    function openMesDrawer(viewOnly = false) {
        if (!drawerOverlay) return;
        isViewOnlyMode = !!viewOnly;
        const scanLookupBlock = document.getElementById('mesScanLookupBlock');
        if (scanLookupBlock) scanLookupBlock.style.display = isViewOnlyMode ? 'none' : 'block';
        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (scanInput) scanInput.value = '';
        if (scanBanner) scanBanner.style.display = 'none';
        if (detailsArea) detailsArea.style.display = 'none';
        if (stageForm) stageForm.style.display = 'none';
        if (reworkForm) reworkForm.style.display = 'none';
        if (!isViewOnlyMode) setTimeout(() => scanInput?.focus(), 120);
    }

    function closeMesDrawer() {
        if (drawerOverlay) drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('scanJobCardBtn')?.addEventListener('click', () => openMesDrawer(false));
    tableBody?.addEventListener('click', function (e) {
        const viewBtn  = e.target.closest('.btn-view-job');
        const printBtn = e.target.closest('.btn-print-mes');
        if (viewBtn) {
            const reqNo = viewBtn.dataset.reqNo;
            if (!reqNo) return;
            openMesDrawer(true);
            if (scanInput) scanInput.value = reqNo;
            lookupJobCard(reqNo);
        } else if (printBtn) {
            const reqNo = printBtn.dataset.reqNo;
            if (reqNo) printMesReport(reqNo);
        }
    });
    document.getElementById('closeMesDrawerBtn')?.addEventListener('click', () => { closeMesDrawer(); location.reload(); });
    document.getElementById('closeMesFooterBtn')?.addEventListener('click', () => { closeMesDrawer(); location.reload(); });
    drawerOverlay?.addEventListener('click', e => { if (e.target === drawerOverlay) { closeMesDrawer(); location.reload(); } });

    function selectStageForEntry(st) {
        if (!stageForm) return;
        if (reworkForm) reworkForm.style.display = 'none';
        currentStageRemaining = parseFloat(st.remaining_qty || 0);
        document.getElementById('mesProcessCode').value = st.process_code;
        document.getElementById('mesStageFormTitle').textContent = `Log Output — [${st.stage}] ${st.process_name} (Available: ${currentStageRemaining})`;
        document.getElementById('mesOkQty').value = currentStageRemaining;
        document.getElementById('mesOkQty').max = currentStageRemaining;
        document.getElementById('mesReworkQty').value = 0;
        document.getElementById('mesReworkQty').max = currentStageRemaining;
        document.getElementById('mesRejQty').value = 0;
        document.getElementById('mesRejQty').max = currentStageRemaining;
        document.getElementById('mesRejReason').value = '';
        stageForm.style.display = 'block';
        setTimeout(() => document.getElementById('mesOkQty')?.focus(), 60);
    }

    function selectStageForRework(st) {
        if (!reworkForm) return;
        if (stageForm) stageForm.style.display = 'none';
        currentReworkPending = parseFloat(st.pending_rework || 0);
        document.getElementById('rwProcessCode').value = st.process_code;
        document.getElementById('mesReworkFormTitle').textContent = `Rework / Scrap — [${st.stage}] ${st.process_name} (Pending Rework: ${currentReworkPending})`;
        document.getElementById('rwOkQty').value = currentReworkPending;
        document.getElementById('rwOkQty').max = currentReworkPending;
        document.getElementById('rwScrapQty').value = 0;
        document.getElementById('rwScrapQty').max = currentReworkPending;
        document.getElementById('rwNotes').value = '';
        reworkForm.style.display = 'block';
        setTimeout(() => document.getElementById('rwOkQty')?.focus(), 60);
    }

    document.getElementById('cancelRwBtn')?.addEventListener('click', () => {
        if (reworkForm) reworkForm.style.display = 'none';
    });
    document.getElementById('rwScrapQty')?.addEventListener('input', function () {
        const sc = Math.min(currentReworkPending, Math.max(0, parseFloat(this.value || 0)));
        if (parseFloat(this.value || 0) > currentReworkPending) this.value = sc;
        document.getElementById('rwOkQty').value = Math.max(0, parseFloat((currentReworkPending - sc).toFixed(4)));
    });
    document.getElementById('rwOkQty')?.addEventListener('input', function () {
        const ok = Math.min(currentReworkPending, Math.max(0, parseFloat(this.value || 0)));
        if (parseFloat(this.value || 0) > currentReworkPending) this.value = ok;
        const scEl = document.getElementById('rwScrapQty');
        if (ok + parseFloat(scEl.value || 0) > currentReworkPending) {
            scEl.value = Math.max(0, parseFloat((currentReworkPending - ok).toFixed(4)));
        }
    });

    function rebalanceStageQtys(changedField) {
        const okEl  = document.getElementById('mesOkQty');
        const rwEl  = document.getElementById('mesReworkQty');
        const rejEl = document.getElementById('mesRejQty');
        if (!okEl || !rwEl || !rejEl) return;

        let ok  = Math.max(0, parseFloat(okEl.value || 0));
        let rw  = Math.max(0, parseFloat(rwEl.value || 0));
        let rej = Math.max(0, parseFloat(rejEl.value || 0));

        if (changedField === 'rw' || changedField === 'rej') {
            if (rw + rej > currentStageRemaining) {
                if (changedField === 'rw') { rw = Math.min(currentStageRemaining, rw); rej = Math.max(0, currentStageRemaining - rw); }
                else { rej = Math.min(currentStageRemaining, rej); rw = Math.max(0, currentStageRemaining - rej); }
            }
            ok = Math.max(0, currentStageRemaining - rw - rej);
        } else {
            ok = Math.min(currentStageRemaining, ok);
            const left = Math.max(0, currentStageRemaining - ok);
            if (rw + rej > left) {
                rw = Math.min(rw, left);
                rej = Math.max(0, left - rw);
            }
        }
        okEl.value  = parseFloat(ok.toFixed(4));
        rwEl.value  = parseFloat(rw.toFixed(4));
        rejEl.value = parseFloat(rej.toFixed(4));
    }

    document.getElementById('mesReworkQty')?.addEventListener('input', () => rebalanceStageQtys('rw'));
    document.getElementById('mesRejQty')?.addEventListener('input', () => rebalanceStageQtys('rej'));
    document.getElementById('mesOkQty')?.addEventListener('input', () => rebalanceStageQtys('ok'));

    function lookupJobCard(overrideCode = '') {
        const code = (overrideCode || scanInput?.value || '').trim();
        if (!code) {
            if (scanBanner) { scanBanner.textContent = 'Please scan or enter a Job Card / Req No.'; scanBanner.style.display = 'block'; }
            return;
        }
        fetch(`viros_api/viros_mes.php?action=lookup_jobcard&code=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    if (detailsArea) detailsArea.style.display = 'none';
                    if (scanBanner) { scanBanner.textContent = res.message || 'Job Card not found.'; scanBanner.style.display = 'block'; }
                    toast(res.message || 'Lookup failed.', 'error');
                    scanInput?.focus();
                    scanInput?.select();
                    return;
                }
                if (scanBanner) scanBanner.style.display = 'none';
                const job = res.data.job;
                const stages = res.data.stages || [];
                currentJob = job;

                document.getElementById('mesReqId').value = job.id;
                document.getElementById('mesDrawerTitle').textContent = isViewOnlyMode
                    ? `Production Summary — ${job.req_no}`
                    : `MES Station — ${job.req_no}`;
                document.getElementById('mesJobSummary').innerHTML = `
                    <strong>${escHtml(job.req_no)}</strong> &bull;
                    Part: <strong>${escHtml(job.part_number)}</strong>${job.part_name ? ' (' + escHtml(job.part_name) + ')' : ''} &bull;
                    Target: <strong>${parseFloat(job.target_pcb_qty)} PCBs</strong> &bull;
                    Floor: <strong>${escHtml(job.target_floor)}</strong> &bull;
                    PO: <strong>${escHtml(job.po_number || 'Direct BOM')}</strong> &bull;
                    Customer: <strong>${escHtml(job.customer_name || job.customer_code)}</strong>
                `;

                if (stages.length === 0) {
                    stagesBody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:#94a3b8;">No Process Routing found in Part Master for this PCB.</td></tr>';
                    stageForm.style.display = 'none';
                } else {
                    stagesBody.innerHTML = stages.map(st => {
                        const done = st.remaining_qty <= 0;
                        const waitingPrev = st.stage_input <= 0 && st.remaining_qty <= 0 && st.logged_ok <= 0 && st.logged_rej <= 0 && (st.logged_rw || 0) <= 0;
                        const hasRework = (st.pending_rework || 0) > 0;
                        const rwCell = hasRework
                            ? `<span style="color:#d97706;font-weight:700;">${st.pending_rework}</span> <span style="font-size:9px;color:#b45309;">(Pend)</span>`
                            : ((st.logged_rw || 0) > 0
                                ? `<span style="color:#16a34a;font-weight:700;">${st.logged_rw}</span> <span style="font-size:9px;color:#64748b;">(Done)</span>`
                                : '<span style="color:#64748b;font-weight:700;">0</span>');
                        const rejCell = (st.scrapped_qty || 0) > 0
                            ? `<span style="color:#dc2626;font-weight:700;">${st.scrapped_qty}</span>`
                            : '<span style="color:#64748b;font-weight:700;">0</span>';
                        let actionHtml = '';
                        if (isViewOnlyMode) {
                            if (hasRework) actionHtml = `<span style="color:#d97706;font-weight:600;font-size:10px;">Rework Pending</span>`;
                            else if (!done) actionHtml = `<span style="color:#0284c7;font-weight:600;font-size:10px;">In Progress</span>`;
                            else if (waitingPrev) actionHtml = `<span style="color:#94a3b8;font-size:10px;">Waiting Prev</span>`;
                            else actionHtml = `<span style="color:#16a34a;font-weight:600;font-size:10px;">Completed</span>`;
                        } else {
                            if (hasRework) {
                                actionHtml += `<button type="button" class="cust-btn cust-btn-secondary btn-rework-stage" style="height:22px;font-size:10px;padding:0 7px;margin-right:4px;color:#b45309;border-color:#fde68a;background:#fffbeb;">Rework</button>`;
                            }
                            if (!done) {
                                actionHtml += `<button type="button" class="cust-btn cust-btn-primary btn-log-stage" style="height:22px;font-size:10px;padding:0 8px;">Log Entry</button>`;
                            } else if (waitingPrev) {
                                actionHtml += `<span style="color:#94a3b8;font-size:10px;">Waiting Prev</span>`;
                            } else if (!hasRework) {
                                actionHtml += `<span style="color:#16a34a;font-weight:600;font-size:10px;">Completed</span>`;
                            }
                        }
                        return `
                            <tr data-stage='${escHtml(JSON.stringify(st))}'>
                                <td style="font-weight:700;">${st.sequence_order}</td>
                                <td><span class="cust-badge" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-size:9.5px;padding:1px 5px;">${escHtml(st.stage)}</span></td>
                                <td style="font-weight:600;">${escHtml(st.process_name)}</td>
                                <td style="color:#16a34a;font-weight:700;">${st.logged_ok}</td>
                                <td>${rwCell}</td>
                                <td>${rejCell}</td>
                                <td style="font-weight:700;color:${done ? '#16a34a' : '#d97706'};">${st.remaining_qty}</td>
                                <td style="text-align:right;white-space:nowrap;">${actionHtml}</td>
                            </tr>
                        `;
                    }).join('');

                    if (reworkForm) reworkForm.style.display = 'none';
                    const firstOpen = !isViewOnlyMode ? stages.find(s => s.remaining_qty > 0) : null;
                    if (firstOpen) selectStageForEntry(firstOpen);
                    else stageForm.style.display = 'none';
                }

                if (detailsArea) detailsArea.style.display = 'block';
                const prBtn = document.getElementById('printMesReportBtn');
                if (prBtn) prBtn.style.display = 'inline-flex';
            })
            .catch(() => toast('Network error loading Job Card.', 'error'));
    }

    function renderCode128Svg(text, height = 30) {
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
        const str = String(text || 'REQ');
        let codes = [104];
        let sum = 104;
        for (let i = 0; i < str.length; i++) {
            const c = Math.max(0, Math.min(95, str.charCodeAt(i) - 32));
            codes.push(c);
            sum += c * (i + 1);
        }
        codes.push(sum % 103);
        codes.push(106);
        const bits = codes.map(c => patterns[c]).join('');
        const quiet = 10;
        const totalW = bits.length + quiet * 2;
        let bars = '';
        for (let i = 0; i < bits.length; i++) {
            if (bits[i] === '1') bars += `<rect x="${quiet + i}" y="0" width="1" height="${height}" fill="#111827"/>`;
        }
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${totalW} ${height}" width="180" height="${height}" shape-rendering="crispEdges">${bars}</svg>`;
    }

    function printMesReport(reqNo) {
        if (!reqNo) return;
        fetch(`viros_api/viros_mes.php?action=lookup_jobcard&code=${encodeURIComponent(reqNo)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Unable to load MES report.', 'error');
                    return;
                }
                const job = res.data.job;
                const stages = res.data.stages || [];
                const barcodeSvg = renderCode128Svg(job.req_no, 28);
                const lastStage = stages.length ? stages[stages.length - 1] : null;
                const finalOk = lastStage ? lastStage.logged_ok : 0;
                const targetQty = parseFloat(job.target_pcb_qty || 0);
                const yieldPct = targetQty > 0 ? ((finalOk / targetQty) * 100).toFixed(1) : '0.0';

                const stageRows = stages.map(st => {
                    const rwTxt = st.pending_rework > 0
                        ? `${st.pending_rework} Pending`
                        : ((st.logged_rw || 0) > 0 ? `${st.logged_rw} Done` : '0');
                    const statusTxt = st.pending_rework > 0
                        ? 'Rework Pending'
                        : (st.remaining_qty <= 0 && st.stage_input > 0 ? 'Completed' : (st.stage_input <= 0 ? 'Waiting Prev' : 'In Progress'));
                    return `
                        <tr>
                            <td style="text-align:center;font-weight:bold;">${st.sequence_order}</td>
                            <td style="font-weight:bold;">${escHtml(st.stage)}</td>
                            <td>${escHtml(st.process_name)}</td>
                            <td style="text-align:right;">${st.stage_input}</td>
                            <td style="text-align:right;font-weight:bold;color:#166534;">${st.logged_ok}</td>
                            <td style="text-align:center;">${rwTxt}</td>
                            <td style="text-align:right;color:#b91c1c;font-weight:bold;">${st.scrapped_qty || 0}</td>
                            <td style="text-align:right;">${st.remaining_qty}</td>
                            <td style="text-align:center;">${statusTxt}</td>
                        </tr>
                    `;
                }).join('');

                const w = window.open('', '_blank', 'width=940,height=720');
                if (!w) { toast('Popup blocked. Allow popups to print.', 'error'); return; }
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>MES Production Report - ${escHtml(job.req_no)}</title>
                        <style>
                            @page { size: A4 portrait; margin: 13mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 10.5px; margin: 0; padding: 10px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
                            .cert-header h1 { font-size: 16px; margin: 0 0 3px 0; text-transform: uppercase; letter-spacing: 0.4px; }
                            .cert-header p { font-size: 10.5px; margin: 0; color: #4b5563; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
                            th, td { border: 1px solid #374151; padding: 5px 7px; text-align: left; vertical-align: middle; }
                            th { background-color: #f3f4f6; font-weight: bold; font-size: 10px; }
                            .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; margin: 12px 0 6px 0; color: #111827; }
                            .sign-table td { height: 55px; vertical-align: bottom; text-align: center; font-weight: bold; width: 33.33%; }
                            @media print { body { padding: 0; } }
                        </style>
                    </head>
                    <body>
                        <div class="cert-header">
                            <h1>MES PRODUCTION &amp; STAGE YIELD REPORT</h1>
                            <p>VIROS iEMS &bull; PCB Manufacturing MES &amp; Floor Tracking</p>
                        </div>

                        <div class="section-title">1. Job Card &amp; Production Summary</div>
                        <table>
                            <tr>
                                <th style="width:18%;">Job Card / Req No</th>
                                <td style="width:32%;">${barcodeSvg}</td>
                                <th style="width:18%;">Job Card Date</th>
                                <td style="width:32%;">${escHtml(job.req_date_str || '-')}</td>
                            </tr>
                            <tr>
                                <th>Customer</th>
                                <td>${escHtml(job.customer_name || job.customer_code)} (${escHtml(job.customer_code)})</td>
                                <th>Target Floor</th>
                                <td style="font-weight:bold;">${escHtml(job.target_floor || '-')}</td>
                            </tr>
                            <tr>
                                <th>Part Number</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(job.part_number)}${job.part_name ? ' &mdash; ' + escHtml(job.part_name) : ''}</td>
                                <th>Customer PO</th>
                                <td style="font-family:monospace;">${escHtml(job.po_number || 'Direct BOM')}</td>
                            </tr>
                            <tr>
                                <th>Target PCB Qty</th>
                                <td><strong>${targetQty} PCBs</strong></td>
                                <th>Final OK &amp; Yield</th>
                                <td><strong style="color:#166534;">${finalOk} PCBs</strong> (${yieldPct}%)</td>
                            </tr>
                        </table>

                        <div class="section-title">2. Stage-by-Stage Production, Rework &amp; Scrap Summary</div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:28px;text-align:center;">Seq</th>
                                    <th style="width:42px;">Stage</th>
                                    <th>Process / Operation</th>
                                    <th style="width:48px;text-align:right;">Input</th>
                                    <th style="width:48px;text-align:right;">OK Qty</th>
                                    <th style="width:72px;text-align:center;">Rework</th>
                                    <th style="width:55px;text-align:right;">Rej/Scrap</th>
                                    <th style="width:55px;text-align:right;">Rem</th>
                                    <th style="width:82px;text-align:center;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${stageRows || '<tr><td colspan="9" style="text-align:center;">No stages.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">3. Floor &amp; Quality Sign-Off</div>
                        <table class="sign-table">
                            <tr>
                                <td>Production Supervisor (${escHtml(job.target_floor || 'Floor')})</td>
                                <td>In-Process Quality (QC)</td>
                                <td>PDI / Packing Handover</td>
                            </tr>
                        </table>

                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            })
            .catch(() => toast('Error generating MES report.', 'error'));
    }

    document.getElementById('printMesReportBtn')?.addEventListener('click', () => {
        if (currentJob?.req_no) printMesReport(currentJob.req_no);
    });

    scanInput?.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); lookupJobCard(); }
    });
    document.getElementById('lookupJobBtn')?.addEventListener('click', () => lookupJobCard());

    stagesBody?.addEventListener('click', function (e) {
        const logBtn = e.target.closest('.btn-log-stage');
        const rwBtn  = e.target.closest('.btn-rework-stage');
        if (!logBtn && !rwBtn) return;
        const tr = (logBtn || rwBtn).closest('tr');
        const st = JSON.parse(tr.dataset.stage || '{}');
        if (!st.process_code) return;
        if (rwBtn) selectStageForRework(st);
        else selectStageForEntry(st);
    });

    reworkForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('saveRwBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

        const fd = new FormData(reworkForm);
        fd.append('req_id', document.getElementById('mesReqId').value);

        fetch('viros_api/viros_mes.php?action=log_rework', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    if (currentJob?.req_no) lookupJobCard(currentJob.req_no);
                } else {
                    toast(res.message || 'Failed to save rework.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Save Rework'; } });
    });

    stageForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('saveMesStageBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

        const fd = new FormData(stageForm);
        fd.append('req_id', document.getElementById('mesReqId').value);

        fetch('viros_api/viros_mes.php?action=log_stage', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    if (currentJob?.req_no) lookupJobCard(currentJob.req_no);
                } else {
                    toast(res.message || 'Failed to save stage log.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Save Stage Production'; } });
    });

    function filterRows() {
        if (!tableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const stg = (stageFilter?.value || '').trim().toLowerCase();
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let count = 0;
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rStg = (tr.dataset.stage || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!stg || rStg === stg);
            tr.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (paginationInfo) paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> Job Cards`;
    }

    searchInput?.addEventListener('input', filterRows);
    customerFilter?.addEventListener('change', filterRows);
    stageFilter?.addEventListener('change', filterRows);
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (stageFilter) stageFilter.value = '';
        if (window.VirosDropdown) window.VirosDropdown.sync(document);
        filterRows();
    });

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['Job / Req No', 'Date', 'Floor', 'Part Number', 'Customer', 'PO Number', 'Target PCB Qty', 'Stages Summary', 'Final OK', 'In Rework', 'Rejected', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.job || '{}');
            csv.push([
                d.req_no || '',
                d.req_date_str || '',
                d.target_floor || '',
                d.part_number || '',
                d.customer || '',
                d.po_number || '',
                d.target_pcb_qty || 0,
                d.stages_summary || '',
                d.final_ok || 0,
                d.pending_rw || 0,
                d.total_scrap || 0,
                d.status || ''
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_mes_production_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });
});

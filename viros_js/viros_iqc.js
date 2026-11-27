/**
 * iEMS - IQC Inspection JS
 * File: viros_js/viros_iqc.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const iqcDrawerOverlay = document.getElementById('iqcDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewIqcDrawerOverlay');
    const iqcForm = document.getElementById('iqcForm');
    const iqcItemsTableBody = document.getElementById('iqcItemsTableBody');
    const inwardIdInput = document.getElementById('iqcInwardId');
    const inwardScanInput = document.getElementById('iqcInwardScan');
    const loadInwardScanBtn = document.getElementById('loadInwardScanBtn');
    const iqcScannedInfo = document.getElementById('iqcScannedInfo');
    const iqcDetailsSection = document.getElementById('iqcDetailsSection');
    const saveIqcBtn = document.getElementById('saveIqcBtn');

    const searchInput = document.getElementById('iqcSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const decisionFilter = document.getElementById('decisionFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const iqcTableBody = document.getElementById('iqcTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentPage = 1;
    let currentViewIqc = null;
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

    function renderIqcRows(items, isResolve = false) {
        if (!iqcItemsTableBody) return;
        if (!items || items.length === 0) {
            iqcItemsTableBody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:20px;color:#94a3b8;">No items in selected Inward.</td></tr>';
            return;
        }
        iqcItemsTableBody.innerHTML = '';
        items.forEach(it => {
            const recQty = parseFloat(it.received_qty || 0);
            const sample = isResolve
                ? parseFloat(it.sample_checked_qty || 0)
                : Math.min(recQty, Math.max(1, Math.ceil(recQty * 0.05)));
            const accQty = isResolve ? parseFloat(it.accepted_qty ?? recQty) : recQty;
            const rejQty = isResolve ? parseFloat(it.rejected_qty ?? 0) : 0;
            const decVal = isResolve ? (it.decision || 'pass').toLowerCase() : 'pass';
            const reasVal = isResolve ? (it.rejection_reason || '') : '';
            const grnedQty = parseFloat(it.already_grned_qty || 0);
            const isLockedPass = isResolve && grnedQty > 0 && decVal === 'pass' && accQty <= grnedQty;

            const tr = document.createElement('tr');
            tr.className = 'iqc-check-row';
            tr.dataset.item = JSON.stringify(it);

            tr.innerHTML = `
                <td>
                    <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                    <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} &bull; ${escHtml(it.lot_batch_no || '-')}</div>
                    ${grnedQty > 0 ? `<div style="font-size:9.5px;color:#0284c7;font-weight:600;margin-top:2px;">Already in GRN: ${grnedQty}</div>` : ''}
                </td>
                <td><strong>${recQty}</strong> ${escHtml(it.uom)}</td>
                <td><input type="number" step="0.0001" min="0" class="cust-form-input row-sample" value="${sample}" style="height:28px;font-size:11px;padding:0 6px;min-width:74px;"></td>
                <td><input type="number" step="0.0001" min="${grnedQty}" max="${recQty}" class="cust-form-input row-acc" value="${accQty}" ${isLockedPass ? 'readonly' : ''} style="height:28px;font-size:11px;padding:0 6px;min-width:82px;"></td>
                <td><input type="number" step="0.0001" min="0" max="${Math.max(0, recQty - grnedQty)}" class="cust-form-input row-rej" value="${rejQty}" ${isLockedPass ? 'readonly' : ''} style="height:28px;font-size:11px;padding:0 6px;min-width:80px;"></td>
                <td>
                    <select class="cust-form-select row-decision" ${isLockedPass ? 'disabled' : ''} style="height:26px;font-size:10.5px;">
                        <option value="pass" ${decVal === 'pass' ? 'selected' : ''}>Pass</option>
                        <option value="hold" ${decVal === 'hold' ? 'selected' : ''}>Hold</option>
                        <option value="fail" ${decVal === 'fail' ? 'selected' : ''} ${grnedQty > 0 ? 'disabled' : ''}>Fail</option>
                    </select>
                </td>
                <td><input type="text" class="cust-form-input row-reason" value="${escHtml(reasVal)}" placeholder="If hold/fail..." style="height:26px;font-size:10.5px;"></td>
            `;

            const accEl = tr.querySelector('.row-acc');
            const rejEl = tr.querySelector('.row-rej');
            const decEl = tr.querySelector('.row-decision');
            accEl.addEventListener('input', function () {
                const a = Math.min(recQty, Math.max(grnedQty, parseFloat(this.value || 0)));
                rejEl.value = parseFloat((recQty - a).toFixed(4));
            });
            rejEl.addEventListener('input', function () {
                const r = Math.min(Math.max(0, recQty - grnedQty), Math.max(0, parseFloat(this.value || 0)));
                accEl.value = parseFloat((recQty - r).toFixed(4));
            });
            decEl.addEventListener('change', function () {
                if (this.value === 'fail' && grnedQty === 0) {
                    accEl.value = 0;
                    rejEl.value = recQty;
                } else if (this.value === 'pass' && parseFloat(accEl.value || 0) === 0) {
                    accEl.value = recQty;
                    rejEl.value = 0;
                }
            });

            iqcItemsTableBody.appendChild(tr);
            if (window.VirosDropdown) {
                tr.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
            }
        });
    }

    function setDetailsVisible(show) {
        if (iqcDetailsSection) iqcDetailsSection.style.display = show ? 'block' : 'none';
        if (saveIqcBtn) saveIqcBtn.style.display = show ? 'inline-flex' : 'none';
    }

    function showIqcScanBanner(html, isError = false) {
        if (!iqcScannedInfo) return;
        iqcScannedInfo.style.display = 'block';
        if (isError) {
            iqcScannedInfo.style.background = '#fef2f2';
            iqcScannedInfo.style.borderColor = '#fecaca';
            iqcScannedInfo.style.color = '#b91c1c';
        } else {
            iqcScannedInfo.style.background = '#f0fdf4';
            iqcScannedInfo.style.borderColor = '#bbf7d0';
            iqcScannedInfo.style.color = '#166534';
        }
        iqcScannedInfo.innerHTML = html;
    }

    function lookupInwardByScan(rawCode) {
        const code = (rawCode || '').trim();
        if (!code) {
            showIqcScanBanner('Please scan or enter an Inward No.', true);
            toast('Please scan or enter an Inward No.', 'error');
            return;
        }
        fetch(`viros_api/viros_iqc.php?action=inward_items&inward_no=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (res.status && res.data) {
                    const d = res.data;
                    if (inwardIdInput) inwardIdInput.value = d.id;
                    if (inwardScanInput) inwardScanInput.value = d.inward_no;
                    showIqcScanBanner(`<strong>${escHtml(d.inward_no)}</strong> &bull; ${escHtml(d.customer_name || d.customer_code)} &bull; Challan: <strong>${escHtml(d.challan_no)}</strong>${d.po_number ? ` &bull; PO: ${escHtml(d.po_number)}` : ''}`, false);
                    setDetailsVisible(true);
                    renderIqcRows(d.items || []);
                } else {
                    const errMsg = res.message || 'Material Inward not found.';
                    if (inwardIdInput) inwardIdInput.value = '';
                    setDetailsVisible(false);
                    showIqcScanBanner(`<strong>Notice:</strong> ${escHtml(errMsg)}`, true);
                    toast(errMsg, 'error');
                    if (inwardScanInput) { inwardScanInput.focus(); inwardScanInput.select(); }
                }
            })
            .catch(() => {
                showIqcScanBanner('Error loading inward items.', true);
                toast('Error loading inward items.', 'error');
            });
    }

    if (inwardScanInput) {
        inwardScanInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                lookupInwardByScan(this.value);
            }
        });
    }
    if (loadInwardScanBtn) {
        loadInwardScanBtn.addEventListener('click', () => lookupInwardByScan(inwardScanInput?.value));
    }

    function openIqcDrawer() {
        if (!iqcDrawerOverlay) return;
        iqcDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const idEl = document.getElementById('iqcId');
        const noEl = document.getElementById('iqcNo');
        if (idEl) idEl.value = '';
        if (inwardIdInput) inwardIdInput.value = '';
        if (noEl) {
            delete noEl.dataset.manual;
            noEl.readOnly = false;
        }
        if (iqcForm) {
            iqcForm.reset();
            document.getElementById('iqcDate').value = new Date().toISOString().slice(0, 10);
            if (window.VirosDropdown) window.VirosDropdown.sync(iqcForm);
        }
        if (inwardScanInput) {
            inwardScanInput.readOnly = false;
            inwardScanInput.value = '';
        }
        if (loadInwardScanBtn) loadInwardScanBtn.style.display = 'inline-flex';
        if (iqcScannedInfo) iqcScannedInfo.style.display = 'none';
        if (iqcItemsTableBody) iqcItemsTableBody.innerHTML = '';
        setDetailsVisible(false);
        fetchNextIqcNo();
        setTimeout(() => inwardScanInput?.focus(), 120);
    }

    function openResolveHoldDrawer(iqcId) {
        if (!iqcDrawerOverlay) return;
        fetch(`viros_api/viros_iqc.php?action=get&id=${iqcId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load IQC details.', 'error');
                    return;
                }
                const d = res.data;
                iqcDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';

                const idEl = document.getElementById('iqcId');
                const noEl = document.getElementById('iqcNo');
                if (idEl) idEl.value = d.id;
                if (inwardIdInput) inwardIdInput.value = d.inward_id;
                if (noEl) {
                    noEl.value = d.iqc_no || '';
                    noEl.readOnly = true;
                    noEl.dataset.manual = '1';
                }
                if (inwardScanInput) {
                    inwardScanInput.value = d.inward_no || '';
                    inwardScanInput.readOnly = true;
                }
                if (loadInwardScanBtn) loadInwardScanBtn.style.display = 'none';
                if (iqcScannedInfo) {
                    iqcScannedInfo.style.display = 'block';
                    iqcScannedInfo.innerHTML = `<strong>${escHtml(d.inward_no)}</strong> &bull; ${escHtml(d.customer_name || d.customer_code)} &bull; <strong>Resolve Hold / Re-Inspect</strong>`;
                }
                document.getElementById('iqcDate').value = d.iqc_date_str || new Date().toISOString().slice(0, 10);
                document.getElementById('iqcInspector').value = d.inspector_name || '';
                document.getElementById('iqcRemarks').value = d.remarks || '';
                if (window.VirosDropdown && iqcForm) window.VirosDropdown.sync(iqcForm);

                setDetailsVisible(true);
                const holdItems = (d.items || []).filter(it => (it.decision || '').toLowerCase() === 'hold');
                renderIqcRows(holdItems.length > 0 ? holdItems : (d.items || []), true);
            })
            .catch(() => toast('Network error loading IQC.', 'error'));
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
                currentViewIqc = d;
                const dec = (d.overall_decision || 'pass').toLowerCase();
                const badgeClass = dec === 'pass' ? 'badge-active' : (dec === 'fail' ? 'badge-inactive' : 'badge-on-hold');

                const resolveBtn = document.getElementById('resolveHoldFromViewBtn');
                if (resolveBtn) {
                    resolveBtn.style.display = (dec === 'hold' || dec === 'partial') ? 'inline-flex' : 'none';
                }

                document.getElementById('prevIqcNo').textContent = d.iqc_no;
                document.getElementById('prevDecision').innerHTML = `<span class="cust-badge ${badgeClass}"><span class="cust-badge-dot"></span> ${dec.toUpperCase()}</span>`;
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('prevInwNo').textContent = d.inward_no || d.grn_no || '-';
                document.getElementById('prevIqcDate').textContent = d.iqc_date_str || '-';
                document.getElementById('prevInspector').textContent = d.inspector_name || '-';
                document.getElementById('prevRemarks').textContent = d.remarks || '-';

                const items = d.items || [];
                document.getElementById('prevLinesCount').textContent = items.length;
                const tbody = document.getElementById('prevLinesTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">No items.</td></tr>';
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

    // Pure-JS Code-128B Vector SVG Barcode Generator (works 100% offline)
    function renderCode128Svg(text, height = 30) {
        const patterns = [
            '11011001100','11001101100','11001100110','10010011000','10010001100','10001001100','10011001000','10011000100',
            '10001100100','11001001000','11001000100','11000100100','10110011100','10011011100','10011001110','10111001100',
            '10011101100','10011100110','11001110010','11001011100','11001001110','11011100100','11001110100','11101101110',
            '11101001100','11100101100','11100100110','11101100100','11100110100','11100110010','11011011000','11011000110',
            '11000110110','10100011000','10001011000','10001000110','10110001000','10001101000','10001100010','11010001000',
            '11000101000','11000100010','10110111000','10110001110','10001101110','10111011000','10111000110','10001110110',
            '11101110110','11010001110','11000101110','11011101000','11011100010','11011101110','11101011000','11101000110',
            '11100010110','11101101000','11101100010','11100011010','11101111010','11001000010','11110001010','10100110000',
            '10100001100','10010110000','10010000110','10000101100','10000100110','10110010000','10110000100','10011010000',
            '10011000010','10000110100','10000110010','11000010010','11001010000','11110111010','11000010100','10001111010',
            '10100111100','10010111100','10010011110','10111100100','10011110100','10011110010','11110100100','11110010100',
            '11110010010','11011011110','11011110110','11110110110','10101111000','10100011110','10001011110','10111101000',
            '10111100010','11110101000','11110100010','10111011110','10111101110','11101011110','11110101110','11010000100',
            '11010010000','11010011100','1100011101011'
        ];
        const str = String(text || 'INW');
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
            if (bits[i] === '1') {
                bars += `<rect x="${quiet + i}" y="0" width="1" height="${height}" fill="#111827"/>`;
            }
        }
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${totalW} ${height}" width="180" height="${height}" shape-rendering="crispEdges">${bars}</svg>`;
    }

    function printIqcCertificate(id) {
        fetch(`viros_api/viros_iqc.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load IQC certificate data.', 'error');
                    return;
                }
                const d = res.data;
                const items = d.items || [];
                const dec = (d.overall_decision || 'pass').toLowerCase();
                const isFail = dec === 'fail';
                const isHold = dec === 'hold';
                const certTitle = isFail
                    ? 'INCOMING QUALITY CONTROL (IQC) REJECTION CERTIFICATE'
                    : (isHold || dec === 'partial'
                        ? 'INCOMING QUALITY CONTROL (IQC) INSPECTION CERTIFICATE'
                        : 'INCOMING QUALITY CONTROL (IQC) CERTIFICATE');
                const statusColor = isFail ? '#b91c1c' : (dec === 'pass' ? '#15803d' : '#b45309');
                const barcodeSvg = renderCode128Svg(d.inward_no || 'INW', 30);

                const itemRows = items.map((it, idx) => {
                    const iDec = (it.decision || 'pass').toUpperCase();
                    const iColor = iDec === 'FAIL' ? '#b91c1c' : (iDec === 'PASS' ? '#15803d' : '#b45309');
                    return `
                        <tr>
                            <td style="text-align:center;">${idx + 1}</td>
                            <td style="font-family:monospace;">${escHtml(it.item_code)}</td>
                            <td>${escHtml(it.item_name)}</td>
                            <td style="font-family:monospace;">${escHtml(it.mpn || '-')}</td>
                            <td style="font-family:monospace;">${escHtml(it.lot_batch_no || '-')}</td>
                            <td style="text-align:right;">${parseFloat(it.received_qty || 0)} ${escHtml(it.uom || '')}</td>
                            <td style="text-align:right;">${parseFloat(it.sample_checked_qty || 0)}</td>
                            <td style="text-align:right;font-weight:bold;color:#15803d;">${parseFloat(it.accepted_qty || 0)}</td>
                            <td style="text-align:right;font-weight:bold;color:${parseFloat(it.rejected_qty || 0) > 0 ? '#b91c1c' : '#374151'};">${parseFloat(it.rejected_qty || 0)}</td>
                            <td style="text-align:center;font-weight:bold;color:${iColor};">${iDec}</td>
                            <td>${escHtml(it.rejection_reason || '-')}</td>
                        </tr>
                    `;
                }).join('');

                const w = window.open('', '_blank', 'width=940,height=720');
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>${certTitle} - ${escHtml(d.inward_no || '-')}</title>
                        <style>
                            @page { size: A4 portrait; margin: 13mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 10.5px; margin: 0; padding: 10px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
                            .cert-header h1 { font-size: 15px; margin: 0 0 3px 0; letter-spacing: 0.4px; text-transform: uppercase; }
                            .cert-header p { font-size: 10.5px; margin: 0; color: #4b5563; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
                            th, td { border: 1px solid #374151; padding: 5px 7px; text-align: left; vertical-align: top; }
                            th { background-color: #f3f4f6; font-weight: bold; font-size: 10px; }
                            .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; margin: 12px 0 6px 0; color: #111827; }
                            .sign-table td { height: 55px; vertical-align: bottom; text-align: center; font-weight: bold; width: 33.33%; }
                            @media print { body { padding: 0; } }
                        </style>
                    </head>
                    <body>
                        <div class="cert-header">
                            <h1>${certTitle}</h1>
                            <p>VIROS iEMS &bull; PCB Job Work ERP &amp; Incoming Quality Management</p>
                        </div>

                        <div class="section-title">1. IQC &amp; Material Inward Summary</div>
                        <table>
                            <tr>
                                <th style="width:18%;">Material Inward No</th>
                                <td style="width:32%;">${barcodeSvg}</td>
                                <th style="width:18%;">Overall Decision</th>
                                <td style="width:32%;font-weight:bold;color:${statusColor};">${dec.toUpperCase()}</td>
                            </tr>
                            <tr>
                                <th>Customer</th>
                                <td>${escHtml(d.customer_name || d.customer_code)} (${escHtml(d.customer_code)})</td>
                                <th>Inspection Date</th>
                                <td>${escHtml(d.iqc_date_str || '-')}</td>
                            </tr>
                            <tr>
                                <th>QC Inspector</th>
                                <td>${escHtml(d.inspector_name || '-')}</td>
                                <th>Overall QC Remarks</th>
                                <td>${escHtml(d.remarks || '-')}</td>
                            </tr>
                        </table>

                        <div class="section-title">2. Inspected Line Items (${items.length} Items)</div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:24px;text-align:center;">#</th>
                                    <th style="width:70px;">Item Code</th>
                                    <th>Item Name</th>
                                    <th style="width:85px;">MPN</th>
                                    <th style="width:80px;">Lot / Batch</th>
                                    <th style="width:65px;text-align:right;">Rec Qty</th>
                                    <th style="width:45px;text-align:right;">Sample</th>
                                    <th style="width:55px;text-align:right;">Accepted</th>
                                    <th style="width:55px;text-align:right;">Rejected</th>
                                    <th style="width:55px;text-align:center;">Decision</th>
                                    <th style="width:95px;">Reason</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${itemRows || '<tr><td colspan="11" style="text-align:center;">No line items.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">3. Quality Sign-Off &amp; Authorization</div>
                        <table class="sign-table">
                            <tr>
                                <td>Inspected By (${escHtml(d.inspector_name || 'QC Inspector')})</td>
                                <td>Verified By (QC Manager)</td>
                                <td>Store / Receiving Ack (${new Date().toISOString().slice(0, 10)})</td>
                            </tr>
                        </table>

                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            })
            .catch(() => toast('Error generating IQC certificate.', 'error'));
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
            if (!inwardIdInput || !inwardIdInput.value) {
                toast('Please scan or enter a valid Material Inward No first.', 'error');
                return;
            }

            const rows = iqcItemsTableBody ? iqcItemsTableBody.querySelectorAll('.iqc-check-row') : [];
            const items = [];
            rows.forEach(r => {
                const orig = JSON.parse(r.dataset.item || '{}');
                items.push({
                    iqc_item_id: orig.iqc_id ? orig.id : 0,
                    inward_item_id: orig.iqc_id ? orig.inward_item_id : orig.id,
                    item_code: orig.item_code,
                    item_name: orig.item_name,
                    item_category: orig.item_category,
                    mpn: orig.mpn,
                    lot_batch_no: orig.lot_batch_no,
                    reel_count: orig.reel_count,
                    received_qty: orig.received_qty,
                    sample_checked_qty: r.querySelector('.row-sample')?.value || 0,
                    accepted_qty: r.querySelector('.row-acc')?.value || orig.received_qty,
                    rejected_qty: r.querySelector('.row-rej')?.value || 0,
                    uom: orig.uom,
                    visual_check: 'OK',
                    solderability_check: 'OK',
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
            } else if (e.target.closest('.btn-print-iqc')) {
                printIqcCertificate(q.id);
            } else if (e.target.closest('.btn-resolve-hold')) {
                openResolveHoldDrawer(q.id);
            }
        });
    }

    document.getElementById('printIqcCertBtn')?.addEventListener('click', () => {
        if (currentViewIqc) {
            printIqcCertificate(currentViewIqc.id);
        }
    });

    document.getElementById('resolveHoldFromViewBtn')?.addEventListener('click', () => {
        if (currentViewIqc) {
            closeViewDrawer();
            setTimeout(() => openResolveHoldDrawer(currentViewIqc.id), 150);
        }
    });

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
        const csv = [['IQC No', 'Date', 'Inward No', 'Customer', 'Inspector', 'Accepted Qty', 'Rejected Qty', 'Decision']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.iqc || '{}');
            csv.push([
                d.iqc_no, d.iqc_date, d.inward_no || d.grn_no || '', d.customer_name || d.customer_code,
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

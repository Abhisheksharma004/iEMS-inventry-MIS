/**
 * iEMS - Packing Station JS
 * File: viros_js/viros_packing.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const drawerOverlay = document.getElementById('packDrawerOverlay');
    const packForm      = document.getElementById('packForm');
    const scanInput     = document.getElementById('packPdiScanInput');
    const scanBanner    = document.getElementById('packScanBanner');
    const formArea      = document.getElementById('packFormArea');
    const saveBtn       = document.getElementById('savePackBtn');
    const splitBody     = document.getElementById('packSplitBody');
    const allocSummary  = document.getElementById('packAllocSummary');

    const racksList     = window.VIROS_RACKS_LIST || [];
    let eligibleBins    = [];
    let maxPendingPack  = 0;

    const searchInput    = document.getElementById('packSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const resetBtn       = document.getElementById('resetFiltersBtn');
    const tableBody      = document.getElementById('packTableBody');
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

    function openPackDrawer() {
        if (!drawerOverlay) return;
        packForm?.reset();
        document.getElementById('packDate').value = new Date().toISOString().slice(0, 10);
        if (scanBanner) scanBanner.style.display = 'none';
        if (formArea) formArea.style.display = 'none';
        if (saveBtn) saveBtn.style.display = 'none';
        if (splitBody) splitBody.innerHTML = '';
        eligibleBins = [];
        maxPendingPack = 0;
        if (window.VirosDropdown && packForm) window.VirosDropdown.sync(packForm);

        fetch('viros_api/viros_packing.php?action=next_code')
            .then(r => r.json())
            .then(d => { if (d.status && d.next_code) document.getElementById('packNo').value = d.next_code; })
            .catch(() => {});

        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        setTimeout(() => scanInput?.focus(), 120);
    }

    function closePackDrawer() {
        if (drawerOverlay) drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('newPackBtn')?.addEventListener('click', openPackDrawer);
    document.getElementById('closePackDrawerBtn')?.addEventListener('click', closePackDrawer);
    document.getElementById('cancelPackDrawerBtn')?.addEventListener('click', closePackDrawer);
    drawerOverlay?.addEventListener('click', e => { if (e.target === drawerOverlay) closePackDrawer(); });

    function updateAllocSummary() {
        if (!splitBody || !allocSummary) return;
        let total = 0;
        splitBody.querySelectorAll('.pack-row-qty').forEach(inp => {
            total += Math.max(0, parseFloat(inp.value || 0));
        });
        const over = total > maxPendingPack + 0.0001;
        allocSummary.innerHTML = `Allocated: <span style="color:${over ? '#dc2626' : '#16a34a'};font-weight:700;">${total}</span> / ${maxPendingPack} PCBs` + (over ? ' <span style="color:#dc2626;">(Exceeds Pending!)</span>' : '');
        return total;
    }

    function addPackSplitRow(defaultQty = 0) {
        if (!splitBody) return;
        const tr = document.createElement('tr');
        tr.className = 'pack-split-row';

        let binOpts = '<option value="">-- Select BIN --</option>';
        eligibleBins.forEach(b => {
            binOpts += `<option value="${escHtml(b.bin_code)}">${escHtml(b.bin_code)} — ${escHtml(b.bin_name)} (Cap: ${b.capacity_pcs})</option>`;
        });
        let rackOpts = '<option value="">-- Optional Rack --</option>';
        racksList.forEach(rk => {
            rackOpts += `<option value="${escHtml(rk.rack_code)}">${escHtml(rk.rack_code)} — ${escHtml(rk.rack_name)}</option>`;
        });

        tr.innerHTML = `
            <td><select class="cust-form-select pack-row-bin" style="height:26px;font-size:10.5px;padding:2px 4px;">${binOpts}</select></td>
            <td><select class="cust-form-select pack-row-rack" style="height:26px;font-size:10.5px;padding:2px 4px;">${rackOpts}</select></td>
            <td><input type="number" step="1" min="1" class="cust-form-input pack-row-qty" value="${defaultQty}" style="height:26px;font-size:10.5px;"></td>
            <td style="text-align:center;"><button type="button" class="btn-rm-pack-row" style="background:none;border:none;cursor:pointer;color:#94a3b8;font-size:14px;">&times;</button></td>
        `;
        tr.querySelector('.pack-row-qty')?.addEventListener('input', updateAllocSummary);
        tr.querySelector('.btn-rm-pack-row')?.addEventListener('click', () => {
            if (splitBody.querySelectorAll('.pack-split-row').length > 1) {
                tr.remove();
                updateAllocSummary();
            }
        });
        splitBody.appendChild(tr);
        updateAllocSummary();
    }

    document.getElementById('addPackRowBtn')?.addEventListener('click', () => {
        const curTotal = updateAllocSummary() || 0;
        const rem = Math.max(1, parseFloat((maxPendingPack - curTotal).toFixed(4)));
        addPackSplitRow(rem);
    });

    function lookupPdi() {
        const code = (scanInput?.value || '').trim();
        if (!code) { showBanner('Please scan or enter PDI No (e.g. PDI-001).', true); return; }

        fetch(`viros_api/viros_packing.php?action=lookup_pdi&code=${encodeURIComponent(code)}`)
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
                const pdi = d.pdi;
                maxPendingPack = parseFloat(d.pending_pack || 0);
                eligibleBins = d.bins || [];
                document.getElementById('packPdiId').value = pdi.id;

                if (splitBody) splitBody.innerHTML = '';
                addPackSplitRow(maxPendingPack);

                showBanner(`<strong>${escHtml(pdi.pdi_no)}</strong> (${escHtml(pdi.req_no)}) &bull; ${escHtml(pdi.part_number)} &bull; PDI Passed: <strong>${parseFloat(pdi.passed_qty)}</strong> &bull; Pending Pack: <strong>${maxPendingPack} PCBs</strong>`, false);
                if (formArea) formArea.style.display = 'block';
                if (saveBtn) saveBtn.style.display = 'inline-flex';
            })
            .catch(() => toast('Network error.', 'error'));
    }

    scanInput?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); lookupPdi(); } });
    document.getElementById('lookupPackPdiBtn')?.addEventListener('click', lookupPdi);

    packForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const allocations = [];
        splitBody?.querySelectorAll('.pack-split-row').forEach(tr => {
            const bin_code  = tr.querySelector('.pack-row-bin')?.value || '';
            const rack_code = tr.querySelector('.pack-row-rack')?.value || '';
            const packed_qty = parseFloat(tr.querySelector('.pack-row-qty')?.value || 0);
            if (bin_code && packed_qty > 0) allocations.push({ bin_code, rack_code, packed_qty });
        });
        if (allocations.length === 0) {
            toast('Select at least one BIN and Qty > 0.', 'error');
            return;
        }
        const total = allocations.reduce((s, a) => s + a.packed_qty, 0);
        if (total > maxPendingPack + 0.0001) {
            toast(`Total allocated (${total}) exceeds pending pack (${maxPendingPack}).`, 'error');
            return;
        }

        if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Packing...'; }
        const fd = new FormData(packForm);
        fd.append('allocations', JSON.stringify(allocations));

        fetch('viros_api/viros_packing.php?action=save', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closePackDrawer();
                    setTimeout(() => location.reload(), 650);
                } else {
                    toast(res.message || 'Packing failed.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Confirm & Pack FG'; } });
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
        const str = String(text || 'PKG');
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

    function printPackingSlip(id) {
        fetch(`viros_api/viros_packing.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) { toast('Unable to load Packing Slip.', 'error'); return; }
                const d = res.data;
                const barcodeSvg = renderCode128Svg(d.pack_no, 28);
                const w = window.open('', '_blank', 'width=860,height=640');
                if (!w) { toast('Popup blocked.', 'error'); return; }
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>FG Packing Slip - ${escHtml(d.pack_no)}</title>
                        <style>
                            @page { size: A4 portrait; margin: 14mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 11px; margin: 0; padding: 12px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
                            .cert-header h1 { font-size: 16px; margin: 0 0 3px 0; text-transform: uppercase; }
                            .cert-header p { font-size: 10.5px; margin: 0; color: #4b5563; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
                            th, td { border: 1px solid #374151; padding: 6px 8px; text-align: left; }
                            th { background: #f3f4f6; font-weight: bold; font-size: 10px; }
                            .sign-table td { height: 55px; vertical-align: bottom; text-align: center; font-weight: bold; width: 33.33%; }
                        </style>
                    </head>
                    <body>
                        <div class="cert-header">
                            <h1>FINISHED GOODS (FG) PACKING SLIP &amp; BIN LABEL</h1>
                            <p>VIROS iEMS &bull; FG Store &amp; Dispatch Readiness</p>
                        </div>
                        <table>
                            <tr>
                                <th style="width:18%;">Packing Lot No</th>
                                <td style="width:32%;">${barcodeSvg}</td>
                                <th style="width:18%;">Packing Date</th>
                                <td style="width:32%;">${escHtml(d.pack_date_str)}</td>
                            </tr>
                            <tr>
                                <th>Customer</th>
                                <td>${escHtml(d.customer_name || d.customer_code)}</td>
                                <th>Customer PO</th>
                                <td style="font-family:monospace;">${escHtml(d.po_number || 'Direct BOM')}</td>
                            </tr>
                            <tr>
                                <th>Part Number</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(d.part_number)}${d.part_name ? ' &mdash; ' + escHtml(d.part_name) : ''}</td>
                                <th>PDI / Job Card</th>
                                <td style="font-family:monospace;">${escHtml(d.pdi_no)} / ${escHtml(d.req_no)}</td>
                            </tr>
                            <tr>
                                <th>BIN Code</th>
                                <td style="font-family:monospace;font-weight:bold;font-size:12px;">${escHtml(d.bin_code)} (${escHtml(d.bin_type || 'BIN')})</td>
                                <th>FG Rack</th>
                                <td style="font-family:monospace;">${escHtml(d.rack_code || '-')}</td>
                            </tr>
                            <tr>
                                <th>Packed Qty</th>
                                <td style="font-size:13px;font-weight:bold;color:#166534;">${parseFloat(d.packed_qty)} PCBs</td>
                                <th>Remarks</th>
                                <td>${escHtml(d.remarks || '-')}</td>
                            </tr>
                        </table>
                        <table class="sign-table">
                            <tr>
                                <td>Packed By (${escHtml(d.packed_by || 'Packing')})</td>
                                <td>PDI / QA Verified</td>
                                <td>FG Store Received</td>
                            </tr>
                        </table>
                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            });
    }

    const viewOverlay   = document.getElementById('viewPackDrawerOverlay');
    const viewBody      = document.getElementById('viewPackBody');
    let currentViewPdiId = 0;

    function openViewPackGroup(pdiId) {
        if (!viewOverlay || !pdiId) return;
        currentViewPdiId = pdiId;
        fetch(`viros_api/viros_packing.php?action=get_by_pdi&pdi_id=${pdiId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) { toast('Failed to load packing details.', 'error'); return; }
                const pdi = res.data.pdi;
                const lots = res.data.lots || [];
                const totPacked = lots.reduce((s, l) => s + parseFloat(l.packed_qty || 0), 0);
                const totDisp   = lots.reduce((s, l) => s + parseFloat(l.dispatched_qty || 0), 0);

                document.getElementById('viewPackTitle').textContent = `FG Packing Details — ${pdi.pdi_no} (${pdi.req_no})`;
                const lotRows = lots.map(l => {
                    const st = (l.fg_status || 'in_fg_store').toLowerCase();
                    const stLabel = st === 'dispatched' ? 'Dispatched' : (st === 'partial_dispatched' ? 'Partial Disp' : 'In FG Store');
                    return `
                        <tr>
                            <td style="font-family:monospace;font-weight:700;">${escHtml(l.pack_no)}</td>
                            <td>${escHtml(l.pack_date_str)}</td>
                            <td>
                                <span class="cust-badge" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(l.bin_code)}</span>
                                <div style="font-size:9.5px;color:#64748b;">${escHtml(l.bin_type || '')}</div>
                            </td>
                            <td style="font-family:monospace;">${escHtml(l.rack_code || '-')}</td>
                            <td style="font-weight:700;">${parseFloat(l.packed_qty)}</td>
                            <td>${parseFloat(l.dispatched_qty || 0)}</td>
                            <td>${stLabel}</td>
                            <td>${escHtml(l.packed_by || '-')}</td>
                            <td>${escHtml(l.remarks || '-')}</td>
                            <td style="text-align:right;">
                                <button type="button" class="cust-row-btn btn-print-pack" data-id="${l.id}" title="Print Packing Slip">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                        <rect x="6" y="14" width="12" height="8"></rect>
                                    </svg>
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');

                viewBody.innerHTML = `
                    <div class="cust-view-block">
                        <div class="cust-view-block-header">PDI &amp; Order Summary</div>
                        <div class="cust-view-grid">
                            <div class="cust-view-cell"><span class="cust-view-lbl">PDI No</span><span class="cust-view-txt" style="font-family:monospace;font-weight:700;">${escHtml(pdi.pdi_no)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Job Card / PO</span><span class="cust-view-txt" style="font-family:monospace;">${escHtml(pdi.req_no)} / ${escHtml(pdi.po_number || 'Direct')}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Part Number</span><span class="cust-view-txt" style="font-family:monospace;font-weight:600;">${escHtml(pdi.part_number)}${pdi.part_name ? ' &mdash; ' + escHtml(pdi.part_name) : ''}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Customer</span><span class="cust-view-txt">${escHtml(pdi.customer_name || pdi.customer_code)}</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">PDI Passed / Packed</span><span class="cust-view-txt" style="color:#16a34a;font-weight:700;">${parseFloat(pdi.passed_qty)} / ${totPacked} PCBs</span></div>
                            <div class="cust-view-cell"><span class="cust-view-lbl">Dispatched</span><span class="cust-view-txt"><strong>${totDisp}</strong> PCBs</span></div>
                        </div>
                    </div>
                    <div class="cust-view-block">
                        <div class="cust-view-block-header">Packed BINs &amp; FG Racks (${lots.length} Lot(s))</div>
                        <div class="cust-table-wrap">
                            <table class="cust-table" style="font-size:10.5px;">
                                <thead>
                                    <tr style="background:#f8fafc;">
                                        <th>Pack No</th>
                                        <th>Date</th>
                                        <th>BIN</th>
                                        <th>FG Rack</th>
                                        <th>Packed</th>
                                        <th>Disp</th>
                                        <th>Status</th>
                                        <th>Packed By</th>
                                        <th>Remarks</th>
                                        <th style="text-align:right;">Print</th>
                                    </tr>
                                </thead>
                                <tbody>${lotRows}</tbody>
                            </table>
                        </div>
                    </div>
                `;
                viewOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            });
    }

    function closeViewPack() {
        if (viewOverlay) viewOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }
    document.getElementById('closeViewPackBtn')?.addEventListener('click', closeViewPack);
    document.getElementById('closeViewPackFooterBtn')?.addEventListener('click', closeViewPack);
    viewOverlay?.addEventListener('click', e => { if (e.target === viewOverlay) closeViewPack(); });
    viewBody?.addEventListener('click', e => {
        const btn = e.target.closest('.btn-print-pack');
        if (btn) printPackingSlip(btn.dataset.id);
    });

    function printPackingGroupA4(pdiId) {
        if (!pdiId) return;
        fetch(`viros_api/viros_packing.php?action=get_by_pdi&pdi_id=${pdiId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) { toast('Unable to load Packing List.', 'error'); return; }
                const pdi = res.data.pdi;
                const lots = res.data.lots || [];
                const barcodeSvg = renderCode128Svg(pdi.pdi_no, 28);
                const totPacked = lots.reduce((s, l) => s + parseFloat(l.packed_qty || 0), 0);

                const lotRows = lots.map((l, idx) => {
                    const st = (l.fg_status || 'in_fg_store').toLowerCase();
                    const stLabel = st === 'dispatched' ? 'Dispatched' : (st === 'partial_dispatched' ? 'Partial Disp' : 'In FG Store');
                    return `
                        <tr>
                            <td style="text-align:center;">${idx + 1}</td>
                            <td style="font-family:monospace;font-weight:bold;">${escHtml(l.pack_no)}</td>
                            <td>${escHtml(l.pack_date_str)}</td>
                            <td style="font-family:monospace;font-weight:bold;">${escHtml(l.bin_code)}</td>
                            <td>${escHtml(l.bin_type || '-')}</td>
                            <td style="font-family:monospace;">${escHtml(l.rack_code || '-')}</td>
                            <td style="text-align:right;font-weight:bold;">${parseFloat(l.packed_qty)}</td>
                            <td style="text-align:center;">${stLabel}</td>
                            <td>${escHtml(l.remarks || '-')}</td>
                        </tr>
                    `;
                }).join('');

                const w = window.open('', '_blank', 'width=940,height=720');
                if (!w) { toast('Popup blocked. Allow popups to print.', 'error'); return; }
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>FG Packing List - ${escHtml(pdi.pdi_no)}</title>
                        <style>
                            @page { size: A4 portrait; margin: 13mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 10.5px; margin: 0; padding: 10px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
                            .cert-header h1 { font-size: 16px; margin: 0 0 3px 0; text-transform: uppercase; }
                            .cert-header p { font-size: 10.5px; margin: 0; color: #4b5563; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
                            th, td { border: 1px solid #374151; padding: 5px 7px; text-align: left; vertical-align: middle; }
                            th { background: #f3f4f6; font-weight: bold; font-size: 10px; }
                            .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; margin: 12px 0 6px 0; }
                            .sign-table td { height: 55px; vertical-align: bottom; text-align: center; font-weight: bold; width: 33.33%; }
                            @media print { body { padding: 0; } }
                        </style>
                    </head>
                    <body>
                        <div class="cert-header">
                            <h1>FINISHED GOODS (FG) PACKING LIST &amp; BIN MANIFEST</h1>
                            <p>VIROS iEMS &bull; FG Store &amp; Dispatch Readiness</p>
                        </div>

                        <div class="section-title">1. PDI &amp; Order Details</div>
                        <table>
                            <tr>
                                <th style="width:18%;">PDI No</th>
                                <td style="width:32%;">${barcodeSvg}</td>
                                <th style="width:18%;">Job Card / Req No</th>
                                <td style="width:32%;font-family:monospace;font-weight:bold;">${escHtml(pdi.req_no)}</td>
                            </tr>
                            <tr>
                                <th>Customer</th>
                                <td>${escHtml(pdi.customer_name || pdi.customer_code)} (${escHtml(pdi.customer_code)})</td>
                                <th>Customer PO</th>
                                <td style="font-family:monospace;">${escHtml(pdi.po_number || 'Direct BOM')}</td>
                            </tr>
                            <tr>
                                <th>Part Number</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(pdi.part_number)}${pdi.part_name ? ' &mdash; ' + escHtml(pdi.part_name) : ''}</td>
                                <th>Total Packed / BINs</th>
                                <td><strong style="color:#166534;">${totPacked} PCBs</strong> (${lots.length} BIN(s))</td>
                            </tr>
                        </table>

                        <div class="section-title">2. Packed BINs &amp; FG Rack Locations (${lots.length} Lot(s))</div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:24px;text-align:center;">#</th>
                                    <th style="width:72px;">Pack Lot</th>
                                    <th style="width:72px;">Date</th>
                                    <th style="width:85px;">BIN Code</th>
                                    <th style="width:80px;">BIN Type</th>
                                    <th style="width:65px;">FG Rack</th>
                                    <th style="width:55px;text-align:right;">Qty</th>
                                    <th style="width:70px;text-align:center;">Status</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${lotRows || '<tr><td colspan="9" style="text-align:center;">No packing lots.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">3. Packing &amp; FG Store Sign-Off</div>
                        <table class="sign-table">
                            <tr>
                                <td>Packed By (Packing Station)</td>
                                <td>PDI / QA Verified</td>
                                <td>FG Store / Dispatch Ack</td>
                            </tr>
                        </table>
                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            });
    }

    document.getElementById('printPackGroupFromViewBtn')?.addEventListener('click', () => {
        if (currentViewPdiId) printPackingGroupA4(currentViewPdiId);
    });

    tableBody?.addEventListener('click', function (e) {
        const viewBtn = e.target.closest('.btn-view-pack-group');
        const printGrpBtn = e.target.closest('.btn-print-pack-group');
        const printBtn = e.target.closest('.btn-print-pack');
        if (viewBtn) openViewPackGroup(viewBtn.dataset.pdiId);
        else if (printGrpBtn) printPackingGroupA4(printGrpBtn.dataset.pdiId);
        else if (printBtn) printPackingSlip(printBtn.dataset.id);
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
        if (paginationInfo) paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> Packing Lots`;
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
        const csv = [['PDI No', 'Job / Req No', 'PO Number', 'Pack Date', 'Part Number', 'Customer', 'BIN Count', 'BIN Codes', 'Total Packed Qty', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.pack || '{}');
            csv.push([
                d.pdi_no || '',
                d.req_no || '',
                d.po_number || '',
                d.pack_date_str || '',
                d.part_number || '',
                d.customer || '',
                d.bin_count || 0,
                d.bin_codes || '',
                d.total_packed || 0,
                d.status || ''
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_packing_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });
});

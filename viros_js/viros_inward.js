/**
 * iEMS - Material Inward JS
 * File: viros_js/viros_inward.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const itemLib = window.VIROS_ITEM_LIBRARY || [];

    const inwDrawerOverlay = document.getElementById('inwDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewInwDrawerOverlay');
    const inwForm = document.getElementById('inwForm');
    const inwItemsTableBody = document.getElementById('inwItemsTableBody');
    const drawerTitle = document.getElementById('drawerTitle');

    const searchInput = document.getElementById('inwSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const inwTableBody = document.getElementById('inwTableBody');
    const paginationInfo = document.getElementById('paginationInfo');
    const paginationControls = document.getElementById('paginationControls');

    let currentViewInw = null;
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

    function fetchNextInwardNo() {
        fetch('viros_api/viros_inward.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('inwardNo');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => { });
    }

    function renderInwItemRow(data = null) {
        if (!inwItemsTableBody) return;
        const row = document.createElement('tr');
        row.className = 'inw-item-row';
        const lineNo = inwItemsTableBody.querySelectorAll('.inw-item-row').length + 1;

        const code = data?.item_code || '';
        const name = data?.item_name || '';
        const cat = data?.item_category || 'Component';
        const mpn = data?.mpn || '';
        const lot = data?.lot_batch_no || '';
        const chQty = data?.challan_qty !== undefined && data?.challan_qty !== '' ? parseFloat(data.challan_qty) : '100';
        const rcQty = data?.received_qty !== undefined && data?.received_qty !== '' ? parseFloat(data.received_qty) : chQty;
        const uom = data?.uom || 'Nos';

        let optionsHtml = `<option value="">-- Select Item --</option>`;
        let matched = false;
        itemLib.forEach(it => {
            const sel = (it.consumable_code === code) ? 'selected' : '';
            if (sel) matched = true;
            const itemMpn = it.mpn || it.make_model || '';
            const itemCpn = it.cpn || '';
            const optLabel = [it.consumable_code, itemMpn, itemCpn, it.consumable_name].filter(Boolean).join(', ');
            optionsHtml += `<option value="${escHtml(it.consumable_code)}" data-name="${escHtml(it.consumable_name)}" data-cat="${escHtml(it.category)}" data-uom="${escHtml(it.uom)}" data-mpn="${escHtml(itemMpn)}" ${sel}>${escHtml(optLabel)}</option>`;
        });
        if (code && !matched) {
            optionsHtml += `<option value="${escHtml(code)}" data-name="${escHtml(name)}" data-cat="${escHtml(cat)}" data-uom="${escHtml(uom)}" selected>${escHtml(name || code)} (${escHtml(code)})</option>`;
        }

        row.innerHTML = `
            <td style="text-align: center; font-weight: 600; color: #64748b;" class="row-line-no">${lineNo}</td>
            <td style="min-width: 0;">
                <select class="cust-form-select row-item-select" style="height: 26px; font-size: 10.5px; width: 100%; max-width: 100%;">
                    ${optionsHtml}
                </select>
                <input type="hidden" class="row-item-name" value="${escHtml(name)}">
                <input type="hidden" class="row-item-cat" value="${escHtml(cat)}">
            </td>
            <td><input type="text" class="cust-form-input row-mpn" value="${escHtml(mpn)}" placeholder="MPN" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-lot" value="${escHtml(lot)}" placeholder="LOT-001" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="number" step="0.0001" min="0" class="cust-form-input row-ch-qty" value="${escHtml(chQty)}" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="number" step="0.0001" min="0" class="cust-form-input row-rc-qty" value="${escHtml(rcQty)}" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-uom" value="${escHtml(uom)}" style="height: 26px; font-size: 10.5px; background: #f8fafc;" readonly></td>
            <td style="text-align: center;">
                <button type="button" class="btn-remove-inw-row" style="background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 14px;" title="Remove Row">&times;</button>
            </td>
        `;

        const itemSel = row.querySelector('.row-item-select');
        itemSel.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.value) {
                row.querySelector('.row-item-name').value = opt.dataset.name || opt.textContent;
                row.querySelector('.row-item-cat').value = opt.dataset.cat || 'Component';
                row.querySelector('.row-uom').value = opt.dataset.uom || 'Nos';
                const mpnEl = row.querySelector('.row-mpn');
                if (mpnEl && opt.dataset.mpn !== undefined) mpnEl.value = opt.dataset.mpn;
            }
        });

        row.querySelector('.btn-remove-inw-row').addEventListener('click', function () {
            row.remove();
            inwItemsTableBody.querySelectorAll('.inw-item-row').forEach((r, idx) => {
                const n = r.querySelector('.row-line-no');
                if (n) n.textContent = idx + 1;
            });
        });

        inwItemsTableBody.appendChild(row);
        if (window.VirosDropdown) {
            row.querySelectorAll('select:not([data-viros-upgraded="true"])').forEach(s => window.VirosDropdown.upgrade(s));
        }
    }

    function openInwDrawer(mode = 'add', id = 0) {
        if (!inwDrawerOverlay) return;
        inwDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const noEl = document.getElementById('inwardNo');
        const idEl = document.getElementById('inwardId');

        if (mode === 'edit' && id > 0) {
            if (drawerTitle) drawerTitle.textContent = 'Edit Material Inward';
            if (idEl) idEl.value = id;
            if (noEl) noEl.dataset.manual = '1';

            fetch(`viros_api/viros_inward.php?action=get&id=${id}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status || !res.data) {
                        toast(res.message || 'Failed to load inward.', 'error');
                        return;
                    }
                    const d = res.data;
                    document.getElementById('inwardNo').value = d.inward_no || '';
                    document.getElementById('inwDate').value = d.inward_date_str || '';
                    document.getElementById('inwCustomerCode').value = d.customer_code || '';
                    document.getElementById('inwPoId').value = d.po_id || '';
                    document.getElementById('inwChallanNo').value = d.challan_no || '';
                    document.getElementById('inwChallanDate').value = d.challan_date_str || '';
                    document.getElementById('inwVehicleNo').value = d.vehicle_no || '';
                    document.getElementById('inwTransporter').value = d.transporter || '';
                    document.getElementById('inwRemarks').value = d.remarks || '';
                    if (window.VirosDropdown && inwForm) window.VirosDropdown.sync(inwForm);

                    if (inwItemsTableBody) inwItemsTableBody.innerHTML = '';
                    if (d.items && d.items.length > 0) {
                        d.items.forEach(it => renderInwItemRow(it));
                    } else {
                        renderInwItemRow();
                    }
                });
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Material Inward';
            if (idEl) idEl.value = '';
            if (noEl) delete noEl.dataset.manual;
            if (inwForm) {
                inwForm.reset();
                const today = new Date().toISOString().slice(0, 10);
                document.getElementById('inwDate').value = today;
                document.getElementById('inwChallanDate').value = today;
                if (window.VirosDropdown) window.VirosDropdown.sync(inwForm);
            }
            if (inwItemsTableBody) {
                inwItemsTableBody.innerHTML = '';
                renderInwItemRow();
            }
            fetchNextInwardNo();
        }
    }

    function closeInwDrawer() {
        if (inwDrawerOverlay) inwDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(id) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_inward.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load details.', 'error');
                    return;
                }
                const d = res.data;
                currentViewInw = d;

                const st = (d.inward_status || 'pending_iqc').toLowerCase();
                const isEditable = (st === 'pending_iqc' || st === 'received');
                document.getElementById('prevInwNo').textContent = d.inward_no;
                document.getElementById('prevInwStatus').innerHTML = (st === 'grn_generated' || st === 'iqc_completed' || st === 'partial_grn')
                    ? '<span class="cust-badge badge-active"><span class="cust-badge-dot"></span> IQC Completed</span>'
                    : (st === 'iqc_failed'
                        ? '<span class="cust-badge badge-inactive"><span class="cust-badge-dot"></span> IQC Failed</span>'
                        : '<span class="cust-badge badge-on-hold"><span class="cust-badge-dot"></span> Pending IQC</span>');

                const prevIqcEl = document.getElementById('prevIqcInfo');
                if (prevIqcEl) {
                    if (d.iqc_no) {
                        const iqcDec = (d.iqc_decision || 'pass').toLowerCase();
                        const iqcCls = iqcDec === 'pass' ? 'badge-active' : (iqcDec === 'fail' ? 'badge-inactive' : 'badge-on-hold');
                        prevIqcEl.innerHTML = `<span style="font-family:monospace;font-weight:700;">${escHtml(d.iqc_no)}</span> <span class="cust-badge ${iqcCls}" style="margin-left:4px;"><span class="cust-badge-dot"></span> ${iqcDec.toUpperCase()}</span>`;
                    } else {
                        prevIqcEl.innerHTML = '<span style="color:#94a3b8;">Pending IQC</span>';
                    }
                }

                const lockStr = parseInt(d.inventory_locked) === 1 ? ' (Inventory Locked)' : ' (Shared)';
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})${lockStr}`;
                document.getElementById('prevChallan').textContent = `${d.challan_no} (${d.challan_date_str || '-'})`;
                document.getElementById('prevPoNum').textContent = d.po_number || '-';
                document.getElementById('prevTransport').textContent = [d.vehicle_no, d.transporter].filter(Boolean).join(' / ') || '-';
                document.getElementById('prevInwDate').textContent = d.inward_date_str || '-';
                document.getElementById('prevRemarks').textContent = d.remarks || '-';

                const editBtn = document.getElementById('editFromViewBtn');
                if (editBtn) editBtn.style.display = isEditable ? 'inline-flex' : 'none';

                const items = d.items || [];
                document.getElementById('prevLinesCount').textContent = items.length;
                const tbody = document.getElementById('prevLinesTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#94a3b8;">No items.</td></tr>';
                } else {
                    tbody.innerHTML = items.map(it => {
                        let iqcHtml = '<span style="color:#94a3b8;">-</span>';
                        if (it.iqc_decision) {
                            const dec = it.iqc_decision.toLowerCase();
                            const cls = dec === 'pass' ? 'badge-active' : (dec === 'fail' ? 'badge-inactive' : 'badge-on-hold');
                            const acc = parseFloat(it.iqc_accepted_qty || 0);
                            const rej = parseFloat(it.iqc_rejected_qty || 0);
                            iqcHtml = `
                                <span class="cust-badge ${cls}" style="padding:0 5px;font-size:9.5px;"><span class="cust-badge-dot"></span> ${dec.toUpperCase()}</span>
                                <div style="font-size:9.5px;margin-top:2px;">
                                    <span style="color:#16a34a;font-weight:600;">Acc: ${acc}</span> |
                                    <span style="color:${rej > 0 ? '#dc2626' : '#64748b'};font-weight:600;">Rej: ${rej}</span>
                                </div>
                                ${it.iqc_rejection_reason ? `<div style="font-size:9.5px;color:#dc2626;">${escHtml(it.iqc_rejection_reason)}</div>` : ''}
                            `;
                        }
                        return `
                        <tr>
                            <td>${it.line_no}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} (${escHtml(it.item_category)})</div>
                            </td>
                            <td>${escHtml(it.lot_batch_no || '-')}</td>
                            <td>${parseFloat(it.challan_qty || 0)} ${escHtml(it.uom)}</td>
                            <td><strong>${parseFloat(it.received_qty || 0)}</strong> ${escHtml(it.uom)}</td>
                            <td>${iqcHtml}</td>
                        </tr>
                    `;
                    }).join('');
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading inward.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Pure-JS Code-128B Vector SVG Barcode Generator (works 100% offline)
    function renderCode128Svg(text, height = 42) {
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
        const str = String(text || 'INW');
        let codes = [104]; // Start B
        let sum = 104;
        for (let i = 0; i < str.length; i++) {
            const c = Math.max(0, Math.min(95, str.charCodeAt(i) - 32));
            codes.push(c);
            sum += c * (i + 1);
        }
        codes.push(sum % 103);
        codes.push(106); // Stop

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

    function printInwardReceipt(id) {
        fetch(`viros_api/viros_inward.php?action=get&id=${id}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load inward receipt.', 'error');
                    return;
                }
                const d = res.data;
                const items = d.items || [];
                const st = (d.inward_status || 'pending_iqc').toLowerCase();
                const stLabel = (st === 'grn_generated' || st === 'iqc_completed' || st === 'partial_grn') ? 'IQC COMPLETED'
                    : (st === 'iqc_failed' ? 'IQC FAILED' : 'PENDING IQC');
                const lockStr = parseInt(d.inventory_locked) === 1 ? 'Inventory Locked' : 'Shared Inventory';
                const barcodeSvg = renderCode128Svg(d.inward_no, 30);

                const itemRows = items.map(it => {
                    const iqcStr = it.iqc_decision
                        ? `${it.iqc_decision.toUpperCase()} (Acc: ${parseFloat(it.iqc_accepted_qty || 0)}, Rej: ${parseFloat(it.iqc_rejected_qty || 0)})`
                        : 'Pending IQC';
                    return `
                        <tr>
                            <td style="text-align:center;">${it.line_no}</td>
                            <td style="font-family:monospace;">${escHtml(it.item_code)}</td>
                            <td>${escHtml(it.item_name)}</td>
                            <td style="font-family:monospace;">${escHtml(it.mpn || '-')}</td>
                            <td style="font-family:monospace;">${escHtml(it.lot_batch_no || '-')}</td>
                            <td style="text-align:right;">${parseFloat(it.challan_qty || 0)}</td>
                            <td style="text-align:right;font-weight:bold;">${parseFloat(it.received_qty || 0)}</td>
                            <td style="text-align:center;">${escHtml(it.uom || 'Nos')}</td>
                            <td>${escHtml(iqcStr)}</td>
                        </tr>
                    `;
                }).join('');

                const w = window.open('', '_blank', 'width=940,height=720');
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>Material Inward Receipt (GRN/IQC Done) - ${escHtml(d.inward_no)}</title>
                        <style>
                            @page { size: A4 portrait; margin: 13mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 10.5px; margin: 0; padding: 10px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
                            .cert-header h1 { font-size: 16px; margin: 0 0 3px 0; text-transform: uppercase; letter-spacing: 0.4px; }
                            .cert-header p { font-size: 10.5px; margin: 0; color: #4b5563; }
                            .inw-bc-wrap { display: inline-flex; flex-direction: column; align-items: flex-start; gap: 3px; }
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
                            <h1>MATERIAL INWARD RECEIPT (GRN)</h1>
                            <p>VIROS iEMS &bull; PCB Job Work ERP &amp; Store Receiving</p>
                        </div>

                        <div class="section-title">1. Shipment &amp; Receiving Details</div>
                        <table>
                            <tr>
                                <th style="width:18%;">Inward No</th>
                                <td style="width:32%;">${barcodeSvg}</td>
                                <th style="width:18%;">Inward Date</th>
                                <td style="width:32%;">${escHtml(d.inward_date_str || '-')}</td>
                            </tr>
                            <tr>
                                <th>Customer (Owner)</th>
                                <td>${escHtml(d.customer_name || d.customer_code)} (${escHtml(d.customer_code)}) &bull; ${lockStr}</td>
                                <th>Status</th>
                                <td style="font-weight:bold;">${stLabel}${d.iqc_no ? ` (${escHtml(d.iqc_no)})` : ''}</td>
                            </tr>
                            <tr>
                                <th>Challan / Invoice</th>
                                <td>${escHtml(d.challan_no)} (${escHtml(d.challan_date_str || '-')})</td>
                                <th>Linked Customer PO</th>
                                <td style="font-family:monospace;">${escHtml(d.po_number || '-')}</td>
                            </tr>
                            <tr>
                                <th>Vehicle / Transporter</th>
                                <td>${escHtml([d.vehicle_no, d.transporter].filter(Boolean).join(' / ') || '-')}</td>
                                <th>Received By</th>
                                <td>${escHtml(d.created_by || 'Store')}</td>
                            </tr>
                            <tr>
                                <th>Remarks</th>
                                <td colspan="3">${escHtml(d.remarks || '-')}</td>
                            </tr>
                        </table>

                        <div class="section-title">2. Received Material Manifest (${items.length} Line Items)</div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:24px;text-align:center;">#</th>
                                    <th style="width:70px;">Item Code</th>
                                    <th>Item Name</th>
                                    <th style="width:95px;">MPN</th>
                                    <th style="width:85px;">Lot / Batch</th>
                                    <th style="width:60px;text-align:right;">Challan</th>
                                    <th style="width:60px;text-align:right;">Rec Qty</th>
                                    <th style="width:40px;text-align:center;">UOM</th>
                                    <th style="width:130px;">IQC Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${itemRows || '<tr><td colspan="9" style="text-align:center;">No line items.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">3. Receiving &amp; Handover Sign-Off</div>
                        <table class="sign-table">
                            <tr>
                                <td>Received By (${escHtml(d.created_by || 'Store')})</td>
                                <td>QC Receiving Ack</td>
                                <td>Driver / Supplier Ack (${escHtml(d.inward_date_str || '')})</td>
                            </tr>
                        </table>

                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            })
            .catch(() => toast('Error generating Inward Receipt.', 'error'));
    }

    // Event Listeners
    document.getElementById('addInwBtn')?.addEventListener('click', () => openInwDrawer('add'));
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeInwDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeInwDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('addInwRowBtn')?.addEventListener('click', () => renderInwItemRow());
    inwDrawerOverlay?.addEventListener('click', e => { if (e.target === inwDrawerOverlay) closeInwDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeInwDrawer(); closeViewDrawer(); } });

    document.getElementById('inwardNo')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    // CSV Manifest Import
    const csvInput = document.getElementById('inwCsvInput');
    if (csvInput) {
        csvInput.addEventListener('change', function () {
            if (!this.files.length) return;
            const fd = new FormData();
            fd.append('csv_file', this.files[0]);
            fetch('viros_api/viros_inward.php?action=parse_csv', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status && res.items) {
                        if (inwItemsTableBody) inwItemsTableBody.innerHTML = '';
                        res.items.forEach(it => renderInwItemRow(it));
                        toast(`Loaded ${res.count} items from manifest CSV.`, 'success');
                    } else {
                        toast(res.message || 'CSV parse failed.', 'error');
                    }
                })
                .catch(() => toast('Error uploading CSV.', 'error'))
                .finally(() => { csvInput.value = ''; });
        });
    }

    // Save Material Inward
    if (inwForm) {
        inwForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const cust = document.getElementById('inwCustomerCode').value;
            if (!cust) { toast('Please select a Customer.', 'error'); return; }

            const rows = inwItemsTableBody ? inwItemsTableBody.querySelectorAll('.inw-item-row') : [];
            const items = [];
            rows.forEach(r => {
                const code = r.querySelector('.row-item-select')?.value || '';
                const name = r.querySelector('.row-item-name')?.value || '';
                const cat = r.querySelector('.row-item-cat')?.value || 'Component';
                const mpn = r.querySelector('.row-mpn')?.value || '';
                const lot = r.querySelector('.row-lot')?.value || '';
                const chQty = r.querySelector('.row-ch-qty')?.value || '0';
                const rcQty = r.querySelector('.row-rc-qty')?.value || chQty;
                const uom = r.querySelector('.row-uom')?.value || 'Nos';
                if (code || name) {
                    items.push({
                        item_code: code, item_name: name || code, item_category: cat,
                        mpn, lot_batch_no: lot, reel_count: 1,
                        challan_qty: chQty, received_qty: rcQty, uom, expiry_date: ''
                    });
                }
            });

            if (items.length === 0) {
                toast('Please add at least one valid inward item.', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveInwBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

            const fd = new FormData(inwForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_inward.php?action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message || 'Material Inward saved!', 'success');
                        closeInwDrawer();
                        setTimeout(() => location.reload(), 600);
                    } else {
                        toast(res.message || 'Failed to save inward.', 'error');
                    }
                })
                .catch(() => toast('Network error saving inward.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save Material Inward'; }
                });
        });
    }

    // Table actions
    if (inwTableBody) {
        inwTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const inw = JSON.parse(tr.dataset.inward || '{}');

            if (e.target.closest('.btn-view')) {
                openViewDrawer(inw.id);
            } else if (e.target.closest('.btn-print-inw')) {
                printInwardReceipt(inw.id);
            } else if (e.target.closest('.btn-edit')) {
                openInwDrawer('edit', inw.id);
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete Material Inward "${inw.inward_no}"?`)) {
                    const fd = new FormData();
                    fd.append('id', inw.id);
                    fetch('viros_api/viros_inward.php?action=delete', { method: 'POST', body: fd })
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

    document.getElementById('printInwReceiptBtn')?.addEventListener('click', () => {
        if (currentViewInw) {
            printInwardReceipt(currentViewInw.id);
        }
    });

    document.getElementById('editFromViewBtn')?.addEventListener('click', () => {
        if (currentViewInw) {
            closeViewDrawer();
            setTimeout(() => openInwDrawer('edit', currentViewInw.id), 150);
        }
    });

    // Filtering & Pagination
    function filterRows() {
        if (!inwTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(inwTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let visibleRows = [];
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rSt = (tr.dataset.status || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!st || rSt === st);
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
            paginationInfo.innerHTML = `Showing <strong>${total === 0 ? 0 : start + 1}-${Math.min(end, total)}</strong> of <strong>${total}</strong> Inwards`;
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
    statusFilter?.addEventListener('change', () => { currentPage = 1; filterRows(); });
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (customerFilter) customerFilter.value = '';
        if (statusFilter) statusFilter.value = '';
        if (window.VirosDropdown) {
            window.VirosDropdown.sync(customerFilter);
            window.VirosDropdown.sync(statusFilter);
        }
        currentPage = 1;
        filterRows();
    });

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = Array.from(inwTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['Inward No', 'Inward Date', 'Customer', 'Challan No', 'Challan Date', 'Linked PO', 'Total Qty', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.inward || '{}');
            csv.push([
                d.inward_no, d.inward_date, d.customer_name || d.customer_code,
                d.challan_no, d.challan_date, d.po_number || '', d.total_received_qty, d.inward_status
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_material_inward_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });

    // Import Material Inwards Drawer
    const importDrawerOverlay   = document.getElementById('importDrawerOverlay');
    const openImportBtn         = document.getElementById('openImportBtn');
    const closeImportDrawerBtn  = document.getElementById('closeImportDrawerBtn');
    const cancelImportDrawerBtn = document.getElementById('cancelImportDrawerBtn');
    const submitImportDrawerBtn = document.getElementById('submitImportDrawerBtn');
    const importDropzone        = document.getElementById('importDropzone');
    const importFileInput       = document.getElementById('inwImportFileInput');
    const importFileNameText    = document.getElementById('importFileNameText');
    const importStatusBox       = document.getElementById('importStatusBox');

    function openImportDrawer() {
        if (!importDrawerOverlay) return;
        importDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (importStatusBox) {
            importStatusBox.style.display = 'none';
            importStatusBox.textContent = '';
        }
        if (importFileNameText) {
            importFileNameText.textContent = 'Click or Drag CSV file here to upload';
        }
        if (importFileInput) importFileInput.value = '';
    }

    function closeImportDrawer() {
        if (!importDrawerOverlay) return;
        importDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    openImportBtn?.addEventListener('click', openImportDrawer);
    closeImportDrawerBtn?.addEventListener('click', closeImportDrawer);
    cancelImportDrawerBtn?.addEventListener('click', closeImportDrawer);
    importDrawerOverlay?.addEventListener('click', (e) => {
        if (e.target === importDrawerOverlay) closeImportDrawer();
    });

    function handleImportFileSelect(file) {
        if (!file || !importFileNameText) return;
        importFileNameText.textContent = `Selected: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
    }

    if (importDropzone && importFileInput) {
        importDropzone.addEventListener('click', () => importFileInput.click());
        importDropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            importDropzone.style.borderColor = '#0f172a';
            importDropzone.style.background = '#f1f5f9';
        });
        importDropzone.addEventListener('dragleave', () => {
            importDropzone.style.borderColor = '#cbd5e1';
            importDropzone.style.background = '';
        });
        importDropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            importDropzone.style.borderColor = '#cbd5e1';
            importDropzone.style.background = '';
            if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                importFileInput.files = e.dataTransfer.files;
                handleImportFileSelect(e.dataTransfer.files[0]);
            }
        });
        importFileInput.addEventListener('change', function () {
            if (this.files && this.files.length > 0) handleImportFileSelect(this.files[0]);
        });
    }

    submitImportDrawerBtn?.addEventListener('click', function () {
        if (!importFileInput || !importFileInput.files || importFileInput.files.length === 0) {
            toast('Please select a CSV file first.', 'error');
            return;
        }
        const fd = new FormData();
        fd.append('csv_file', importFileInput.files[0]);

        submitImportDrawerBtn.disabled = true;
        submitImportDrawerBtn.innerHTML = 'Importing...';

        if (importStatusBox) {
            importStatusBox.style.display = 'block';
            importStatusBox.style.background = '#f8fafc';
            importStatusBox.style.color = '#334155';
            importStatusBox.style.border = '1px solid #e2e8f0';
            importStatusBox.innerHTML = 'Uploading and processing CSV rows...';
        }

        fetch('viros_api/viros_inward.php?action=import', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    if (importStatusBox) {
                        importStatusBox.style.background = '#ecfdf5';
                        importStatusBox.style.color = '#065f46';
                        importStatusBox.style.border = '1px solid #a7f3d0';
                        const errNote = res.errors && res.errors.length ? `<br><small>${res.errors.join('<br>')}</small>` : '';
                        importStatusBox.innerHTML = `<strong>Import Successful!</strong><br>${res.imported} Inward(s) created, ${res.updated} updated, ${res.skipped} skipped.${errNote}`;
                    }
                    toast(res.message || 'Import completed!', 'success');
                    setTimeout(() => location.reload(), 1200);
                } else {
                    if (importStatusBox) {
                        importStatusBox.style.background = '#fef2f2';
                        importStatusBox.style.color = '#991b1b';
                        importStatusBox.style.border = '1px solid #fecaca';
                        importStatusBox.innerHTML = `<strong>Import Failed:</strong> ${res.message || 'Unknown error'}`;
                    }
                    toast(res.message || 'Import error.', 'error');
                }
            })
            .catch(() => {
                if (importStatusBox) {
                    importStatusBox.style.background = '#fef2f2';
                    importStatusBox.style.color = '#991b1b';
                    importStatusBox.style.border = '1px solid #fecaca';
                    importStatusBox.innerHTML = 'Network or server error while importing file.';
                }
                toast('Network error during import.', 'error');
            })
            .finally(() => {
                submitImportDrawerBtn.disabled = false;
                submitImportDrawerBtn.innerHTML = 'Upload &amp; Import';
            });
    });

    filterRows();
});

/**
 * iEMS - GRN (Goods Receipt Note) & Packet Label JS
 * File: viros_js/viros_grn.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const grnDrawerOverlay = document.getElementById('grnDrawerOverlay');
    const viewGrnDrawerOverlay = document.getElementById('viewGrnDrawerOverlay');
    const grnForm = document.getElementById('grnForm');
    const grnInwardSelect = document.getElementById('grnInwardId');
    const grnInwardItemsBody = document.getElementById('grnInwardItemsBody');
    const grnSplitConfigBlock = document.getElementById('grnSplitConfigBlock');
    const grnPacketsBlock = document.getElementById('grnPacketsBlock');
    const grnPacketsBody = document.getElementById('grnPacketsBody');
    const grnTableBody = document.getElementById('grnTableBody');

    let currentViewGrn = null;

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
        } else if (type === 'error') {
            alert(msg);
        } else {
            console.log(`[Toast ${type}]: ${msg}`);
        }
    }

    function openGrnDrawer() {
        if (!grnDrawerOverlay) return;
        grnDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (grnForm) {
            grnForm.reset();
            if (window.VirosDropdown) window.VirosDropdown.sync(grnForm);
        }
        if (grnSplitConfigBlock) grnSplitConfigBlock.style.display = 'none';
        if (grnPacketsBlock) grnPacketsBlock.style.display = 'none';
        if (grnInwardItemsBody) grnInwardItemsBody.innerHTML = '';
        if (grnPacketsBody) grnPacketsBody.innerHTML = '';

        fetch('viros_api/viros_grn.php?action=next_grn_no')
            .then(r => r.json())
            .then(res => {
                const el = document.getElementById('grnNoPreview');
                if (el && res.status) el.value = res.next_grn_no;
            });
    }

    function closeGrnDrawer() {
        if (grnDrawerOverlay) grnDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('addGrnBtn')?.addEventListener('click', openGrnDrawer);
    document.getElementById('closeGrnDrawerBtn')?.addEventListener('click', closeGrnDrawer);
    document.getElementById('cancelGrnDrawerBtn')?.addEventListener('click', closeGrnDrawer);
    grnDrawerOverlay?.addEventListener('click', e => { if (e.target === grnDrawerOverlay) closeGrnDrawer(); });

    const toggleGrnPacketsBtn = document.getElementById('toggleGrnPacketsBtn');
    const grnPacketsTableWrap = document.getElementById('grnPacketsTableWrap');
    toggleGrnPacketsBtn?.addEventListener('click', () => {
        if (!grnPacketsTableWrap) return;
        const hidden = grnPacketsTableWrap.style.display === 'none';
        grnPacketsTableWrap.style.display = hidden ? '' : 'none';
        toggleGrnPacketsBtn.textContent = hidden ? 'Hide Details' : 'Show Details';
    });

    function updatePacketSummary() {
        const rows = Array.from(grnPacketsBody?.querySelectorAll('tr') || []);
        let sum = 0;
        rows.forEach((tr, idx) => {
            const pNo = tr.querySelector('.pkt-no-cell');
            if (pNo) pNo.textContent = idx + 1;
            sum += parseFloat(tr.querySelector('.pkt-qty')?.value || 0);
        });
        const cntEl = document.getElementById('grnPacketCount');
        const sumEl = document.getElementById('grnPacketQtySum');
        if (cntEl) cntEl.textContent = rows.length;
        if (sumEl) sumEl.textContent = `Total: ${parseFloat(sum.toFixed(4))}`;
    }



    function appendPacketRow(pkt) {
        if (!grnPacketsBody) return;
        const tr = document.createElement('tr');
        tr.dataset.inwardItemId = pkt.inward_item_id || '';
        tr.dataset.lineNo = pkt.line_no || 1;
        tr.dataset.itemCode = pkt.item_code || '';
        tr.dataset.itemName = pkt.item_name || '';
        tr.dataset.mpn = pkt.mpn || '';
        tr.dataset.cpn = pkt.cpn || '';
        tr.dataset.uom = pkt.uom || 'Nos';

        tr.innerHTML = `
            <td class="pkt-no-cell" style="text-align:center;font-weight:600;color:#64748b;"></td>
            <td style="overflow:hidden;">
                <div style="font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escHtml(pkt.item_name)}">${escHtml(pkt.item_name)}</div>
                <div style="font-size:10px;color:#64748b;font-family:monospace;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escHtml(pkt.item_code)}${pkt.mpn ? ' | MPN: ' + escHtml(pkt.mpn) : ''}</div>
            </td>
            <td><input type="text" autocomplete="off" class="cust-form-input pkt-bin" value="${escHtml(pkt.bin_location || '')}" placeholder="Bin Loc" style="height:24px;font-size:10.5px;width:100%;"></td>
            <td><input type="text" autocomplete="off" class="cust-form-input pkt-msl" value="${escHtml(pkt.msl || '')}" placeholder="MSL" style="height:24px;font-size:10.5px;width:100%;"></td>
            <td><input type="text" class="cust-form-input pkt-batch" value="${escHtml(pkt.batch_code || '')}" style="height:24px;font-size:10.5px;width:100%;"></td>
            <td><input type="date" class="cust-form-input pkt-mfg" value="${escHtml(pkt.mfg_date || '')}" style="height:24px;font-size:10px;width:100%;"></td>
            <td><input type="date" class="cust-form-input pkt-exp" value="${escHtml(pkt.expiry_date || '')}" style="height:24px;font-size:10px;width:100%;"></td>
            <td><input type="number" step="0.0001" min="0.0001" class="cust-form-input pkt-qty" value="${pkt.packet_qty}" style="height:24px;font-size:10.5px;font-weight:700;width:100%;"></td>
            <td style="font-family:monospace;">${escHtml(pkt.uom || 'Nos')}</td>
            <td style="text-align:center;">
                <button type="button" class="btn-rm-pkt" style="background:none;border:none;color:#94a3b8;cursor:pointer;font-size:14px;">&times;</button>
            </td>
        `;
        tr.querySelector('.pkt-qty')?.addEventListener('input', updatePacketSummary);
        tr.querySelector('.btn-rm-pkt')?.addEventListener('click', () => {
            tr.remove();
            updatePacketSummary();
        });
        grnPacketsBody.appendChild(tr);
    }

    grnInwardSelect?.addEventListener('change', function () {
        const inwId = this.value;
        if (!inwId) {
            if (grnSplitConfigBlock) grnSplitConfigBlock.style.display = 'none';
            if (grnPacketsBlock) grnPacketsBlock.style.display = 'none';
            return;
        }
        fetch(`viros_api/viros_grn.php?action=get_inward_items&inward_id=${inwId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status) {
                    toast(res.message || 'Failed to load inward items.', 'error');
                    return;
                }
                const items = res.items || [];
                const hdr = res.header || {};
                if (grnSplitConfigBlock) grnSplitConfigBlock.style.display = 'block';
                if (grnPacketsBody) grnPacketsBody.innerHTML = '';
                if (grnPacketsBlock) grnPacketsBlock.style.display = 'block';

                const today = new Date().toISOString().slice(0, 10);
                grnInwardItemsBody.innerHTML = items.map((it, idx) => {
                    const recQty = parseFloat(it.received_qty || 0);
                    const defPkts = Math.max(1, parseInt(it.reel_count || 1));
                    const defBatch = it.lot_batch_no || hdr.challan_date || today;
                    const perEach = parseFloat((recQty / defPkts).toFixed(4));
                    return `
                        <tr data-item='${escHtml(JSON.stringify(it))}'>
                            <td style="text-align:center;font-weight:600;color:#64748b;">${idx + 1}</td>
                            <td style="overflow:hidden;">
                                <div style="font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escHtml(it.item_name)}">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escHtml(it.item_code)}${it.mpn ? ' | ' + escHtml(it.mpn) : ''}</div>
                            </td>
                            <td>
                                <div><strong>${recQty}</strong> ${escHtml(it.uom)}</div>
                                <div class="split-per-preview" style="font-size:9px;color:#64748b;line-height:1.1;">${perEach}/each</div>
                            </td>
                            <td>
                                <input type="number" min="1" max="500" class="cust-form-input split-pkt-count" value="${defPkts}" style="height:25px;font-size:10.5px;width:100%;">
                            </td>
                            <td><input type="text" autocomplete="off" class="cust-form-input split-bin" value="" placeholder="Bin Loc" style="height:25px;font-size:10.5px;width:100%;"></td>
                            <td><input type="text" autocomplete="off" class="cust-form-input split-msl" value="" placeholder="MSL" style="height:25px;font-size:10.5px;width:100%;"></td>
                            <td><input type="text" class="cust-form-input split-batch" value="${escHtml(defBatch)}" style="height:25px;font-size:10.5px;width:100%;"></td>
                            <td><input type="date" class="cust-form-input split-mfg" value="${today}" style="height:25px;font-size:10px;width:100%;"></td>
                            <td><input type="date" class="cust-form-input split-exp" value="${escHtml(it.expiry_date || '')}" style="height:25px;font-size:10px;width:100%;"></td>
                        </tr>`;
                }).join('');

                // Auto-split all items initially
                grnInwardItemsBody.querySelectorAll('tr').forEach(tr => splitItemRow(tr, false));
                updatePacketSummary();

                // Live auto-update Step 3 whenever count, bin, msl, batch, mfg, or expiry changes in Step 2
                grnInwardItemsBody.querySelectorAll('.split-pkt-count, .split-bin, .split-msl, .split-batch, .split-mfg, .split-exp').forEach(inp => {
                    inp.addEventListener('input', function () {
                        const tr = this.closest('tr');
                        if (!tr) return;
                        const it = JSON.parse(tr.dataset.item || '{}');
                        const total = parseFloat(it.received_qty || 0);
                        const cnt = Math.max(1, parseInt(tr.querySelector('.split-pkt-count')?.value || 1));
                        const prevEl = tr.querySelector('.split-per-preview');
                        if (prevEl) prevEl.textContent = `${parseFloat((total / cnt).toFixed(4))} ${it.uom || ''} / each`;
                        splitItemRow(tr, true);
                        updatePacketSummary();
                    });
                });
            });
    });

    function splitItemRow(cfgTr, replaceExistingForLine) {
        const it = JSON.parse(cfgTr.dataset.item || '{}');
        const count = Math.max(1, parseInt(cfgTr.querySelector('.split-pkt-count')?.value || 1));
        const binLoc = cfgTr.querySelector('.split-bin')?.value || '';
        const msl = cfgTr.querySelector('.split-msl')?.value || '';
        const batch = cfgTr.querySelector('.split-batch')?.value || '';
        const mfg = cfgTr.querySelector('.split-mfg')?.value || '';
        const exp = cfgTr.querySelector('.split-exp')?.value || '';
        const total = parseFloat(it.received_qty || 0);

        if (replaceExistingForLine && grnPacketsBody) {
            grnPacketsBody.querySelectorAll(`tr[data-inward-item-id="${it.id}"]`).forEach(r => r.remove());
        }

        const perPkt = Math.floor((total / count) * 10000) / 10000;
        let running = 0;
        for (let i = 1; i <= count; i++) {
            let q = (i === count) ? parseFloat((total - running).toFixed(4)) : perPkt;
            if (q <= 0) q = perPkt;
            running += q;
            appendPacketRow({
                inward_item_id: it.id,
                line_no: it.line_no || 1,
                item_code: it.item_code,
                item_name: it.item_name,
                mpn: it.mpn || '',
                cpn: it.cpn || '',
                bin_location: binLoc,
                msl: msl,
                batch_code: batch,
                mfg_date: mfg,
                expiry_date: exp,
                packet_qty: q,
                uom: it.uom || 'Nos'
            });
        }
    }

    grnForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const pktRows = Array.from(grnPacketsBody?.querySelectorAll('tr') || []);
        if (pktRows.length === 0) {
            toast('Please generate at least one Packet/Reel/Box row.', 'error');
            return;
        }
        const packets = pktRows.map((tr, idx) => ({
            inward_item_id: tr.dataset.inwardItemId || null,
            line_no: tr.dataset.lineNo || 1,
            packet_no: idx + 1,
            item_code: tr.dataset.itemCode,
            item_name: tr.dataset.itemName,
            mpn: tr.dataset.mpn || '',
            cpn: tr.dataset.cpn || '',
            uom: tr.dataset.uom || 'Nos',
            bin_location: tr.querySelector('.pkt-bin')?.value.trim() || '',
            msl: tr.querySelector('.pkt-msl')?.value.trim() || '',
            batch_code: tr.querySelector('.pkt-batch')?.value.trim() || '',
            mfg_date: tr.querySelector('.pkt-mfg')?.value || '',
            expiry_date: tr.querySelector('.pkt-exp')?.value || '',
            packet_qty: parseFloat(tr.querySelector('.pkt-qty')?.value || 0)
        })).filter(p => p.packet_qty > 0);

        const btn = document.getElementById('saveGrnBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Generating...'; }

        const fd = new FormData(grnForm);
        fd.append('packets', JSON.stringify(packets));

        fetch('viros_api/viros_grn.php?action=save', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message || 'GRN Generated!', 'success');
                    closeGrnDrawer();
                    if (res.grn_id && confirm(`${res.grn_no} generated with ${res.packets} Packet/Reel/Box labels.\nPrint all ${res.packets} QR labels now?`)) {
                        printGrnLabels(res.grn_id);
                    }
                    setTimeout(() => location.reload(), 1200);
                } else {
                    toast(res.message || 'Failed to generate GRN.', 'error');
                }
            })
            .catch(() => toast('Network error saving GRN.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Save & Generate GRN'; } });
    });

    function openViewGrnDrawer(grnId) {
        if (!viewGrnDrawerOverlay) return;
        fetch(`viros_api/viros_grn.php?action=get&id=${grnId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load GRN.', 'error');
                    return;
                }
                const d = res.data;
                currentViewGrn = d;
                document.getElementById('vGrnNo').textContent = d.grn_no;
                document.getElementById('vGrnInward').textContent = `${d.inward_no} (Challan: ${d.challan_no || '-'})`;
                document.getElementById('vGrnCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('vGrnDate').textContent = d.grn_date_str || '-';

                const pkts = d.packets || [];
                document.getElementById('vGrnPktCount').textContent = pkts.length;
                document.getElementById('vGrnPacketsBody').innerHTML = pkts.map((p, idx) => `
                    <tr>
                        <td style="text-align:center;font-weight:600;color:#64748b;">${idx + 1}</td>
                        <td style="font-family:monospace;font-weight:700;color:#0f172a;">${escHtml(p.unique_reel_id)}</td>
                        <td style="overflow:hidden;">
                            <div style="font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escHtml(p.item_name)}">${escHtml(p.item_name)}</div>
                            <div style="font-size:10px;color:#64748b;font-family:monospace;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escHtml(p.item_code)}${p.mpn ? ' | ' + escHtml(p.mpn) : ''}</div>
                        </td>
                        <td style="font-family:monospace;">${escHtml(p.bin_location || '-')}</td>
                        <td style="font-family:monospace;">${escHtml(p.msl || '-')}</td>
                        <td style="font-family:monospace;">${escHtml(p.batch_code || '-')}</td>
                        <td style="font-size:10px;">Mfg: ${escHtml(p.mfg_date_str || '-')}<br>Exp: ${escHtml(p.expiry_date_str || '-')}</td>
                        <td><strong>${parseFloat(p.packet_qty)}</strong> ${escHtml(p.uom)}</td>
                    </tr>
                `).join('');

                viewGrnDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            });
    }

    function closeViewGrnDrawer() {
        if (viewGrnDrawerOverlay) viewGrnDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('closeViewGrnBtn')?.addEventListener('click', closeViewGrnDrawer);
    document.getElementById('closeViewGrnFooterBtn')?.addEventListener('click', closeViewGrnDrawer);
    viewGrnDrawerOverlay?.addEventListener('click', e => { if (e.target === viewGrnDrawerOverlay) closeViewGrnDrawer(); });

    function printGrnLabels(grnId) {
        fetch(`viros_api/viros_grn.php?action=get&id=${grnId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Unable to load GRN labels.', 'error');
                    return;
                }
                const d = res.data;
                const pkts = d.packets || [];
                if (pkts.length === 0) { toast('No Packet/Reel/Box labels found.', 'error'); return; }

                const now = new Date();
                const pad2 = n => String(n).padStart(2, '0');
                const printDate = `${pad2(now.getDate())}-${pad2(now.getMonth() + 1)}-${now.getFullYear()}`;
                const printTime = `${pad2(now.getHours())}:${pad2(now.getMinutes())}`;
                const orderNo = d.po_number || d.inward_no || '-';

                const labelsHtml = pkts.map((p, idx) => {
                    const storeQrSvg = typeof window.virosRenderQrSvg === 'function'
                        ? window.virosRenderQrSvg(p.qr_payload, 44)
                        : '';
                    const mounterPayload = [
                        p.mpn || p.item_code,
                        p.unique_reel_id,
                        parseFloat(p.packet_qty || 0).toFixed(2)
                    ].join('@');
                    const mounterQrSvg = typeof window.virosRenderQrSvg === 'function'
                        ? window.virosRenderQrSvg(mounterPayload, 42)
                        : '';
                    const partCode = p.cpn || p.item_code || '-';
                    const qtyStr = parseFloat(p.packet_qty || 0).toFixed(3);

                    return `
                        <div class="lbl-page">
                            <div class="lbl-box">
                                <!-- Top Row -->
                                <div class="lbl-row-top">
                                    <div class="lbl-top-left">
                                        <div class="lbl-brand">IEMS</div>
                                        <div class="lbl-skid-lbl">(S)SKID:</div>
                                        <div class="lbl-skid-val">${escHtml(p.unique_reel_id)}</div>
                                    </div>
                                    <div class="lbl-top-qr">
                                        ${storeQrSvg}
                                        <div class="lbl-qr-cap">QR FOR STORE</div>
                                    </div>
                                    <div class="lbl-top-right">
                                        <div><span class="lbl-k">USER:</span> ${escHtml(d.created_by || 'Admin')}</div>
                                        <div><span class="lbl-k">DATE:</span> ${escHtml(printDate)}</div>
                                        <div><span class="lbl-k">TIME:</span> ${escHtml(printTime)}</div>
                                        <div><span class="lbl-k">ORDER:</span> ${escHtml(orderNo)}</div>
                                    </div>
                                </div>

                                <!-- Middle Row -->
                                <div class="lbl-row-mid">
                                    <div class="lbl-mid-left">
                                        <div class="lbl-split">
                                            <span><span class="lbl-k">P/N:</span> <strong>${escHtml(partCode)}</strong></span>
                                            <span><span class="lbl-k">WH:</span> ${escHtml(d.wh_location || 'RM-STORE')}</span>
                                        </div>
                                        <div class="lbl-desc"><span class="lbl-k">DESC:</span> ${escHtml(p.item_name)}</div>
                                        <div class="lbl-split">
                                            <span><span class="lbl-k">INV No.:</span> ${escHtml(d.challan_no || '-')}</span>
                                            <span><span class="lbl-k">INV DT:</span> ${escHtml(d.challan_date_str || d.grn_date_str || '-')}</span>
                                        </div>
                                        <div class="lbl-split">
                                            <span><span class="lbl-k">BP:</span> ${escHtml(d.customer_code || '-')}</span>
                                            <span><span class="lbl-k">IPN:</span> <strong>${escHtml(p.item_code || '-')}</strong></span>
                                        </div>
                                        <div class="lbl-desc"><span class="lbl-k">BP Name:</span> ${escHtml(d.customer_name || '-')}</div>
                                    </div>
                                    <div class="lbl-mid-qr">
                                        ${mounterQrSvg}
                                        <div class="lbl-qr-cap">QR For Mounter</div>
                                    </div>
                                </div>

                                <!-- Bottom Row -->
                                <div class="lbl-row-bot">
                                    <div class="lbl-bot-col">
                                        <div><span class="lbl-k">Counter:</span> <strong>${idx + 1}/${pkts.length}</strong></div>
                                        <div><span class="lbl-k">MSL:</span> ${escHtml(p.msl || '-')}</div>
                                        <div><span class="lbl-k">SLED:</span> ${escHtml(p.expiry_date_str || '-')}</div>
                                        <div class="lbl-desc"><span class="lbl-k">MPN:</span> ${escHtml(p.mpn || '-')}</div>
                                    </div>
                                    <div class="lbl-bot-col">
                                        <div><span class="lbl-k">(BT)BTH:</span> ${escHtml(p.batch_code || '-')}</div>
                                        <div><span class="lbl-k">(Q) QTY:</span> <strong>${qtyStr}</strong> ${escHtml(p.uom || '')}</div>
                                        <div style="display:flex;align-items:center;gap:4px;"><span class="lbl-k">INSP:</span> <span class="lbl-chk"></span></div>
                                        <div><span class="lbl-k">MFT DT:</span> ${escHtml(p.mfg_date_str || '-')}</div>
                                        <div><span class="lbl-k">Bin Loc:</span> ${escHtml(p.bin_location || '-')}</div>
                                    </div>
                                </div>
                            </div>
                        </div>`;
                }).join('');

                const w = window.open('', '_blank', 'width=720,height=600');
                if (!w) { toast('Popup blocked! Allow popups to print labels.', 'error'); return; }
                w.document.write(`<!DOCTYPE html><html><head><title>GRN Labels - ${escHtml(d.grn_no)}</title><style>
                    @page { size: 75mm 38mm; margin: 0; }
                    * { box-sizing: border-box; }
                    body { font-family: "Courier New", Consolas, monospace; margin: 0; padding: 0; background: #fff; color: #000; }
                    .lbl-page { width: 75mm; height: 38mm; padding: 2.2mm 2mm 1mm 2mm; page-break-after: always; overflow: hidden; }
                    .lbl-page:last-child { page-break-after: auto; }
                    .lbl-box { width: 100%; height: 100%; border: none; display: flex; flex-direction: column; justify-content: space-between; padding: 0; font-size: 5pt; font-weight: 600; line-height: 1.02; }
                    .lbl-k { font-weight: 800; }
                    .lbl-row-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 1.2mm; padding-bottom: 0; }
                    .lbl-top-left { flex: 1.1; min-width: 0; }
                    .lbl-brand { font-family: Arial, sans-serif; font-weight: 800; font-size: 7.2pt; letter-spacing: 0.3px; display: inline-block; margin-bottom: 0.1mm; }
                    .lbl-skid-lbl { font-size: 5.3pt; font-weight: 800; }
                    .lbl-skid-val { font-size: 6.2pt; font-weight: 800; word-break: break-all; }
                    .lbl-top-qr { flex: 0 0 auto; text-align: center; line-height: 1; }
                    .lbl-qr-cap { font-family: Arial, sans-serif; font-size: 4.6pt; font-weight: 800; margin-top: 0.1mm; line-height: 1; }
                    .lbl-top-right { flex: 1.1; min-width: 0; font-size: 5.2pt; }
                    .lbl-row-mid { display: flex; align-items: center; justify-content: space-between; gap: 1.2mm; padding: 0; }
                    .lbl-mid-left { flex: 1; min-width: 0; }
                    .lbl-mid-qr { flex: 0 0 auto; text-align: center; line-height: 1; }
                    .lbl-split { display: flex; justify-content: space-between; gap: 1mm; white-space: nowrap; overflow: hidden; }
                    .lbl-desc { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                    .lbl-row-bot { display: flex; justify-content: space-between; gap: 1.5mm; padding-top: 0; }
                    .lbl-bot-col { flex: 1; min-width: 0; }
                    .lbl-chk { display: inline-block; width: 2.5mm; height: 1.8mm; border: 0.8px solid #000; }
                </style></head><body>${labelsHtml}<script>window.onload=function(){window.print();};<\/script></body></html>`);
                w.document.close();

                const fd = new FormData();
                fd.append('id', grnId);
                fetch('viros_api/viros_grn.php?action=mark_printed', { method: 'POST', body: fd });
            });
    }

    document.getElementById('printAllGrnLabelsBtn')?.addEventListener('click', () => {
        if (currentViewGrn) printGrnLabels(currentViewGrn.id);
    });

    grnTableBody?.addEventListener('click', function (e) {
        const tr = e.target.closest('tr');
        if (!tr || tr.classList.contains('empty-state-row')) return;
        const g = JSON.parse(tr.dataset.grn || '{}');
        if (e.target.closest('.btn-view')) {
            openViewGrnDrawer(g.id);
        } else if (e.target.closest('.btn-print')) {
            printGrnLabels(g.id);
        } else if (e.target.closest('.btn-delete')) {
            if (confirm(`Delete GRN "${g.grn_no}" and all its Packet/Reel/Box labels?`)) {
                const fd = new FormData();
                fd.append('id', g.id);
                fetch('viros_api/viros_grn.php?action=delete', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status) { toast(res.message, 'success'); tr.remove(); }
                        else toast(res.message || 'Delete failed.', 'error');
                    });
            }
        }
    });

    // Search & Filter
    const searchIn = document.getElementById('grnSearchInput');
    const custFilt = document.getElementById('customerFilter');
    function filterGrns() {
        const q = (searchIn?.value || '').trim().toLowerCase();
        const c = (custFilt?.value || '').trim().toLowerCase();
        grnTableBody?.querySelectorAll('tr:not(.empty-state-row)').forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rc = (tr.dataset.customer || '').toLowerCase();
            tr.style.display = ((!q || txt.includes(q)) && (!c || rc === c)) ? '' : 'none';
        });
    }
    searchIn?.addEventListener('input', filterGrns);
    custFilt?.addEventListener('change', filterGrns);
    document.getElementById('resetFiltersBtn')?.addEventListener('click', () => {
        if (searchIn) searchIn.value = '';
        if (custFilt) custFilt.value = '';
        if (window.VirosDropdown) window.VirosDropdown.sync(document.querySelector('.cust-filter-card'));
        filterGrns();
    });
});

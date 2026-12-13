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
    const reqModeSelect = document.getElementById('reqMode');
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
            }).catch(() => { });
    }

    function loadBomPreview() {
        const bomId = bomSelect?.value;
        const qty = Math.max(1, parseFloat(pcbQtyInput?.value || '1'));
        const mode = reqModeSelect?.value || 'full';
        const hintBanner = document.getElementById('ecnDeltaHintBanner');
        if (hintBanner) { hintBanner.style.display = 'none'; hintBanner.innerHTML = ''; }

        if (!bomId) {
            previewBody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:18px;">Select an Approved BOM above to calculate component requirements.</td></tr>';
            return;
        }
        fetch(`viros_api/viros_rm_requisition.php?action=bom_preview&bom_id=${bomId}&pcb_qty=${qty}&mode=${encodeURIComponent(mode)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status) {
                    previewBody.innerHTML = `<tr><td colspan="4" style="text-align:center;color:#dc2626;padding:18px;">${escHtml(res.message || 'Unable to preview BOM.')}</td></tr>`;
                    return;
                }
                const items = res.data?.items || [];
                const prevBom = res.data?.prev_bom;
                const mrnHints = res.data?.mrn_hints || [];

                if (mode === 'ecn_delta' && hintBanner && prevBom) {
                    let hHtml = `<strong>ECN Delta Mode:</strong> Comparing against <strong>${escHtml(prevBom.bom_code)} (${escHtml(prevBom.ecn_version)})</strong> for <strong>${qty} PCBs</strong> (unchanged items skipped).`;
                    if (mrnHints.length > 0) {
                        const mrnList = mrnHints.map(m => `${escHtml(m.item_name)} (<code>${escHtml(m.item_code)}</code>): <strong>${m.return_qty} ${escHtml(m.uom)}</strong>`).join(', ');
                        hHtml += `<div style="margin-top:4px;color:#b45309;"><strong>MRN Return Suggested (Decreased/Removed):</strong> ${mrnList}</div>`;
                    }
                    hintBanner.innerHTML = hHtml;
                    hintBanner.style.display = 'block';
                }

                const relBlock = document.getElementById('reqRelatedPreviewBlock');
                const relBody  = document.getElementById('reqRelatedPreviewBody');
                const mainItems = items.filter(it => (it.item_kind || 'bom') !== 'related');
                const relItems  = items.filter(it => it.item_kind === 'related');

                const renderPreviewRows = (list, defaultChecked) => list.map(it => {
                    const ok = it.avail_qty >= it.required_qty;
                    const inProd = parseFloat(it.in_prod_qty || 0);
                    const tagHtml = it.delta_tag
                        ? ` <span class="cust-badge" style="background:#dcfce7;color:#166534;border:1px solid #86efac;font-size:9px;padding:0 4px;">+${escHtml(it.delta_tag)}</span>`
                        : '';
                    const alts = Array.isArray(it.alternates) ? it.alternates : [];
                    let altSwitchHtml = '';
                    if (alts.length > 0) {
                        const mainOpt = `<option value="${escHtml(it.item_code)}" data-avail="${it.avail_qty}" data-inprod="${inProd}" data-uom="${escHtml(it.uom)}">Main: ${escHtml(it.item_name)} (${escHtml(it.item_code)}) — Stock: ${it.avail_qty}</option>`;
                        const altOpts = alts.map(a => {
                            const mpnTxt = a.mpn ? ` [${escHtml(a.mpn)}]` : '';
                            return `<option value="${escHtml(a.item_code)}" data-avail="${a.avail_qty}" data-inprod="${a.in_prod_qty}" data-uom="${escHtml(a.uom)}">Alt ${a.slot}: ${escHtml(a.item_name)} (${escHtml(a.item_code)})${mpnTxt} — Stock: ${a.avail_qty}</option>`;
                        }).join('');
                        altSwitchHtml = `
                            <div style="margin-top:4px;">
                                <select class="cust-form-select req-alt-switch" style="height:24px;font-size:10px;padding:1px 6px;width:100%;max-width:100%;">
                                    ${mainOpt}${altOpts}
                                </select>
                            </div>`;
                    }
                    return `
                        <tr>
                            <td style="text-align:center;">
                                <input type="checkbox" class="req-item-chk" data-orig-code="${escHtml(it.item_code)}" data-code="${escHtml(it.item_code)}" data-kind="${escHtml(it.item_kind || 'bom')}" ${defaultChecked ? 'checked' : ''}>
                            </td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}${tagHtml}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;" class="req-code-label">${escHtml(it.item_code)}</div>
                                ${altSwitchHtml}
                            </td>
                            <td>${it.qty_per_pcb}</td>
                            <td class="req-avail-cell" style="font-weight:700;color:${ok ? '#16a34a' : '#dc2626'};">${it.avail_qty} ${escHtml(it.uom)}</td>
                            <td class="req-inprod-cell" style="font-weight:700;color:${inProd > 0 ? '#1e40af' : '#94a3b8'};">${inProd} ${escHtml(it.uom)}</td>
                            <td style="padding:6px 8px;">
                                <div style="display:flex;align-items:center;gap:4px;">
                                    <input type="number" step="0.0001" min="0.0001" class="cust-form-input req-qty-in" value="${it.required_qty}" style="width:66px;min-width:0;height:25px;font-size:10.5px;padding:2px 5px;font-weight:700;">
                                    <span style="font-size:10px;color:#64748b;white-space:nowrap;flex-shrink:0;">${escHtml(it.uom)}</span>
                                </div>
                            </td>
                        </tr>
                    `;
                }).join('');

                if (mainItems.length === 0) {
                    previewBody.innerHTML = `<tr><td colspan="6" style="text-align:center;color:#94a3b8;padding:18px;">${mode === 'ecn_delta' ? 'No extra or newly added components required for this ECN.' : 'No main BOM items found.'}</td></tr>`;
                } else {
                    previewBody.innerHTML = renderPreviewRows(mainItems, true);
                    previewBody.querySelectorAll('.req-alt-switch').forEach(sel => {
                        sel.addEventListener('change', function () {
                            const tr = this.closest('tr');
                            const opt = this.options[this.selectedIndex];
                            if (!tr || !opt) return;
                            const chk = tr.querySelector('.req-item-chk');
                            const codeLbl = tr.querySelector('.req-code-label');
                            const availCell = tr.querySelector('.req-avail-cell');
                            const inProdCell = tr.querySelector('.req-inprod-cell');
                            const reqQty = parseFloat(tr.querySelector('.req-qty-in')?.value || 0);
                            const avail = parseFloat(opt.dataset.avail || 0);
                            const inProd = parseFloat(opt.dataset.inprod || 0);
                            const uom = opt.dataset.uom || 'Nos';
                            if (chk) chk.dataset.code = opt.value;
                            if (codeLbl) codeLbl.textContent = opt.value;
                            if (availCell) {
                                availCell.textContent = `${avail} ${uom}`;
                                availCell.style.color = avail >= reqQty ? '#16a34a' : '#dc2626';
                            }
                            if (inProdCell) {
                                inProdCell.textContent = `${inProd} ${uom}`;
                                inProdCell.style.color = inProd > 0 ? '#1e40af' : '#94a3b8';
                            }
                        });
                    });
                }

                if (relBlock && relBody) {
                    if (relItems.length > 0) {
                        relBlock.style.display = 'block';
                        relBody.innerHTML = renderPreviewRows(relItems, false);
                    } else {
                        relBlock.style.display = 'none';
                        relBody.innerHTML = '';
                    }
                }
            });
    }

    poItemSelect?.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        const warnBox = document.getElementById('poEcnWarningBanner');
        if (warnBox) { warnBox.style.display = 'none'; warnBox.innerHTML = ''; }

        if (opt && opt.dataset.bomId) {
            bomSelect.value = opt.dataset.bomId;
            if (opt.dataset.qty) pcbQtyInput.value = parseFloat(opt.dataset.qty);
            if (window.VirosDropdown && reqForm) window.VirosDropdown.sync(reqForm);
            loadBomPreview();

            if (opt.dataset.latestBomId && parseInt(opt.dataset.latestBomId) > 0) {
                if (warnBox) {
                    warnBox.innerHTML = `
                        <span>&#9888; This PO uses superseded BOM (<strong>${escHtml(opt.dataset.ecn || 'Old')}</strong>). Latest Approved ECN is <strong>${escHtml(opt.dataset.latestBomCode)} (${escHtml(opt.dataset.latestEcn)})</strong>.</span>
                        <button type="button" class="cust-btn cust-btn-primary" id="switchToLatestBomBtn" style="height:24px;font-size:10.5px;padding:0 10px;">Switch to ${escHtml(opt.dataset.latestEcn)}</button>
                    `;
                    warnBox.style.display = 'flex';
                    document.getElementById('switchToLatestBomBtn')?.addEventListener('click', () => {
                        bomSelect.value = opt.dataset.latestBomId;
                        if (window.VirosDropdown && reqForm) window.VirosDropdown.sync(reqForm);
                        loadBomPreview();
                        warnBox.style.display = 'none';
                        toast(`Switched to ${opt.dataset.latestBomCode} (${opt.dataset.latestEcn})`, 'success');
                    });
                }
            }
        }
    });
    bomSelect?.addEventListener('change', loadBomPreview);
    reqModeSelect?.addEventListener('change', loadBomPreview);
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
        previewBody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#94a3b8;padding:18px;">Select an Approved BOM above to calculate component requirements.</td></tr>';
        const relBlock = document.getElementById('reqRelatedPreviewBlock');
        const relBody  = document.getElementById('reqRelatedPreviewBody');
        if (relBlock) relBlock.style.display = 'none';
        if (relBody) relBody.innerHTML = '';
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
            const allChks = reqForm.querySelectorAll('.req-item-chk');
            const selected = Array.from(reqForm.querySelectorAll('.req-item-chk:checked')).map(c => {
                const tr = c.closest('tr');
                const rq = parseFloat(tr?.querySelector('.req-qty-in')?.value || 0);
                return {
                    orig_code: c.dataset.origCode || c.dataset.code,
                    item_code: c.dataset.code,
                    item_kind: c.dataset.kind || 'bom',
                    required_qty: rq > 0 ? rq : 0
                };
            }).filter(x => x.required_qty > 0);
            if (allChks.length > 0 && selected.length === 0) {
                toast('Please select at least one component or related item with valid quantity.', 'error');
                return;
            }

            const btn = document.getElementById('saveReqBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Creating...'; }

            const fd = new FormData(reqForm);
            if (allChks.length > 0) {
                fd.append('selected_items', JSON.stringify(selected));
            }

            fetch('viros_api/viros_rm_requisition.php?action=save', {
                method: 'POST',
                body: fd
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

    function populateIssueDrawer(d, fromTopScan = false) {
        const scanBlock = document.getElementById('issueScanBlock');
        const reqLookupBlock = document.getElementById('reqScanLookupBlock');
        const summaryBlock = document.getElementById('issueReqSummaryBlock');
        const itemsBlock = document.getElementById('issueItemsBlock');

        if (reqLookupBlock && !fromTopScan) reqLookupBlock.style.display = 'none';
        if (summaryBlock) summaryBlock.style.display = 'block';
        if (itemsBlock) itemsBlock.style.display = 'block';

        document.getElementById('issueReqId').value = d.id;
        document.getElementById('issueDrawerTitle').textContent = scanBlock
            ? `Scan & Issue RM — ${d.req_no}`
            : `RM Requisition Details — ${d.req_no}`;
        const ecnAlertHtml = d.newer_bom_code
            ? `<div style="margin-top:6px;padding:6px 9px;background:#fffbeb;border:1px solid #fde68a;color:#b45309;border-radius:4px;font-size:11px;font-weight:600;">&#9888; ECN Alert: This requisition uses ${escHtml(d.bom_code)} (${escHtml(d.ecn_version || '')}), which is superseded by <strong>${escHtml(d.newer_bom_code)} (${escHtml(d.newer_ecn_version)})</strong>.</div>`
            : '';
        document.getElementById('issueReqSummary').innerHTML = `
            <strong>${escHtml(d.req_no)}</strong> &bull; Part: <strong>${escHtml(d.part_number)}</strong> (${escHtml(d.bom_code)}) &bull;
            Target: <strong>${parseFloat(d.target_pcb_qty)} PCBs</strong> &bull;
            Floor: <strong>${escHtml(d.target_floor)}</strong> &bull;
            Customer: <strong>${escHtml(d.customer_name || d.customer_code)}</strong>
            ${ecnAlertHtml}
        `;

        if (scanBlock) scanBlock.style.display = d.req_status === 'issued' ? 'none' : 'block';
        const jobCardBtn = document.getElementById('printJobCardFromDrawerBtn');
        if (jobCardBtn) jobCardBtn.style.display = d.req_status === 'issued' ? 'inline-flex' : 'none';
        if (issueScanBanner) issueScanBanner.style.display = 'none';
        if (issueConfirmBox) issueConfirmBox.style.display = 'none';
        if (issueScanInput) issueScanInput.value = '';

        const items = d.items || [];
        const mainItems = items.filter(it => (it.item_kind || 'bom') !== 'related');
        const relItems  = items.filter(it => it.item_kind === 'related');

        const renderIssueRows = (list) => list.map(it => {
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

        issueItemsBody.innerHTML = mainItems.length ? renderIssueRows(mainItems) : '<tr><td colspan="5" style="text-align:center;color:#94a3b8;padding:12px;">No main BOM items.</td></tr>';
        const relIssueBlock = document.getElementById('issueRelatedItemsBlock');
        const relIssueBody  = document.getElementById('issueRelatedItemsBody');
        if (relIssueBlock && relIssueBody) {
            if (relItems.length > 0) {
                relIssueBlock.style.display = 'block';
                relIssueBody.innerHTML = renderIssueRows(relItems);
            } else {
                relIssueBlock.style.display = 'none';
                relIssueBody.innerHTML = '';
            }
        }

        issueDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (scanBlock && d.req_status !== 'issued') setTimeout(() => issueScanInput?.focus(), 120);
    }

    function openIssueDrawer(reqId, fromTopScan = false) {
        if (!issueDrawerOverlay) return;
        fetch(`viros_api/viros_rm_requisition.php?action=get&id=${reqId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load requisition.', 'error');
                    return;
                }
                populateIssueDrawer(res.data, fromTopScan);
            });
    }

    function openTopScanIssueDrawer() {
        if (!issueDrawerOverlay) return;
        const reqLookupBlock = document.getElementById('reqScanLookupBlock');
        const reqNoScanInput = document.getElementById('reqNoScanInput');
        const reqScanBanner = document.getElementById('reqScanBanner');
        const summaryBlock = document.getElementById('issueReqSummaryBlock');
        const itemsBlock = document.getElementById('issueItemsBlock');
        const scanBlock = document.getElementById('issueScanBlock');

        document.getElementById('issueReqId').value = '';
        document.getElementById('issueDrawerTitle').textContent = 'Scan & Issue RM (FIFO)';
        if (reqLookupBlock) reqLookupBlock.style.display = 'block';
        if (reqNoScanInput) reqNoScanInput.value = '';
        if (reqScanBanner) reqScanBanner.style.display = 'none';
        if (summaryBlock) summaryBlock.style.display = 'none';
        if (itemsBlock) itemsBlock.style.display = 'none';
        if (scanBlock) scanBlock.style.display = 'none';

        issueDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        setTimeout(() => reqNoScanInput?.focus(), 120);
    }

    function lookupReqByBarcode() {
        const reqNoScanInput = document.getElementById('reqNoScanInput');
        const reqScanBanner = document.getElementById('reqScanBanner');
        const code = (reqNoScanInput?.value || '').trim();
        if (!code) {
            if (reqScanBanner) { reqScanBanner.textContent = 'Please scan or enter Requisition No (e.g. REQ-001).'; reqScanBanner.style.display = 'block'; }
            return;
        }
        fetch(`viros_api/viros_rm_requisition.php?action=get&req_no=${encodeURIComponent(code)}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    if (reqScanBanner) { reqScanBanner.textContent = res.message || `Requisition "${code}" not found.`; reqScanBanner.style.display = 'block'; }
                    toast(res.message || 'Requisition not found.', 'error');
                    reqNoScanInput?.focus();
                    reqNoScanInput?.select();
                    return;
                }
                if (reqScanBanner) reqScanBanner.style.display = 'none';
                populateIssueDrawer(res.data, true);
            })
            .catch(() => toast('Network error loading requisition.', 'error'));
    }

    document.getElementById('scanIssueRmTopBtn')?.addEventListener('click', openTopScanIssueDrawer);
    document.getElementById('lookupReqScanBtn')?.addEventListener('click', lookupReqByBarcode);
    document.getElementById('reqNoScanInput')?.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); lookupReqByBarcode(); }
    });

    function closeIssueDrawer() {
        if (issueDrawerOverlay) issueDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Pure-JS Code-128B Vector SVG Barcode Generator (works 100% offline)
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

    function printRequisitionLetter(reqId, letterType = 'request') {
        if (!reqId) return;
        const isIssueLetter = (letterType === 'issue');
        fetch(`viros_api/viros_rm_requisition.php?action=get&id=${reqId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load requisition for print.', 'error');
                    return;
                }
                const d = res.data;
                const items = d.items || [];
                const st = (d.req_status || 'pending_issue').toLowerCase();
                const stLabel = st === 'issued' ? 'FULLY ISSUED' : (st === 'partial_issued' ? 'PARTIAL ISSUED' : 'PENDING ISSUE');
                const barcodeSvg = renderCode128Svg(d.req_no, 30);

                const docTitle = isIssueLetter
                    ? `RM Issue Letter - ${escHtml(d.req_no)}`
                    : `RM Request Letter - ${escHtml(d.req_no)}`;
                const heading = isIssueLetter
                    ? 'RAW MATERIAL ISSUE LETTER (STORE KITTING)'
                    : 'RAW MATERIAL REQUISITION REQUEST LETTER';
                const subHeading = isIssueLetter
                    ? 'VIROS iEMS &bull; PCB Job Work ERP &amp; RM Store Material Handover'
                    : 'VIROS iEMS &bull; PCB Job Work ERP &amp; Production Material Indent';
                const sec2Title = isIssueLetter
                    ? `2. Issued Components &amp; Store Kitting Details (${items.length} Line Items)`
                    : `2. Requested Components &amp; Store Kitting List (${items.length} Line Items)`;
                const signCols = isIssueLetter
                    ? `<td>Issued By (RM Store)</td><td>Verified By (Store Supervisor)</td><td>Received By (${escHtml(d.target_floor || 'Production')})</td>`
                    : `<td>Requested By (${escHtml(d.created_by || 'Production')})</td><td>Approved By (PPC / Floor Lead)</td><td>Received By (RM Store)</td>`;

                const itemRows = items.map((it, idx) => {
                    const reqQ = parseFloat(it.required_qty || 0);
                    const issQ = parseFloat(it.issued_qty || 0);
                    const remQ = Math.max(0, reqQ - issQ);
                    const issuedBatches = it.issued_batches || [];
                    let batchColTxt = '';
                    if (isIssueLetter && issuedBatches.length > 0) {
                        batchColTxt = issuedBatches.map(ib =>
                            `${escHtml(ib.batch_barcode)} @ ${escHtml(ib.bin_location || '-')}: ${parseFloat(ib.qty_out)} ${escHtml(ib.uom || '')}`
                        ).join('<br>');
                    } else {
                        batchColTxt = remQ <= 0
                            ? (it.batch_barcode ? `${escHtml(it.batch_barcode)} (${escHtml(it.bin_location || '-')})` : 'Completed')
                            : (it.fifo_batch ? `${escHtml(it.fifo_batch)} (${escHtml(it.fifo_bin || '-')})` : 'No Stock');
                    }
                    return `
                        <tr>
                            <td style="text-align:center;">${idx + 1}</td>
                            <td style="font-family:monospace;font-weight:bold;">${escHtml(it.item_code)}</td>
                            <td>${escHtml(it.item_name)}</td>
                            <td style="text-align:right;font-weight:bold;">${reqQ}</td>
                            <td style="text-align:right;">${issQ}</td>
                            <td style="text-align:right;font-weight:bold;">${remQ}</td>
                            <td style="text-align:center;">${escHtml(it.uom)}</td>
                            <td style="font-family:monospace;font-size:9.5px;">${batchColTxt}</td>
                        </tr>
                    `;
                }).join('');

                const w = window.open('', '_blank', 'width=940,height=720');
                if (!w) {
                    toast('Popup blocked. Please allow popups to print.', 'error');
                    return;
                }
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>${docTitle}</title>
                        <style>
                            @page { size: A4 portrait; margin: 13mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 10.5px; margin: 0; padding: 10px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
                            .cert-header h1 { font-size: 16px; margin: 0 0 3px 0; text-transform: uppercase; letter-spacing: 0.4px; }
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
                            <h1>${heading}</h1>
                            <p>${subHeading}</p>
                        </div>

                        <div class="section-title">1. Requisition &amp; Job Card Details</div>
                        <table>
                            <tr>
                                <th style="width:18%;">Requisition No</th>
                                <td style="width:32%;">
                                    <div style="display:inline-flex;flex-direction:column;align-items:flex-start;">
                                        ${barcodeSvg}
                                    </div>
                                </td>
                                <th style="width:18%;">Requisition Date</th>
                                <td style="width:32%;">${escHtml(d.req_date_str || '-')}</td>
                            </tr>
                            <tr>
                                <th>Customer</th>
                                <td>${escHtml(d.customer_name || d.customer_code)} (${escHtml(d.customer_code)})</td>
                                <th>Status</th>
                                <td style="font-weight:bold;">${stLabel}</td>
                            </tr>
                            <tr>
                                <th>Part Number</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(d.part_number)}</td>
                                <th>Approved BOM</th>
                                <td style="font-family:monospace;">${escHtml(d.bom_code)}</td>
                            </tr>
                            <tr>
                                <th>Customer PO</th>
                                <td style="font-family:monospace;">${escHtml(d.po_number || 'Direct BOM (No PO)')}</td>
                                <th>Target PCB Qty</th>
                                <td><strong>${parseFloat(d.target_pcb_qty || 0)} PCBs</strong></td>
                            </tr>
                            <tr>
                                <th>Target Floor / Line</th>
                                <td>${escHtml(d.target_floor || '-')}</td>
                                <th>Requested By</th>
                                <td>${escHtml(d.created_by || 'Production')}</td>
                            </tr>
                            <tr>
                                <th>Remarks</th>
                                <td colspan="3">${escHtml(d.remarks || '-')}</td>
                            </tr>
                        </table>

                        <div class="section-title">${sec2Title}</div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:24px;text-align:center;">#</th>
                                    <th style="width:75px;">Item Code</th>
                                    <th>Component / Consumable Name</th>
                                    <th style="width:62px;text-align:right;">Required</th>
                                    <th style="width:58px;text-align:right;">Issued</th>
                                    <th style="width:62px;text-align:right;">Balance</th>
                                    <th style="width:42px;text-align:center;">UOM</th>
                                    <th style="width:125px;">FIFO Batch (Rack)</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${itemRows || '<tr><td colspan="8" style="text-align:center;">No items found.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">3. Authorization &amp; Handover Sign-Off</div>
                        <table class="sign-table">
                            <tr>
                                ${signCols}
                            </tr>
                        </table>

                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            })
            .catch(() => toast('Error generating RM Request Letter.', 'error'));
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
                let bannerHtml = `<strong>${escHtml(b.batch_barcode)}</strong> &bull; ${escHtml(b.item_name)} &bull; Rack: <strong>${escHtml(b.bin_location)}</strong> &bull; Avail: <strong>${parseFloat(b.available_qty)} ${escHtml(b.uom)}</strong>`;
                if (res.data.fifo_warning) {
                    bannerHtml += `<div style="margin-top:4px;padding:4px 7px;background:#fffbeb;border:1px solid #fde68a;color:#b45309;border-radius:3px;font-weight:600;">&#9888; ${escHtml(res.data.fifo_warning)}</div>`;
                }
                showIssueBanner(bannerHtml, false);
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

    function printJobCard(reqId) {
        if (!reqId) return;
        fetch(`viros_api/viros_rm_requisition.php?action=get&id=${reqId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Failed to load Job Card.', 'error');
                    return;
                }
                const d = res.data;
                const items = d.items || [];
                const procs = d.processes || [];
                const barcodeSvg = renderCode128Svg(d.req_no, 30);

                const itemRows = items.map((it, idx) => {
                    const issuedBatches = it.issued_batches || [];
                    const batchTxt = issuedBatches.length > 0
                        ? issuedBatches.map(ib => escHtml(ib.batch_barcode)).join(', ')
                        : escHtml(it.batch_barcode || '-');
                    return `
                        <tr>
                            <td style="text-align:center;">${idx + 1}</td>
                            <td style="font-family:monospace;font-weight:bold;">${escHtml(it.item_code)}</td>
                            <td>${escHtml(it.item_name)}</td>
                            <td style="text-align:right;font-weight:bold;">${parseFloat(it.issued_qty || 0)} ${escHtml(it.uom)}</td>
                            <td style="font-family:monospace;font-size:9.5px;">${batchTxt}</td>
                        </tr>
                    `;
                }).join('');

                const procRows = procs.map((p, idx) => `
                    <tr>
                        <td style="text-align:center;font-weight:bold;">${p.sequence_order || (idx + 1)}</td>
                        <td style="font-weight:bold;">${escHtml(p.stage || '-')}</td>
                        <td>${escHtml(p.process_name || p.process_code)}</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                `).join('');

                const w = window.open('', '_blank', 'width=960,height=740');
                if (!w) {
                    toast('Popup blocked. Please allow popups to print.', 'error');
                    return;
                }
                w.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>Production Job Card - ${escHtml(d.req_no)}</title>
                        <style>
                            @page { size: A4 portrait; margin: 12mm; }
                            body { font-family: Arial, Helvetica, sans-serif; color: #111827; font-size: 10.5px; margin: 0; padding: 10px; }
                            .cert-header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
                            .cert-header h1 { font-size: 16px; margin: 0 0 3px 0; text-transform: uppercase; letter-spacing: 0.4px; }
                            .cert-header p { font-size: 10.5px; margin: 0; color: #4b5563; }
                            table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
                            th, td { border: 1px solid #374151; padding: 5px 7px; text-align: left; vertical-align: middle; }
                            th { background-color: #f3f4f6; font-weight: bold; font-size: 10px; }
                            .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; margin: 10px 0 5px 0; color: #111827; }
                            .proc-table td { height: 26px; }
                            .sign-table td { height: 52px; vertical-align: bottom; text-align: center; font-weight: bold; width: 33.33%; }
                            @media print { body { padding: 0; } }
                        </style>
                    </head>
                    <body>
                        <div class="cert-header">
                            <h1>PRODUCTION FLOOR JOB CARD</h1>
                            <p>VIROS iEMS &bull; PCB Manufacturing MES &amp; Floor Tracking</p>
                        </div>

                        <div class="section-title">1. Job Card &amp; Order Details</div>
                        <table>
                            <tr>
                                <th style="width:17%;">Job Card / Req No</th>
                                <td style="width:33%;">
                                    <div style="display:inline-flex;flex-direction:column;align-items:flex-start;">
                                        ${barcodeSvg}
                                    </div>
                                </td>
                                <th style="width:17%;">Target Floor</th>
                                <td style="width:33%;font-weight:bold;">${escHtml(d.target_floor || '-')}</td>
                            </tr>
                            <tr>
                                <th>Customer</th>
                                <td>${escHtml(d.customer_name || d.customer_code)} (${escHtml(d.customer_code)})</td>
                                <th>Customer PO</th>
                                <td style="font-family:monospace;">${escHtml(d.po_number || 'Direct BOM')}</td>
                            </tr>
                            <tr>
                                <th>Part Number</th>
                                <td style="font-family:monospace;font-weight:bold;">${escHtml(d.part_number)}${d.part_name ? ' &mdash; ' + escHtml(d.part_name) : ''}</td>
                                <th>Approved BOM</th>
                                <td style="font-family:monospace;">${escHtml(d.bom_code)}</td>
                            </tr>
                            <tr>
                                <th>Target PCB Qty</th>
                                <td><strong style="font-size:12px;">${parseFloat(d.target_pcb_qty || 0)} PCBs</strong></td>
                                <th>RM Issued By</th>
                                <td>${escHtml(d.issued_by || 'Store')}</td>
                            </tr>
                            <tr>
                                <th>Job Card Date</th>
                                <td>${escHtml(d.req_date_str || '-')}</td>
                                <th>Remarks</th>
                                <td>${escHtml(d.remarks || '-')}</td>
                            </tr>
                        </table>

                        <div class="section-title">2. Issued RM Kitting Summary (${items.length} Items)</div>
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:24px;text-align:center;">#</th>
                                    <th style="width:75px;">Item Code</th>
                                    <th>Component / Consumable</th>
                                    <th style="width:80px;text-align:right;">Issued Qty</th>
                                    <th style="width:155px;">Batch Barcode</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${itemRows || '<tr><td colspan="5" style="text-align:center;">No items.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">3. Production Process Routing &amp; Floor Tracking</div>
                        <table class="proc-table">
                            <thead>
                                <tr>
                                    <th style="width:28px;text-align:center;">Seq</th>
                                    <th style="width:45px;">Stage</th>
                                    <th>Process / Operation</th>
                                    <th style="width:55px;text-align:center;">OK Qty</th>
                                    <th style="width:55px;text-align:center;">Rej Qty</th>
                                    <th style="width:150px;">Operator Sign</th>
                                    <th style="width:115px;">Date / Shift</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${procRows || '<tr><td colspan="7" style="text-align:center;color:#6b7280;">No process routing configured in Part Master.</td></tr>'}
                            </tbody>
                        </table>

                        <div class="section-title">4. Production &amp; Quality Clearance Sign-Off</div>
                        <table class="sign-table">
                            <tr>
                                <td>Production Supervisor (${escHtml(d.target_floor || 'Floor')})</td>
                                <td>In-Process QC / PDI</td>
                                <td>FG Store / Packing Handover</td>
                            </tr>
                        </table>

                        <script>window.onload = function(){ window.print(); };<\/script>
                    </body>
                    </html>
                `);
                w.document.close();
            })
            .catch(() => toast('Error generating Job Card.', 'error'));
    }

    document.getElementById('printJobCardFromDrawerBtn')?.addEventListener('click', () => {
        const reqId = document.getElementById('issueReqId')?.value;
        if (reqId) printJobCard(reqId);
    });
    document.getElementById('printReqFromDrawerBtn')?.addEventListener('click', function () {
        const reqId = document.getElementById('issueReqId')?.value;
        const letterType = this.dataset.letterType || 'request';
        if (reqId) printRequisitionLetter(reqId, letterType);
    });
    document.getElementById('closeIssueDrawerBtn')?.addEventListener('click', () => { closeIssueDrawer(); location.reload(); });
    document.getElementById('closeIssueFooterBtn')?.addEventListener('click', () => { closeIssueDrawer(); location.reload(); });
    issueDrawerOverlay?.addEventListener('click', e => { if (e.target === issueDrawerOverlay) { closeIssueDrawer(); location.reload(); } });

    tableBody?.addEventListener('click', function (e) {
        const tr = e.target.closest('tr');
        if (!tr || tr.classList.contains('empty-state-row')) return;
        const rq = JSON.parse(tr.dataset.req || '{}');
        if (e.target.closest('.btn-issue-rm') || e.target.closest('.btn-view-req')) {
            openIssueDrawer(rq.id);
        } else if (e.target.closest('.btn-print-jobcard')) {
            printJobCard(rq.id);
        } else if (e.target.closest('.btn-print-req')) {
            const btn = e.target.closest('.btn-print-req');
            printRequisitionLetter(rq.id, btn.dataset.letterType || 'request');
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

    // Export CSV
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        const csv = [['Requisition No', 'Req Date', 'PO Number', 'BOM Code', 'Line Items', 'Part Number', 'Customer', 'Target Floor', 'Target PCB Qty', 'Status']];
        rows.forEach(tr => {
            if (tr.style.display === 'none') return;
            const d = JSON.parse(tr.dataset.req || '{}');
            csv.push([
                d.req_no || '',
                d.req_date_str || '',
                d.po_number || 'Direct BOM',
                d.bom_code || '',
                d.line_count || 0,
                d.part_number || '',
                d.customer_name || d.customer_code || '',
                d.target_floor || '',
                d.target_pcb_qty || 0,
                d.req_status || ''
            ]);
        });
        const content = '\uFEFF' + csv.map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `viros_rm_requisitions_${new Date().toISOString().slice(0, 10)}.csv`;
        link.click();
    });
});

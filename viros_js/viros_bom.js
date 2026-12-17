/**
 * iEMS - Customer BOM & ECN Management JS
 * File: viros_js/viros_bom.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const itemLib = window.VIROS_ITEM_LIBRARY || [];
    const partsLib = window.VIROS_PARTS_LIBRARY || [];

    const bomDrawerOverlay = document.getElementById('bomDrawerOverlay');
    const viewDrawerOverlay = document.getElementById('viewBomDrawerOverlay');
    const bomForm = document.getElementById('bomForm');
    const bomItemsTableBody = document.getElementById('bomItemsTableBody');
    const relatedItemsTableBody = document.getElementById('relatedItemsTableBody');
    const drawerTitle = document.getElementById('drawerTitle');

    const searchInput = document.getElementById('bomSearchInput');
    const customerFilter = document.getElementById('customerFilter');
    const qcFilter = document.getElementById('qcFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const bomTableBody = document.getElementById('bomTableBody');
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
        if (typeof showToast === 'function') {
            showToast(msg, type);
        } else {
            console.log(`[Toast ${type}]: ${msg}`);
        }
    }

    function fetchNextBomCode() {
        fetch('viros_api/viros_bom.php?action=next_code')
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const el = document.getElementById('bomCode');
                    if (el && !el.dataset.manual) el.value = d.next_code;
                }
            }).catch(() => { });
    }

    // Pre-build item options HTML once for fast rendering (prevents browser freeze on large item masters)
    const cachedItemOptsBody = itemLib.map(it => {
        const itemMpn = it.mpn || it.make_model || '';
        const itemCpn = it.cpn || '';
        const optLabel = [it.consumable_code, itemMpn, itemCpn, it.consumable_name].filter(Boolean).join(', ');
        return `<option value="${escHtml(it.consumable_code)}" data-name="${escHtml(it.consumable_name)}" data-cat="${escHtml(it.category)}" data-uom="${escHtml(it.uom)}" data-mpn="${escHtml(itemMpn)}" data-cpn="${escHtml(itemCpn)}">${escHtml(optLabel)}</option>`;
    }).join('');
    const itemByCodeMap = {};
    itemLib.forEach(it => { if (it.consumable_code) itemByCodeMap[it.consumable_code] = it; });

    function lazyUpgradeItemSelect(sel) {
        if (!sel || sel.dataset.virosUpgraded === 'true') return;
        if (!sel.dataset.optsLoaded) {
            const curVal = sel.value;
            const placeholder = sel.options[0] ? sel.options[0].outerHTML : '<option value="">-- Select --</option>';
            sel.innerHTML = placeholder + cachedItemOptsBody;
            if (curVal) {
                if (!itemByCodeMap[curVal]) {
                    sel.insertAdjacentHTML('beforeend', `<option value="${escHtml(curVal)}" selected>${escHtml(curVal)}</option>`);
                }
                sel.value = curVal;
            }
            sel.dataset.optsLoaded = '1';
        }
        if (window.VirosDropdown) {
            delete sel.dataset.native;
            window.VirosDropdown.upgrade(sel);
            const trig = sel.nextElementSibling?.querySelector('.viros-dropdown-trigger');
            if (trig) setTimeout(() => trig.click(), 0);
        }
    }

    function buildBomAltRow(a, data) {
        const altCode = data ? (data['alt_item_' + a] || '') : '';
        const altMpn  = data ? (data['alt_mpn_' + a] || '') : '';
        const altCpn  = data ? (data['alt_cpn_' + a] || '') : '';
        const altObj  = altCode ? itemByCodeMap[altCode] : null;
        const altUom  = altObj ? (altObj.uom || 'Nos') : (altCode ? 'Nos' : '');
        let altOpts   = `<option value="">-- Alt ${a} --</option>`;
        if (altCode) {
            const altLabel = altObj
                ? [altObj.consumable_code, altObj.mpn || altObj.make_model || '', altObj.cpn || '', altObj.consumable_name].filter(Boolean).join(', ')
                : altCode;
            altOpts += `<option value="${escHtml(altCode)}" data-mpn="${escHtml(altMpn)}" data-cpn="${escHtml(altCpn)}" data-uom="${escHtml(altUom)}" selected>${escHtml(altLabel)}</option>`;
        }

        const altErr = data ? (data['alt_error_' + a] || '') : '';
        const altTr = document.createElement('tr');
        altTr.className = 'bom-item-alt-row';
        altTr.style.background = altErr ? '#fef2f2' : '#f8fafc';
        altTr.innerHTML = `
            <td style="text-align: center; font-size: 10px; font-weight: 600; color: ${altErr ? '#dc2626' : '#64748b'};">Alt ${a}</td>
            <td>
                <select class="cust-form-select row-alt-item" data-native="true" data-alt-idx="${a}" style="height: 26px; font-size: 10.5px; ${altErr ? 'border-color:#dc2626;' : ''}">${altOpts}</select>
                ${altErr ? `<div class="row-alt-error" style="color:#dc2626;font-size:10px;font-weight:600;margin-top:2px;">&#9888; ${escHtml(altErr)}</div>` : ''}
            </td>
            <td><input type="text" class="cust-form-input row-alt-mpn" data-alt-idx="${a}" value="${escHtml(altMpn)}" placeholder="Alt ${a} MPN / Spec" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-alt-cpn" data-alt-idx="${a}" value="${escHtml(altCpn)}" placeholder="Alt ${a} CPN" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input" value="-" readonly style="height: 26px; font-size: 10.5px; background: #f1f5f9; color: #94a3b8; text-align: center;"></td>
            <td><input type="text" class="cust-form-input" value="-" readonly style="height: 26px; font-size: 10.5px; background: #f1f5f9; color: #94a3b8; text-align: center;"></td>
            <td><input type="text" class="cust-form-input row-alt-uom" data-alt-idx="${a}" value="${escHtml(altUom)}" readonly style="height: 26px; font-size: 10.5px; background: #f1f5f9;"></td>
            <td><input type="text" class="cust-form-input" value="-" readonly style="height: 26px; font-size: 10.5px; background: #f1f5f9; color: #94a3b8; text-align: center;"></td>
            <td></td>
        `;

        const altSel = altTr.querySelector('.row-alt-item');
        if (altSel) {
            altSel.addEventListener('mousedown', function (e) {
                if (this.dataset.native === 'true') {
                    e.preventDefault();
                    lazyUpgradeItemSelect(this);
                }
            });
            altSel.addEventListener('change', function () {
                const opt = this.options[this.selectedIndex];
                const altMpnInput = altTr.querySelector('.row-alt-mpn');
                const altCpnInput = altTr.querySelector('.row-alt-cpn');
                const altUomInput = altTr.querySelector('.row-alt-uom');
                if (altMpnInput) altMpnInput.value = (opt && opt.value) ? (opt.dataset.mpn || '') : '';
                if (altCpnInput) altCpnInput.value = (opt && opt.value) ? (opt.dataset.cpn || '') : '';
                if (altUomInput) altUomInput.value = (opt && opt.value) ? (opt.dataset.uom || 'Nos') : '';
                const errDiv = altTr.querySelector('.row-alt-error');
                if (errDiv) errDiv.remove();
                altTr.style.background = '#f8fafc';
                this.style.borderColor = '';
            });
        }
        return altTr;
    }

    function renderBomItemRow(data = null, isRelated = false, lineNoOverride = null, appendTarget = null) {
        const targetBody = isRelated ? relatedItemsTableBody : bomItemsTableBody;
        if (!targetBody && !appendTarget) return;
        const container = appendTarget || targetBody;
        const row = document.createElement('tr');
        row.className = isRelated ? 'related-item-row' : 'bom-item-row';
        const lineNo = lineNoOverride !== null
            ? lineNoOverride
            : (targetBody ? targetBody.querySelectorAll('tr.bom-item-row, tr.related-item-row').length + 1 : 1);

        const code = data?.item_code || '';
        const name = data?.item_name || '';
        const cat = data?.item_category || 'Component';
        const mpn = data?.mpn || '';
        const cpn = data?.cpn || '';
        const desig = data?.designators || '';
        const qty = data?.qty_per_pcb !== undefined ? data.qty_per_pcb : '1';
        const uom = data?.uom || 'Nos';
        const side = data?.mount_side || 'TOP';

        const lazyMode = itemLib.length > 60;
        const matchedObj = code ? itemByCodeMap[code] : null;
        let optionsHtml = `<option value="">${isRelated ? '-- Select Related Item --' : '-- Select Item --'}</option>`;
        if (lazyMode) {
            if (code) {
                const lbl = matchedObj
                    ? [matchedObj.consumable_code, matchedObj.mpn || matchedObj.make_model || '', matchedObj.cpn || '', matchedObj.consumable_name].filter(Boolean).join(', ')
                    : `${name || code} (${code})`;
                optionsHtml += `<option value="${escHtml(code)}" data-name="${escHtml(name)}" data-cat="${escHtml(cat)}" data-uom="${escHtml(uom)}" data-mpn="${escHtml(mpn)}" data-cpn="${escHtml(cpn)}" selected>${escHtml(lbl)}</option>`;
            }
        } else {
            optionsHtml += cachedItemOptsBody;
            if (code && !matchedObj) {
                optionsHtml += `<option value="${escHtml(code)}" data-name="${escHtml(name)}" data-cat="${escHtml(cat)}" data-uom="${escHtml(uom)}" data-mpn="${escHtml(mpn)}" data-cpn="${escHtml(cpn)}" selected>${escHtml(name || code)} (${escHtml(code)})</option>`;
            }
        }

        const itemErr = data?.item_error || '';
        const deferUpgrade = lazyMode ? 'data-native="true"' : 'data-opts-loaded="1"';
        row.innerHTML = `
            <td style="text-align: center; font-weight: 600; color: #64748b;" class="row-line-no">${lineNo}</td>
            <td style="${itemErr ? 'background:#fef2f2;' : ''}">
                <select class="cust-form-select row-item-select" ${deferUpgrade} style="height: 26px; font-size: 10.5px; ${itemErr ? 'border-color:#dc2626;' : ''}">
                    ${optionsHtml}
                </select>
                ${itemErr ? `<div class="row-item-error" style="color:#dc2626;font-size:10px;font-weight:600;margin-top:2px;">&#9888; ${escHtml(itemErr)}</div>` : ''}
                <input type="hidden" class="row-item-name" value="${escHtml(name)}">
                <input type="hidden" class="row-item-cat" value="${escHtml(cat)}">
            </td>
            <td><input type="text" class="cust-form-input row-mpn" value="${escHtml(mpn)}" placeholder="e.g. 10K 0603" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-cpn" value="${escHtml(cpn)}" placeholder="Customer Part No" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-desig" value="${escHtml(desig)}" placeholder="R1, R2, R5" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="number" step="0.0001" min="0.0001" class="cust-form-input row-qty" value="${escHtml(qty)}" style="height: 26px; font-size: 10.5px;"></td>
            <td><input type="text" class="cust-form-input row-uom" value="${escHtml(uom)}" style="height: 26px; font-size: 10.5px; background: #f8fafc;" readonly></td>
            <td>
                <select class="cust-form-select row-side" data-native="true" style="height: 26px; font-size: 10.5px;">
                    <option value="TOP" ${side === 'TOP' ? 'selected' : ''}>TOP</option>
                    <option value="BOTTOM" ${side === 'BOTTOM' ? 'selected' : ''}>BOTTOM</option>
                    <option value="BOTH" ${side === 'BOTH' ? 'selected' : ''}>BOTH</option>
                    <option value="MI / THT" ${side === 'MI / THT' ? 'selected' : ''}>MI / THT</option>
                </select>
            </td>
            <td style="text-align: center; white-space: nowrap;">
                <button type="button" class="btn-add-alt-rows" style="background: none; border: 1px solid #cbd5e1; border-radius: 4px; color: #475569; cursor: pointer; font-size: 10px; padding: 1px 4px; margin-right: 2px;" title="Show/Add Alt 1-7">+Alt</button>
                <button type="button" class="btn-remove-bom-row" style="background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 14px;" title="Remove Row">&times;</button>
            </td>
        `;
        if (code) row.querySelector('.row-item-select').value = code;

        // Only render Alt rows that have data (or all 7 if adding a single blank row manually); +Alt expands the rest on demand
        const altRows = [];
        for (let a = 1; a <= 7; a++) {
            const hasAltData = data && (data['alt_item_' + a] || data['alt_mpn_' + a] || data['alt_cpn_' + a] || data['alt_error_' + a]);
            if (hasAltData) {
                altRows.push(buildBomAltRow(a, data));
            }
        }

        const itemSel = row.querySelector('.row-item-select');
        itemSel.addEventListener('mousedown', function (e) {
            if (this.dataset.native === 'true') {
                e.preventDefault();
                lazyUpgradeItemSelect(this);
            }
        });
        itemSel.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.value) {
                row.querySelector('.row-item-name').value = opt.dataset.name || opt.textContent;
                row.querySelector('.row-item-cat').value = opt.dataset.cat || (isRelated ? 'Sub-Assembly' : 'Component');
                row.querySelector('.row-uom').value = opt.dataset.uom || 'Nos';
                const mpnInput = row.querySelector('.row-mpn');
                if (mpnInput && opt.dataset.mpn !== undefined) mpnInput.value = opt.dataset.mpn;
                const cpnInput = row.querySelector('.row-cpn');
                if (cpnInput && opt.dataset.cpn !== undefined) cpnInput.value = opt.dataset.cpn;
                const errDiv = row.querySelector('.row-item-error');
                if (errDiv) errDiv.remove();
                const td = this.closest('td');
                if (td) td.style.background = '';
                this.style.borderColor = '';
            }
        });

        row.querySelector('.btn-add-alt-rows').addEventListener('click', function () {
            const existingIdx = new Set();
            let sib = row.nextElementSibling;
            let lastAlt = row;
            while (sib && sib.classList.contains('bom-item-alt-row')) {
                const idx = parseInt(sib.querySelector('.row-alt-item')?.dataset.altIdx || '0', 10);
                if (idx) existingIdx.add(idx);
                lastAlt = sib;
                sib = sib.nextElementSibling;
            }
            if (existingIdx.size >= 7) {
                // Toggle visibility if all 7 already exist
                let s = row.nextElementSibling;
                while (s && s.classList.contains('bom-item-alt-row')) {
                    s.style.display = s.style.display === 'none' ? '' : 'none';
                    s = s.nextElementSibling;
                }
                return;
            }
            let anchor = lastAlt;
            for (let a = 1; a <= 7; a++) {
                if (!existingIdx.has(a)) {
                    const newAlt = buildBomAltRow(a, null);
                    anchor.insertAdjacentElement('afterend', newAlt);
                    anchor = newAlt;
                }
            }
        });

        row.querySelector('.btn-remove-bom-row').addEventListener('click', function () {
            let sib = row.nextElementSibling;
            while (sib && sib.classList.contains('bom-item-alt-row')) {
                const toRemove = sib;
                sib = sib.nextElementSibling;
                toRemove.remove();
            }
            row.remove();
            renumberBomRows(targetBody);
        });

        container.appendChild(row);
        altRows.forEach(ar => container.appendChild(ar));
        if (!lazyMode && window.VirosDropdown) {
            const s = row.querySelector('.row-item-select');
            if (s && s.dataset.virosUpgraded !== 'true') window.VirosDropdown.upgrade(s);
        }
    }

    function renderBomItemsBatch(items, targetBody, isRelated = false, onDone = null) {
        if (!targetBody) { if (onDone) onDone(); return; }
        targetBody.innerHTML = '';
        if (!items || items.length === 0) {
            renderBomItemRow(null, isRelated, 1);
            if (onDone) onDone();
            return;
        }
        const CHUNK_SIZE = 40;
        let idx = 0;
        function nextChunk() {
            const frag = document.createDocumentFragment();
            const end = Math.min(idx + CHUNK_SIZE, items.length);
            for (; idx < end; idx++) {
                renderBomItemRow(items[idx], isRelated, idx + 1, frag);
            }
            targetBody.appendChild(frag);
            if (idx < items.length) {
                requestAnimationFrame(nextChunk);
            } else if (onDone) {
                onDone();
            }
        }
        nextChunk();
    }

    function renumberBomRows(targetBody = bomItemsTableBody) {
        if (!targetBody) return;
        targetBody.querySelectorAll('tr.bom-item-row, tr.related-item-row').forEach((r, idx) => {
            const num = r.querySelector('.row-line-no');
            if (num) num.textContent = idx + 1;
        });
    }

    function openBomDrawer(mode = 'add', bomId = 0) {
        if (!bomDrawerOverlay && !window.BOM_PAGE_MODE) return;
        if (bomDrawerOverlay) {
            bomDrawerOverlay.classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        const codeEl = document.getElementById('bomCode');
        const idEl = document.getElementById('bomId');

        if (mode === 'edit' && bomId > 0) {
            if (drawerTitle) drawerTitle.textContent = 'Edit Customer BOM';
            if (idEl) idEl.value = bomId;
            if (codeEl) codeEl.dataset.manual = '1';

            fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
                .then(r => r.json())
                .then(res => {
                    if (!res.status || !res.data) {
                        toast(res.message || 'Failed to load BOM.', 'error');
                        return;
                    }
                    const d = res.data;
                    const setEl = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
                    setEl('bomCode', d.bom_code || '');
                    setEl('bomEcnVersion', d.ecn_version || 'R0');
                    setEl('bomPartId', d.part_id || '');
                    setEl('bomStatus', d.status || 'active');
                    setEl('bomEcnReason', d.ecn_reason || '');
                    setEl('bomRemarks', d.remarks || '');
                    if (window.VirosDropdown && bomForm) window.VirosDropdown.sync(bomForm);

                    if (parseInt(d.is_locked) === 1) {
                        const s1 = document.getElementById('saveBomBtn');
                        const s2 = document.getElementById('saveBomBtnTop');
                        if (s1) { s1.disabled = true; s1.title = 'BOM is QC Approved & Locked'; }
                        if (s2) { s2.disabled = true; s2.title = 'BOM is QC Approved & Locked'; }
                        toast('This BOM is QC Approved & Locked (read-only). Create a New ECN Revision to modify.', 'warning');
                    }

                    if (bomItemsTableBody) bomItemsTableBody.innerHTML = '';
                    if (relatedItemsTableBody) relatedItemsTableBody.innerHTML = '';
                    const allItems = d.items || [];
                    const mainItems = allItems.filter(it => (it.item_kind || 'bom') !== 'related');
                    const relItems = allItems.filter(it => it.item_kind === 'related');
                    renderBomItemsBatch(mainItems, bomItemsTableBody, false);
                    renderBomItemsBatch(relItems, relatedItemsTableBody, true);
                });
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Customer BOM';
            if (idEl) idEl.value = '';
            if (codeEl) delete codeEl.dataset.manual;
            if (bomForm) {
                bomForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(bomForm);
            }
            if (bomItemsTableBody) {
                bomItemsTableBody.innerHTML = '';
                renderBomItemRow(null, false);
            }
            if (relatedItemsTableBody) {
                relatedItemsTableBody.innerHTML = '';
                renderBomItemRow(null, true);
            }
            fetchNextBomCode();
        }
    }

    function closeBomDrawer() {
        if (bomDrawerOverlay) bomDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function openViewDrawer(bomId) {
        if (!viewDrawerOverlay) return;
        fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Unable to load BOM details.', 'error');
                    return;
                }
                const d = res.data;
                currentViewBom = d;

                const isLocked = parseInt(d.is_locked) === 1;
                const qc = (d.qc_status || 'pending').toLowerCase();

                const mbTxt = d.motherboard_name ? ` [${d.motherboard_name}]` : '';
                document.getElementById('prevPartTitle').textContent = `${d.part_number}${mbTxt} — ${d.part_name || ''}`;
                document.getElementById('prevBomCode').textContent = d.bom_code;
                document.getElementById('prevEcnVer').textContent = d.ecn_version;

                const qcBadge = document.getElementById('prevQcBadge');
                qcBadge.className = 'cust-badge ' + (qc === 'approved' ? 'badge-active' : (qc === 'rejected' ? 'badge-inactive' : 'badge-on-hold'));
                qcBadge.innerHTML = `<span class="cust-badge-dot"></span> ${qc === 'approved' ? 'QC Approved' : (qc === 'rejected' ? 'QC Rejected' : 'Pending QC')}`;

                document.getElementById('prevLockBadge').innerHTML = isLocked ? '&#128274; Locked' : '&#128275; Unlocked';
                document.getElementById('prevCustomer').textContent = `${d.customer_name || d.customer_code} (${d.customer_code})`;
                document.getElementById('prevEcnReason').textContent = d.ecn_reason || '-';
                const remEl = document.getElementById('prevRemarks');
                if (remEl) remEl.textContent = d.remarks || '-';
                document.getElementById('prevApprovedBy').textContent = d.approved_by || '-';
                document.getElementById('prevApprovedAt').textContent = d.approved_at_str || '-';

                // Action buttons visibility (QC Approval moved to dedicated bom_qc.php)
                const btnNewEcn = document.getElementById('btnNewEcn');
                const btnEdit = document.getElementById('editFromViewBtn');
                const qcInfoText = document.getElementById('qcInfoText');

                if (isLocked) {
                    if (btnEdit) btnEdit.style.display = 'none';
                    if (btnNewEcn) btnNewEcn.style.display = 'inline-flex';
                    if (qcInfoText) qcInfoText.textContent = 'This BOM is QC Approved & Locked. Create a New ECN Revision to modify it.';
                } else {
                    if (btnEdit) btnEdit.style.display = 'inline-flex';
                    if (btnNewEcn) btnNewEcn.style.display = 'none';
                    if (qcInfoText) qcInfoText.innerHTML = 'Pending Quality Team approval. Quality team can review &amp; lock this BOM in <a href="bom_qc.php" style="color:#1e40af;font-weight:600;">BOM QC Approval</a>.';
                }

                // Line items
                const allItems = d.items || [];
                const items = allItems.filter(it => (it.item_kind || 'bom') !== 'related');
                const relItems = allItems.filter(it => it.item_kind === 'related');

                const renderPreviewRows = (list) => list.map((it, idx) => {
                    let altRowsHtml = '';
                    for (let a = 1; a <= 7; a++) {
                        if (it['alt_item_' + a]) {
                            const altCode = it['alt_item_' + a];
                            const altName = it['alt_name_' + a] || altCode;
                            const altCat  = it['alt_cat_' + a] || 'Alternate';
                            const altUom  = it['alt_uom_' + a] || it.uom || 'Nos';
                            altRowsHtml += `
                                <tr style="background:#f8fafc;color:#334155;">
                                    <td style="text-align:center;"><span class="cust-badge" style="background:#e2e8f0;color:#334155;font-size:9.5px;padding:1px 5px;">Alt ${a}</span></td>
                                    <td>
                                        <div style="font-weight:600;color:#0f172a;">${escHtml(altName)}</div>
                                        <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(altCode)} (${escHtml(altCat)})</div>
                                    </td>
                                    <td style="font-family:monospace;">${escHtml(it['alt_mpn_' + a] || '-')}</td>
                                    <td style="font-family:monospace;">${escHtml(it['alt_cpn_' + a] || '-')}</td>
                                    <td style="max-width:160px;word-break:break-word;color:#64748b;">${escHtml(it.designators || '-')}</td>
                                    <td><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(altUom)}</td>
                                    <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.mount_side)}</span></td>
                                </tr>`;
                        }
                    }
                    return `
                        <tr>
                            <td>${idx + 1}</td>
                            <td>
                                <div style="font-weight:600;color:#0f172a;">${escHtml(it.item_name)}</div>
                                <div style="font-size:10px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} (${escHtml(it.item_category)})</div>
                            </td>
                            <td style="font-family:monospace;">${escHtml(it.mpn || '-')}</td>
                            <td style="font-family:monospace;">${escHtml(it.cpn || '-')}</td>
                            <td style="max-width:160px;word-break:break-word;">${escHtml(it.designators || '-')}</td>
                            <td><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(it.uom)}</td>
                            <td><span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:10px;padding:1px 5px;">${escHtml(it.mount_side)}</span></td>
                        </tr>${altRowsHtml}`;
                }).join('');

                document.getElementById('prevItemsCount').textContent = items.length;
                const tbody = document.getElementById('prevItemsTableBody');
                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#94a3b8;">No line items.</td></tr>';
                } else {
                    tbody.innerHTML = renderPreviewRows(items);
                }

                const relBlock = document.getElementById('prevRelatedBlock');
                const relTbody = document.getElementById('prevRelatedTableBody');
                if (relBlock && relTbody) {
                    document.getElementById('prevRelatedCount').textContent = relItems.length;
                    if (relItems.length > 0) {
                        relBlock.style.display = 'block';
                        relTbody.innerHTML = renderPreviewRows(relItems);
                    } else {
                        relBlock.style.display = 'none';
                        relTbody.innerHTML = '';
                    }
                }

                // ECN Diff vs previous revision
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

                // ECN Logs
                const logs = d.ecn_logs || [];
                const logBox = document.getElementById('prevEcnLogs');
                if (logs.length === 0) {
                    logBox.innerHTML = '<div style="color:#94a3b8;">No audit history recorded.</div>';
                } else {
                    logBox.innerHTML = logs.map(l => `
                        <div style="padding: 5px 0; border-bottom: 1px dashed #e2e8f0; display: flex; justify-content: space-between; gap: 8px;">
                            <div>
                                <span class="cust-badge" style="background:#f8fafc;border:1px solid #cbd5e1;font-family:monospace;font-size:9.5px;padding:1px 5px;">${escHtml(l.action_type)}</span>
                                <strong>${l.ecn_version}</strong> — ${l.change_summary || ''}
                            </div>
                            <div style="white-space:nowrap; font-size:10px; color:#94a3b8;">${l.action_by} &bull; ${l.created_at_str}</div>
                        </div>
                    `).join('');
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Network error loading BOM.', 'error'));
    }

    function closeViewDrawer() {
        if (viewDrawerOverlay) viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    // Event Listeners
    const addBomBtn = document.getElementById('addBomBtn');
    if (addBomBtn && addBomBtn.tagName === 'BUTTON') {
        addBomBtn.addEventListener('click', () => { window.location.href = 'bom_form.php'; });
    }

    if (window.BOM_PAGE_MODE) {
        openBomDrawer(window.BOM_EDIT_ID > 0 ? 'edit' : 'add', window.BOM_EDIT_ID || 0);
    }

    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeBomDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeBomDrawer);
    document.getElementById('closeViewDrawerBtn')?.addEventListener('click', closeViewDrawer);
    document.getElementById('closeViewDrawerFooterBtn')?.addEventListener('click', closeViewDrawer);
    bomDrawerOverlay?.addEventListener('click', e => { if (e.target === bomDrawerOverlay) closeBomDrawer(); });
    viewDrawerOverlay?.addEventListener('click', e => { if (e.target === viewDrawerOverlay) closeViewDrawer(); });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { closeBomDrawer(); closeViewDrawer(); }
    });
    document.getElementById('addBomRowBtn')?.addEventListener('click', () => renderBomItemRow(null, false));
    document.getElementById('addRelatedRowBtn')?.addEventListener('click', () => renderBomItemRow(null, true));

    document.getElementById('bomCode')?.addEventListener('input', function () {
        if (this.value.trim()) this.dataset.manual = '1';
        else delete this.dataset.manual;
    });

    // CSV Import into BOM Form Table
    const csvInput = document.getElementById('bomCsvInput');
    if (csvInput) {
        csvInput.addEventListener('change', function () {
            if (!this.files.length) return;
            const fd = new FormData();
            fd.append('csv_file', this.files[0]);
            fetch('viros_api/viros_bom.php?action=parse_csv', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status && res.items) {
                        let errCount = 0;
                        res.items.forEach(it => {
                            if (it.item_error) errCount++;
                            for (let a = 1; a <= 7; a++) { if (it['alt_error_' + a]) errCount++; }
                        });
                        renderBomItemsBatch(res.items, bomItemsTableBody, false, () => {
                            if (errCount > 0) {
                                toast(`Loaded ${res.count} items — ${errCount} item(s) not found in Items Master (marked in red).`, 'warning');
                            } else {
                                toast(`Loaded ${res.count} BOM items from CSV.`, 'success');
                            }
                        });
                    } else {
                        toast(res.message || 'CSV parse failed.', 'error');
                    }
                })
                .catch(() => toast('Error uploading CSV.', 'error'))
                .finally(() => { csvInput.value = ''; });
        });
    }

    // Save BOM
    if (bomForm) {
        bomForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const partId = document.getElementById('bomPartId').value;
            if (!partId) {
                toast('Please select a Part Number.', 'error');
                return;
            }

            const items = [];
            const collectRows = (tbodyEl, kind, defaultCat) => {
                if (!tbodyEl) return;
                tbodyEl.querySelectorAll('tr.bom-item-row, tr.related-item-row').forEach(r => {
                    const code = r.querySelector('.row-item-select')?.value || '';
                    const name = r.querySelector('.row-item-name')?.value || '';
                    const cat = r.querySelector('.row-item-cat')?.value || defaultCat;
                    const mpn = r.querySelector('.row-mpn')?.value || '';
                    const cpn = r.querySelector('.row-cpn')?.value || '';
                    const desig = r.querySelector('.row-desig')?.value || '';
                    const qty = r.querySelector('.row-qty')?.value || '1';
                    const uom = r.querySelector('.row-uom')?.value || 'Nos';
                    const side = r.querySelector('.row-side')?.value || 'TOP';
                    if (code || name) {
                        const rowObj = {
                            line_no: items.length + 1, item_code: code, item_name: name || code,
                            item_category: cat, item_kind: kind, mpn, cpn, designators: desig, qty_per_pcb: qty, uom, mount_side: side
                        };
                        let sib = r.nextElementSibling;
                        while (sib && sib.classList.contains('bom-item-alt-row')) {
                            const sel = sib.querySelector('.row-alt-item');
                            const mpnInp = sib.querySelector('.row-alt-mpn');
                            const cpnInp = sib.querySelector('.row-alt-cpn');
                            const idx = sel?.dataset.altIdx;
                            if (idx) {
                                rowObj['alt_item_' + idx] = sel.value || '';
                                rowObj['alt_mpn_' + idx] = mpnInp ? mpnInp.value.trim() : '';
                                rowObj['alt_cpn_' + idx] = cpnInp ? cpnInp.value.trim() : '';
                            }
                            sib = sib.nextElementSibling;
                        }
                        items.push(rowObj);
                    }
                });
            };
            collectRows(bomItemsTableBody, 'bom', 'Component');

            if (items.length === 0) {
                toast('Please add at least one valid BOM line item.', 'error');
                return;
            }

            const saveBtn = document.getElementById('saveBomBtn');
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving...'; }

            const fd = new FormData(bomForm);
            fd.append('items', JSON.stringify(items));

            fetch('viros_api/viros_bom.php?action=save', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status) {
                        toast(res.message || 'BOM saved successfully!', 'success');
                        if (window.BOM_PAGE_MODE) {
                            setTimeout(() => { window.location.href = 'bom.php'; }, 600);
                        } else {
                            closeBomDrawer();
                            setTimeout(() => location.reload(), 600);
                        }
                    } else {
                        toast(res.message || 'Failed to save BOM.', 'error');
                    }
                })
                .catch(() => toast('Network error saving BOM.', 'error'))
                .finally(() => {
                    if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save BOM'; }
                });
        });
    }

    // Table row actions
    if (bomTableBody) {
        bomTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const bom = JSON.parse(tr.dataset.bom || '{}');

            if (e.target.closest('.btn-view')) {
                openViewDrawer(bom.id);
            } else if (e.target.closest('.btn-print')) {
                printSingleBom(bom.id);
            } else if (e.target.closest('.btn-export-bom')) {
                window.location.href = `viros_api/viros_bom.php?action=export_csv&ids=${bom.id}`;
            } else if (e.target.closest('.btn-edit')) {
                window.location.href = `bom_form.php?id=${bom.id}`;
            } else if (e.target.closest('.btn-delete')) {
                if (confirm(`Delete BOM "${bom.bom_code}"?`)) {
                    const fd = new FormData();
                    fd.append('id', bom.id);
                    fetch('viros_api/viros_bom.php?action=delete', { method: 'POST', body: fd })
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

    function printSingleBom(bomId) {
        fetch(`viros_api/viros_bom.php?action=get&id=${bomId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast(res.message || 'Unable to load BOM for print.', 'error');
                    return;
                }
                const d = res.data;
                const items = (d.items || []).filter(it => (it.item_kind || 'bom') !== 'related');
                const mbTxt = d.motherboard_name ? ` [${d.motherboard_name}]` : '';
                const rowsHtml = items.map((it, idx) => {
                    let altHtml = '';
                    for (let a = 1; a <= 7; a++) {
                        if (it['alt_item_' + a]) {
                            const ac = it['alt_item_' + a];
                            const an = it['alt_name_' + a] || ac;
                            const au = it['alt_uom_' + a] || it.uom || 'Nos';
                            altHtml += `
                                <tr style="background:#f8fafc;color:#334155;">
                                    <td style="text-align:center;font-weight:600;">Alt ${a}</td>
                                    <td><strong>${escHtml(an)}</strong><br><span style="font-size:9px;color:#64748b;font-family:monospace;">${escHtml(ac)}</span></td>
                                    <td style="font-family:monospace;">${escHtml(it['alt_mpn_' + a] || '-')}</td>
                                    <td style="font-family:monospace;">${escHtml(it['alt_cpn_' + a] || '-')}</td>
                                    <td>${escHtml(it.designators || '-')}</td>
                                    <td style="text-align:right;"><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(au)}</td>
                                    <td style="text-align:center;">${escHtml(it.mount_side || 'TOP')}</td>
                                </tr>`;
                        }
                    }
                    return `
                        <tr>
                            <td style="text-align:center;font-weight:600;">${idx + 1}</td>
                            <td><strong>${escHtml(it.item_name)}</strong><br><span style="font-size:9px;color:#64748b;font-family:monospace;">${escHtml(it.item_code)} (${escHtml(it.item_category || 'Component')})</span></td>
                            <td style="font-family:monospace;">${escHtml(it.mpn || '-')}</td>
                            <td style="font-family:monospace;">${escHtml(it.cpn || '-')}</td>
                            <td>${escHtml(it.designators || '-')}</td>
                            <td style="text-align:right;"><strong>${parseFloat(it.qty_per_pcb)}</strong> ${escHtml(it.uom || 'Nos')}</td>
                            <td style="text-align:center;">${escHtml(it.mount_side || 'TOP')}</td>
                        </tr>${altHtml}`;
                }).join('');

                const logoUrl = new URL('viros_images/viros_logo.png', window.location.href).href;
                const w = window.open('', '_blank', 'width=980,height=720');
                if (!w) { toast('Popup blocked! Allow popups to print.', 'error'); return; }
                w.document.write(`<!DOCTYPE html><html><head><title>BOM ${escHtml(d.bom_code)} - IntegralEMS</title><style>
                    @page { size: A4 portrait; margin: 10mm; }
                    body { font-family: Arial, Helvetica, sans-serif; font-size: 10.5px; color: #0f172a; margin: 0; padding: 12px; }
                    .hdr { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 10px; }
                    .hdr-brand { display: flex; align-items: center; gap: 10px; }
                    .hdr-logo { height: 34px; width: auto; object-fit: contain; }
                    .co { font-size: 14px; font-weight: 700; letter-spacing: 0.2px; }
                    .sub { font-size: 11px; font-weight: 600; color: #1e293b; margin-top: 2px; }
                    .meta { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 12px; background: #f8fafc; border: 1px solid #cbd5e1; padding: 8px 10px; border-radius: 4px; margin-bottom: 10px; font-size: 10px; }
                    .meta div strong { color: #334155; }
                    table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 10px; }
                    th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; white-space: normal; word-break: break-word; overflow-wrap: anywhere; }
                    th { background: #f1f5f9; font-weight: 700; color: #0f172a; }
                    @media print { body { padding: 0; } }
                </style></head><body>
                    <div class="hdr">
                        <div class="hdr-brand">
                            <img src="${logoUrl}" class="hdr-logo" alt="IntegralEMS" onerror="this.style.display='none'">
                            <div>
                                <div class="co">IntegralEMS</div>
                                <div class="sub">Bill of Materials (BOM) Sheet</div>
                            </div>
                        </div>
                        <div style="text-align:right;font-size:10px;color:#475569;line-height:1.45;">
                            <div><strong>BOM Code:</strong> ${escHtml(d.bom_code)}</div>
                            <div><strong>ECN Rev:</strong> ${escHtml(d.ecn_version || 'R0')} | <strong>Printed:</strong> ${new Date().toLocaleDateString()}</div>
                        </div>
                    </div>
                    <div class="meta">
                        <div><strong>Part Number:</strong> ${escHtml(d.part_number)}${escHtml(mbTxt)}</div>
                        <div><strong>Part Name:</strong> ${escHtml(d.part_name || '-')}</div>
                        <div><strong>Customer:</strong> ${escHtml(d.customer_name || d.customer_code || '-')}</div>
                        <div><strong>QC Status:</strong> ${escHtml((d.qc_status || 'pending').toUpperCase())}</div>
                        <div><strong>Status:</strong> ${escHtml((d.status || 'active').toUpperCase())}</div>
                        <div><strong>Total Items:</strong> ${items.length}</div>
                        ${d.remarks ? `<div style="grid-column: 1 / -1;"><strong>Remarks:</strong> ${escHtml(d.remarks)}</div>` : ''}
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th style="width:34px;text-align:center;">#</th>
                                <th style="width:27%;">Item Code &amp; Name</th>
                                <th style="width:17%;">MPN / Spec</th>
                                <th style="width:13%;">CPN</th>
                                <th style="width:22%;">Designators</th>
                                <th style="width:10%;text-align:right;">Qty/PCB</th>
                                <th style="width:7%;text-align:center;">Side</th>
                            </tr>
                        </thead>
                        <tbody>${rowsHtml || '<tr><td colspan="7" style="text-align:center;">No line items.</td></tr>'}</tbody>
                    </table>
                    <script>window.onload = function(){ window.print(); };<\/script>
                </body></html>`);
                w.document.close();
            });
    }

    // View Drawer Actions (QC Approve, Reject, New ECN, Edit, Print)
    document.getElementById('printFromViewBtn')?.addEventListener('click', () => {
        if (currentViewBom) printSingleBom(currentViewBom.id);
    });
    document.getElementById('editFromViewBtn')?.addEventListener('click', () => {
        if (currentViewBom) {
            window.location.href = `bom_form.php?id=${currentViewBom.id}`;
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
                    setTimeout(() => location.reload(), 700);
                } else toast(res.message, 'error');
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
                } else toast(res.message, 'error');
            });
    });

    document.getElementById('btnNewEcn')?.addEventListener('click', () => {
        if (!currentViewBom) return;
        const reason = prompt('Enter ECN Change Reason (e.g., Replaced U4 IC per customer ECN):');
        if (!reason) return;
        const fd = new FormData();
        fd.append('id', currentViewBom.id);
        fd.append('reason', reason);
        fetch('viros_api/viros_bom.php?action=new_ecn', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    setTimeout(() => location.reload(), 700);
                } else toast(res.message, 'error');
            });
    });

    // Filtering & Pagination
    function filterRows() {
        if (!bomTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cust = (customerFilter?.value || '').trim().toLowerCase();
        const qc = (qcFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(bomTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let visibleRows = [];
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rCust = (tr.dataset.customer || '').toLowerCase();
            const rQc = (tr.dataset.qc || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!cust || rCust === cust) && (!qc || rQc === qc);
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

    // Export CSV (Full BOM + Line Items + Alternates)
    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = Array.from(bomTableBody?.querySelectorAll('tr:not(.empty-state-row)') || []);
        const visibleIds = [];
        rows.forEach(tr => {
            if (tr.style.display !== 'none') {
                const d = JSON.parse(tr.dataset.bom || '{}');
                if (d.id) visibleIds.push(d.id);
            }
        });
        const q = visibleIds.length > 0 && visibleIds.length < rows.length ? `&ids=${encodeURIComponent(visibleIds.join(','))}` : '';
        window.location.href = `viros_api/viros_bom.php?action=export_csv${q}`;
    });

    filterRows();
});

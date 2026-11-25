/**
 * iEMS - Part Master & Routing Client Interactions
 * File: viros_js/viros_parts.js
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Elements Cache
    const drawerOverlay = document.getElementById('partDrawerOverlay');
    const openAddBtn = document.getElementById('openAddPartBtn');
    const closeDrawerBtn = document.getElementById('closeDrawerBtn');
    const cancelDrawerBtn = document.getElementById('cancelDrawerBtn');
    const partForm = document.getElementById('partForm');
    const drawerTitle = document.getElementById('drawerTitle');

    // View Drawer
    const viewDrawerOverlay = document.getElementById('partViewDrawerOverlay');
    const closeViewDrawerBtn = document.getElementById('closeViewDrawerBtn');
    const closeViewDrawerFooterBtn = document.getElementById('closeViewDrawerFooterBtn');
    const editFromViewBtn = document.getElementById('editFromViewBtn');

    // Import Drawer
    const importDrawerOverlay = document.getElementById('importDrawerOverlay');
    const openImportBtn = document.getElementById('openImportBtn');
    const closeImportDrawerBtn = document.getElementById('closeImportDrawerBtn');
    const cancelImportDrawerBtn = document.getElementById('cancelImportDrawerBtn');
    const submitImportDrawerBtn = document.getElementById('submitImportDrawerBtn');
    const importDropzone = document.getElementById('importDropzone');
    const importFileInput = document.getElementById('partImportFileInput');
    const importFileNameText = document.getElementById('importFileNameText');
    const importStatusBox = document.getElementById('importStatusBox');

    // Selection & Bulk Toolbar
    const selectAllCheckbox = document.getElementById('selectAllParts');
    const bulkBar = document.getElementById('bulkActionBar');
    const selectedCount = document.getElementById('selectedCount');
    const clearBulkBtn = document.getElementById('clearBulkBtn');
    const bulkMarkActiveBtn = document.getElementById('bulkMarkActiveBtn');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');

    // Filter Elements
    const searchInput = document.getElementById('partSearchInput');
    const customerFilter = document.getElementById('partCustomerFilter');
    const statusFilter = document.getElementById('partStatusFilter');
    const pageSizeSelect = document.getElementById('pageSizeSelect');
    const resetFiltersBtn = document.getElementById('resetFiltersBtn');
    const exportBtn = document.getElementById('exportBtn');

    // Table & Pagination
    const tableBody = document.getElementById('partsTableBody');
    const paginationInfo = document.getElementById('partPaginationInfo');
    const paginationControls = document.getElementById('partPaginationControls');

    // Routing & Consumables Builder Bodies
    const routingTableBody = document.getElementById('routingConfigTableBody');
    const addProcessRowBtn = document.getElementById('addProcessRowBtn');
    const consumablesTableBody = document.getElementById('consumablesConfigTableBody');
    const addConsumableRowBtn = document.getElementById('addConsumableRowBtn');

    const processLib = window.VIROS_PROCESS_LIBRARY || [];
    const consumableLib = window.VIROS_CONSUMABLE_LIBRARY || [];

    let currentItemForView = null;
    let currentPage = 1;

    // Toast helper
    function toast(message, type = 'success') {
        if (typeof showToast === 'function') {
            showToast(message, type);
        } else {
            console.log(`[Toast ${type}]: ${message}`);
        }
    }

    // 2. Dynamic Routing Row Generator
    function renderRoutingRow(data = null) {
        if (!routingTableBody) return;
        const row = document.createElement('tr');
        row.className = 'routing-row';

        const stage = data?.stage || 'MI';
        const code = data?.process_code || '';
        const name = data?.process_name || '';
        const isMandatory = (data?.is_mandatory === undefined || data?.is_mandatory == 1 || data?.is_mandatory === true);
        const requiresScan = (data?.requires_scan === undefined || data?.requires_scan == 1 || data?.requires_scan === true);

        // Build Process select options
        let procOptions = `<option value="">-- Choose Process --</option>`;
        processLib.forEach(p => {
            const selected = (p.process_code === code) ? 'selected' : '';
            procOptions += `<option value="${p.process_code}" data-stage="${p.stage}" data-name="${encodeURIComponent(p.process_name)}" ${selected}>[${p.stage}] ${p.process_name}</option>`;
        });

        row.innerHTML = `
            <td style="text-align: center; vertical-align: middle;">
                <span class="routing-seq-badge" style="display: inline-block; width: 20px; height: 20px; line-height: 18px; border-radius: 50%; background: #f1f5f9; border: 1px solid #cbd5e1; font-weight: 700; font-size: 10px; color: #0f172a;">1</span>
            </td>
            <td style="vertical-align: middle;">
                <select class="cust-form-select row-stage-select" style="height: 26px; font-size: 10.5px; padding: 2px 4px;">
                    <option value="SMT" ${stage === 'SMT' ? 'selected' : ''}>SMT</option>
                    <option value="MI" ${stage === 'MI' ? 'selected' : ''}>MI</option>
                    <option value="QC" ${stage === 'QC' ? 'selected' : ''}>QC</option>
                    <option value="Packing" ${stage === 'Packing' ? 'selected' : ''}>Packing</option>
                </select>
            </td>
            <td style="vertical-align: middle;">
                <div style="display: flex; gap: 4px;">
                    <select class="cust-form-select row-process-select" style="height: 26px; font-size: 10.5px; padding: 2px 4px; flex: 1;">
                        ${procOptions}
                    </select>
                    <input type="text" class="cust-form-input row-process-name-custom" value="${name}" placeholder="Custom stage name" style="height: 26px; font-size: 10.5px; padding: 2px 6px; flex: 1; display: ${code ? 'none' : 'block'};">
                </div>
            </td>
            <td style="text-align: center; vertical-align: middle;">
                <input type="checkbox" class="row-mandatory-check" ${isMandatory ? 'checked' : ''}>
            </td>
            <td style="text-align: center; vertical-align: middle;">
                <input type="checkbox" class="row-scan-check" ${requiresScan ? 'checked' : ''}>
            </td>
            <td style="text-align: center; vertical-align: middle;">
                <button type="button" class="btn-remove-row" style="background: none; border: none; cursor: pointer; color: #94a3b8; font-size: 13px;" title="Remove Stage">&times;</button>
            </td>
        `;

        // Event listeners for row
        const procSelect = row.querySelector('.row-process-select');
        const customNameInput = row.querySelector('.row-process-name-custom');
        const stageSelect = row.querySelector('.row-stage-select');

        procSelect.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (this.value) {
                customNameInput.style.display = 'none';
                customNameInput.value = decodeURIComponent(opt ? (opt.dataset.name || '') : '');
                if (opt && opt.dataset.stage) {
                    stageSelect.value = opt.dataset.stage;
                    stageSelect.dispatchEvent(new Event('change', { bubbles: true }));
                }
            } else {
                customNameInput.style.display = 'block';
                customNameInput.value = '';
            }
        });

        stageSelect.addEventListener('change', function () {
            const stg = this.value;
            // Filter options or highlight
        });

        row.querySelector('.btn-remove-row').addEventListener('click', function () {
            if (routingTableBody.querySelectorAll('.routing-row').length <= 2) {
                toast('PCB manufacturing requires at least 2 process stages.', 'error');
                return;
            }
            row.remove();
            reindexRoutingRows();
        });

        routingTableBody.appendChild(row);
        reindexRoutingRows();
    }

    function reindexRoutingRows() {
        if (!routingTableBody) return;
        const rows = routingTableBody.querySelectorAll('.routing-row');
        rows.forEach((r, idx) => {
            const badge = r.querySelector('.routing-seq-badge');
            if (badge) badge.textContent = idx + 1;
        });
    }

    if (addProcessRowBtn) {
        addProcessRowBtn.addEventListener('click', function () {
            const currentCount = routingTableBody ? routingTableBody.querySelectorAll('.routing-row').length : 0;
            if (currentCount >= 20) {
                toast('Maximum 20 manufacturing process stages allowed per part.', 'error');
                return;
            }
            renderRoutingRow();
        });
    }

    // 3. Dynamic Consumable Formula Generator
    function renderConsumableRow(data = null) {
        if (!consumablesTableBody) return;
        const row = document.createElement('tr');
        row.className = 'consumable-formula-row';

        const code = data?.consumable_code || '';
        const qty  = data?.required_qty_per_pcb || '0.0020';
        const uom  = data?.uom || 'Kg';
        const remarks = data?.remarks || '';

        let cnsOptions = `<option value="">-- Choose Consumable --</option>`;
        consumableLib.forEach(c => {
            const selected = (c.consumable_code === code) ? 'selected' : '';
            cnsOptions += `<option value="${c.consumable_code}" data-uom="${c.uom}" ${selected}>${c.consumable_name} (${c.consumable_code})</option>`;
        });

        row.innerHTML = `
            <td style="vertical-align: middle;">
                <select class="cust-form-select row-cns-select" style="height: 26px; font-size: 10.5px; padding: 2px 4px;">
                    ${cnsOptions}
                </select>
            </td>
            <td style="vertical-align: middle;">
                <input type="number" step="0.0001" min="0.0001" class="cust-form-input row-cns-qty" value="${qty}" style="height: 26px; font-size: 10.5px; padding: 2px 6px;">
            </td>
            <td style="vertical-align: middle;">
                <input type="text" class="cust-form-input row-cns-uom" value="${uom}" readonly style="height: 26px; font-size: 10.5px; padding: 2px 6px; background: #f8fafc; font-family: monospace; font-weight: 600;">
            </td>
            <td style="vertical-align: middle;">
                <input type="text" class="cust-form-input row-cns-rem" value="${remarks}" placeholder="e.g. Wave solder pot top-up" style="height: 26px; font-size: 10.5px; padding: 2px 6px;">
            </td>
            <td style="text-align: center; vertical-align: middle;">
                <button type="button" class="btn-remove-cns-row" style="background: none; border: none; cursor: pointer; color: #94a3b8; font-size: 13px;" title="Remove Formula">&times;</button>
            </td>
        `;

        const cnsSelect = row.querySelector('.row-cns-select');
        const uomInput = row.querySelector('.row-cns-uom');

        cnsSelect.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.dataset.uom) {
                uomInput.value = opt.dataset.uom;
            }
        });

        row.querySelector('.btn-remove-cns-row').addEventListener('click', function () {
            row.remove();
        });

        consumablesTableBody.appendChild(row);
    }

    if (addConsumableRowBtn) {
        addConsumableRowBtn.addEventListener('click', function () {
            renderConsumableRow();
        });
    }

    // 4. Open / Close Drawer (Add / Edit)
    function openDrawer(mode = 'add', partId = 0) {
        if (!drawerOverlay) return;
        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const formBody = drawerOverlay.querySelector('.cust-drawer-body');
        if (formBody) {
            formBody.scrollTop = 0;
            formBody.scrollLeft = 0;
        }

        const statusGroup = document.getElementById('partStatusGroup');
        const idInput = document.getElementById('partId');

        if (mode === 'edit' && partId > 0) {
            if (drawerTitle) drawerTitle.textContent = 'Edit Part Master & Routing';
            if (statusGroup) statusGroup.style.display = 'flex';
            if (idInput) idInput.value = partId;

            // Fetch live part details with mapped processes & formulas
            fetch(`viros_api/viros_parts.php?action=get&id=${partId}`)
                .then(r => r.json())
                .then(res => {
                    if (res.status && res.data) {
                        populateForm(res.data);
                        if (window.VirosDropdown && partForm) window.VirosDropdown.sync(partForm);
                    } else {
                        toast('Failed to load part details.', 'error');
                    }
                })
                .catch(() => toast('Server error loading part.', 'error'));

        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Part Master';
            if (statusGroup) statusGroup.style.display = 'none';
            if (idInput) idInput.value = 0;
            if (partForm) {
                partForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(partForm);
            }

            // Clear table bodies and seed standard PCB defaults
            if (routingTableBody) routingTableBody.innerHTML = '';
            if (consumablesTableBody) consumablesTableBody.innerHTML = '';

            // Default 6 standard PCB processes
            const defaultProcesses = [
                { stage: 'SMT', process_code: 'PRC-SMT-001', process_name: 'SMT Bottom Side Screen Printing & Pick & Place', is_mandatory: 1, requires_scan: 1 },
                { stage: 'SMT', process_code: 'PRC-SMT-003', process_name: 'SMT Top Side Screen Printing & Pick & Place', is_mandatory: 1, requires_scan: 1 },
                { stage: 'SMT', process_code: 'PRC-SMT-005', process_name: 'Post-SMT Automated Optical Inspection (AOI)', is_mandatory: 1, requires_scan: 1 },
                { stage: 'MI',  process_code: 'PRC-MI-001',  process_name: 'Through-Hole Component Insertion', is_mandatory: 1, requires_scan: 1 },
                { stage: 'MI',  process_code: 'PRC-MI-002',  process_name: 'Wave Soldering / Selective Soldering', is_mandatory: 1, requires_scan: 1 },
                { stage: 'QC',  process_code: 'PRC-QC-001',  process_name: 'Visual Quality Inspection (MI-QC)', is_mandatory: 1, requires_scan: 1 },
                { stage: 'QC',  process_code: 'PRC-TST-002', process_name: 'Functional Testing (FCT / Board Power-On)', is_mandatory: 1, requires_scan: 1 }
            ];
            defaultProcesses.forEach(dp => renderRoutingRow(dp));

            // Default 3 standard PCB consumables
            const defaultConsumables = [
                { consumable_code: 'CNS-SLP-001', required_qty_per_pcb: 0.0025, uom: 'Kg', remarks: 'SAC305 Type 4 Solder Paste' },
                { consumable_code: 'CNS-BAR-001', required_qty_per_pcb: 0.0050, uom: 'Kg', remarks: 'SAC305 Lead-Free Solder Bar' },
                { consumable_code: 'CNS-FLX-001', required_qty_per_pcb: 0.0010, uom: 'Ltr', remarks: 'No-Clean Wave Solder Flux' }
            ];
            defaultConsumables.forEach(dc => renderConsumableRow(dc));
        }
    }

    function closeDrawer() {
        if (!drawerOverlay) return;
        drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function populateForm(data) {
        if (!data) return;
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) {
                el.value = val !== undefined && val !== null ? val : '';
                if (el.tagName === 'SELECT') {
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        };
        const setCheck = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.checked = !!(val === true || val === 1 || val === '1');
        };

        setVal('partId', data.id);
        setVal('partCustomerCode', data.customer_code);
        setVal('partNumber', data.part_number);
        setVal('partName', data.part_name);
        setVal('partMotherboard', data.motherboard_name);
        setVal('partBomVersion', data.bom_version || 'V1.0');
        setVal('partPackingType', data.packing_type || 'Customer BIN');
        setVal('partPackSize', data.pack_size || 50);
        setCheck('partSmtReq', data.smt_required);
        setCheck('partMiReq', data.mi_required);
        setCheck('partApprovalReq', data.approval_required);
        setVal('partStatus', (data.status || 'active').toLowerCase());
        setVal('partRemarks', data.remarks || '');

        // Populate routing rows
        if (routingTableBody) routingTableBody.innerHTML = '';
        if (data.processes && data.processes.length > 0) {
            data.processes.forEach(p => renderRoutingRow(p));
        } else {
            renderRoutingRow();
            renderRoutingRow();
        }

        // Populate consumable rows
        if (consumablesTableBody) consumablesTableBody.innerHTML = '';
        if (data.consumables && data.consumables.length > 0) {
            data.consumables.forEach(c => renderConsumableRow(c));
        }
    }

    if (openAddBtn) openAddBtn.addEventListener('click', () => openDrawer('add'));
    if (closeDrawerBtn) closeDrawerBtn.addEventListener('click', closeDrawer);
    if (cancelDrawerBtn) cancelDrawerBtn.addEventListener('click', closeDrawer);

    if (drawerOverlay) {
        drawerOverlay.addEventListener('click', function (e) {
            if (e.target === drawerOverlay) closeDrawer();
        });
    }

    // 5. View Drawer
    function openViewDrawer(partId) {
        if (!viewDrawerOverlay || !partId) return;

        fetch(`viros_api/viros_parts.php?action=get&id=${partId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.status || !res.data) {
                    toast('Part not found.', 'error');
                    return;
                }
                const data = res.data;
                currentItemForView = data;

                const setTxt = (id, val) => {
                    const el = document.getElementById(id);
                    if (el) el.textContent = val || '-';
                };

                const titleEl = document.getElementById('viewDrawerTitle');
                if (titleEl) titleEl.textContent = data.part_name || data.part_number || 'Part Master Details';

                setTxt('prevPartNum', data.part_number);
                setTxt('prevMotherboard', data.motherboard_name);
                setTxt('prevPartName', data.part_name);
                setTxt('prevCustomer', (data.customer_name ? `${data.customer_name} (${data.customer_code})` : data.customer_code));
                setTxt('prevBomVer', data.bom_version);
                setTxt('prevPacking', `${data.packing_type} (${data.pack_size}/BIN)`);
                setTxt('prevRemarks', data.remarks || 'Standard PCB production routing.');

                const st = (data.status || 'active').toLowerCase();
                const badgeCls = st === 'active' ? 'badge-active' : 'badge-inactive';
                const statusEl = document.getElementById('prevStatus');
                if (statusEl) {
                    const formattedSt = st.charAt(0).toUpperCase() + st.slice(1);
                    statusEl.innerHTML = `<span class="cust-badge ${badgeCls}"><span class="cust-badge-dot"></span> ${formattedSt}</span>`;
                }

                // Render Flags
                const flagsEl = document.getElementById('prevFlags');
                if (flagsEl) {
                    let flagHtml = '';
                    if (Number(data.is_smt_required) === 1 || data.is_smt_required === true) {
                        flagHtml += '<span class="cust-badge" style="background: #0f172a; color: #fff; font-size: 9.5px; padding: 2px 7px;">SMT Required</span>';
                    }
                    if (Number(data.is_mi_required) === 1 || data.is_mi_required === true) {
                        flagHtml += '<span class="cust-badge" style="background: #334155; color: #fff; font-size: 9.5px; padding: 2px 7px;">MI Required</span>';
                    }
                    if (Number(data.qc_approval_required) === 1 || data.qc_approval_required === true) {
                        flagHtml += '<span class="cust-badge" style="background: #475569; color: #fff; font-size: 9.5px; padding: 2px 7px;">QC Gate Required</span>';
                    }
                    if (!flagHtml) {
                        flagHtml = '<span style="color: #94a3b8; font-size: 11px;">Standard Flow (No extra gates)</span>';
                    }
                    flagsEl.innerHTML = flagHtml;
                }

                // Render Process Table
                const pTable = document.getElementById('prevProcTableBody');
                const pCountEl = document.getElementById('prevProcCount');
                if (pTable) {
                    pTable.innerHTML = '';
                    const procs = data.processes || [];
                    if (pCountEl) pCountEl.textContent = procs.length;

                    if (procs.length === 0) {
                        pTable.innerHTML = `<tr><td colspan="5" style="text-align: center; color: #94a3b8;">No processes configured.</td></tr>`;
                    } else {
                        procs.forEach(p => {
                            pTable.innerHTML += `
                                <tr>
                                    <td style="text-align: center; font-weight: 700;">#${p.sequence_order}</td>
                                    <td><span class="cust-badge" style="font-size: 9.5px; padding: 1px 5px;">${p.stage}</span></td>
                                    <td style="font-weight: 500; color: #0f172a;">${p.process_name}</td>
                                    <td>${p.is_mandatory ? '<span style="color: #991b1b; font-weight: 600;">Mandatory</span>' : 'Optional'}</td>
                                    <td>${p.requires_scan ? '<span style="color: #0f172a; font-weight: 500;">Scan Req</span>' : 'Manual'}</td>
                                </tr>
                            `;
                        });
                    }
                }

                // Render Consumables Table
                const cTable = document.getElementById('prevCnsTableBody');
                const cCountEl = document.getElementById('prevCnsCount');
                if (cTable) {
                    cTable.innerHTML = '';
                    const cns = data.consumables || [];
                    if (cCountEl) cCountEl.textContent = cns.length;

                    if (cns.length === 0) {
                        cTable.innerHTML = `<tr><td colspan="3" style="text-align: center; color: #94a3b8;">No consumables mapped.</td></tr>`;
                    } else {
                        cns.forEach(c => {
                            cTable.innerHTML += `
                                <tr>
                                    <td style="font-weight: 600; color: #0f172a;">${c.consumable_name || c.consumable_code}</td>
                                    <td style="font-family: monospace; font-weight: 600;">${parseFloat(c.required_qty_per_pcb)} ${c.uom}</td>
                                    <td style="color: #64748b;">${c.remarks || '-'}</td>
                                </tr>
                            `;
                        });
                    }
                }

                viewDrawerOverlay.classList.add('open');
                document.body.style.overflow = 'hidden';
            })
            .catch(() => toast('Server error loading details.', 'error'));
    }

    function closeViewDrawer() {
        if (!viewDrawerOverlay) return;
        viewDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    if (closeViewDrawerBtn) closeViewDrawerBtn.addEventListener('click', closeViewDrawer);
    if (closeViewDrawerFooterBtn) closeViewDrawerFooterBtn.addEventListener('click', closeViewDrawer);

    if (viewDrawerOverlay) {
        viewDrawerOverlay.addEventListener('click', function (e) {
            if (e.target === viewDrawerOverlay) closeViewDrawer();
        });
    }

    if (editFromViewBtn) {
        editFromViewBtn.addEventListener('click', function () {
            if (currentItemForView) {
                closeViewDrawer();
                setTimeout(() => openDrawer('edit', currentItemForView.id), 150);
            }
        });
    }

    // 6. Form Submit Handler (Save to MSSQL via API)
    if (partForm) {
        partForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const custSelect = document.getElementById('partCustomerCode');
            const partNumInput = document.getElementById('partNumber');
            const partNameInput = document.getElementById('partName');
            const mbInput = document.getElementById('partMotherboard');

            if (!custSelect || !custSelect.value) {
                toast('Please select a Customer.', 'error');
                custSelect?.focus();
                return;
            }
            if (!partNumInput || !partNumInput.value.trim()) {
                toast('Customer Part Number is required.', 'error');
                partNumInput?.focus();
                return;
            }
            if (!partNameInput || !partNameInput.value.trim()) {
                toast('Part Description / Name is required.', 'error');
                partNameInput?.focus();
                return;
            }
            if (!mbInput || !mbInput.value.trim()) {
                toast('Motherboard Name is required.', 'error');
                mbInput?.focus();
                return;
            }

            // Gather processes
            const procRows = routingTableBody ? routingTableBody.querySelectorAll('.routing-row') : [];
            if (procRows.length < 2) {
                toast('Please configure at least 2 process stages for PCB assembly.', 'error');
                return;
            }

            const processes = [];
            procRows.forEach((r, idx) => {
                const stageSel = r.querySelector('.row-stage-select');
                const procSel  = r.querySelector('.row-process-select');
                const customIn = r.querySelector('.row-process-name-custom');
                const mandCk   = r.querySelector('.row-mandatory-check');
                const scanCk   = r.querySelector('.row-scan-check');

                let code = procSel ? procSel.value : '';
                let name = '';
                if (code && procSel.selectedIndex >= 0) {
                    name = decodeURIComponent(procSel.options[procSel.selectedIndex].dataset.name || '');
                } else if (customIn && customIn.value.trim()) {
                    name = customIn.value.trim();
                    code = `PRC-CUSTOM-${idx + 1}`;
                }

                if (name) {
                    processes.push({
                        sequence_order: idx + 1,
                        stage: stageSel ? stageSel.value : 'MI',
                        process_code: code || `PRC-MI-${idx + 1}`,
                        process_name: name,
                        is_mandatory: mandCk ? (mandCk.checked ? 1 : 0) : 1,
                        requires_scan: scanCk ? (scanCk.checked ? 1 : 0) : 1
                    });
                }
            });

            // Gather consumables
            const cnsRows = consumablesTableBody ? consumablesTableBody.querySelectorAll('.consumable-formula-row') : [];
            const consumables = [];
            cnsRows.forEach(r => {
                const cnsSel = r.querySelector('.row-cns-select');
                const qtyIn  = r.querySelector('.row-cns-qty');
                const uomIn  = r.querySelector('.row-cns-uom');
                const remIn  = r.querySelector('.row-cns-rem');

                const code = cnsSel ? cnsSel.value : '';
                const qty  = qtyIn ? parseFloat(qtyIn.value) : 0;
                const uom  = uomIn ? uomIn.value : 'Kg';
                const rem  = remIn ? remIn.value.trim() : '';

                if (code && qty > 0) {
                    consumables.push({
                        consumable_code: code,
                        required_qty_per_pcb: qty,
                        uom: uom,
                        remarks: rem
                    });
                }
            });

            const saveBtn = partForm.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(partForm);
            formData.append('processes', JSON.stringify(processes));
            formData.append('consumables', JSON.stringify(consumables));

            fetch('viros_api/viros_parts.php?action=save', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status) {
                    toast(data.message || 'Part Master saved successfully!', 'success');
                    closeDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(data.message || 'Error saving part master.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                toast('Network or server error while saving.', 'error');
            })
            .finally(() => {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = 'Save Part Master';
                }
            });
        });
    }

    // 7. Table Row Actions (View, Edit, Delete)
    if (tableBody) {
        tableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr) return;

            const partId = parseInt(tr.dataset.id || '0', 10);

            // View Click
            if (e.target.closest('.btn-view-part') || e.target.closest('.part-item-number')) {
                e.preventDefault();
                if (partId) openViewDrawer(partId);
                return;
            }

            // Edit Click
            if (e.target.closest('.btn-edit-part')) {
                e.preventDefault();
                if (partId) openDrawer('edit', partId);
                return;
            }

            // Delete Click
            if (e.target.closest('.btn-delete-part')) {
                e.preventDefault();
                if (!partId) return;

                let partNum = 'selected part';
                if (tr.dataset.part) {
                    try {
                        const d = JSON.parse(tr.dataset.part);
                        partNum = d.part_number;
                    } catch (err) {}
                }

                if (confirm(`Are you sure you want to delete Part Master "${partNum}"?\nAll mapped routing stages and consumable formulas will also be removed.`)) {
                    const fd = new FormData();
                    fd.append('id', partId);

                    fetch('viros_api/viros_parts.php?action=delete', {
                        method: 'POST',
                        body: fd
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status) {
                            toast(res.message || 'Part deleted.', 'success');
                            tr.remove();
                            updateKpiCards();
                            updatePagination();
                        } else {
                            toast(res.message || 'Delete failed.', 'error');
                        }
                    })
                    .catch(() => toast('Server error while deleting.', 'error'));
                }
            }
        });
    }

    // 8. Selection & Bulk Operations
    function getSelectedCheckboxes() {
        return tableBody ? tableBody.querySelectorAll('.part-row-checkbox:checked') : [];
    }

    function updateBulkToolbar() {
        const checked = getSelectedCheckboxes();
        const count = checked.length;

        if (selectedCount) selectedCount.textContent = count;
        if (bulkBar) {
            if (count > 0) {
                bulkBar.classList.add('visible');
            } else {
                bulkBar.classList.remove('visible');
            }
        }

        if (selectAllCheckbox) {
            const visibleCheckboxes = getVisibleRowCheckboxes();
            if (visibleCheckboxes.length > 0) {
                selectAllCheckbox.checked = checked.length === visibleCheckboxes.length;
                selectAllCheckbox.indeterminate = checked.length > 0 && checked.length < visibleCheckboxes.length;
            } else {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            }
        }
    }

    function getVisibleRowCheckboxes() {
        if (!tableBody) return [];
        return Array.from(tableBody.querySelectorAll('tr')).filter(tr => tr.style.display !== 'none').map(tr => tr.querySelector('.part-row-checkbox')).filter(Boolean);
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function () {
            const isChecked = this.checked;
            getVisibleRowCheckboxes().forEach(cb => {
                cb.checked = isChecked;
            });
            updateBulkToolbar();
        });
    }

    if (tableBody) {
        tableBody.addEventListener('change', function (e) {
            if (e.target.classList.contains('part-row-checkbox')) {
                updateBulkToolbar();
            }
        });
    }

    if (clearBulkBtn) {
        clearBulkBtn.addEventListener('click', function () {
            if (tableBody) {
                tableBody.querySelectorAll('.part-row-checkbox').forEach(cb => cb.checked = false);
            }
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            }
            updateBulkToolbar();
        });
    }

    // Bulk Mark Active
    if (bulkMarkActiveBtn) {
        bulkMarkActiveBtn.addEventListener('click', function () {
            const checked = getSelectedCheckboxes();
            if (!checked.length) return;
            const ids = Array.from(checked).map(c => parseInt(c.value, 10));

            const fd = new FormData();
            fd.append('ids', JSON.stringify(ids));
            fd.append('status', 'active');

            fetch('viros_api/viros_parts.php?action=bulk_status', {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(d => {
                if (d.status) {
                    toast(d.message || 'Status updated.', 'success');
                    setTimeout(() => location.reload(), 500);
                } else {
                    toast(d.message || 'Bulk status update failed.', 'error');
                }
            })
            .catch(() => toast('Server error.', 'error'));
        });
    }

    // Bulk Delete
    if (bulkDeleteBtn) {
        bulkDeleteBtn.addEventListener('click', function () {
            const checked = getSelectedCheckboxes();
            if (!checked.length) return;
            const ids = Array.from(checked).map(c => parseInt(c.value, 10));

            if (confirm(`Are you sure you want to permanently delete ${ids.length} selected Part Masters?`)) {
                const fd = new FormData();
                fd.append('ids', JSON.stringify(ids));

                fetch('viros_api/viros_parts.php?action=bulk_delete', {
                    method: 'POST',
                    body: fd
                })
                .then(r => r.json())
                .then(d => {
                    if (d.status) {
                        toast(d.message || 'Parts deleted.', 'success');
                        setTimeout(() => location.reload(), 500);
                    } else {
                        toast(d.message || 'Bulk delete failed.', 'error');
                    }
                })
                .catch(() => toast('Server error.', 'error'));
            }
        });
    }

    // 9. CSV Export Handler
    if (exportBtn) {
        exportBtn.addEventListener('click', function () {
            exportTableToCsv();
        });
    }

    function exportTableToCsv() {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr[data-part]'));
        const exportData = [];

        // Headers
        exportData.push(['Part Number', 'Motherboard Name', 'Part Description', 'Customer Code', 'BOM Version', 'Process Count', 'SMT Required', 'MI Required', 'Packing Type', 'Pack Size', 'Status']);

        rows.forEach(tr => {
            if (!tr.dataset.part) return;
            try {
                const d = JSON.parse(tr.dataset.part);
                exportData.push([
                    d.part_number || '',
                    d.motherboard_name || '',
                    d.part_name || '',
                    d.customer_code || '',
                    d.bom_version || '',
                    d.process_count || '',
                    d.smt_required ? 'Yes' : 'No',
                    d.mi_required ? 'Yes' : 'No',
                    d.packing_type || '',
                    d.pack_size || '',
                    d.status || ''
                ]);
            } catch (err) {}
        });

        const csvContent = '\uFEFF' + exportData.map(e => e.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', `parts_master_export_${new Date().toISOString().slice(0, 10)}.csv`);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    // 10. Import Modal & File Upload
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

    if (openImportBtn) openImportBtn.addEventListener('click', openImportDrawer);
    if (closeImportDrawerBtn) closeImportDrawerBtn.addEventListener('click', closeImportDrawer);
    if (cancelImportDrawerBtn) cancelImportDrawerBtn.addEventListener('click', closeImportDrawer);

    if (importDrawerOverlay) {
        importDrawerOverlay.addEventListener('click', function (e) {
            if (e.target === importDrawerOverlay) closeImportDrawer();
        });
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
                handleFileSelect(e.dataTransfer.files[0]);
            }
        });
        importFileInput.addEventListener('change', function () {
            if (this.files && this.files.length > 0) {
                handleFileSelect(this.files[0]);
            }
        });
    }

    function handleFileSelect(file) {
        if (!file) return;
        if (importFileNameText) {
            importFileNameText.textContent = `Selected: ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
        }
    }

    if (submitImportDrawerBtn) {
        submitImportDrawerBtn.addEventListener('click', function () {
            if (!importFileInput || !importFileInput.files || importFileInput.files.length === 0) {
                toast('Please select a CSV file first.', 'error');
                return;
            }

            const file = importFileInput.files[0];
            const fd = new FormData();
            fd.append('csv_file', file);

            submitImportDrawerBtn.disabled = true;
            submitImportDrawerBtn.innerHTML = 'Importing...';

            if (importStatusBox) {
                importStatusBox.style.display = 'block';
                importStatusBox.style.background = '#f8fafc';
                importStatusBox.style.color = '#334155';
                importStatusBox.style.border = '1px solid #e2e8f0';
                importStatusBox.innerHTML = 'Uploading and processing CSV rows...';
            }

            fetch('viros_api/viros_parts.php?action=import', {
                method: 'POST',
                body: fd
            })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    if (importStatusBox) {
                        importStatusBox.style.background = '#ecfdf5';
                        importStatusBox.style.color = '#065f46';
                        importStatusBox.style.border = '1px solid #a7f3d0';
                        importStatusBox.innerHTML = `<strong>Import Successful!</strong><br>${res.imported} new parts inserted, ${res.updated} existing updated.`;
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
            .catch(err => {
                console.error(err);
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
    }

    // 11. Live Search & Filtering + Pagination
    function filterRows() {
        if (!tableBody) return;
        const query = (searchInput?.value || '').trim().toLowerCase();
        const cust  = (customerFilter?.value || '').trim().toLowerCase();
        const st    = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(tableBody.querySelectorAll('tr[data-part]'));
        let matchedRows = [];

        rows.forEach(tr => {
            const rowCust   = (tr.dataset.customer || '').toLowerCase();
            const rowStatus = (tr.dataset.status || '').toLowerCase();
            const textContent = tr.textContent.toLowerCase();

            let match = true;
            if (query && !textContent.includes(query)) match = false;
            if (cust && rowCust !== cust) match = false;
            if (st && rowStatus !== st) match = false;

            if (match) {
                matchedRows.push(tr);
            } else {
                tr.style.display = 'none';
            }
        });

        paginateRows(matchedRows);
        updateBulkToolbar();
    }

    function paginateRows(matchedRows) {
        const pageSizeVal = pageSizeSelect ? pageSizeSelect.value : '10';
        const pageSize = pageSizeVal === 'all' ? matchedRows.length : parseInt(pageSizeVal, 10);
        const total = matchedRows.length;
        const totalPages = pageSize > 0 ? Math.ceil(total / pageSize) : 1;

        if (currentPage > totalPages) currentPage = totalPages || 1;
        if (currentPage < 1) currentPage = 1;

        const startIdx = (currentPage - 1) * pageSize;
        const endIdx = pageSizeVal === 'all' ? total : startIdx + pageSize;

        matchedRows.forEach((tr, idx) => {
            if (idx >= startIdx && idx < endIdx) {
                tr.style.display = '';
            } else {
                tr.style.display = 'none';
            }
        });

        if (paginationInfo) {
            if (total === 0) {
                paginationInfo.textContent = 'Showing 0 to 0 of 0 parts';
            } else {
                const showStart = startIdx + 1;
                const showEnd = Math.min(endIdx, total);
                paginationInfo.textContent = `Showing ${showStart} to ${showEnd} of ${total} parts`;
            }
        }

        if (paginationControls) {
            paginationControls.innerHTML = '';
            if (totalPages <= 1) return;

            const prevBtn = document.createElement('button');
            prevBtn.className = 'cust-page-btn';
            prevBtn.textContent = '‹ Prev';
            prevBtn.disabled = currentPage === 1;
            prevBtn.addEventListener('click', () => {
                if (currentPage > 1) {
                    currentPage--;
                    filterRows();
                }
            });
            paginationControls.appendChild(prevBtn);

            for (let p = 1; p <= totalPages; p++) {
                if (totalPages > 7 && Math.abs(p - currentPage) > 2 && p !== 1 && p !== totalPages) {
                    if (p === 2 || p === totalPages - 1) {
                        const dots = document.createElement('span');
                        dots.className = 'cust-page-dots';
                        dots.textContent = '...';
                        paginationControls.appendChild(dots);
                    }
                    continue;
                }
                const pageBtn = document.createElement('button');
                pageBtn.className = `cust-page-btn ${p === currentPage ? 'active' : ''}`;
                pageBtn.textContent = p;
                pageBtn.addEventListener('click', () => {
                    currentPage = p;
                    filterRows();
                });
                paginationControls.appendChild(pageBtn);
            }

            const nextBtn = document.createElement('button');
            nextBtn.className = 'cust-page-btn';
            nextBtn.textContent = 'Next ›';
            nextBtn.disabled = currentPage === totalPages;
            nextBtn.addEventListener('click', () => {
                if (currentPage < totalPages) {
                    currentPage++;
                    filterRows();
                }
            });
            paginationControls.appendChild(nextBtn);
        }
    }

    function updateKpiCards() {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr[data-part]'));
        const total = rows.length;
        const headBadge = document.getElementById('headerCountBadge');
        const kpiTotEl = document.getElementById('kpiTotal');

        if (kpiTotEl) kpiTotEl.textContent = total;
        if (headBadge) headBadge.textContent = `${total} Parts`;
    }

    if (searchInput) searchInput.addEventListener('input', () => { currentPage = 1; filterRows(); });
    if (customerFilter) customerFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (statusFilter) statusFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (pageSizeSelect) pageSizeSelect.addEventListener('change', () => { currentPage = 1; filterRows(); });

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            if (customerFilter) customerFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (pageSizeSelect) pageSizeSelect.value = '10';
            currentPage = 1;
            filterRows();
        });
    }

    // Initialize initial pagination
    filterRows();
});

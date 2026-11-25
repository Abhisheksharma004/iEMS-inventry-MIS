/**
 * iEMS - Process Library Client Interactions
 * File: viros_js/viros_processes.js
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Elements Cache
    const drawerOverlay = document.getElementById('processDrawerOverlay');
    const openAddBtn = document.getElementById('openAddProcessBtn');
    const closeDrawerBtn = document.getElementById('closeDrawerBtn');
    const cancelDrawerBtn = document.getElementById('cancelDrawerBtn');
    const processForm = document.getElementById('processForm');
    const drawerTitle = document.getElementById('drawerTitle');

    // View Drawer
    const viewDrawerOverlay = document.getElementById('processViewDrawerOverlay');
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
    const importFileInput = document.getElementById('processImportFileInput');
    const importFileNameText = document.getElementById('importFileNameText');
    const importStatusBox = document.getElementById('importStatusBox');

    // Selection & Bulk Toolbar
    const selectAllCheckbox = document.getElementById('selectAllProcesses');
    const bulkBar = document.getElementById('bulkActionBar');
    const selectedCount = document.getElementById('selectedCount');
    const clearBulkBtn = document.getElementById('clearBulkBtn');
    const bulkMarkActiveBtn = document.getElementById('bulkMarkActiveBtn');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');

    // Filter Elements
    const searchInput = document.getElementById('prcSearchInput');
    const stageFilter = document.getElementById('stageFilter');
    const mandatoryFilter = document.getElementById('mandatoryFilter');
    const statusFilter = document.getElementById('statusFilter');
    const pageSizeSelect = document.getElementById('pageSizeSelect');
    const resetFiltersBtn = document.getElementById('resetFiltersBtn');
    const exportBtn = document.getElementById('exportBtn');

    // Table & Pagination
    const tableBody = document.getElementById('processesTableBody');
    const paginationInfo = document.getElementById('prcPaginationInfo');
    const paginationControls = document.getElementById('prcPaginationControls');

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

    // 2. Open / Close Drawer (Add / Edit)
    function openDrawer(mode = 'add', data = null) {
        if (!drawerOverlay) return;
        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const statusGroup = document.getElementById('prcStatusGroup');
        const codeInput = document.getElementById('prcCode');

        if (mode === 'edit' && data) {
            const code = data.process_code || '';
            if (drawerTitle) drawerTitle.textContent = 'Edit Process Stage (' + code + ')';
            if (statusGroup) statusGroup.style.display = 'block';
            if (codeInput) codeInput.readOnly = true;
            populateForm(data);
            if (window.VirosDropdown && processForm) window.VirosDropdown.sync(processForm);
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Process Stage';
            if (statusGroup) statusGroup.style.display = 'none';
            if (codeInput) codeInput.readOnly = false;
            if (processForm) {
                processForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(processForm);
            }

            // Next sequence based on existing count
            const seqInput = document.getElementById('prcSequence');
            const rowCount = tableBody ? tableBody.querySelectorAll('tr[data-process]').length : 0;
            if (seqInput) seqInput.value = rowCount + 1;

            fetchNextCode();
        }
    }

    function closeDrawer() {
        if (!drawerOverlay) return;
        drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function fetchNextCode() {
        const stageSelect = document.getElementById('prcStage');
        const stage = stageSelect ? encodeURIComponent(stageSelect.value) : 'MI';
        fetch(`viros_api/viros_processes.php?action=next_code&stage=${stage}`)
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const codeInput = document.getElementById('prcCode');
                    if (codeInput) codeInput.value = d.next_code;
                }
            })
            .catch(() => {});
    }

    // Update code prefix on stage change during 'add' mode
    const stageSelect = document.getElementById('prcStage');
    if (stageSelect) {
        stageSelect.addEventListener('change', function () {
            const codeInput = document.getElementById('prcCode');
            if (codeInput && !codeInput.readOnly) {
                fetchNextCode();
            }
        });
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

        setVal('prcCode', data.process_code);
        setVal('prcName', data.process_name);
        setVal('prcStage', data.stage);
        setVal('prcSequence', data.standard_sequence || 1);
        setCheck('prcMandatory', data.is_mandatory_default);
        setCheck('prcRequiresScan', data.requires_scan);
        setCheck('prcRequiresMachine', data.requires_machine);
        setVal('prcStatus', (data.status || 'active').toLowerCase());
        setVal('prcDesc', data.description || '');
    }

    if (openAddBtn) openAddBtn.addEventListener('click', () => openDrawer('add'));
    if (closeDrawerBtn) closeDrawerBtn.addEventListener('click', closeDrawer);
    if (cancelDrawerBtn) cancelDrawerBtn.addEventListener('click', closeDrawer);

    if (drawerOverlay) {
        drawerOverlay.addEventListener('click', function (e) {
            if (e.target === drawerOverlay) closeDrawer();
        });
    }

    // 3. View Drawer
    function openViewDrawer(data) {
        if (!viewDrawerOverlay || !data) return;
        currentItemForView = data;

        const viewDrawerTitle = document.getElementById('viewDrawerTitle');
        if (viewDrawerTitle) viewDrawerTitle.textContent = data.process_name || 'Process Details';

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val || '-';
        };

        setTxt('prevCode', data.process_code);
        setTxt('prevName', data.process_name);
        setTxt('prevStage', data.stage);
        setTxt('prevSequence', '#' + (data.standard_sequence || '1'));
        setTxt('prevMandatory', (data.is_mandatory_default == 1 || data.is_mandatory_default === true) ? 'Mandatory Step (Cannot Skip in MES)' : 'Optional Stage');
        setTxt('prevScan', (data.requires_scan == 1 || data.requires_scan === true) ? 'Scan Required (CipherLab / 2D Barcode)' : 'Manual Check');
        setTxt('prevMachine', (data.requires_machine == 1 || data.requires_machine === true) ? 'Yes (Machine Integrated)' : 'Manual Bench Station');
        setTxt('prevDesc', data.description || 'Standard PCB assembly process stage.');

        const statusEl = document.getElementById('prevStatus');
        if (statusEl) {
            const st = (data.status || 'active').toLowerCase();
            const badgeCls = st === 'active' ? 'badge-active' : 'badge-inactive';
            const label = st.charAt(0).toUpperCase() + st.slice(1);
            statusEl.innerHTML = `<span class="cust-badge ${badgeCls}"><span class="cust-badge-dot"></span> ${label}</span>`;
        }

        viewDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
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
                setTimeout(() => openDrawer('edit', currentItemForView), 150);
            }
        });
    }

    // 4. Form Submit Handler (Save to MSSQL via API)
    if (processForm) {
        processForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const nameInput = document.getElementById('prcName');
            if (!nameInput || !nameInput.value.trim()) {
                toast('Process Name is required.', 'error');
                nameInput?.focus();
                return;
            }

            const saveBtn = processForm.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(processForm);

            fetch('viros_api/viros_processes.php?action=save', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status) {
                    toast(data.message || 'Process saved successfully!', 'success');
                    closeDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(data.message || 'Error saving process.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                toast('Network or server error while saving.', 'error');
            })
            .finally(() => {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = 'Save Process Stage';
                }
            });
        });
    }

    // 5. Table Row Actions (View, Edit, Delete)
    if (tableBody) {
        tableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr) return;

            let rowData = null;
            if (tr.dataset.process) {
                try {
                    rowData = JSON.parse(tr.dataset.process);
                } catch (err) {
                    console.error('Failed to parse row data', err);
                }
            }

            // View Click
            if (e.target.closest('.btn-view-prc') || e.target.closest('.prc-item-name')) {
                e.preventDefault();
                if (rowData) openViewDrawer(rowData);
                return;
            }

            // Edit Click
            if (e.target.closest('.btn-edit-prc')) {
                e.preventDefault();
                if (rowData) openDrawer('edit', rowData);
                return;
            }

            // Delete Click
            if (e.target.closest('.btn-delete-prc')) {
                e.preventDefault();
                if (!rowData) return;
                const code = rowData.process_code;
                const name = rowData.process_name;

                if (confirm(`Are you sure you want to delete process stage "${name}" (${code})?\nThis action cannot be undone.`)) {
                    const fd = new FormData();
                    fd.append('process_code', code);

                    fetch('viros_api/viros_processes.php?action=delete', {
                        method: 'POST',
                        body: fd
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status) {
                            toast(res.message || 'Process deleted.', 'success');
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

    // 6. Selection & Bulk Operations
    function getSelectedCheckboxes() {
        return tableBody ? tableBody.querySelectorAll('.prc-row-checkbox:checked') : [];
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
        return Array.from(tableBody.querySelectorAll('tr')).filter(tr => tr.style.display !== 'none').map(tr => tr.querySelector('.prc-row-checkbox')).filter(Boolean);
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
            if (e.target.classList.contains('prc-row-checkbox')) {
                updateBulkToolbar();
            }
        });
    }

    if (clearBulkBtn) {
        clearBulkBtn.addEventListener('click', function () {
            if (tableBody) {
                tableBody.querySelectorAll('.prc-row-checkbox').forEach(cb => cb.checked = false);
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
            const codes = Array.from(checked).map(c => c.value);

            const fd = new FormData();
            fd.append('codes', JSON.stringify(codes));
            fd.append('status', 'active');

            fetch('viros_api/viros_processes.php?action=bulk_status', {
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
            const codes = Array.from(checked).map(c => c.value);

            if (confirm(`Are you sure you want to permanently delete ${codes.length} selected process stages?`)) {
                const fd = new FormData();
                fd.append('codes', JSON.stringify(codes));

                fetch('viros_api/viros_processes.php?action=bulk_delete', {
                    method: 'POST',
                    body: fd
                })
                .then(r => r.json())
                .then(d => {
                    if (d.status) {
                        toast(d.message || 'Processes deleted.', 'success');
                        setTimeout(() => location.reload(), 500);
                    } else {
                        toast(d.message || 'Bulk delete failed.', 'error');
                    }
                })
                .catch(() => toast('Server error.', 'error'));
            }
        });
    }

    // 7. CSV Export Handler
    if (exportBtn) {
        exportBtn.addEventListener('click', function () {
            exportTableToCsv();
        });
    }

    function exportTableToCsv(filterCodes = null) {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr[data-process]'));
        const exportData = [];

        // Headers
        exportData.push(['Process Code', 'Process Name', 'Stage', 'Standard Sequence', 'Is Mandatory', 'Requires Machine', 'Requires Scan', 'Status', 'Description']);

        rows.forEach(tr => {
            if (!tr.dataset.process) return;
            try {
                const d = JSON.parse(tr.dataset.process);
                if (filterCodes && !filterCodes.has(d.process_code)) return;

                exportData.push([
                    d.process_code || '',
                    d.process_name || '',
                    d.stage || '',
                    d.standard_sequence || '1',
                    d.is_mandatory_default ? 'Yes' : 'No',
                    d.requires_machine ? 'Yes' : 'No',
                    d.requires_scan ? 'Yes' : 'No',
                    d.status || '',
                    (d.description || '').replace(/(\r\n|\n|\r)/gm, ' ')
                ]);
            } catch (err) {}
        });

        const csvContent = '\uFEFF' + exportData.map(e => e.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', `process_library_export_${new Date().toISOString().slice(0, 10)}.csv`);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    // 8. Import Modal & File Upload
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

            fetch('viros_api/viros_processes.php?action=import', {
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
                        importStatusBox.innerHTML = `<strong>Import Successful!</strong><br>${res.imported} new processes inserted, ${res.updated} existing updated.`;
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

    // 9. Live Search & Filtering + Pagination
    function filterRows() {
        if (!tableBody) return;
        const query = (searchInput?.value || '').trim().toLowerCase();
        const stage = (stageFilter?.value || '').trim().toLowerCase();
        const mand = (mandatoryFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(tableBody.querySelectorAll('tr[data-process]'));
        let matchedRows = [];

        rows.forEach(tr => {
            const rowStage = (tr.dataset.stage || '').toLowerCase();
            const rowMand = (tr.dataset.mandatory || '').toLowerCase();
            const rowStatus = (tr.dataset.status || '').toLowerCase();
            const textContent = tr.textContent.toLowerCase();

            let match = true;
            if (query && !textContent.includes(query)) match = false;
            if (stage && rowStage !== stage) match = false;
            if (mand && rowMand !== mand) match = false;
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
        const pageSizeVal = pageSizeSelect ? pageSizeSelect.value : '15';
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

        // Update pagination info
        if (paginationInfo) {
            if (total === 0) {
                paginationInfo.textContent = 'Showing 0 to 0 of 0 entries';
            } else {
                const showStart = startIdx + 1;
                const showEnd = Math.min(endIdx, total);
                paginationInfo.textContent = `Showing ${showStart} to ${showEnd} of ${total} entries`;
            }
        }

        // Render pagination controls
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
        const rows = Array.from(tableBody.querySelectorAll('tr[data-process]'));
        const total = rows.length;
        const headBadge = document.getElementById('headerCountBadge');
        const kpiTotEl = document.getElementById('kpiTotal');

        if (kpiTotEl) kpiTotEl.textContent = total;
        if (headBadge) headBadge.textContent = `${total} Stages`;
    }

    if (searchInput) searchInput.addEventListener('input', () => { currentPage = 1; filterRows(); });
    if (stageFilter) stageFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (mandatoryFilter) mandatoryFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (statusFilter) statusFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (pageSizeSelect) pageSizeSelect.addEventListener('change', () => { currentPage = 1; filterRows(); });

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            if (stageFilter) stageFilter.value = '';
            if (mandatoryFilter) mandatoryFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (pageSizeSelect) pageSizeSelect.value = '15';
            currentPage = 1;
            filterRows();
        });
    }

    // Initialize initial pagination
    filterRows();
});

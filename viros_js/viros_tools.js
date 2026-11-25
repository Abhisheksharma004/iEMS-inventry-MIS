/**
 * iEMS - Tools, Jigs & Stencils Master Client Interactions
 * File: viros_js/viros_tools.js
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Elements Cache
    const drawerOverlay = document.getElementById('toolDrawerOverlay');
    const openAddBtn = document.getElementById('openAddToolBtn');
    const closeDrawerBtn = document.getElementById('closeDrawerBtn');
    const cancelDrawerBtn = document.getElementById('cancelDrawerBtn');
    const toolForm = document.getElementById('toolForm');
    const drawerTitle = document.getElementById('drawerTitle');

    // View Drawer
    const viewDrawerOverlay = document.getElementById('toolViewDrawerOverlay');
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
    const importFileInput = document.getElementById('toolImportFileInput');
    const importFileNameText = document.getElementById('importFileNameText');
    const importStatusBox = document.getElementById('importStatusBox');

    // Selection & Bulk Toolbar
    const selectAllCheckbox = document.getElementById('selectAllTools');
    const bulkBar = document.getElementById('bulkActionBar');
    const selectedCount = document.getElementById('selectedCount');
    const clearBulkBtn = document.getElementById('clearBulkBtn');
    const bulkMarkActiveBtn = document.getElementById('bulkMarkActiveBtn');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');

    // Filter Elements
    const searchInput = document.getElementById('toolSearchInput');
    const typeFilter = document.getElementById('toolTypeFilter');
    const ownershipFilter = document.getElementById('toolOwnershipFilter');
    const customerFilter = document.getElementById('toolCustomerFilter');
    const pageSizeSelect = document.getElementById('pageSizeSelect');
    const resetFiltersBtn = document.getElementById('resetFiltersBtn');
    const exportBtn = document.getElementById('exportBtn');

    // Table & Pagination
    const tableBody = document.getElementById('toolsTableBody');
    const paginationInfo = document.getElementById('toolPaginationInfo');
    const paginationControls = document.getElementById('toolPaginationControls');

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

        const statusGroup = document.getElementById('toolStatusGroup');
        const codeInput = document.getElementById('toolCode');

        if (mode === 'edit' && data) {
            const code = data.tool_code || '';
            if (drawerTitle) drawerTitle.textContent = 'Edit Tool Asset (' + code + ')';
            if (statusGroup) statusGroup.style.display = 'block';
            if (codeInput) codeInput.readOnly = true;
            populateForm(data);
            if (window.VirosDropdown && toolForm) window.VirosDropdown.sync(toolForm);
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Tool / Fixture Asset';
            if (statusGroup) statusGroup.style.display = 'none';
            if (codeInput) codeInput.readOnly = false;
            if (toolForm) {
                toolForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(toolForm);
            }

            fetchNextCode();
        }
    }

    function closeDrawer() {
        if (!drawerOverlay) return;
        drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function fetchNextCode() {
        const typeSelect = document.getElementById('toolType');
        const type = typeSelect ? encodeURIComponent(typeSelect.value) : 'SMT Stencil';
        fetch(`viros_api/viros_tools.php?action=next_code&tool_type=${type}`)
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const codeInput = document.getElementById('toolCode');
                    if (codeInput) codeInput.value = d.next_code;
                }
            })
            .catch(() => {});
    }

    const toolTypeSelect = document.getElementById('toolType');
    if (toolTypeSelect) {
        toolTypeSelect.addEventListener('change', function () {
            const codeInput = document.getElementById('toolCode');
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

        setVal('toolCode', data.tool_code);
        setVal('toolName', data.tool_name);
        setVal('toolType', data.tool_type);
        setVal('toolCustomerCode', data.customer_code || 'ALL');
        setVal('toolPartNumber', data.part_number || '');
        setVal('toolRackLocation', data.rack_location || 'Tool Cabinet A-1');
        setVal('toolOwnership', data.ownership || 'Customer Owned');
        setVal('toolStrokeCount', data.stroke_count || 0);
        setVal('toolMaxCycles', data.max_cycles || 50000);
        setVal('toolMaintCycles', data.maintenance_due_cycles || 10000);
        setVal('toolStatus', (data.status || 'active').toLowerCase());
        setVal('toolRemarks', data.remarks || '');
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
        if (viewDrawerTitle) viewDrawerTitle.textContent = data.tool_name || 'Tool Asset Details';

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val || '-';
        };

        setTxt('prevCode', data.tool_code);
        setTxt('prevName', data.tool_name);
        setTxt('prevType', data.tool_type);
        setTxt('prevPart', data.part_number || 'General / Multi-Part');
        setTxt('prevOwnership', `${data.ownership} (${data.customer_code === 'ALL' ? 'Company Owned' : (data.customer_display || data.customer_code)})`);
        setTxt('prevRack', data.rack_location);
        setTxt('prevStrokes', (parseInt(data.stroke_count || 0, 10)).toLocaleString() + ' Cycles');
        setTxt('prevMaxCycles', (parseInt(data.max_cycles || 50000, 10)).toLocaleString() + ' Cycles Rating');
        setTxt('prevMaint', 'Maintenance / Calibration every ' + (parseInt(data.maintenance_due_cycles || 10000, 10)).toLocaleString() + ' cycles');
        setTxt('prevRemarks', data.remarks || 'Standard PCB assembly fixture.');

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
    if (toolForm) {
        toolForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const nameInput = document.getElementById('toolName');
            if (!nameInput || !nameInput.value.trim()) {
                toast('Tool / Fixture Name is required.', 'error');
                nameInput?.focus();
                return;
            }

            const saveBtn = toolForm.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(toolForm);

            fetch('viros_api/viros_tools.php?action=save', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status) {
                    toast(data.message || 'Tool asset saved successfully!', 'success');
                    closeDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(data.message || 'Error saving tool asset.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                toast('Network or server error while saving.', 'error');
            })
            .finally(() => {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = 'Save Tool Asset';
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
            if (tr.dataset.tool) {
                try {
                    rowData = JSON.parse(tr.dataset.tool);
                } catch (err) {
                    console.error('Failed to parse row data', err);
                }
            }

            // View Click
            if (e.target.closest('.btn-view-tool') || e.target.closest('.tool-item-code')) {
                e.preventDefault();
                if (rowData) openViewDrawer(rowData);
                return;
            }

            // Edit Click
            if (e.target.closest('.btn-edit-tool')) {
                e.preventDefault();
                if (rowData) openDrawer('edit', rowData);
                return;
            }

            // Delete Click
            if (e.target.closest('.btn-delete-tool')) {
                e.preventDefault();
                if (!rowData) return;
                const code = rowData.tool_code;
                const name = rowData.tool_name;

                if (confirm(`Are you sure you want to delete Tool / Fixture "${name}" (${code})?\nThis action cannot be undone.`)) {
                    const fd = new FormData();
                    fd.append('tool_code', code);

                    fetch('viros_api/viros_tools.php?action=delete', {
                        method: 'POST',
                        body: fd
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status) {
                            toast(res.message || 'Tool deleted.', 'success');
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
        return tableBody ? tableBody.querySelectorAll('.tool-row-checkbox:checked') : [];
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
        return Array.from(tableBody.querySelectorAll('tr')).filter(tr => tr.style.display !== 'none').map(tr => tr.querySelector('.tool-row-checkbox')).filter(Boolean);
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
            if (e.target.classList.contains('tool-row-checkbox')) {
                updateBulkToolbar();
            }
        });
    }

    if (clearBulkBtn) {
        clearBulkBtn.addEventListener('click', function () {
            if (tableBody) {
                tableBody.querySelectorAll('.tool-row-checkbox').forEach(cb => cb.checked = false);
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

            fetch('viros_api/viros_tools.php?action=bulk_status', {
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

            if (confirm(`Are you sure you want to permanently delete ${codes.length} selected Tool / Fixture assets?`)) {
                const fd = new FormData();
                fd.append('codes', JSON.stringify(codes));

                fetch('viros_api/viros_tools.php?action=bulk_delete', {
                    method: 'POST',
                    body: fd
                })
                .then(r => r.json())
                .then(d => {
                    if (d.status) {
                        toast(d.message || 'Tools deleted.', 'success');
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

    function exportTableToCsv() {
        if (!tableBody) return;
        const rows = Array.from(tableBody.querySelectorAll('tr[data-tool]'));
        const exportData = [];

        // Headers
        exportData.push(['Tool Code', 'Tool Name', 'Tool Type', 'Customer Ownership', 'Part Number', 'Rack Location', 'Stroke Count', 'Max Cycles', 'Ownership', 'Status']);

        rows.forEach(tr => {
            if (!tr.dataset.tool) return;
            try {
                const d = JSON.parse(tr.dataset.tool);
                exportData.push([
                    d.tool_code || '',
                    d.tool_name || '',
                    d.tool_type || '',
                    d.customer_code === 'ALL' ? 'Company Owned' : (d.customer_display || d.customer_code),
                    d.part_number || '',
                    d.rack_location || '',
                    d.stroke_count || '0',
                    d.max_cycles || '50000',
                    d.ownership || '',
                    d.status || ''
                ]);
            } catch (err) {}
        });

        const csvContent = '\uFEFF' + exportData.map(e => e.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', `tools_jigs_export_${new Date().toISOString().slice(0, 10)}.csv`);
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

            fetch('viros_api/viros_tools.php?action=import', {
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
                        importStatusBox.innerHTML = `<strong>Import Successful!</strong><br>${res.imported} new tools inserted, ${res.updated} existing updated.`;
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
        const type  = (typeFilter?.value || '').trim().toLowerCase();
        const owner = (ownershipFilter?.value || '').trim().toLowerCase();
        const cust  = (customerFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(tableBody.querySelectorAll('tr[data-tool]'));
        let matchedRows = [];

        rows.forEach(tr => {
            const rowType   = (tr.dataset.type || '').toLowerCase();
            const rowOwner  = (tr.dataset.owner || '').toLowerCase();
            const rowCust   = (tr.dataset.customer || '').toLowerCase();
            const textContent = tr.textContent.toLowerCase();

            let match = true;
            if (query && !textContent.includes(query)) match = false;
            if (type && !rowType.includes(type)) match = false;
            if (owner && !rowOwner.includes(owner)) match = false;
            if (cust && rowCust !== cust) match = false;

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
                paginationInfo.textContent = 'Showing 0 to 0 of 0 tools';
            } else {
                const showStart = startIdx + 1;
                const showEnd = Math.min(endIdx, total);
                paginationInfo.textContent = `Showing ${showStart} to ${showEnd} of ${total} tools`;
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
        const rows = Array.from(tableBody.querySelectorAll('tr[data-tool]'));
        const total = rows.length;
        const headBadge = document.getElementById('headerCountBadge');
        const kpiTotEl = document.getElementById('kpiTotal');

        if (kpiTotEl) kpiTotEl.textContent = total;
        if (headBadge) headBadge.textContent = `${total} Assets`;
    }

    if (searchInput) searchInput.addEventListener('input', () => { currentPage = 1; filterRows(); });
    if (typeFilter) typeFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (ownershipFilter) ownershipFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (customerFilter) customerFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (pageSizeSelect) pageSizeSelect.addEventListener('change', () => { currentPage = 1; filterRows(); });

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            if (typeFilter) typeFilter.value = '';
            if (ownershipFilter) ownershipFilter.value = '';
            if (customerFilter) customerFilter.value = '';
            if (pageSizeSelect) pageSizeSelect.value = '10';
            currentPage = 1;
            filterRows();
        });
    }

    // Initialize initial pagination
    filterRows();
});

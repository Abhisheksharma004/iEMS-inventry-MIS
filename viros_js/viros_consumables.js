/**
 * iEMS - Consumables & Chemicals Client Interactions
 * File: viros_js/viros_consumables.js
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Elements Cache
    const drawerOverlay = document.getElementById('consumableDrawerOverlay');
    const openAddBtn = document.getElementById('openAddConsumableBtn');
    const closeDrawerBtn = document.getElementById('closeDrawerBtn');
    const cancelDrawerBtn = document.getElementById('cancelDrawerBtn');
    const consumableForm = document.getElementById('consumableForm');
    const drawerTitle = document.getElementById('drawerTitle');

    // View Drawer
    const viewDrawerOverlay = document.getElementById('consumableViewDrawerOverlay');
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
    const importFileInput = document.getElementById('consumableImportFileInput');
    const importFileNameText = document.getElementById('importFileNameText');
    const importStatusBox = document.getElementById('importStatusBox');

    // Selection & Bulk Toolbar
    const selectAllCheckbox = document.getElementById('selectAllConsumables');
    const bulkBar = document.getElementById('bulkActionBar');
    const selectedCount = document.getElementById('selectedCount');
    const clearBulkBtn = document.getElementById('clearBulkBtn');
    const bulkMarkActiveBtn = document.getElementById('bulkMarkActiveBtn');
    const bulkExportBtn = document.getElementById('bulkExportBtn');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');

    // Filter Elements
    const searchInput = document.getElementById('cnsSearchInput');
    const categoryFilter = document.getElementById('categoryFilter');
    const uomFilter = document.getElementById('uomFilter');
    const statusFilter = document.getElementById('statusFilter');
    const pageSizeSelect = document.getElementById('pageSizeSelect');
    const resetFiltersBtn = document.getElementById('resetFiltersBtn');
    const exportBtn = document.getElementById('exportBtn');

    // Table & Pagination
    const tableBody = document.getElementById('consumablesTableBody');
    const paginationInfo = document.getElementById('cnsPaginationInfo');
    const paginationControls = document.getElementById('cnsPaginationControls');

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

        const statusGroup = document.getElementById('cnsStatusGroup');
        const codeInput = document.getElementById('cnsCode');
        const idInput = document.getElementById('cnsId');

        if (mode === 'edit' && data) {
            const code = data.consumable_code || '';
            if (drawerTitle) drawerTitle.textContent = 'Edit Consumable (' + code + ')';
            if (statusGroup) statusGroup.style.display = 'block';
            if (codeInput) {
                codeInput.readOnly = false;
                codeInput.dataset.manual = '1';
            }
            if (idInput) idInput.value = data.id || '';
            populateForm(data);
            if (window.VirosDropdown && consumableForm) window.VirosDropdown.sync(consumableForm);
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Consumable / Components';
            if (statusGroup) statusGroup.style.display = 'none';
            if (codeInput) {
                codeInput.readOnly = false;
                delete codeInput.dataset.manual;
            }
            if (idInput) idInput.value = '';
            if (consumableForm) {
                consumableForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(consumableForm);
            }

            // Fetch dynamic next code
            fetchNextCode();
        }
    }

    function closeDrawer() {
        if (!drawerOverlay) return;
        drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    function fetchNextCode() {
        const catSelect = document.getElementById('cnsCategory');
        const cat = catSelect ? encodeURIComponent(catSelect.value) : '';
        fetch(`viros_api/viros_consumables.php?action=next_code&category=${cat}`)
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const codeInput = document.getElementById('cnsCode');
                    if (codeInput) codeInput.value = d.next_code;
                }
            })
            .catch(() => { });
    }

    // Track manual edits to code input so category change doesn't overwrite user's custom code
    const codeInputEl = document.getElementById('cnsCode');
    if (codeInputEl) {
        codeInputEl.addEventListener('input', function () {
            if (this.value.trim() !== '') {
                this.dataset.manual = '1';
            } else {
                delete this.dataset.manual;
            }
        });
    }

    // Update code prefix on category change during 'add' mode (only if user hasn't entered a custom code)
    const catSelect = document.getElementById('cnsCategory');
    if (catSelect) {
        catSelect.addEventListener('change', function () {
            const codeInput = document.getElementById('cnsCode');
            const idInput = document.getElementById('cnsId');
            const isAddMode = !idInput || !idInput.value;
            if (codeInput && isAddMode && !codeInput.dataset.manual) {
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

        setVal('cnsCode', data.consumable_code);
        setVal('cnsName', data.consumable_name);
        setVal('cnsItemCategory', data.item_category || '');
        setVal('cnsCategory', data.category);
        setVal('cnsUom', data.uom);
        setVal('cnsMinLevel', data.min_reorder_level !== undefined && data.min_reorder_level !== null ? data.min_reorder_level : 0);
        const suppSelect = document.getElementById('cnsSupplier');
        const suppVal = (data.supplier || '').trim();
        if (suppSelect && suppVal && !Array.from(suppSelect.options).some(o => o.value === suppVal)) {
            const opt = document.createElement('option');
            opt.value = suppVal;
            opt.textContent = suppVal;
            suppSelect.appendChild(opt);
        }
        setVal('cnsSupplier', suppVal);
        setVal('cnsMakeModel', data.make_model || '');
        setVal('cnsMpn', data.mpn || '');
        setVal('cnsCustomerCode', data.customer_code || 'ALL');
        setVal('cnsStatus', (data.status || 'active').toLowerCase());
        setVal('cnsRemarks', data.remarks || '');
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
        if (viewDrawerTitle) viewDrawerTitle.textContent = data.consumable_name || 'Consumable Details';

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val || '-';
        };

        setTxt('prevCode', data.consumable_code);
        setTxt('prevName', data.consumable_name);
        setTxt('prevItemCategory', data.item_category || '-');
        setTxt('prevCategory', data.category);
        setTxt('prevUom', data.uom);
        setTxt('prevMinLevel', data.min_reorder_level !== undefined && data.min_reorder_level !== null ? data.min_reorder_level : '0');
        setTxt('prevSupplier', data.supplier || '-');
        setTxt('prevMakeModel', data.make_model || '-');
        setTxt('prevMpn', data.mpn || '-');
        setTxt('prevCustomer', data.customer_code === 'ALL' ? 'Company Owned / General' : (data.customer_display || data.customer_code));
        setTxt('prevSummary', data.remarks || 'Standard PCB assembly consumable verified for manufacturing usage.');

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
    if (consumableForm) {
        consumableForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const catInput = document.getElementById('cnsCategory');
            if (!catInput || !catInput.value.trim()) {
                toast('Please select a Category (Consumable or Component).', 'error');
                return;
            }

            const nameInput = document.getElementById('cnsName');
            if (!nameInput || !nameInput.value.trim()) {
                toast('Consumable / Chemical Name is required.', 'error');
                nameInput?.focus();
                return;
            }

            const saveBtn = consumableForm.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(consumableForm);

            fetch('viros_api/viros_consumables.php?action=save', {
                method: 'POST',
                body: formData
            })
                .then(res => res.json())
                .then(data => {
                    if (data.status) {
                        toast(data.message || 'Consumable saved successfully!', 'success');
                        closeDrawer();
                        setTimeout(() => location.reload(), 600);
                    } else {
                        toast(data.message || 'Error saving consumable.', 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    toast('Network or server error while saving.', 'error');
                })
                .finally(() => {
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.innerHTML = 'Save Consumable';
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
            if (tr.dataset.consumable) {
                try {
                    rowData = JSON.parse(tr.dataset.consumable);
                } catch (err) {
                    console.error('Failed to parse row data', err);
                }
            }

            // View Click
            if (e.target.closest('.btn-view-cns') || e.target.closest('.cns-item-name')) {
                e.preventDefault();
                if (rowData) openViewDrawer(rowData);
                return;
            }

            // Edit Click
            if (e.target.closest('.btn-edit-cns')) {
                e.preventDefault();
                if (rowData) openDrawer('edit', rowData);
                return;
            }

            // Delete Click
            if (e.target.closest('.btn-delete-cns')) {
                e.preventDefault();
                if (!rowData) return;
                const code = rowData.consumable_code;
                const name = rowData.consumable_name;

                if (confirm(`Are you sure you want to delete consumable "${name}" (${code})?\nThis action cannot be undone.`)) {
                    const fd = new FormData();
                    fd.append('consumable_code', code);

                    fetch('viros_api/viros_consumables.php?action=delete', {
                        method: 'POST',
                        body: fd
                    })
                        .then(r => r.json())
                        .then(res => {
                            if (res.status) {
                                toast(res.message || 'Consumable deleted.', 'success');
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
        return tableBody ? tableBody.querySelectorAll('.cns-row-checkbox:checked') : [];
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
        return Array.from(tableBody.querySelectorAll('tr')).filter(tr => tr.style.display !== 'none').map(tr => tr.querySelector('.cns-row-checkbox')).filter(Boolean);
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
            if (e.target.classList.contains('cns-row-checkbox')) {
                updateBulkToolbar();
            }
        });
    }

    if (clearBulkBtn) {
        clearBulkBtn.addEventListener('click', function () {
            if (tableBody) {
                tableBody.querySelectorAll('.cns-row-checkbox').forEach(cb => cb.checked = false);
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

            fetch('viros_api/viros_consumables.php?action=bulk_status', {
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

            if (confirm(`Are you sure you want to permanently delete ${codes.length} selected consumables?`)) {
                const fd = new FormData();
                fd.append('codes', JSON.stringify(codes));

                fetch('viros_api/viros_consumables.php?action=bulk_delete', {
                    method: 'POST',
                    body: fd
                })
                    .then(r => r.json())
                    .then(d => {
                        if (d.status) {
                            toast(d.message || 'Consumables deleted.', 'success');
                            setTimeout(() => location.reload(), 500);
                        } else {
                            toast(d.message || 'Bulk delete failed.', 'error');
                        }
                    })
                    .catch(() => toast('Server error.', 'error'));
            }
        });
    }

    // Bulk Export
    if (bulkExportBtn) {
        bulkExportBtn.addEventListener('click', function () {
            const checked = getSelectedCheckboxes();
            if (!checked.length) return;
            const selectedCodes = new Set(Array.from(checked).map(c => c.value));
            exportTableToCsv(selectedCodes);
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
        const rows = Array.from(tableBody.querySelectorAll('tr[data-consumable]'));
        const exportData = [];

        // Headers
        exportData.push(['Item ID', 'Item Name', 'Item Category', 'Category', 'UOM', 'Min Level (reorder point)', 'Supplier', 'Make/Model', 'MPN', 'Customer Ownership', 'Status', 'Description']);

        rows.forEach(tr => {
            if (!tr.dataset.consumable) return;
            try {
                const d = JSON.parse(tr.dataset.consumable);
                if (filterCodes && !filterCodes.has(d.consumable_code)) return;

                exportData.push([
                    d.consumable_code || '',
                    d.consumable_name || '',
                    d.item_category || '',
                    d.category || '',
                    d.uom || '',
                    d.min_reorder_level ?? 0,
                    d.supplier || '',
                    d.make_model || '',
                    d.mpn || '',
                    d.customer_code === 'ALL' ? 'Company Owned' : (d.customer_display || d.customer_code),
                    d.status || '',
                    (d.remarks || '').replace(/(\r\n|\n|\r)/gm, ' ')
                ]);
            } catch (err) { }
        });

        const csvContent = '\uFEFF' + exportData.map(e => e.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', `consumables_export_${new Date().toISOString().slice(0, 10)}.csv`);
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

            fetch('viros_api/viros_consumables.php?action=import', {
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
                            importStatusBox.innerHTML = `<strong>Import Successful!</strong><br>${res.inserted ?? res.imported ?? 0} new items inserted, ${res.updated ?? 0} existing updated.`;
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
        const cat = (categoryFilter?.value || '').trim().toLowerCase();
        const uom = (uomFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(tableBody.querySelectorAll('tr[data-consumable]'));
        let matchedRows = [];

        rows.forEach(tr => {
            const rowCat = (tr.dataset.category || '').toLowerCase();
            const rowUom = (tr.dataset.uom || '').toLowerCase();
            const rowStatus = (tr.dataset.status || '').toLowerCase();
            const textContent = tr.textContent.toLowerCase();

            let match = true;
            if (query && !textContent.includes(query)) match = false;
            if (cat && !rowCat.includes(cat)) match = false;
            if (uom && !rowUom.includes(uom)) match = false;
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
        const rows = Array.from(tableBody.querySelectorAll('tr[data-consumable]'));
        const total = rows.length;
        let active = 0;
        rows.forEach(tr => {
            if ((tr.dataset.status || '').toLowerCase() === 'active') active++;
        });

        const kpiTotEl = document.getElementById('kpiTotal');
        const kpiActEl = document.getElementById('kpiActive');
        const kpiPctEl = document.getElementById('kpiActivePct');
        const headBadge = document.getElementById('headerCountBadge');

        if (kpiTotEl) kpiTotEl.textContent = total;
        if (kpiActEl) kpiActEl.textContent = active;
        if (kpiPctEl) {
            const pct = total > 0 ? Math.round((active / total) * 100) : 0;
            kpiPctEl.textContent = `${pct}% Active`;
        }
        if (headBadge) headBadge.textContent = `${total} Items`;
    }

    if (searchInput) searchInput.addEventListener('input', () => { currentPage = 1; filterRows(); });
    if (categoryFilter) categoryFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (uomFilter) uomFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (statusFilter) statusFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (pageSizeSelect) pageSizeSelect.addEventListener('change', () => { currentPage = 1; filterRows(); });

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            if (categoryFilter) categoryFilter.value = '';
            if (uomFilter) uomFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (pageSizeSelect) pageSizeSelect.value = '10';
            currentPage = 1;
            filterRows();
        });
    }

    // Initialize initial pagination
    filterRows();
});

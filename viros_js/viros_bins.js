/**
 * iEMS - BIN Master Client Interactions
 * File: viros_js/viros_bins.js
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Elements Cache
    const drawerOverlay = document.getElementById('binDrawerOverlay');
    const openAddBtn = document.getElementById('openAddBinBtn');
    const closeDrawerBtn = document.getElementById('closeDrawerBtn');
    const cancelDrawerBtn = document.getElementById('cancelDrawerBtn');
    const binForm = document.getElementById('binForm');
    const drawerTitle = document.getElementById('drawerTitle');

    // View Drawer
    const viewDrawerOverlay = document.getElementById('binViewDrawerOverlay');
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
    const importFileInput = document.getElementById('binImportFileInput');
    const importFileNameText = document.getElementById('importFileNameText');
    const importStatusBox = document.getElementById('importStatusBox');

    // Selection & Bulk Toolbar
    const selectAllCheckbox = document.getElementById('selectAllBins');
    const bulkBar = document.getElementById('bulkActionBar');
    const selectedCount = document.getElementById('selectedCount');
    const clearBulkBtn = document.getElementById('clearBulkBtn');
    const bulkMarkActiveBtn = document.getElementById('bulkMarkActiveBtn');
    const bulkPrintQrBtn = document.getElementById('bulkPrintQrBtn');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function printBinQrLabels(binsList) {
        if (!binsList || !binsList.length) return;
        const w = window.open('', '_blank', 'width=900,height=700');
        if (!w) {
            toast('Please allow popups to print BIN QR labels.', 'error');
            return;
        }
        const cardsHtml = binsList.map(b => {
            const qrSvg = typeof window.virosRenderQrSvg === 'function'
                ? window.virosRenderQrSvg(b.bin_code || '', 76)
                : '';
            const owner = b.customer_code === 'ALL' ? 'Company Owned' : (b.customer_display || b.customer_code || '-');
            return `
                <div class="lbl-card">
                    <div class="lbl-qr">${qrSvg}</div>
                    <div class="lbl-info">
                        <div class="row"><strong>BIN:</strong> ${escHtml(b.bin_code)}</div>
                        <div class="row"><strong>Name:</strong> ${escHtml(b.bin_name || '')}</div>
                        <div class="row"><strong>Store:</strong> ${escHtml(b.store_type || 'FG Store')} &bull; ${escHtml(b.bin_type || '')}</div>
                        <div class="row"><strong>Project:</strong> ${escHtml(owner)} (${escHtml(b.capacity_pcs || 0)} Pcs)</div>
                    </div>
                </div>
            `;
        }).join('');

        w.document.write(`<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>BIN QR Labels (${binsList.length})</title>
<style>
    @page { size: 75mm 38mm; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
    .lbl-card {
        width: 75mm;
        height: 38mm;
        padding: 2.5mm 3mm;
        display: flex;
        align-items: center;
        gap: 2.5mm;
        border: 1px solid #cbd5e1;
        page-break-after: always;
        break-after: page;
    }
    .lbl-card:last-child { page-break-after: auto; break-after: auto; }
    .lbl-qr { flex: 0 0 auto; display: flex; align-items: center; justify-content: center; }
    .lbl-info { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: center; gap: 1.4mm; }
    .row { font-size: 7.5pt; line-height: 1.25; font-weight: 700; word-break: break-word; }
    @media print {
        .lbl-card { border: none; }
    }
</style>
</head>
<body>
    ${cardsHtml}
    <script>window.onload = function () { window.print(); };<\/script>
</body>
</html>`);
        w.document.close();
    }

    // Filter Elements
    const searchInput = document.getElementById('binSearchInput');
    const typeFilter = document.getElementById('binTypeFilter');
    const storeFilter = document.getElementById('binStoreFilter');
    const statusFilter = document.getElementById('binStatusFilter');
    const customerFilter = document.getElementById('binCustomerFilter');
    const pageSizeSelect = document.getElementById('pageSizeSelect');
    const resetFiltersBtn = document.getElementById('resetFiltersBtn');
    const exportBtn = document.getElementById('exportBtn');

    // Table & Pagination
    const tableBody = document.getElementById('binsTableBody');
    const paginationInfo = document.getElementById('binPaginationInfo');
    const paginationControls = document.getElementById('binPaginationControls');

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

        const statusGroup = document.getElementById('binStatusGroup');
        const codeInput = document.getElementById('binCode');

        if (mode === 'edit' && data) {
            const code = data.bin_code || '';
            if (drawerTitle) drawerTitle.textContent = 'Edit BIN Asset (' + code + ')';
            if (statusGroup) statusGroup.style.display = 'block';
            if (codeInput) codeInput.readOnly = true;
            populateForm(data);
            if (window.VirosDropdown && binForm) window.VirosDropdown.sync(binForm);
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New BIN Asset';
            if (statusGroup) statusGroup.style.display = 'none';
            if (codeInput) codeInput.readOnly = false;
            if (binForm) {
                binForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(binForm);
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
        const typeSelect = document.getElementById('binType');
        const type = typeSelect ? encodeURIComponent(typeSelect.value) : 'Own BIN';
        fetch(`viros_api/viros_bins.php?action=next_code&bin_type=${type}`)
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const codeInput = document.getElementById('binCode');
                    const qrInput = document.getElementById('binQrVal');
                    if (codeInput) codeInput.value = d.next_code;
                    if (qrInput) qrInput.value = 'QR-' + d.next_code;
                }
            })
            .catch(() => {});
    }

    const binTypeSelect = document.getElementById('binType');
    if (binTypeSelect) {
        binTypeSelect.addEventListener('change', function () {
            const codeInput = document.getElementById('binCode');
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

        setVal('binCode', data.bin_code);
        setVal('binName', data.bin_name);
        setVal('binType', data.bin_type);
        setVal('binStoreType', data.store_type || 'FG Store');
        setVal('binCustomerCode', data.customer_code || 'ALL');
        setVal('binCapacity', data.capacity_pcs || 50);
        setVal('binCurrentStatus', data.current_status || 'Available');
        setVal('binCurrentLocation', data.current_location || 'FG Store Bay 1');
        setVal('binStatus', (data.status || 'active').toLowerCase());
        setVal('binRemarks', data.remarks || '');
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
        if (viewDrawerTitle) viewDrawerTitle.textContent = data.bin_name || 'BIN Asset Details';

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val || '-';
        };

        setTxt('prevCode', data.bin_code);
        setTxt('prevName', data.bin_name);
        setTxt('prevType', data.bin_type);
        setTxt('prevStoreType', data.store_type || 'FG Store');
        setTxt('prevCapacity', (data.capacity_pcs || '50') + ' Pcs');
        setTxt('prevLocation', data.current_location + (data.current_part_number ? ` (Loaded: ${data.current_part_number} - ${data.current_qty} pcs)` : ''));
        setTxt('prevOwnership', data.customer_code === 'ALL' ? 'Company Owned / General' : (data.customer_display || data.customer_code));
        setTxt('prevQrVal', data.bin_code);
        setTxt('prevRemarks', data.remarks || 'Standard PCB plant container.');

        const opStateEl = document.getElementById('prevOperationalState');
        if (opStateEl) {
            const cst = data.current_status || 'Available';
            let bg = '#f0fdf4', col = '#166534';
            if (cst === 'Occupied') { bg = '#eff6ff'; col = '#1e40af'; }
            else if (cst === 'In-Transit' || cst === 'Customer Premises') { bg = '#fffbeb'; col = '#b45309'; }
            opStateEl.innerHTML = `<span class="cust-badge" style="background: ${bg}; color: ${col}; font-size: 10px; padding: 2px 7px;">${cst}</span>`;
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
    if (binForm) {
        binForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const nameInput = document.getElementById('binName');
            if (!nameInput || !nameInput.value.trim()) {
                toast('BIN Name / Description is required.', 'error');
                nameInput?.focus();
                return;
            }

            const saveBtn = binForm.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(binForm);

            fetch('viros_api/viros_bins.php?action=save', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status) {
                    toast(data.message || 'BIN asset saved successfully!', 'success');
                    closeDrawer();
                    setTimeout(() => location.reload(), 600);
                } else {
                    toast(data.message || 'Error saving BIN asset.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                toast('Network or server error while saving.', 'error');
            })
            .finally(() => {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = 'Save BIN Asset';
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
            if (tr.dataset.bin) {
                try {
                    rowData = JSON.parse(tr.dataset.bin);
                } catch (err) {
                    console.error('Failed to parse row data', err);
                }
            }

            // Print QR Label Click
            if (e.target.closest('.btn-print-bin-qr')) {
                e.preventDefault();
                if (rowData) printBinQrLabels([rowData]);
                return;
            }

            // View Click
            if (e.target.closest('.btn-view-bin') || e.target.closest('.bin-item-code')) {
                e.preventDefault();
                if (rowData) openViewDrawer(rowData);
                return;
            }

            // Edit Click
            if (e.target.closest('.btn-edit-bin')) {
                e.preventDefault();
                if (rowData) openDrawer('edit', rowData);
                return;
            }

            // Delete Click
            if (e.target.closest('.btn-delete-bin')) {
                e.preventDefault();
                if (!rowData) return;
                const code = rowData.bin_code;
                const name = rowData.bin_name;

                if (confirm(`Are you sure you want to delete container "${name}" (${code})?\nThis action cannot be undone.`)) {
                    const fd = new FormData();
                    fd.append('bin_code', code);

                    fetch('viros_api/viros_bins.php?action=delete', {
                        method: 'POST',
                        body: fd
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.status) {
                            toast(res.message || 'BIN deleted.', 'success');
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
        return tableBody ? tableBody.querySelectorAll('.bin-row-checkbox:checked') : [];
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
        return Array.from(tableBody.querySelectorAll('tr')).filter(tr => tr.style.display !== 'none').map(tr => tr.querySelector('.bin-row-checkbox')).filter(Boolean);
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
            if (e.target.classList.contains('bin-row-checkbox')) {
                updateBulkToolbar();
            }
        });
    }

    if (clearBulkBtn) {
        clearBulkBtn.addEventListener('click', function () {
            if (tableBody) {
                tableBody.querySelectorAll('.bin-row-checkbox').forEach(cb => cb.checked = false);
            }
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            }
            updateBulkToolbar();
        });
    }

    // Bulk Print QR Labels
    if (bulkPrintQrBtn) {
        bulkPrintQrBtn.addEventListener('click', function () {
            const checked = getSelectedCheckboxes();
            if (!checked.length) return;
            const list = Array.from(checked).map(cb => {
                const tr = cb.closest('tr');
                if (!tr || !tr.dataset.bin) return null;
                try { return JSON.parse(tr.dataset.bin); } catch (e) { return null; }
            }).filter(Boolean);
            printBinQrLabels(list);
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

            fetch('viros_api/viros_bins.php?action=bulk_status', {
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

            if (confirm(`Are you sure you want to permanently delete ${codes.length} selected Bins?`)) {
                const fd = new FormData();
                fd.append('codes', JSON.stringify(codes));

                fetch('viros_api/viros_bins.php?action=bulk_delete', {
                    method: 'POST',
                    body: fd
                })
                .then(r => r.json())
                .then(d => {
                    if (d.status) {
                        toast(d.message || 'Bins deleted.', 'success');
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
        const rows = Array.from(tableBody.querySelectorAll('tr[data-bin]'));
        const exportData = [];

        // Headers
        exportData.push(['BIN Code', 'BIN Name', 'Store Type', 'Type', 'Customer Ownership', 'Capacity Pcs', 'Operational Status', 'Location', 'Part Loaded', 'Qty Loaded', 'QR Identifier', 'Status']);

        rows.forEach(tr => {
            if (!tr.dataset.bin) return;
            try {
                const d = JSON.parse(tr.dataset.bin);
                exportData.push([
                    d.bin_code || '',
                    d.bin_name || '',
                    d.store_type || 'FG Store',
                    d.bin_type || '',
                    d.customer_code === 'ALL' ? 'Company Owned' : (d.customer_display || d.customer_code),
                    d.capacity_pcs || '',
                    d.current_status || '',
                    d.current_location || '',
                    d.current_part_number || '',
                    d.current_qty || '0',
                    d.bin_code || '',
                    d.status || ''
                ]);
            } catch (err) {}
        });

        const csvContent = '\uFEFF' + exportData.map(e => e.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\r\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', `bin_master_export_${new Date().toISOString().slice(0, 10)}.csv`);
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

            fetch('viros_api/viros_bins.php?action=import', {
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
                        importStatusBox.innerHTML = `<strong>Import Successful!</strong><br>${res.imported} new bins inserted, ${res.updated} existing updated.`;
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
        const store = (storeFilter?.value || '').trim().toLowerCase();
        const cst   = (statusFilter?.value || '').trim().toLowerCase();
        const cust  = (customerFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(tableBody.querySelectorAll('tr[data-bin]'));
        let matchedRows = [];

        rows.forEach(tr => {
            const rowType   = (tr.dataset.type || '').toLowerCase();
            const rowStore  = (tr.dataset.store || '').toLowerCase();
            const rowCst    = (tr.dataset.cstatus || '').toLowerCase();
            const rowCust   = (tr.dataset.customer || '').toLowerCase();
            const textContent = tr.textContent.toLowerCase();

            let match = true;
            if (query && !textContent.includes(query)) match = false;
            if (type && rowType !== type) match = false;
            if (store && rowStore !== store) match = false;
            if (cst && rowCst !== cst) match = false;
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
                paginationInfo.textContent = 'Showing 0 to 0 of 0 bins';
            } else {
                const showStart = startIdx + 1;
                const showEnd = Math.min(endIdx, total);
                paginationInfo.textContent = `Showing ${showStart} to ${showEnd} of ${total} bins`;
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
        const rows = Array.from(tableBody.querySelectorAll('tr[data-bin]'));
        const total = rows.length;
        const headBadge = document.getElementById('headerCountBadge');
        const kpiTotEl = document.getElementById('kpiTotal');

        if (kpiTotEl) kpiTotEl.textContent = total;
        if (headBadge) headBadge.textContent = `${total} Bins`;
    }

    if (searchInput) searchInput.addEventListener('input', () => { currentPage = 1; filterRows(); });
    if (typeFilter) typeFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (storeFilter) storeFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (statusFilter) statusFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (customerFilter) customerFilter.addEventListener('change', () => { currentPage = 1; filterRows(); });
    if (pageSizeSelect) pageSizeSelect.addEventListener('change', () => { currentPage = 1; filterRows(); });

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            if (typeFilter) typeFilter.value = '';
            if (storeFilter) storeFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (customerFilter) customerFilter.value = '';
            if (pageSizeSelect) pageSizeSelect.value = '10';
            currentPage = 1;
            filterRows();
        });
    }

    // Initialize initial pagination
    filterRows();
});

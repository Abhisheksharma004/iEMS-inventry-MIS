/**
 * iEMS - Customers Page Client Interactions
 * File: viros_js/viros_customers.js
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Elements Cache
    const drawerOverlay = document.getElementById('customerDrawerOverlay');
    const openAddBtn = document.getElementById('openAddCustomerBtn');
    const closeDrawerBtn = document.getElementById('closeDrawerBtn');
    const cancelDrawerBtn = document.getElementById('cancelDrawerBtn');
    const customerForm = document.getElementById('customerForm');
    const drawerTitle = document.getElementById('drawerTitle');

    const selectAllCheckbox = document.getElementById('selectAllCustomers');
    const rowCheckboxes = document.querySelectorAll('.cust-row-checkbox');
    const bulkBar = document.getElementById('bulkActionBar');
    const selectedCount = document.getElementById('selectedCount');
    const clearBulkBtn = document.getElementById('clearBulkBtn');

    const searchInput = document.getElementById('customerSearchInput');
    const statusFilter = document.getElementById('statusFilter');
    const groupFilter = document.getElementById('groupFilter');
    const resetFiltersBtn = document.getElementById('resetFiltersBtn');
    const tableBody = document.getElementById('customersTableBody');

    // 2. Open / Close Drawer
    function openDrawer(mode = 'add', data = null) {
        if (!drawerOverlay) return;
        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        if (mode === 'edit' && data) {
            if (drawerTitle) drawerTitle.textContent = 'Edit Customer (' + data.code + ')';
            populateForm(data);
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Customer';
            if (customerForm) customerForm.reset();
        }
    }

    function closeDrawer() {
        if (!drawerOverlay) return;
        drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    if (openAddBtn) openAddBtn.addEventListener('click', () => openDrawer('add'));
    if (closeDrawerBtn) closeDrawerBtn.addEventListener('click', closeDrawer);
    if (cancelDrawerBtn) cancelDrawerBtn.addEventListener('click', closeDrawer);

    if (drawerOverlay) {
        drawerOverlay.addEventListener('click', function (e) {
            if (e.target === drawerOverlay) {
                closeDrawer();
            }
        });
    }

    // Auto-open if query param action=new
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('action') === 'new') {
        openDrawer('add');
    }

    // 4. Form Submit Handler (UI Simulation)
    if (customerForm) {
        customerForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const nameInput = document.getElementById('custName');
            const phoneInput = document.getElementById('custPhone');
            const emailInput = document.getElementById('custEmail');

            if (!nameInput || !nameInput.value.trim()) {
                if (typeof showToast === 'function') {
                    showToast('Customer Name is required.', 'error');
                }
                nameInput.focus();
                return;
            }

            // Simulate save
            const saveBtn = customerForm.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = 'Saving...';
            }

            setTimeout(function () {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = 'Save Customer';
                }
                closeDrawer();

                if (typeof showToast === 'function') {
                    showToast('Customer saved successfully!', 'success');
                }
            }, 300);
        });
    }

    // 5. Filter-based Checkbox Selection & Bulk Actions
    function getFilteredRows() {
        const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const selectedStatus = (statusFilter ? statusFilter.value : '').toLowerCase();
        const selectedGroup = (groupFilter ? groupFilter.value : '').toLowerCase();
        const allRows = Array.from(document.querySelectorAll('#customersTableBody tr'));

        return allRows.filter(row => {
            const text = row.innerText.toLowerCase();
            const rowStatus = (row.getAttribute('data-status') || '').toLowerCase();
            const rowGroup = (row.getAttribute('data-group') || '').toLowerCase();

            const matchesQuery = !query || text.includes(query);
            const matchesStatus = !selectedStatus || rowStatus === selectedStatus;
            const matchesGroup = !selectedGroup || rowGroup === selectedGroup;

            return matchesQuery && matchesStatus && matchesGroup;
        });
    }

    function getVisibleRows() {
        return Array.from(document.querySelectorAll('#customersTableBody tr')).filter(r => r.style.display !== 'none');
    }

    function updateBulkState() {
        const visibleRows = getVisibleRows();
        const visibleCheckboxes = visibleRows.map(r => r.querySelector('.cust-row-checkbox')).filter(Boolean);
        const checkedVisible = visibleCheckboxes.filter(cb => cb.checked);

        // Filter-based: only count checked boxes that belong to filtered rows
        const filteredRows = getFilteredRows();
        const checkedFiltered = filteredRows.map(r => r.querySelector('.cust-row-checkbox')).filter(cb => cb && cb.checked);
        const count = checkedFiltered.length;

        if (selectedCount) selectedCount.textContent = count;

        if (bulkBar) {
            bulkBar.classList.toggle('active', count > 0);
            const bulkFilterMsg = document.getElementById('bulkFilterMsg');
            if (bulkFilterMsg) {
                if (count > visibleCheckboxes.length) {
                    bulkFilterMsg.innerHTML = `All <strong>${count}</strong> matching customers selected across all pages.`;
                } else if (filteredRows.length > visibleCheckboxes.length && count === visibleCheckboxes.length && count > 0) {
                    bulkFilterMsg.innerHTML = `All <strong>${count}</strong> on this page selected. <a href="#" id="selectAllFilteredLink" style="color: #60a5fa; text-decoration: underline; margin-left: 5px;">Select all ${filteredRows.length} filtered customers</a>`;
                    const selectLink = document.getElementById('selectAllFilteredLink');
                    if (selectLink) {
                        selectLink.onclick = function (e) {
                            e.preventDefault();
                            filteredRows.forEach(r => {
                                const cb = r.querySelector('.cust-row-checkbox');
                                if (cb) cb.checked = true;
                            });
                            updateBulkState();
                        };
                    }
                } else {
                    bulkFilterMsg.textContent = 'Select bulk action to apply';
                }
            }
        }

        // Highlight selected rows
        document.querySelectorAll('#customersTableBody tr').forEach(row => {
            const cb = row.querySelector('.cust-row-checkbox');
            if (cb) {
                row.classList.toggle('row-selected', cb.checked);
            }
        });

        // Synchronize header checkbox based ONLY on filtered rows on this page
        if (selectAllCheckbox) {
            if (visibleCheckboxes.length === 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            } else if (checkedVisible.length === visibleCheckboxes.length && checkedVisible.length > 0) {
                selectAllCheckbox.checked = true;
                selectAllCheckbox.indeterminate = false;
            } else if (checkedVisible.length > 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = true;
            } else {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            }
        }
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function () {
            const isChecked = this.checked;
            // Filter-based: ONLY select/deselect currently visible filtered rows!
            const visibleRows = getVisibleRows();
            visibleRows.forEach(row => {
                const cb = row.querySelector('.cust-row-checkbox');
                if (cb) {
                    cb.checked = isChecked;
                }
            });
            updateBulkState();
        });
    }

    if (tableBody) {
        tableBody.addEventListener('change', function (e) {
            if (e.target.classList.contains('cust-row-checkbox')) {
                updateBulkState();
            }
        });
    }

    if (clearBulkBtn) {
        clearBulkBtn.addEventListener('click', function () {
            document.querySelectorAll('.cust-row-checkbox').forEach(cb => cb.checked = false);
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            }
            updateBulkState();
        });
    }

    // Bulk Action Handlers (Filtered)
    const bulkMarkActiveBtn = document.getElementById('bulkMarkActiveBtn');
    const bulkExportBtn = document.getElementById('bulkExportBtn');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');

    if (bulkMarkActiveBtn) {
        bulkMarkActiveBtn.addEventListener('click', function () {
            const checkedBoxes = Array.from(document.querySelectorAll('.cust-row-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            checkedBoxes.forEach(cb => {
                const tr = cb.closest('tr');
                if (tr) {
                    tr.setAttribute('data-status', 'active');
                    const badge = tr.querySelector('.cust-badge');
                    if (badge) {
                        badge.className = 'cust-badge badge-active';
                        badge.innerHTML = '<span class="cust-badge-dot"></span> Active';
                    }
                }
            });
            if (typeof showToast === 'function') {
                showToast(`Marked ${checkedBoxes.length} customer(s) as Active.`, 'success');
            }
            updateTablePagination();
        });
    }

    if (bulkExportBtn) {
        bulkExportBtn.addEventListener('click', function () {
            const checkedBoxes = document.querySelectorAll('.cust-row-checkbox:checked');
            if (checkedBoxes.length === 0) return;
            if (typeof showToast === 'function') {
                showToast(`Exported statements for ${checkedBoxes.length} customer(s).`, 'info');
            }
        });
    }

    if (bulkDeleteBtn) {
        bulkDeleteBtn.addEventListener('click', function () {
            const checkedBoxes = Array.from(document.querySelectorAll('.cust-row-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            if (confirm(`Are you sure you want to delete ${checkedBoxes.length} selected customer(s)?`)) {
                checkedBoxes.forEach(cb => {
                    const tr = cb.closest('tr');
                    if (tr) tr.remove();
                });
                if (typeof showToast === 'function') {
                    showToast(`Deleted ${checkedBoxes.length} customer(s).`, 'info');
                }
                updateTablePagination();
            }
        });
    }

    // 6. Interactive Table Pagination & Search/Filter System
    const pageSizeSelect = document.getElementById('pageSizeSelect');
    let currentPage = 1;
    const paginationInfo = document.getElementById('custPaginationInfo');
    const paginationControls = document.getElementById('custPaginationControls');

    function getPageSize() {
        if (!pageSizeSelect) return 10;
        const val = pageSizeSelect.value;
        if (val === 'all') return 999999;
        return parseInt(val, 10) || 10;
    }

    function updateTablePagination() {
        const pageSize = getPageSize();
        const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const selectedStatus = (statusFilter ? statusFilter.value : '').toLowerCase();
        const selectedGroup = (groupFilter ? groupFilter.value : '').toLowerCase();

        const allRows = Array.from(document.querySelectorAll('#customersTableBody tr'));

        // 1. Filter matching rows
        const matchingRows = allRows.filter(row => {
            const text = row.innerText.toLowerCase();
            const rowStatus = (row.getAttribute('data-status') || '').toLowerCase();
            const rowGroup = (row.getAttribute('data-group') || '').toLowerCase();

            const matchesQuery = !query || text.includes(query);
            const matchesStatus = !selectedStatus || rowStatus === selectedStatus;
            const matchesGroup = !selectedGroup || rowGroup === selectedGroup;

            return matchesQuery && matchesStatus && matchesGroup;
        });

        const totalEntries = matchingRows.length;
        const totalPages = Math.ceil(totalEntries / pageSize) || 1;

        // Uncheck rows that no longer match the filter to keep selection strictly filter-based
        allRows.forEach(row => {
            if (!matchingRows.includes(row)) {
                const cb = row.querySelector('.cust-row-checkbox');
                if (cb) cb.checked = false;
            }
        });

        if (currentPage > totalPages) {
            currentPage = totalPages;
        }
        if (currentPage < 1) {
            currentPage = 1;
        }

        const startIndex = (currentPage - 1) * pageSize;
        const endIndex = Math.min(startIndex + pageSize, totalEntries);

        // 2. Hide all rows first, show only the current page's slice
        allRows.forEach(row => {
            row.style.display = 'none';
        });

        for (let i = startIndex; i < endIndex; i++) {
            if (matchingRows[i]) {
                matchingRows[i].style.display = '';
                const numCell = matchingRows[i].querySelector('.cust-row-num');
                if (numCell) {
                    numCell.textContent = (i + 1);
                }
            }
        }

        // 3. Update "Showing X to Y of Z entries"
        if (paginationInfo) {
            if (totalEntries === 0) {
                paginationInfo.textContent = 'Showing 0 to 0 of 0 entries';
            } else {
                paginationInfo.textContent = `Showing ${startIndex + 1} to ${endIndex} of ${totalEntries} entries`;
            }
        }

        // Update record count in top badge
        const badgeCount = document.querySelector('.cust-badge-count');
        if (badgeCount) {
            badgeCount.textContent = totalEntries + ' Records';
        }

        // 4. Render dynamic pagination buttons
        renderPaginationButtons(totalPages);

        // 5. Update row selection state
        updateBulkState();
    }

    function renderPaginationButtons(totalPages) {
        if (!paginationControls) return;
        paginationControls.innerHTML = '';

        // Previous button «
        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'cust-page-btn';
        prevBtn.innerHTML = '&laquo;';
        prevBtn.title = 'Previous Page';
        if (currentPage <= 1) {
            prevBtn.disabled = true;
        } else {
            prevBtn.addEventListener('click', function () {
                currentPage--;
                updateTablePagination();
            });
        }
        paginationControls.appendChild(prevBtn);

        // Smart pagination with ellipsis
        const pages = [];
        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) pages.push(i);
        } else {
            if (currentPage <= 4) {
                pages.push(1, 2, 3, 4, 5, '...', totalPages);
            } else if (currentPage >= totalPages - 3) {
                pages.push(1, '...', totalPages - 4, totalPages - 3, totalPages - 2, totalPages - 1, totalPages);
            } else {
                pages.push(1, '...', currentPage - 1, currentPage, currentPage + 1, '...', totalPages);
            }
        }

        pages.forEach(p => {
            if (p === '...') {
                const ellipsis = document.createElement('button');
                ellipsis.type = 'button';
                ellipsis.className = 'cust-page-btn';
                ellipsis.textContent = '...';
                ellipsis.disabled = true;
                ellipsis.style.cursor = 'default';
                paginationControls.appendChild(ellipsis);
            } else {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'cust-page-btn' + (p === currentPage ? ' active' : '');
                btn.textContent = p;
                btn.addEventListener('click', function () {
                    currentPage = p;
                    updateTablePagination();
                });
                paginationControls.appendChild(btn);
            }
        });

        // Next button »
        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'cust-page-btn';
        nextBtn.innerHTML = '&raquo;';
        nextBtn.title = 'Next Page';
        if (currentPage >= totalPages) {
            nextBtn.disabled = true;
        } else {
            nextBtn.addEventListener('click', function () {
                currentPage++;
                updateTablePagination();
            });
        }
        paginationControls.appendChild(nextBtn);
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            currentPage = 1;
            updateTablePagination();
        });
    }

    if (statusFilter) {
        statusFilter.addEventListener('change', function () {
            currentPage = 1;
            updateTablePagination();
        });
    }

    if (groupFilter) {
        groupFilter.addEventListener('change', function () {
            currentPage = 1;
            updateTablePagination();
        });
    }

    if (pageSizeSelect) {
        pageSizeSelect.addEventListener('change', function () {
            currentPage = 1;
            updateTablePagination();
        });
    }

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            if (statusFilter) {
                statusFilter.value = '';
                statusFilter.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (groupFilter) {
                groupFilter.value = '';
                groupFilter.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (pageSizeSelect) {
                pageSizeSelect.value = '10';
                pageSizeSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            currentPage = 1;
            updateTablePagination();
            if (typeof showToast === 'function') {
                showToast('Filters cleared', 'info');
            }
        });
    }

    // Initialize pagination on load
    updateTablePagination();

    // 7. Row Actions (View, Edit, Delete)
    if (tableBody) {
        tableBody.addEventListener('click', function (e) {
            const target = e.target.closest('button, a');
            if (!target) return;

            const tr = target.closest('tr');
            if (!tr) return;

            // View Customer Preview
            if (target.classList.contains('btn-view-customer') || target.classList.contains('cust-company-name')) {
                e.preventDefault();
                showCustomerPreview(tr);
            }

            // Edit Customer
            if (target.classList.contains('btn-edit-customer')) {
                e.preventDefault();
                const data = extractRowData(tr);
                openDrawer('edit', data);
            }

            // Delete Customer
            if (target.classList.contains('btn-delete-customer')) {
                e.preventDefault();
                const name = tr.querySelector('.cust-company-name')?.textContent || 'Customer';
                if (confirm(`Are you sure you want to delete ${name}?`)) {
                    tr.style.opacity = '0';
                    tr.style.transform = 'translateX(20px)';
                    tr.style.transition = 'all 0.2s ease';
                    setTimeout(() => {
                        tr.remove();
                        updateTablePagination();
                        updateBulkState();
                        if (typeof showToast === 'function') {
                            showToast(`${name} deleted.`, 'info');
                        }
                    }, 200);
                }
            }
        });
    }

    // Helper: Extract data from row
    function extractRowData(tr) {
        return {
            code: tr.querySelector('.cust-code-text')?.textContent || '',
            name: tr.querySelector('.cust-company-name')?.textContent || '',
            group: tr.getAttribute('data-group') || '',
            status: tr.getAttribute('data-status') || 'active',
            contact: tr.querySelector('.cust-contact-person')?.textContent || '',
            phone: tr.querySelector('.cust-phone')?.textContent || '',
            email: tr.querySelector('.cust-email')?.textContent || '',
            gstin: tr.querySelector('.cust-gstin')?.textContent || '',
            territory: tr.querySelector('.cust-territory')?.textContent || ''
        };
    }

    function populateForm(data) {
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) {
                el.value = val || '';
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
        };

        setVal('custCode', data.code);
        setVal('custName', data.name);
        setVal('custGroup', data.group.charAt(0).toUpperCase() + data.group.slice(1));
        setVal('custStatus', data.status);
        setVal('custContactPerson', data.contact);
        setVal('custPhone', data.phone);
        setVal('custEmail', data.email);
        setVal('custGstin', data.gstin);
        setVal('custCity', data.territory);
    }

    // ========================================================================
    // View Customer Slide-over Drawer
    // ========================================================================
    const viewDrawerOverlay = document.getElementById('customerViewDrawerOverlay');
    const closeViewDrawerBtn = document.getElementById('closeViewDrawerBtn');
    const closeViewDrawerFooterBtn = document.getElementById('closeViewDrawerFooterBtn');
    const editFromViewBtn = document.getElementById('editFromViewBtn');
    let currentViewData = null;

    function showCustomerPreview(tr) {
        if (!viewDrawerOverlay) return;
        currentViewData = extractRowData(tr);

        const drawerTitle = document.getElementById('viewDrawerTitle');
        if (drawerTitle) drawerTitle.textContent = currentViewData.name || 'Customer Details';

        document.getElementById('prevCode').textContent = currentViewData.code || '-';
        document.getElementById('prevName').textContent = currentViewData.name || '-';

        const grp = currentViewData.group || '-';
        document.getElementById('prevGroup').textContent = grp.charAt(0).toUpperCase() + grp.slice(1);

        const st = (currentViewData.status || '').toLowerCase();
        if (st === 'active') {
            document.getElementById('prevStatus').innerHTML = '<span class="cust-badge badge-active"><span class="cust-badge-dot"></span> Active</span>';
        } else if (st === 'on-hold') {
            document.getElementById('prevStatus').innerHTML = '<span class="cust-badge badge-on-hold"><span class="cust-badge-dot"></span> On Hold</span>';
        } else if (st === 'inactive') {
            document.getElementById('prevStatus').innerHTML = '<span class="cust-badge badge-inactive"><span class="cust-badge-dot"></span> Inactive</span>';
        } else {
            document.getElementById('prevStatus').textContent = currentViewData.status || '-';
        }

        document.getElementById('prevContact').textContent = currentViewData.contact || '-';
        document.getElementById('prevPhone').textContent = currentViewData.phone || '-';
        document.getElementById('prevEmail').textContent = currentViewData.email || '-';
        document.getElementById('prevGstin').textContent = currentViewData.gstin || '-';
        document.getElementById('prevTerritory').textContent = currentViewData.territory || '-';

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

    // Edit directly from View Drawer
    if (editFromViewBtn) {
        editFromViewBtn.addEventListener('click', function () {
            if (currentViewData) {
                closeViewDrawer();
                setTimeout(() => {
                    openDrawer('edit', currentViewData);
                }, 150);
            }
        });
    }

    // ========================================================================
    // Import Customers Slide-over Drawer
    // ========================================================================
    const importDrawerOverlay = document.getElementById('importDrawerOverlay');
    const openImportBtn = document.getElementById('openImportBtn');
    const closeImportDrawerBtn = document.getElementById('closeImportDrawerBtn');
    const cancelImportDrawerBtn = document.getElementById('cancelImportDrawerBtn');
    const submitImportDrawerBtn = document.getElementById('submitImportDrawerBtn');
    const dropzone = document.getElementById('importDropzone');
    const fileInput = document.getElementById('customerImportFileInput');
    const fileNameText = document.getElementById('importFileNameText');

    function openImportDrawer() {
        if (!importDrawerOverlay) return;
        importDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (fileInput) fileInput.value = '';
        if (fileNameText) fileNameText.textContent = 'Click or Drag file here to upload';
        switchImportTab('importFileTab');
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

    // Import Drawer Tabs Navigation
    const importTabBtns = document.querySelectorAll('.cust-import-tab-btn');
    importTabBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-import-tab');
            switchImportTab(targetId);
        });
    });

    function switchImportTab(targetId) {
        importTabBtns.forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-import-tab') === targetId);
        });
        document.querySelectorAll('.cust-import-tab-content').forEach(content => {
            content.classList.toggle('active', content.id === targetId);
        });
    }

    if (dropzone && fileInput) {
        dropzone.addEventListener('click', () => fileInput.click());

        fileInput.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                if (fileNameText) {
                    fileNameText.textContent = 'Selected: ' + this.files[0].name;
                }
            }
        });

        // Drag & Drop
        dropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropzone.style.borderColor = '#0f172a';
            dropzone.style.background = '#f1f5f9';
        });

        dropzone.addEventListener('dragleave', () => {
            dropzone.style.borderColor = '#cbd5e1';
            dropzone.style.background = '#f8fafc';
        });

        dropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropzone.style.borderColor = '#cbd5e1';
            dropzone.style.background = '#f8fafc';
            if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                fileInput.files = e.dataTransfer.files;
                if (fileNameText) {
                    fileNameText.textContent = 'Selected: ' + e.dataTransfer.files[0].name;
                }
            }
        });
    }

    if (submitImportDrawerBtn) {
        submitImportDrawerBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                if (typeof showToast === 'function') {
                    showToast('Please select a CSV or Excel file to import.', 'warning');
                }
                switchImportTab('importFileTab');
                return;
            }

            submitImportDrawerBtn.disabled = true;
            submitImportDrawerBtn.innerHTML = 'Importing...';

            setTimeout(function () {
                submitImportDrawerBtn.disabled = false;
                submitImportDrawerBtn.innerHTML = 'Upload &amp; Import';
                closeImportDrawer();
                if (typeof showToast === 'function') {
                    showToast('Customers imported successfully!', 'success');
                }
            }, 500);
        });
    }

    // Keyboard ESC to close drawer or modal
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeDrawer();
            closeViewDrawer();
            closeImportDrawer();
        }
    });
});

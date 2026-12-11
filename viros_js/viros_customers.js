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
    const bulkBar = document.getElementById('bulkActionBar');
    const selectedCount = document.getElementById('selectedCount');
    const clearBulkBtn = document.getElementById('clearBulkBtn');

    const searchInput = document.getElementById('customerSearchInput');
    const partyTypeFilter = document.getElementById('partyTypeFilter');
    const statusFilter = document.getElementById('statusFilter');
    const groupFilter = document.getElementById('groupFilter');
    const pageSizeSelect = document.getElementById('pageSizeSelect');
    const resetFiltersBtn = document.getElementById('resetFiltersBtn');
    const tableBody = document.getElementById('customersTableBody');

    const paginationInfo = document.getElementById('custPaginationInfo');
    const paginationControls = document.getElementById('custPaginationControls');

    let currentPage = 1;

    // 2. Open / Close Drawer
    function openDrawer(mode = 'add', data = null) {
        if (!drawerOverlay) return;
        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        const statusGroup = document.getElementById('custStatusFormGroup');
        const statusSelect = document.getElementById('custStatus');

        if (mode === 'edit' && data) {
            const code = data.code || data.customer_code || '';
            if (drawerTitle) drawerTitle.textContent = 'Edit Customer / Supplier (' + code + ')';
            if (drawerOverlay) drawerOverlay.dataset.mode = 'edit';
            // Show Account Status in Edit mode
            if (statusGroup) statusGroup.style.display = 'block';
            populateForm(data);
            if (window.VirosDropdown && customerForm) window.VirosDropdown.sync(customerForm);
        } else {
            if (drawerTitle) drawerTitle.textContent = 'New Customer / Supplier';
            if (drawerOverlay) drawerOverlay.dataset.mode = 'add';
            // Hide Account Status in Add mode and default to active
            if (statusGroup) statusGroup.style.display = 'none';
            if (customerForm) {
                customerForm.reset();
                if (window.VirosDropdown) window.VirosDropdown.sync(customerForm);
            }
            if (statusSelect) {
                statusSelect.value = 'active';
                statusSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }

            // Fetch next code dynamically
            const pType = document.getElementById('custPartyType')?.value || 'Customer';
            fetch(`viros_api/viros_customers.php?action=next_code&party_type=${encodeURIComponent(pType)}`)
                .then(r => r.json())
                .then(d => {
                    if (d.status && d.next_code) {
                        const codeInput = document.getElementById('custCode');
                        if (codeInput) codeInput.value = d.next_code;
                    }
                })
                .catch(() => {});
        }
    }

    document.getElementById('custPartyType')?.addEventListener('change', function () {
        if (drawerOverlay?.dataset.mode !== 'add') return;
        fetch(`viros_api/viros_customers.php?action=next_code&party_type=${encodeURIComponent(this.value)}`)
            .then(r => r.json())
            .then(d => {
                if (d.status && d.next_code) {
                    const codeInput = document.getElementById('custCode');
                    if (codeInput) codeInput.value = d.next_code;
                }
            })
            .catch(() => {});
    });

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
            if (e.target === drawerOverlay) closeDrawer();
        });
    }

    // Auto-open if query param action=new
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('action') === 'new') {
        openDrawer('add');
    }

    // 3. Form Submit Handler (Live MSSQL API Integration)
    if (customerForm) {
        customerForm.addEventListener('submit', function (e) {
            e.preventDefault();

            const nameInput = document.getElementById('custName');
            if (!nameInput || !nameInput.value.trim()) {
                if (typeof showToast === 'function') {
                    showToast('Customer Name is required.', 'error');
                }
                nameInput.focus();
                return;
            }

            const saveBtn = customerForm.querySelector('button[type="submit"]');
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(customerForm);

            fetch('viros_api/viros_customers.php?action=save', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status) {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Customer saved successfully!', 'success');
                    }
                    closeDrawer();
                    setTimeout(() => {
                        window.location.reload();
                    }, 500);
                } else {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Failed to save customer.', 'error');
                    }
                }
            })
            .catch(err => {
                console.error('Save error:', err);
                if (typeof showToast === 'function') {
                    showToast('Server connection error. Please try again.', 'error');
                }
            })
            .finally(() => {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = 'Save Customer';
                }
            });
        });
    }

    // 4. Filter-based Rows & Search System
    function getFilteredRows() {
        const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const selectedPartyType = (partyTypeFilter ? partyTypeFilter.value : '').toLowerCase();
        const selectedStatus = (statusFilter ? statusFilter.value : '').toLowerCase();
        const selectedGroup = (groupFilter ? groupFilter.value : '').toLowerCase();
        const allRows = Array.from(document.querySelectorAll('#customersTableBody tr'));

        return allRows.filter(row => {
            const text = row.innerText.toLowerCase();
            const rowPartyType = (row.getAttribute('data-party-type') || 'customer').toLowerCase();
            const rowStatus = (row.getAttribute('data-status') || '').toLowerCase();
            const rowGroup = (row.getAttribute('data-group') || '').toLowerCase();

            const matchesQuery = !query || text.includes(query);
            const matchesPartyType = !selectedPartyType || rowPartyType === selectedPartyType;
            const matchesStatus = !selectedStatus || rowStatus === selectedStatus;
            const matchesGroup = !selectedGroup || rowGroup === selectedGroup;

            return matchesQuery && matchesPartyType && matchesStatus && matchesGroup;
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
                    bulkFilterMsg.textContent = 'customer(s) selected';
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
            const visibleRows = getVisibleRows();
            visibleRows.forEach(row => {
                const cb = row.querySelector('.cust-row-checkbox');
                if (cb) cb.checked = isChecked;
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

    // Bulk Action Handlers
    const bulkMarkActiveBtn = document.getElementById('bulkMarkActiveBtn');
    const bulkExportBtn = document.getElementById('bulkExportBtn');
    const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
    const exportBtn = document.getElementById('exportBtn');

    // Helper: Export Table to CSV
    function exportTableToCSV(filename = 'customers_export.csv', onlySelected = false) {
        let rows = [];
        if (onlySelected) {
            rows = Array.from(document.querySelectorAll('.cust-row-checkbox:checked')).map(cb => cb.closest('tr')).filter(Boolean);
        } else {
            rows = getFilteredRows();
        }

        if (rows.length === 0) {
            if (typeof showToast === 'function') {
                showToast('No customer records to export.', 'warning');
            }
            return;
        }

        const headers = ['Code', 'Company / Party Name', 'Party Type', 'Group', 'Contact Person', 'Designation', 'Phone', 'Email', 'GSTIN', 'City', 'State', 'Status'];
        const csvRows = [headers.join(',')];

        rows.forEach(tr => {
            const d = extractRowData(tr);
            const line = [
                `"${(d.code || d.customer_code || '').replace(/"/g, '""')}"`,
                `"${(d.name || d.customer_name || '').replace(/"/g, '""')}"`,
                `"${(d.party_type || 'Customer').replace(/"/g, '""')}"`,
                `"${(d.group || d.customer_group || '').replace(/"/g, '""')}"`,
                `"${(d.contact || d.contact_person || '').replace(/"/g, '""')}"`,
                `"${(d.designation || '').replace(/"/g, '""')}"`,
                `"${(d.phone || '').replace(/"/g, '""')}"`,
                `"${(d.email || '').replace(/"/g, '""')}"`,
                `"${(d.gstin || '').replace(/"/g, '""')}"`,
                `"${(d.city || '').replace(/"/g, '""')}"`,
                `"${(d.state || '').replace(/"/g, '""')}"`,
                `"${(d.status || d.account_status || '').replace(/"/g, '""')}"`
            ];
            csvRows.push(line.join(','));
        });

        const blob = new Blob([csvRows.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.setAttribute('href', url);
        link.setAttribute('download', filename);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        if (typeof showToast === 'function') {
            showToast(`Exported ${rows.length} customer record(s).`, 'success');
        }
    }

    if (exportBtn) {
        exportBtn.addEventListener('click', function () {
            exportTableToCSV('customers_all.csv', false);
        });
    }

    if (bulkExportBtn) {
        bulkExportBtn.addEventListener('click', function () {
            exportTableToCSV('customers_selected.csv', true);
        });
    }

    if (bulkMarkActiveBtn) {
        bulkMarkActiveBtn.addEventListener('click', function () {
            const checkedBoxes = Array.from(document.querySelectorAll('.cust-row-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            const codes = checkedBoxes.map(cb => cb.value || cb.closest('tr')?.querySelector('.cust-code-text')?.textContent.trim()).filter(Boolean);
            if (codes.length === 0) return;

            bulkMarkActiveBtn.disabled = true;
            fetch('viros_api/viros_customers.php?action=bulk_status', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ codes: codes, status: 'active' })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status) {
                    if (typeof showToast === 'function') {
                        showToast(data.message || `Marked ${codes.length} customer(s) as Active.`, 'success');
                    }
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Bulk status update failed', 'error');
                    }
                }
            })
            .catch(err => {
                console.error(err);
                if (typeof showToast === 'function') {
                    showToast('Server connection error.', 'error');
                }
            })
            .finally(() => {
                bulkMarkActiveBtn.disabled = false;
            });
        });
    }

    if (bulkDeleteBtn) {
        bulkDeleteBtn.addEventListener('click', function () {
            const checkedBoxes = Array.from(document.querySelectorAll('.cust-row-checkbox:checked'));
            if (checkedBoxes.length === 0) return;

            const codes = checkedBoxes.map(cb => cb.value || cb.closest('tr')?.querySelector('.cust-code-text')?.textContent.trim()).filter(Boolean);
            if (codes.length === 0) return;

            if (confirm(`Are you sure you want to permanently delete ${codes.length} selected customer(s) from the database?`)) {
                bulkDeleteBtn.disabled = true;
                fetch('viros_api/viros_customers.php?action=bulk_delete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ codes: codes })
                })
                .then(r => r.json())
                .then(data => {
                    if (data.status) {
                        if (typeof showToast === 'function') {
                            showToast(data.message || `Deleted ${codes.length} customer(s).`, 'info');
                        }
                        setTimeout(() => window.location.reload(), 500);
                    } else {
                        if (typeof showToast === 'function') {
                            showToast(data.message || 'Bulk delete failed', 'error');
                        }
                    }
                })
                .catch(err => {
                    console.error(err);
                    if (typeof showToast === 'function') {
                        showToast('Server connection error.', 'error');
                    }
                })
                .finally(() => {
                    bulkDeleteBtn.disabled = false;
                });
            }
        });
    }

    // 5. Interactive Table Pagination
    function getPageSize() {
        if (!pageSizeSelect) return 10;
        const val = pageSizeSelect.value;
        if (val === 'all') return 999999;
        return parseInt(val, 10) || 10;
    }

    function updateTablePagination() {
        const pageSize = getPageSize();
        const allRows = Array.from(document.querySelectorAll('#customersTableBody tr'));
        const matchingRows = getFilteredRows();

        const totalEntries = matchingRows.length;
        const totalPages = Math.ceil(totalEntries / pageSize) || 1;

        // Uncheck rows that no longer match the filter
        allRows.forEach(row => {
            if (!matchingRows.includes(row)) {
                const cb = row.querySelector('.cust-row-checkbox');
                if (cb) cb.checked = false;
            }
        });

        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const startIndex = (currentPage - 1) * pageSize;
        const endIndex = Math.min(startIndex + pageSize, totalEntries);

        // Hide all rows first, show only the current page's slice
        allRows.forEach(row => {
            row.style.display = 'none';
        });

        for (let i = startIndex; i < endIndex; i++) {
            if (matchingRows[i]) {
                matchingRows[i].style.display = '';
                const numCell = matchingRows[i].querySelector('.cust-row-num');
                if (numCell) numCell.textContent = (i + 1);
            }
        }

        // Update "Showing X to Y of Z entries"
        if (paginationInfo) {
            if (totalEntries === 0) {
                paginationInfo.textContent = 'Showing 0 to 0 of 0 entries';
            } else {
                paginationInfo.textContent = `Showing ${startIndex + 1} to ${endIndex} of ${totalEntries} entries`;
            }
        }

        // Update record count in top badge
        const badgeCount = document.getElementById('headerCountBadge');
        if (badgeCount) {
            badgeCount.textContent = totalEntries + ' Records';
        }

        // Render dynamic pagination buttons
        renderPaginationButtons(totalPages);

        // Update row selection state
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

    if (partyTypeFilter) {
        partyTypeFilter.addEventListener('change', function () {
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
            if (partyTypeFilter) partyTypeFilter.value = '';
            if (statusFilter) statusFilter.value = '';
            if (groupFilter) groupFilter.value = '';
            if (pageSizeSelect) pageSizeSelect.value = '10';
            currentPage = 1;
            updateTablePagination();
            if (typeof showToast === 'function') {
                showToast('Filters cleared', 'info');
            }
        });
    }

    // Initialize pagination on load
    updateTablePagination();

    // 6. Row Actions (View, Edit, Delete)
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
                const data = extractRowData(tr);
                const code = data.code || data.customer_code || tr.querySelector('.cust-code-text')?.textContent.trim() || '';
                const name = data.name || data.customer_name || tr.querySelector('.cust-company-name')?.textContent || 'Customer';

                if (confirm(`Are you sure you want to delete ${name} (${code})?`)) {
                    fetch('viros_api/viros_customers.php?action=delete', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'code=' + encodeURIComponent(code)
                    })
                    .then(r => r.json())
                    .then(resData => {
                        if (resData.status) {
                            tr.style.opacity = '0';
                            tr.style.transform = 'translateX(20px)';
                            tr.style.transition = 'all 0.2s ease';
                            setTimeout(() => {
                                tr.remove();
                                updateTablePagination();
                                updateBulkState();
                                if (typeof showToast === 'function') {
                                    showToast(resData.message || `${name} deleted.`, 'info');
                                }
                                setTimeout(() => window.location.reload(), 500);
                            }, 200);
                        } else {
                            if (typeof showToast === 'function') {
                                showToast(resData.message || 'Delete failed', 'error');
                            }
                        }
                    })
                    .catch(err => {
                        console.error('Delete error:', err);
                        if (typeof showToast === 'function') {
                            showToast('Server error while deleting customer.', 'error');
                        }
                    });
                }
            }
        });
    }

    // Helper: Extract data from row
    function extractRowData(tr) {
        if (tr.dataset.customer) {
            try {
                return JSON.parse(tr.dataset.customer);
            } catch (e) {}
        }
        return {
            code: tr.querySelector('.cust-code-text')?.textContent || '',
            name: tr.querySelector('.cust-company-name')?.textContent || '',
            group: tr.getAttribute('data-group') || 'Commercial',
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
                el.value = val !== null && val !== undefined ? val : '';
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
        };

        setVal('custPartyType', data.party_type || 'Customer');
        setVal('custCode', data.code || data.customer_code || '');
        setVal('custName', data.name || data.customer_name || '');
        
        const grp = data.group || data.customer_group || 'Commercial';
        setVal('custGroup', grp.charAt(0).toUpperCase() + grp.slice(1).toLowerCase());
        
        setVal('custStatus', (data.status || data.account_status || 'active').toLowerCase());
        setVal('custCurrency', data.currency || data.billing_currency || 'INR');
        setVal('custContactPerson', data.contact || data.contact_person || '');
        setVal('custDesignation', data.designation || '');
        setVal('custPhone', data.phone || '');
        setVal('custEmail', data.email || '');
        setVal('custGstin', data.gstin || '');
        setVal('custPan', data.pan || '');
        setVal('custTaxCategory', data.tax_cat || data.tax_category || 'regular');
        setVal('custPos', data.pos || data.place_of_supply || '');
        setVal('custAddressLine1', data.address || data.address_line1 || '');
        setVal('custCity', data.city || '');
        setVal('custState', data.state || '');
        setVal('custPincode', data.pincode || '');
        setVal('custCountry', data.country || 'India');
        setVal('custRemarks', data.remarks || '');
        setVal('custInventoryLock', data.inventory_locked !== undefined ? (parseInt(data.inventory_locked, 10) === 1 ? '1' : '0') : '1');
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
        const code = currentViewData.code || currentViewData.customer_code || '-';
        const name = currentViewData.name || currentViewData.customer_name || '-';
        if (drawerTitle) drawerTitle.textContent = name || 'Customer Details';

        document.getElementById('prevCode').textContent = code;
        document.getElementById('prevName').textContent = name;
        const prevPt = document.getElementById('prevPartyType');
        if (prevPt) prevPt.textContent = currentViewData.party_type || 'Customer';

        const grp = currentViewData.group || currentViewData.customer_group || '-';
        document.getElementById('prevGroup').textContent = grp.charAt(0).toUpperCase() + grp.slice(1).toLowerCase();

        const st = (currentViewData.status || currentViewData.account_status || '').toLowerCase();
        if (st === 'active') {
            document.getElementById('prevStatus').innerHTML = '<span class="cust-badge badge-active"><span class="cust-badge-dot"></span> Active</span>';
        } else if (st === 'on-hold') {
            document.getElementById('prevStatus').innerHTML = '<span class="cust-badge badge-on-hold"><span class="cust-badge-dot"></span> On Hold</span>';
        } else if (st === 'inactive') {
            document.getElementById('prevStatus').innerHTML = '<span class="cust-badge badge-inactive"><span class="cust-badge-dot"></span> Inactive</span>';
        } else {
            document.getElementById('prevStatus').textContent = st || '-';
        }

        const contact = currentViewData.contact || currentViewData.contact_person || '-';
        const desig = currentViewData.designation ? ` (${currentViewData.designation})` : '';
        document.getElementById('prevContact').textContent = (contact !== '-' ? contact : '-') + desig;

        document.getElementById('prevPhone').textContent = currentViewData.phone || '-';
        document.getElementById('prevEmail').textContent = currentViewData.email || '-';
        document.getElementById('prevGstin').textContent = currentViewData.gstin || '-';

        let territory = '';
        if (currentViewData.city && currentViewData.state) {
            territory = `${currentViewData.city}, ${currentViewData.state}`;
        } else if (currentViewData.territory) {
            territory = currentViewData.territory;
        }
        document.getElementById('prevTerritory').textContent = territory || '-';

        const posEl = document.getElementById('prevPos');
        if (posEl) posEl.textContent = currentViewData.pos || currentViewData.place_of_supply || 'Domestic (Registered)';

        const payEl = document.getElementById('prevPaymentTerms');
        if (payEl) {
            const termMap = { 'net30': 'Net 30 Days', 'net15': 'Net 15 Days', 'net45': 'Net 45 Days', 'net60': 'Net 60 Days', 'immediate': 'Immediate / Advance' };
            const pt = currentViewData.terms || currentViewData.payment_terms || 'net30';
            payEl.textContent = termMap[pt] || pt;
        }

        const currEl = document.getElementById('prevCurrency');
        if (currEl) currEl.textContent = (currentViewData.currency || currentViewData.billing_currency || 'INR') + ' (₹)';

        const summEl = document.getElementById('prevSummary');
        if (summEl) {
            summEl.textContent = currentViewData.remarks || 'Customer account is verified with active GST registration and standard payment terms.';
        }

        const invLockEl = document.getElementById('prevInventoryLock');
        if (invLockEl) {
            const isLocked = currentViewData.inventory_locked !== undefined ? (parseInt(currentViewData.inventory_locked, 10) === 1) : true;
            invLockEl.innerHTML = isLocked
                ? '<span style="color: #047857; font-weight: 600;">🔒 Locked (Customer Dedicated)</span>'
                : '<span style="color: #b45309; font-weight: 600;">🔓 Shared (Approval Required)</span>';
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

    const importStatusBox = document.getElementById('importStatusBox');
    const importUpdateExisting = document.getElementById('importUpdateExisting');

    function openImportDrawer() {
        if (!importDrawerOverlay) return;
        importDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (fileInput) fileInput.value = '';
        if (fileNameText) fileNameText.textContent = 'Click or Drag CSV file here to upload';
        if (importStatusBox) {
            importStatusBox.style.display = 'none';
            importStatusBox.innerHTML = '';
        }
        if (submitImportDrawerBtn) {
            submitImportDrawerBtn.disabled = false;
            submitImportDrawerBtn.innerHTML = 'Upload &amp; Import';
        }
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

    if (dropzone && fileInput) {
        dropzone.addEventListener('click', () => fileInput.click());

        fileInput.addEventListener('change', function () {
            if (this.files && this.files[0] && fileNameText) {
                fileNameText.textContent = 'Selected: ' + this.files[0].name;
                if (importStatusBox) importStatusBox.style.display = 'none';
            }
        });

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
                if (importStatusBox) importStatusBox.style.display = 'none';
            }
        });
    }

    if (submitImportDrawerBtn) {
        submitImportDrawerBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                if (typeof showToast === 'function') {
                    showToast('Please select a CSV file to import.', 'warning');
                }
                return;
            }

            const file = fileInput.files[0];
            const fileName = file.name.toLowerCase();
            if (!fileName.endsWith('.csv') && !fileName.endsWith('.txt')) {
                if (typeof showToast === 'function') {
                    showToast('Only .csv files are supported. Please convert your file to CSV.', 'error');
                }
                return;
            }

            submitImportDrawerBtn.disabled = true;
            submitImportDrawerBtn.innerHTML = 'Importing Data...';

            if (importStatusBox) {
                importStatusBox.style.display = 'block';
                importStatusBox.style.background = '#f1f5f9';
                importStatusBox.style.color = '#334155';
                importStatusBox.style.border = '1px solid #cbd5e1';
                importStatusBox.innerHTML = '<strong>Processing CSV file...</strong> Reading customer rows and writing to database.';
            }

            const formData = new FormData();
            formData.append('file', file);
            formData.append('update_existing', importUpdateExisting && importUpdateExisting.checked ? '1' : '0');

            fetch('viros_api/viros_customers.php?action=import', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status) {
                    if (importStatusBox) {
                        importStatusBox.style.display = 'block';
                        importStatusBox.style.background = '#ecfdf5';
                        importStatusBox.style.color = '#065f46';
                        importStatusBox.style.border = '1px solid #a7f3d0';

                        let errHtml = '';
                        if (data.errors && data.errors.length > 0) {
                            errHtml = '<div style="margin-top:6px; font-size:10.5px; color:#b91c1c;">' + data.errors.slice(0, 5).join('<br>') + '</div>';
                        }
                        importStatusBox.innerHTML = `<strong>Success!</strong> ${data.message}${errHtml}`;
                    }

                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Customers imported successfully!', 'success');
                    }

                    setTimeout(function () {
                        closeImportDrawer();
                        window.location.reload();
                    }, 1200);
                } else {
                    if (importStatusBox) {
                        importStatusBox.style.display = 'block';
                        importStatusBox.style.background = '#fef2f2';
                        importStatusBox.style.color = '#991b1b';
                        importStatusBox.style.border = '1px solid #fecaca';
                        importStatusBox.innerHTML = `<strong>Import Failed:</strong> ${data.message || 'Unknown error occurred.'}`;
                    }

                    if (typeof showToast === 'function') {
                        showToast(data.message || 'CSV Import failed.', 'error');
                    }
                    submitImportDrawerBtn.disabled = false;
                    submitImportDrawerBtn.innerHTML = 'Upload &amp; Import';
                }
            })
            .catch(err => {
                console.error('Import error:', err);
                if (importStatusBox) {
                    importStatusBox.style.display = 'block';
                    importStatusBox.style.background = '#fef2f2';
                    importStatusBox.style.color = '#991b1b';
                    importStatusBox.style.border = '1px solid #fecaca';
                    importStatusBox.innerHTML = '<strong>Connection Error:</strong> Could not connect to the server. Please try again.';
                }
                if (typeof showToast === 'function') {
                    showToast('Server error while importing customers.', 'error');
                }
                submitImportDrawerBtn.disabled = false;
                submitImportDrawerBtn.innerHTML = 'Upload &amp; Import';
            });
        });
    }

    // Keyboard ESC to close any open drawer
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeDrawer();
            closeViewDrawer();
            closeImportDrawer();
        }
    });
});

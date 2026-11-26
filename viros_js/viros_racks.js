/**
 * iEMS - RM Store Rack Master JS
 * File: viros_js/viros_racks.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const rackDrawerOverlay = document.getElementById('rackDrawerOverlay');
    const rackForm = document.getElementById('rackForm');
    const drawerTitle = document.getElementById('drawerTitle');

    const searchInput = document.getElementById('rackSearchInput');
    const zoneFilter = document.getElementById('zoneFilter');
    const statusFilter = document.getElementById('statusFilter');
    const resetBtn = document.getElementById('resetFiltersBtn');
    const rackTableBody = document.getElementById('rackTableBody');
    const paginationInfo = document.getElementById('paginationInfo');

    function toast(msg, type = 'success') {
        if (typeof showToast === 'function') showToast(msg, type);
        else console.log(`[Toast ${type}]: ${msg}`);
    }

    function openRackDrawer(mode = 'add', rack = null) {
        if (!rackDrawerOverlay) return;
        rackDrawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';

        if (mode === 'edit' && rack) {
            if (drawerTitle) drawerTitle.textContent = `Edit Rack (${rack.rack_code})`;
            document.getElementById('rackId').value = rack.id;
            document.getElementById('rackCode').value = rack.rack_code || '';
            document.getElementById('rackName').value = rack.rack_name || '';
            document.getElementById('zoneName').value = rack.zone_name || '';
            document.getElementById('shelfCount').value = rack.shelf_count || 4;
            document.getElementById('rackStatus').value = (rack.status || 'active').toLowerCase();
            document.getElementById('rackRemarks').value = rack.remarks || '';
        } else {
            if (drawerTitle) drawerTitle.textContent = 'Add Store Rack';
            if (rackForm) rackForm.reset();
            document.getElementById('rackId').value = '';
            document.getElementById('shelfCount').value = '4';
            document.getElementById('rackStatus').value = 'active';
        }
        if (window.VirosDropdown && rackForm) window.VirosDropdown.sync(rackForm);
    }

    function closeRackDrawer() {
        if (rackDrawerOverlay) rackDrawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('addRackBtn')?.addEventListener('click', () => openRackDrawer('add'));
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeRackDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeRackDrawer);
    rackDrawerOverlay?.addEventListener('click', e => { if (e.target === rackDrawerOverlay) closeRackDrawer(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeRackDrawer(); });

    if (rackForm) {
        rackForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const btn = document.getElementById('saveRackBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

            fetch('viros_api/viros_racks.php?action=save', {
                method: 'POST',
                body: new FormData(rackForm)
            })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeRackDrawer();
                    setTimeout(() => location.reload(), 500);
                } else {
                    toast(res.message || 'Failed to save rack.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Save Rack'; } });
        });
    }

    if (rackTableBody) {
        rackTableBody.addEventListener('click', function (e) {
            const tr = e.target.closest('tr');
            if (!tr || tr.classList.contains('empty-state-row')) return;
            const rk = JSON.parse(tr.dataset.rack || '{}');

            if (e.target.closest('.btn-edit')) {
                openRackDrawer('edit', rk);
            } else if (e.target.closest('.btn-delete')) {
                if (!confirm(`Delete Rack "${rk.rack_code}"?`)) return;
                const fd = new FormData();
                fd.append('id', rk.id);
                fetch('viros_api/viros_racks.php?action=delete', { method: 'POST', body: fd })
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
        });
    }

    function filterRows() {
        if (!rackTableBody) return;
        const q = (searchInput?.value || '').trim().toLowerCase();
        const zone = (zoneFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();

        const rows = Array.from(rackTableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let count = 0;
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rZone = (tr.dataset.zone || '').toLowerCase();
            const rSt = (tr.dataset.status || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!zone || rZone === zone) && (!st || rSt === st);
            tr.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (paginationInfo) {
            paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> Racks`;
        }
    }

    searchInput?.addEventListener('input', filterRows);
    zoneFilter?.addEventListener('change', filterRows);
    statusFilter?.addEventListener('change', filterRows);
    resetBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (zoneFilter) zoneFilter.value = '';
        if (statusFilter) statusFilter.value = '';
        if (window.VirosDropdown) window.VirosDropdown.sync(document);
        filterRows();
    });
});

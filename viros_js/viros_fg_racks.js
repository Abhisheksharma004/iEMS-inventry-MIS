/**
 * iEMS - FG Store Rack Master JS
 * File: viros_js/viros_fg_racks.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const drawerOverlay = document.getElementById('rackDrawerOverlay');
    const rackForm      = document.getElementById('rackForm');
    const searchInput   = document.getElementById('rackSearchInput');
    const zoneFilter    = document.getElementById('zoneFilter');
    const statusFilter  = document.getElementById('statusFilter');
    const resetBtn      = document.getElementById('resetFiltersBtn');
    const tableBody     = document.getElementById('rackTableBody');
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

    function openDrawer(mode = 'add', data = null) {
        if (!drawerOverlay) return;
        rackForm?.reset();
        document.getElementById('rackId').value = '0';
        document.getElementById('rackStatus').value = 'active';
        document.getElementById('drawerTitle').textContent = mode === 'edit' ? 'Edit FG Rack' : 'Add FG Rack';

        if (mode === 'edit' && data) {
            document.getElementById('rackId').value = data.id;
            document.getElementById('rackCode').value = data.rack_code || '';
            document.getElementById('rackName').value = data.rack_name || '';
            document.getElementById('zoneName').value = data.zone_name || '';
            document.getElementById('rackStatus').value = (data.status || 'active').toLowerCase();
            document.getElementById('rackRemarks').value = data.remarks || '';
        }
        if (window.VirosDropdown && rackForm) window.VirosDropdown.sync(rackForm);
        drawerOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('rackCode')?.focus(), 100);
    }

    function closeDrawer() {
        if (drawerOverlay) drawerOverlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.getElementById('addFgRackBtn')?.addEventListener('click', () => openDrawer('add'));
    document.getElementById('closeDrawerBtn')?.addEventListener('click', closeDrawer);
    document.getElementById('cancelDrawerBtn')?.addEventListener('click', closeDrawer);
    drawerOverlay?.addEventListener('click', e => { if (e.target === drawerOverlay) closeDrawer(); });

    rackForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('saveRackBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

        fetch('viros_api/viros_fg_racks.php?action=save', { method: 'POST', body: new FormData(rackForm) })
            .then(r => r.json())
            .then(res => {
                if (res.status) {
                    toast(res.message, 'success');
                    closeDrawer();
                    setTimeout(() => location.reload(), 550);
                } else {
                    toast(res.message || 'Save failed.', 'error');
                }
            })
            .catch(() => toast('Network error.', 'error'))
            .finally(() => { if (btn) { btn.disabled = false; btn.textContent = 'Save FG Rack'; } });
    });

    function renderCode128Svg(text, height = 42) {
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
        const str = String(text || 'FG');
        let codes = [104], sum = 104;
        for (let i = 0; i < str.length; i++) {
            const c = Math.max(0, Math.min(95, str.charCodeAt(i) - 32));
            codes.push(c);
            sum += c * (i + 1);
        }
        codes.push(sum % 103); codes.push(106);
        const bits = codes.map(c => patterns[c]).join('');
        const quiet = 10, totalW = bits.length + quiet * 2;
        let bars = '';
        for (let i = 0; i < bits.length; i++) {
            if (bits[i] === '1') bars += `<rect x="${quiet + i}" y="0" width="1" height="${height}" fill="#111827"/>`;
        }
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${totalW} ${height}" width="200" height="${height}" shape-rendering="crispEdges">${bars}</svg>`;
    }

    function printRackBarcode(rk) {
        const w = window.open('', '_blank', 'width=420,height=300');
        if (!w) return;
        const svg = renderCode128Svg(rk.rack_code, 46);
        w.document.write(`
            <!DOCTYPE html><html><head><title>FG Rack - ${escHtml(rk.rack_code)}</title>
            <style>body{font-family:Arial,sans-serif;text-align:center;padding:24px;} .code{font-family:monospace;font-size:18px;font-weight:bold;margin-top:6px;} .sub{font-size:12px;color:#4b5563;margin-top:3px;}</style>
            </head><body>
            <div style="border:2px solid #111827;padding:16px;border-radius:6px;display:inline-block;">
                <div style="font-size:11px;font-weight:bold;text-transform:uppercase;margin-bottom:8px;">FG STORE RACK LOCATION</div>
                ${svg}
                <div class="code">${escHtml(rk.rack_code)}</div>
                <div class="sub">${escHtml(rk.rack_name)}${rk.zone_name ? ' &bull; ' + escHtml(rk.zone_name) : ''}</div>
            </div>
            <script>window.onload=function(){window.print();};<\/script></body></html>
        `);
        w.document.close();
    }

    tableBody?.addEventListener('click', function (e) {
        const tr = e.target.closest('tr');
        if (!tr || tr.classList.contains('empty-state-row')) return;
        const rk = JSON.parse(tr.dataset.rack || '{}');
        if (e.target.closest('.btn-edit')) {
            openDrawer('edit', rk);
        } else if (e.target.closest('.btn-print-rack')) {
            printRackBarcode(rk);
        } else if (e.target.closest('.btn-delete')) {
            if (!confirm(`Delete FG Rack "${rk.rack_code}"?`)) return;
            const fd = new FormData();
            fd.append('id', rk.id);
            fetch('viros_api/viros_fg_racks.php?action=delete', { method: 'POST', body: fd })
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
        const zn = (zoneFilter?.value || '').trim().toLowerCase();
        const st = (statusFilter?.value || '').trim().toLowerCase();
        const rows = Array.from(tableBody.querySelectorAll('tr:not(.empty-state-row)'));
        let count = 0;
        rows.forEach(tr => {
            const txt = tr.textContent.toLowerCase();
            const rZn = (tr.dataset.zone || '').toLowerCase();
            const rSt = (tr.dataset.status || '').toLowerCase();
            const match = (!q || txt.includes(q)) && (!zn || rZn === zn) && (!st || rSt === st);
            tr.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (paginationInfo) paginationInfo.innerHTML = `Showing <strong>${count}</strong> of <strong>${rows.length}</strong> FG Racks`;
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

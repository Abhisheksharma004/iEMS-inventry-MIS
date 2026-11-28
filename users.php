<?php
$page_title = "Users & Roles";
$extra_css  = ['viros_css/viros_customers.css'];

require_once 'viros_config/viros_db.php';
require_once 'viros_includes/viros_rbac.php';

sqlsrv_query($conn, "IF COL_LENGTH('dbo.ve_users', 'allowed_pages') IS NULL ALTER TABLE dbo.ve_users ADD [allowed_pages] NVARCHAR(MAX) NULL; IF COL_LENGTH('dbo.ve_users', 'user_status') IS NULL ALTER TABLE dbo.ve_users ADD [user_status] VARCHAR(20) NOT NULL DEFAULT 'active';");

$uStmt = sqlsrv_query($conn, "SELECT id, username, email, name, department, designation, role, ISNULL(user_status, 'active') AS user_status, allowed_pages, ISNULL(login_count, 0) AS login_count FROM dbo.ve_users ORDER BY id ASC");
$users = [];
$totUsers = 0; $adminCnt = 0; $staffCnt = 0; $totLogins = 0;
while ($uStmt && $r = sqlsrv_fetch_array($uStmt, SQLSRV_FETCH_ASSOC)) {
    $users[] = $r;
    $totUsers++;
    $totLogins += (int)$r['login_count'];
    if (stripos($r['role'] ?? '', 'admin') !== false) $adminCnt++;
    else $staffCnt++;
}

include_once 'viros_includes/viros_header.php';
?>

    <main class="erp-body">
        <div class="cust-page-container">

            <div class="cust-action-bar">
                <div class="cust-breadcrumb-wrap">
                    <a href="dashboard.php" class="cust-breadcrumb-link">Home</a>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-link">Settings</span>
                    <span class="cust-breadcrumb-separator">/</span>
                    <span class="cust-breadcrumb-current">Users &amp; Roles (RBAC)</span>
                    <span class="cust-badge-count"><?= number_format($totUsers) ?> Users</span>
                </div>
                <div class="cust-action-buttons">
                    <button type="button" class="cust-btn cust-btn-secondary" onclick="location.reload();"><span>Refresh</span></button>
                    <button type="button" class="cust-btn cust-btn-primary" id="openAddUserBtn"><span>+ Add User</span></button>
                </div>
            </div>

            <div class="cust-stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Total Users</span><div class="cust-stat-val-row"><span class="cust-stat-value"><?= number_format($totUsers) ?></span><span class="cust-stat-badge badge-neutral">Active</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Administrators</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#1e40af;"><?= number_format($adminCnt) ?></span><span class="cust-stat-badge badge-up">Full Access</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Operators &amp; Staff</span><div class="cust-stat-val-row"><span class="cust-stat-value"><?= number_format($staffCnt) ?></span><span class="cust-stat-badge badge-neutral">Floor / QC</span></div></div></div>
                <div class="cust-stat-card"><div class="cust-stat-info"><span class="cust-stat-label">Total Logins</span><div class="cust-stat-val-row"><span class="cust-stat-value" style="color:#16a34a;"><?= number_format($totLogins) ?></span><span class="cust-stat-badge badge-up">Sessions</span></div></div></div>
            </div>

            <div class="cust-filter-card">
                <div class="cust-filter-left">
                    <div class="cust-search-box">
                        <span class="cust-search-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg></span>
                        <input type="text" class="cust-search-input" id="userSearchInput" placeholder="Search Username, Name, Department, Role...">
                    </div>
                </div>
                <div class="cust-filter-right"><button type="button" class="cust-btn cust-btn-secondary" id="resetFiltersBtn">Reset</button></div>
            </div>

            <div class="cust-table-card">
                <div class="cust-table-wrap">
                    <table class="cust-table" id="usersTable">
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Full Name</th>
                                <th>Email</th>
                                <th>Department</th>
                                <th>Designation</th>
                                <th>Role</th>
                                <th>Page Access</th>
                                <th>Status</th>
                                <th>Logins</th>
                                <th class="col-actions">Action</th>
                            </tr>
                        </thead>
                        <tbody id="usersTableBody">
                            <?php foreach ($users as $u):
                                $isAdm = stripos($u['role'] ?? '', 'admin') !== false;
                                $ust   = strtolower($u['user_status'] ?? 'active');
                                $isSelf = ((int)$u['id'] === intval($_SESSION['user_id'] ?? 0));
                                $ap = !empty($u['allowed_pages']) ? json_decode($u['allowed_pages'], true) : null;
                                $accessText = $isAdm || (is_array($ap) && in_array('*', $ap, true)) ? 'Full Access' : (is_array($ap) ? count($ap) . ' Pages' : 'Dashboard Only');
                            ?>
                            <tr>
                                <td style="white-space:nowrap;font-family:monospace;font-weight:700;"><?= htmlspecialchars($u['username']) ?></td>
                                <td style="white-space:nowrap;font-weight:500;"><?= htmlspecialchars($u['name']) ?></td>
                                <td style="white-space:nowrap;color:#64748b;"><?= htmlspecialchars($u['email'] ?: '-') ?></td>
                                <td style="white-space:nowrap;"><?= htmlspecialchars($u['department'] ?: '-') ?></td>
                                <td style="white-space:nowrap;color:#475569;"><?= htmlspecialchars($u['designation'] ?: '-') ?></td>
                                <td style="white-space:nowrap;"><span class="cust-badge <?= $isAdm ? 'badge-active' : 'badge-neutral' ?>"><?= htmlspecialchars($u['role'] ?: 'Operator') ?></span></td>
                                <td style="white-space:nowrap;font-weight:600;color:<?= $isAdm ? '#16a34a' : '#1e40af' ?>;"><?= htmlspecialchars($accessText) ?></td>
                                <td style="white-space:nowrap;"><span class="cust-badge <?= $ust === 'active' ? 'badge-active' : 'badge-on-hold' ?>"><span class="cust-badge-dot"></span> <?= ucfirst($ust) ?></span></td>
                                <td style="white-space:nowrap;"><?= (int)$u['login_count'] ?></td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <button type="button" class="cust-row-btn btn-edit-user"
                                            data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES) ?>' title="Edit User">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                    </button>
                                    <?php if (!$isSelf): ?>
                                    <button type="button" class="cust-row-btn btn-toggle-user"
                                            data-id="<?= (int)$u['id'] ?>"
                                            data-next="<?= $ust === 'active' ? 'inactive' : 'active' ?>"
                                            data-name="<?= htmlspecialchars($u['username']) ?>"
                                            title="<?= $ust === 'active' ? 'Deactivate User' : 'Activate User' ?>">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"></path><line x1="12" y1="2" x2="12" y2="12"></line></svg>
                                    </button>
                                    <button type="button" class="cust-row-btn btn-delete-user"
                                            data-id="<?= (int)$u['id'] ?>"
                                            data-name="<?= htmlspecialchars($u['username']) ?>"
                                            style="color:#dc2626;" title="Delete User">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="cust-pagination-bar"><span class="cust-page-info" id="paginationInfo">Showing <strong><?= count($users) ?></strong> Users</span></div>
            </div>

        </div>
    </main>

    <!-- User Drawer -->
    <div class="cust-drawer-overlay" id="userDrawerOverlay">
        <div class="cust-drawer" style="max-width: 760px; width: 96%;">
            <div class="cust-drawer-header">
                <div class="cust-drawer-title-group"><span class="cust-drawer-title" id="userDrawerTitle">Add User</span></div>
                <button type="button" class="cust-drawer-close" id="closeUserDrawerBtn">&times;</button>
            </div>
            <div class="cust-drawer-body cust-form-simple-body">
                <input type="hidden" id="uId" value="0">
                <div class="cust-form-block">
                    <div class="cust-form-block-header">Account &amp; Role Details</div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group"><label class="cust-form-label" for="uUsername">Username <span class="req">*</span></label><input type="text" class="cust-form-input" id="uUsername"></div>
                        <div class="cust-form-group"><label class="cust-form-label" for="uName">Full Name <span class="req">*</span></label><input type="text" class="cust-form-input" id="uName"></div>
                    </div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group"><label class="cust-form-label" for="uEmail">Email</label><input type="email" class="cust-form-input" id="uEmail"></div>
                        <div class="cust-form-group"><label class="cust-form-label" for="uRole">Role <span class="req">*</span></label>
                            <select class="cust-form-select" id="uRole">
                                <option value="Admin">Admin</option>
                                <option value="Manager">Plant / Production Manager</option>
                                <option value="Supervisor">Floor Supervisor</option>
                                <option value="Engineer">Process / Production Engineer</option>
                                <option value="Quality">Quality (IQC / PDI)</option>
                                <option value="Store">RM Store</option>
                                <option value="Packing">Packing &amp; FG</option>
                                <option value="Dispatch">Dispatch &amp; Gate Pass</option>
                                <option value="Operator">Line Operator</option>
                                <option value="Viewer">MIS / Viewer</option>
                                <option value="smt_apk">smt_apk</option>
                                <option value="mi_apk">mi_apk</option>
                                <option value="rm_apk">rm_apk</option>
                                <option value="iqc_apk">iqc_apk</option>
                                <option value="fg_apk">fg_apk</option>
                            </select>
                        </div>
                    </div>
                    <div class="cust-form-row" style="margin-bottom:10px;">
                        <div class="cust-form-group"><label class="cust-form-label" for="uDept">Department</label><input type="text" class="cust-form-input" id="uDept" placeholder="SMT / MI / QC / Store"></div>
                        <div class="cust-form-group"><label class="cust-form-label" for="uDesig">Designation</label><input type="text" class="cust-form-input" id="uDesig" placeholder="Engineer / Lead"></div>
                    </div>
                    <div class="cust-form-row">
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="uPass">Password <span id="uPassHint" style="font-weight:400;color:#64748b;">(required)</span></label>
                            <input type="password" class="cust-form-input" id="uPass" placeholder="Enter password...">
                        </div>
                        <div class="cust-form-group">
                            <label class="cust-form-label" for="uConfirmPass">Confirm Password</label>
                            <input type="password" class="cust-form-input" id="uConfirmPass" placeholder="Re-enter password...">
                        </div>
                    </div>
                    <div class="cust-form-group" style="margin-top:10px;">
                        <label class="cust-form-label" for="uStatus">Account Status</label>
                        <select class="cust-form-select" id="uStatus">
                            <option value="active">Active (Login Allowed)</option>
                            <option value="inactive">Inactive (Login Blocked)</option>
                        </select>
                    </div>
                </div>

                <div class="cust-form-block">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                        <div class="cust-form-block-header" style="margin-bottom:0;">Page Access Permissions</div>
                        <div style="display:flex;gap:6px;">
                            <button type="button" class="cust-btn cust-btn-secondary" id="rbacSelectAllBtn" style="height:24px;font-size:10.5px;padding:0 9px;">Select All</button>
                            <button type="button" class="cust-btn cust-btn-secondary" id="rbacClearAllBtn" style="height:24px;font-size:10.5px;padding:0 9px;">Clear All</button>
                        </div>
                    </div>
                    <div id="rbacAdminNote" style="display:none;padding:8px 10px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:5px;color:#166534;font-size:11px;margin-bottom:8px;">
                        <strong>Admin Role:</strong> Full access to all ERP pages is enabled automatically.
                    </div>
                    <div id="rbacPageGrid" style="display:grid;grid-template-columns:repeat(2, 1fr);gap:10px;max-height:260px;overflow-y:auto;padding-right:4px;">
                        <?php foreach (viros_get_page_groups() as $grpName => $grpPages): ?>
                        <div class="rbac-group-card" style="border:1px solid #e2e8f0;border-radius:6px;padding:8px 10px;background:#f8fafc;">
                            <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e2e8f0;padding-bottom:4px;margin-bottom:6px;">
                                <strong style="font-size:11px;color:#0f172a;"><?= htmlspecialchars($grpName) ?></strong>
                                <label style="font-size:10px;color:#475569;cursor:pointer;display:flex;align-items:center;gap:4px;">
                                    <input type="checkbox" class="rbac-grp-toggle"> All
                                </label>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:4px;">
                                <?php foreach ($grpPages as $pFile => $pLabel): ?>
                                <label style="font-size:11px;color:#334155;cursor:pointer;display:flex;align-items:center;gap:6px;">
                                    <input type="checkbox" class="rbac-page-chk" value="<?= htmlspecialchars($pFile) ?>">
                                    <span><?= htmlspecialchars($pLabel) ?></span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="cust-drawer-footer">
                <button type="button" class="cust-btn cust-btn-secondary" id="cancelUserDrawerBtn">Cancel</button>
                <button type="button" class="cust-btn cust-btn-primary" id="saveUserBtn">Save User</button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const ov = document.getElementById('userDrawerOverlay');
        const searchIn = document.getElementById('userSearchInput');
        const tbody = document.getElementById('usersTableBody');
        const roleSel = document.getElementById('uRole');
        const pageGrid = document.getElementById('rbacPageGrid');
        const adminNote = document.getElementById('rbacAdminNote');
        function toast(m, t = 'success') { if (typeof showToast === 'function') showToast(m, t); }

        function syncAdminNote() {
            const isAdm = (roleSel.value || '').toLowerCase().includes('admin');
            adminNote.style.display = isAdm ? 'block' : 'none';
            pageGrid.style.opacity = isAdm ? '0.55' : '1';
            if (isAdm) {
                pageGrid.querySelectorAll('.rbac-page-chk, .rbac-grp-toggle').forEach(c => { c.checked = true; });
            }
        }

        function syncGroupToggles() {
            pageGrid.querySelectorAll('.rbac-group-card').forEach(card => {
                const chks = Array.from(card.querySelectorAll('.rbac-page-chk'));
                const grp  = card.querySelector('.rbac-grp-toggle');
                if (grp) grp.checked = chks.length > 0 && chks.every(c => c.checked);
            });
        }

        pageGrid.querySelectorAll('.rbac-grp-toggle').forEach(tog => {
            tog.addEventListener('change', function () {
                this.closest('.rbac-group-card').querySelectorAll('.rbac-page-chk').forEach(c => { c.checked = this.checked; });
            });
        });
        pageGrid.querySelectorAll('.rbac-page-chk').forEach(c => c.addEventListener('change', syncGroupToggles));
        roleSel?.addEventListener('change', syncAdminNote);

        document.getElementById('rbacSelectAllBtn')?.addEventListener('click', () => {
            pageGrid.querySelectorAll('.rbac-page-chk, .rbac-grp-toggle').forEach(c => { c.checked = true; });
        });
        document.getElementById('rbacClearAllBtn')?.addEventListener('click', () => {
            pageGrid.querySelectorAll('.rbac-page-chk, .rbac-grp-toggle').forEach(c => { c.checked = false; });
        });

        function openUserDrawer(u = null) {
            document.getElementById('uId').value = u ? u.id : 0;
            document.getElementById('userDrawerTitle').textContent = u ? `Edit User — ${u.username}` : 'Add New User';
            document.getElementById('uUsername').value = u ? u.username : '';
            document.getElementById('uName').value = u ? u.name : '';
            document.getElementById('uEmail').value = u ? (u.email || '') : '';
            document.getElementById('uRole').value = u ? (u.role || 'Operator') : 'Operator';
            document.getElementById('uDept').value = u ? (u.department || '') : '';
            document.getElementById('uDesig').value = u ? (u.designation || '') : '';
            document.getElementById('uStatus').value = u ? (u.user_status || 'active') : 'active';
            document.getElementById('uPass').value = '';
            document.getElementById('uConfirmPass').value = '';
            document.getElementById('uPassHint').textContent = u ? '(leave blank to keep)' : '(required)';

            let allowed = ['dashboard.php'];
            if (u && u.allowed_pages) {
                try { allowed = JSON.parse(u.allowed_pages) || ['dashboard.php']; } catch (e) {}
            }
            const isAll = allowed.includes('*');
            pageGrid.querySelectorAll('.rbac-page-chk').forEach(c => {
                c.checked = isAll || allowed.includes(c.value);
            });
            syncGroupToggles();
            syncAdminNote();

            if (window.VirosDropdown) window.VirosDropdown.sync(ov);
            ov.classList.add('open'); document.body.style.overflow = 'hidden';
        }
        function closeUserDrawer() { ov.classList.remove('open'); document.body.style.overflow = ''; }

        document.getElementById('openAddUserBtn')?.addEventListener('click', () => openUserDrawer(null));
        document.getElementById('closeUserDrawerBtn')?.addEventListener('click', closeUserDrawer);
        document.getElementById('cancelUserDrawerBtn')?.addEventListener('click', closeUserDrawer);
        document.querySelectorAll('.btn-edit-user').forEach(b => b.addEventListener('click', () => openUserDrawer(JSON.parse(b.dataset.user))));

        document.getElementById('saveUserBtn')?.addEventListener('click', () => {
            const uid = parseInt(document.getElementById('uId').value || '0', 10);
            const pass = document.getElementById('uPass').value;
            const cpass = document.getElementById('uConfirmPass').value;
            if (uid === 0 && !pass) { toast('Password is required for new user.', 'error'); return; }
            if ((pass || cpass) && pass !== cpass) { toast('Password and Confirm Password do not match.', 'error'); return; }

            const pages = Array.from(pageGrid.querySelectorAll('.rbac-page-chk:checked')).map(c => c.value);
            const fd = new FormData();
            fd.append('id', uid);
            fd.append('username', document.getElementById('uUsername').value);
            fd.append('name', document.getElementById('uName').value);
            fd.append('email', document.getElementById('uEmail').value);
            fd.append('role', document.getElementById('uRole').value);
            fd.append('department', document.getElementById('uDept').value);
            fd.append('designation', document.getElementById('uDesig').value);
            fd.append('user_status', document.getElementById('uStatus').value);
            fd.append('password', pass);
            fd.append('confirm_password', cpass);
            fd.append('allowed_pages', JSON.stringify(pages));
            fetch('viros_api/viros_settings.php?action=save_user', { method: 'POST', body: fd })
                .then(r => r.json()).then(res => {
                    if (res.status) { toast(res.message, 'success'); closeUserDrawer(); setTimeout(() => location.reload(), 500); }
                    else toast(res.message || 'Save failed.', 'error');
                });
        });

        document.querySelectorAll('.btn-toggle-user').forEach(btn => {
            btn.addEventListener('click', function () {
                const next = this.dataset.next;
                if (!confirm(`Mark user "${this.dataset.name}" as ${next.toUpperCase()}?`)) return;
                const fd = new FormData();
                fd.append('id', this.dataset.id);
                fd.append('user_status', next);
                fetch('viros_api/viros_settings.php?action=toggle_user_status', { method: 'POST', body: fd })
                    .then(r => r.json()).then(res => {
                        if (res.status) { toast(res.message, 'success'); setTimeout(() => location.reload(), 450); }
                        else toast(res.message || 'Update failed.', 'error');
                    });
            });
        });

        document.querySelectorAll('.btn-delete-user').forEach(btn => {
            btn.addEventListener('click', function () {
                if (!confirm(`Permanently delete user "${this.dataset.name}"?`)) return;
                const fd = new FormData();
                fd.append('id', this.dataset.id);
                fetch('viros_api/viros_settings.php?action=delete_user', { method: 'POST', body: fd })
                    .then(r => r.json()).then(res => {
                        if (res.status) { toast(res.message, 'success'); setTimeout(() => location.reload(), 450); }
                        else toast(res.message || 'Delete failed.', 'error');
                    });
            });
        });

        function filterRows() {
            const q = (searchIn?.value || '').trim().toLowerCase();
            const rows = Array.from(tbody?.querySelectorAll('tr') || []);
            rows.forEach(tr => tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none');
        }
        searchIn?.addEventListener('input', filterRows);
        document.getElementById('resetFiltersBtn')?.addEventListener('click', () => { if (searchIn) searchIn.value = ''; filterRows(); });
    });
    </script>

<?php include_once 'viros_includes/viros_footer.php'; ?>

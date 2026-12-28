<?php
/**
 * USER MANAGEMENT TAB
 */
$role_opts = $roles_data;
$status_opts = ['active'=>'Aktif','inactive'=>'Nonaktif','locked'=>'Dikunci'];
$outletRows = [];
$outletResult = getDbConnection()->query("SELECT id, code, name, type FROM locations WHERE type IN ('outlet','vm') AND COALESCE(status,'active')='active' ORDER BY type, code");
if ($outletResult) {
    while ($outlet = $outletResult->fetch_assoc()) $outletRows[] = $outlet;
}
?>

<div class="page-header">
    <div class="page-header-left">
        <h1>Manajemen Akun</h1>
        <p>Kelola pengguna, role, hak akses sistem, dan akun kasir outlet</p>
    </div>
    <div class="page-header-right">
        <button class="btn btn-primary" onclick="openCreateUser()" id="btn-create-user">+ Tambah User</button>
    </div>
</div>

<div class="card">
    <div style="padding:14px 18px 0; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <strong style="font-size:13px; letter-spacing:.04em; text-transform:uppercase; color:var(--text-muted);">Kelola Akun Operasional</strong>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <span class="badge badge-navy">Kasir Outlet: <?= count(array_filter($users_data, fn($u) => ($u['role_name'] ?? '') === 'kasir')) ?></span>
            <span class="badge badge-neutral">Staf Gudang: <?= count(array_filter($users_data, fn($u) => ($u['role_name'] ?? '') === 'staf_gudang')) ?></span>
        </div>
    </div>
    <div class="table-wrap">
    <table class="data-table m-cards" data-m-title="2" data-m-hide="1">
        <thead>
            <tr>
                <th>#</th>
                <th>Nama</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Login terakhir</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($users_data)): ?>
        <tr><td colspan="8" style="text-align:center;padding:32px;color:var(--text-muted);">Belum ada akun pengguna.</td></tr>
        <?php endif; ?>
        <?php foreach ($users_data as $i => $u):
            $status_badge = ['active'=>'success','inactive'=>'neutral','locked'=>'danger'][$u['status']] ?? 'neutral';
            $edit_payload = [
                'id'         => (int)$u['id'],
                'nama'       => $u['nama'],
                'username'   => $u['username'],
                'email'      => $u['email'],
                'role_id'    => (int)$u['role_id'],
                'status'     => $u['status'],
                'outlet_ids' => $u['outlet_ids'],
            ];
        ?>
        <tr>
            <td class="muted"><?= $i+1 ?></td>
            <td style="font-weight:600"><?= htmlspecialchars($u['nama']) ?></td>
            <td class="mono"><?= htmlspecialchars($u['username']) ?></td>
            <td class="muted"><?= htmlspecialchars($u['email'] ?: '-') ?></td>
            <td><span class="badge badge-navy"><?= htmlspecialchars(str_replace('_',' ',$u['role_name'])) ?></span></td>
            <td>
                <span class="badge badge-<?= $status_badge ?>">
                    <?= htmlspecialchars($status_opts[$u['status']] ?? $u['status']) ?>
                    <?php if ($u['login_attempts'] > 0): ?>
                    <span style="font-size:10px;opacity:.7">(<?= (int)$u['login_attempts'] ?>x gagal)</span>
                    <?php endif; ?>
                </span>
            </td>
            <td class="muted"><?= $u['last_login'] ? date('d/m/Y H:i', strtotime($u['last_login'])) : 'Belum pernah' ?></td>
            <td>
                <div style="display:flex;gap:6px;">
                    <button type="button" class="btn btn-outline btn-sm" data-user="<?= htmlspecialchars(json_encode($edit_payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES) ?>" onclick="openEditUser(JSON.parse(this.dataset.user))" id="btn-edit-user-<?= (int)$u['id'] ?>" style="display:inline-flex;align-items:center;gap:4px;">
                        <?= render_icon('edit', '', 13) ?>
                        <span>Edit</span>
                    </button>
                    <?php if ((int)$u['id'] !== (int)($_SESSION['admin_id']??-1)): ?>
                    <button type="button" class="btn btn-danger btn-sm" data-id="<?= (int)$u['id'] ?>" data-username="<?= htmlspecialchars($u['username'], ENT_QUOTES) ?>" onclick="deleteUser(this.dataset.id, this.dataset.username, this)" id="btn-del-user-<?= (int)$u['id'] ?>" title="Hapus Akun" aria-label="Hapus akun <?= htmlspecialchars($u['username'], ENT_QUOTES) ?>" style="display:inline-flex;align-items:center;">
                        <?= render_icon('trash', '', 13) ?>
                    </button>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- Roles & Hak Akses -->
<?php
$can_manage_roles = can('role.manage');
$own_role_id      = (int)($_SESSION['admin_role_id'] ?? 0);
$module_labels    = [
    'Dashboard'  => 'Dashboard',
    'Monitoring' => 'Monitoring',
    'Reporting'  => 'Pelaporan',
    'Control'    => 'Kontrol & Audit',
    'Management' => 'Manajemen Akun',
    'System'     => 'Sistem',
    'Master'     => 'Data Master',
];
$perm_groups = [];
foreach ($permissions_data as $perm) $perm_groups[$perm['module']][] = $perm;
$role_payload = [];
foreach ($roles_data as $role) {
    $role_payload[(int)$role['id']] = [
        'id'             => (int)$role['id'],
        'name'           => $role['name'],
        'description'    => $role['description'],
        'is_system'      => (int)$role['is_system'],
        'user_count'     => (int)$role['user_count'],
        'permission_ids' => array_values(array_map('intval', array_filter(explode(',', (string)$role['permission_ids']), 'strlen'))),
    ];
}
$role_page_data = [
    'roles'       => (object)$role_payload,
    'canManage'   => $can_manage_roles,
    'ownRoleId'   => $own_role_id,
    'lockedCodes' => ['role.manage', 'account.manage'],
    'fullRole'    => 'super_admin',
    'opsRoles'    => \App\Controllers\AdminController::OPERATIONAL_ROLES,
];
?>
<div style="margin-top:24px;">
<div class="card">
    <div class="card-header">
        <h3>
            <?= render_icon('approval', '', 16) ?>
            <span>Daftar Role Sistem & Hak Akses (RBAC)</span>
        </h3>
        <?php if ($can_manage_roles): ?>
        <div class="card-actions">
            <button type="button" class="btn btn-primary btn-sm" onclick="openRoleModal(0, 'create')" id="btn-create-role">+ Tambah Role</button>
        </div>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
    <table class="data-table role-table m-cards" data-m-title="1">
        <thead><tr><th>Role</th><th>Deskripsi</th><th>Izin</th><th>Tipe</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php if (empty($roles_data)): ?>
        <tr><td colspan="5" style="text-align:center;padding:28px;color:var(--text-muted);">Belum ada role terdaftar.</td></tr>
        <?php endif; ?>
        <?php foreach ($roles_data as $role):
            $rid       = (int)$role['id'];
            $rlabel    = str_replace('_', ' ', $role['name']);
            $view_mode = $can_manage_roles ? 'edit' : 'view';
        ?>
        <tr>
            <td>
                <div style="font-weight:600"><?= htmlspecialchars($rlabel) ?></div>
                <div class="role-user-count"><?= (int)$role['user_count'] ?> akun</div>
            </td>
            <td><?= htmlspecialchars($role['description']) ?></td>
            <td>
                <button type="button" class="badge badge-info role-perm-badge" onclick="openRoleModal(<?= $rid ?>, '<?= $view_mode ?>')" title="Lihat daftar izin" aria-label="Lihat izin role <?= htmlspecialchars($rlabel, ENT_QUOTES) ?>">
                    <?= (int)$role['perm_count'] ?> izin
                </button>
            </td>
            <td><?= $role['is_system'] ? '<span class="badge badge-navy">Sistem</span>' : '<span class="badge badge-neutral">Kustom</span>' ?></td>
            <td>
                <div style="display:flex;gap:6px;">
                    <?php if ($can_manage_roles): ?>
                    <button type="button" class="btn btn-outline btn-sm" onclick="openRoleModal(<?= $rid ?>, 'edit')" id="btn-edit-role-<?= $rid ?>" style="display:inline-flex;align-items:center;gap:4px;">
                        <?= render_icon('edit', '', 13) ?>
                        <span>Edit</span>
                    </button>
                    <?php if (!$role['is_system']): ?>
                    <button type="button" class="btn btn-danger btn-sm" onclick="deleteRole(<?= $rid ?>, this)" id="btn-del-role-<?= $rid ?>" title="Hapus Role" aria-label="Hapus role <?= htmlspecialchars($rlabel, ENT_QUOTES) ?>" style="display:inline-flex;align-items:center;">
                        <?= render_icon('trash', '', 13) ?>
                    </button>
                    <?php endif; ?>
                    <?php else: ?>
                    <button type="button" class="btn btn-outline btn-sm" onclick="openRoleModal(<?= $rid ?>, 'view')" id="btn-view-role-<?= $rid ?>" style="display:inline-flex;align-items:center;gap:4px;">
                        <?= render_icon('eye', '', 13) ?>
                        <span>Lihat</span>
                    </button>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- Modal Create/Edit User -->
<div class="modal-overlay" id="modal-user">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-user-title">
        <div class="modal-header">
            <h3 id="modal-user-title">Tambah User</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-user')" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="user-id">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Nama Lengkap <span class="required">*</span></label>
                    <input type="text" class="form-control" id="user-nama" placeholder="Nama lengkap">
                </div>
                <div class="form-group">
                    <label class="form-label">Username <span class="required">*</span></label>
                    <input type="text" class="form-control" id="user-username" placeholder="username">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" id="user-email" placeholder="email@domain.com">
                </div>
                <div class="form-group">
                    <label class="form-label">Password <span class="required" id="pw-required">*</span></label>
                    <input type="password" class="form-control" id="user-password" placeholder="Kosongkan untuk tidak ubah">
                    <span class="form-hint" id="pw-hint"></span>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Role <span class="required">*</span></label>
                    <select class="form-control" id="user-role-id">
                        <?php foreach ($roles_data as $r): ?>
                        <option value="<?= (int)$r['id'] ?>"><?= htmlspecialchars(str_replace('_',' ',$r['name'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select class="form-control" id="user-status">
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                        <option value="locked">Dikunci</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Outlet / VM Kasir</label>
                <div id="user-outlet-ids" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:8px;padding-top:6px;">
                    <?php foreach ($outletRows as $outlet): ?>
                    <label style="display:flex;align-items:center;gap:8px;font-size:12px;">
                        <input type="checkbox" class="user-outlet-checkbox" value="<?= (int)$outlet['id'] ?>">
                        <span><?= htmlspecialchars($outlet['code'] . ' - ' . $outlet['name']) ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <span class="form-hint">Pilih satu atau beberapa outlet/VM saat role adalah kasir.</span>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('modal-user')">Batal</button>
            <button type="button" class="btn btn-primary" id="btn-save-user" onclick="saveUser()">Simpan</button>
        </div>
    </div>
</div>

<!-- Modal Tambah/Edit/Lihat Role -->
<div class="modal-overlay" id="modal-role">
    <div class="modal modal-role" role="dialog" aria-modal="true" aria-labelledby="modal-role-title">
        <div class="modal-header">
            <h3 id="modal-role-title">Tambah Role</h3>
            <button type="button" class="modal-close" onclick="closeModal('modal-role')" aria-label="Tutup"><?= render_icon('close', '', 15) ?></button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="role-id">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="role-name">Nama Role <span class="required">*</span></label>
                    <input type="text" class="form-control mono" id="role-name" placeholder="contoh: kepala_outlet" maxlength="40" autocomplete="off" spellcheck="false">
                    <span class="form-hint" id="role-name-hint">Huruf kecil, angka, dan garis bawah. 3 sampai 40 karakter, diawali huruf.</span>
                </div>
                <div class="form-group">
                    <label class="form-label" for="role-description">Deskripsi <span class="required">*</span></label>
                    <input type="text" class="form-control" id="role-description" placeholder="Tugas atau cakupan role ini" maxlength="255">
                </div>
            </div>

            <div class="role-notice" id="role-notice" hidden>
                <span class="role-notice-icon"><?= render_icon('lock', '', 14) ?></span>
                <span id="role-notice-text"></span>
            </div>

            <div class="role-perm-head">
                <span class="form-label">Hak Akses <span class="required" id="role-perm-required">*</span></span>
                <span class="badge badge-primary" id="role-perm-counter" aria-live="polite">0 izin dipilih</span>
            </div>

            <div class="role-perm-groups" id="role-perm-groups">
                <?php foreach ($perm_groups as $module => $perms):
                    $gid    = 'role-group-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($module));
                    $glabel = $module_labels[$module] ?? $module;
                ?>
                <div class="role-perm-group" role="group" aria-labelledby="<?= $gid ?>-title">
                    <div class="role-perm-group-head">
                        <span class="role-perm-group-title" id="<?= $gid ?>-title"><?= htmlspecialchars($glabel) ?></span>
                        <span class="role-perm-group-count">0/<?= count($perms) ?></span>
                        <label class="role-perm-all">
                            <input type="checkbox" class="role-perm-all-cb" aria-label="Pilih semua izin <?= htmlspecialchars($glabel, ENT_QUOTES) ?>">
                            <span>Pilih semua</span>
                        </label>
                    </div>
                    <div class="role-perm-list">
                        <?php foreach ($perms as $perm): ?>
                        <label class="role-perm-item">
                            <input type="checkbox" class="role-perm-cb" value="<?= (int)$perm['id'] ?>" data-code="<?= htmlspecialchars($perm['code'], ENT_QUOTES) ?>">
                            <span class="role-perm-text">
                                <span class="role-perm-desc"><?= htmlspecialchars($perm['description'] ?: $perm['code']) ?></span>
                                <code class="role-perm-code"><?= htmlspecialchars($perm['code']) ?></code>
                            </span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" id="btn-cancel-role" onclick="closeModal('modal-role')">Batal</button>
            <button type="button" class="btn btn-primary" id="btn-save-role" onclick="saveRole()">Simpan</button>
        </div>
    </div>
</div>
<script type="application/json" id="role-page-data"><?= json_encode($role_page_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
<script>
let userMode = 'create';

function openCreateUser() {
    userMode = 'create';
    document.getElementById('modal-user-title').textContent = 'Tambah User Baru';
    document.getElementById('user-id').value = '';
    document.getElementById('user-nama').value = '';
    document.getElementById('user-username').value = '';
    document.getElementById('user-username').disabled = false;
    document.getElementById('user-email').value = '';
    document.getElementById('user-password').value = '';
    document.getElementById('pw-required').style.display = '';
    document.getElementById('pw-hint').textContent = '';
    document.getElementById('user-status').value = 'active';
    document.querySelectorAll('.user-outlet-checkbox').forEach((checkbox) => { checkbox.checked = false; });
    document.getElementById('modal-user').classList.add('open');
}

function openEditUser(u) {
    userMode = 'edit';
    document.getElementById('modal-user-title').textContent = 'Edit User: ' + u.username;
    document.getElementById('user-id').value = u.id;
    document.getElementById('user-nama').value = u.nama;
    document.getElementById('user-username').value = u.username;
    document.getElementById('user-username').disabled = true;
    document.getElementById('user-email').value = u.email || '';
    document.getElementById('user-password').value = '';
    document.getElementById('pw-required').style.display = 'none';
    document.getElementById('pw-hint').textContent = 'Kosongkan jika tidak ingin mengubah password';
    document.getElementById('user-role-id').value = u.role_id;
    document.getElementById('user-status').value = u.status;
    const assignedOutlets = String(u.outlet_ids || '').split(',').filter(Boolean);
    document.querySelectorAll('.user-outlet-checkbox').forEach((checkbox) => {
        checkbox.checked = assignedOutlets.includes(checkbox.value);
    });
    document.getElementById('modal-user').classList.add('open');
}

async function saveUser() {
    const params = {
        action: userMode === 'create' ? 'create_user' : 'update_user',
        user_id:   document.getElementById('user-id').value,
        nama:      document.getElementById('user-nama').value,
        username:  document.getElementById('user-username').value,
        email:     document.getElementById('user-email').value,
        password:  document.getElementById('user-password').value,
        role_id:   document.getElementById('user-role-id').value,
        outlet_ids: JSON.stringify(Array.from(document.querySelectorAll('.user-outlet-checkbox:checked')).map((checkbox) => checkbox.value)),
        status:    document.getElementById('user-status').value,
    };
    const btn = document.getElementById('btn-save-user');
    btn.disabled = true;
    btn.textContent = 'Menyimpan...';
    const res = await adminPost(params);
    btn.disabled = false;
    btn.textContent = 'Simpan';
    showToast(res.message, res.success ? 'success' : 'danger');
    if (res.success) { closeModal('modal-user'); setTimeout(() => location.reload(), 900); }
}

async function deleteUser(id, username, btn) {
    const ok = await customConfirm(`Hapus user "${username}"? Aksi ini tidak dapat dibatalkan.`, { title: 'Hapus User', type: 'danger', okText: 'Ya, Hapus' });
    if (!ok) return;
    if (btn) btn.disabled = true;
    const res = await adminPost({ action: 'delete_user', user_id: id });
    showToast(res.message, res.success ? 'success' : 'danger');
    if (res.success) {
        setTimeout(() => location.reload(), 900);
    } else if (btn) {
        btn.disabled = false;
    }
}

// ── Role & Hak Akses ──
const rolePage = JSON.parse(document.getElementById('role-page-data').textContent);
const ROLE_NAME_PATTERN = /^[a-z][a-z0-9_]{2,39}$/;
const ROLE_NAME_RULE = 'Huruf kecil, angka, dan garis bawah. 3 sampai 40 karakter, diawali huruf.';
let roleMode = 'create';

function roleLabel(name) { return String(name).replace(/_/g, ' '); }

function roleCheckboxes() { return Array.from(document.querySelectorAll('#role-perm-groups .role-perm-cb')); }

function syncRolePermState() {
    const total = roleCheckboxes().filter((cb) => cb.checked).length;
    document.getElementById('role-perm-counter').textContent = total + ' izin dipilih';
    document.querySelectorAll('#role-perm-groups .role-perm-group').forEach((group) => {
        const items = Array.from(group.querySelectorAll('.role-perm-cb'));
        const checked = items.filter((cb) => cb.checked).length;
        const all = group.querySelector('.role-perm-all-cb');
        group.querySelector('.role-perm-group-count').textContent = checked + '/' + items.length;
        all.checked = checked === items.length;
        all.indeterminate = checked > 0 && checked < items.length;
        all.disabled = items.every((cb) => cb.disabled);
        all.closest('.role-perm-all').classList.toggle('is-disabled', all.disabled);
    });
}

document.getElementById('role-perm-groups').addEventListener('change', function (e) {
    if (e.target.classList.contains('role-perm-all-cb')) {
        e.target.closest('.role-perm-group').querySelectorAll('.role-perm-cb').forEach((cb) => {
            if (!cb.disabled) cb.checked = e.target.checked;
        });
    }
    syncRolePermState();
});

document.getElementById('role-name').addEventListener('input', function () {
    const cleaned = this.value.toLowerCase().replace(/[\s-]+/g, '_');
    if (cleaned !== this.value) this.value = cleaned;
});

function openRoleModal(id, mode) {
    const role = id ? rolePage.roles[id] : null;
    if (id && !role) return;
    roleMode = rolePage.canManage ? mode : 'view';
    const readOnly = roleMode === 'view';
    const isSystem = !!role && role.is_system === 1;
    const isFull = !!role && role.name === rolePage.fullRole;
    const isOwn = !!role && role.id === rolePage.ownRoleId;
    const isOps = !!role && rolePage.opsRoles.includes(role.name);
    const nameInput = document.getElementById('role-name');
    const descInput = document.getElementById('role-description');

    document.getElementById('modal-role-title').textContent = roleMode === 'create'
        ? 'Tambah Role Baru'
        : (readOnly ? 'Detail Role: ' : 'Edit Role: ') + roleLabel(role.name);
    document.getElementById('role-id').value = role ? role.id : '';
    nameInput.value = role ? role.name : '';
    descInput.value = role ? role.description : '';
    nameInput.disabled = readOnly || isSystem;
    descInput.disabled = readOnly;
    document.getElementById('role-name-hint').textContent = isSystem ? 'Nama role sistem tidak dapat diubah.' : ROLE_NAME_RULE;
    document.getElementById('role-perm-required').hidden = readOnly || isSystem;

    const assigned = role ? role.permission_ids : [];
    roleCheckboxes().forEach((cb) => {
        cb.checked = isFull || assigned.includes(parseInt(cb.value, 10));
        const lockedOwn = !isFull && isOwn && cb.checked && rolePage.lockedCodes.includes(cb.dataset.code);
        cb.disabled = readOnly || isFull || lockedOwn;
        cb.closest('.role-perm-item').classList.toggle('is-locked', !readOnly && (isFull || lockedOwn));
    });

    let notice = '';
    if (isFull) {
        notice = 'Super admin selalu memegang seluruh izin, sehingga daftar izin role ini dikunci.';
    } else if (isOwn && !readOnly) {
        notice = 'Ini role yang sedang Anda pakai. Izin kelola akun dan kelola role tidak dapat dicabut agar Anda tidak kehilangan akses.';
    } else if (isOps) {
        notice = 'Akun dengan role ini masuk lewat portal ' + (role.name === 'kasir' ? 'Kasir' : 'Gudang') + ', bukan Admin Portal. Izin di bawah tidak mengubah akses portal tersebut.';
    }
    document.getElementById('role-notice-text').textContent = notice;
    document.getElementById('role-notice').hidden = notice === '';

    document.getElementById('btn-save-role').hidden = readOnly;
    document.getElementById('btn-cancel-role').textContent = readOnly ? 'Tutup' : 'Batal';
    syncRolePermState();
    document.getElementById('modal-role').classList.add('open');
    const focusTarget = readOnly ? document.getElementById('btn-cancel-role') : (nameInput.disabled ? descInput : nameInput);
    setTimeout(() => focusTarget.focus(), 50);
}

async function saveRole() {
    const id = document.getElementById('role-id').value;
    const role = id ? rolePage.roles[id] : null;
    const isSystem = !!role && role.is_system === 1;
    const name = document.getElementById('role-name').value.trim();
    const description = document.getElementById('role-description').value.trim();
    const permissionIds = roleCheckboxes().filter((cb) => cb.checked).map((cb) => cb.value);

    if (!isSystem && !ROLE_NAME_PATTERN.test(name)) {
        showToast('Nama role tidak valid. ' + ROLE_NAME_RULE, 'danger');
        document.getElementById('role-name').focus();
        return;
    }
    if (!description) {
        showToast('Deskripsi role wajib diisi.', 'danger');
        document.getElementById('role-description').focus();
        return;
    }
    if (!isSystem && permissionIds.length === 0) {
        showToast('Pilih minimal satu izin untuk role ini.', 'danger');
        return;
    }

    const btn = document.getElementById('btn-save-role');
    btn.disabled = true;
    btn.textContent = 'Menyimpan...';
    const res = await adminPost({
        action: roleMode === 'create' ? 'create_role' : 'update_role',
        role_id: id,
        name: name,
        description: description,
        permission_ids: JSON.stringify(permissionIds),
    });
    btn.disabled = false;
    btn.textContent = 'Simpan';
    showToast(res.message, res.success ? 'success' : 'danger');
    if (res.success) { closeModal('modal-role'); setTimeout(() => location.reload(), 900); }
}

async function deleteRole(id, btn) {
    const role = rolePage.roles[id];
    if (!role) return;
    if (role.user_count > 0) {
        showToast(`Role "${roleLabel(role.name)}" masih dipakai oleh ${role.user_count} akun. Pindahkan akun tersebut ke role lain terlebih dahulu.`, 'warn');
        return;
    }
    const ok = await customConfirm(`Hapus role "${roleLabel(role.name)}"? Aksi ini tidak dapat dibatalkan.`, { title: 'Hapus Role', type: 'danger', okText: 'Ya, Hapus' });
    if (!ok) return;
    if (btn) btn.disabled = true;
    const res = await adminPost({ action: 'delete_role', role_id: id });
    showToast(res.message, res.success ? 'success' : 'danger');
    if (res.success) {
        setTimeout(() => location.reload(), 900);
    } else if (btn) {
        btn.disabled = false;
    }
}
</script>

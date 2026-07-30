<?php
// faculty/verify.php - Student Achievement Verification
$page_title = "Verify Student Achievements";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_login();
require_role('faculty');

$faculty_id = $_SESSION['user_id'];
$db = getDB();
$base_url = get_base_url();

// Get faculty dept
$fStmt = $db->prepare("SELECT department_id FROM users WHERE id=?");
$fStmt->execute([$faculty_id]);
$fRow = $fStmt->fetch();
$dept_id = $fRow['department_id'] ?? null;

// Filters
$status_filter = $_GET['status'] ?? '';
$search  = trim($_GET['search'] ?? '');
$cat_filter = $_GET['category'] ?? '';
$id_focus = (int)($_GET['id'] ?? 0);

// Build query
$where = ['1=1'];
$params = [];
if ($dept_id) { $where[] = '(a.department_id=? OR a.department_id IS NULL OR a.department_id=0)'; $params[] = $dept_id; }
if ($status_filter) { $where[] = 'a.status=?'; $params[] = $status_filter; }
if ($cat_filter)    { $where[] = 'a.category=?'; $params[] = $cat_filter; }
if ($search)        { $where[] = '(a.title LIKE ? OR u.name LIKE ? OR sp.roll_number LIKE ?)'; $s="%$search%"; $params[]=$s;$params[]=$s;$params[]=$s; }

$wc = implode(' AND ', $where);
$stmt = $db->prepare("SELECT a.*, u.name as sname, u.email as semail, sp.roll_number, sp.class_name, sp.division, sp.semester, d.dept_name
    FROM achievements a
    JOIN users u ON a.student_id=u.id
    LEFT JOIN student_profiles sp ON sp.user_id=u.id
    LEFT JOIN departments d ON a.department_id=d.id
    WHERE $wc ORDER BY a.created_at DESC");
$stmt->execute($params);
$achievements = $stmt->fetchAll();

// Stats
$statStmt = $db->prepare("SELECT status, COUNT(*) as c FROM achievements a WHERE " . ($dept_id ? '(a.department_id=? OR a.department_id IS NULL OR a.department_id=0)' : '1=1') . " GROUP BY status");
$statStmt->execute($dept_id ? [$dept_id] : []);
$statusCounts = [];
foreach($statStmt->fetchAll() as $r) $statusCounts[$r['status']] = $r['c'];

include __DIR__ . '/../includes/header.php';
?>
<!-- DataTables & SweetAlert2 -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">

<style>
.status-tabs { display:flex; gap:.5rem; margin-bottom:1.5rem; flex-wrap:wrap; }
.status-tab { padding:.45rem 1.1rem; border-radius:8px; text-decoration:none; font-size:.82rem; font-weight:600; border:1.5px solid var(--border); color:var(--text-secondary); transition:all .18s; }
.status-tab.active,.status-tab:hover { border-color:#6366f1; background:#6366f1; color:#fff; }
.status-tab .count { background:rgba(255,255,255,.25); border-radius:20px; padding:0 .45rem; font-size:.72rem; margin-left:.3rem; }
.cert-thumb { width:50px;height:50px;border-radius:8px;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.3rem;cursor:pointer;transition:transform .15s; }
.cert-thumb:hover{transform:scale(1.08);}
.verify-modal { display:none; position:fixed; top:0;left:0;right:0;bottom:0; background:rgba(0,0,0,.55); z-index:9999; align-items:center; justify-content:center; padding:1rem; }
.verify-modal.open { display:flex; }
.verify-modal-box { background:var(--card-bg); border-radius:16px; width:100%; max-width:700px; max-height:90vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,.25); }
.vmodal-header { padding:1.25rem 1.5rem; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; }
.vmodal-body { padding:1.5rem; }
.cert-preview-frame { width:100%; height:350px; border:1px solid var(--border); border-radius:10px; margin:1rem 0; }
.info-grid { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; margin:1rem 0; }
.info-item label { font-size:.72rem; color:var(--text-muted); font-weight:600; text-transform:uppercase; display:block; }
.info-item span { font-size:.88rem; font-weight:500; }
.badge-status { padding:.3rem .75rem; border-radius:20px; font-size:.75rem; font-weight:700; }
.badge-pending  { background:#fff7ed;color:#c2410c; }
.badge-verified { background:#eff6ff;color:#1d4ed8; }
.badge-approved { background:#f0fdf4;color:#166534; }
.badge-rejected { background:#fff1f2;color:#9f1239; }
</style>

<div class="page-header" style="margin-bottom:1.5rem;">
    <div>
        <h1 class="page-title">Student Achievement Verification</h1>
        <p style="color:var(--text-muted);margin:0;font-size:.88rem;">Review, verify, and approve student achievement submissions</p>
    </div>
</div>

<!-- Status Tabs -->
<div class="status-tabs">
    <a href="?status=" class="status-tab <?= $status_filter==='' ? 'active':'' ?>">All <span class="count"><?= array_sum($statusCounts) ?></span></a>
    <a href="?status=Pending" class="status-tab <?= $status_filter==='Pending' ? 'active':'' ?>">⏳ Pending <span class="count"><?= $statusCounts['Pending']??0 ?></span></a>
    <a href="?status=Verified" class="status-tab <?= $status_filter==='Verified' ? 'active':'' ?>">✅ Verified <span class="count"><?= $statusCounts['Verified']??0 ?></span></a>
    <a href="?status=Approved" class="status-tab <?= $status_filter==='Approved' ? 'active':'' ?>">🏆 Approved <span class="count"><?= $statusCounts['Approved']??0 ?></span></a>
    <a href="?status=Rejected" class="status-tab <?= $status_filter==='Rejected' ? 'active':'' ?>">❌ Rejected <span class="count"><?= $statusCounts['Rejected']??0 ?></span></a>
</div>

<!-- Filter Bar -->
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-body" style="padding:.85rem 1.25rem;">
        <form method="GET" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <input type="text" name="search" class="form-control" placeholder="Search student / achievement..." value="<?= htmlspecialchars($search) ?>" style="max-width:280px;">
            <select name="category" class="form-control" style="max-width:180px;">
                <option value="">All Categories</option>
                <?php foreach(['Academic','Technical','Sports','Cultural','Research/Publication','Community Service','Other'] as $c): ?>
                <option value="<?= $c ?>" <?= $cat_filter===$c?'selected':'' ?>><?= $c ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter me-1"></i>Filter</button>
            <a href="?" class="btn btn-secondary"><i class="fa-solid fa-rotate me-1"></i>Reset</a>
        </form>
    </div>
</div>

<!-- Achievements Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-clipboard-check" style="color:#6366f1;"></i> Achievement Submissions</div>
        <span class="badge" style="background:#e0e7ff;color:#3730a3;"><?= count($achievements) ?> records</span>
    </div>
    <div class="card-body" style="padding:0;">
        <div class="table-responsive">
            <table id="verifyTable" class="table table-hover" style="width:100%;margin:0;">
                <thead style="background:var(--sidebar-bg);">
                    <tr>
                        <th style="padding:.85rem 1rem;">Cert</th>
                        <th>Student</th>
                        <th>Achievement</th>
                        <th>Category</th>
                        <th>Level</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th style="text-align:right;padding-right:1rem;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($achievements as $ach): ?>
                <tr>
                    <td style="padding:.75rem 1rem;">
                        <div class="cert-thumb" onclick="openVerify(<?= htmlspecialchars(json_encode($ach), ENT_QUOTES) ?>)" title="Click to review">
                            <?php
                            $ext = strtolower(pathinfo($ach['certificate_file'] ?? '', PATHINFO_EXTENSION));
                            echo ($ext === 'pdf') ? '<i class="fa-solid fa-file-pdf"></i>' : '<i class="fa-solid fa-image"></i>';
                            ?>
                        </div>
                    </td>
                    <td>
                        <strong><?= htmlspecialchars($ach['sname']) ?></strong><br>
                        <code style="font-size:.72rem;"><?= htmlspecialchars($ach['roll_number'] ?? 'N/A') ?></code>
                    </td>
                    <td style="max-width:200px;">
                        <div style="font-weight:600;font-size:.85rem;"><?= htmlspecialchars(substr($ach['title'],0,45)) ?><?= strlen($ach['title'])>45?'...':'' ?></div>
                        <div style="font-size:.73rem;color:var(--text-muted);"><?= htmlspecialchars($ach['event_name']) ?></div>
                    </td>
                    <td><span class="badge" style="background:#e0e7ff;color:#3730a3;"><?= htmlspecialchars($ach['category']) ?></span></td>
                    <td><span style="font-size:.78rem;"><?= htmlspecialchars($ach['event_level']) ?></span></td>
                    <td style="font-size:.78rem;"><?= date('d M Y', strtotime($ach['achievement_date'])) ?></td>
                    <td>
                        <span class="badge-status badge-<?= strtolower($ach['status']) ?>"><?= $ach['status'] ?></span>
                    </td>
                    <td style="text-align:right;padding-right:1rem;">
                        <div style="display:flex;gap:.4rem;justify-content:flex-end;">
                            <button onclick="openVerify(<?= htmlspecialchars(json_encode($ach), ENT_QUOTES) ?>)" class="btn btn-sm btn-primary" title="Review"><i class="fa-solid fa-eye"></i></button>
                            <?php if ($ach['status'] === 'Pending'): ?>
                            <button onclick="quickVerify(<?= $ach['id'] ?>,'Verified')" class="btn btn-sm" style="background:#10b981;color:#fff;" title="Quick Verify"><i class="fa-solid fa-check"></i></button>
                            <button onclick="quickVerify(<?= $ach['id'] ?>,'Rejected')" class="btn btn-sm" style="background:#ef4444;color:#fff;" title="Reject"><i class="fa-solid fa-xmark"></i></button>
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

<!-- Verify Modal -->
<div class="verify-modal" id="verifyModal">
    <div class="verify-modal-box">
        <div class="vmodal-header">
            <h3 style="margin:0;font-size:1.1rem;"><i class="fa-solid fa-clipboard-check me-2" style="color:#6366f1;"></i><span id="modal-title">Review Achievement</span></h3>
            <button onclick="closeModal()" style="background:none;border:none;cursor:pointer;font-size:1.3rem;color:var(--text-muted);"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="vmodal-body">
            <div class="info-grid">
                <div class="info-item"><label>Student</label><span id="m-student">—</span></div>
                <div class="info-item"><label>Roll No.</label><span id="m-roll">—</span></div>
                <div class="info-item"><label>Category</label><span id="m-cat">—</span></div>
                <div class="info-item"><label>Event Level</label><span id="m-level">—</span></div>
                <div class="info-item"><label>Organizer</label><span id="m-org">—</span></div>
                <div class="info-item"><label>Achievement Date</label><span id="m-date">—</span></div>
            </div>
            <div><label style="font-size:.72rem;color:var(--text-muted);font-weight:600;text-transform:uppercase;">Description</label><p id="m-desc" style="font-size:.85rem;"></p></div>
            <!-- Certificate Preview -->
            <div id="cert-preview-area"></div>
            <!-- Action Buttons -->
            <div id="modal-actions" style="margin-top:1.25rem;border-top:1px solid var(--border);padding-top:1.25rem;">
                <label style="font-weight:700;font-size:.85rem;display:block;margin-bottom:.5rem;">Remarks (required for rejection)</label>
                <textarea id="modal-remarks" class="form-control" rows="3" placeholder="Enter your remarks or feedback for the student..."></textarea>
                <div style="display:flex;gap:.75rem;margin-top:1rem;justify-content:flex-end;" id="action-btns"></div>
            </div>
        </div>
    </div>
</div>

<script>
let currentAchId = null;

document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('verifyTable')) {
        new DataTable('#verifyTable', {
            pageLength: 15,
            order: [[5,'desc']],
            language: { search: 'Search:', lengthMenu: 'Show _MENU_ entries' }
        });
    }
    <?php if ($id_focus): ?>
    // Auto-open if ?id= provided
    <?php endif; ?>
});

function openVerify(ach) {
    currentAchId = ach.id;
    document.getElementById('modal-title').textContent = ach.title;
    document.getElementById('m-student').textContent = ach.sname || '—';
    document.getElementById('m-roll').textContent = ach.roll_number || 'N/A';
    document.getElementById('m-cat').textContent = ach.category;
    document.getElementById('m-level').textContent = ach.event_level;
    document.getElementById('m-org').textContent = ach.organizer;
    document.getElementById('m-date').textContent = ach.achievement_date;
    document.getElementById('m-desc').textContent = ach.description || 'No description provided.';
    document.getElementById('modal-remarks').value = ach.remarks || '';

    // Certificate preview
    const previewArea = document.getElementById('cert-preview-area');
    const certFile = ach.certificate_file || '';
    const ext = certFile.split('.').pop().toLowerCase();
    const certUrl = window.baseUrl + '/uploads/certificates/' + certFile;
    if (certFile && (ext === 'pdf')) {
        previewArea.innerHTML = `<iframe src="${certUrl}" class="cert-preview-frame" title="Certificate Preview"></iframe>`;
    } else if (certFile && ['jpg','jpeg','png','webp'].includes(ext)) {
        previewArea.innerHTML = `<img src="${certUrl}" style="width:100%;border-radius:10px;max-height:300px;object-fit:contain;border:1px solid var(--border);" alt="Certificate">`;
    } else if (certFile) {
        previewArea.innerHTML = `<div style="padding:2rem;text-align:center;border:1px solid var(--border);border-radius:10px;"><i class="fa-solid fa-file-lines" style="font-size:3rem;color:#6366f1;"></i><p style="margin-top:.75rem;"><a href="${certUrl}" target="_blank" class="btn btn-primary"><i class="fa-solid fa-download me-1"></i>Download Certificate</a></p></div>`;
    } else {
        previewArea.innerHTML = `<div style="padding:1.5rem;text-align:center;color:var(--text-muted);">No certificate file uploaded.</div>`;
    }

    // Action buttons based on status
    const btnsDiv = document.getElementById('action-btns');
    if (ach.status === 'Pending') {
        btnsDiv.innerHTML = `
            <button onclick="submitVerify('Rejected')" class="btn" style="background:#ef4444;color:#fff;"><i class="fa-solid fa-xmark me-1"></i>Reject</button>
            <button onclick="submitVerify('Verified')" class="btn" style="background:#10b981;color:#fff;"><i class="fa-solid fa-check me-1"></i>Verify & Approve</button>
        `;
        document.getElementById('modal-actions').style.display = '';
    } else {
        btnsDiv.innerHTML = `<span class="badge-status badge-${ach.status.toLowerCase()}" style="font-size:.9rem;">Status: ${ach.status}</span>`;
        document.getElementById('modal-actions').style.display = '';
    }

    document.getElementById('verifyModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeModal() {
    document.getElementById('verifyModal').classList.remove('open');
    document.body.style.overflow = '';
}

document.getElementById('verifyModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

function submitVerify(action) {
    const remarks = document.getElementById('modal-remarks').value.trim();
    if (action === 'Rejected' && !remarks) {
        Swal.fire('Remarks Required', 'Please enter rejection remarks before rejecting.', 'warning');
        return;
    }
    Swal.fire({
        title: action === 'Verified' ? 'Verify Achievement?' : 'Reject Achievement?',
        text: action === 'Verified' ? 'This will mark the achievement as verified.' : 'Student will be notified of rejection.',
        icon: action === 'Verified' ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonColor: action === 'Verified' ? '#10b981' : '#ef4444',
        confirmButtonText: action === 'Verified' ? 'Yes, Verify!' : 'Yes, Reject'
    }).then(result => {
        if (result.isConfirmed) doVerifyAjax(currentAchId, action, remarks);
    });
}

function quickVerify(id, action) {
    if (action === 'Rejected') { openVerify({id:id,title:'Achievement',status:'Pending',sname:'',roll_number:'',category:'',event_level:'',organizer:'',achievement_date:'',description:'',certificate_file:'',remarks:''}); return; }
    Swal.fire({ title: 'Quick Verify?', text: 'Mark as Verified instantly?', icon: 'question', showCancelButton:true, confirmButtonColor:'#10b981', confirmButtonText:'Verify!' })
    .then(r => { if(r.isConfirmed) doVerifyAjax(id, 'Verified', ''); });
}

function doVerifyAjax(id, action, remarks) {
    fetch(window.baseUrl + '/faculty/verify_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${id}&action=${action}&remarks=${encodeURIComponent(remarks)}`
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            Swal.fire({ title: 'Done!', text: data.message, icon: 'success', timer: 1800, showConfirmButton: false })
            .then(() => { closeModal(); location.reload(); });
        } else {
            Swal.fire('Error', data.message || 'Something went wrong.', 'error');
        }
    })
    .catch(() => Swal.fire('Error', 'Server error. Please try again.', 'error'));
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

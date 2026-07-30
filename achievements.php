<?php
// faculty/achievements.php - Faculty Own Achievements Management
$page_title = "My Achievements";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_login();
require_role('faculty');

$faculty_id = $_SESSION['user_id'];
$db = getDB();
$base_url = get_base_url();

// Flash from action
$flash_success = $_SESSION['flash_success'] ?? null;
$flash_error   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Fetch achievements
$stmt = $db->prepare("SELECT * FROM faculty_achievements WHERE faculty_id=? ORDER BY achievement_date DESC");
$stmt->execute([$faculty_id]);
$achievements = $stmt->fetchAll();

$open_add = isset($_GET['action']) && $_GET['action'] === 'add';
$edit_id  = (int)($_GET['edit'] ?? 0);
$editAch  = null;
if ($edit_id) {
    $eStmt = $db->prepare("SELECT * FROM faculty_achievements WHERE id=? AND faculty_id=?");
    $eStmt->execute([$edit_id, $faculty_id]);
    $editAch = $eStmt->fetch();
}

// Stats
$catStats = $db->prepare("SELECT category, COUNT(*) as c FROM faculty_achievements WHERE faculty_id=? GROUP BY category");
$catStats->execute([$faculty_id]);
$catData = $catStats->fetchAll();

include __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">

<style>
.slide-panel{display:none;background:var(--card-bg);border:1px solid var(--border);border-radius:16px;padding:1.75rem;margin-bottom:1.75rem;animation:slideDown .25s ease;}
.slide-panel.open{display:block;}
@keyframes slideDown{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:translateY(0)}}
.ach-level-badge{padding:.25rem .65rem;border-radius:20px;font-size:.72rem;font-weight:700;}
.ach-level-badge.International{background:#fdf4ff;color:#7c3aed;}
.ach-level-badge.National{background:#eff6ff;color:#1d4ed8;}
.ach-level-badge.District\/State{background:#f0fdf4;color:#166534;}
.ach-level-badge.College{background:#fafafa;color:#475569;}
</style>

<?php if ($flash_success): ?>
<div class="alert alert-success"><i class="fa-solid fa-circle-check me-2"></i><?= strip_tags($flash_success, '<strong>') ?></div>
<?php endif; ?>
<?php if ($flash_error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-exclamation-circle me-2"></i><?= htmlspecialchars($flash_error) ?></div>
<?php endif; ?>

<div class="page-header" style="margin-bottom:1.5rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem;">
    <div>
        <h1 class="page-title">My Achievements</h1>
        <p style="color:var(--text-muted);margin:0;font-size:.88rem;">Manage your professional and academic achievements</p>
    </div>
    <button onclick="togglePanel()" class="btn btn-primary" id="addBtn">
        <i class="fa-solid fa-plus me-1"></i> Add Achievement
    </button>
</div>

<!-- Category Summary Cards -->
<?php if (!empty($catData)): ?>
<div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:1.25rem;">
    <?php foreach($catData as $cd): ?>
    <div style="background:linear-gradient(135deg,rgba(99,102,241,.08),rgba(99,102,241,.04));border:1px solid rgba(99,102,241,.2);border-radius:10px;padding:.6rem 1rem;font-size:.82rem;">
        <span style="font-weight:700;color:#4f46e5;"><?= $cd['c'] ?></span> <span style="color:var(--text-muted);"><?= htmlspecialchars($cd['category']) ?></span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Add/Edit Form Panel -->
<div class="slide-panel <?= ($open_add || $editAch) ? 'open' : '' ?>" id="addPanel">
    <h3 style="margin:0 0 1.25rem;font-size:1.05rem;">
        <i class="fa-solid fa-trophy me-2" style="color:#f59e0b;"></i>
        <?= $editAch ? 'Edit Achievement' : 'Add New Achievement' ?>
    </h3>
    <form method="POST" action="achievements_action.php" enctype="multipart/form-data">
        <input type="hidden" name="action" value="<?= $editAch ? 'edit' : 'create' ?>">
        <?php if ($editAch): ?><input type="hidden" name="ach_id" value="<?= $editAch['id'] ?>"><?php endif; ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;">
            <div>
                <label class="form-label fw-semibold">Title <span class="required">*</span></label>
                <input type="text" name="title" class="form-control" required value="<?= htmlspecialchars($editAch['title'] ?? '') ?>" placeholder="e.g. Best Paper Award at IEEE Conference">
            </div>
            <div>
                <label class="form-label fw-semibold">Category <span class="required">*</span></label>
                <select name="category" class="form-control" required>
                    <?php foreach(['Research/Publication','Conference','Award','Training','Certification','Workshop','Other'] as $c): ?>
                    <option value="<?= $c ?>" <?= ($editAch['category']??'')===$c?'selected':'' ?>><?= $c ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label fw-semibold">Event / Program Name <span class="required">*</span></label>
                <input type="text" name="event_name" class="form-control" required value="<?= htmlspecialchars($editAch['event_name'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label fw-semibold">Organizer <span class="required">*</span></label>
                <input type="text" name="organizer" class="form-control" required value="<?= htmlspecialchars($editAch['organizer'] ?? '') ?>">
            </div>
            <div>
                <label class="form-label fw-semibold">Level <span class="required">*</span></label>
                <select name="event_level" class="form-control" required>
                    <?php foreach(['College','District/State','National','International'] as $l): ?>
                    <option value="<?= $l ?>" <?= ($editAch['event_level']??'')===$l?'selected':'' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label fw-semibold">Date <span class="required">*</span></label>
                <input type="date" name="achievement_date" class="form-control" required value="<?= htmlspecialchars($editAch['achievement_date'] ?? '') ?>">
            </div>
        </div>
        <div style="margin-bottom:1rem;">
            <label class="form-label fw-semibold">Description</label>
            <textarea name="description" class="form-control" rows="3" placeholder="Brief description of the achievement..."><?= htmlspecialchars($editAch['description'] ?? '') ?></textarea>
        </div>
        <div style="margin-bottom:1rem;">
            <label class="form-label fw-semibold">Supporting Document (PDF/Image, max 5MB)</label>
            <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.docx">
            <?php if (!empty($editAch['document_file'])): ?>
            <small style="color:var(--text-muted);">Current: <?= htmlspecialchars($editAch['document_file']) ?> (upload new to replace)</small>
            <?php endif; ?>
        </div>
        <div style="display:flex;gap:.75rem;justify-content:flex-end;">
            <button type="button" onclick="togglePanel()" class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save me-1"></i> <?= $editAch ? 'Update' : 'Save Achievement' ?></button>
        </div>
    </form>
</div>

<!-- Achievements Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-trophy" style="color:#f59e0b;"></i> Achievement History (<?= count($achievements) ?>)</div>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($achievements)): ?>
            <div style="padding:3rem;text-align:center;color:var(--text-muted);">
                <i class="fa-solid fa-trophy" style="font-size:3rem;color:#f59e0b;margin-bottom:.75rem;display:block;"></i>
                <p>No achievements added yet. Start by adding your first achievement!</p>
                <button onclick="togglePanel()" class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i> Add Achievement</button>
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table id="achTable" class="table table-hover" style="width:100%;margin:0;">
                <thead style="background:var(--sidebar-bg);">
                    <tr>
                        <th style="padding:.85rem 1rem;">Title</th>
                        <th>Category</th>
                        <th>Event/Program</th>
                        <th>Level</th>
                        <th>Date</th>
                        <th>Document</th>
                        <th style="text-align:right;padding-right:1rem;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($achievements as $a): ?>
                <tr>
                    <td style="padding:.75rem 1rem;"><strong><?= htmlspecialchars($a['title']) ?></strong></td>
                    <td><span class="badge" style="background:#e0e7ff;color:#3730a3;"><?= $a['category'] ?></span></td>
                    <td style="font-size:.82rem;"><?= htmlspecialchars($a['event_name']) ?><br><small style="color:var(--text-muted);"><?= htmlspecialchars($a['organizer']) ?></small></td>
                    <td><span class="ach-level-badge <?= str_replace('/','\/',$a['event_level']) ?>"><?= $a['event_level'] ?></span></td>
                    <td style="font-size:.82rem;"><?= date('d M Y', strtotime($a['achievement_date'])) ?></td>
                    <td>
                        <?php if ($a['document_file']): ?>
                        <a href="<?= $base_url ?>/uploads/faculty_achievements/<?= urlencode($a['document_file']) ?>" target="_blank" class="btn btn-sm btn-secondary" title="View document">
                            <i class="fa-solid fa-file-lines me-1"></i>View
                        </a>
                        <?php else: ?>
                        <span style="color:var(--text-muted);font-size:.78rem;">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;padding-right:1rem;">
                        <div style="display:flex;gap:.4rem;justify-content:flex-end;">
                            <a href="?edit=<?= $a['id'] ?>" class="btn btn-sm btn-primary"><i class="fa-solid fa-pen"></i></a>
                            <button onclick="deleteAch(<?= $a['id'] ?>, '<?= htmlspecialchars($a['title'], ENT_QUOTES) ?>')" class="btn btn-sm" style="background:#ef4444;color:#fff;"><i class="fa-solid fa-trash"></i></button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function togglePanel() {
    const p = document.getElementById('addPanel');
    p.classList.toggle('open');
    const btn = document.getElementById('addBtn');
    btn.innerHTML = p.classList.contains('open')
        ? '<i class="fa-solid fa-xmark me-1"></i> Cancel'
        : '<i class="fa-solid fa-plus me-1"></i> Add Achievement';
}
<?php if ($editAch || $open_add): ?>
document.getElementById('addPanel').classList.add('open');
document.getElementById('addBtn').innerHTML = '<i class="fa-solid fa-xmark me-1"></i> Cancel';
<?php endif; ?>

document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('achTable')) new DataTable('#achTable', { pageLength:15, order:[[4,'desc']] });
});

function deleteAch(id, title) {
    Swal.fire({ title:'Delete Achievement?', text:`"${title}" will be permanently removed.`, icon:'warning', showCancelButton:true, confirmButtonColor:'#ef4444', confirmButtonText:'Delete' })
    .then(r => {
        if (r.isConfirmed) {
            fetch(window.baseUrl + '/faculty/achievements_action.php', {
                method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
                body:`action=delete&ach_id=${id}`
            }).then(r=>r.json()).then(d => {
                if(d.success) Swal.fire({icon:'success',title:'Deleted!',timer:1500,showConfirmButton:false}).then(()=>location.reload());
                else Swal.fire('Error',d.message,'error');
            });
        }
    });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

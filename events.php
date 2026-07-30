<?php
// student/events.php - Student Event Registration Module
$page_title = 'Event Registrations';
require_once '../config/db.php';
require_once '../includes/auth_check.php';

require_role('student');
require_once '../includes/header.php';

$student_id = $_SESSION['user_id'];
$db = getDB();

// Get Student Department
$deptStmt = $db->prepare("SELECT department_id FROM users WHERE id = ?");
$deptStmt->execute([$student_id]);
$dept_id = $deptStmt->fetchColumn();
$deptWhere = $dept_id ? "AND (e.department_id = ? OR e.department_id IS NULL)" : "";

// Fetch upcoming events
$evtParams = [$student_id];
if ($dept_id) { $evtParams[] = $dept_id; }

$upcomingStmt = $db->prepare("
    SELECT e.*, d.dept_name,
           (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND student_id = ?) as is_registered
    FROM events e
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE e.event_date >= CURDATE() AND e.status != 'Cancelled' $deptWhere
    ORDER BY e.event_date ASC
");
$upcomingStmt->execute($evtParams);
$upcomingEvents = $upcomingStmt->fetchAll();

// Fetch my past registered events
$pastStmt = $db->prepare("
    SELECT e.*, er.registered_at, d.dept_name
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE er.student_id = ? AND e.event_date < CURDATE()
    ORDER BY e.event_date DESC LIMIT 10
");
$pastStmt->execute([$student_id]);
$pastEvents = $pastStmt->fetchAll();
?>

<style>
.event-hero {
    background: linear-gradient(135deg, #047857 0%, #10b981 100%);
    border-radius: 16px; padding: 2rem 2.5rem; color: #fff; margin-bottom: 2rem;
    display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1.5rem;
}
.event-hero-left h2 { margin:0; font-size:1.6rem; font-weight:800; display:flex; align-items:center; gap:.75rem; }
.event-hero-left p { margin:.4rem 0 0; opacity:.9; font-size:.9rem; }
.hero-stat-box { background:rgba(255,255,255,.15); padding:.75rem 1.5rem; border-radius:12px; text-align:center; }
.hero-stat-box strong { display:block; font-size:1.8rem; font-weight:900; line-height:1; }
.hero-stat-box span { font-size:.75rem; text-transform:uppercase; font-weight:700; opacity:.9; margin-top:.2rem; display:block; }

.section-title { font-size:1.2rem; font-weight:800; color:#1e293b; margin:1.5rem 0 1rem; display:flex; align-items:center; gap:.5rem; }
.section-title i { color:#10b981; }

.evt-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
.evt-card {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden;
    transition: all .2s; display: flex; flex-direction: column;
}
.evt-card:hover { transform: translateY(-5px); box-shadow: 0 12px 30px rgba(0,0,0,.08); border-color: #cbd5e1; }
.evt-card-img {
    height: 120px; background: linear-gradient(135deg, #4f46e5, #8b5cf6); position: relative;
    display: flex; align-items: center; justify-content: center; color: rgba(255,255,255,.2); font-size: 4rem;
}
.evt-card-img.bg-Academic { background: linear-gradient(135deg, #2563eb, #3b82f6); }
.evt-card-img.bg-Technical { background: linear-gradient(135deg, #059669, #10b981); }
.evt-card-img.bg-Sports { background: linear-gradient(135deg, #ea580c, #f97316); }
.evt-card-img.bg-Cultural { background: linear-gradient(135deg, #9333ea, #a855f7); }
.evt-date-badge {
    position: absolute; top: 1rem; right: 1rem; background: #fff; color: #1e293b;
    border-radius: 10px; padding: .35rem .6rem; text-align: center; box-shadow: 0 4px 10px rgba(0,0,0,.1);
}
.evt-date-badge .d { font-size: 1.25rem; font-weight: 900; line-height: 1; }
.evt-date-badge .m { font-size: .65rem; text-transform: uppercase; font-weight: 700; opacity: .8; }

.evt-card-body { padding: 1.25rem; flex: 1; display: flex; flex-direction: column; }
.evt-cat { display:inline-block; padding:.2rem .75rem; background:#f1f5f9; color:#475569; border-radius:20px; font-size:.7rem; font-weight:800; margin-bottom:.75rem; }
.evt-title { font-weight: 800; font-size: 1.1rem; color: #1e293b; margin-bottom: .5rem; line-height: 1.3; }
.evt-meta-list { list-style: none; padding: 0; margin: 0 0 1rem; font-size: .8rem; color: #64748b; }
.evt-meta-list li { margin-bottom: .3rem; display: flex; align-items: center; gap: .5rem; }
.evt-meta-list i { width: 14px; text-align: center; color: #94a3b8; }
.evt-desc { font-size:.8rem; color:#64748b; line-height:1.5; margin-bottom:1rem; flex:1; }
.evt-footer { margin-top: auto; padding-top: 1rem; border-top: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; }

.btn-reg {
    background: #10b981; color: #fff; border: none; padding: .5rem 1rem; border-radius: 8px; font-weight: 700;
    font-size: .85rem; cursor: pointer; transition: background .2s;
}
.btn-reg:hover { background: #059669; }
.btn-reg:disabled { background: #94a3b8; cursor: not-allowed; }
.registered-stamp { color: #10b981; font-weight: 800; font-size: .85rem; display: flex; align-items: center; gap: .4rem; }
.points-tag { background: #fef3c7; color: #d97706; padding: .2rem .6rem; border-radius: 20px; font-size: .75rem; font-weight: 800; }
</style>

<div class="event-hero">
    <div class="event-hero-left">
        <h2><i class="fa-solid fa-calendar-check"></i> Event Registrations</h2>
        <p>Discover and register for upcoming department and college events.</p>
    </div>
    <div style="display:flex; gap:1rem;">
        <?php
        $myUpcoming = array_filter($upcomingEvents, fn($e) => $e['is_registered']);
        ?>
        <div class="hero-stat-box">
            <strong><?= count($myUpcoming) ?></strong>
            <span>My Upcoming</span>
        </div>
        <div class="hero-stat-box">
            <strong><?= count($pastEvents) ?></strong>
            <span>Past Attended</span>
        </div>
    </div>
</div>

<h3 class="section-title"><i class="fa-solid fa-rocket"></i> Upcoming Events</h3>
<?php if (empty($upcomingEvents)): ?>
    <div style="padding: 4rem 2rem; text-align: center; background: #fff; border-radius: 16px; border: 1px dashed #cbd5e1; margin-bottom: 2rem;">
        <i class="fa-solid fa-calendar-xmark" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 1rem;"></i>
        <h4 style="color: #475569; font-weight: 700; margin-bottom: .5rem;">No upcoming events</h4>
        <p style="color: #94a3b8; font-size: .9rem;">Check back later for new events in your department.</p>
    </div>
<?php else: ?>
    <div class="evt-grid">
        <?php foreach ($upcomingEvents as $ev): ?>
        <div class="evt-card">
            <div class="evt-card-img bg-<?= htmlspecialchars($ev['category']) ?>">
                <i class="fa-solid fa-calendar"></i>
                <div class="evt-date-badge">
                    <div class="d"><?= date('d', strtotime($ev['event_date'])) ?></div>
                    <div class="m"><?= date('M', strtotime($ev['event_date'])) ?></div>
                </div>
            </div>
            <div class="evt-card-body">
                <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                    <span class="evt-cat"><?= htmlspecialchars($ev['category']) ?></span>
                    <?php if ($ev['points_reward'] > 0): ?>
                    <span class="points-tag"><i class="fa-solid fa-star me-1"></i><?= $ev['points_reward'] ?> Pts</span>
                    <?php endif; ?>
                </div>
                <div class="evt-title"><?= htmlspecialchars($ev['title']) ?></div>
                <ul class="evt-meta-list">
                    <li><i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($ev['venue'] ?: 'TBA') ?></li>
                    <li><i class="fa-solid fa-clock"></i> <?= date('h:i A', strtotime($ev['event_date'])) ?></li>
                    <li><i class="fa-solid fa-building"></i> <?= htmlspecialchars($ev['dept_name'] ?: 'All Departments') ?></li>
                </ul>
                <div class="evt-desc"><?= htmlspecialchars(substr($ev['description'] ?? 'Join us for this event.', 0, 80)) ?>...</div>
                
                <div class="evt-footer">
                    <?php if ($ev['is_registered']): ?>
                        <div class="registered-stamp"><i class="fa-solid fa-circle-check"></i> Registered</div>
                        <button onclick="confirmCancel(<?= $ev['id'] ?>, '<?= addslashes($ev['title']) ?>')" class="btn btn-sm btn-outline-danger" style="font-size:.75rem; border-radius:8px;">Cancel</button>
                    <?php else: ?>
                        <div style="font-size:.75rem; color:#64748b;">
                            <?php if ($ev['registration_deadline'] && strtotime($ev['registration_deadline']) < time()): ?>
                                <span class="text-danger"><i class="fa-solid fa-lock me-1"></i>Closed</span>
                            <?php else: ?>
                                <i class="fa-solid fa-lock-open me-1"></i>Open
                            <?php endif; ?>
                        </div>
                        <?php if (!$ev['registration_deadline'] || strtotime($ev['registration_deadline']) >= time()): ?>
                            <button onclick="confirmReg(<?= $ev['id'] ?>, '<?= addslashes($ev['title']) ?>')" class="btn-reg"><i class="fa-solid fa-user-plus me-1"></i> Register</button>
                        <?php else: ?>
                            <button class="btn-reg" disabled>Closed</button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h3 class="section-title" style="margin-top:3rem;"><i class="fa-solid fa-clock-rotate-left"></i> Past Registered Events</h3>
<div class="card">
    <div class="card-body" style="padding:0;">
        <?php if (empty($pastEvents)): ?>
            <div style="padding: 2.5rem; text-align: center; color: var(--text-muted);">
                You haven't attended any events yet.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Event Name</th>
                            <th>Date & Venue</th>
                            <th>Category</th>
                            <th>Points</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($pastEvents as $pe): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($pe['title']) ?></strong>
                                <div style="font-size:.75rem; color:var(--text-muted);">Reg: <?= date('d M Y', strtotime($pe['registered_at'])) ?></div>
                            </td>
                            <td>
                                <div><?= date('d M Y', strtotime($pe['event_date'])) ?></div>
                                <div style="font-size:.75rem; color:var(--text-muted);"><?= htmlspecialchars($pe['venue'] ?? 'TBA') ?></div>
                            </td>
                            <td><span class="badge" style="background:#f1f5f9; color:#475569;"><?= htmlspecialchars($pe['category']) ?></span></td>
                            <td>
                                <?php if ($pe['points_reward'] > 0): ?>
                                    <span style="color:#d97706; font-weight:700;">+<?= $pe['points_reward'] ?></span>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">—</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge" style="background:#dcfce7; color:#166534;"><i class="fa-solid fa-check me-1"></i>Attended</span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function confirmReg(id, title) {
    Swal.fire({
        title: 'Register for Event?',
        html: `Do you want to confirm your registration for <strong>${title}</strong>?`,
        icon: 'question', showCancelButton: true,
        confirmButtonColor: '#10b981', confirmButtonText: 'Yes, Register Me'
    }).then(r => {
        if (r.isConfirmed) {
            window.location.href = `events_action.php?action=register&id=${id}`;
        }
    });
}
function confirmCancel(id, title) {
    Swal.fire({
        title: 'Cancel Registration?',
        html: `Are you sure you want to cancel your registration for <strong>${title}</strong>?`,
        icon: 'warning', showCancelButton: true,
        confirmButtonColor: '#ef4444', confirmButtonText: 'Yes, Cancel'
    }).then(r => {
        if (r.isConfirmed) {
            window.location.href = `events_action.php?action=cancel&id=${id}`;
        }
    });
}

<?php if (isset($_SESSION['flash_success'])): ?>
    Swal.fire({icon: 'success', title: 'Success!', text: '<?= addslashes($_SESSION['flash_success']) ?>', timer:2000, showConfirmButton:false});
    <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>
<?php if (isset($_SESSION['flash_error'])): ?>
    Swal.fire({icon: 'error', title: 'Action Failed', text: '<?= addslashes($_SESSION['flash_error']) ?>'});
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>
</script>

<?php require_once '../includes/footer.php'; ?>

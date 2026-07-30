<?php
// student/documents.php - Student Document Management Module
$page_title = 'My Documents';
require_once '../config/db.php';
require_once '../includes/auth_check.php';

require_role('student');
require_once '../includes/header.php';

$student_id = $_SESSION['user_id'];
$db = getDB();

// Fetch Documents
$stmt = $db->prepare("SELECT * FROM student_documents WHERE student_id = ? ORDER BY created_at DESC");
$stmt->execute([$student_id]);
$docs = $stmt->fetchAll();
?>

<style>
/* Document Management Premium Styles */
.doc-hero {
    background: linear-gradient(135deg, #1e293b 0%, #334155 100%);
    border-radius: 16px; padding: 2rem 2.5rem; color: #fff; margin-bottom: 2rem;
    display: flex; align-items: center; justify-content: space-between; gap: 2rem; flex-wrap: wrap;
}
.doc-hero-left h2 { margin:0; font-size:1.6rem; font-weight:800; display:flex; align-items:center; gap:.75rem; }
.doc-hero-left p { margin:.4rem 0 0; opacity:.85; font-size:.9rem; }
.doc-upload-zone {
    background: #fff; border: 2px dashed #cbd5e1; border-radius: 16px; padding: 2.5rem; text-align: center;
    transition: all .2s; cursor: pointer; margin-bottom: 2rem;
}
.doc-upload-zone:hover, .doc-upload-zone.dragover { border-color: #6366f1; background: #f8fafc; }
.doc-upload-zone i { font-size: 3rem; color: #94a3b8; margin-bottom: 1rem; transition: color .2s; }
.doc-upload-zone:hover i { color: #6366f1; }
.doc-upload-zone h4 { margin:0 0 .5rem; font-weight:700; color:#334155; }
.doc-upload-zone p { margin:0; font-size:.85rem; color:#64748b; }

.doc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.5rem; }
.doc-card {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 1.25rem;
    transition: all .2s; display: flex; flex-direction: column;
}
.doc-card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,.08); border-color: #cbd5e1; }
.doc-icon {
    width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center;
    font-size: 1.5rem; margin-bottom: 1rem;
}
.doc-icon.pdf { background: #fee2e2; color: #ef4444; }
.doc-icon.img { background: #dcfce7; color: #10b981; }
.doc-icon.doc { background: #e0e7ff; color: #4f46e5; }
.doc-icon.other{background: #f1f5f9; color: #64748b; }
.doc-title { font-weight: 700; font-size: 1rem; color: #1e293b; margin-bottom: .25rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.doc-cat { display:inline-block; padding:.15rem .6rem; background:#f1f5f9; color:#475569; border-radius:20px; font-size:.7rem; font-weight:700; margin-bottom:.5rem; }
.doc-meta { font-size: .75rem; color: #64748b; display: flex; justify-content: space-between; align-items: center; margin-top: auto; padding-top: 1rem; border-top: 1px solid #f1f5f9; }
.doc-actions { display: flex; gap: .5rem; margin-top: 1rem; }
.doc-btn {
    flex: 1; padding: .4rem; border: none; border-radius: 8px; font-size: .8rem; font-weight: 600;
    cursor: pointer; transition: all .15s; display: flex; align-items: center; justify-content: center; gap: .35rem; text-decoration:none;
}
.doc-btn.view { background: #f8fafc; color: #334155; border: 1px solid #e2e8f0; }
.doc-btn.view:hover { background: #e2e8f0; }
.doc-btn.del { background: #fee2e2; color: #ef4444; }
.doc-btn.del:hover { background: #fecaca; }

#uploadForm { display: none; }
</style>

<div class="doc-hero">
    <div class="doc-hero-left">
        <h2><i class="fa-solid fa-folder-open" style="color:#60a5fa;"></i> Document Vault</h2>
        <p>Securely store your resumes, ID cards, external certificates, and essential files.</p>
    </div>
    <div class="doc-hero-right">
        <div style="background:rgba(255,255,255,.1); padding:1rem 1.5rem; border-radius:12px; text-align:center;">
            <div style="font-size:2rem; font-weight:900; line-height:1;"><?= count($docs) ?></div>
            <div style="font-size:.75rem; text-transform:uppercase; letter-spacing:1px; opacity:.8; margin-top:.3rem;">Saved Files</div>
        </div>
    </div>
</div>

<!-- Upload Zone -->
<label class="doc-upload-zone" id="dropZone" for="fileInput">
    <i class="fa-solid fa-cloud-arrow-up"></i>
    <h4>Upload New Document</h4>
    <p>Click to browse or drag & drop a file here (Max 5MB: PDF, JPG, PNG, DOCX)</p>
</label>

<!-- Hidden Form for Upload -->
<form id="uploadForm" action="documents_action.php" method="POST" enctype="multipart/form-data">
    <input type="hidden" name="action" value="upload">
    <input type="file" id="fileInput" name="document" accept=".pdf,.jpg,.jpeg,.png,.docx,.doc" onchange="showUploadModal()">
</form>

<!-- Documents Grid -->
<div class="doc-grid">
    <?php if (empty($docs)): ?>
        <div style="grid-column: 1 / -1; padding: 4rem 2rem; text-align: center; background: #fff; border-radius: 16px; border: 1px dashed #cbd5e1;">
            <i class="fa-solid fa-box-open" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 1rem;"></i>
            <h4 style="color: #475569; font-weight: 700; margin-bottom: .5rem;">Your vault is empty</h4>
            <p style="color: #94a3b8; font-size: .9rem;">Upload your first document using the zone above.</p>
        </div>
    <?php else: ?>
        <?php foreach ($docs as $d): 
            $ext = strtolower(pathinfo($d['file_name'], PATHINFO_EXTENSION));
            $iconClass = 'other'; $icon = 'fa-file';
            if ($ext === 'pdf') { $iconClass = 'pdf'; $icon = 'fa-file-pdf'; }
            elseif (in_array($ext, ['jpg','jpeg','png'])) { $iconClass = 'img'; $icon = 'fa-image'; }
            elseif (in_array($ext, ['doc','docx'])) { $iconClass = 'doc'; $icon = 'fa-file-word'; }
            $sizeKB = round($d['file_size'] / 1024);
            $sizeStr = $sizeKB > 1024 ? round($sizeKB/1024, 1).' MB' : $sizeKB.' KB';
        ?>
        <div class="doc-card">
            <div class="doc-icon <?= $iconClass ?>"><i class="fa-solid <?= $icon ?>"></i></div>
            <div class="doc-cat"><?= htmlspecialchars($d['category']) ?></div>
            <div class="doc-title" title="<?= htmlspecialchars($d['title']) ?>"><?= htmlspecialchars($d['title']) ?></div>
            <?php if (!empty($d['description'])): ?>
                <div style="font-size:.78rem; color:#64748b; margin-bottom:.5rem; line-height:1.4;"><?= htmlspecialchars(substr($d['description'],0,50)) ?>...</div>
            <?php endif; ?>
            <div class="doc-meta">
                <span><i class="fa-solid fa-hard-drive me-1"></i><?= $sizeStr ?></span>
                <span><?= date('d M Y', strtotime($d['created_at'])) ?></span>
            </div>
            <div class="doc-actions">
                <a href="<?= $base_url ?>/uploads/student_docs/<?= urlencode($d['file_name']) ?>" target="_blank" class="doc-btn view"><i class="fa-solid fa-eye"></i> View</a>
                <button type="button" class="doc-btn del" onclick="confirmDelete(<?= $d['id'] ?>, '<?= htmlspecialchars(addslashes($d['title'])) ?>')"><i class="fa-solid fa-trash"></i></button>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
// Drag and drop handling
const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');

['dragenter', 'dragover', 'dragleave', 'drop'].forEach(evt => dropZone.addEventListener(evt, preventDefaults));
function preventDefaults (e) { e.preventDefault(); e.stopPropagation(); }

['dragenter', 'dragover'].forEach(evt => dropZone.addEventListener(evt, () => dropZone.classList.add('dragover')));
['dragleave', 'drop'].forEach(evt => dropZone.addEventListener(evt, () => dropZone.classList.remove('dragover')));

dropZone.addEventListener('drop', e => {
    let dt = e.dataTransfer;
    let files = dt.files;
    if (files.length) { fileInput.files = files; showUploadModal(); }
});

function showUploadModal() {
    if (!fileInput.files.length) return;
    const file = fileInput.files[0];
    
    // Quick validate
    if (file.size > 5 * 1024 * 1024) {
        Swal.fire('File Too Large', 'Maximum file size is 5MB.', 'error');
        fileInput.value = ''; return;
    }
    
    Swal.fire({
        title: 'Upload Details',
        html: `
            <div style="text-align:left;">
                <p style="margin-bottom:1rem;font-size:.85rem;color:#64748b;">File: <strong>${file.name}</strong></p>
                <div class="mb-3">
                    <label class="form-label" style="font-weight:600;font-size:.85rem;">Title <span class="text-danger">*</span></label>
                    <input type="text" id="swal-title" class="form-control" placeholder="e.g. Resume 2024" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" style="font-weight:600;font-size:.85rem;">Category</label>
                    <select id="swal-cat" class="form-select">
                        <option value="Resume">Resume</option>
                        <option value="Certificate">Certificate</option>
                        <option value="ID Card">ID Card</option>
                        <option value="Report">Report</option>
                        <option value="Presentation">Presentation</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" style="font-weight:600;font-size:.85rem;">Description</label>
                    <textarea id="swal-desc" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
                </div>
            </div>
        `,
        showCancelButton: true, confirmButtonText: 'Upload', confirmButtonColor: '#4f46e5',
        preConfirm: () => {
            const t = document.getElementById('swal-title').value.trim();
            if(!t) { Swal.showValidationMessage('Title is required'); return false; }
            return {
                title: t,
                cat: document.getElementById('swal-cat').value,
                desc: document.getElementById('swal-desc').value
            }
        }
    }).then((res) => {
        if (res.isConfirmed) {
            const form = document.getElementById('uploadForm');
            // Add extra fields to form
            ['title','cat','desc'].forEach(k => {
                let input = document.createElement('input');
                input.type = 'hidden'; input.name = k; input.value = res.value[k];
                form.appendChild(input);
            });
            form.submit();
        } else {
            fileInput.value = ''; // Reset
        }
    });
}

function confirmDelete(id, title) {
    Swal.fire({
        title: 'Delete Document?',
        html: `Are you sure you want to delete <strong>${title}</strong>?<br>This cannot be undone.`,
        icon: 'warning', showCancelButton: true,
        confirmButtonColor: '#ef4444', confirmButtonText: 'Yes, Delete'
    }).then(r => {
        if (r.isConfirmed) {
            window.location.href = `documents_action.php?action=delete&id=${id}`;
        }
    });
}

// Flash messages
<?php if (isset($_SESSION['flash_success'])): ?>
    Swal.fire({icon: 'success', title: 'Success', text: '<?= addslashes($_SESSION['flash_success']) ?>', timer:2500, showConfirmButton:false});
    <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>
<?php if (isset($_SESSION['flash_error'])): ?>
    Swal.fire({icon: 'error', title: 'Error', text: '<?= addslashes($_SESSION['flash_error']) ?>'});
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>
</script>

<?php require_once '../includes/footer.php'; ?>

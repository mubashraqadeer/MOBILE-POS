<?php
require_once '../config.php';

if (!isLoggedIn()) { header('Location: ../index.php'); exit(); }

if (!isAdmin() && !isCashier()) {
    echo "Access Denied!";
    exit();
}

// ---------- Helpers ----------
function ensureDir($path) {
    if (!is_dir($path)) {
        mkdir($path, 0755, true);
    }
}

function safeUpload($file, $targetDir, $allowedExt = ['jpg','jpeg','png','pdf'], $maxBytes = 5000000) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return [false, 'Upload failed'];
    }
    if ($file['size'] > $maxBytes) {
        return [false, 'File is too large (max 5MB)'];
    }
    $origName = $file['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return [false, 'Invalid file type. Allowed: JPG, PNG, PDF'];
    }
    ensureDir($targetDir);

    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
    $newName = $safeBase . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $fullPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $newName;
    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        return [false, 'Could not save uploaded file'];
    }
    return [true, ['file_name' => $newName, 'orig_name' => $origName, 'mime' => $file['type'] ?? null, 'size' => $file['size']]];
}

// ---------- Load credit ----------
$credit_id = isset($_GET['credit_id']) ? intval($_GET['credit_id']) : 0;
if ($credit_id <= 0) { die('Invalid credit id'); }

$stmt = $pdo->prepare("SELECT * FROM credits WHERE id = ?");
$stmt->execute([$credit_id]);
$credit = $stmt->fetch();
if (!$credit) { die('Credit record not found'); }

// ---------- Actions ----------
$success = null; $error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_note'])) {
    $note = trim($_POST['credit_note'] ?? '');
    $stmt = $pdo->prepare("UPDATE credits SET credit_note = ? WHERE id = ?");
    $stmt->execute([$note !== '' ? $note : null, $credit_id]);
    $success = 'Note saved.';
    $credit['credit_note'] = $note;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_credit_doc'])) {
    $doc_type = $_POST['doc_type'] ?? 'other';
    [$ok, $res] = safeUpload($_FILES['doc_file'] ?? null, "../uploads/credits/{$credit_id}");
    if ($ok) {
        $stmt = $pdo->prepare("INSERT INTO credit_documents (credit_id, doc_type, file_path, file_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?, ?)");
        $filePath = "uploads/credits/{$credit_id}/" . $res['file_name'];
        $stmt->execute([$credit_id, $doc_type, $filePath, $res['orig_name'], $res['mime'], $res['size']]);
        $success = 'Document uploaded.';
    } else { $error = $res; }
}

// DELETE GUARANTOR DOCUMENT (Add this block)
if (isset($_GET['delete_g_doc_id'])) {
    $g_doc_id = intval($_GET['delete_g_doc_id']);
    // Check if the document exists
    $stmt = $pdo->prepare("SELECT * FROM guarantor_documents WHERE id = ?");
    $stmt->execute([$g_doc_id]);
    $g_doc = $stmt->fetch();
    
    if ($g_doc) {
        // 1. Delete the physical file from the server
        $abs_path = realpath(__DIR__ . '/../' . $g_doc['file_path']);
        if ($abs_path && str_contains($abs_path, 'uploads')) { 
            @unlink($abs_path); 
        }
        
        // 2. Delete the record from the database
        $pdo->prepare("DELETE FROM guarantor_documents WHERE id = ?")->execute([$g_doc_id]);
        
        // 3. Redirect back to clear the URL parameters
        header("Location: credit_details.php?credit_id=$credit_id&success=Guarantor document deleted"); 
        exit();
    }
}

// SAVE GUARANTOR (Logic Updated: Existing check removed)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_guarantor'])) {
    $role = $_POST['guarantor_role'];
    $name = trim($_POST['g_name']); 
    $phone = trim($_POST['g_phone']); 
    $cnic = trim($_POST['g_cnic']);
    $address = $_POST['g_address'];
    $relation = $_POST['g_relation'];

    $pdo->beginTransaction();
    try {
        // Insert or update based on CNIC
        $stmt = $pdo->prepare("INSERT INTO guarantors (name, phone, cnic, address, relation_with_customer) 
                               VALUES (?, ?, ?, ?, ?) 
                               ON DUPLICATE KEY UPDATE name=VALUES(name), phone=VALUES(phone), address=VALUES(address)");
        $stmt->execute([$name, $phone, $cnic, $address, $relation]);
        
        // Get the ID of the guarantor we just handled
        $stmt_get = $pdo->prepare("SELECT id FROM guarantors WHERE cnic = ?");
        $stmt_get->execute([$cnic]);
        $guarantor_id = $stmt_get->fetchColumn();

        // Link to this credit case
        $stmt_link = $pdo->prepare("INSERT INTO credit_guarantors (credit_id, guarantor_id, guarantor_role) 
                                    VALUES (?,?,?) 
                                    ON DUPLICATE KEY UPDATE guarantor_id=VALUES(guarantor_id)");
        $stmt_link->execute([$credit_id, $guarantor_id, $role]);

        $pdo->commit();
        $success = "Guarantor successfully linked!";
    } catch (Exception $e) { 
        $pdo->rollBack(); 
        $error = $e->getMessage(); 
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_guarantor_doc'])) {
    $guarantor_id = intval($_POST['guarantor_id']);
    [$ok, $res] = safeUpload($_FILES['g_doc_file'], "../uploads/guarantors/{$guarantor_id}");
    if ($ok) {
        $stmt = $pdo->prepare("INSERT INTO guarantor_documents (guarantor_id, doc_type, file_path, file_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$guarantor_id, $_POST['g_doc_type'], "uploads/guarantors/$guarantor_id/".$res['file_name'], $res['orig_name'], $res['mime'], $res['size']]);
        $success = "Guarantor doc uploaded.";
    } else { $error = $res; }
}

// ---------- Fetch final data ----------
$credit_docs = $pdo->query("SELECT * FROM credit_documents WHERE credit_id=$credit_id ORDER BY id DESC")->fetchAll();
$guarantors = $pdo->query("SELECT cg.guarantor_role, g.* FROM credit_guarantors cg JOIN guarantors g ON g.id = cg.guarantor_id WHERE cg.credit_id=$credit_id")->fetchAll();
$g1 = null; $g2 = null;
foreach($guarantors as $g) { if($g['guarantor_role']=='guarantor_1') $g1=$g; else $g2=$g; }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Details: <?php echo $credit['customer_name']; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; }
        .main-content { margin-left: 260px; min-height: 100vh; }
        .top-navbar { background: var(--accent); color: white; padding: 12px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .content-body { padding: 25px; }
        .card-custom { background: white; border-radius: 15px; border: none; box-shadow: 0 4px 20px rgba(0,0,0,0.05); padding: 20px; margin-bottom: 20px; }
        .section-title { font-size: 0.9rem; font-weight: 700; color: var(--dark); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px; display: flex; align-items: center; }
        .section-title i { margin-right: 10px; color: var(--accent); }
        .info-label { font-size: 0.75rem; color: #64748b; text-transform: uppercase; font-weight: 600; }
        .info-value { font-size: 1rem; color: #1e293b; font-weight: 700; }
        .badge-status { border-radius: 50px; padding: 5px 15px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; }
        .table-custom thead th { background: #f1f5f9; color: #475569; font-size: 0.7rem; border: none; }
        .action-btn { width: 30px; height: 30px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; border: none; transition: 0.2s; }
        .btn-delete { background: #fee2e2; color: #991b1b; }
        .btn-delete:hover { background: #ef4444; color: white; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
   <div class="top-navbar d-flex justify-content-between align-items-center">
       <h5 class="mb-0 fw-bold">CREDIT CASE FILE</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        <?php if($success || $error): ?>
            <div class="alert alert-<?php echo $success ? 'success' : 'danger'; ?> alert-dismissible fade show border-0 shadow-sm">
                <?php echo $success ?: $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-4">
                <div class="card-custom">
                    <div class="section-title"><i class="fas fa-user-circle"></i> Customer Profile</div>
                    <div class="mb-3">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($credit['customer_name']); ?></div>
                    </div>
                    <div class="mb-3">
                        <div class="info-label">Contact / Invoice</div>
                        <div class="info-value"><?php echo $credit['customer_phone']; ?> <span class="text-muted fw-normal">| INV-<?php echo $credit['invoice_no']; ?></span></div>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="info-label">Total Amount</span>
                        <span class="fw-bold">Rs. <?php echo number_format($credit['total_amount']); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="info-label">Paid</span>
                        <span class="fw-bold text-success">Rs. <?php echo number_format($credit['paid_amount']); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="info-label">Remaining</span>
                        <span class="fw-bold text-danger" style="font-size: 1.2rem;">Rs. <?php echo number_format($credit['due_amount']); ?></span>
                    </div>
                    
                    <form method="POST" class="mt-4">
                        <label class="info-label mb-1">Internal Note</label>
                        <textarea name="credit_note" class="form-control form-control-sm mb-2" rows="2"><?php echo htmlspecialchars($credit['credit_note'] ?? ''); ?></textarea>
                        <button name="save_note" class="btn btn-dark btn-sm w-100 rounded-pill">Update Note</button>
                    </form>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card-custom">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="section-title mb-0"><i class="fas fa-file-invoice"></i> Customer Documents</div>
                        <button class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#uploadBox">
                            <i class="fas fa-plus me-1"></i> Add Document
                        </button>
                    </div>

                    <div class="collapse mb-3" id="uploadBox">
                        <form method="POST" enctype="multipart/form-data" class="p-3 bg-light rounded-3">
                            <div class="row g-2">
                                <div class="col-md-5">
                                    <select class="form-select form-select-sm" name="doc_type" required>
                                        <option value="cnic_front">CNIC Front</option>
                                        <option value="cnic_back">CNIC Back</option>
                                        <option value="customer_photo">Customer Photo</option>
                                        <option value="utility_bill">Utility Bill</option>
                                        <option value="agreement_signed">Signed Agreement</option>
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <input type="file" name="doc_file" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" name="upload_credit_doc" class="btn btn-success btn-sm w-100">Upload</button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-custom align-middle">
                            <thead>
                                <tr>
                                    <th>Document Type</th>
                                    <th>File Name</th>
                                    <th>Upload Date</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($credit_docs as $d): ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border badge-status"><?php echo str_replace('_', ' ', $d['doc_type']); ?></span></td>
                                    <td><a href="../<?php echo $d['file_path']; ?>" target="_blank" class="text-decoration-none fw-bold text-primary small"><?php echo $d['file_name']; ?></a></td>
                                    <td class="text-muted small"><?php echo date('d M, Y', strtotime($d['uploaded_at'])); ?></td>
                                    <td class="text-end">
                                        <a href="?credit_id=<?php echo $credit_id; ?>&delete_doc_id=<?php echo $d['id']; ?>" class="action-btn btn-delete" onclick="return confirm('Delete document?')"><i class="fas fa-trash-alt"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="row">
                    <?php 
                    function drawGuarantor($label, $role, $data, $pdo, $cid) { ?>
                        <div class="col-md-6">
                            <div class="card-custom h-100">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="section-title"><i class="fas fa-shield-alt"></i> <?php echo $label; ?></div>
                                    <button class="btn btn-outline-dark btn-xs" style="font-size: 10px; padding: 2px 8px;" onclick="openGuarantorModal('<?php echo $role; ?>')">EDIT</button>
                                </div>
                                <?php if($data): ?>
                                    <div class="fw-bold text-dark"><?php echo $data['name']; ?></div>
                                    <div class="small text-muted mb-3"><?php echo $data['phone']; ?> | <?php echo $data['cnic']; ?></div>
                                    
                                    <form method="POST" enctype="multipart/form-data" class="mt-2 pt-2 border-top">
                                        <input type="hidden" name="guarantor_id" value="<?php echo $data['id']; ?>">
                                        <div class="input-group input-group-sm mb-2">
                                            <select name="g_doc_type" class="form-select" style="font-size: 11px;">
                                                <option value="cnic_front">CNIC Front</option>
                                                <option value="guarantor_photo">Photo</option>
                                            </select>
                                            <input type="file" name="g_doc_file" class="form-control" required>
                                            <button type="submit" name="upload_guarantor_doc" class="btn btn-success"><i class="fas fa-upload"></i></button>
                                        </div>
                                    </form>

                                    <?php 
                                    $docs = $pdo->prepare("SELECT * FROM guarantor_documents WHERE guarantor_id = ?");
                                    $docs->execute([$data['id']]);
                                    foreach($docs->fetchAll() as $gd): ?>
                                        <div class="d-flex justify-content-between align-items-center bg-light p-1 px-2 rounded mb-1" style="font-size: 11px;">
                                            <a href="../<?php echo $gd['file_path']; ?>" target="_blank" class="text-truncate" style="max-width:120px;"><?php echo $gd['file_name']; ?></a>
                                            <a href="?credit_id=<?php echo $cid; ?>&delete_g_doc_id=<?php echo $gd['id']; ?>" class="text-danger"><i class="fas fa-times"></i></a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4 text-muted small">No guarantor linked. Click EDIT to add.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php } 
                    drawGuarantor('PRIMARY GUARANTOR', 'guarantor_1', $g1, $pdo, $credit_id);
                    drawGuarantor('SECONDARY GUARANTOR', 'guarantor_2', $g2, $pdo, $credit_id);
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="gModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <form method="POST">
                <input type="hidden" name="guarantor_role" id="modal_role">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Set Guarantor Information</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="new_g_fields">
                        <div class="row g-2">
                            <div class="col-12 mb-2">
                                <label class="info-label">Full Name</label>
                                <input name="g_name" class="form-control" placeholder="Guarantor Name" required>
                            </div>
                            <div class="col-6 mb-2">
                                <label class="info-label">Phone</label>
                                <input name="g_phone" class="form-control" placeholder="Phone Number" required>
                            </div>
                            <div class="col-6 mb-2">
                                <label class="info-label">CNIC</label>
                                <input name="g_cnic" class="form-control" placeholder="CNIC Number" required>
                            </div>
                            <div class="col-12 mb-2">
                                <label class="info-label">Home Address</label>
                                <input name="g_address" class="form-control" placeholder="Complete Address">
                            </div>
                            <div class="col-12">
                                <label class="info-label">Relation</label>
                                <input name="g_relation" class="form-control" placeholder="e.g. Brother, Friend">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="save_guarantor" class="btn btn-teal w-100" style="background:var(--accent); color:white;">SAVE GUARANTOR</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function openGuarantorModal(role) {
        document.getElementById('modal_role').value = role;
        new bootstrap.Modal(document.getElementById('gModal')).show();
    }
</script>
</body>
</html>
<?php
require_once '../config.php';

if (!isLoggedIn()) { header('Location: ../index.php'); exit(); }

$credit_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($credit_id <= 0) { die('Invalid credit id'); }

// Fetch credit record
$stmt = $pdo->prepare("SELECT * FROM credits WHERE id = ?");
$stmt->execute([$credit_id]);
$credit = $stmt->fetch();
if (!$credit) { die('Credit record not found'); }

// Helper function to update totals
function update_credit_totals(PDO $pdo, int $credit_id): void {
    $stmt = $pdo->prepare("SELECT total_amount, paid_amount FROM credits WHERE id = ?");
    $stmt->execute([$credit_id]);
    $row = $stmt->fetch();
    if (!$row) return;

    $updated_due = floatval($row['total_amount']) - floatval($row['paid_amount']);
    $updated_status = ($updated_due <= 0) ? 'paid' : 'partial';

    $stmt = $pdo->prepare("UPDATE credits SET due_amount = ?, status = ? WHERE id = ?");
    $stmt->execute([$updated_due, $updated_status, $credit_id]);
}

// Logic for Pay, Delete, and Save (remains same as your original functional logic)
if (isset($_GET['delete_installment_id'])) {
    $iid = intval($_GET['delete_installment_id']);
    $stmt = $pdo->prepare("SELECT id, status FROM credit_installments WHERE id = ? AND credit_id = ?");
    $stmt->execute([$iid, $credit_id]);
    $inst = $stmt->fetch();
    if ($inst && $inst['status'] !== 'paid') {
        $pdo->prepare("DELETE FROM credit_installments WHERE id = ?")->execute([$iid]);
        $success = "Installment removed.";
    } else { $error = "Paid installment cannot be deleted."; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_installment'])) {
    $installment_id = intval($_POST['installment_id']);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM credit_installments WHERE id = ? AND credit_id = ? FOR UPDATE");
        $stmt->execute([$installment_id, $credit_id]);
        $inst = $stmt->fetch();
        if (!$inst || $inst['status'] === 'paid') { throw new Exception('Invalid or already paid'); }
        
        $amount = floatval($inst['amount']);
        $pdo->prepare("UPDATE credit_installments SET paid_amount = ?, paid_date = NOW(), status = 'paid' WHERE id = ?")->execute([$amount, $installment_id]);
        $pdo->prepare("INSERT INTO credit_payments (credit_id, amount_paid, note) VALUES (?, ?, ?)")->execute([$credit_id, $amount, "Installment #{$inst['installment_no']} paid"]);
        $pdo->prepare("UPDATE credits SET paid_amount = paid_amount + ? WHERE id = ?")->execute([$amount, $credit_id]);
        
        update_credit_totals($pdo, $credit_id);
        $pdo->commit();
        $success = "Installment payment recorded.";
        header("Refresh:0"); exit();
    } catch (Exception $e) { $pdo->rollBack(); $error = $e->getMessage(); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_plan'])) {
    $dates = $_POST['due_date'] ?? []; $amounts = $_POST['amount'] ?? [];
    $rows = [];
    for ($i = 0; $i < count($dates); $i++) {
        if (!empty($dates[$i]) && $amounts[$i] > 0) $rows[] = ['date' => $dates[$i], 'amt' => $amounts[$i]];
    }
    if (empty($rows)) { $error = "Please add installments."; }
    else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM credit_installments WHERE credit_id = ? AND status != 'paid'")->execute([$credit_id]);
            $stmt = $pdo->prepare("INSERT INTO credit_installments (credit_id, installment_no, due_date, amount) VALUES (?, ?, ?, ?)");
            foreach ($rows as $k => $r) { $stmt->execute([$credit_id, $k+1, $r['date'], $r['amt']]); }
            $pdo->commit(); $success = "Plan updated successfully.";
        } catch (Exception $e) { $pdo->rollBack(); $error = $e->getMessage(); }
    }
}

$stmt = $pdo->prepare("SELECT * FROM credit_installments WHERE credit_id = ? ORDER BY installment_no ASC");
$stmt->execute([$credit_id]);
$installments = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Installment Plan | Modern UI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; overflow-x: hidden; }
        
        .main-content { margin-left: 260px; min-height: 100vh; }
        .top-navbar { background: var(--accent); color: white; padding: 12px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .content-body { padding: 25px; }
        
        .card-custom { background: white; border-radius: 15px; border: none; box-shadow: 0 4px 20px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .card-header-custom { padding: 15px 25px; border-bottom: 1px solid #f0f0f0; background: transparent; display: flex; align-items: center; justify-content: space-between; }
        
        .stat-box { padding: 15px; border-radius: 12px; background: #fdf2f8; border: 1px solid #fce7f3; }
        .stat-label { font-size: 0.7rem; text-transform: uppercase; color: #0d9488;font-weight: 700; letter-spacing: 0.5px; }
        .stat-value { font-size: 1.1rem; font-weight: 800; color: var(--dark); }

        .table thead th { background: #f8fafc; color: #64748b; border: none; font-weight: 700; text-transform: uppercase; font-size: 0.7rem; padding: 15px; }
        .table tbody td { padding: 12px 15px; vertical-align: middle; border-bottom: 1px solid #f1f5f9; }

        .btn-pink { background: var(--accent); color: white; border-radius: 8px; font-weight: 600; transition: 0.3s; }
        .btn-pink:hover { background: #0d9488; color: white; transform: translateY(-1px); }
        
        .badge-paid { background: #dcfce7; color: #166534; border-radius: 50px; padding: 5px 12px; font-size: 0.7rem; font-weight: 700; }
        .badge-pending { background: #fef3c7; color: #92400e; border-radius: 50px; padding: 5px 12px; font-size: 0.7rem; font-weight: 700; }
        
        .form-control-custom { border-radius: 8px; border: 1px solid #e2e8f0; padding: 8px 12px; font-size: 0.9rem; }
        .form-control-custom:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(214, 51, 132, 0.1); }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
         <h5 class="mb-0 fw-bold"><i class="fas fa-calendar-check me-2"></i> INSTALLMENT PLANNING</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        <div class="card-custom p-4">
            <div class="row align-items-center">
                <div class="col-md-4 border-end">
                    <div class="d-flex align-items-center">
                        <div class="rounded-circle bg-pink text-white d-flex align-items-center justify-content-center me-3" style="width:50px; height:50px; background:var(--accent)">
                            <i class="fas fa-user fa-lg"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 fw-bold"><?php echo htmlspecialchars($credit['customer_name']); ?></h5>
                            <p class="text-muted small mb-0">INV-<?php echo $credit['invoice_no']; ?> | <?php echo $credit['customer_phone']; ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="row g-3 text-center">
                        <div class="col-4">
                            <div class="stat-label">Total Bill</div>
                            <div class="stat-value">Rs. <?php echo number_format($credit['total_amount']); ?></div>
                        </div>
                        <div class="col-4">
                            <div class="stat-label">Total Paid</div>
                            <div class="text-success fw-bold fs-5">Rs. <?php echo number_format($credit['paid_amount']); ?></div>
                        </div>
                        <div class="col-4">
                            <div class="stat-label">Outstanding</div>
                            <div class="text-danger fw-bold fs-5">Rs. <?php echo number_format($credit['due_amount']); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if(isset($success)): ?>
            <div class="alert alert-success border-0 shadow-sm rounded-3"> <i class="fas fa-check-circle me-2"></i> <?php echo $success; ?> </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-5">
                <div class="card-custom">
                    <div class="card-header-custom">
                        <span class="fw-bold"><i class="fas fa-edit me-2 text-primary"></i>Define Installments</span>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="addRow()"><i class="fas fa-plus me-1"></i> Row</button>
                    </div>
                    <div class="card-body p-0">
                        <form method="POST">
                            <table class="table mb-0" id="planTable">
                                <thead>
                                    <tr>
                                        <th width="10%">#</th>
                                        <th width="45%">Due Date</th>
                                        <th width="35%">Amount</th>
                                        <th width="10%"></th>
                                    </tr>
                                </thead>
                                <tbody id="planTbody">
                                    <?php if (count($installments) === 0): ?>
                                        <?php for($i=1;$i<=3;$i++): ?>
                                            <tr>
                                                <td class="text-center fw-bold text-muted"><?php echo $i; ?></td>
                                                <td><input type="date" name="due_date[]" class="form-control form-control-custom"></td>
                                                <td><input type="number" name="amount[]" class="form-control form-control-custom" placeholder="0.00"></td>
                                                <td></td>
                                            </tr>
                                        <?php endfor; ?>
                                    <?php else: ?>
                                        <?php foreach($installments as $it): ?>
                                            <tr>
                                                <td class="text-center fw-bold text-muted"><?php echo $it['installment_no']; ?></td>
                                                <td><input type="date" name="due_date[]" class="form-control form-control-custom" value="<?php echo $it['due_date']; ?>" <?php echo ($it['status']==='paid'?'disabled':''); ?>></td>
                                                <td><input type="number" name="amount[]" class="form-control form-control-custom" value="<?php echo $it['amount']; ?>" <?php echo ($it['status']==='paid'?'disabled':''); ?>></td>
                                                <td class="text-center">
                                                    <?php if($it['status'] !== 'paid'): ?>
                                                        <a href="?id=<?php echo $credit_id; ?>&delete_installment_id=<?php echo $it['id']; ?>" class="text-danger"><i class="fas fa-times"></i></a>
                                                    <?php else: ?>
                                                        <i class="fas fa-check-circle text-success"></i>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                            <div class="p-3 bg-light rounded-bottom text-end">
                                <button type="submit" name="save_plan" class="btn btn-dark px-4 rounded-pill"> <i class="fas fa-save me-2"></i> Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card-custom">
                    <div class="card-header-custom">
                        <span class="fw-bold"><i class="fas fa-list-check me-2 text-success"></i>Current Schedule</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Status</th>
                                    <th>Due Date</th>
                                    <th>Installment</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($installments as $it): 
                                    $isLate = ($it['status'] !== 'paid' && strtotime($it['due_date']) < strtotime(date('Y-m-d')));
                                ?>
                                <tr>
                                    <td>
                                        <?php if($it['status'] === 'paid'): ?>
                                            <span class="badge-paid">PAID</span>
                                        <?php else: ?>
                                            <span class="badge-pending"><?php echo $isLate ? 'OVERDUE' : 'PENDING'; ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-bold <?php echo $isLate ? 'text-danger' : ''; ?>"><?php echo date('d M, Y', strtotime($it['due_date'])); ?></div>
                                        <?php if($it['status'] === 'paid'): ?>
                                            <small class="text-muted">Paid on <?php echo date('d M', strtotime($it['paid_date'])); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">Rs. <?php echo number_format($it['amount']); ?></div>
                                        <small class="text-muted">Installment #<?php echo $it['installment_no']; ?></small>
                                    </td>
                                    <td class="text-end">
                                        <?php if($it['status'] !== 'paid'): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="installment_id" value="<?php echo $it['id']; ?>">
                                                <button type="submit" name="pay_installment" class="btn btn-pink btn-sm px-3 rounded-pill" onclick="return confirm('Confirm payment for this installment?')">
                                                    Mark Paid
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <i class="fas fa-check-double text-success me-2"></i>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($installments)): ?>
                                    <tr><td colspan="4" class="text-center py-5 text-muted">No plan defined yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function addRow() {
    const tbody = document.getElementById('planTbody');
    const idx = tbody.querySelectorAll('tr').length + 1;
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td class="text-center fw-bold text-muted">${idx}</td>
        <td><input type="date" name="due_date[]" class="form-control form-control-custom"></td>
        <td><input type="number" name="amount[]" class="form-control form-control-custom" placeholder="0.00"></td>
        <td class="text-center"><a href="javascript:void(0)" onclick="this.closest('tr').remove()" class="text-danger"><i class="fas fa-times"></i></a></td>
    `;
    tbody.appendChild(tr);
}
</script>
</body>
</html>
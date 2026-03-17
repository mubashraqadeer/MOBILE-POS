<?php
require_once '../config.php';

if (!isLoggedIn()) { header('Location: ../index.php'); exit(); }

// --- 1. Delete Credit Record Logic ---
if (isset($_GET['delete_id'])) {
    $del_id = $_GET['delete_id'];
    $stmt = $pdo->prepare("DELETE FROM credits WHERE id = ?");
    if($stmt->execute([$del_id])) {
        $success = "Record deleted successfully!";
    }
}

// --- 2. Payment Processing Logic ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['receive_payment'])) {
    $credit_id = $_POST['credit_id'];
    $pay_amount = floatval($_POST['pay_amount']);
    $note = $_POST['payment_note'] ?? 'Payment Received';
    
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("INSERT INTO credit_payments (credit_id, amount_paid, note) VALUES (?, ?, ?)");
        $stmt->execute([$credit_id, $pay_amount, $note]);

        $stmt = $pdo->prepare("SELECT total_amount, paid_amount FROM credits WHERE id = ?");
        $stmt->execute([$credit_id]);
        $row = $stmt->fetch();
        
        $updated_paid = $row['paid_amount'] + $pay_amount;
        $updated_due = $row['total_amount'] - $updated_paid;
        $updated_status = ($updated_due <= 0) ? 'paid' : 'partial';

        $stmt = $pdo->prepare("UPDATE credits SET paid_amount = ?, due_amount = ?, status = ? WHERE id = ?");
        $stmt->execute([$updated_paid, $updated_due, $updated_status, $credit_id]);
        
        $pdo->commit();
        $success = "Payment successfully recorded!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Error: " . $e->getMessage();
    }
}

// Search Logic
$search = $_GET['search'] ?? '';
$query = "SELECT * FROM credits";
$params = [];
if (!empty($search)) {
    $query .= " WHERE customer_name LIKE ? OR invoice_no LIKE ? OR customer_phone LIKE ?";
    $params = ["%$search%", "%$search%", "%$search%"];
}
$query .= " ORDER BY due_amount DESC, created_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$credits = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Credit Management | Professional</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; height: 100vh; overflow: hidden; }
        
        .main-content { margin-left: 260px; height: 100vh; display: flex; flex-direction: column; }
        .top-navbar { background: var(--accent); color: white; padding: 12px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        
        .content-body { flex: 1; overflow-y: auto; padding: 25px; }
        
        .card-custom { background: white; border-radius: 12px; border: none; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .table thead th { background: var(--dark); color: white; border: none; font-weight: 600; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.5px; padding: 15px; }
        .table tbody td { padding: 15px; vertical-align: middle; border-bottom: 1px solid #f0f0f0; }
        
        /* Status Badges */
        .badge-paid { background-color: #10b981; color: white; border-radius: 50px; padding: 5px 12px; font-weight: 500; }
        .badge-partial { background-color: #f59e0b; color: white; border-radius: 50px; padding: 5px 12px; font-weight: 500; }
        
        /* Search Bar Style */
        .search-area { max-width: 400px; }
        .search-area .input-group { border-radius: 50px; overflow: hidden; background: white; border: 1px solid #ddd; }
        .search-area input { border: none; box-shadow: none; padding-left: 20px; }
        .search-area button { background: white; border: none; color: #888; padding-right: 15px; }

        .action-btn { width: 32px; height: 32px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s; border: none; }
        .btn-view { background: #e2e8f0; color: #475569; }
        .btn-pay { background: #dcfce7; color: #166534; }
        .btn-delete { background: #fee2e2; color: #991b1b; }
        .action-btn:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }

        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-thumb { background: #ddd; border-radius: 10px; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase">Credit & Installments</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="search-area w-100">
                <form action="" method="GET">
                    <div class="input-group">
                        <input type="text" name="search" class="form-control" placeholder="Search customer or invoice..." value="<?php echo htmlspecialchars($search); ?>">
                        <button type="submit"><i class="fas fa-search"></i></button>
                    </div>
                </form>
            </div>
            <a href="pos.php" class="btn btn-dark px-4 rounded-pill shadow-sm">
                <i class="fas fa-plus me-2"></i> New Sale
            </a>
        </div>

        <?php if(isset($success)): ?>
            <div class="alert alert-success border-0 shadow-sm alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i> <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Customer & Invoice</th>
                            <th>Total Amount</th>
                            <th>Paid</th>
                            <th>Remaining</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($credits as $c): ?>
                        <tr>
                            <td class="text-muted"><?php echo date('d M, Y', strtotime($c['created_at'])); ?></td>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($c['customer_name']); ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;">INV-<?php echo $c['invoice_no']; ?></div>
                            </td>
                            <td class="fw-bold text-dark">Rs. <?php echo number_format($c['total_amount']); ?></td>
                            <td class="text-success fw-bold">Rs. <?php echo number_format($c['paid_amount']); ?></td>
                            <td>
                                <span class="fw-bold <?php echo $c['due_amount'] > 0 ? 'text-danger' : 'text-muted'; ?>">
                                    Rs. <?php echo number_format($c['due_amount']); ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <?php if($c['due_amount'] <= 0): ?>
                                    <span class="badge-paid small text-uppercase">Fully Paid</span>
                                <?php else: ?>
                                    <span class="badge-partial small text-uppercase">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-flex gap-2 justify-content-end">
                                    <a href="credit_details.php?credit_id=<?php echo $c['id']; ?>" class="action-btn btn-view" title="Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="credit_plan.php?id=<?php echo $c['id']; ?>" class="action-btn btn-view" style="background:#f1f5f9" title="Installment Plan">
                                        <i class="fas fa-calendar-alt"></i>
                                    </a>
                                    <?php if($c['due_amount'] > 0): ?>
                                        <button onclick="setupPayment(<?php echo $c['id']; ?>, '<?php echo $c['customer_name']; ?>', <?php echo $c['due_amount']; ?>, 'Full')" 
                                                class="action-btn btn-pay" title="Full Payment">
                                            <i class="fas fa-check-double"></i>
                                        </button>
                                        <button onclick="setupPayment(<?php echo $c['id']; ?>, '<?php echo $c['customer_name']; ?>', <?php echo $c['due_amount']; ?>, 'Installment')" 
                                                class="action-btn btn-pay" style="background:#fff7ed; color:#9a3412" title="Receive Installment">
                                            <i class="fas fa-coins"></i>
                                        </button>
                                    <?php endif; ?>
                                    <a href="?delete_id=<?php echo $c['id']; ?>" class="action-btn btn-delete" 
                                       onclick="return confirm('Permanent delete this record?');" title="Delete">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(count($credits) == 0): ?>
                            <tr><td colspan="7" class="text-center py-5 text-muted">No credit records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg">
            <form method="POST">
                <div class="modal-header border-0 pb-0">
                    <h6 class="modal-title fw-bold" id="modalTitle">Receive Payment</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="credit_id" id="modal_credit_id">
                    <div class="mb-3">
                        <small class="text-muted d-block">Customer</small>
                        <span id="modal_cust_name" class="fw-bold"></span>
                    </div>
                    <div class="p-3 bg-light rounded-3 mb-3 text-center">
                        <small class="text-muted text-uppercase d-block" style="font-size: 0.65rem;">Remaining Due</small>
                        <h4 class="text-danger fw-bold mb-0">Rs. <span id="modal_due_text"></span></h4>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Amount to Receive</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 text-muted">Rs.</span>
                            <input type="number" name="pay_amount" id="modal_pay_input" class="form-control border-start-0 ps-0 fw-bold" required min="1">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold small">Note (Optional)</label>
                        <input type="text" name="payment_note" id="modal_note_input" class="form-control form-control-sm" placeholder="e.g. 2nd Installment">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="submit" name="receive_payment" class="btn btn-pink w-100 py-2 fw-bold" style="background:var(--accent); color:white;">
                        CONFIRM RECEIPT <i class="fas fa-arrow-right ms-2"></i>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function setupPayment(id, name, due, type) {
        document.getElementById('modal_credit_id').value = id;
        document.getElementById('modal_cust_name').innerText = name;
        document.getElementById('modal_due_text').innerText = due.toLocaleString();
        
        const payInput = document.getElementById('modal_pay_input');
        const noteInput = document.getElementById('modal_note_input');
        const title = document.getElementById('modalTitle');

        if(type === 'Full') {
            title.innerText = "Receive Full Payment";
            payInput.value = due;
            payInput.readOnly = true;
            noteInput.value = "Full Payment Cleared";
        } else {
            title.innerText = "Receive Installment";
            payInput.value = "";
            payInput.readOnly = false;
            payInput.max = due;
            noteInput.value = "";
        }
        new bootstrap.Modal(document.getElementById('paymentModal')).show();
        setTimeout(() => payInput.focus(), 500);
    }
</script>
</body>
</html>
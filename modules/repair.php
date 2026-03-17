<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

if (!isAdmin() && !isTechnician()) {
    echo "Access Denied!";
    exit();
}

// --- LOGICS (UPDATED FROM PREVIOUS STABLE FILE) ---
function generateTicketNo() {
    return 'REP-' . date('ymd') . rand(100, 999);
}

// 1. Create Repair Ticket Logic
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_repair'])) {
    try {
        $ticket_no = generateTicketNo();
        $customer_name = $_POST['customer_name'];
        $customer_phone = $_POST['customer_phone'];
        $device_brand = $_POST['device_brand'];
        $device_model = $_POST['device_model'];
        $imei = $_POST['imei'] ?? '';
        $problem_description = $_POST['problem_description'];
        $estimated_cost = floatval($_POST['estimated_cost']);
        $advance_payment = floatval($_POST['advance_payment'] ?? 0);
        $advance_payment_mode = $_POST['advance_payment_mode'] ?? 'cash';
        $estimated_days = intval($_POST['estimated_days'] ?? 3);
        $status = 'pending';
        $technician_id = $_SESSION['user_id'];
        $received_date = date('Y-m-d H:i:s');
        
        // Calculate remaining amount
        $remaining_amount = $estimated_cost - $advance_payment;
        $payment_status = ($remaining_amount <= 0) ? 'paid' : 'pending';

        $stmt = $pdo->prepare("INSERT INTO repairs (ticket_no, customer_name, customer_phone, device_brand, device_model, imei, problem_description, estimated_cost, advance_payment, advance_payment_mode, remaining_amount, status, technician_id, received_date, estimated_days, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->execute([
            $ticket_no, $customer_name, $customer_phone, $device_brand, $device_model, 
            $imei, $problem_description, $estimated_cost, $advance_payment, 
            $advance_payment_mode, $remaining_amount, $status, $technician_id, 
            $received_date, $estimated_days, $payment_status
        ]);
        
        echo "<script>window.open('print_repair_receipt.php?ticket=$ticket_no', '_blank'); window.location.href='repair.php?success=Repair ticket #$ticket_no created! Due: Rs. $remaining_amount';</script>";
        exit();
    } catch (Exception $e) { $error = $e->getMessage(); }
}

// 2. Pay Remaining Balance Logic
if (isset($_GET['pay_due'])) {
    $t_no = $_GET['pay_due'];
    $stmt = $pdo->prepare("UPDATE repairs SET remaining_amount = 0, payment_status = 'paid' WHERE ticket_no = ?");
    if($stmt->execute([$t_no])) {
        header("Location: repair.php?success=Remaining payment received for $t_no");
        exit();
    }
}

// 3. Update Status Logic
if (isset($_GET['update_status']) && isset($_GET['ticket'])) {
    $target_status = $_GET['update_status'];
    $t_no = $_GET['ticket'];
    
    $completed_date = ($target_status == 'completed') ? date('Y-m-d H:i:s') : null;
    $stmt = $pdo->prepare("UPDATE repairs SET status = ?, completed_date = ? WHERE ticket_no = ?");
    $stmt->execute([$target_status, $completed_date, $t_no]);
    header("Location: repair.php?success=Ticket #$t_no status updated to $target_status");
    exit();
}

// 4. Delete Logic
if (isset($_GET['delete_ticket']) && isAdmin()) {
    $stmt = $pdo->prepare("DELETE FROM repairs WHERE ticket_no = ?");
    $stmt->execute([$_GET['delete_ticket']]);
    header("Location: repair.php?success=Record Deleted Successfully");
    exit();
}

// Search & Filter Logic
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status_filter'] ?? '';
$query = "SELECT r.*, u.full_name as technician_name FROM repairs r LEFT JOIN users u ON r.technician_id = u.id WHERE 1=1";
$params = [];
if ($search) { 
    $query .= " AND (r.ticket_no LIKE ? OR r.customer_name LIKE ? OR r.customer_phone LIKE ?)"; 
    $params = ["%$search%", "%$search%", "%$search%"]; 
}
if ($status_filter) { 
    $query .= " AND r.status = ?"; 
    $params[] = $status_filter; 
}
$query .= " ORDER BY r.received_date DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$repairs = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Repair Management | <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488;--bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; overflow: hidden; height: 100vh; }
        
        .main-content { margin-left: 260px; height: 100vh; display: flex; flex-direction: column; }
        .top-navbar { background: var(--accent); color: white; padding: 10px 25px; flex-shrink: 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .content-body { padding: 15px; flex-grow: 1; overflow-y: auto; }
        
        .card-custom { background: white; border-radius: 12px; border: none; box-shadow: 0 4px 15px rgba(0,0,0,0.05); margin-bottom: 15px; }
        .card-header-custom { padding: 12px 15px; border-bottom: 1px solid #f1f5f9; font-weight: 700; display: flex; align-items: center; justify-content: space-between; }
        
        .repair-list-container { max-height: 540px; overflow-y: auto; scrollbar-width: thin; }
        .repair-list-container::-webkit-scrollbar { width: 4px; }
        .repair-list-container::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        
        .form-label { font-size: 0.75rem; font-weight: 700; color: #64748b; margin-bottom: 2px; }
        .form-control-sm { border-radius: 6px; }

        .status-badge { font-size: 0.65rem; font-weight: 800; padding: 3px 8px; border-radius: 50px; text-transform: uppercase; }
        .bg-pending { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .bg-in_progress { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .bg-completed { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }

        .btn-action { width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; border: none; transition: 0.2s; text-decoration: none; cursor: pointer; }
        .btn-status-go { background: #e0f2fe; color: #0369a1; }
        .btn-status-done { background: #dcfce7; color: #166534; }
        .btn-pay { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
        .btn-print { background: #f1f5f9; color: #475569; }
        .btn-delete { background: #fee2e2; color: #991b1b; }
        
        .sticky-thead { position: sticky; top: 0; background: white; z-index: 10; border-bottom: 2px solid #f1f5f9; }
        .text-accent { color: var(--accent); }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase"></i> Repair Management</h5>
        <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 py-2 small mb-3 shadow-sm" role="alert">
                <i class="fas fa-check-circle me-1"></i> <?php echo htmlspecialchars($_GET['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 0.8rem;"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 py-2 small mb-3 shadow-sm" role="alert">
                <i class="fas fa-exclamation-triangle me-1"></i> <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 0.8rem;"></button>
            </div>
        <?php endif; ?>

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card-custom p-3">
                    <label class="form-label">Quick Search</label>
                    <form method="GET" class="input-group input-group-sm">
                        <input type="text" name="search" class="form-control" placeholder="Ticket/Customer/Phone..." value="<?php echo htmlspecialchars($search); ?>">
                        <button class="btn btn-dark" type="submit"><i class="fas fa-search"></i></button>
                    </form>
                </div>

                <div class="card-custom">
                    <div class="card-header-custom">
                        <span><i class="fas fa-plus-circle text-pink me-1" style="color:var(--accent)"></i> New Entry</span>
                    </div>
                    <div class="card-body p-3">
                        <form method="POST">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label">Customer Name</label>
                                    <input type="text" name="customer_name" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Phone Number</label>
                                    <input type="text" name="customer_phone" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Brand</label>
                                    <input type="text" name="device_brand" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Model</label>
                                    <input type="text" name="device_model" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Fault/Problem</label>
                                    <textarea name="problem_description" class="form-control form-control-sm" rows="2" required></textarea>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Est. Cost</label>
                                    <input type="number" name="estimated_cost" id="cost" class="form-control form-control-sm" required oninput="calc()">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Advance</label>
                                    <input type="number" name="advance_payment" id="adv" class="form-control form-control-sm" value="0" oninput="calc()">
                                </div>
                                <div class="col-12 mt-2">
                                    <div class="p-2 rounded bg-light text-center small fw-bold">
                                        Remaining Due: <span id="rem" class="text-accent">Rs. 0</span>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" name="create_repair" class="btn btn-dark w-100 fw-bold mt-3 btn-sm py-2">SAVE & PRINT SLIP</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card-custom">
                    <div class="card-header-custom">
                        <span><i class="fas fa-list-ul text-pink me-1" style="color:var(--accent)"></i> Recent Repairs</span>
                        <div class="btn-group btn-group-sm">
                            <a href="repair.php" class="btn btn-outline-secondary <?php echo !$status_filter?'active':''; ?>">All</a>
                            <a href="?status_filter=pending" class="btn btn-outline-warning <?php echo $status_filter=='pending'?'active':''; ?>">Pending</a>
                        </div>
                    </div>
                    <div class="repair-list-container">
                        <table class="table table-hover mb-0" style="font-size: 0.85rem;">
                            <thead class="sticky-thead">
                                <tr>
                                    <th class="py-3 px-3">Ticket / Device</th>
                                    <th class="py-3">Status</th>
                                    <th class="py-3">Balance Due</th>
                                    <th class="py-3 text-end px-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(empty($repairs)): ?>
                                    <tr><td colspan="4" class="text-center py-5 text-muted">No repair records found.</td></tr>
                                <?php else: foreach ($repairs as $r): ?>
                                <tr>
                                    <td class="px-3">
                                        <div class="fw-bold">#<?php echo $r['ticket_no']; ?></div>
                                        <div class="text-muted small"><?php echo $r['device_brand'].' '.$r['device_model']; ?></div>
                                    </td>
                                    <td>
                                        <span class="status-badge bg-<?php echo $r['status']; ?>">
                                            <?php echo str_replace('_',' ',$r['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-bold <?php echo ($r['remaining_amount'] > 0) ? 'text-danger' : 'text-success'; ?>">
                                            Rs. <?php echo number_format($r['remaining_amount']); ?>
                                        </div>
                                        <?php if($r['remaining_amount'] <= 0): ?>
                                            <small class="text-success" style="font-size: 0.6rem;">FULLY PAID</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end px-3">
                                        <div class="d-flex gap-1 justify-content-end">
                                            <?php if($r['remaining_amount'] > 0): ?>
                                                <a href="?pay_due=<?php echo $r['ticket_no']; ?>" class="btn-action btn-pay" title="Clear Remaining Balance" onclick="return confirm('Clear remaining balance of Rs. <?php echo $r['remaining_amount']; ?>?')">
                                                    <i class="fas fa-hand-holding-usd"></i>
                                                </a>
                                            <?php endif; ?>

                                            <?php if($r['status'] == 'pending'): ?>
                                                <a href="?update_status=in_progress&ticket=<?php echo $r['ticket_no']; ?>" class="btn-action btn-status-go" title="Start Working"><i class="fas fa-play"></i></a>
                                            <?php elseif($r['status'] == 'in_progress'): ?>
                                                <a href="?update_status=completed&ticket=<?php echo $r['ticket_no']; ?>" class="btn-action btn-status-done" title="Mark Fixed"><i class="fas fa-check"></i></a>
                                            <?php endif; ?>

                                            <a href="print_repair_receipt.php?ticket=<?php echo $r['ticket_no']; ?>" target="_blank" class="btn-action btn-print" title="Print Slip"><i class="fas fa-print"></i></a>
                                            
                                            <?php if(isAdmin()): ?>
                                                <a href="?delete_ticket=<?php echo $r['ticket_no']; ?>" onclick="return confirm('Delete this ticket permanently?')" class="btn-action btn-delete" title="Delete"><i class="fas fa-trash-alt"></i></a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function calc() {
        let c = document.getElementById('cost').value || 0;
        let a = document.getElementById('adv').value || 0;
        let due = c - a;
        document.getElementById('rem').innerText = 'Rs. ' + due.toLocaleString();
    }
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
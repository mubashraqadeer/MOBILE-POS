<?php
require_once '../config.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit();
}

// Handle delete action
if (isset($_GET['delete_return'])) {
    if (!isAdmin()) {
        echo "<script>alert('Only admin can delete returns!'); window.history.back();</script>";
        exit();
    }
    
    $return_id = $_GET['delete_return'];
    
    try {
        $returns_table_exists = false;
        try {
            $pdo->query("SELECT 1 FROM returns LIMIT 1");
            $returns_table_exists = true;
        } catch (Exception $e) {}
        
        if ($returns_table_exists) {
            $stmt = $pdo->prepare("DELETE FROM returns WHERE return_id = ?");
            $stmt->execute([$return_id]);
            $stmt = $pdo->prepare("UPDATE mobiles m INNER JOIN returns r ON m.id = r.mobile_id SET m.status = 'available' WHERE r.return_id = ?");
            $stmt->execute([$return_id]);
            $stmt = $pdo->prepare("UPDATE mobiles m INNER JOIN returns r ON m.id = r.exchange_mobile_id SET m.status = 'available' WHERE r.return_id = ?");
            $stmt->execute([$return_id]);
            $_SESSION['success'] = "Return record deleted successfully!";
        } else {
            $stmt = $pdo->prepare("UPDATE sales SET status = 'void' WHERE invoice_no = ?");
            $stmt->execute([$return_id]);
            $_SESSION['success'] = "Return record marked as void!";
        }
        header('Location: returns.php');
        exit();
    } catch (Exception $e) {
        $error = "Error deleting record: " . $e->getMessage();
    }
}

// Process return

// Process return
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['process_return'])) {
    $imei_input = trim($_POST['imei']);
    $return_type = $_POST['return_type'];
    $reason = $_POST['reason'];
    $action = $_POST['action'];
    $refund_amount = $_POST['refund_amount'] ?? 0;
    $exchange_mobile_id = $_POST['exchange_mobile_id'] ?? null;
    
    $pdo->beginTransaction();
    try {
        if (empty($imei_input)) throw new Exception("IMEI or Invoice is required!");
        
        // Mobile aur Original Sale ki detail nikalna
        $stmt = $pdo->prepare("SELECT m.*, s.invoice_no as original_invoice, s.customer_name, s.customer_phone 
                              FROM mobiles m 
                              JOIN sales s ON m.id = s.mobile_id 
                              WHERE m.imei1 = ? OR m.imei2 = ? OR s.invoice_no = ? 
                              ORDER BY s.sale_date DESC LIMIT 1");
        $stmt->execute([$imei_input, $imei_input, $imei_input]);
        $sale_data = $stmt->fetch();
        
        if (!$sale_data) throw new Exception("No sale record found for this IMEI/Invoice!");

        $return_id = 'RET-' . date('YmdHis');
        
        if ($action == 'refund') {
            // 1. Mobile ko wapis available karna
            $stmt = $pdo->prepare("UPDATE mobiles SET status = 'available', quantity = quantity + 1 WHERE id = ?");
            $stmt->execute([$sale_data['id']]);
            
            if ($refund_amount <= 0) $refund_amount = $sale_data['sale_price'];

            // 2. Sales table mein negative entry (Accounting ke liye)
            $stmt = $pdo->prepare("INSERT INTO sales (invoice_no, mobile_id, total_amount, payment_mode, payment_status, customer_name, customer_phone, sold_by, sale_date, description) 
                                 VALUES (?, ?, ?, 'cash', 'full', ?, ?, ?, NOW(), 'Return/Refund')");
            $stmt->execute([$return_id, $sale_data['id'], -$refund_amount, $sale_data['customer_name'], $sale_data['customer_phone'], $_SESSION['user_id']]);
            
            // 3. RETURNS TABLE MEIN DATA INSERT (Ye aapka main fix hai)
            $stmt = $pdo->prepare("INSERT INTO returns (return_id, original_invoice_no, mobile_id, imei, return_type, reason, action, refund_amount, customer_name, customer_phone, processed_by, return_date, status) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'processed')");
            $stmt->execute([
                $return_id, 
                $sale_data['original_invoice'], 
                $sale_data['id'], 
                $sale_data['imei1'], 
                $return_type, 
                $reason, 
                'refund', 
                $refund_amount, 
                $sale_data['customer_name'], 
                $sale_data['customer_phone'], 
                $_SESSION['user_id']
            ]);

            $success = "Refund processed and record saved!";

        } elseif ($action == 'exchange') {
            if (!$exchange_mobile_id) throw new Exception("Please select a mobile for exchange!");

            // 1. Purana mobile available (+1) aur naya mobile sold (-1)
            $pdo->prepare("UPDATE mobiles SET status = 'available', quantity = quantity + 1 WHERE id = ?")->execute([$sale_data['id']]);
            $pdo->prepare("UPDATE mobiles SET status = 'sold', quantity = quantity - 1 WHERE id = ?")->execute([$exchange_mobile_id]);
            
            // 2. Returns table mein exchange ka record
            $stmt = $pdo->prepare("INSERT INTO returns (return_id, original_invoice_no, mobile_id, exchange_mobile_id, imei, return_type, reason, action, refund_amount, customer_name, customer_phone, processed_by, return_date, status) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'processed')");
            $stmt->execute([
                $return_id, 
                $sale_data['original_invoice'], 
                $sale_data['id'], 
                $exchange_mobile_id, 
                $sale_data['imei1'], 
                $return_type, 
                $reason, 
                'exchange', 
                0, 
                $sale_data['customer_name'], 
                $sale_data['customer_phone'], 
                $_SESSION['user_id']
            ]);
            
            $success = "Exchange processed and record saved!";
        }
        
        $pdo->commit();
        echo "<script>window.open('generate_return_slip.php?return_id=$return_id&autoprint=1', '_blank'); window.location.href = 'returns.php?success=" . urlencode($success) . "';</script>";
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

$available_mobiles = $pdo->query("SELECT * FROM mobiles WHERE quantity > 0 ORDER BY brand, model")->fetchAll();
try {
    $pdo->query("SELECT 1 FROM returns LIMIT 1");
    $returns_table_exists = true;
} catch (Exception $e) { $returns_table_exists = false; }

if ($returns_table_exists) {
    $recent_returns = $pdo->query("SELECT r.*, m.brand, m.model, u.full_name as processed_by_name FROM returns r LEFT JOIN mobiles m ON r.mobile_id = m.id LEFT JOIN users u ON r.processed_by = u.id ORDER BY r.return_date DESC LIMIT 20")->fetchAll();
} else {
    $recent_returns = $pdo->query("SELECT s.*, m.brand, m.model, u.full_name as processed_by_name FROM sales s LEFT JOIN mobiles m ON s.mobile_id = m.id LEFT JOIN users u ON s.sold_by = u.id WHERE s.invoice_no LIKE 'RET-%' OR s.description LIKE '%Return%' ORDER BY s.sale_date DESC LIMIT 20")->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Returns & Exchange | <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; overflow: hidden; height: 100vh; }
        
        .main-content { margin-left: 260px; height: 100vh; display: flex; flex-direction: column; }
        .top-navbar { background: var(--accent); color: white; padding: 12px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); flex-shrink: 0; }
        .content-body { padding: 20px; flex-grow: 1; overflow-y: auto; }
        
        .card-custom { background: white; border-radius: 15px; border: none; box-shadow: 0 4px 20px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-header-custom { padding: 15px 20px; border-bottom: 1px solid #f1f5f9; font-weight: 700; color: var(--dark); display: flex; align-items: center; justify-content: space-between; }
        
        /* Compact Form */
        .form-label { font-size: 0.8rem; font-weight: 700; color: #64748b; margin-bottom: 4px; }
        .form-control, .form-select { border-radius: 8px; border: 1px solid #e2e8f0; padding: 8px 12px; font-size: 0.9rem; }
        .form-control:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(214, 51, 132, 0.1); }

        /* Slider / Scrollable List */
        .returns-list-container { max-height: 480px; overflow-y: auto; scrollbar-width: thin; }
        .returns-list-container::-webkit-scrollbar { width: 5px; }
        .returns-list-container::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        
        .return-item { border-bottom: 1px solid #f1f5f9; padding: 12px 15px; transition: 0.2s; }
        .return-item:hover { background: #fff1f8; }
        
        .action-btn { width: 30px; height: 30px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; border: none; transition: 0.2s; }
        .btn-print { background: #e0f2fe; color: #0369a1; }
        .btn-delete { background: #fee2e2; color: #991b1b; }
        
        .badge-refund { background: #fff1f2; color: #e11d48; font-size: 0.7rem; }
        .badge-exchange { background: #f0fdf4; color: #166534; font-size: 0.7rem; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-uppercase"></i> Returns & Exchanges</h5>
         <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
       <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm py-2 small mb-3" role="alert">
            <div>
                <i class="fas fa-check-circle me-1"></i> 
                <?php echo htmlspecialchars($_GET['success']); ?>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 0.8rem;"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm py-2 small mb-3" role="alert">
            <div>
                <i class="fas fa-exclamation-triangle me-1"></i> 
                <?php echo htmlspecialchars($error); ?>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="padding: 0.8rem;"></button>
        </div>
    <?php endif; ?>

        <div class="row g-3">
            <div class="col-lg-5">
                <div class="card-custom">
                    <div class="card-header-custom">
                        <span><i class="fas fa-plus-circle text-accent me-1"></i> New Entry</span>
                    </div>
                    <div class="card-body p-3">
                        <form method="POST" id="returnForm">
                            <div class="mb-2">
                                <label class="form-label">IMEI or Invoice #</label>
                                <input type="text" class="form-control fw-bold" name="imei" required placeholder="Scan or type here...">
                            </div>
                            
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label">Return Type</label>
                                    <select class="form-select" name="return_type" required>
                                        <option value="defective">Defective</option>
                                        <option value="wrong_item">Wrong Item</option>
                                        <option value="customer_change">Change of Mind</option>
                                        <option value="warranty">Warranty</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Action</label>
                                    <div class="d-flex gap-2 mt-1">
                                        <input type="radio" class="btn-check" name="action" id="act_refund" value="refund" checked onchange="toggleAction()">
                                        <label class="btn btn-outline-danger btn-sm w-100" for="act_refund">Refund</label>
                                        
                                        <input type="radio" class="btn-check" name="action" id="act_exchange" value="exchange" onchange="toggleAction()">
                                        <label class="btn btn-outline-success btn-sm w-100" for="act_exchange">Exch.</label>
                                    </div>
                                </div>
                            </div>

                            <div class="my-2" id="refund_div">
                                <label class="form-label">Refund Amount (0 = Full)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rs.</span>
                                    <input type="number" class="form-control" name="refund_amount" value="0">
                                </div>
                            </div>

                            <div class="my-2 d-none" id="exchange_div">
                                <label class="form-label">Select Replacement Device</label>
                                <select class="form-select" name="exchange_mobile_id" id="exchange_select">
                                    <option value="">-- Choose Mobile --</option>
                                    <?php foreach ($available_mobiles as $m): ?>
                                        <option value="<?php echo $m['id']; ?>"><?php echo $m['brand'].' '.$m['model']; ?> (Rs. <?php echo number_format($m['sale_price']); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Reason/Note</label>
                                <textarea class="form-control" name="reason" rows="2" placeholder="Optional details..."></textarea>
                            </div>

                            <button type="submit" name="process_return" class="btn btn-dark w-100 fw-bold py-2 shadow-sm">
                                <i class="fas fa-check-double me-2"></i> PROCESS NOW
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card-custom">
                    <div class="card-header-custom">
                        <span><i class="fas fa-history text-accent me-1"></i> Recent Records</span>
                        <span class="badge bg-light text-dark rounded-pill fw-normal" style="font-size: 0.7rem;"><?php echo count($recent_returns); ?> Total</span>
                    </div>
                    <div class="returns-list-container">
                        <?php if (empty($recent_returns)): ?>
                            <div class="p-5 text-center text-muted">No records found.</div>
                        <?php else: foreach ($recent_returns as $r): 
                            $is_refund = (strpos($r['invoice_no'] ?? '', 'RET-') === 0 || strpos($r['description'] ?? '', 'Return') !== false);
                            $ret_id = $r['return_id'] ?? $r['invoice_no'];
                        ?>
                            <div class="return-item d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-bold text-dark mb-0" style="font-size: 0.9rem;"><?php echo htmlspecialchars($r['brand'] . ' ' . $r['model']); ?></div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge <?php echo $is_refund ? 'badge-refund' : 'badge-exchange'; ?> rounded-pill">
                                            <?php echo $is_refund ? 'REFUND' : 'EXCHANGE'; ?>
                                        </span>
                                        <small class="text-muted" style="font-size: 0.75rem;">ID: <?php echo $ret_id; ?></small>
                                    </div>
                                </div>
                                <div class="text-end d-flex align-items-center gap-3">
                                    <div class="me-2">
                                        <div class="fw-bold text-dark" style="font-size: 0.85rem;">
                                            <?php echo $is_refund ? 'Rs. '.number_format(abs($r['total_amount'] ?? $r['refund_amount'] ?? 0)) : 'Exchanged'; ?>
                                        </div>
                                        <small class="text-muted d-block" style="font-size: 0.7rem;"><?php echo date('d M, h:i A', strtotime($r['sale_date'] ?? $r['return_date'])); ?></small>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <a href="generate_return_slip.php?return_id=<?php echo $ret_id; ?>" target="_blank" class="action-btn btn-print" title="Print"><i class="fas fa-print"></i></a>
                                        <?php if(isAdmin()): ?>
                                            <a href="?delete_return=<?php echo $ret_id; ?>" onclick="return confirm('Delete record?')" class="action-btn btn-delete" title="Delete"><i class="fas fa-trash-alt"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function toggleAction() {
        const isRefund = document.getElementById('act_refund').checked;
        document.getElementById('refund_div').classList.toggle('d-none', !isRefund);
        document.getElementById('exchange_div').classList.toggle('d-none', isRefund);
    }
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
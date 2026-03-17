<?php
require_once '../config.php';

if (!isLoggedIn()) { header('Location: ../index.php'); exit(); }

function normalize_phone($phone) {
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') return '';
    if (strlen($digits) === 11 && substr($digits, 0, 2) === '03') {
        return '92' . substr($digits, 1);
    }
    if (strlen($digits) === 10 && substr($digits, 0, 1) === '3') {
        return '92' . $digits;
    }
    if (substr($digits, 0, 2) === '92') {
        return $digits;
    }
    return $digits;
}

$today = date('Y-m-d');

// Today due
$stmt = $pdo->prepare(
    "SELECT ci.*, c.invoice_no, c.customer_name, c.customer_phone
     FROM credit_installments ci
     JOIN credits c ON c.id = ci.credit_id
     WHERE ci.status <> 'paid' AND ci.due_date = ?
     ORDER BY ci.due_date ASC, ci.installment_no ASC"
);
$stmt->execute([$today]);
$today_due = $stmt->fetchAll();

// Overdue
$stmt = $pdo->prepare(
    "SELECT ci.*, c.invoice_no, c.customer_name, c.customer_phone
     FROM credit_installments ci
     JOIN credits c ON c.id = ci.credit_id
     WHERE ci.status <> 'paid' AND ci.due_date < ?
     ORDER BY ci.due_date ASC, ci.installment_no ASC"
);
$stmt->execute([$today]);
$overdue = $stmt->fetchAll();

function build_message($name, $invoice, $no, $amount, $due_date) {
    $d = date('d-M-Y', strtotime($due_date));
    $amt = number_format((float)$amount);
    $nm = trim((string)$name);
    if ($nm === '') $nm = 'Customer';
    return "Assalam o Alaikum {$nm}, your installment #{$no} (Invoice #{$invoice}) amount {$amt} and due date {$d}. Kindly pay your installment. Thank you.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Due Reminders | <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --accent: #0d9488; --bg: #f8f9fa; --dark: #1e293b; }
        body { background-color: var(--bg); font-family: 'Inter', sans-serif; }
        
        .main-content { margin-left: 260px; min-height: 100vh; }
        .top-navbar { background: var(--accent); color: white; padding: 12px 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .content-body { padding: 25px; }
        
        .card-custom { background: white; border-radius: 15px; border: none; box-shadow: 0 4px 20px rgba(0,0,0,0.05); margin-bottom: 25px; overflow: hidden; }
        .card-header-custom { padding: 15px 25px; background: #fff; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; }
        
        .table thead th { background: #f8fafc; color: #64748b; border: none; font-weight: 700; text-transform: uppercase; font-size: 0.75rem; padding: 15px; }
        .table tbody td { padding: 15px; vertical-align: middle; border-bottom: 1px solid #f1f5f9; }

        .btn-whatsapp { background: #25D366; color: white; border-radius: 8px; font-weight: 600; transition: 0.3s; padding: 5px 15px; border: none; }
        .btn-whatsapp:hover { background: #128C7E; color: white; transform: scale(1.05); }
        
        .badge-count { background: #fdf2f8; color: var(--accent); font-weight: 800; border-radius: 50px; padding: 4px 12px; font-size: 0.8rem; }
        .overdue-row { background-color: #fff5f5; }
        .text-accent { color: var(--accent); }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-navbar d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold"></i> PAYMENT REMINDERS</h5>
         <div class="d-flex align-items-center gap-3">
            <span class="small"><i class="far fa-calendar-alt me-2"></i><?php echo date('d M, Y'); ?></span>
            <div class="vr bg-white opacity-25" style="height: 20px;"></div>
            <a href="../logout.php" class="text-white"><i class="fas fa-power-off"></i></a>
        </div>
    </div>

    <div class="content-body">
        
        <div class="card-custom">
            <div class="card-header-custom">
                <span class="fw-bold text-dark"><i class="fas fa-calendar-day text-primary me-2"></i> Due Today (<?php echo date('d M, Y'); ?>)</span>
                <span class="badge-count"><?php echo count($today_due); ?> Pending</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Customer Name</th>
                            <th>Inst #</th>
                            <th>Amount</th>
                            <th class="text-center">Send Notification</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($today_due)): ?>
                            <tr><td colspan="5" class="text-center py-5 text-muted">No payment due</td></tr>
                        <?php else: foreach ($today_due as $r): 
                            $phone = normalize_phone($r['customer_phone']);
                            $msg = build_message($r['customer_name'], $r['invoice_no'], $r['installment_no'], $r['amount'], $r['due_date']);
                            $wa = $phone ? ('https://wa.me/' . $phone . '?text=' . urlencode($msg)) : '';
                        ?>
                            <tr>
                                <td class="fw-bold">#<?php echo $r['invoice_no']; ?></td>
                                <td>
                                    <div class="fw-bold"><?php echo htmlspecialchars($r['customer_name']); ?></div>
                                    <small class="text-muted"><i class="fas fa-phone-alt small me-1"></i> <?php echo $r['customer_phone']; ?></small>
                                </td>
                                <td><span class="badge bg-light text-dark rounded-pill px-3">Inst. <?php echo $r['installment_no']; ?></span></td>
                                <td class="fw-bold text-dark">Rs. <?php echo number_format($r['amount']); ?></td>
                                <td class="text-center">
                                    <?php if($wa): ?>
                                        <a href="<?php echo $wa; ?>" target="_blank" class="btn-whatsapp btn-sm d-inline-block">
                                            <i class="fab fa-whatsapp me-1"></i> Send Reminder
                                        </a>
                                    <?php else: ?>
                                        <span class="text-danger small">No Phone</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card-custom">
            <div class="card-header-custom border-start border-4 border-danger">
                <span class="fw-bold text-danger"><i class="fas fa-exclamation-triangle me-2"></i> Overdue Installments</span>
                <span class="badge bg-danger rounded-pill"><?php echo count($overdue); ?> Overdue</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Due Date</th>
                            <th>Days Late</th>
                            <th>Customer</th>
                            <th>Amount</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($overdue)): ?>
                           
                        <?php else: foreach ($overdue as $r): 
                            $phone = normalize_phone($r['customer_phone']);
                            $msg = build_message($r['customer_name'], $r['invoice_no'], $r['installment_no'], $r['amount'], $r['due_date']);
                            $wa = $phone ? ('https://wa.me/' . $phone . '?text=' . urlencode($msg)) : '';
                            $days_late = (int)floor((strtotime($today) - strtotime($r['due_date'])) / 86400);
                        ?>
                            <tr class="overdue-row">
                                <td class="text-danger fw-bold"><?php echo date('d M, Y', strtotime($r['due_date'])); ?></td>
                                <td><span class="badge bg-danger px-2"><?php echo $days_late; ?> Days</span></td>
                                <td>
                                    <div class="fw-bold"><?php echo htmlspecialchars($r['customer_name']); ?></div>
                                    <small class="text-muted">Inv #<?php echo $r['invoice_no']; ?></small>
                                </td>
                                <td class="fw-bold text-danger">Rs. <?php echo number_format($r['amount']); ?></td>
                                <td class="text-center">
                                    <a href="<?php echo $wa; ?>" target="_blank" class="btn btn-outline-success btn-sm rounded-pill px-3">
                                        <i class="fab fa-whatsapp me-1"></i> Remind
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>